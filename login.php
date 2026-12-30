<?php
require_once 'includes/security.php';
start_secure_session();
require_once 'includes/config.php';
require_once 'includes/settings.php';

// Redirect if already logged in
if (isset($_SESSION['user_id'])) {
    $role = $_SESSION['role'] ?? 'student';
    header("Location: " . ($role === 'admin' ? 'admin/' : 'user/'));
    exit();
}

$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_verify()) {
        $error = 'Invalid session token. Please refresh the page and try again.';
    } elseif (login_throttle_is_locked()) {
        $error = 'Too many failed attempts. Please try again later.';
    } else {
        $username = trim($_POST['username'] ?? '');
        $password = $_POST['password'] ?? '';

        if (empty($username) || empty($password)) {
            $error = 'Please enter both username and password.';
        } else {
            $stmt = $conn->prepare("SELECT * FROM users WHERE username = ? OR email = ?");
            $stmt->bind_param("ss", $username, $username);
            $stmt->execute();
            $result = $stmt->get_result();

            if ($result->num_rows === 1) {
                $user = $result->fetch_assoc();

                if (password_verify($password, $user['password'])) {
                    // Check device limit
                    $device_fp = md5(($_SERVER['HTTP_USER_AGENT'] ?? '') . ($_SERVER['REMOTE_ADDR'] ?? ''));

                    // Clean old sessions (>24h)
                    $clean_stmt = $conn->prepare("DELETE FROM active_sessions WHERE user_id = ? AND last_activity < DATE_SUB(NOW(), INTERVAL 24 HOUR)");
                    $clean_stmt->bind_param("i", $user['id_user']);
                    $clean_stmt->execute();
                    $clean_stmt->close();

                    // Count active sessions
                    $count_stmt = $conn->prepare("SELECT COUNT(DISTINCT device_fingerprint) as cnt FROM active_sessions WHERE user_id = ? AND device_fingerprint != ?");
                    $count_stmt->bind_param("is", $user['id_user'], $device_fp);
                    $count_stmt->execute();
                    $active_count = $count_stmt->get_result()->fetch_assoc()['cnt'];
                    $count_stmt->close();

                    $max_devices = 2;
                    if ($active_count >= $max_devices) {
                        $error = 'Maximum device limit reached (' . $max_devices . ' devices). Please log out from another device first.';
                    } else {
                        // Prevent session fixation
                        session_regenerate_id(true);
                        login_throttle_clear();

                        // Register session
                        $session_id_val = session_id();
                        $reg_stmt = $conn->prepare("INSERT INTO active_sessions (user_id, session_id, device_fingerprint, ip_address, user_agent, last_activity) VALUES (?, ?, ?, ?, ?, NOW()) ON DUPLICATE KEY UPDATE last_activity = NOW(), session_id = ?");
                        $ip = $_SERVER['REMOTE_ADDR'] ?? '';
                        $ua = $_SERVER['HTTP_USER_AGENT'] ?? '';
                        $reg_stmt->bind_param("isssss", $user['id_user'], $session_id_val, $device_fp, $ip, $ua, $session_id_val);
                        $reg_stmt->execute();
                        $reg_stmt->close();

                        // Set session vars
                        $_SESSION['user_id'] = $user['id_user'];
                        $_SESSION['username'] = $user['username'];
                        $_SESSION['full_name'] = $user['full_name'];
                        $_SESSION['role'] = $user['role'];
                        $_SESSION['device_fp'] = $device_fp;

                        header("Location: " . ($user['role'] === 'admin' ? 'admin/' : 'user/'));
                        exit();
                    }
                } else {
                    login_throttle_record_failure();
                    $error = 'Invalid username or password';
                }
            } else {
                login_throttle_record_failure();
                $error = 'Invalid username or password';
            }
            $stmt->close();
        }
    }
}

