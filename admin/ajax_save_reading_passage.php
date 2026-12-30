<?php
session_start();
require_once '../includes/config.php';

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

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    echo json_encode(['success' => false, 'error' => 'Unauthorized']);
    exit;
}

$judul = trim($_POST['judul'] ?? '');
$isi_teks = trim($_POST['isi_teks'] ?? '');
$topik = trim($_POST['topik'] ?? '');

if (empty($judul) || empty($isi_teks)) {
    echo json_encode(['success' => false, 'error' => 'Title and content are required.']);
    exit;
}

$conn->begin_transaction();

try {
    $stmt = $conn->prepare("INSERT INTO teks_bacaan (judul, isi_teks, topik) VALUES (?, ?, ?)");
    $stmt->bind_param("sss", $judul, $isi_teks, $topik);

    if (!$stmt->execute()) {
        throw new Exception('Database error: ' . $stmt->error);
    }

    $stmt->close();
    $conn->commit();

    echo json_encode(['success' => true, 'message' => 'Passage saved successfully!']);

} catch (Exception $e) {
    $conn->rollback();
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}
?>