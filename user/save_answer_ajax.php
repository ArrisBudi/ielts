<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
session_start();

require_once '../includes/config.php';
require_once '../includes/settings.php';
require_once '../includes/test_helper.php';

header('Content-Type: application/json');

if (!isset($_SESSION['user_id']) || !isset($_SESSION['test_session'])) {
    echo json_encode(['status' => 'error', 'message' => 'Not authenticated or no active test session.']);
    exit();
}

$user_id = $_SESSION['user_id'];
$test_session = $_SESSION['test_session'];

$question_id = $_POST['question_id'] ?? null;
$answer = isset($_POST['answer']) && is_string($_POST['answer']) ? $_POST['answer'] : '';
$section = $_POST['section'] ?? null;
$test_type = $_POST['test_type'] ?? null;
$question_num = $_POST['question_num'] ?? 0;

if (!$question_id) {
    echo json_encode(['status' => 'error', 'message' => 'Missing question_id.']);
    exit();
}

// Call the existing helper
saveUserAnswer($user_id, $test_session, $question_id, $answer, $section, $test_type);

// Update progress so session doesn't expire
if ($section && $question_num > 0) {
    updateTestSessionProgress($test_session, $user_id, $section, $question_num);
}

echo json_encode(['status' => 'success']);
