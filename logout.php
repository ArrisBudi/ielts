<?php
require_once 'includes/security.php';
start_secure_session();
require_once 'includes/config.php';

// Remove session from active_sessions table (same table login.php writes to)
if (isset($_SESSION['user_id'])) {
    $sessionId = session_id();
    $userId = (int)$_SESSION['user_id'];
    try {
        $stmt = $conn->prepare("DELETE FROM active_sessions WHERE session_id = ?");
        if ($stmt) {
            $stmt->bind_param("s", $sessionId);
            $stmt->execute();
            $stmt->close();
        }
        if (!empty($_SESSION['device_fp'])) {
            $deviceFp = $_SESSION['device_fp'];
            $stmt2 = $conn->prepare("DELETE FROM active_sessions WHERE user_id = ? AND device_fingerprint = ?");
            if ($stmt2) {
                $stmt2->bind_param("is", $userId, $deviceFp);
                $stmt2->execute();
                $stmt2->close();
            }
        }
    } catch (Exception $e) {
        error_log('Logout session cleanup failed: ' . $e->getMessage());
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
