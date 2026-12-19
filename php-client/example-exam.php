<?php
/**
 * Example: an exam page that reads each question aloud using the REST API.
 *
 * Run:  php -S 127.0.0.1:8001   (in this folder)  ->  http://127.0.0.1:8001/example-exam.php
 *
 * In your own app, replace get_questions() with your database query.
 * The browser only sends a question ID; the question text and the API key
 * stay on the server.
 */
require __DIR__ . '/ReadAloudClient.php';

$tts = new ReadAloudClient(
    getenv('TTS_API_URL') ?: 'http://127.0.0.1:5000',
    getenv('TTS_API_KEY') ?: ''
);

function get_questions(string $exam): array
{
    // Sample data – in a real app this comes from your database.
    $exams = [
        'gk-101' => [
            'title' => 'General Knowledge – Test 1',
            'lang'  => 'en-US',
            'questions' => [
                1 => ['text' => 'What is the capital of India?',
                      'options' => ['Mumbai', 'New Delhi', 'Chennai', 'Kolkata']],
                2 => ['text' => 'Which planet is known as the <b>Red Planet</b>?',
                      'options' => ['Venus', 'Jupiter', 'Mars', 'Saturn']],
                3 => ['text' => 'How many days are there in a leap year?',
                      'options' => ['365', '366', '364', '360']],
            ],
        ],
    ];
    return $exams[$exam] ?? [];
}

/** Text that is read for one question: the question and its options. */
function speech_text(int $no, array $q): string
{
    $letters = ['A', 'B', 'C', 'D', 'E', 'F'];
    $parts = ["Question $no. " . $q['text']];
    foreach ($q['options'] as $i => $opt) {
        $parts[] = "Option {$letters[$i]}: $opt.";
    }
    return implode(' ', $parts);
}

$examId = $_GET['exam'] ?? 'gk-101';
$exam   = get_questions($examId);

// ---- Audio endpoint: example-exam.php?exam=gk-101&audio=2 ----
if (isset($_GET['audio'])) {
    $no = (int)$_GET['audio'];
    if (!isset($exam['questions'][$no])) {
        http_response_code(404);
        exit('Question not found');
    }
    $rate = max(-10, min(10, (int)($_GET['rate'] ?? 0)));
    $tts->streamAudio(speech_text($no, $exam['questions'][$no]), $exam['lang'], $rate);
    exit;
}

if (!$exam) {
    http_response_code(404);
    exit('Exam not found');
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= htmlspecialchars($exam['title']) ?></title>
<style>
    body { margin: 0; font-family: system-ui, "Segoe UI", sans-serif; background: #f5f7fb; color: #1f2937; }
    main { max-width: 760px; margin: 24px auto; padding: 0 16px; }
    .q { background: #fff; border-radius: 12px; padding: 16px 18px; margin-bottom: 14px; box-shadow: 0 1px 3px rgba(0,0,0,.06); }
    .q-head { display: flex; gap: 12px; align-items: flex-start; justify-content: space-between; }
    .q-text { margin: 0 0 10px; font-weight: 600; line-height: 1.5; }
    label { display: block; padding: 4px 0; }
    .speak { flex: none; width: 40px; height: 40px; border-radius: 50%; border: none; cursor: pointer;
             background: #2563eb; color: #fff; font-size: 18px; }
    .speak.playing { background: #dc2626; }
    .speak:disabled { opacity: .6; cursor: wait; }
    .bar { display: flex; justify-content: space-between; align-items: center; margin-bottom: 12px; }
</style>
</head>
<body>
<main>
    <div class="bar">
        <h1><?= htmlspecialchars($exam['title']) ?></h1>
        <label>Speed
            <select id="rate">
                <option value="-3">Slow</option>
                <option value="0" selected>Normal</option>
                <option value="3">Fast</option>
            </select>
        </label>
    </div>

    <?php foreach ($exam['questions'] as $no => $q): ?>
    <div class="q">
        <div class="q-head">
            <p class="q-text"><?= $no ?>. <?= strip_tags($q['text'], '<b><i><u><sub><sup>') ?></p>
            <button class="speak" data-q="<?= $no ?>" title="Read question aloud" aria-label="Read question <?= $no ?> aloud">🔊</button>
        </div>
        <?php foreach ($q['options'] as $i => $opt): ?>
            <label><input type="radio" name="q<?= $no ?>" value="<?= $i ?>"> <?= htmlspecialchars($opt) ?></label>
        <?php endforeach; ?>
    </div>
    <?php endforeach; ?>
</main>

<audio id="player"></audio>
<script>
const player = document.getElementById('player');
let active = null;

function reset() {
    if (active) { active.classList.remove('playing'); active.textContent = '🔊'; active.disabled = false; }
    active = null;
}
player.addEventListener('ended', reset);
player.addEventListener('error', () => { reset(); alert('Could not load the audio. Is the Read Aloud API running?'); });

document.querySelectorAll('.speak').forEach(btn => btn.addEventListener('click', () => {
    const wasActive = btn === active;
    player.pause(); reset();
    if (wasActive) return;                       // second click stops

    active = btn;
    btn.disabled = true;
    const params = new URLSearchParams({
        exam: <?= json_encode($examId) ?>, audio: btn.dataset.q, rate: document.getElementById('rate').value,
    });
    player.src = '?' + params;
    player.play().then(() => {
        btn.disabled = false; btn.classList.add('playing'); btn.textContent = '⏹';
    }).catch(reset);
}));
</script>
</body>
</html>