$website_title = getWebsiteTitle();
$invalid_credentials = $error !== '' && (stripos($error, 'Invalid username') !== false || stripos($error, 'Please enter both') !== false);
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Sign In — <?php echo htmlspecialchars($website_title); ?></title>
    <meta name="description" content="Sign in to your IELTS Academic Practice account to continue your preparation.">
    <?php if (function_exists('getFaviconHTML'))
        echo getFaviconHTML(); ?>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <link href="includes/ielts-theme.css" rel="stylesheet">
    <?php include 'includes/theme_loader.php'; ?>
    <style>
        body {
            background: var(--bg-body);
            min-height: 100vh;
        }

        .auth-wrapper {
            min-height: 100vh;
            display: flex;
        }

        /* Left panel — decorative */
        .auth-panel {
            flex: 0 0 45%;
            background: linear-gradient(135deg, var(--ielts-navy-dark) 0%, var(--ielts-navy) 50%, var(--ielts-primary) 100%);
            display: flex;
            flex-direction: column;
            justify-content: center;
            padding: 3rem;
            position: relative;
            overflow: hidden;
        }

        .auth-panel::before {
            content: '';
            position: absolute;
            top: -100px;
            right: -100px;
            width: 400px;
            height: 400px;
            background: radial-gradient(circle, rgba(212, 168, 67, 0.12) 0%, transparent 70%);
            border-radius: 50%;
        }

        .auth-panel::after {
            content: '';
            position: absolute;
            bottom: -150px;
            left: -80px;
            width: 350px;
            height: 350px;
            background: radial-gradient(circle, rgba(200, 16, 46, 0.15) 0%, transparent 70%);
            border-radius: 50%;
        }

        .auth-panel-content {
            position: relative;
            z-index: 1;
            max-width: 380px;
        }

        .auth-panel-content h2 {
            color: #fff;
            font-size: 2rem;
            font-weight: 800;
            margin-bottom: 1rem;
        }

        .auth-panel-content p {
            color: rgba(255, 255, 255, 0.7);
            font-size: 1rem;
            line-height: 1.7;
            margin-bottom: 2rem;
        }

        .auth-feature-list {
            list-style: none;
            padding: 0;
        }

        .auth-feature-list li {
            color: rgba(255, 255, 255, 0.8);
            font-size: 0.9rem;
            padding: 0.5rem 0;
            display: flex;
            align-items: center;
            gap: 0.6rem;
        }

        .auth-feature-list li i {
            color: var(--ielts-gold-light);
            width: 18px;
        }

        /* Right panel — form */
        .auth-form-panel {
            flex: 1;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 2rem;
        }

        .auth-form-box {
            width: 100%;
            max-width: 400px;
        }

        .auth-form-box .brand {
            display: flex;
            align-items: center;
            gap: 0.5rem;
            font-family: var(--font-display);
            font-weight: 800;
            font-size: 1.3rem;
            color: var(--ielts-navy);
            text-decoration: none;
            margin-bottom: 2.5rem;
        }

        .auth-form-box .brand .accent {
            color: var(--ielts-primary);
        }

        .auth-form-box h1 {
            font-size: 1.6rem;
            font-weight: 800;
            margin-bottom: 0.35rem;
        }

        .auth-form-box .subtitle {
            color: var(--gray-500);
            font-size: 0.92rem;
            margin-bottom: 1.75rem;
        }

        .form-label-custom {
            display: block;
            font-weight: 600;
            font-size: 0.85rem;
            color: var(--gray-700);
            margin-bottom: 0.35rem;
        }

        .input-icon-wrap {
            position: relative;
        }

        .input-icon-wrap i {
            position: absolute;
            left: 0.9rem;
            top: 50%;
            transform: translateY(-50%);
            color: var(--gray-400);
            font-size: 0.9rem;
        }

        .input-icon-wrap .ielts-input {
            padding-left: 2.6rem;
        }

        .password-toggle {
            position: absolute;
            right: 0.9rem;
            top: 50%;
            transform: translateY(-50%);
            background: none;
            border: none;
            color: var(--gray-400);
            cursor: pointer;
            font-size: 0.9rem;
        }

        .password-toggle:hover {
            color: var(--gray-600);
        }

        .auth-divider {
            display: flex;
            align-items: center;
            gap: 0.75rem;
            margin: 1.5rem 0;
            color: var(--gray-400);
            font-size: 0.82rem;
        }

        .auth-divider::before,
        .auth-divider::after {
            content: '';
            flex: 1;
            height: 1px;
            background: var(--gray-200);
        }

        @media (max-width: 768px) {
            .auth-panel {
                display: none;
            }
        }
    </style>
</head>

