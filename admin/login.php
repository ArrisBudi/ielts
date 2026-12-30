<?php
require_once '../includes/security.php';
start_secure_session();
require_once '../includes/config.php';
require_once '../includes/settings.php';

// Get website settings
$website_title = getWebsiteTitle();
$website_logo = getWebsiteLogo();

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    if (!csrf_verify()) {
        $error = "Invalid session token. Please refresh the page and try again.";
    } elseif (login_throttle_is_locked()) {
        $error = "Too many failed attempts. Please try again later.";
    } else {
        $username = $_POST['username'] ?? '';
        $password = $_POST['password'] ?? '';

        $stmt = $conn->prepare("SELECT id_user as id, username, password, full_name, role FROM users WHERE username = ? AND role = 'admin'");
        $stmt->bind_param("s", $username);
        $stmt->execute();
        $result = $stmt->get_result();

        if ($result->num_rows === 1) {
            $user = $result->fetch_assoc();
            if (password_verify($password, $user['password'])) {
                session_regenerate_id(true);
                login_throttle_clear();
                $_SESSION['user_id'] = $user['id'];
                $_SESSION['username'] = $user['username'];
                $_SESSION['full_name'] = $user['full_name'];
                $_SESSION['role'] = $user['role'];

                header("Location: index.php");
                exit();
            } else {
                login_throttle_record_failure();
                $error = "Invalid admin credentials.";
            }
        } else {
            login_throttle_record_failure();
            $error = "Invalid admin credentials.";
        }
        $stmt->close();
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Login - <?php echo htmlspecialchars($website_title); ?></title>
    <?php echo getFaviconHTML(); ?>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <link href="../includes/ielts-theme.css" rel="stylesheet">
    <?php include __DIR__ . "/../includes/theme_loader.php"; ?>
    <style>
        /* IELTS Admin Login */
        body {
            background: linear-gradient(135deg, #0F1D33 0%, #1B365D 40%, #2FB9C3 100%);
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 1.5rem;
            position: relative;
            overflow: hidden;
        }
        body::before {
            content: '';
            position: absolute;
            top: -20%;
            right: -10%;
            width: 500px;
            height: 500px;
            background: radial-gradient(circle, rgba(47,185,195,0.2) 0%, transparent 70%);
            border-radius: 50%;
            pointer-events: none;
        }
        body::after {
            content: '';
            position: absolute;
            bottom: -15%;
            left: -5%;
            width: 400px;
            height: 400px;
            background: radial-gradient(circle, rgba(212,168,67,0.12) 0%, transparent 70%);
            border-radius: 50%;
            pointer-events: none;
        }

        .admin-card {
            background: rgba(255,255,255,0.97);
            backdrop-filter: blur(20px);
            -webkit-backdrop-filter: blur(20px);
            border-radius: 20px;
            padding: 2.5rem;
            width: 100%;
            max-width: 420px;
            box-shadow: 0 25px 60px -12px rgba(0, 0, 0, 0.3);
            border-top: 4px solid #2FB9C3;
            animation: slideDown 0.6s cubic-bezier(0.16, 1, 0.3, 1);
            position: relative;
            z-index: 1;
        }

        @keyframes slideDown {
            from { opacity: 0; transform: translateY(-24px); }
            to { opacity: 1; transform: translateY(0); }
        }

        .logo-box {
            width: 68px;
            height: 68px;
            background: linear-gradient(135deg, #E8F8F9, #D4F4F7);
            color: #2FB9C3;
            border-radius: 18px;
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto 1rem;
            font-size: 1.75rem;
            box-shadow: 0 4px 12px rgba(47,185,195,0.2);
        }

        .btn-admin {
            background: linear-gradient(135deg, #2FB9C3 0%, #27A2AC 100%);
            color: white;
            border-radius: 999px;
            padding: 0.8rem 1.25rem;
            font-size: 0.95rem;
            font-weight: 600;
            border: none;
            width: 100%;
            transition: all 0.3s cubic-bezier(0.16, 1, 0.3, 1);
            box-shadow: 0 4px 16px rgba(47,185,195,0.3);
        }
        .btn-admin:hover {
            background: linear-gradient(135deg, #27A2AC 0%, #1B8F98 100%);
            transform: translateY(-2px);
            box-shadow: 0 6px 20px rgba(47,185,195,0.4);
        }

        .form-group {
            position: relative;
            margin-bottom: 1.25rem;
        }
        .form-icon {
            position: absolute;
            left: 1rem;
            top: 50%;
            transform: translateY(-50%);
            color: #94a3b8;
            transition: color 0.2s;
        }
        .form-group:focus-within .form-icon {
            color: #2FB9C3;
        }
        .ielts-form-control {
            width: 100%;
            padding: 0.75rem 1rem 0.75rem 2.75rem;
            border: 2px solid #e2e8f0;
            border-radius: 12px;
            font-family: var(--font-primary);
            font-size: 0.95rem;
            color: #1e293b;
            background: #f8fafc;
            transition: all 0.2s;
            outline: none;
        }
        .ielts-form-control:focus {
            background: white;
            border-color: #2FB9C3;
            box-shadow: 0 0 0 3px rgba(47, 185, 195, 0.12);
        }
        .ielts-form-control::placeholder {
            color: #94a3b8;
        }
    </style>
</head>
<body>

    <div class="admin-card">
        <div style="text-align:center; margin-bottom:2rem;">
            <div class="logo-box">
                <i class="fas fa-user-shield"></i>
            </div>
            <h2 style="font-size:1.5rem; font-weight:700; color:#0f172a; margin-bottom:0.25rem;">IELTS Admin Portal</h2>
            <p style="color:#64748b; font-size:0.9rem; margin:0;">Assessment Management System</p>
        </div>

        <?php if (isset($error)): ?>
            <div class="ielts-alert error" style="margin-bottom:1.5rem;">
                <i class="fas fa-lock"></i><?php echo htmlspecialchars($error); ?>
            </div>
        <?php endif; ?>

        <form action="login.php" method="POST">
            <?php echo csrf_field(); ?>
            <div class="form-group">
                <i class="fas fa-user-tag form-icon"></i>
                <input type="text" class="ielts-form-control" name="username" placeholder="Admin Username" required>
            </div>

            <div class="form-group">
                <i class="fas fa-key form-icon"></i>
                <input type="password" class="ielts-form-control" name="password" placeholder="Admin Password" required>
            </div>

            <button type="submit" class="btn-admin">
                <i class="fas fa-sign-in-alt" style="margin-right:0.5rem;"></i> Access Dashboard
            </button>
        </form>

        <div style="margin-top:2rem; padding-top:1.5rem; border-top:1px solid #f1f5f9; text-align:center;">
            <a href="../login.php" style="color:#64748b; font-size:0.85rem; text-decoration:none; display:inline-flex; align-items:center; transition:color 0.2s;">
                <i class="fas fa-arrow-left" style="margin-right:0.4rem;"></i> Return to Student Login
            </a>
        </div>
    </div>

    <!-- Simple Footer for Admin Context -->
    <div style="position:fixed; bottom:1rem; width:100%; text-align:center; color:rgba(255,255,255,0.3); font-size:0.75rem;">
        &copy; <?php echo date('Y'); ?> <?php echo htmlspecialchars($website_title); ?> System
    </div>

</body>
</html>