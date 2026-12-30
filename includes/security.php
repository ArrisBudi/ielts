<?php
/**
 * Shared security helpers: secure sessions, CSRF protection, login throttling.
 * Safe to require before session_start().
 */

if (!function_exists('is_https_request')) {
    function is_https_request()
    {
        if (!empty($_SERVER['HTTPS']) && strtolower((string)$_SERVER['HTTPS']) !== 'off') {
            return true;
        }
        if (!empty($_SERVER['HTTP_X_FORWARDED_PROTO']) && strtolower((string)$_SERVER['HTTP_X_FORWARDED_PROTO']) === 'https') {
            return true;
        }
        if (isset($_SERVER['SERVER_PORT']) && (int)$_SERVER['SERVER_PORT'] === 443) {
            return true;
        }
        return false;
    }
}

if (!function_exists('start_secure_session')) {
    function start_secure_session()
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }
        if (PHP_SAPI !== 'cli') {
            ini_set('session.use_strict_mode', '1');
            ini_set('session.use_only_cookies', '1');
            session_set_cookie_params([
                'lifetime' => 0,
                'path' => '/',
                'domain' => '',
                'secure' => is_https_request(),
                'httponly' => true,
                'samesite' => 'Lax',
            ]);
        }
        session_start();
    }
}

if (!function_exists('csrf_token')) {
    function csrf_token()
    {
        if (empty($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }
        return $_SESSION['csrf_token'];
    }
}

if (!function_exists('csrf_field')) {
    function csrf_field()
    {
        return '<input type="hidden" name="csrf_token" value="' .
            htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8') . '">';
    }
}

if (!function_exists('csrf_verify')) {
    function csrf_verify($token = null)
    {
        if ($token === null) {
            $token = $_POST['csrf_token'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
        }
        if (!is_string($token) || $token === '' || empty($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token'])) {
            return false;
        }
        return hash_equals($_SESSION['csrf_token'], $token);
    }
}

if (!function_exists('is_valid_audio_upload')) {
    function is_valid_audio_upload($tmp_name, $extension)
    {
        $extension = strtolower((string)$extension);
        $allowed_mimes = [
            'mp3' => ['audio/mpeg', 'audio/mp3', 'audio/x-mpeg'],
            'wav' => ['audio/wav', 'audio/x-wav', 'audio/wave', 'audio/vnd.wave'],
            'ogg' => ['audio/ogg', 'application/ogg'],
        ];
        if (!isset($allowed_mimes[$extension])) {
            return false;
        }
        if (!is_string($tmp_name) || $tmp_name === '' || !is_uploaded_file($tmp_name)) {
            return false;
        }
        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $mime = $finfo->file($tmp_name);
        return is_string($mime) && in_array($mime, $allowed_mimes[$extension], true);
    }
}

if (!function_exists('is_valid_image_upload')) {
    function is_valid_image_upload($tmp_name, $extension, $allowed_extensions)
    {
        if (!is_string($tmp_name) || $tmp_name === '' || !is_uploaded_file($tmp_name)) {
            return false;
        }
        $extension = strtolower((string)$extension);
        if (!in_array($extension, $allowed_extensions, true)) {
            return false;
        }
        $mime_map = [
            'jpg' => ['image/jpeg'],
            'jpeg' => ['image/jpeg'],
            'png' => ['image/png'],
            'gif' => ['image/gif'],
            'webp' => ['image/webp'],
            'ico' => ['image/vnd.microsoft.icon', 'image/x-icon', 'image/ico', 'image/icon'],
        ];
        if (!isset($mime_map[$extension])) {
            return false;
        }
        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $mime = $finfo->file($tmp_name);
        if (!is_string($mime) || !in_array($mime, $mime_map[$extension], true)) {
            return false;
        }
        if ($extension === 'ico') {
            return true;
        }
        $info = @getimagesize($tmp_name);
        return is_array($info) && !empty($info[0]) && !empty($info[1]);
    }
}

if (!function_exists('login_throttle_key')) {
    function login_throttle_key()
    {
        $ip = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
        return 'login_attempts_' . md5($ip);
    }

    function login_throttle_is_locked()
    {
        $key = login_throttle_key();
        $data = $_SESSION[$key] ?? null;
        if (!is_array($data)) {
            return false;
        }
        if (!empty($data['locked_until']) && (int)$data['locked_until'] > time()) {
            return true;
        }
        // Clear stale window state
        if (isset($data['first']) && (time() - (int)$data['first']) > 600) {
            unset($_SESSION[$key]);
        }
        return false;
    }

    function login_throttle_record_failure($max_attempts = 5, $window_seconds = 600, $lock_seconds = 600)
    {
        $key = login_throttle_key();
        $now = time();
        $data = $_SESSION[$key] ?? null;
        if (!is_array($data) || !isset($data['first']) || ($now - (int)$data['first']) > $window_seconds) {
            $data = ['count' => 0, 'first' => $now, 'locked_until' => 0];
        }
        $data['count'] = (int)($data['count'] ?? 0) + 1;
        if ($data['count'] >= $max_attempts) {
            $data['locked_until'] = $now + $lock_seconds;
        }
        $_SESSION[$key] = $data;
    }

    function login_throttle_clear()
    {
        unset($_SESSION[login_throttle_key()]);
    }
}