<body>
    <div class="auth-wrapper">
        <!-- Left Decorative Panel -->
        <div class="auth-panel">
            <div class="auth-panel-content">
                <h2>Welcome Back to Your IELTS Preparation</h2>
                <p>Continue your journey toward achieving your target band score. Every practice session brings you
                    closer to success.</p>
                <ul class="auth-feature-list">
                    <li><i class="fas fa-check-circle"></i> Realistic test simulations</li>
                    <li><i class="fas fa-check-circle"></i> Band score tracking & analytics</li>
                    <li><i class="fas fa-check-circle"></i> All 4 sections covered</li>
                    <li><i class="fas fa-check-circle"></i> AI-powered writing feedback</li>
                    <li><i class="fas fa-check-circle"></i> Spaced repetition learning</li>
                </ul>
            </div>
        </div>

        <!-- Login Form -->
        <div class="auth-form-panel">
            <div class="auth-form-box">
                <a href="index.php" class="brand">
                    IELTS<span class="accent"> Practice</span>
                </a>

                <h1>Sign In</h1>
                <p class="subtitle">Enter your credentials to access your account</p>

                <?php if ($error): ?>
                    <div class="ielts-alert error" id="loginError" role="alert">
                        <i class="fas fa-circle-exclamation" aria-hidden="true"></i>
                        <?php echo htmlspecialchars($error); ?>
                    </div>
                    <div style="height: 1rem;"></div>
                <?php endif; ?>

                <?php if (isset($_GET['registered'])): ?>
                    <div class="ielts-alert success" role="status">
                        <i class="fas fa-check-circle" aria-hidden="true"></i>
                        Account created successfully! Please sign in.
                    </div>
                    <div style="height: 1rem;"></div>
                <?php endif; ?>

                <form method="POST" action="login.php" id="loginForm">
                    <?php echo csrf_field(); ?>
                    <div class="mb-3">
                        <label class="form-label-custom" for="username">Username or Email</label>
                        <div class="input-icon-wrap">
                            <i class="fas fa-user" aria-hidden="true"></i>
                            <input type="text" name="username" id="username" class="ielts-input"
                                placeholder="Enter your username or email"
                                value="<?php echo htmlspecialchars($_POST['username'] ?? ''); ?>" autocomplete="username" required autofocus<?php echo $invalid_credentials ? ' aria-invalid="true" aria-describedby="loginError"' : ''; ?>>
                        </div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label-custom" for="passwordField">Password</label>
                        <div class="input-icon-wrap">
                            <i class="fas fa-lock" aria-hidden="true"></i>
                            <input type="password" name="password" class="ielts-input" id="passwordField"
                                placeholder="Enter your password" autocomplete="current-password" required<?php echo $invalid_credentials ? ' aria-invalid="true" aria-describedby="loginError"' : ''; ?>>
                            <button type="button" class="password-toggle" id="passwordToggle" onclick="togglePassword()" aria-label="Show password" aria-pressed="false" aria-controls="passwordField">
                                <i class="fas fa-eye" id="passwordIcon" aria-hidden="true"></i>
                            </button>
                        </div>
                    </div>

                    <button type="submit" class="btn-ielts-primary ielts-w-full"
                        style="justify-content: center; padding: 0.8rem; font-size: 0.95rem; border-radius: var(--radius-md); margin-top: 0.5rem;">
                        <i class="fas fa-right-to-bracket"></i> Sign In
                    </button>
                </form>

                <div class="auth-divider">or</div>

                <p class="text-center" style="font-size: 0.9rem; color: var(--gray-600);">
                    Don't have an account?
                    <a href="register.php" style="font-weight: 600;">Create one here</a>
                </p>

                <div style="margin-top: 2rem; text-align: center;">
                    <a href="index.php" style="font-size: 0.82rem; color: var(--gray-400);">
                        <i class="fas fa-arrow-left"></i> Back to homepage
                    </a>
                </div>
            </div>
        </div>
    </div>

    <script>
        function togglePassword() {
            const field = document.getElementById('passwordField');
            const icon = document.getElementById('passwordIcon');
            const btn = document.getElementById('passwordToggle');
            const show = field.type === 'password';
            field.type = show ? 'text' : 'password';
            icon.className = show ? 'fas fa-eye-slash' : 'fas fa-eye';
            if (btn) {
                btn.setAttribute('aria-label', show ? 'Hide password' : 'Show password');
                btn.setAttribute('aria-pressed', show ? 'true' : 'false');
            }
        }
    </script>
</body>

</html>