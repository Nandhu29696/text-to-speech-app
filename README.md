# Read Aloud – PHP web app + Python REST API

Click the 🔊 icon next to any text in the browser to hear it read aloud,
in the language you choose. Speech uses the **browser's built-in voices**
(Web Speech API): no Google services, no translation.

```
Python API (Flask) ──text──► web/index.php (PHP proxy) ──► Browser ──► built-in voice
```

## 1. Start the Python API

```powershell
cd api
python -m venv .venv
.\.venv\Scripts\pip install -r requirements.txt
.\.venv\Scripts\python app.py        # http://127.0.0.1:5000
```

## 2. Start the PHP app (PHP 7.4+ with the curl extension)

```powershell
cd web
php -S 127.0.0.1:8000                 # open http://127.0.0.1:8000
```

If the API runs somewhere else, set `TTS_API_URL` (e.g. `http://192.168.1.10:5000`)
before starting PHP. XAMPP/WAMP also works: copy `web/index.php` into `htdocs`.

## Features
- Speaker icon on every paragraph, plus a free-text box. Click again to stop.
- Language menu: English, Tamil, Hindi, Telugu, Malayalam, Kannada, French, Spanish, German
- Voice menu lists the browser's voices for the chosen language; speed slider
- Remembers the last language and voice

## Voices
Available voices depend on the browser and operating system.
**Microsoft Edge** has the widest choice (including Indian languages).
In Chrome on Windows you can add voices in *Settings → Time & language → Speech*.

## Adding text or languages
Edit `CONTENT` in `api/app.py`. Use a BCP-47 code (e.g. `ta-IN`) so the
browser can find a matching voice.

## API
| Method | Path                     | Result |
|--------|--------------------------|--------|
| GET    | `/api/languages`         | `[{"code":"ta-IN","name":"தமிழ் (Tamil)"}, …]` |
| GET    | `/api/texts?lang=ta-IN`  | `{"lang":"ta-IN","texts":["…", …]}` |
