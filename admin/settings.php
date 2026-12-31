<?php
session_start();
require_once '../includes/config.php';
require_once '../includes/settings.php';
require_once '../includes/security.php';

// Get website settings
$website_title = getWebsiteTitle();

// Check if user is logged in and is admin
if (!isset($_SESSION['user_id']) || !isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
    header("Location: login.php");
    exit();
}

$error = '';
$success = '';

// Create settings table if it doesn't exist
$conn->query("CREATE TABLE IF NOT EXISTS site_settings (
    id INT AUTO_INCREMENT PRIMARY KEY,
    setting_key VARCHAR(100) UNIQUE NOT NULL,
    setting_value TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
)");

// Function to get setting value
function getSetting($key, $default = '')
{
    global $conn;
    $stmt = $conn->prepare("SELECT setting_value FROM site_settings WHERE setting_key = ?");
    $stmt->bind_param("s", $key);
    $stmt->execute();
    $result = $stmt->get_result();
    if ($result->num_rows > 0) {
        return $result->fetch_assoc()['setting_value'];
    }
    return $default;
}

// Function to save setting
function saveSetting($key, $value)
{
    global $conn;
    $stmt = $conn->prepare("INSERT INTO site_settings (setting_key, setting_value) VALUES (?, ?) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)");
    $stmt->bind_param("ss", $key, $value);
    return $stmt->execute();
}

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    if (!csrf_verify()) {
        $error = "Invalid security token. Please refresh the page and try again.";
    } elseif (isset($_POST['action'])) {
        if ($_POST['action'] == 'update_settings') {
            $website_title = trim($_POST['website_title']);

            if (empty($website_title)) {
                $error = "Website title is required.";
            } else {
                // Save website title
                if (saveSetting('website_title', $website_title)) {
                    $success = "Website title updated successfully!";
                } else {
                    $error = "Failed to update website title.";
                }
            }
        } elseif ($_POST['action'] == 'upload_logo') {
            if (isset($_FILES['logo'])) {
                $upload_error = $_FILES['logo']['error'];

                if ($upload_error == 0) {
                    $upload_dir = '../uploads/settings/';

                    // Create directory if it doesn't exist
                    if (!file_exists($upload_dir)) {
                        mkdir($upload_dir, 0755, true);
                    }

                    $file_extension = strtolower(pathinfo($_FILES['logo']['name'], PATHINFO_EXTENSION));
                    $allowed_extensions = ['jpg', 'jpeg', 'png', 'gif', 'webp', 'ico'];

                    if (in_array($file_extension, $allowed_extensions) && is_valid_image_upload($_FILES['logo']['tmp_name'], $file_extension, $allowed_extensions)) {
                        // Check file size (max 2MB)
                        if ($_FILES['logo']['size'] <= 2 * 1024 * 1024) {
                            $file_name = 'logo.' . $file_extension;
                            $file_path = $upload_dir . $file_name;

                            // Delete old logo if exists
                            $old_logo = getSetting('website_logo');
                            if (!empty($old_logo) && file_exists('../' . $old_logo)) {
                                unlink('../' . $old_logo);
                            }

                            if (move_uploaded_file($_FILES['logo']['tmp_name'], $file_path)) {
                                $relative_path = 'uploads/settings/' . $file_name;
                                if (saveSetting('website_logo', $relative_path)) {
                                    $success = "Logo uploaded successfully! File: " . $file_name;
                                } else {
                                    $error = "Failed to save logo path to database.";
                                }
                            } else {
                                $error = "Failed to upload logo file. Check directory permissions.";
                            }
                        } else {
                            $error = "Logo file size must be less than 2MB. Current size: " . round($_FILES['logo']['size'] / 1024 / 1024, 2) . "MB";
                        }
                    } else {
                        $error = "Invalid file type: .$file_extension. Only JPG, JPEG, PNG, GIF, WEBP, and ICO files are allowed.";
                    }
                } else {
                    $upload_errors = [
                        1 => 'File too large (exceeds upload_max_filesize)',
                        2 => 'File too large (exceeds MAX_FILE_SIZE)',
                        3 => 'File only partially uploaded',
                        4 => 'No file was uploaded',
                        6 => 'Missing temporary folder',
                        7 => 'Failed to write file to disk',
                        8 => 'File upload stopped by extension'
                    ];
                    $error = "Upload error: " . ($upload_errors[$upload_error] ?? "Unknown error ($upload_error)");
                }
            } else {
                $error = "No file selected for upload.";
            }
        } elseif ($_POST['action'] == 'upload_favicon') {
            if (isset($_FILES['favicon'])) {
                $upload_error = $_FILES['favicon']['error'];

                if ($upload_error == 0) {
                    $upload_dir = '../uploads/settings/';

                    // Create directory if it doesn't exist
                    if (!file_exists($upload_dir)) {
                        mkdir($upload_dir, 0755, true);
                    }

                    $file_extension = strtolower(pathinfo($_FILES['favicon']['name'], PATHINFO_EXTENSION));
                    $allowed_extensions = ['ico', 'png', 'jpg', 'jpeg', 'gif', 'webp'];

                    if (in_array($file_extension, $allowed_extensions) && is_valid_image_upload($_FILES['favicon']['tmp_name'], $file_extension, $allowed_extensions)) {
                        // Check file size (max 1MB)
                        if ($_FILES['favicon']['size'] <= 1024 * 1024) {
                            $file_name = 'favicon.' . $file_extension;
                            $file_path = $upload_dir . $file_name;

                            // Delete old favicon if exists
                            $old_favicon = getSetting('website_favicon');
                            if (!empty($old_favicon) && file_exists('../' . $old_favicon)) {
                                unlink('../' . $old_favicon);
                            }

                            if (move_uploaded_file($_FILES['favicon']['tmp_name'], $file_path)) {
                                $relative_path = 'uploads/settings/' . $file_name;
                                if (saveSetting('website_favicon', $relative_path)) {
                                    $success = "Favicon uploaded successfully! File: " . $file_name;
                                } else {
                                    $error = "Failed to save favicon path to database.";
                                }
                            } else {
                                $error = "Failed to upload favicon file. Check directory permissions.";
                            }
                        } else {
                            $error = "Favicon file size must be less than 1MB. Current size: " . round($_FILES['favicon']['size'] / 1024 / 1024, 2) . "MB";
                        }
                    } else {
                        $error = "Invalid file type: .$file_extension. Only ICO, PNG, JPG, JPEG, GIF, and WEBP files are allowed.";
                    }
                } else {
                    $upload_errors = [
                        1 => 'File too large (exceeds upload_max_filesize)',
                        2 => 'File too large (exceeds MAX_FILE_SIZE)',
                        3 => 'File only partially uploaded',
                        4 => 'No file was uploaded',
                        6 => 'Missing temporary folder',
                        7 => 'Failed to write file to disk',
                        8 => 'File upload stopped by extension'
                    ];
                    $error = "Upload error: " . ($upload_errors[$upload_error] ?? "Unknown error ($upload_error)");
                }
            } else {
                $error = "No file selected for upload.";
            }
        } elseif ($_POST['action'] == 'update_theme') {
            $theme_keys = [
                'theme_primary', 'theme_primary_hover', 'theme_primary_light',
                'theme_primary_dark', 'theme_accent', 'theme_body_bg',
                'theme_hero_start', 'theme_hero_end', 'theme_navbar_bg', 'theme_footer_bg'
            ];
            $all_ok = true;
            foreach ($theme_keys as $key) {
                if (isset($_POST[$key]) && !empty(trim($_POST[$key]))) {
                    if (!saveSetting($key, trim($_POST[$key]))) {
                        $all_ok = false;
                    }
                }
            }
            $success = $all_ok ? 'Theme colors updated successfully!' : 'Some theme settings failed to save.';
        } elseif ($_POST['action'] == 'reset_theme') {
            $defaults = [
                'theme_primary' => '#1e40af', 'theme_primary_hover' => '#1d4ed8',
                'theme_primary_light' => '#3b82f6', 'theme_primary_dark' => '#0f172a',
                'theme_accent' => '#ffac00', 'theme_body_bg' => '#f0f4ff',
                'theme_hero_start' => '#0f172a', 'theme_hero_end' => '#1e40af',
                'theme_navbar_bg' => 'rgba(255,255,255,0.97)', 'theme_footer_bg' => '#0f172a',
            ];
            foreach ($defaults as $key => $val) {
                saveSetting($key, $val);
            }
            $success = 'Theme colors reset to defaults!';
        }
    }
}

