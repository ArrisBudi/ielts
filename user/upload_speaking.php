<?php
/**
 * Upload recorded IELTS Speaking answer
 */
session_start();
require_once '../includes/config.php';

header('Content-Type: application/json');

// Auth check
if (!isset($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'student') {
    echo json_encode(['success' => false, 'error' => 'Unauthorized']);
    exit();
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'error' => 'Invalid request method']);
    exit();
}

$user_id = (int)$_SESSION['user_id'];
$test_session = trim($_POST['test_session'] ?? ($_SESSION['test_session'] ?? ''));
$prompt_id = (int)($_POST['prompt_id'] ?? 0);
$part_number = (int)($_POST['part_number'] ?? 0);

if ($user_id <= 0 || $test_session === '' || $prompt_id <= 0) {
    echo json_encode(['success' => false, 'error' => 'Invalid input']);
    exit();
}

if (!isset($_FILES['audio']) || !is_array($_FILES['audio'])) {
    echo json_encode(['success' => false, 'error' => 'No audio file uploaded']);
    exit();
}

$file = $_FILES['audio'];
if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
    echo json_encode(['success' => false, 'error' => 'Upload failed (code ' . (int)($file['error'] ?? 0) . ')']);
    exit();
}

$max_size = 20 * 1024 * 1024;
$size = (int)($file['size'] ?? 0);
if ($size <= 0 || $size > $max_size) {
    echo json_encode(['success' => false, 'error' => 'File must be between 1 byte and 20MB']);
    exit();
}

$allowed_exts = ['webm', 'ogg', 'wav', 'mp3'];
$allowed_mimes = [
    'audio/webm' => 'webm',
    'video/webm' => 'webm',
    'audio/ogg' => 'ogg',
    'application/ogg' => 'ogg',
    'audio/wav' => 'wav',
    'audio/x-wav' => 'wav',
    'audio/wave' => 'wav',
    'audio/vnd.wave' => 'wav',
    'audio/mpeg' => 'mp3',
    'audio/mp3' => 'mp3',
];

$original_name = (string)($file['name'] ?? '');
$client_ext = strtolower(pathinfo($original_name, PATHINFO_EXTENSION));
if ($client_ext === 'php' || preg_match('/\.(php\d?|phtml|phar)$/i', $original_name)) {
    echo json_encode(['success' => false, 'error' => 'Invalid file type']);
    exit();
}

$ext = null;
$tmp_path = (string)($file['tmp_name'] ?? '');
if ($tmp_path !== '' && function_exists('finfo_open')) {
    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    if ($finfo) {
        $mime = finfo_file($finfo, $tmp_path);
        finfo_close($finfo);
        if (is_string($mime) && isset($allowed_mimes[$mime])) {
            $ext = $allowed_mimes[$mime];
        } elseif (is_string($mime) && $mime !== '' && $mime !== 'application/octet-stream') {
            echo json_encode(['success' => false, 'error' => 'Unsupported audio type: ' . $mime]);
            exit();
        }
    }
}

if ($ext === null) {
    if (!in_array($client_ext, $allowed_exts, true)) {
        echo json_encode(['success' => false, 'error' => 'Unsupported file extension']);
        exit();
    }
    $ext = $client_ext;
}

if (!in_array($ext, $allowed_exts, true)) {
    echo json_encode(['success' => false, 'error' => 'Unsupported file type']);
    exit();
}

$upload_dir = __DIR__ . '/../uploads/speaking/';
if (!is_dir($upload_dir)) {
    if (!@mkdir($upload_dir, 0755, true) && !is_dir($upload_dir)) {
        echo json_encode(['success' => false, 'error' => 'Unable to prepare upload directory']);
        exit();
    }
}

$filename = bin2hex(random_bytes(16)) . '.' . $ext;
$destination = $upload_dir . $filename;

if (!move_uploaded_file($tmp_path, $destination)) {
    echo json_encode(['success' => false, 'error' => 'Failed to save uploaded file']);
    exit();
}
@chmod($destination, 0644);

$audio_path = 'uploads/speaking/' . $filename;

try {
    $table = 'ielts_speaking_responses';

    // Ensure target table exists
    $t_res = $conn->query("SHOW TABLES LIKE '$table'");
    if (!$t_res || $t_res->num_rows === 0) {
        @unlink($destination);
        echo json_encode(['success' => false, 'error' => 'Speaking responses table not available']);
        exit();
    }

    // Ensure audio_path column exists
    $col = $conn->query("SHOW COLUMNS FROM $table LIKE 'audio_path'");
    if (!$col || $col->num_rows === 0) {
        $conn->query("ALTER TABLE $table ADD COLUMN audio_path VARCHAR(255) NULL");
        $col = $conn->query("SHOW COLUMNS FROM $table LIKE 'audio_path'");
    }
    if (!$col || $col->num_rows === 0) {
        @unlink($destination);
        echo json_encode(['success' => false, 'error' => 'audio_path column unavailable']);
        exit();
    }

    // Resolve part_number from prompt when possible
    $prompt_part = null;
    $pstmt = $conn->prepare("SELECT part_number FROM ielts_speaking_prompts WHERE id = ? LIMIT 1");
    if ($pstmt) {
        $pstmt->bind_param("i", $prompt_id);
        $pstmt->execute();
        $prow = $pstmt->get_result()->fetch_assoc();
        $pstmt->close();
        if ($prow && isset($prow['part_number'])) {
            $prompt_part = (int)$prow['part_number'];
        }
    }
    if ($prompt_part !== null) {
        $part_number = $prompt_part;
    }
    if ($part_number <= 0) {
        $part_number = 1;
    }

    $existing = null;
    $check = $conn->prepare("SELECT id FROM $table WHERE user_id = ? AND test_session = ? AND prompt_id = ? ORDER BY id DESC LIMIT 1");
    if ($check) {
        $check->bind_param("iss", $user_id, $test_session, $prompt_id);
        $check->execute();
        $existing = $check->get_result()->fetch_assoc();
        $check->close();
    }

    if ($existing) {
        $upd = $conn->prepare("UPDATE $table SET audio_path = ?, part_number = ?, submitted_at = NOW() WHERE id = ?");
        if (!$upd) {
            throw new RuntimeException('Failed to prepare update');
        }
        $upd->bind_param("sii", $audio_path, $part_number, $existing['id']);
        if (!$upd->execute()) {
            throw new RuntimeException('Failed to update speaking response');
        }
        $upd->close();
    } else {
        $empty_text = '';
        $ins = $conn->prepare("INSERT INTO $table (user_id, test_session, prompt_id, part_number, response_text, audio_path) VALUES (?, ?, ?, ?, ?, ?)");
        if (!$ins) {
            throw new RuntimeException('Failed to prepare insert');
        }
        $ins->bind_param("isiiss", $user_id, $test_session, $prompt_id, $part_number, $empty_text, $audio_path);
        if (!$ins->execute()) {
            throw new RuntimeException('Failed to insert speaking response');
        }
        $ins->close();
    }

    echo json_encode(['success' => true, 'audio_path' => $audio_path]);
} catch (Throwable $e) {
    if (is_file($destination)) {
        @unlink($destination);
    }
    error_log('upload_speaking failed: ' . $e->getMessage());
    echo json_encode(['success' => false, 'error' => 'Failed to save recording']);
}
?>
