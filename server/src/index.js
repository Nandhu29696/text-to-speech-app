/**
 * Read Aloud REST API (Node.js + Express)
 *
 * Other applications (e.g. PHP exam apps) send a question's text and get it
 * back as spoken audio (WAV), made offline with eSpeak NG. No Google services,
 * no translation.
 *
 *   POST /api/speak   JSON {"text", "lang", "rate", "voice"} -> audio/wav
 *   GET  /api/speak   ?text=...&lang=en-US&rate=0          -> audio/wav
 *   GET  /api/voices                                       -> languages + voice styles
 *   GET  /api/health                                       -> {"status": "ok"}
 *   GET  /api/languages, /api/texts?lang=  (demo web page)
 *
 * Environment: PORT (default 5000), API_KEY (optional), CACHE_DIR,
 *              ESPEAK_PATH, MAX_CONCURRENT (default 4), CORS_ORIGIN (default *)
 */
import { createHash, timingSafeEqual } from 'node:crypto';
import { mkdir, readFile, writeFile } from 'node:fs/promises';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import { pathToFileURL } from 'node:url';

import cors from 'cors';
import express from 'express';

import { CONTENT } from './content.js';
import { cleanText } from './text.js';
import { LANGUAGES, VOICE_STYLES, UnsupportedLanguage, synthesize } from './tts.js';

const PORT = Number(process.env.PORT) || 5000;
const API_KEY = process.env.API_KEY || '';
const MAX_CHARS = 3000;
const MAX_CONCURRENT = Number(process.env.MAX_CONCURRENT) || 4;
const CACHE_DIR = process.env.CACHE_DIR || join(tmpdir(), 'read-aloud-cache');
await mkdir(CACHE_DIR, { recursive: true });

export const app = express();
app.disable('x-powered-by');
app.use(cors({ origin: process.env.CORS_ORIGIN || '*' }));
app.use(express.json({ limit: '64kb' }));
app.use(express.urlencoded({ extended: false, limit: '64kb' }));

const fail = (res, status, message) => res.status(status).json({ error: message });

function requireKey(req, res, next) {
  if (!API_KEY) return next();
  const given = Buffer.from(String(req.get('X-API-Key') || req.query.api_key || ''));
  const expected = Buffer.from(API_KEY);
  if (given.length === expected.length && timingSafeEqual(given, expected)) return next();
  return fail(res, 401, 'Invalid or missing API key.');
}

// Limit how many eSpeak processes run at once.
let running = 0;
const waiting = [];
async function limited(fn) {
  if (running >= MAX_CONCURRENT) await new Promise((r) => waiting.push(r));
  running++;
  try { return await fn(); } finally { running--; waiting.shift()?.(); }
}

// ---------------- Speech API ----------------
app.get('/api/health', (req, res) => res.json({ status: 'ok' }));

app.get('/api/voices', requireKey, (req, res) => {
  res.json({
    languages: Object.entries(LANGUAGES).map(([code, l]) => ({ code, name: l.name })),
    styles: VOICE_STYLES,
  });
});

async function speak(req, res) {
  const data = req.method === 'POST' ? (req.body || {}) : req.query;
  const text = cleanText(data.text);
  const lang = String(data.lang || 'en-US');
  const voice = data.voice ? String(data.voice) : undefined;
  const rate = data.rate === undefined || data.rate === '' ? 0 : Number(data.rate);

  if (!Number.isInteger(rate) || rate < -10 || rate > 10) {
    return fail(res, 400, "'rate' must be a whole number from -10 to 10.");
  }
  if (!text) return fail(res, 400, "'text' is required.");
  if (text.length > MAX_CHARS) return fail(res, 400, `'text' is too long (max ${MAX_CHARS} characters).`);
  if (!LANGUAGES[lang]) {
    return fail(res, 422, `Unsupported language '${lang}'. Supported: ${Object.keys(LANGUAGES).join(', ')}`);
  }

  // Same question + settings -> reuse the saved audio
  const key = createHash('sha256').update(`${lang}|${voice}|${rate}|${text}`).digest('hex');
  const cacheFile = join(CACHE_DIR, `${key}.wav`);
  let audio = await readFile(cacheFile).catch(() => null);
  if (!audio) {
    try {
      audio = await limited(() => synthesize(text, lang, rate, voice));
    } catch (err) {
      if (err instanceof UnsupportedLanguage) return fail(res, 422, err.message);
      console.error('Speech generation failed:', err.message);
      return fail(res, 500, `Speech generation failed: ${err.message}`);
    }
    writeFile(cacheFile, audio).catch(() => {});
  }

  res.set({ 'Content-Type': 'audio/wav', 'Cache-Control': 'public, max-age=86400' });
  res.send(audio);
}
app.get('/api/speak', requireKey, speak);
app.post('/api/speak', requireKey, speak);

// ---------------- Demo page content ----------------
app.get('/api/languages', (req, res) => {
  res.json(Object.entries(CONTENT).map(([code, c]) => ({ code, name: c.name })));
});

app.get('/api/texts', (req, res) => {
  const lang = String(req.query.lang || 'en-US');
  if (!CONTENT[lang]) return fail(res, 404, `Unsupported language '${lang}'.`);
  res.json({ lang, texts: CONTENT[lang].texts });
});

app.use((req, res) => fail(res, 404, 'Not found.'));
app.use((err, req, res, next) => fail(res, err.status || 500, err.expose ? err.message : 'Server error.'));

// Start the server when run directly (not when imported by tests)
if (import.meta.url === pathToFileURL(process.argv[1]).href) {
  app.listen(PORT, () => console.log(`Read Aloud API listening on port ${PORT}`));
}