// Get current settings
$current_title = getSetting('website_title', 'IELTS Academic System');
$current_logo = getSetting('website_logo');
$current_favicon = getSetting('website_favicon');

// Get theme colors
$theme = getThemeColors();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Settings - <?php echo htmlspecialchars($website_title); ?></title>
    <?php echo getFaviconHTML(); ?>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="../includes/ielts-theme.css" rel="stylesheet">
    <?php include __DIR__ . "/../includes/theme_loader.php"; ?>
    <style>
        html, body { overflow-x: clip; }
        body.settings-page { background-color: var(--bg-body); font-family: var(--font-primary); }
        .settings-page .main-content { margin-left: 16.66667%; padding: 2rem 2.25rem 2.75rem; min-height: 100vh; }
        @media (max-width: 768px) {
            .settings-page .main-content { margin-left: 0; padding: 1rem; padding-top: 5rem; }
        }

        .settings-page {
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
            --adm-warn-ink: #92400E;
            --adm-info-bg: var(--section-listening-bg);
            --adm-info-ink: var(--section-listening);
            max-width: 100%;
        }

        .settings-page .adm-head { display: flex; align-items: flex-end; justify-content: space-between; gap: 1.25rem; flex-wrap: wrap; margin-bottom: 1.4rem; }
        .settings-page .adm-eyebrow { margin: 0 0 0.35rem; font-size: 0.7rem; font-weight: 700; letter-spacing: 0.14em; text-transform: uppercase; color: var(--adm-accent); }
        .settings-page .adm-title { margin: 0; font-family: var(--font-display); font-size: clamp(1.6rem, 2.8vw, 2rem); font-weight: 800; letter-spacing: -0.02em; line-height: 1.05; color: var(--adm-ink); }
        .settings-page .adm-sub { margin: 0.5rem 0 0; color: var(--adm-muted); font-size: 0.9rem; }

        .settings-page .content-card { background: var(--adm-surface); border: 1px solid var(--adm-line); border-radius: var(--adm-radius); padding: 1.5rem; margin-bottom: 1.25rem; box-shadow: var(--shadow-xs); }
        .settings-page .section-title { display: flex; align-items: center; gap: 0.6rem; font-family: var(--font-display); font-size: 1.02rem; font-weight: 700; font-style: normal; color: var(--adm-ink); margin: 0 0 1.15rem; padding-bottom: 0.85rem; border-bottom: 1px solid var(--adm-line-soft); }
        .settings-page .section-title .icon-box { width: 36px; height: 36px; border-radius: 10px; display: inline-flex; align-items: center; justify-content: center; font-size: 0.9rem; flex-shrink: 0; }
        .settings-page .icon-box.blue { background: var(--section-listening-bg); color: var(--section-listening); }
        .settings-page .icon-box.violet { background: var(--section-writing-bg); color: var(--section-writing); }
        .settings-page .icon-box.amber { background: var(--section-speaking-bg); color: var(--section-speaking); }
        .settings-page .icon-box.green { background: var(--section-reading-bg); color: var(--section-reading); }
        .settings-page .icon-box.gray { background: var(--gray-100); color: var(--adm-ink-2); }

        .settings-page .upload-area { border: 1.5px dashed var(--adm-line); border-radius: 12px; padding: 2rem 1.25rem; text-align: center; transition: border-color 0.2s var(--ease-out), background 0.2s var(--ease-out); cursor: pointer; background: var(--gray-50); }
        .settings-page .upload-area:hover { border-color: var(--adm-accent); background: var(--ielts-primary-subtle); }
        .settings-page .upload-area.dragover { border-color: var(--adm-accent); background: var(--ielts-primary-subtle); }
        .settings-page .upload-area:focus-visible { outline: 2px solid var(--adm-accent); outline-offset: 2px; }
        .settings-page .upload-area .upload-icon { width: 56px; height: 56px; border-radius: 14px; display: inline-flex; align-items: center; justify-content: center; font-size: 1.25rem; margin-bottom: 0.75rem; }
        .settings-page .upload-area .upload-icon.violet { background: var(--section-writing-bg); color: var(--section-writing); }
        .settings-page .upload-area .upload-icon.amber { background: var(--section-speaking-bg); color: var(--section-speaking); }

        .settings-page .preview-image { max-width: 200px; max-height: 100px; border-radius: 10px; box-shadow: var(--shadow-sm); border: 1px solid var(--adm-line); background: var(--adm-surface); }
        .settings-page .favicon-preview { width: 32px; height: 32px; border-radius: 6px; box-shadow: var(--shadow-xs); border: 1px solid var(--adm-line); background: var(--adm-surface); }

        .settings-page .current-preview { display: flex; align-items: center; gap: 1rem; padding: 0.9rem 1rem; border-radius: 10px; background: var(--gray-50); border: 1px solid var(--adm-line-soft); margin-bottom: 1rem; }

        .settings-page .info-tip { background: var(--adm-info-bg); border: 1px solid var(--adm-line-soft); border-radius: 10px; padding: 1.1rem 1.25rem; margin-bottom: 1rem; }
        .settings-page .info-tip:last-child { margin-bottom: 0; }
        .settings-page .info-tip h6 { font-size: 0.8rem; font-weight: 700; color: var(--adm-info-ink); margin-bottom: 0.6rem; }
        .settings-page .info-tip ul { margin: 0; padding-left: 1.15rem; }
        .settings-page .info-tip li { font-size: 0.78rem; color: var(--adm-ink-2); margin-bottom: 0.3rem; line-height: 1.5; }
        .settings-page .info-tip--warn { background: var(--adm-warn-bg); }
        .settings-page .info-tip--warn h6 { color: var(--adm-warn-ink); }

        .settings-page .summary-table { width: 100%; border-collapse: collapse; }
        .settings-page .summary-table td { padding: 0.7rem 0.25rem; border-bottom: 1px solid var(--adm-line-soft); font-size: 0.84rem; color: var(--adm-ink-2); vertical-align: middle; }
        .settings-page .summary-table tr:last-child td { border-bottom: none; }
        .settings-page .summary-table .label-col { font-weight: 600; color: var(--adm-faint); width: 40%; }
        .settings-page .swatch { display: inline-block; width: 16px; height: 16px; border-radius: 4px; vertical-align: middle; margin-right: 6px; border: 1px solid var(--adm-line); }
        .settings-page .summary-table code { font-size: 0.76rem; color: var(--adm-ink-2); background: var(--gray-100); padding: 0.15rem 0.4rem; border-radius: 5px; }

        .settings-page .status-pill { display: inline-flex; align-items: center; gap: 0.35rem; font-size: 0.68rem; font-weight: 700; padding: 0.25rem 0.55rem; border-radius: 6px; text-transform: uppercase; letter-spacing: 0.05em; }
        .settings-page .status-pill.uploaded { background: var(--adm-success-bg); color: var(--adm-success-ink); }
        .settings-page .status-pill.not-set { background: var(--gray-100); color: var(--adm-faint); }

        .settings-page .theme-preview { border-radius: 12px; overflow: hidden; border: 1px solid var(--adm-line); }
        .settings-page .prev-card { background: var(--adm-surface); border-radius: 10px; padding: 0.85rem; border: 1px solid var(--adm-line-soft); }
        .settings-page .prev-on-light { color: var(--adm-on-accent); }

        .settings-page .btn { border-radius: 10px; font-weight: 600; font-size: 0.84rem; transition: background 0.15s var(--ease-out), border-color 0.15s var(--ease-out), color 0.15s var(--ease-out); }
        .settings-page .btn-primary, .settings-page .btn-success { background: var(--adm-accent); border-color: var(--adm-accent); color: var(--adm-on-accent); }
        .settings-page .btn-primary:hover, .settings-page .btn-success:hover { background: var(--adm-accent-hover); border-color: var(--adm-accent-hover); color: var(--adm-on-accent); }
        .settings-page .btn-outline-secondary { color: var(--adm-ink-2); border-color: var(--adm-line); background: var(--adm-surface); }
        .settings-page .btn-outline-secondary:hover { background: var(--gray-100); color: var(--adm-ink); border-color: var(--adm-line); }
        .settings-page .btn:focus-visible,
        .settings-page a:focus-visible,
        .settings-page .form-control:focus-visible { outline: 2px solid var(--adm-accent); outline-offset: 2px; }

        .settings-page .form-control, .settings-page .form-select { border-radius: 10px; border: 1px solid var(--adm-line); color: var(--adm-ink); font-size: 0.88rem; padding: 0.55rem 0.75rem; }
        .settings-page .form-control:focus, .settings-page .form-select:focus { border-color: var(--adm-accent); box-shadow: 0 0 0 3px var(--ielts-primary-subtle); }
        .settings-page .form-label { color: var(--adm-ink-2); }
        .settings-page .form-text { color: var(--adm-faint); }
        .settings-page .input-group-text { background: var(--gray-50); border: 1px solid var(--adm-line); color: var(--adm-muted); }
        .settings-page .theme-hex { font-size: 0.82rem; background: var(--gray-50); }
        .settings-page .form-control-color { width: 48px; height: 38px; padding: 2px; border-radius: 9px; flex: 0 0 auto; }

        .settings-page .alert { border-radius: 12px; border: 1px solid transparent; font-size: 0.86rem; }
        .settings-page .alert-danger { background: var(--adm-danger-bg); color: var(--adm-danger-ink); }
        .settings-page .alert-success { background: var(--adm-success-bg); color: var(--adm-success-ink); }

        @media (max-width: 640px) {
            .settings-page .content-card { padding: 1.1rem; }
            .settings-page .adm-head { align-items: flex-start; }
            .settings-page .upload-area { padding: 1.5rem 1rem; }
        }
        @media (prefers-reduced-motion: reduce) {
            .settings-page .btn { transition: none; }
        }
    </style>
