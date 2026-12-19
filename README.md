# Read Aloud – text-to-speech REST API for exam apps

A Node.js REST API that turns exam questions into speech. Any PHP application
sends a question's text and gets back audio to play in the browser.

Speech is made with **eSpeak NG**, a free offline speech engine: no Google
services, no translation, no per-request cost. It supports English, Tamil,
Hindi, Telugu, Malayalam, Kannada, Marathi, Gujarati, Bengali and more.

```
PHP exam app ──(question text)──► Read Aloud API (Node + eSpeak NG) ──► WAV ──► <audio> in browser
```

## Deploy

The API ships as a Docker image ([server/Dockerfile](server/Dockerfile)), so it runs on any host
that runs containers.

**Render (free tier):** push this repo to GitHub, then in Render choose
**New → Blueprint** and pick the repo. [render.yaml](render.yaml) sets everything up and
generates an `API_KEY` (find it under the service's *Environment* tab).
Free services sleep when idle, so the first request after a pause takes ~30–60 s.

**Any VPS / other platform (Railway, Fly.io, Azure, AWS, a Linux server):**
```bash
cd server
docker build -t read-aloud-api .
docker run -d -p 5000:5000 -e API_KEY=choose-a-secret --restart unless-stopped read-aloud-api
```
Put it behind HTTPS (your platform's default, or nginx/Caddy on a VPS).

### Environment variables
| Name | Default | Purpose |
|------|---------|---------|
| `PORT` | `5000` | Port to listen on (most platforms set it) |
| `API_KEY` | – | If set, callers must send `X-API-Key: <key>` |
| `CORS_ORIGIN` | `*` | Allowed browser origin(s) |
| `MAX_CONCURRENT` | `4` | Speech jobs run at the same time |
| `CACHE_DIR` | temp folder | Where generated audio is cached |
| `ESPEAK_PATH` | `espeak-ng` | Path to the eSpeak NG program |

## Run locally

Install Node 20+ and [eSpeak NG](https://github.com/espeak-ng/espeak-ng/releases)
(Windows: `winget install eSpeak-NG.eSpeak-NG`), then:
```bash
cd server
npm install
npm start          # http://127.0.0.1:5000
npm test
```

## Use it from a PHP application

Copy [php-client/ReadAloudClient.php](php-client/ReadAloudClient.php) into your app (needs the PHP curl extension).

```php
require 'ReadAloudClient.php';
$tts = new ReadAloudClient('https://your-api.onrender.com', getenv('TTS_API_KEY'));

// WAV bytes for a question
$wav = $tts->speak('Question 1. What is the capital of India?', 'en-IN');

// Or send the audio straight to the browser from an endpoint like read.php?q=12
$question = /* load question 12 from your database */;
$tts->streamAudio($question['text'], $question['lang']);
```

On the exam page:
```html
<button onclick="new Audio('read.php?q=12').play()">🔊</button>
```

Send only the **question ID** from the browser and look the text up on the
server, so students can't make the API read arbitrary text and the API key
stays private.

A complete working page is in [php-client/example-exam.php](php-client/example-exam.php)
(`php -S 127.0.0.1:8001` in `php-client/`, set `TTS_API_URL` and `TTS_API_KEY`).

## API reference

| Method | Path | Body / query | Returns |
|--------|------|--------------|---------|
| POST | `/api/speak` | JSON `{"text", "lang", "rate", "voice"}` | `audio/wav` |
| GET  | `/api/speak` | `?text=…&lang=en-US&rate=0` | `audio/wav` |
| GET  | `/api/voices` | – | supported languages and voice styles |
| GET  | `/api/health` | – | `{"status": "ok"}` |

- `text` (required): plain text or HTML, up to 3000 characters. HTML tags are removed before reading.
- `lang`: default `en-US`. Supported: `en-US`, `en-GB`, `en-IN`, `ta-IN`, `hi-IN`, `te-IN`, `ml-IN`,
  `kn-IN`, `mr-IN`, `gu-IN`, `bn-IN`, `pa-IN`, `ur-PK`, `fr-FR`, `de-DE`, `es-ES`, `it-IT`, `pt-BR`, `ru-RU`, `ar-SA`, `zh-CN`.
- `rate`: speed from `-10` (slow) to `10` (fast), default `0`.
- `voice`: optional style, `m1`–`m7` (male) or `f1`–`f5` (female).
- With `API_KEY` set, send the header `X-API-Key: <key>`.

Errors come back as JSON `{"error": "..."}`:
`400` bad input, `401` wrong or missing API key, `422` unsupported language.

## Demo page

[web/index.php](web/index.php) is a separate demo that reads sample text with the browser's
own voices. It gets its text from `/api/languages` and `/api/texts` on this API.
