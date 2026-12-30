<?php
/**
 * AJAX endpoint to load question data without full page reload.
 * Used by the test interface for SPA-like question navigation.
 * 
 * GET params: section, q (question number)
 * Returns JSON with question HTML, audio info, progress map
 */

session_start();
require_once '../includes/config.php';
require_once '../includes/test_helper.php';

header('Content-Type: application/json');

// Auth Check
if (!isset($_SESSION['user_id']) || !isset($_SESSION['test_session'])) {
    echo json_encode(['success' => false, 'error' => 'Unauthorized']);
    exit();
}

$section = $_GET['section'] ?? 'listening';
$question_num = (int) ($_GET['q'] ?? 1);
$test_session = $_SESSION['test_session'];
$user_id = $_SESSION['user_id'];

// Fetch the question
$question = getRandomizedQuestion($test_session, $section, $question_num);
if (!$question) {
    echo json_encode(['success' => false, 'error' => 'Question not found']);
    exit();
}

// Fetch user's previous answer for this question
$user_answer = '';
$q_id = $question['id_soal'] ?? $question['id'] ?? $question['question_id'] ?? null;
if ($q_id) {
    $stmt = $conn->prepare("SELECT jawaban FROM jawaban_user WHERE test_session = ? AND id_soal = ? AND section = ?");
    $stmt->bind_param("sis", $test_session, $q_id, $section);
    $stmt->execute();
    $res = $stmt->get_result();
    if ($res->num_rows > 0) {
        $row = $res->fetch_assoc();
        $user_answer = $row['jawaban'];
    }
}

// Fetch progress map
$progress_map = getSectionProgress($test_session, $section);

// Fetch audio info if listening
$audio = null;
if ($section == 'listening') {
    $audio_id = $question['audio_id'] ?? $question['id_audio'] ?? null;
    if ($audio_id) {
        $stmt = $conn->prepare("SELECT * FROM ielts_audio WHERE id = ?");
        $stmt->bind_param("i", $audio_id);
        $stmt->execute();
        $res = $stmt->get_result();
        if ($res->num_rows > 0) {
            $audio_row = $res->fetch_assoc();
            $audio_src = resolveAudioSource($audio_row);
            $audio = [
                'title' => $audio_row['title'] ?? 'Audio',
                'url' => buildAudioPath($audio_src)
            ];
        }
    }
}

// Fetch passage if reading
$passage = null;
if ($section == 'reading') {
    $passage_id = $question['passage_id'] ?? $question['id_teks'] ?? null;
    if ($passage_id) {
        $stmt = $conn->prepare("SELECT * FROM ielts_passages WHERE id = ?");
        $stmt->bind_param("i", $passage_id);
        $stmt->execute();
        $res = $stmt->get_result();
        if ($res->num_rows > 0) {
            $p = $res->fetch_assoc();
            $passage = [
                'title' => $p['title'] ?? $p['judul'] ?? 'Reading Passage',
                'content' => $p['content'] ?? $p['isi_teks'] ?? ''
            ];
        }
    }
}

// Build question data
$question_data = [
    'id' => $q_id,
    'question_num' => $question_num,
    'question_text' => $question['question_text'] ?? $question['pertanyaan'] ?? $question['prompt_text'] ?? $question['topic'] ?? '',
    'question_type' => $question['question_type'] ?? '',
    'question_options' => getIeltsQuestionOptions($question),
    'instruction' => getIeltsQuestionInstruction($question, $section),
    'options' => [],
    'user_answer' => $user_answer,
    'section' => $section,
];
if (isset($question['word_limit'])) {
    $question_data['word_limit'] = $question['word_limit'];
}

// Add options for MCQ
foreach (['A', 'B', 'C', 'D'] as $opt) {
    $opt_val = $question['option_' . strtolower($opt)] ?? $question['opsi_' . strtolower($opt)] ?? null;
    if ($opt_val) {
        $question_data['options'][$opt] = $opt_val;
    }
}

$total_questions = getTotalQuestions($test_session, $section);

// Update progress tracker
updateTestSessionProgress($test_session, $user_id, $section, $question_num);

echo json_encode([
    'success' => true,
    'question' => $question_data,
    'audio' => $audio,
    'passage' => $passage,
    'progress' => $progress_map,
    'total_questions' => $total_questions,
    'question_num' => $question_num,
]);
