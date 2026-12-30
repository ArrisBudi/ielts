<?php
require_once '../includes/security.php';
start_secure_session();
require_once '../includes/config.php';

if (isset($_SESSION['user_id'])) {
    $sessionId = session_id();
    try {
        $stmt = $conn->prepare("DELETE FROM active_sessions WHERE session_id = ?");
        if ($stmt) {
            $stmt->bind_param("s", $sessionId);
            $stmt->execute();
            $stmt->close();
        }
    } catch (Exception $e) {
        error_log('Admin logout session cleanup failed: ' . $e->getMessage());
    }
}

$_SESSION = [];
if (ini_get('session.use_cookies')) {
    $p = session_get_cookie_params();
    setcookie(session_name(), '', [
        'expires' => time() - 42000,
        'path' => $p['path'],
        'domain' => $p['domain'],
        'secure' => $p['secure'],
        'httponly' => $p['httponly'],
        'samesite' => $p['samesite'] ?? 'Lax',
    ]);
}
session_destroy();
header("Location: login.php");
exit();
?>