</head>
<body class="settings-page">
    <div class="container-fluid p-0">
        <div class="row g-0">
            <!-- Sidebar -->
            <?php include 'sidebar.php'; ?>

            <!-- Main Content -->
            <div class="col-md-10 offset-md-2 main-content settings-admin">

                <!-- Header -->
                <div class="adm-head">
                    <div>
                        <p class="adm-eyebrow">Operations &middot; Settings</p>
                        <h1 class="adm-title">Website Settings</h1>
                        <p class="adm-sub">Manage your website branding and appearance</p>
                    </div>
                    <a href="index.php" class="btn btn-outline-secondary px-3">
                        <i class="fas fa-arrow-left me-2"></i>Dashboard
                    </a>
                </div>

                <?php if (!empty($success)): ?>
                    <div class="alert alert-success py-3 rounded-3 border-0 shadow-sm d-flex align-items-center mb-4" role="alert">
                        <i class="fas fa-check-circle fs-4 me-3"></i>
                        <div><?php echo $success; ?></div>
                        <button type="button" class="btn-close ms-auto" data-bs-dismiss="alert"></button>
                    </div>
                <?php endif; ?>

                <?php if (!empty($error)): ?>
                    <div class="alert alert-danger py-3 rounded-3 border-0 shadow-sm d-flex align-items-center mb-4" role="alert">
                        <i class="fas fa-exclamation-triangle fs-4 me-3"></i>
                        <div><?php echo $error; ?></div>
                        <button type="button" class="btn-close ms-auto" data-bs-dismiss="alert"></button>
                    </div>
                <?php endif; ?>

                <div class="row g-4">
                    <!-- Left Column -->
                    <div class="col-lg-7">
                        <!-- Website Title -->
                        <div class="content-card">
                            <div class="section-title">
                                <span class="icon-box blue">
                                    <i class="fas fa-heading"></i>
                                </span>
                                Website Title
                            </div>
                            <p class="text-muted small mb-3">Set the main title that appears in browser tabs and page headers.</p>
                            <form method="POST">
                                <?php echo csrf_field(); ?>
                                <input type="hidden" name="action" value="update_settings">
                                <div class="input-group">
                                    <input type="text" class="form-control" id="website_title" name="website_title"
                                        value="<?php echo htmlspecialchars($current_title); ?>"
                                        placeholder="Enter website title..." required>
                                    <button type="submit" class="btn btn-primary px-4">
                                        <i class="fas fa-save me-2"></i>Save
                                    </button>
                                </div>
                                <div class="mt-2 small text-muted">
                                    <i class="fas fa-info-circle me-1"></i>Current: <strong><?php echo htmlspecialchars($current_title); ?></strong>
                                </div>
                            </form>
                        </div>

                        <!-- Website Logo -->
                        <div class="content-card">
                            <div class="section-title">
                                <span class="icon-box violet">
                                    <i class="fas fa-image"></i>
                                </span>
                                Website Logo
                            </div>
                            <p class="text-muted small mb-3">Upload your website logo. Recommended size: 200×60px or similar ratio.</p>

                            <?php if (!empty($current_logo) && file_exists('../' . $current_logo)): ?>
                                <div class="current-preview">
                                    <img src="../<?php echo htmlspecialchars($current_logo); ?>" alt="Current Logo" class="preview-image">
                                    <div>
                                        <div class="fw-semibold text-dark" style="font-size: 0.85rem;">Current Logo</div>
                                        <div class="text-muted" style="font-size: 0.75rem;"><?php echo basename($current_logo); ?></div>
                                    </div>
                                </div>
                            <?php endif; ?>

                            <form method="POST" enctype="multipart/form-data" id="logoForm">
                                <?php echo csrf_field(); ?>
                                <input type="hidden" name="action" value="upload_logo">
                                <div class="upload-area" onclick="document.getElementById('logoFile').click()">
                                    <div class="upload-icon violet">
                                        <i class="fas fa-cloud-upload-alt"></i>
                                    </div>
                                    <p class="mb-1 fw-semibold text-dark" style="font-size: 0.9rem;">Click to upload or drag and drop</p>
                                    <p class="mb-0 text-muted" style="font-size: 0.78rem;">JPG, PNG, GIF, WEBP, ICO — Max 2MB</p>
                                    <input type="file" id="logoFile" name="logo" accept=".jpg,.jpeg,.png,.gif,.webp,.ico"
                                        style="display: none;" onchange="previewLogo(this)">
                                </div>
                                <div id="logoPreview" class="mt-3" style="display: none;">
                                    <img id="logoPreviewImg" class="preview-image mb-2">
                                    <div class="d-flex gap-2">
                                        <button type="submit" class="btn btn-primary rounded-pill px-3">
                                            <i class="fas fa-upload me-1"></i>Upload Logo
                                        </button>
                                        <button type="button" class="btn btn-outline-secondary rounded-pill px-3"
                                            onclick="clearLogoPreview()">
                                            <i class="fas fa-times me-1"></i>Cancel
                                        </button>
                                    </div>
                                </div>
                            </form>
                        </div>

                        <!-- Website Favicon -->
                        <div class="content-card">
                            <div class="section-title">
                                <span class="icon-box amber">
                                    <i class="fas fa-star"></i>
                                </span>
                                Website Favicon
                            </div>
                            <p class="text-muted small mb-3">Upload the small icon that appears in browser tabs. Recommended: 32×32px.</p>

                            <?php if (!empty($current_favicon) && file_exists('../' . $current_favicon)): ?>
                                <div class="current-preview">
                                    <img src="../<?php echo htmlspecialchars($current_favicon); ?>" alt="Current Favicon" class="favicon-preview">
                                    <div>
                                        <div class="fw-semibold text-dark" style="font-size: 0.85rem;">Current Favicon</div>
                                        <div class="text-muted" style="font-size: 0.75rem;"><?php echo basename($current_favicon); ?></div>
                                    </div>
                                </div>
                            <?php endif; ?>

                            <form method="POST" enctype="multipart/form-data" id="faviconForm">
                                <?php echo csrf_field(); ?>
                                <input type="hidden" name="action" value="upload_favicon">
                                <div class="upload-area" onclick="document.getElementById('faviconFile').click()">
                                    <div class="upload-icon amber">
                                        <i class="fas fa-star"></i>
                                    </div>
                                    <p class="mb-1 fw-semibold text-dark" style="font-size: 0.9rem;">Click to upload or drag and drop</p>
                                    <p class="mb-0 text-muted" style="font-size: 0.78rem;">ICO, PNG, JPG, GIF — Max 1MB</p>
                                    <input type="file" id="faviconFile" name="favicon"
                                        accept=".ico,.png,.jpg,.jpeg,.gif,.webp" style="display: none;"
                                        onchange="previewFavicon(this)">
                                </div>
                                <div id="faviconPreview" class="mt-3" style="display: none;">
                                    <img id="faviconPreviewImg" class="favicon-preview mb-2">
                                    <div class="d-flex gap-2">
                                        <button type="submit" class="btn btn-primary rounded-pill px-3">
                                            <i class="fas fa-upload me-1"></i>Upload Favicon
                                        </button>
                                        <button type="button" class="btn btn-outline-secondary rounded-pill px-3"
                                            onclick="clearFaviconPreview()">
                                            <i class="fas fa-times me-1"></i>Cancel
                                        </button>
                                    </div>
                                </div>
                            </form>
                        </div>

                        <!-- Theme Colors -->
                        <div class="content-card">
                            <div class="section-title">
                                <span class="icon-box violet">
                                    <i class="fas fa-palette"></i>
                                </span>
                                Theme Colors
                            </div>
                            <p class="text-muted small mb-3">Customize the color scheme of your website. Changes apply to all pages instantly.</p>

                            <form method="POST" id="themeForm">
                                <?php echo csrf_field(); ?>
                                <input type="hidden" name="action" value="update_theme">

                                <div class="row g-3 mb-3">
                                    <div class="col-md-4">
                                        <label class="form-label fw-semibold" style="font-size:0.82rem;">Primary Color</label>
                                        <div class="d-flex align-items-center gap-2">
                                            <input type="color" class="form-control form-control-color" name="theme_primary" id="tc_primary" value="<?php echo htmlspecialchars($theme['theme_primary']); ?>" style="width:48px;height:38px;padding:2px;border-radius:10px;">
                                            <input type="text" class="form-control" value="<?php echo htmlspecialchars($theme['theme_primary']); ?>" id="tc_primary_hex" style="font-size:0.82rem;border-radius:10px;" readonly>
                                        </div>
                                    </div>
                                    <div class="col-md-4">
                                        <label class="form-label fw-semibold" style="font-size:0.82rem;">Primary Hover</label>
                                        <div class="d-flex align-items-center gap-2">
                                            <input type="color" class="form-control form-control-color" name="theme_primary_hover" id="tc_hover" value="<?php echo htmlspecialchars($theme['theme_primary_hover']); ?>" style="width:48px;height:38px;padding:2px;border-radius:10px;">
                                            <input type="text" class="form-control" value="<?php echo htmlspecialchars($theme['theme_primary_hover']); ?>" id="tc_hover_hex" style="font-size:0.82rem;border-radius:10px;" readonly>
                                        </div>
                                    </div>
                                    <div class="col-md-4">
                                        <label class="form-label fw-semibold" style="font-size:0.82rem;">Primary Light</label>
                                        <div class="d-flex align-items-center gap-2">
                                            <input type="color" class="form-control form-control-color" name="theme_primary_light" id="tc_light" value="<?php echo htmlspecialchars($theme['theme_primary_light']); ?>" style="width:48px;height:38px;padding:2px;border-radius:10px;">
                                            <input type="text" class="form-control" value="<?php echo htmlspecialchars($theme['theme_primary_light']); ?>" id="tc_light_hex" style="font-size:0.82rem;border-radius:10px;" readonly>
                                        </div>
                                    </div>
                                </div>

                                <div class="row g-3 mb-3">
                                    <div class="col-md-4">
                                        <label class="form-label fw-semibold" style="font-size:0.82rem;">Primary Dark</label>
                                        <div class="d-flex align-items-center gap-2">
                                            <input type="color" class="form-control form-control-color" name="theme_primary_dark" id="tc_dark" value="<?php echo htmlspecialchars($theme['theme_primary_dark']); ?>" style="width:48px;height:38px;padding:2px;border-radius:10px;">
                                            <input type="text" class="form-control" value="<?php echo htmlspecialchars($theme['theme_primary_dark']); ?>" id="tc_dark_hex" style="font-size:0.82rem;border-radius:10px;" readonly>
                                        </div>
                                    </div>
                                    <div class="col-md-4">
                                        <label class="form-label fw-semibold" style="font-size:0.82rem;">Accent Color</label>
                                        <div class="d-flex align-items-center gap-2">
                                            <input type="color" class="form-control form-control-color" name="theme_accent" id="tc_accent" value="<?php echo htmlspecialchars($theme['theme_accent']); ?>" style="width:48px;height:38px;padding:2px;border-radius:10px;">
                                            <input type="text" class="form-control" value="<?php echo htmlspecialchars($theme['theme_accent']); ?>" id="tc_accent_hex" style="font-size:0.82rem;border-radius:10px;" readonly>
                                        </div>
                                    </div>
                                    <div class="col-md-4">
                                        <label class="form-label fw-semibold" style="font-size:0.82rem;">Body Background</label>
                                        <div class="d-flex align-items-center gap-2">
                                            <input type="color" class="form-control form-control-color" name="theme_body_bg" id="tc_body_bg" value="<?php echo htmlspecialchars($theme['theme_body_bg']); ?>" style="width:48px;height:38px;padding:2px;border-radius:10px;">
                                            <input type="text" class="form-control" value="<?php echo htmlspecialchars($theme['theme_body_bg']); ?>" id="tc_body_bg_hex" style="font-size:0.82rem;border-radius:10px;" readonly>
                                        </div>
                                    </div>
                                </div>

                                <div class="row g-3 mb-3">
                                    <div class="col-md-4">
                                        <label class="form-label fw-semibold" style="font-size:0.82rem;">Hero Gradient Start</label>
                                        <div class="d-flex align-items-center gap-2">
                                            <input type="color" class="form-control form-control-color" name="theme_hero_start" id="tc_hero_start" value="<?php echo htmlspecialchars($theme['theme_hero_start']); ?>" style="width:48px;height:38px;padding:2px;border-radius:10px;">
                                            <input type="text" class="form-control" value="<?php echo htmlspecialchars($theme['theme_hero_start']); ?>" id="tc_hero_start_hex" style="font-size:0.82rem;border-radius:10px;" readonly>
                                        </div>
                                    </div>
                                    <div class="col-md-4">
                                        <label class="form-label fw-semibold" style="font-size:0.82rem;">Hero Gradient End</label>
                                        <div class="d-flex align-items-center gap-2">
                                            <input type="color" class="form-control form-control-color" name="theme_hero_end" id="tc_hero_end" value="<?php echo htmlspecialchars($theme['theme_hero_end']); ?>" style="width:48px;height:38px;padding:2px;border-radius:10px;">
                                            <input type="text" class="form-control" value="<?php echo htmlspecialchars($theme['theme_hero_end']); ?>" id="tc_hero_end_hex" style="font-size:0.82rem;border-radius:10px;" readonly>
                                        </div>
                                    </div>
                                    <div class="col-md-4">
                                        <label class="form-label fw-semibold" style="font-size:0.82rem;">Footer Background</label>
                                        <div class="d-flex align-items-center gap-2">
                                            <input type="color" class="form-control form-control-color" name="theme_footer_bg" id="tc_footer_bg" value="<?php echo htmlspecialchars($theme['theme_footer_bg']); ?>" style="width:48px;height:38px;padding:2px;border-radius:10px;">
                                            <input type="text" class="form-control" value="<?php echo htmlspecialchars($theme['theme_footer_bg']); ?>" id="tc_footer_bg_hex" style="font-size:0.82rem;border-radius:10px;" readonly>
                                        </div>
                                    </div>
                                </div>

                                <!-- Live Preview -->
                                <div class="mt-4 mb-3">
                                    <label class="form-label fw-bold" style="font-size:0.88rem;"><i class="fas fa-eye me-1"></i>Live Preview</label>
                                    <div id="themePreviewBox" class="theme-preview">
                                        <!-- Navbar preview -->
                                        <div id="prevNavbar" style="background:<?php echo htmlspecialchars($theme['theme_primary']); ?>;padding:0.75rem 1.25rem;display:flex;align-items:center;justify-content:space-between;">
                                            <span style="color:var(--adm-on-accent);font-weight:700;font-size:0.95rem;"><i class="fas fa-graduation-cap me-1"></i>Brand Name</span>
                                            <div style="display:flex;gap:0.5rem;">
                                                <span id="prevBtnPrimary" style="background:var(--adm-surface);color:<?php echo htmlspecialchars($theme['theme_primary']); ?>;padding:0.3rem 0.9rem;border-radius:999px;font-size:0.78rem;font-weight:600;">Button</span>
                                                <span id="prevBtnAccent" style="background:<?php echo htmlspecialchars($theme['theme_accent']); ?>;color:var(--adm-on-accent);padding:0.3rem 0.9rem;border-radius:999px;font-size:0.78rem;font-weight:600;">Accent</span>
                                            </div>
                                        </div>
                                        <!-- Hero preview -->
                                        <div id="prevHero" style="background:linear-gradient(135deg,<?php echo htmlspecialchars($theme['theme_hero_start']); ?>,<?php echo htmlspecialchars($theme['theme_hero_end']); ?>);padding:1.5rem 1.25rem;color:var(--adm-on-accent);">
                                            <div style="font-weight:800;font-size:1.1rem;margin-bottom:0.25rem;">Hero Section Preview</div>
                                            <div style="font-size:0.82rem;opacity:0.85;">This shows how the hero gradient looks.</div>
                                        </div>
                                        <!-- Body preview -->
                                        <div id="prevBody" style="background:<?php echo htmlspecialchars($theme['theme_body_bg']); ?>;padding:1rem 1.25rem;">
                                            <div style="display:flex;gap:0.75rem;">
                                                <div class="prev-card" style="flex:1;">
                                                    <div style="font-weight:600;font-size:0.82rem;margin-bottom:0.5rem;">Card Element</div>
                                                    <div id="prevCardBtn" style="display:inline-block;background:<?php echo htmlspecialchars($theme['theme_primary']); ?>;color:var(--adm-on-accent);padding:0.25rem 0.75rem;border-radius:999px;font-size:0.72rem;font-weight:600;">Primary Button</div>
                                                </div>
                                                <div class="prev-card" style="flex:1;">
                                                    <div style="font-weight:600;font-size:0.82rem;margin-bottom:0.5rem;">Another Card</div>
                                                    <div id="prevCardLink" style="color:<?php echo htmlspecialchars($theme['theme_primary']); ?>;font-size:0.78rem;font-weight:600;">Link Text →</div>
                                                </div>
                                            </div>
                                        </div>
                                        <!-- Footer preview -->
                                        <div id="prevFooter" style="background:<?php echo htmlspecialchars($theme['theme_footer_bg']); ?>;padding:0.6rem 1.25rem;color:var(--adm-faint);font-size:0.72rem;">
                                            Footer Area • © 2025
                                        </div>
                                    </div>
                                </div>

                                <div class="d-flex gap-2">
                                    <button type="submit" class="btn btn-primary rounded-pill px-4">
                                        <i class="fas fa-save me-1"></i>Save Theme Colors
                                    </button>
                                    <button type="button" class="btn btn-outline-secondary rounded-pill px-3" onclick="if(confirm('Reset all colors to default?')){document.getElementById('resetThemeForm').submit();}">
                                        <i class="fas fa-undo me-1"></i>Reset to Default
                                    </button>
                                </div>
                            </form>
                            <form method="POST" id="resetThemeForm" style="display:none;">
                                <?php echo csrf_field(); ?>
                                <input type="hidden" name="action" value="reset_theme">
                            </form>
                        </div>
                    </div>

                    <!-- Right Column -->
                    <div class="col-lg-5">
                        <!-- Tips -->
                        <div class="content-card">
                            <div class="section-title">
                                <span class="icon-box green">
                                    <i class="fas fa-lightbulb"></i>
                                </span>
                                Tips for Best Results
                            </div>
                            <div class="info-tip">
                                <h6><i class="fas fa-image me-1"></i> Logo Guidelines</h6>
                                <ul>
                                    <li>Use <strong>PNG</strong> or <strong>SVG</strong> for best quality</li>
                                    <li>Recommended size: <strong>200×60px</strong></li>
                                    <li>PNG supports transparency, JPG is smaller</li>
                                </ul>
                            </div>
                            <div class="info-tip info-tip--warn">
                                <h6><i class="fas fa-star me-1"></i> Favicon Guidelines</h6>
                                <ul>
                                    <li>Use <strong>ICO</strong> or <strong>PNG</strong> format</li>
                                    <li>Size should be <strong>32×32px</strong> or <strong>16×16px</strong></li>
                                    <li>Keep file size as small as possible</li>
                                </ul>
                            </div>
                        </div>

                        <!-- Settings Summary -->
                        <div class="content-card">
                            <div class="section-title">
                                <span class="icon-box gray">
                                    <i class="fas fa-clipboard-list"></i>
                                </span>
                                Current Settings
                            </div>
                            <table class="summary-table">
                                <tr>
                                    <td class="label-col">Website Title</td>
                                    <td><strong class="text-dark"><?php echo htmlspecialchars($current_title); ?></strong></td>
                                </tr>
                                <tr>
                                    <td class="label-col">Logo</td>
                                    <td>
                                        <span class="status-pill <?php echo !empty($current_logo) ? 'uploaded' : 'not-set'; ?>">
                                            <i class="fas fa-<?php echo !empty($current_logo) ? 'check-circle' : 'minus-circle'; ?>"></i>
                                            <?php echo !empty($current_logo) ? 'Uploaded' : 'Not set'; ?>
                                        </span>
                                    </td>
                                </tr>
                                <tr>
                                    <td class="label-col">Favicon</td>
                                    <td>
                                        <span class="status-pill <?php echo !empty($current_favicon) ? 'uploaded' : 'not-set'; ?>">
                                            <i class="fas fa-<?php echo !empty($current_favicon) ? 'check-circle' : 'minus-circle'; ?>"></i>
                                            <?php echo !empty($current_favicon) ? 'Uploaded' : 'Not set'; ?>
                                        </span>
                                    </td>
                                </tr>
                                <tr>
                                    <td class="label-col">Primary Color</td>
                                    <td>
                                        <span class="swatch" style="background:<?php echo htmlspecialchars($theme['theme_primary']); ?>;"></span>
                                        <code><?php echo htmlspecialchars($theme['theme_primary']); ?></code>
                                    </td>
                                </tr>
                                <tr>
                                    <td class="label-col">Accent Color</td>
                                    <td>
                                        <span class="swatch" style="background:<?php echo htmlspecialchars($theme['theme_accent']); ?>;"></span>
                                        <code><?php echo htmlspecialchars($theme['theme_accent']); ?></code>
                                    </td>
                                </tr>
                            </table>
                        </div>
                    </div>
                </div>

            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Logo preview function
        function previewLogo(input) {
            if (input.files && input.files[0]) {
                const reader = new FileReader();
                reader.onload = function (e) {
                    document.getElementById('logoPreviewImg').src = e.target.result;
                    document.getElementById('logoPreview').style.display = 'block';
                };
                reader.readAsDataURL(input.files[0]);
            }
        }

        // Clear logo preview
        function clearLogoPreview() {
            document.getElementById('logoFile').value = '';
            document.getElementById('logoPreview').style.display = 'none';
        }

        // Favicon preview function
        function previewFavicon(input) {
            if (input.files && input.files[0]) {
                const reader = new FileReader();
                reader.onload = function (e) {
                    document.getElementById('faviconPreviewImg').src = e.target.result;
                    document.getElementById('faviconPreview').style.display = 'block';
                };
                reader.readAsDataURL(input.files[0]);
            }
        }

        // Clear favicon preview
        function clearFaviconPreview() {
            document.getElementById('faviconFile').value = '';
            document.getElementById('faviconPreview').style.display = 'none';
        }

        // Drag and drop functionality
        function setupDragAndDrop(uploadArea, fileInput) {
            uploadArea.addEventListener('dragover', function (e) {
                e.preventDefault();
                uploadArea.classList.add('dragover');
            });

            uploadArea.addEventListener('dragleave', function (e) {
                e.preventDefault();
                uploadArea.classList.remove('dragover');
            });

            uploadArea.addEventListener('drop', function (e) {
                e.preventDefault();
                uploadArea.classList.remove('dragover');

                const files = e.dataTransfer.files;
                if (files.length > 0) {
                    fileInput.files = files;
                    fileInput.dispatchEvent(new Event('change'));
                }
            });
        }

        // Initialize drag and drop
        document.addEventListener('DOMContentLoaded', function () {
            const logoUploadArea = document.querySelector('#logoForm .upload-area');
            const logoFileInput = document.getElementById('logoFile');
            setupDragAndDrop(logoUploadArea, logoFileInput);

            const faviconUploadArea = document.querySelector('#faviconForm .upload-area');
            const faviconFileInput = document.getElementById('faviconFile');
            setupDragAndDrop(faviconUploadArea, faviconFileInput);
        });

        // Auto-dismiss alerts after 5 seconds
        setTimeout(() => {
            const alerts = document.querySelectorAll('.alert-dismissible');
            alerts.forEach(alert => {
                if (alert.querySelector('.btn-close')) {
                    alert.querySelector('.btn-close').click();
                }
            });
        }, 5000);

        // ===== Theme Color Live Preview =====
        const colorInputs = [
            { id: 'tc_primary',    hex: 'tc_primary_hex' },
            { id: 'tc_hover',      hex: 'tc_hover_hex' },
            { id: 'tc_light',      hex: 'tc_light_hex' },
            { id: 'tc_dark',       hex: 'tc_dark_hex' },
            { id: 'tc_accent',     hex: 'tc_accent_hex' },
            { id: 'tc_body_bg',    hex: 'tc_body_bg_hex' },
            { id: 'tc_hero_start', hex: 'tc_hero_start_hex' },
            { id: 'tc_hero_end',   hex: 'tc_hero_end_hex' },
            { id: 'tc_footer_bg',  hex: 'tc_footer_bg_hex' },
        ];

        colorInputs.forEach(ci => {
            const inp = document.getElementById(ci.id);
            const hexInp = document.getElementById(ci.hex);
            if (inp && hexInp) {
                inp.addEventListener('input', function() {
                    hexInp.value = this.value;
                    updateThemePreview();
                });
            }
        });

        function updateThemePreview() {
            const primary   = document.getElementById('tc_primary')?.value || '#1e40af';
            const accent    = document.getElementById('tc_accent')?.value || '#ffac00';
            const bodyBg    = document.getElementById('tc_body_bg')?.value || '#f0f4ff';
            const heroStart = document.getElementById('tc_hero_start')?.value || '#0f172a';
            const heroEnd   = document.getElementById('tc_hero_end')?.value || '#1e40af';
            const footerBg  = document.getElementById('tc_footer_bg')?.value || '#0f172a';

            const navbar = document.getElementById('prevNavbar');
            const hero   = document.getElementById('prevHero');
            const body   = document.getElementById('prevBody');
            const footer = document.getElementById('prevFooter');
            const btnP   = document.getElementById('prevBtnPrimary');
            const btnA   = document.getElementById('prevBtnAccent');
            const cardBtn  = document.getElementById('prevCardBtn');
            const cardLink = document.getElementById('prevCardLink');

            if (navbar) navbar.style.background = primary;
            if (hero) hero.style.background = `linear-gradient(135deg, ${heroStart}, ${heroEnd})`;
            if (body) body.style.background = bodyBg;
            if (footer) footer.style.background = footerBg;
            if (btnP) { btnP.style.color = primary; }
            if (btnA) { btnA.style.background = accent; }
            if (cardBtn) { cardBtn.style.background = primary; }
            if (cardLink) { cardLink.style.color = primary; }
        }
    </script>
</body>
</html>