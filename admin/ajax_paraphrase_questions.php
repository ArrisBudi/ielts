<?php
session_start();
require_once '../includes/config.php';
require_once '../includes/ai_helper.php';

// Check admin authentication
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    die(json_encode(['success' => false, 'error' => 'Unauthorized']));
}

header('Content-Type: application/json');
header('X-Content-Type-Options: nosniff');

require_once __DIR__ . '/../includes/security.php';

// Soft CSRF check: reject only when a CSRF token is actually supplied.
$csrf_candidate = $_POST['csrf_token'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
if (is_string($csrf_candidate) && $csrf_candidate !== '' && !csrf_verify($csrf_candidate)) {
    http_response_code(403);
    echo json_encode(['success' => false, 'error' => 'Invalid CSRF token']);
    exit;
}

// Get JSON input
$input = json_decode(file_get_contents('php://input'), true);

$questions = $input['questions'] ?? [];
$variations = intval($input['variations'] ?? 2);
$difficulty = $input['difficulty'] ?? 'same';

if (empty($questions)) {
    die(json_encode(['success' => false, 'error' => 'No questions provided']));
}

if ($variations < 1 || $variations > 5) {
    die(json_encode(['success' => false, 'error' => 'Variations must be between 1 and 5']));
}

try {
    // Check if AI is configured
    $config = getActiveAIProvider();
    if (!$config) {
        throw new Exception("AI provider not configured. Please set up AI API in admin settings.");
    }

    // Paraphrase questions
    $paraphrased = paraphraseQuestionsBatch($questions, $variations, $difficulty);

    echo json_encode([
        'success' => true,
        'questions' => $paraphrased,
        'original_count' => count($questions),
        'total_count' => count($paraphrased),
        'variations_per_question' => $variations
    ]);

} catch (Exception $e) {
    error_log("Paraphrase Error: " . $e->getMessage());
    echo json_encode([
        'success' => false,
        'error' => $e->getMessage()
    ]);
}
?>