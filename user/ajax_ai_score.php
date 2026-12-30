<?php
/**
 * AJAX endpoint: AI scoring for IELTS Writing / Speaking responses.
 * Verifies ownership, session and CSRF, scores the stored response text,
 * persists criterion scores + feedback and returns the result as JSON.
 */
session_start();
require_once '../includes/config.php';
if (file_exists(__DIR__ . '/../includes/security.php')) {
    require_once __DIR__ . '/../includes/security.php';
}
require_once '../includes/test_helper.php';
require_once '../includes/ai_helper.php';

header('Content-Type: application/json');

function ajaxScoreResponse($success, $payload = [], $status = 200)
{
    http_response_code($status);
    echo json_encode(array_merge(['success' => $success], $payload));
    exit();
}

if (!isset($_SESSION['user_id'])) {
    ajaxScoreResponse(false, ['error' => 'Unauthorized'], 401);
}
if (isset($_SESSION['role']) && $_SESSION['role'] !== 'student') {
    ajaxScoreResponse(false, ['error' => 'Unauthorized'], 403);
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    ajaxScoreResponse(false, ['error' => 'Invalid method'], 405);
}

$input = $_POST;
$content_type = $_SERVER['CONTENT_TYPE'] ?? '';
if (stripos($content_type, 'application/json') !== false) {
    $raw = file_get_contents('php://input');
    if (is_string($raw) && trim($raw) !== '') {
        $decoded = json_decode($raw, true);
        if (is_array($decoded)) {
            $input = array_merge($input, $decoded);
        }
    }
}

// CSRF verification (token via form field or X-CSRF-Token header)
if (function_exists('csrf_verify')) {
    $token = $input['csrf_token'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
    if (!csrf_verify(is_string($token) ? $token : null)) {
        ajaxScoreResponse(false, ['error' => 'Invalid CSRF token'], 403);
    }
}

$section = trim((string)($input['section'] ?? ''));
$test_session = trim((string)($input['test_session'] ?? ''));
$prompt_id = (int)($input['prompt_id'] ?? 0);
$response_id = (int)($input['response_id'] ?? 0);

if (!in_array($section, ['writing', 'speaking'], true)) {
    ajaxScoreResponse(false, ['error' => 'Section tidak valid'], 400);
}
if ($test_session === '') {
    ajaxScoreResponse(false, ['error' => 'Test session tidak valid'], 400);
}
if ($prompt_id <= 0 && $response_id <= 0) {
    ajaxScoreResponse(false, ['error' => 'Prompt atau respons tidak valid'], 400);
}

$user_id = (int)$_SESSION['user_id'];
$row = getIeltsFreeTextResponseRow($user_id, $test_session, $section, $prompt_id, $response_id);
if (!$row) {
    ajaxScoreResponse(false, ['error' => 'Respons tidak ditemukan'], 404);
}

$response_id = (int)$row['id'];
$prompt_id = (int)$row['prompt_id'];

$prompt_table = $section === 'writing' ? 'ielts_writing_prompts' : 'ielts_speaking_prompts';
$number_col = $section === 'writing' ? 'task_number' : 'part_number';
$prompt_text = '';
$number_value = 0;
try {
    $stmt = $conn->prepare("SELECT prompt_text, $number_col AS number_value FROM $prompt_table WHERE id = ? LIMIT 1");
    if ($stmt) {
        $stmt->bind_param("i", $prompt_id);
        $stmt->execute();
        $prompt_row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if ($prompt_row) {
            $prompt_text = (string)($prompt_row['prompt_text'] ?? '');
            $number_value = (int)($prompt_row['number_value'] ?? 0);
        }
    }
} catch (Throwable $e) {
    error_log('ajax_ai_score prompt lookup failed: ' . $e->getMessage());
}
if ($number_value <= 0) {
    $number_value = (int)($row[$number_col] ?? 0);
}

$config = getActiveAIProvider();
if (!$config) {
    ajaxScoreResponse(false, ['error' => 'AI belum dikonfigurasi'], 503);
}

$response_text = trim((string)($row['response_text'] ?? ''));
if ($response_text === '') {
    ajaxScoreResponse(false, ['error' => 'Teks respons kosong, tidak dapat dinilai AI'], 400);
}

try {
    if ($section === 'writing') {
        $result = scoreIeltsWritingWithAI($prompt_text, $response_text, $number_value);
    } else {
        $result = scoreIeltsSpeakingWithAI($prompt_text, $response_text, $number_value);
    }
} catch (Throwable $e) {
    error_log('ajax_ai_score scoring failed: ' . $e->getMessage());
    $result = null;
}

if (!is_array($result)) {
    ajaxScoreResponse(false, ['error' => 'Gagal menilai dengan AI, coba lagi'], 502);
}

$saved = saveIeltsAIResponseScore($section, $response_id, $user_id, $test_session, $result);
if (!$saved) {
    ajaxScoreResponse(false, ['error' => 'Gagal menyimpan hasil penilaian'], 500);
}

$scores = $section === 'writing'
    ? [
        'task_achievement' => $result['task_achievement'],
        'coherence_cohesion' => $result['coherence_cohesion'],
        'lexical_resource' => $result['lexical_resource'],
        'grammatical_range' => $result['grammatical_range'],
    ]
    : [
        'fluency_coherence' => $result['fluency_coherence'],
        'lexical_resource' => $result['lexical_resource'],
        'grammatical_range' => $result['grammatical_range'],
        'pronunciation' => $result['pronunciation'],
    ];

ajaxScoreResponse(true, [
    'scores' => $scores,
    'feedback' => $result['feedback'],
    'band' => $result['band_score'],
    'band_score' => $result['band_score'],
]);
