<?php
/**
 * AJAX endpoint: Generate AI explanation for a question
 * Saves to DB for caching after generation
 */
session_start();
require_once '../includes/config.php';
require_once '../includes/ai_helper.php';

header('Content-Type: application/json');

if (!isset($_SESSION['user_id'])) {
    echo json_encode(['success' => false, 'error' => 'Unauthorized']);
    exit();
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'error' => 'Invalid method']);
    exit();
}

$question_id = (int)($_POST['question_id'] ?? 0);
$section = trim($_POST['section'] ?? '');

if ($question_id <= 0 || !in_array($section, ['listening', 'reading', 'writing', 'speaking'])) {
    echo json_encode(['success' => false, 'error' => 'Invalid input']);
    exit();
}

if (in_array($section, ['writing', 'speaking'])) {
    echo json_encode(['success' => false, 'error' => 'Explanations are not available for writing or speaking tasks.']);
    exit();
}

$table_map = [
    'listening' => 'ielts_listening_questions',
    'reading' => 'ielts_reading_questions'
];
$table = $table_map[$section] ?? null;
if (!$table) {
    echo json_encode(['success' => false, 'error' => 'Invalid section']);
    exit();
}

// Check if explanation already exists
$stmt = $conn->prepare("SELECT question_text, option_a, option_b, option_c, option_d, correct_answer, explanation FROM $table WHERE id = ?");
$stmt->bind_param("i", $question_id);
$stmt->execute();
$question = $stmt->get_result()->fetch_assoc();

if (!$question) {
    echo json_encode(['success' => false, 'error' => 'Question not found']);
    exit();
}

if (!empty($question['explanation'])) {
    echo json_encode(['success' => true, 'explanation' => $question['explanation']]);
    exit();
}

$correct = (string)($question['correct_answer'] ?? '');
$options = [
    'A' => (string)($question['option_a'] ?? ''),
    'B' => (string)($question['option_b'] ?? ''),
    'C' => (string)($question['option_c'] ?? ''),
    'D' => (string)($question['option_d'] ?? ''),
];
$correct_key = strtoupper(trim($correct));
$correct_text = $options[$correct_key] ?? '';

$saveExplanation = function ($text) use ($conn, $table, $question_id) {
    try {
        $upd = $conn->prepare("UPDATE $table SET explanation = ? WHERE id = ?");
        if ($upd) {
            $upd->bind_param("si", $text, $question_id);
            $upd->execute();
            $upd->close();
        }
    } catch (Throwable $e) {
        error_log('save explanation failed: ' . $e->getMessage());
    }
};

// Generate via AI
try {
    $config = getActiveAIProvider();
    if (!$config || empty($config['api_key'])) {
        $explanation = "The correct answer is $correct" . ($correct_text !== '' ? " ($correct_text)" : "") . ". This is a $section question that tests your understanding of the topic presented.";
        $saveExplanation($explanation);
        echo json_encode(['success' => true, 'explanation' => $explanation]);
        exit();
    }

    $prompt = "You are a IELTS Academic expert tutor. Explain why the correct answer is correct for this question. Be concise (2-3 sentences max). Use simple English.\n\n";
    $prompt .= "Section: " . ucfirst($section) . "\n";
    $prompt .= "Question: " . ($question['question_text'] ?? '') . "\n";
    $prompt .= "A) " . $options['A'] . "\n";
    $prompt .= "B) " . $options['B'] . "\n";
    $prompt .= "C) " . $options['C'] . "\n";
    $prompt .= "D) " . $options['D'] . "\n";
    $prompt .= "Correct Answer: " . $correct . "\n\n";
    $prompt .= "Provide a clear, educational explanation of why " . $correct . " is correct and why the other options are wrong.";

    $response = callAI($prompt, $config, 300);

    if (!empty($response)) {
        $saveExplanation($response);
        echo json_encode(['success' => true, 'explanation' => $response]);
    } else {
        $explanation = "The correct answer is $correct" . ($correct_text !== '' ? " ($correct_text)" : "") . ".";
        echo json_encode(['success' => true, 'explanation' => $explanation]);
    }
} catch (Throwable $e) {
    $explanation = "The correct answer is $correct ($correct_text).";
    echo json_encode(['success' => true, 'explanation' => $explanation]);
}
?>
