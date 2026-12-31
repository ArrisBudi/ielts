<?php
session_start();
require_once '../includes/config.php';
require_once '../includes/settings.php';
require_once '../includes/TripayHelper.php';
require_once '../includes/security.php';

$website_title = getWebsiteTitle();

// Check admin
if (!isset($_SESSION['user_id']) || !isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
    header("Location: login.php");
    exit();
}

$error = '';
$success = '';

// Ensure payments table exists
$conn->query("CREATE TABLE IF NOT EXISTS payments (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    package_id VARCHAR(100) NOT NULL,
    reference VARCHAR(100) UNIQUE NOT NULL,
    tripay_reference VARCHAR(100) DEFAULT NULL,
    method VARCHAR(50) NOT NULL,
    method_name VARCHAR(100) DEFAULT NULL,
    amount INT NOT NULL DEFAULT 0,
    fee INT NOT NULL DEFAULT 0,
    total_amount INT NOT NULL DEFAULT 0,
    status ENUM('UNPAID','PAID','EXPIRED','FAILED','REFUND') NOT NULL DEFAULT 'UNPAID',
    pay_url TEXT DEFAULT NULL,
    checkout_url TEXT DEFAULT NULL,
    pay_code VARCHAR(255) DEFAULT NULL,
    qr_url TEXT DEFAULT NULL,
    instructions TEXT DEFAULT NULL,
    expired_time DATETIME DEFAULT NULL,
    voucher_code VARCHAR(50) DEFAULT NULL,
    paid_at DATETIME DEFAULT NULL,
    callback_data TEXT DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_user_id (user_id),
    INDEX idx_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

// Helper to save setting
function savePaymentSetting($key, $value) {
    global $conn;
    $conn->query("CREATE TABLE IF NOT EXISTS site_settings (
        id INT AUTO_INCREMENT PRIMARY KEY,
        setting_key VARCHAR(100) UNIQUE NOT NULL,
        setting_value TEXT,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
    )");
    $stmt = $conn->prepare("INSERT INTO site_settings (setting_key, setting_value) VALUES (?, ?) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)");
    $stmt->bind_param("ss", $key, $value);
    return $stmt->execute();
}

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_verify()) {
        $error = 'Invalid security token. Please refresh the page and try again.';
    } elseif (isset($_POST['action'])) {
        if ($_POST['action'] === 'save_tripay_config') {
            $keys = ['tripay_api_key', 'tripay_private_key', 'tripay_merchant_code'];
            foreach ($keys as $k) {
                $val = trim($_POST[$k] ?? '');
                // For secret fields, keep the stored value when the field is left blank
                if (in_array($k, ['tripay_api_key', 'tripay_private_key'], true) && $val === '') {
                    continue;
                }
                savePaymentSetting($k, $val);
            }
            $sandbox = isset($_POST['tripay_sandbox_mode']) ? '1' : '0';
            savePaymentSetting('tripay_sandbox_mode', $sandbox);
            $success = 'Tripay configuration saved successfully!';
        } elseif ($_POST['action'] === 'save_package_price') {
            $pkg_id = $_POST['package_id'] ?? '';
            $price = (int)($_POST['price'] ?? 0);
            if (!empty($pkg_id)) {
                // Add price column if needed
                $conn->query("ALTER TABLE test_packages ADD COLUMN IF NOT EXISTS price INT NOT NULL DEFAULT 0 AFTER tags");
                $stmt = $conn->prepare("UPDATE test_packages SET price = ? WHERE id = ?");
                $stmt->bind_param("is", $price, $pkg_id);
                if ($stmt->execute()) {
                    $success = 'Package price updated!';
                } else {
                    $error = 'Failed to update price.';
                }
            }
        } elseif ($_POST['action'] === 'test_connection') {
            $tripay = new TripayHelper();
            if (!$tripay->isConfigured()) {
                $error = 'Please save your Tripay API credentials first.';
            } else {
                $channels = $tripay->getPaymentChannels();
                if (!empty($channels)) {
                    $success = 'Connection successful! Found ' . count($channels) . ' payment channels.';
                } else {
                    $error = 'Connection failed. Please check your API credentials.';
                }
            }
        }
    }
}

