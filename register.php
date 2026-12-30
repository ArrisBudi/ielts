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
    $full_name = trim($_POST['full_name'] ?? '');
    $username = trim($_POST['username'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';
    $confirm_password = $_POST['confirm_password'] ?? '';
    $target_band = $_POST['target_band'] ?? '';

    // Validation
    if (!csrf_verify()) {
        $error = 'Invalid session token. Please refresh the page and try again.';
    } elseif (empty($full_name) || empty($username) || empty($email) || empty($password)) {
        $error = 'All fields are required.';
    } elseif (strlen($username) < 3) {
        $error = 'Username must be at least 3 characters.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Please enter a valid email address.';
    } elseif (strlen($password) < 8) {
        $error = 'Password must be at least 8 characters.';
    } elseif ($password !== $confirm_password) {
        $error = 'Passwords do not match.';
    } else {
        // Check for existing username or email
        $check = $conn->prepare("SELECT id_user FROM users WHERE username = ? OR email = ?");
        $check->bind_param("ss", $username, $email);
        $check->execute();
        $check_result = $check->get_result();

        if ($check_result->num_rows > 0) {
            $error = 'Username or email already exists.';
        } else {
            $hashed_password = password_hash($password, PASSWORD_DEFAULT);
            $role = 'student';

            $stmt = $conn->prepare("INSERT INTO users (full_name, username, email, password, role, created_at) VALUES (?, ?, ?, ?, ?, NOW())");
            $stmt->bind_param("sssss", $full_name, $username, $email, $hashed_password, $role);

            if ($stmt->execute()) {
                header("Location: login.php?registered=1");
                exit();
            } else {
                $error = 'Registration failed. Please try again.';
            }
            $stmt->close();
        }
        $check->close();
    }
}

$website_title = getWebsiteTitle();
$err_all = $error !== '' && stripos($error, 'All fields') !== false;
$err_username = $err_all || ($error !== '' && stripos($error, 'Username') !== false);
$err_email = $err_all || ($error !== '' && stripos($error, 'email') !== false);
$err_password = $err_all || ($error !== '' && (stripos($error, 'Password') !== false || stripos($error, 'Passwords') !== false));
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Create Account — <?php echo htmlspecialchars($website_title); ?></title>
    <meta name="description" content="Create a free account to start your IELTS Academic test preparation with realistic practice tests and band score tracking.">
    <?php if (function_exists('getFaviconHTML')) echo getFaviconHTML(); ?>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <link href="includes/ielts-theme.css" rel="stylesheet">
    <?php include 'includes/theme_loader.php'; ?>
    <style>
        body { background: var(--bg-body); min-height: 100vh; }
        .auth-wrapper { min-height: 100vh; display: flex; }
        .auth-panel {
            flex: 0 0 42%;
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
            top: -100px; right: -100px;
            width: 400px; height: 400px;
            background: radial-gradient(circle, rgba(212,168,67,0.12) 0%, transparent 70%);
            border-radius: 50%;
        }
        .auth-panel-content { position: relative; z-index: 1; max-width: 380px; }
        .auth-panel-content h2 { color: #fff; font-size: 1.8rem; font-weight: 800; margin-bottom: 1rem; }
        .auth-panel-content p { color: rgba(255,255,255,0.7); font-size: 0.95rem; line-height: 1.7; margin-bottom: 2rem; }
        .band-preview-mini {
            background: rgba(255,255,255,0.08);
            backdrop-filter: blur(16px);
            border: 1px solid rgba(255,255,255,0.12);
            border-radius: var(--radius-xl);
            padding: 1.5rem;
        }
        .band-preview-mini .title {
            font-size: 0.72rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.08em;
            color: rgba(255,255,255,0.5);
            margin-bottom: 1rem;
        }
        .band-bars { display: flex; flex-direction: column; gap: 0.6rem; }
        .band-bar-row {
            display: flex;
            align-items: center;
            gap: 0.75rem;
        }
        .band-bar-label {
            font-size: 0.78rem;
            color: rgba(255,255,255,0.7);
            width: 65px;
            font-weight: 500;
        }
        .band-bar-track {
            flex: 1;
            height: 8px;
            background: rgba(255,255,255,0.1);
            border-radius: 4px;
            overflow: hidden;
        }
        .band-bar-fill {
            height: 100%;
            border-radius: 4px;
            transition: width 1s var(--ease-out);
        }

        .auth-form-panel {
            flex: 1;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 2rem;
        }
        .auth-form-box { width: 100%; max-width: 420px; }
        .auth-form-box .brand {
            display: flex;
            align-items: center;
            gap: 0.5rem;
            font-family: var(--font-display);
            font-weight: 800;
            font-size: 1.3rem;
            color: var(--ielts-navy);
            text-decoration: none;
            margin-bottom: 2rem;
        }
        .auth-form-box .brand .accent { color: var(--ielts-primary); }
        .auth-form-box h1 { font-size: 1.5rem; font-weight: 800; margin-bottom: 0.35rem; }
        .auth-form-box .subtitle {
            color: var(--gray-500);
            font-size: 0.9rem;
            margin-bottom: 1.5rem;
        }
        .form-label-custom {
            display: block;
            font-weight: 600;
            font-size: 0.82rem;
            color: var(--gray-700);
            margin-bottom: 0.3rem;
        }
        .form-hint {
            font-size: 0.76rem;
            color: var(--gray-500);
            margin-top: 0.35rem;
        }
        .input-icon-wrap { position: relative; }
        .input-icon-wrap i:first-child {
            position: absolute;
            left: 0.9rem;
            top: 50%;
            transform: translateY(-50%);
            color: var(--gray-400);
            font-size: 0.85rem;
        }
        .input-icon-wrap .ielts-input { padding-left: 2.5rem; }
        .password-toggle {
            position: absolute;
            right: 0.9rem;
            top: 50%;
            transform: translateY(-50%);
            background: none;
            border: none;
            color: var(--gray-400);
            cursor: pointer;
            font-size: 0.85rem;
        }
        .form-row { display: flex; gap: 0.75rem; }
        .form-row > div { flex: 1; }
        .select-custom {
            width: 100%;
            padding: 0.65rem 1rem 0.65rem 2.5rem;
            border: 2px solid var(--gray-200);
            border-radius: var(--radius-md);
            font-family: var(--font-primary);
            font-size: 0.9rem;
            color: var(--gray-800);
            background: #fff;
            transition: all 0.2s;
            outline: none;
            -webkit-appearance: none;
        }
        .select-custom:focus {
            border-color: var(--ielts-primary);
            box-shadow: 0 0 0 3px rgba(var(--ielts-primary-rgb), 0.1);
        }

        .password-strength {
            height: 4px;
            background: var(--gray-200);
            border-radius: 2px;
            margin-top: 0.4rem;
            overflow: hidden;
        }
        .password-strength-bar {
            height: 100%;
            border-radius: 2px;
            transition: width 0.3s, background 0.3s;
            width: 0%;
        }

        @media (max-width: 768px) {
            .auth-panel { display: none; }
            .form-row { flex-direction: column; gap: 0; }
        }
    </style>
</head>
<body>
    <div class="auth-wrapper">
        <!-- Left Panel -->
        <div class="auth-panel">
            <div class="auth-panel-content">
                <h2>Start Your IELTS Preparation Journey</h2>
                <p>Create a free account and begin practicing with realistic IELTS simulations. Track your progress toward your target band score.</p>

                <div class="band-preview-mini">
                    <div class="title">Your Progress Dashboard Preview</div>
                    <div class="band-bars">
                        <div class="band-bar-row">
                            <span class="band-bar-label">Listening</span>
                            <div class="band-bar-track">
                                <div class="band-bar-fill" style="width: 82%; background: var(--section-listening);"></div>
                            </div>
                            <span style="color:#fff;font-weight:700;font-size:0.85rem;width:30px;text-align:right;">7.5</span>
                        </div>
                        <div class="band-bar-row">
                            <span class="band-bar-label">Reading</span>
                            <div class="band-bar-track">
                                <div class="band-bar-fill" style="width: 72%; background: var(--section-reading);"></div>
                            </div>
                            <span style="color:#fff;font-weight:700;font-size:0.85rem;width:30px;text-align:right;">6.5</span>
                        </div>
                        <div class="band-bar-row">
                            <span class="band-bar-label">Writing</span>
                            <div class="band-bar-track">
                                <div class="band-bar-fill" style="width: 65%; background: var(--section-writing);"></div>
                            </div>
                            <span style="color:#fff;font-weight:700;font-size:0.85rem;width:30px;text-align:right;">6.0</span>
                        </div>
                        <div class="band-bar-row">
                            <span class="band-bar-label">Speaking</span>
                            <div class="band-bar-track">
                                <div class="band-bar-fill" style="width: 78%; background: var(--section-speaking);"></div>
                            </div>
                            <span style="color:#fff;font-weight:700;font-size:0.85rem;width:30px;text-align:right;">7.0</span>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Register Form -->
        <div class="auth-form-panel">
            <div class="auth-form-box">
                <a href="index.php" class="brand">
                    IELTS<span class="accent"> Practice</span>
                </a>

                <h1>Create Your Account</h1>
                <p class="subtitle">Start preparing for IELTS Academic — it's free</p>

                <?php if ($error): ?>
                    <div class="ielts-alert error" id="registerError" role="alert" style="margin-bottom: 1rem;">
                        <i class="fas fa-circle-exclamation" aria-hidden="true"></i>
                        <?php echo htmlspecialchars($error); ?>
                    </div>
                <?php endif; ?>

                <form method="POST" action="register.php" id="registerForm">
                    <?php echo csrf_field(); ?>
                    <div class="mb-3">
                        <label class="form-label-custom" for="fullName">Full Name</label>
                        <div class="input-icon-wrap">
                            <i class="fas fa-user" aria-hidden="true"></i>
                            <input type="text" name="full_name" id="fullName" class="ielts-input" placeholder="Your full name"
                                   value="<?php echo htmlspecialchars($_POST['full_name'] ?? ''); ?>" autocomplete="name" required<?php echo $err_all ? ' aria-invalid="true" aria-describedby="registerError"' : ''; ?>>
                        </div>
                    </div>

                    <div class="form-row">
                        <div class="mb-3">
                            <label class="form-label-custom" for="username">Username</label>
                            <div class="input-icon-wrap">
                                <i class="fas fa-at" aria-hidden="true"></i>
                                <input type="text" name="username" id="username" class="ielts-input" placeholder="Choose a username"
                                       value="<?php echo htmlspecialchars($_POST['username'] ?? ''); ?>" autocomplete="username" required minlength="3"<?php echo $err_username ? ' aria-invalid="true" aria-describedby="registerError"' : ''; ?>>
                            </div>
                        </div>
                        <div class="mb-3">
                            <label class="form-label-custom" for="email">Email</label>
                            <div class="input-icon-wrap">
                                <i class="fas fa-envelope" aria-hidden="true"></i>
                                <input type="email" name="email" id="email" class="ielts-input" placeholder="you@example.com"
                                       value="<?php echo htmlspecialchars($_POST['email'] ?? ''); ?>" autocomplete="email" required<?php echo $err_email ? ' aria-invalid="true" aria-describedby="registerError"' : ''; ?>>
                            </div>
                        </div>
                    </div>

                    <div class="form-row">
                        <div class="mb-3">
                            <label class="form-label-custom" for="passwordField">Password</label>
                            <div class="input-icon-wrap">
                                <i class="fas fa-lock" aria-hidden="true"></i>
                                <input type="password" name="password" class="ielts-input" id="passwordField"
                                       placeholder="Min 8 characters" autocomplete="new-password" required minlength="8" oninput="checkStrength(this.value)" aria-describedby="passwordHelp<?php echo $err_password ? ' registerError' : ''; ?>"<?php echo $err_password ? ' aria-invalid="true"' : ''; ?>>
                                <button type="button" class="password-toggle" id="passwordToggle1" onclick="togglePassword('passwordField','pwIcon1')" aria-label="Show password" aria-pressed="false" aria-controls="passwordField">
                                    <i class="fas fa-eye" id="pwIcon1" aria-hidden="true"></i>
                                </button>
                            </div>
                            <div class="form-hint" id="passwordHelp">Use at least 8 characters.</div>
                            <div class="password-strength" role="progressbar" aria-label="Password strength" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0">
                                <div class="password-strength-bar" id="strengthBar"></div>
                            </div>
                        </div>
                        <div class="mb-3">
                            <label class="form-label-custom" for="confirmField">Confirm Password</label>
                            <div class="input-icon-wrap">
                                <i class="fas fa-lock" aria-hidden="true"></i>
                                <input type="password" name="confirm_password" class="ielts-input" id="confirmField"
                                       placeholder="Repeat password" autocomplete="new-password" required minlength="8"<?php echo $err_password ? ' aria-invalid="true" aria-describedby="registerError"' : ''; ?>>
                                <button type="button" class="password-toggle" id="passwordToggle2" onclick="togglePassword('confirmField','pwIcon2')" aria-label="Show password" aria-pressed="false" aria-controls="confirmField">
                                    <i class="fas fa-eye" id="pwIcon2" aria-hidden="true"></i>
                                </button>
                            </div>
                        </div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label-custom" for="targetBand">Target Band Score <span style="color:var(--gray-500);font-weight:400;">(optional)</span></label>
                        <div class="input-icon-wrap">
                            <i class="fas fa-bullseye" aria-hidden="true"></i>
                            <select name="target_band" id="targetBand" class="select-custom">
                                <option value="">Select your target...</option>
                                <option value="5.0">Band 5.0</option>
                                <option value="5.5">Band 5.5</option>
                                <option value="6.0">Band 6.0</option>
                                <option value="6.5">Band 6.5 (Most common)</option>
                                <option value="7.0">Band 7.0</option>
                                <option value="7.5">Band 7.5</option>
                                <option value="8.0">Band 8.0</option>
                                <option value="8.5">Band 8.5+</option>
                            </select>
                        </div>
                    </div>

                    <button type="submit" class="btn-ielts-primary ielts-w-full" style="justify-content: center; padding: 0.8rem; font-size: 0.95rem; border-radius: var(--radius-md); margin-top: 0.5rem;">
                        <i class="fas fa-rocket"></i> Create Account
                    </button>
                </form>

                <div style="text-align:center;margin-top:1.25rem;">
                    <p style="font-size: 0.9rem; color: var(--gray-600);">
                        Already have an account?
                        <a href="login.php" style="font-weight: 600;">Sign in</a>
                    </p>
                </div>

                <div style="margin-top: 1.5rem; text-align: center;">
                    <a href="index.php" style="font-size: 0.82rem; color: var(--gray-400);">
                        <i class="fas fa-arrow-left"></i> Back to homepage
                    </a>
                </div>
            </div>
        </div>
    </div>

    <script>
        function togglePassword(fieldId, iconId) {
            const field = document.getElementById(fieldId);
            const icon = document.getElementById(iconId);
            const btn = icon.closest('button');
            const show = field.type === 'password';
            field.type = show ? 'text' : 'password';
            icon.className = show ? 'fas fa-eye-slash' : 'fas fa-eye';
            if (btn) {
                btn.setAttribute('aria-label', show ? 'Hide password' : 'Show password');
                btn.setAttribute('aria-pressed', show ? 'true' : 'false');
            }
        }

        function checkStrength(pw) {
            const bar = document.getElementById('strengthBar');
            let strength = 0;
            if (pw.length >= 8) strength++;
            if (pw.length >= 10) strength++;
            if (/[A-Z]/.test(pw)) strength++;
            if (/[0-9]/.test(pw)) strength++;
            if (/[^A-Za-z0-9]/.test(pw)) strength++;

            const percent = Math.min(100, (strength / 5) * 100);
            const colors = ['#DC2626', '#EF4444', '#F59E0B', '#22C55E', '#16A34A'];
            bar.style.width = percent + '%';
            bar.style.background = colors[strength - 1] || '#DC2626';
            if (bar.parentElement) {
                bar.parentElement.setAttribute('aria-valuenow', String(Math.round(percent)));
            }
        }
    </script>
</body>
</html>
