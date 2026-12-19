<?php
/**
 * Read Aloud – single-file PHP web app.
 *
 * Text comes from the Read Aloud REST API (proxied through this file).
 * Clicking the speaker icon reads the text with the browser's built-in
 * voices (Web Speech API) – no Google services, no translation.
 */

// URL of the Read Aloud API (override with the TTS_API_URL environment variable)
$API_URL = getenv('TTS_API_URL') ?: 'http://127.0.0.1:5000';

function call_api(string $path): array
{
    global $API_URL;
    $ch = curl_init(rtrim($API_URL, '/') . $path);
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 15]);
    $body   = curl_exec($ch);
    $status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err    = curl_error($ch);
    if ($body === false) {
        return [502, json_encode(['error' => "Cannot reach the text API at $API_URL ($err)"])];
    }
    return [$status, $body];
}

// ---------- Proxy endpoints used by the page's JavaScript ----------
$action = $_GET['action'] ?? '';
if ($action === 'languages' || $action === 'texts') {
    $path = $action === 'languages'
        ? '/api/languages'
        : '/api/texts?lang=' . urlencode((string)($_GET['lang'] ?? 'en-US'));
    [$status, $body] = call_api($path);
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo $body;
    exit;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Read Aloud</title>
<style>
    :root { --accent: #2563eb; --bg: #f5f7fb; --card: #fff; --text: #1f2937; --muted: #6b7280; }
    * { box-sizing: border-box; }
    body { margin: 0; font-family: system-ui, "Segoe UI", "Nirmala UI", Roboto, sans-serif; background: var(--bg); color: var(--text); }
    header { background: var(--card); border-bottom: 1px solid #e5e7eb; padding: 16px 24px;
             display: flex; flex-wrap: wrap; gap: 16px; align-items: center; justify-content: space-between; }
    h1 { margin: 0; font-size: 1.3rem; }
    .controls { display: flex; flex-wrap: wrap; gap: 14px; align-items: center; font-size: .95rem; }
    select { padding: 6px 10px; border-radius: 8px; border: 1px solid #d1d5db; font-size: .95rem; max-width: 260px; }
    input[type=range] { vertical-align: middle; width: 90px; }
    main { max-width: 760px; margin: 24px auto; padding: 0 16px; }
    .card { background: var(--card); border-radius: 12px; padding: 16px 18px; margin-bottom: 14px;
            box-shadow: 0 1px 3px rgba(0,0,0,.06); display: flex; gap: 14px; align-items: flex-start; }
    .card .text { flex: 1; margin: 0; line-height: 1.7; }
    textarea.text { min-height: 110px; padding: 10px; border-radius: 8px; border: 1px solid #d1d5db; font: inherit; resize: vertical; }
    .speak { flex: none; width: 42px; height: 42px; border-radius: 50%; border: none; cursor: pointer;
             background: var(--accent); color: #fff; display: grid; place-items: center; transition: transform .1s, background .2s; }
    .speak:hover { transform: scale(1.07); }
    .speak.playing { background: #dc2626; }
    .speak svg { width: 22px; height: 22px; fill: currentColor; }
    .label { font-weight: 600; margin: 22px 0 8px; }
    #status { min-height: 1.4em; color: #b45309; font-size: .9rem; margin: 8px 0; }
</style>
</head>
<body>
<header>
    <h1>🔊 Read Aloud</h1>
    <div class="controls">
        <label>Language <select id="lang"></select></label>
        <label>Voice <select id="voice"></select></label>
        <label>Speed <input type="range" id="rate" min="0.5" max="1.5" step="0.1" value="1"></label>
    </div>
</header>

<main>
    <div id="status"></div>
    <div id="texts"></div>

    <div class="label">Your own text</div>
    <div class="card">
        <textarea class="text" placeholder="Type or paste text in the selected language…"></textarea>
        <button class="speak" title="Read aloud" aria-label="Read aloud"></button>
    </div>
</main>

<script>
const ICON_SPEAK = '<svg viewBox="0 0 24 24"><path d="M3 9v6h4l5 5V4L7 9H3zm13.5 3A4.5 4.5 0 0 0 14 8v8a4.5 4.5 0 0 0 2.5-4zM14 3.2v2.1a7 7 0 0 1 0 13.4v2.1a9 9 0 0 0 0-17.6z"/></svg>';
const ICON_STOP  = '<svg viewBox="0 0 24 24"><path d="M6 6h12v12H6z"/></svg>';

const synth    = window.speechSynthesis;
const langSel  = document.getElementById('lang');
const voiceSel = document.getElementById('voice');
const rateEl   = document.getElementById('rate');
const statusEl = document.getElementById('status');
const textsEl  = document.getElementById('texts');
let activeBtn  = null;

if (!synth) statusEl.textContent = 'Your browser does not support speech. Please use Chrome or Edge.';

function escapeHtml(s) {
    return s.replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
}

// ---------- Speaker buttons ----------
function setupButton(btn) {
    btn.innerHTML = ICON_SPEAK;
    btn.addEventListener('click', () => onSpeak(btn));
}
document.querySelectorAll('.speak').forEach(setupButton);

function resetButton() {
    if (activeBtn) { activeBtn.classList.remove('playing'); activeBtn.innerHTML = ICON_SPEAK; }
    activeBtn = null;
}

function onSpeak(btn) {
    if (!synth) return;
    const wasActive = btn === activeBtn;
    synth.cancel();
    resetButton();
    if (wasActive) return;                       // second click = stop

    const el   = btn.closest('.card').querySelector('.text');
    const text = (el.value ?? el.textContent).trim();
    if (!text) { statusEl.textContent = 'Please enter some text first.'; return; }

    const u = new SpeechSynthesisUtterance(text);
    u.lang = langSel.value;
    const voice = synth.getVoices().find(v => v.voiceURI === voiceSel.value);
    if (voice) u.voice = voice;
    u.rate = parseFloat(rateEl.value);
    u.onend = u.onerror = () => { if (activeBtn === btn) resetButton(); };

    activeBtn = btn;
    btn.classList.add('playing');
    btn.innerHTML = ICON_STOP;
    synth.speak(u);
}

// ---------- Voices (from the browser / operating system) ----------
function loadVoices() {
    if (!synth) return;
    const lang   = langSel.value;
    const prefix = lang.split('-')[0].toLowerCase();
    const voices = synth.getVoices().filter(v => v.lang.replace('_', '-').toLowerCase().startsWith(prefix));

    voiceSel.innerHTML = voices.map(v =>
        `<option value="${escapeHtml(v.voiceURI)}">${escapeHtml(v.name)} (${v.lang})</option>`).join('');

    if (voices.length === 0) {
        voiceSel.innerHTML = '<option value="">No voice installed</option>';
        if (synth.getVoices().length) {
            statusEl.textContent = `No ${langSel.selectedOptions[0]?.text || lang} voice found in this browser. ` +
                'Try Microsoft Edge, or install the language voice in Windows Settings → Time & language → Speech.';
        }
    } else {
        statusEl.textContent = '';
        const saved = localStorage.getItem('tts-voice-' + lang);
        const exact = voices.find(v => v.lang.replace('_', '-') === lang);
        voiceSel.value = voices.some(v => v.voiceURI === saved) ? saved : (exact || voices[0]).voiceURI;
    }
}
if (synth) synth.addEventListener('voiceschanged', loadVoices);
voiceSel.addEventListener('change', () => localStorage.setItem('tts-voice-' + langSel.value, voiceSel.value));

// ---------- Text from the Read Aloud API (via PHP) ----------
async function loadTexts() {
    synth?.cancel(); resetButton();
    textsEl.innerHTML = '';
    try {
        const res  = await fetch('?action=texts&lang=' + encodeURIComponent(langSel.value));
        const data = await res.json();
        if (!res.ok) throw new Error(data.error || 'Failed to load text');
        textsEl.innerHTML = data.texts.map(t => `
            <div class="card">
                <p class="text" lang="${escapeHtml(data.lang)}">${escapeHtml(t)}</p>
                <button class="speak" title="Read aloud" aria-label="Read aloud"></button>
            </div>`).join('');
        textsEl.querySelectorAll('.speak').forEach(setupButton);
    } catch (e) {
        statusEl.textContent = e.message;
    }
}

langSel.addEventListener('change', () => {
    localStorage.setItem('tts-lang', langSel.value);
    loadVoices();
    loadTexts();
});

fetch('?action=languages')
    .then(r => r.ok ? r.json() : Promise.reject())
    .then(list => {
        langSel.innerHTML = list.map(l => `<option value="${escapeHtml(l.code)}">${escapeHtml(l.name)}</option>`).join('');
        const saved = localStorage.getItem('tts-lang');
        if (list.some(l => l.code === saved)) langSel.value = saved;
        loadVoices();
        loadTexts();
    })
    .catch(() => statusEl.textContent = 'Text API is not reachable. Start the Read Aloud API (server/) first.');
</script>
</body>
</html>
