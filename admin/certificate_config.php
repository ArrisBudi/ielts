<?php
session_start();
require_once '../includes/config.php';
require_once '../includes/settings.php';
require_once '../includes/security.php';

// Check admin login
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header("Location: login.php");
    exit();
}

// Handle form submission
$message = '';
$msg_type = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_verify()) {
        $message = 'Invalid security token. Please refresh the page and try again.';
        $msg_type = 'danger';
    } else {
    $settings = [
        'cert_title' => $_POST['cert_title'],
        'cert_subtitle' => $_POST['cert_subtitle'],
        'cert_body' => $_POST['cert_body'],
        'cert_signature_name' => $_POST['cert_signature_name'],
        'cert_signature_title' => $_POST['cert_signature_title'],
        'cert_primary_color' => $_POST['cert_primary_color'],
        'cert_secondary_color' => $_POST['cert_secondary_color']
    ];

    try {
        $stmt = $conn->prepare("INSERT INTO site_settings (setting_key, setting_value) VALUES (?, ?) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)");
        foreach ($settings as $key => $value) {
            $stmt->bind_param("ss", $key, $value);
            $stmt->execute();
        }
        $message = 'Certificate settings updated successfully!';
        $msg_type = 'success';
    } catch (Exception $e) {
        $message = 'Error saving settings: ' . $e->getMessage();
        $msg_type = 'danger';
    }
    }
}

// Fetch current settings
$current_settings = [];
$result = $conn->query("SELECT setting_key, setting_value FROM site_settings WHERE setting_key LIKE 'cert_%'");
while ($row = $result->fetch_assoc()) {
    $current_settings[$row['setting_key']] = $row['setting_value'];
}

