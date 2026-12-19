import assert from 'node:assert/strict';
import { spawnSync } from 'node:child_process';
import { after, before, test } from 'node:test';

process.env.API_KEY = 'test-key';
const { app } = await import('../src/index.js');
const { cleanText } = await import('../src/text.js');

let server;
let base;
before(() => new Promise((resolve) => {
  server = app.listen(0, () => { base = `http://127.0.0.1:${server.address().port}`; resolve(); });
}));
after(() => server.close());

const KEY = { 'X-API-Key': 'test-key', 'Content-Type': 'application/json' };
const post = (body, headers = KEY) =>
  fetch(`${base}/api/speak`, { method: 'POST', headers, body: JSON.stringify(body) });

const espeakPath = process.env.ESPEAK_PATH
  || (process.platform === 'win32' ? 'C:\\Program Files\\eSpeak NG\\espeak-ng.exe' : 'espeak-ng');
const hasEspeak = !spawnSync(espeakPath, ['--version']).error;

test('cleanText strips HTML and tidies punctuation', () => {
  assert.equal(cleanText('<p>Which is <b>largest</b>?</p><ul><li>A &amp; B</li><li>C</li></ul>'),
    'Which is largest? A & B. C.');
});

test('health is open', async () => {
  assert.equal((await fetch(`${base}/api/health`)).status, 200);
});

test('API key is required', async () => {
  assert.equal((await post({ text: 'hi' }, { 'Content-Type': 'application/json' })).status, 401);
  assert.equal((await post({ text: 'hi' }, { ...KEY, 'X-API-Key': 'wrong' })).status, 401);
});

test('validates input', async () => {
  assert.equal((await post({ text: '' })).status, 400);
  assert.equal((await post({ text: 'hi', rate: 'fast' })).status, 400);
  assert.equal((await post({ text: 'hi', rate: 11 })).status, 400);
  assert.equal((await post({ text: 'x'.repeat(3001) })).status, 400);
  assert.equal((await post({ text: 'hi', lang: 'xx-XX' })).status, 422);
});

test('lists voices', async () => {
  const body = await (await fetch(`${base}/api/voices`, { headers: KEY })).json();
  assert.ok(body.languages.some((l) => l.code === 'ta-IN'));
});

test('speaks English and Tamil as WAV', { skip: !hasEspeak && 'eSpeak NG not installed' }, async () => {
  for (const [lang, text] of [['en-US', 'What is the capital of India?'], ['ta-IN', 'இந்தியாவின் தலைநகரம் எது?']]) {
    const res = await post({ text, lang, rate: 0, voice: 'f3' });
    assert.equal(res.status, 200, await res.clone().text());
    assert.equal(res.headers.get('content-type'), 'audio/wav');
    const wav = Buffer.from(await res.arrayBuffer());
    assert.equal(wav.subarray(0, 4).toString(), 'RIFF');
    assert.ok(wav.length > 10_000);
  }
  const get = await fetch(`${base}/api/speak?api_key=test-key&text=What+is+2+%2B+2&lang=en-US&rate=3`);
  assert.equal(get.status, 200);
});