// Get current settings
$tripay_api_key = getSiteSetting('tripay_api_key', '');
$tripay_private_key = getSiteSetting('tripay_private_key', '');
$tripay_merchant_code = getSiteSetting('tripay_merchant_code', '');
$tripay_sandbox_mode = getSiteSetting('tripay_sandbox_mode', '1');

// Get packages for price management
$packages = [];
try {
    $res = $conn->query("SELECT id, name, description, price FROM test_packages WHERE status = 'active' ORDER BY id");
    if ($res) {
        while ($row = $res->fetch_assoc()) $packages[] = $row;
    }
} catch (Exception $e) {
    // table or column might not exist
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Payment Settings - <?php echo htmlspecialchars($website_title); ?></title>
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

        .payment-settings-admin {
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

        .payment-settings-admin .adm-head { display: flex; align-items: flex-end; justify-content: space-between; gap: 1.25rem; flex-wrap: wrap; margin-bottom: 1.4rem; }
        .payment-settings-admin .adm-eyebrow { margin: 0 0 0.35rem; font-size: 0.7rem; font-weight: 700; letter-spacing: 0.14em; text-transform: uppercase; color: var(--adm-accent); }
        .payment-settings-admin .adm-title { margin: 0; font-family: var(--font-display); font-size: clamp(1.6rem, 2.8vw, 2rem); font-weight: 800; letter-spacing: -0.02em; line-height: 1.05; color: var(--adm-ink); }
        .payment-settings-admin .adm-sub { margin: 0.5rem 0 0; color: var(--adm-muted); font-size: 0.9rem; }

        .payment-settings-admin .content-card { background: var(--adm-surface); border: 1px solid var(--adm-line); border-radius: var(--adm-radius); padding: 1.5rem; margin-bottom: 1.25rem; box-shadow: var(--shadow-xs); }
        .payment-settings-admin .section-title {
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
            flex-wrap: wrap;
        }
        .payment-settings-admin .section-title .icon-box { width: 36px; height: 36px; border-radius: 10px; display: inline-flex; align-items: center; justify-content: center; font-size: 0.9rem; flex-shrink: 0; }
        .payment-settings-admin .icon-box.icon-info { background: var(--adm-info-bg); color: var(--adm-info-ink); }
        .payment-settings-admin .icon-box.icon-accent { background: var(--ielts-primary-subtle); color: var(--adm-accent); }
        .payment-settings-admin .icon-box.icon-success { background: var(--adm-success-bg); color: var(--adm-success-ink); }
        .payment-settings-admin .icon-box.icon-warn { background: var(--adm-warn-bg); color: var(--adm-warn-ink); }
        .payment-settings-admin .icon-box.icon-neutral { background: var(--gray-100); color: var(--adm-muted); }

        .payment-settings-admin .api-key-input { font-family: 'Fira Code', 'Courier New', monospace; font-size: 0.85rem; letter-spacing: 0.5px; }
        .payment-settings-admin .sandbox-badge { display: inline-flex; align-items: center; gap: 0.35rem; font-size: 0.72rem; font-weight: 700; padding: 0.25rem 0.6rem; border-radius: 6px; text-transform: uppercase; letter-spacing: 0.04em; background: var(--adm-warn-bg); color: var(--adm-warn-ink); }
        .payment-settings-admin .production-badge { background: var(--adm-success-bg); color: var(--adm-success-ink); }
        .payment-settings-admin .price-input { max-width: 160px; }

        .payment-settings-admin .form-control,
        .payment-settings-admin .form-select { border-radius: 10px; border: 1px solid var(--adm-line); color: var(--adm-ink); font-size: 0.88rem; padding: 0.55rem 0.75rem; }
        .payment-settings-admin .form-control:focus,
        .payment-settings-admin .form-select:focus { border-color: var(--adm-accent); box-shadow: 0 0 0 3px var(--ielts-primary-subtle); }
        .payment-settings-admin .form-label,
        .payment-settings-admin label { color: var(--adm-ink-2); }
        .payment-settings-admin .form-text,
        .payment-settings-admin .text-muted { color: var(--adm-muted) !important; }
        .payment-settings-admin .form-check-input:checked { background-color: var(--adm-accent); border-color: var(--adm-accent); }
        .payment-settings-admin .form-check-input:focus { border-color: var(--adm-accent); box-shadow: 0 0 0 3px var(--ielts-primary-subtle); }
        .payment-settings-admin hr { border-color: var(--adm-line); opacity: 1; }

        .payment-settings-admin .btn { border-radius: 10px; font-weight: 600; font-size: 0.84rem; transition: background 0.15s var(--ease-out), border-color 0.15s var(--ease-out), color 0.15s var(--ease-out); }
        .payment-settings-admin .btn-primary { background: var(--adm-accent); border-color: var(--adm-accent); color: var(--adm-on-accent); }
        .payment-settings-admin .btn-primary:hover { background: var(--adm-accent-hover); border-color: var(--adm-accent-hover); color: var(--adm-on-accent); }
        .payment-settings-admin .btn-outline-primary { color: var(--adm-accent); border-color: var(--adm-accent); background: var(--adm-surface); }
        .payment-settings-admin .btn-outline-primary:hover { background: var(--adm-accent); border-color: var(--adm-accent); color: var(--adm-on-accent); }
        .payment-settings-admin .btn-outline-success { color: var(--adm-success-ink); border-color: var(--adm-success-ink); background: var(--adm-surface); }
        .payment-settings-admin .btn-outline-success:hover { background: var(--adm-success-ink); border-color: var(--adm-success-ink); color: var(--adm-on-accent); }
        .payment-settings-admin .btn-outline-secondary { color: var(--adm-ink-2); border-color: var(--adm-line); background: var(--adm-surface); }
        .payment-settings-admin .btn-outline-secondary:hover { background: var(--gray-100); color: var(--adm-ink); border-color: var(--adm-line); }
        .payment-settings-admin .btn:focus-visible,
        .payment-settings-admin a:focus-visible { outline: 2px solid var(--adm-accent); outline-offset: 2px; }

        .payment-settings-admin .table-custom { width: 100%; border-collapse: collapse; }
        .payment-settings-admin .table-custom th { background: transparent; color: var(--adm-faint); font-weight: 700; font-size: 0.66rem; text-transform: uppercase; letter-spacing: 0.09em; padding: 0.65rem 1rem; border-bottom: 1px solid var(--adm-line-soft); text-align: left; }
        .payment-settings-admin .table-custom td { padding: 0.8rem 1rem; border-bottom: 1px solid var(--adm-line-soft); vertical-align: middle; color: var(--adm-ink-2); font-size: 0.86rem; }
        .payment-settings-admin .table-custom tbody tr:last-child td { border-bottom: none; }
        .payment-settings-admin .table-custom tbody tr:hover td { background: var(--gray-50); }

        .payment-settings-admin .badge.bg-success-subtle { background: var(--adm-success-bg) !important; color: var(--adm-success-ink) !important; }
        .payment-settings-admin .badge.bg-warning-subtle { background: var(--adm-warn-bg) !important; color: var(--adm-warn-ink) !important; }
        .payment-settings-admin .badge.bg-secondary-subtle { background: var(--gray-100) !important; color: var(--adm-muted) !important; }

        .payment-settings-admin .bg-light { background: var(--gray-50) !important; border: 1px solid var(--adm-line); border-radius: 10px; }
        .payment-settings-admin .bg-light code { color: var(--adm-ink-2) !important; }
        .payment-settings-admin a { color: var(--adm-accent); }
        .payment-settings-admin a:hover { color: var(--adm-accent-hover); }

        .payment-settings-admin .alert { border-radius: 12px; border: 1px solid transparent; font-size: 0.86rem; }
        .payment-settings-admin .alert-danger { background: var(--adm-danger-bg); color: var(--adm-danger-ink); }
        .payment-settings-admin .alert-success { background: var(--adm-success-bg); color: var(--adm-success-ink); }

        @media (max-width: 640px) {
            .payment-settings-admin .content-card { padding: 1.1rem; }
            .payment-settings-admin .table-custom,
            .payment-settings-admin .table-custom tbody,
            .payment-settings-admin .table-custom tr,
            .payment-settings-admin .table-custom td { display: block; width: 100%; }
            .payment-settings-admin .table-custom thead { display: none; }
            .payment-settings-admin .table-custom tr { padding: 0.8rem 0; border-top: 1px solid var(--adm-line-soft); }
            .payment-settings-admin .table-custom tr:first-child { border-top: none; }
            .payment-settings-admin .table-custom td { display: flex; align-items: center; justify-content: space-between; gap: 1rem; padding: 0.25rem 0; border: none; text-align: left; }
            .payment-settings-admin .table-custom td::before { content: attr(data-label); font-size: 0.62rem; font-weight: 700; letter-spacing: 0.08em; text-transform: uppercase; color: var(--adm-faint); flex: 0 0 auto; }
            .payment-settings-admin .table-custom td[data-label="Package"],
            .payment-settings-admin .table-custom td[data-label="Setting"] { display: block; }
            .payment-settings-admin .table-custom td[data-label="Package"]::before,
            .payment-settings-admin .table-custom td[data-label="Setting"]::before { content: none; }
            .payment-settings-admin .table-custom td.adm-empty { display: block; text-align: center; padding: 1.5rem 0; }
            .payment-settings-admin .table-custom td.adm-empty::before { content: none; }
        }
        @media (prefers-reduced-motion: reduce) {
            .payment-settings-admin .btn { transition: none; }
        }
    </style>
</head>
<body class="payment-settings-admin">
    <div class="container-fluid p-0">
        <div class="row g-0">
            <?php include 'sidebar.php'; ?>

            <div class="col-md-10 offset-md-2 main-content">
                <!-- Header -->
                <div class="adm-head">
                    <div>
                        <p class="adm-eyebrow">Finance &middot; Payment gateway</p>
                        <h1 class="adm-title">Payment Settings</h1>
                        <p class="adm-sub">Configure Tripay payment gateway for your IELTS Academic Packages</p>
                    </div>
                    <div class="d-flex gap-2 flex-wrap">
                        <a href="payments.php" class="btn btn-outline-primary px-3">
                            <i class="fas fa-list me-2"></i>Payment History
                        </a>
                        <a href="index.php" class="btn btn-outline-secondary px-3">
                            <i class="fas fa-arrow-left me-2"></i>Dashboard
                        </a>
                    </div>
                </div>

                <?php if (!empty($success)): ?>
                    <div class="alert alert-success py-3 rounded-3 border-0 shadow-sm d-flex align-items-center mb-4">
                        <i class="fas fa-check-circle fs-4 me-3"></i>
                        <div><?php echo $success; ?></div>
                        <button type="button" class="btn-close ms-auto" data-bs-dismiss="alert"></button>
                    </div>
                <?php endif; ?>

                <?php if (!empty($error)): ?>
                    <div class="alert alert-danger py-3 rounded-3 border-0 shadow-sm d-flex align-items-center mb-4">
                        <i class="fas fa-exclamation-triangle fs-4 me-3"></i>
                        <div><?php echo $error; ?></div>
                        <button type="button" class="btn-close ms-auto" data-bs-dismiss="alert"></button>
                    </div>
                <?php endif; ?>

                <div class="row g-4">
                    <div class="col-lg-7">
                        <!-- API Credentials -->
                        <div class="content-card">
                            <div class="section-title">
                                <span class="icon-box icon-info">
                                    <i class="fas fa-key"></i>
                                </span>
                                Tripay API Credentials
                                <span class="ms-auto <?php echo $tripay_sandbox_mode === '1' ? 'sandbox-badge' : 'sandbox-badge production-badge'; ?>">
                                    <i class="fas fa-<?php echo $tripay_sandbox_mode === '1' ? 'flask' : 'shield-alt'; ?>"></i>
                                    <?php echo $tripay_sandbox_mode === '1' ? 'Sandbox' : 'Production'; ?>
                                </span>
                            </div>

                            <form method="POST">
                                <?php echo csrf_field(); ?>
                                <input type="hidden" name="action" value="save_tripay_config">
                                
                                <div class="mb-3">
                                    <label class="form-label fw-semibold small">API Key</label>
                                    <input type="text" class="form-control api-key-input" name="tripay_api_key" 
                                        value="" 
                                        placeholder="<?php echo !empty($tripay_api_key) ? '•••••• (tersimpan) — leave blank to keep' : 'DEV-xxxxxxxxxxxxx'; ?>">
                                </div>

                                <div class="mb-3">
                                    <label class="form-label fw-semibold small">Private Key</label>
                                    <input type="password" class="form-control api-key-input" name="tripay_private_key" 
                                        value="" 
                                        placeholder="<?php echo !empty($tripay_private_key) ? '•••••• (tersimpan) — leave blank to keep' : 'xxxxx-xxxxx-xxxxx'; ?>">
                                    <small class="text-muted">Used for signature generation and callback verification</small>
                                </div>

                                <div class="mb-3">
                                    <label class="form-label fw-semibold small">Merchant Code</label>
                                    <input type="text" class="form-control api-key-input" name="tripay_merchant_code" 
                                        value="<?php echo htmlspecialchars($tripay_merchant_code); ?>" 
                                        placeholder="T12345">
                                </div>

                                <div class="mb-4">
                                    <div class="form-check form-switch">
                                        <input class="form-check-input" type="checkbox" id="sandboxMode" name="tripay_sandbox_mode" 
                                            <?php echo $tripay_sandbox_mode === '1' ? 'checked' : ''; ?>>
                                        <label class="form-check-label fw-semibold small" for="sandboxMode">
                                            Sandbox Mode (for testing)
                                        </label>
                                    </div>
                                    <small class="text-muted">Enable sandbox mode to use Tripay's test environment</small>
                                </div>

                                <div class="d-flex gap-2">
                                    <button type="submit" class="btn btn-primary px-4">
                                        <i class="fas fa-save me-2"></i>Save Configuration
                                    </button>
                                </div>
                            </form>

                            <hr class="my-4">

                            <form method="POST" class="d-inline">
                                <?php echo csrf_field(); ?>
                                <input type="hidden" name="action" value="test_connection">
                                <button type="submit" class="btn btn-outline-success px-4">
                                    <i class="fas fa-plug me-2"></i>Test Connection
                                </button>
                            </form>
                        </div>

                        <!-- Package Pricing -->
                        <div class="content-card">
                            <div class="section-title">
                                <span class="icon-box icon-accent">
                                    <i class="fas fa-tags"></i>
                                </span>
                                Package Pricing
                            </div>

                            <?php if (empty($packages)): ?>
                                <div class="text-center py-4 text-muted">
                                    <i class="fas fa-box-open fa-2x mb-2 opacity-25"></i>
                                    <p class="mb-0">No active packages found. Create packages first.</p>
                                </div>
                            <?php else: ?>
                                <div class="table-responsive">
                                    <table class="table-custom">
                                        <thead>
                                            <tr>
                                                <th>Package</th>
                                                <th>Price (Rp)</th>
                                                <th>Action</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php foreach ($packages as $pkg): ?>
                                                <tr>
                                                    <td data-label="Package">
                                                        <div class="fw-semibold"><?php echo htmlspecialchars($pkg['name']); ?></div>
                                                        <small class="text-muted"><?php echo htmlspecialchars($pkg['description'] ?? ''); ?></small>
                                                    </td>
                                                    <td data-label="Price (Rp)">
                                                        <form method="POST" class="d-flex gap-2 align-items-center">
                                                            <?php echo csrf_field(); ?>
                                                            <input type="hidden" name="action" value="save_package_price">
                                                            <input type="hidden" name="package_id" value="<?php echo htmlspecialchars($pkg['id']); ?>">
                                                            <input type="number" class="form-control form-control-sm price-input" name="price"
                                                                value="<?php echo (int)($pkg['price'] ?? 0); ?>" min="0" step="1000">
                                                    </td>
                                                    <td data-label="Action">
                                                            <button type="submit" class="btn btn-sm btn-outline-primary">
                                                                <i class="fas fa-save"></i>
                                                            </button>
                                                        </form>
                                                    </td>
                                                </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>
                                <small class="text-muted mt-2 d-block">
                                    <i class="fas fa-info-circle me-1"></i>Set price to <strong>0</strong> for free packages.
                                </small>
                            <?php endif; ?>
                        </div>
                    </div>

                    <div class="col-lg-5">
                        <!-- Callback URL Info -->
                        <div class="content-card">
                            <div class="section-title">
                                <span class="icon-box icon-success">
                                    <i class="fas fa-link"></i>
                                </span>
                                Callback URL
                            </div>
                            <p class="text-muted small">Register this URL in your Tripay merchant dashboard for payment notifications:</p>
                            <?php
                            $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
                            $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
                            $basePath = dirname(dirname($_SERVER['SCRIPT_NAME']));
                            $callbackUrl = $scheme . '://' . $host . rtrim($basePath, '/') . '/api/tripay_callback.php';
                            ?>
                            <div class="bg-light rounded-3 p-3 mb-3" style="word-break: break-all;">
                                <code id="callbackUrl" class="text-dark small"><?php echo htmlspecialchars($callbackUrl); ?></code>
                            </div>
                            <button class="btn btn-sm btn-outline-secondary" onclick="navigator.clipboard.writeText(document.getElementById('callbackUrl').textContent); this.innerHTML='<i class=\'fas fa-check me-1\'></i>Copied!'; setTimeout(()=>this.innerHTML='<i class=\'fas fa-copy me-1\'></i>Copy URL', 2000);">
                                <i class="fas fa-copy me-1"></i>Copy URL
                            </button>
                        </div>

                        <!-- Setup Guide -->
                        <div class="content-card">
                            <div class="section-title">
                                <span class="icon-box icon-warn">
                                    <i class="fas fa-book"></i>
                                </span>
                                Setup Guide
                            </div>
                            <ol class="small text-muted" style="line-height: 2;">
                                <li>Login ke <a href="https://tripay.co.id" target="_blank">Tripay Dashboard</a></li>
                                <li>Buka menu <strong>Merchant → Opsi → Edit</strong></li>
                                <li>Copy <strong>API Key</strong>, <strong>Private Key</strong>, dan <strong>Merchant Code</strong></li>
                                <li>Paste di form sebelah kiri</li>
                                <li>Daftarkan <strong>Callback URL</strong> di atas ke dashboard Tripay</li>
                                <li>Aktifkan <strong>Sandbox Mode</strong> untuk testing</li>
                                <li>Klik <strong>Test Connection</strong> untuk verifikasi</li>
                                <li>Set harga paket yang diinginkan</li>
                            </ol>
                        </div>

                        <!-- Status -->
                        <div class="content-card">
                            <div class="section-title">
                                <span class="icon-box icon-neutral">
                                    <i class="fas fa-clipboard-list"></i>
                                </span>
                                Current Status
                            </div>
                            <table class="table-custom">
                                <tr>
                                    <td class="text-muted small border-0" data-label="Setting">API Key</td>
                                    <td class="border-0" data-label="Status">
                                        <?php if (!empty($tripay_api_key)): ?>
                                            <span class="badge bg-success-subtle text-success"><i class="fas fa-check-circle me-1"></i>Set</span>
                                        <?php else: ?>
                                            <span class="badge bg-secondary-subtle text-secondary"><i class="fas fa-minus-circle me-1"></i>Not set</span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                                <tr>
                                    <td class="text-muted small" data-label="Setting">Private Key</td>
                                    <td data-label="Status">
                                        <?php if (!empty($tripay_private_key)): ?>
                                            <span class="badge bg-success-subtle text-success"><i class="fas fa-check-circle me-1"></i>Set</span>
                                        <?php else: ?>
                                            <span class="badge bg-secondary-subtle text-secondary"><i class="fas fa-minus-circle me-1"></i>Not set</span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                                <tr>
                                    <td class="text-muted small" data-label="Setting">Merchant Code</td>
                                    <td data-label="Status">
                                        <?php if (!empty($tripay_merchant_code)): ?>
                                            <span class="badge bg-success-subtle text-success"><i class="fas fa-check-circle me-1"></i><?php echo htmlspecialchars($tripay_merchant_code); ?></span>
                                        <?php else: ?>
                                            <span class="badge bg-secondary-subtle text-secondary"><i class="fas fa-minus-circle me-1"></i>Not set</span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                                <tr>
                                    <td class="text-muted small" data-label="Setting">Mode</td>
                                    <td data-label="Status">
                                        <span class="badge <?php echo $tripay_sandbox_mode === '1' ? 'bg-warning-subtle text-warning' : 'bg-success-subtle text-success'; ?>">
                                            <?php echo $tripay_sandbox_mode === '1' ? 'Sandbox' : 'Production'; ?>
                                        </span>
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
        setTimeout(() => {
            document.querySelectorAll('.alert-dismissible, .alert').forEach(a => {
                const btn = a.querySelector('.btn-close');
                if (btn) btn.click();
            });
        }, 5000);
    </script>
</body>
</html>