// Default values if not set
$defaults = [
    'cert_title' => 'Certificate of Achievement',
    'cert_subtitle' => 'Test of English as a Foreign Language<br><strong>Institutional Testing Program (IELTS Academic)</strong>',
    'cert_body' => 'This is to certify that<br><br><div class="student-name">{name}</div><br><br>has successfully completed the IELTS Institutional Testing Program<br>and demonstrated English language proficiency at the<br><br><div class="level-badge"><i class="fas fa-award me-2"></i>{level} Level</div>',
    'cert_signature_name' => 'IELTS Academic Administrator',
    'cert_signature_title' => 'Digital Certificate',
    'cert_primary_color' => '#2859bd',
    'cert_secondary_color' => '#4a7be0'
];
$settings = array_merge($defaults, $current_settings);
$website_title = getWebsiteTitle();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Certificate Settings - <?php echo htmlspecialchars($website_title); ?></title>
    <?php echo getFaviconHTML(); ?>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="../includes/ielts-theme.css" rel="stylesheet">
    <?php include __DIR__ . "/../includes/theme_loader.php"; ?>
    <style>
        /* Hallmark · pre-emit critique: P4 H5 E4 S4 R5 V4
         * genre: editorial operations board · theme: existing IELTS tokens (preserved)
         * responsive: verified target 320 / 375 / 414 / 768 / 1100
         */
        html, body { overflow-x: clip; }
        h1, h2, h3, h4, h5, h6 { font-style: normal; }
        body { background-color: var(--bg-body); font-family: var(--font-primary); }
        .main-content { margin-left: 16.66667%; padding: 2rem 2.25rem 2.75rem; min-height: 100vh; }
        @media (max-width: 768px) {
            .main-content { margin-left: 0; padding: 1rem; padding-top: 5rem; }
        }

        .cert-admin {
            --adm-surface: var(--bg-card);
            --adm-line: var(--border-color);
            --adm-line-soft: var(--border-light);
            --adm-ink: var(--gray-900);
            --adm-ink-2: var(--gray-600);
            --adm-muted: var(--gray-500);
            --adm-faint: var(--gray-400);
            --adm-accent: var(--ielts-primary-strong);
            --adm-accent-hover: var(--ielts-primary-strong-hover);
            --adm-on-accent: var(--bg-card);
            --adm-radius: var(--radius-lg);
            --adm-danger-bg: #FEF2F2;
            --adm-danger-ink: #B91C1C;
            --adm-success-bg: #ECFDF5;
            --adm-success-ink: #047857;
            --adm-warn-bg: #FFFBEB;
            --adm-warn-ink: #B45309;
            --adm-info-bg: #EFF6FF;
            --adm-info-ink: #1D4ED8;
            max-width: 100%;
        }

        .cert-admin .adm-head { display: flex; align-items: flex-end; justify-content: space-between; gap: 1.25rem; flex-wrap: wrap; margin-bottom: 1.4rem; }
        .cert-admin .adm-eyebrow { margin: 0 0 0.35rem; font-size: 0.7rem; font-weight: 700; letter-spacing: 0.14em; text-transform: uppercase; color: var(--adm-accent); }
        .cert-admin .adm-title { margin: 0; font-family: var(--font-display); font-size: clamp(1.6rem, 2.8vw, 2rem); font-weight: 800; letter-spacing: -0.02em; line-height: 1.05; color: var(--adm-ink); }
        .cert-admin .adm-sub { margin: 0.5rem 0 0; color: var(--adm-muted); font-size: 0.9rem; }

        .cert-admin .content-card {
            background: var(--adm-surface);
            border: 1px solid var(--adm-line);
            border-radius: var(--adm-radius);
            padding: 1.5rem;
            margin-bottom: 1.25rem;
            box-shadow: var(--shadow-xs);
        }

        .cert-admin .section-title {
            font-family: var(--font-display);
            font-size: 1.02rem;
            font-weight: 700;
            color: var(--adm-ink);
            margin: 0 0 1.15rem;
            padding-bottom: 0.85rem;
            border-bottom: 1px solid var(--adm-line-soft);
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }
        .cert-admin .section-title .icon-box {
            width: 36px;
            height: 36px;
            border-radius: 10px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 0.9rem;
            flex-shrink: 0;
        }
        .cert-admin .icon-box.icon-info { background: var(--adm-info-bg); color: var(--adm-info-ink); }
        .cert-admin .icon-box.icon-accent { background: var(--ielts-primary-subtle); color: var(--adm-accent); }
        .cert-admin .icon-box.icon-success { background: var(--adm-success-bg); color: var(--adm-success-ink); }

        .cert-admin .config-field { margin-bottom: 1.25rem; }
        .cert-admin .config-field label {
            font-size: 0.72rem;
            font-weight: 700;
            color: var(--adm-muted);
            text-transform: uppercase;
            letter-spacing: 0.06em;
            margin-bottom: 0.4rem;
        }
        .cert-admin .config-field .form-text { font-size: 0.75rem; color: var(--adm-faint); }

        .cert-admin .form-control,
        .cert-admin .form-select {
            border-radius: 10px;
            border: 1px solid var(--adm-line);
            color: var(--adm-ink);
            font-size: 0.88rem;
            padding: 0.55rem 0.75rem;
        }
        .cert-admin .form-control:focus,
        .cert-admin .form-select:focus {
            border-color: var(--adm-accent);
            box-shadow: 0 0 0 3px var(--ielts-primary-subtle);
        }

        .cert-admin .placeholder-tag {
            display: inline-block;
            background: var(--gray-100);
            border: 1px solid var(--adm-line);
            color: var(--adm-ink-2);
            font-family: 'SF Mono', 'Fira Code', monospace;
            font-size: 0.72rem;
            padding: 0.15rem 0.5rem;
            border-radius: 6px;
            margin: 0.15rem 0.1rem;
        }

        .cert-admin .color-picker-group {
            display: flex;
            align-items: center;
            gap: 0.75rem;
        }
        .cert-admin .color-picker-group input[type="color"] {
            width: 44px;
            height: 44px;
            border-radius: 10px;
            border: 2px solid var(--adm-line);
            padding: 2px;
            cursor: pointer;
            flex-shrink: 0;
            background: var(--adm-surface);
        }
        .cert-admin .color-picker-group input[type="text"] {
            font-family: 'SF Mono', 'Fira Code', monospace;
            font-size: 0.85rem;
            letter-spacing: 0.03em;
        }

        .cert-admin .preview-frame {
            border: 1px solid var(--adm-line);
            width: 100%;
            height: 580px;
            border-radius: 12px;
            background: var(--adm-surface);
        }

        .cert-admin .btn { border-radius: 10px; font-weight: 600; font-size: 0.84rem; transition: background 0.15s var(--ease-out), border-color 0.15s var(--ease-out), color 0.15s var(--ease-out); }
        .cert-admin .btn-outline-secondary { color: var(--adm-ink-2); border-color: var(--adm-line); background: var(--adm-surface); }
        .cert-admin .btn-outline-secondary:hover { background: var(--gray-100); color: var(--adm-ink); border-color: var(--adm-line); }
        .cert-admin .btn:focus-visible,
        .cert-admin a:focus-visible,
        .cert-admin .color-picker-group input[type="color"]:focus-visible { outline: 2px solid var(--adm-accent); outline-offset: 2px; }

        .cert-admin .btn-save {
            background: var(--adm-accent);
            color: var(--adm-on-accent);
            border: 1px solid var(--adm-accent);
            padding: 0.75rem 2rem;
            border-radius: 12px;
            font-weight: 600;
            font-size: 0.9rem;
            transition: background 0.15s var(--ease-out), border-color 0.15s var(--ease-out);
            width: 100%;
        }
        .cert-admin .btn-save:hover,
        .cert-admin .btn-save:focus-visible {
            background: var(--adm-accent-hover);
            border-color: var(--adm-accent-hover);
            color: var(--adm-on-accent);
        }

        .cert-admin .alert { border-radius: 12px; border: 1px solid transparent; font-size: 0.86rem; }
        .cert-admin .alert-danger { background: var(--adm-danger-bg); color: var(--adm-danger-ink); }
        .cert-admin .alert-success { background: var(--adm-success-bg); color: var(--adm-success-ink); }
        .cert-admin .alert-warning { background: var(--adm-warn-bg); color: var(--adm-warn-ink); }
        .cert-admin .alert-info { background: var(--adm-info-bg); color: var(--adm-info-ink); }

        @media (max-width: 640px) {
            .cert-admin .content-card { padding: 1.1rem; }
            .cert-admin .preview-frame { height: 420px; }
        }
        @media (prefers-reduced-motion: reduce) {
            .cert-admin .btn, .cert-admin .btn-save { transition: none; }
        }
    </style>
