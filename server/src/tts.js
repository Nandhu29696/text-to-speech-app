/**
 * Offline text-to-speech with eSpeak NG (https://github.com/espeak-ng/espeak-ng).
 * Free, no internet, no Google. Installed in the Docker image; on Windows
 * install it from the eSpeak NG releases page or set ESPEAK_PATH.
 */
import { spawn } from 'node:child_process';
import { existsSync } from 'node:fs';

// Language code accepted by the API -> eSpeak NG voice
export const LANGUAGES = {
  'en-US': { voice: 'en-us', name: 'English (US)' },
  'en-GB': { voice: 'en-gb', name: 'English (UK)' },
  'en-IN': { voice: 'en-us', name: 'English (India)' },
  'ta-IN': { voice: 'ta', name: 'Tamil' },
  'hi-IN': { voice: 'hi', name: 'Hindi' },
  'te-IN': { voice: 'te', name: 'Telugu' },
  'ml-IN': { voice: 'ml', name: 'Malayalam' },
  'kn-IN': { voice: 'kn', name: 'Kannada' },
  'mr-IN': { voice: 'mr', name: 'Marathi' },
  'gu-IN': { voice: 'gu', name: 'Gujarati' },
  'bn-IN': { voice: 'bn', name: 'Bengali' },
  'pa-IN': { voice: 'pa', name: 'Punjabi' },
  'ur-PK': { voice: 'ur', name: 'Urdu' },
  'fr-FR': { voice: 'fr', name: 'French' },
  'de-DE': { voice: 'de', name: 'German' },
  'es-ES': { voice: 'es', name: 'Spanish' },
  'it-IT': { voice: 'it', name: 'Italian' },
  'pt-BR': { voice: 'pt-br', name: 'Portuguese (Brazil)' },
  'ru-RU': { voice: 'ru', name: 'Russian' },
  'ar-SA': { voice: 'ar', name: 'Arabic' },
  'zh-CN': { voice: 'cmn', name: 'Chinese (Mandarin)' },
};

// Voice styles: eSpeak "variants" (male m1-m7, female f1-f5)
export const VOICE_STYLES = ['m1', 'm2', 'm3', 'm4', 'm5', 'm6', 'm7', 'f1', 'f2', 'f3', 'f4', 'f5'];

export class UnsupportedLanguage extends Error {}

function espeakBinary() {
  if (process.env.ESPEAK_PATH) return process.env.ESPEAK_PATH;
  const win = 'C:\\Program Files\\eSpeak NG\\espeak-ng.exe';
  return process.platform === 'win32' && existsSync(win) ? win : 'espeak-ng';
}

/**
 * Speak `text` and resolve with WAV bytes.
 * @param {string} text
 * @param {string} lang   API language code, e.g. 'ta-IN'
 * @param {number} rate   -10 (slow) .. 10 (fast), 0 = normal
 * @param {string} [style] optional voice style, e.g. 'f3'
 */
export function synthesize(text, lang = 'en-US', rate = 0, style) {
  const language = LANGUAGES[lang];
  if (!language) {
    return Promise.reject(new UnsupportedLanguage(
      `Unsupported language '${lang}'. Supported: ${Object.keys(LANGUAGES).join(', ')}`));
  }
  const voice = VOICE_STYLES.includes(style) ? `${language.voice}+${style}` : language.voice;
  const wordsPerMinute = Math.round(175 * 2 ** (Math.max(-10, Math.min(10, rate)) / 10)); // 87..350

  return new Promise((resolve, reject) => {
    // Text goes in through stdin, never on the command line.
    const proc = spawn(espeakBinary(), ['-v', voice, '-s', String(wordsPerMinute), '--stdout'], {
      windowsHide: true,
    });
    const chunks = [];
    let stderr = '';
    const timer = setTimeout(() => proc.kill(), 30_000);

    proc.stdout.on('data', (c) => chunks.push(c));
    proc.stderr.on('data', (c) => { stderr += c; });
    proc.on('error', (err) => {
      clearTimeout(timer);
      reject(new Error(err.code === 'ENOENT'
        ? 'eSpeak NG is not installed on the server (or set ESPEAK_PATH).'
        : err.message));
    });
    proc.on('close', (code) => {
      clearTimeout(timer);
      const wav = Buffer.concat(chunks);
      if (code === 0 && wav.length > 44) resolve(wav);
      else reject(new Error(`eSpeak NG failed (exit ${code}): ${stderr.trim()}`));
    });
    proc.stdin.end(text, 'utf8');
  });
}