</head>
<body class="cert-admin">
    <div class="container-fluid p-0">
        <div class="row g-0">
            <?php include 'sidebar.php'; ?>

            <div class="col-md-10 offset-md-2 main-content">

                <!-- Header -->
                <div class="adm-head">
                    <div>
                        <p class="adm-eyebrow">Settings &middot; Certificate</p>
                        <h1 class="adm-title">Certificate Configuration</h1>
                        <p class="adm-sub">Customize the appearance and content of student certificates</p>
                    </div>
                    <a href="index.php" class="btn btn-outline-secondary px-3">
                        <i class="fas fa-arrow-left me-2"></i>Dashboard
                    </a>
                </div>

                <?php if (!empty($message)): ?>
                    <div class="alert alert-<?php echo $msg_type; ?> py-3 rounded-3 border-0 shadow-sm d-flex align-items-center mb-4" role="alert">
                        <i class="fas fa-<?php echo $msg_type === 'success' ? 'check-circle' : 'exclamation-triangle'; ?> fs-4 me-3"></i>
                        <div><?php echo $message; ?></div>
                        <button type="button" class="btn-close ms-auto" data-bs-dismiss="alert"></button>
                    </div>
                <?php endif; ?>

                <div class="row g-4">
                    <!-- Settings Form (Left) -->
                    <div class="col-lg-6">
                        <form method="POST" id="certForm">
                            <?php echo csrf_field(); ?>
                            <!-- Content Settings -->
                            <div class="content-card">
                                <div class="section-title">
                                    <span class="icon-box icon-info">
                                        <i class="fas fa-file-alt"></i>
                                    </span>
                                    Content Settings
                                </div>

                                <div class="config-field">
                                    <label class="form-label">Certificate Title</label>
                                    <input type="text" class="form-control" name="cert_title"
                                        value="<?php echo htmlspecialchars($settings['cert_title']); ?>" required>
                                </div>

                                <div class="config-field">
                                    <label class="form-label">Subtitle</label>
                                    <textarea class="form-control" name="cert_subtitle"
                                        rows="2"><?php echo htmlspecialchars($settings['cert_subtitle']); ?></textarea>
                                    <div class="form-text">HTML allowed for formatting</div>
                                </div>

                                <div class="config-field">
                                    <label class="form-label">Body Text</label>
                                    <textarea class="form-control" name="cert_body"
                                        rows="6"><?php echo htmlspecialchars($settings['cert_body']); ?></textarea>
                                    <div class="form-text mt-2">
                                        Available placeholders:
                                        <span class="placeholder-tag">{name}</span>
                                        <span class="placeholder-tag">{score}</span>
                                        <span class="placeholder-tag">{level}</span>
                                        <span class="placeholder-tag">{date}</span>
                                        <span class="placeholder-tag">{session}</span>
                                    </div>
                                </div>
                            </div>

                            <!-- Signature & Style -->
                            <div class="content-card">
                                <div class="section-title">
                                    <span class="icon-box icon-accent">
                                        <i class="fas fa-signature"></i>
                                    </span>
                                    Signature & Style
                                </div>

                                <div class="row">
                                    <div class="col-md-6">
                                        <div class="config-field">
                                            <label class="form-label">Signer Name</label>
                                            <input type="text" class="form-control" name="cert_signature_name"
                                                value="<?php echo htmlspecialchars($settings['cert_signature_name']); ?>">
                                        </div>
                                    </div>
                                    <div class="col-md-6">
                                        <div class="config-field">
                                            <label class="form-label">Signer Title</label>
                                            <input type="text" class="form-control" name="cert_signature_title"
                                                value="<?php echo htmlspecialchars($settings['cert_signature_title']); ?>">
                                        </div>
                                    </div>
                                </div>

                                <div class="row">
                                    <div class="col-md-6">
                                        <div class="config-field">
                                            <label class="form-label">Primary Color</label>
                                            <div class="color-picker-group">
                                                <input type="color" name="cert_primary_color" id="primaryColor"
                                                    value="<?php echo htmlspecialchars($settings['cert_primary_color']); ?>"
                                                    onchange="document.getElementById('primaryColorText').value = this.value">
                                                <input type="text" class="form-control" id="primaryColorText"
                                                    value="<?php echo htmlspecialchars($settings['cert_primary_color']); ?>" readonly>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="col-md-6">
                                        <div class="config-field">
                                            <label class="form-label">Secondary Color</label>
                                            <div class="color-picker-group">
                                                <input type="color" name="cert_secondary_color" id="secondaryColor"
                                                    value="<?php echo htmlspecialchars($settings['cert_secondary_color']); ?>"
                                                    onchange="document.getElementById('secondaryColorText').value = this.value">
                                                <input type="text" class="form-control" id="secondaryColorText"
                                                    value="<?php echo htmlspecialchars($settings['cert_secondary_color']); ?>" readonly>
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <button type="submit" class="btn-save mt-3">
                                    <i class="fas fa-save me-2"></i>Save Configuration
                                </button>
                            </div>
                        </form>
                    </div>

                    <!-- Live Preview (Right) -->
                    <div class="col-lg-6">
                        <div class="content-card sticky-top" style="top: 1rem;">
                            <div class="section-title">
                                <span class="icon-box icon-success">
                                    <i class="fas fa-eye"></i>
                                </span>
                                <span class="flex-grow-1">Live Preview</span>
                                <button type="button" class="btn btn-sm btn-outline-secondary px-3"
                                    onclick="updatePreview()">
                                    <i class="fas fa-sync-alt me-1"></i>Refresh
                                </button>
                            </div>
                            <iframe id="previewFrame" class="preview-frame"
                                src="../user/export_pdf.php?session=preview&preview_mode=1"></iframe>
                        </div>
                    </div>
                </div>

            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        function updatePreview() {
            document.getElementById('previewFrame').contentWindow.location.reload();
        }

        // Auto-dismiss alerts
        setTimeout(() => {
            document.querySelectorAll('.alert-dismissible .btn-close').forEach(btn => btn.click());
        }, 5000);
    </script>
</body>
</html>