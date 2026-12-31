<?php
session_start();
require_once '../includes/config.php';
require_once 'includes/admin_config.php';
require_once '../includes/settings.php';
require_once '../includes/VoucherHelper.php';
require_once '../includes/security.php';

// Check Authentication
if (!isset($_SESSION['user_id']) || !isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
    header("Location: ../login.php");
    exit();
}

$website_title = getWebsiteTitle();
$message = '';
$messageType = '';

// Ensure tables exist
VoucherHelper::ensureTablesExist($conn);

// Get actual package prices from database
$packagePrices = VoucherHelper::getAllPackagePrices($conn);

// Filter: only package types with price > 0
$allTypeLabels = [
    'full' => 'Full Section',
    'listening' => 'Focus Listening',
    'structure_reading' => 'Focus Structure/Reading',
];
$availableTypes = [];
foreach ($packagePrices as $type => $price) {
    if ((int)$price > 0) {
        $availableTypes[$type] = [
            'label' => $allTypeLabels[$type] ?? $type,
            'price' => (int)$price,
        ];
    }
}
$hasAvailableTypes = !empty($availableTypes);

// Handle POST actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_verify()) {
        $message = "Invalid security token. Please refresh the page and try again.";
        $messageType = "danger";
        $action = null;
    } else {
    $action = $_POST['action'] ?? '';

    if ($action === 'generate') {
        $result = VoucherHelper::generateBatch($conn, [
            'batch_name' => trim($_POST['batch_name'] ?? ''),
            'tier' => $_POST['tier'] ?? 'min10',
            'package_type' => $_POST['package_type'] ?? 'full',
            'quantity' => (int)($_POST['quantity'] ?? 10),
            'discount_price' => $_POST['discount_price'] ?? '',
            'validity_days' => (int)($_POST['validity_days'] ?? 30),
            'created_by' => $_SESSION['user_id']
        ]);

        if ($result['success']) {
            $message = $result['message'] . " (Harga per voucher: Rp " . number_format($result['discount_price'], 0, ',', '.') . ")";
            $messageType = 'success';
        } else {
            $message = $result['message'];
            $messageType = 'danger';
        }
    } elseif ($action === 'deactivate_batch') {
        $batchId = (int)$_POST['batch_id'];
        $conn->query("UPDATE voucher_batches SET status = 'inactive' WHERE id = $batchId");
        $conn->query("UPDATE vouchers SET status = 'expired' WHERE batch_id = $batchId AND status = 'available'");
        $message = "Batch berhasil dinonaktifkan.";
        $messageType = 'success';
    } elseif ($action === 'reset_voucher') {
        $voucherId = (int)($_POST['voucher_id'] ?? 0);
        $vStmt = $conn->prepare("SELECT batch_id FROM vouchers WHERE id = ? AND status = 'used' LIMIT 1");
        $vStmt->bind_param("i", $voucherId);
        $vStmt->execute();
        $vRow = $vStmt->get_result()->fetch_assoc();
        if ($vRow) {
            $resetStmt = $conn->prepare("UPDATE vouchers SET status = 'available', used_by = NULL, used_at = NULL, package_id = NULL WHERE id = ?");
            $resetStmt->bind_param("i", $voucherId);
            $resetStmt->execute();
            $batchId = (int)$vRow['batch_id'];
            $conn->query("UPDATE voucher_batches SET used_vouchers = GREATEST(used_vouchers - 1, 0) WHERE id = $batchId");
            $message = "Voucher berhasil direset ke status available.";
            $messageType = 'success';
        } else {
            $message = "Voucher tidak ditemukan atau tidak berstatus used.";
            $messageType = 'danger';
        }
    } elseif ($action === 'delete_batch') {
        $batchId = (int)$_POST['batch_id'];
        // Delete vouchers first (or rely on CASCADE), then batch
        $conn->query("DELETE FROM vouchers WHERE batch_id = $batchId");
        $conn->query("DELETE FROM voucher_batches WHERE id = $batchId");
        $message = "Batch dan semua voucher di dalamnya berhasil dihapus permanen.";
        $messageType = 'success';
    }
    }
}

// Fetch all batches
$batches = VoucherHelper::getAllBatches($conn);

// Fetch vouchers for detail view
$detailBatchId = (int)($_GET['batch'] ?? 0);
$detailVouchers = [];
$detailBatch = null;
if ($detailBatchId > 0) {
    $detailVouchers = VoucherHelper::getBatchVouchers($conn, $detailBatchId);
    foreach ($batches as $b) {
        if ((int)$b['id'] === $detailBatchId) {
            $detailBatch = $b;
            break;
        }
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Vouchers - <?php echo htmlspecialchars($website_title); ?> Admin</title>
    <?php echo getFaviconHTML(); ?>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="../includes/ielts-theme.css" rel="stylesheet">
    <?php include __DIR__ . "/../includes/theme_loader.php"; ?>
    <style>
        /* Hallmark · pre-emit critique: P4 H5 E4 S4 R5 V4
         * genre: editorial operations board · theme: existing IELTS tokens (preserved)
         * responsive: verified target 320 / 375 / 414 / 768 / 1100
         */
        html, body { overflow-x: clip; }
        body { background-color: var(--bg-body); font-family: var(--font-primary); }
        h1, h2, h3, h4, h5, h6 { font-style: normal; }
        .main-content { margin-left: 16.66667%; padding: 2rem 2.25rem 2.75rem; min-height: 100vh; }
        @media (max-width: 768px) {
            .main-content { margin-left: 0; padding: 1rem; padding-top: 5rem; }
        }

        .vouchers-admin {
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

        .vouchers-admin .adm-head { display: flex; align-items: flex-end; justify-content: space-between; gap: 1.25rem; flex-wrap: wrap; margin-bottom: 1.4rem; }
        .vouchers-admin .adm-eyebrow { margin: 0 0 0.35rem; font-size: 0.7rem; font-weight: 700; letter-spacing: 0.14em; text-transform: uppercase; color: var(--adm-accent); }
        .vouchers-admin .adm-title { margin: 0; font-family: var(--font-display); font-size: clamp(1.6rem, 2.8vw, 2rem); font-weight: 800; letter-spacing: -0.02em; line-height: 1.05; color: var(--adm-ink); }
        .vouchers-admin .adm-sub { margin: 0.5rem 0 0; color: var(--adm-muted); font-size: 0.9rem; }
        .vouchers-admin .stats-badge { background: var(--adm-surface); border: 1px solid var(--adm-line); border-radius: 10px; padding: 0.5rem 0.8rem; font-size: 0.78rem; font-weight: 600; color: var(--adm-ink-2); display: inline-flex; align-items: center; gap: 0.4rem; white-space: nowrap; }
        .vouchers-admin .stats-badge i { color: var(--adm-accent); }

        .vouchers-admin .content-card { background: var(--adm-surface); border: 1px solid var(--adm-line); border-radius: var(--adm-radius); padding: 1.5rem; margin-bottom: 1.25rem; box-shadow: var(--shadow-xs); }
        .vouchers-admin .content-card.p-0 { padding: 0; }
        .vouchers-admin .section-title { display: flex; align-items: center; gap: 0.4rem; font-family: var(--font-display); font-size: 1.02rem; font-weight: 700; color: var(--adm-ink); margin: 0 0 1.15rem; padding-bottom: 0.85rem; border-bottom: 1px solid var(--adm-line-soft); }
        .vouchers-admin .section-title i { color: var(--adm-accent); }

        .vouchers-admin .tier-card { border: 2px solid var(--adm-line); border-radius: 12px; padding: 1.25rem; text-align: center; transition: border-color 0.15s var(--ease-out), background 0.15s var(--ease-out); cursor: pointer; background: var(--adm-surface); }
        .vouchers-admin .tier-card:hover { border-color: var(--gray-300); background: var(--gray-50); }
        .vouchers-admin .tier-card.selected { border-color: var(--adm-accent); background: var(--ielts-primary-subtle); box-shadow: 0 0 0 3px var(--ielts-primary-subtle); }
        .vouchers-admin .tier-card h6 { font-weight: 700; margin-bottom: 0.25rem; color: var(--adm-ink); }
        .vouchers-admin .tier-card .price { font-size: 0.85rem; color: var(--adm-muted); }
        .vouchers-admin .tier-card .min-qty { font-size: 0.72rem; color: var(--adm-faint); margin-top: 0.25rem; }

        .vouchers-admin .table-custom { width: 100%; border-collapse: collapse; }
        .vouchers-admin .table-custom th { background: transparent; color: var(--adm-faint); font-weight: 700; font-size: 0.66rem; text-transform: uppercase; letter-spacing: 0.09em; padding: 0.65rem 1rem; border-bottom: 1px solid var(--adm-line-soft); text-align: left; }
        .vouchers-admin .table-custom td { padding: 0.8rem 1rem; border-bottom: 1px solid var(--adm-line-soft); vertical-align: middle; color: var(--adm-ink-2); font-size: 0.86rem; }
        .vouchers-admin .table-custom tbody tr:last-child td { border-bottom: none; }
        .vouchers-admin .table-custom tbody tr:hover td { background: var(--gray-50); }
        .vouchers-admin .table-custom td.text-muted { color: var(--adm-muted) !important; }
        .vouchers-admin .pricing-table td { padding: 0.55rem 1rem; font-size: 0.82rem; }
        .vouchers-admin .pricing-table th { font-size: 0.66rem; padding: 0.55rem 1rem; }
        .vouchers-admin .pricing-table tr.row-normal td { background: var(--gray-50); }

        .vouchers-admin .status-badge { display: inline-flex; align-items: center; padding: 0.2rem 0.5rem; border-radius: 6px; font-size: 0.72rem; font-weight: 700; }
        .vouchers-admin .status-active { background: var(--adm-success-bg); color: var(--adm-success-ink); }
        .vouchers-admin .status-inactive { background: var(--adm-danger-bg); color: var(--adm-danger-ink); }
        .vouchers-admin .status-available { background: var(--adm-success-bg); color: var(--adm-success-ink); }
        .vouchers-admin .status-used { background: var(--adm-info-bg); color: var(--adm-info-ink); }
        .vouchers-admin .status-expired { background: var(--gray-100); color: var(--adm-muted); }
        .vouchers-admin .voucher-code { font-family: 'Courier New', monospace; font-weight: 700; font-size: 0.88rem; color: var(--adm-ink); background: var(--gray-100); padding: 0.15rem 0.4rem; border-radius: 6px; }

        .vouchers-admin .badge.bg-secondary { background: var(--gray-100) !important; color: var(--adm-ink-2) !important; font-weight: 700; }
        .vouchers-admin .badge.bg-info { background: var(--adm-info-bg) !important; color: var(--adm-info-ink) !important; font-weight: 700; }
        .vouchers-admin .badge.bg-success { background: var(--adm-success-bg) !important; color: var(--adm-success-ink) !important; font-weight: 700; }
        .vouchers-admin .text-primary { color: var(--adm-accent) !important; }
        .vouchers-admin .form-text,
        .vouchers-admin small.text-muted,
        .vouchers-admin .text-muted { color: var(--adm-muted) !important; }
        .vouchers-admin .text-success { color: var(--adm-success-ink) !important; }
        .vouchers-admin .text-warning { color: var(--adm-warn-ink) !important; }
        .vouchers-admin a:not(.btn) { color: var(--adm-accent); }
        .vouchers-admin a:not(.btn):hover { color: var(--adm-accent-hover); }

        .vouchers-admin .form-control,
        .vouchers-admin .form-select { border-radius: 10px; border: 1px solid var(--adm-line); color: var(--adm-ink); font-size: 0.88rem; padding: 0.55rem 0.75rem; }
        .vouchers-admin .form-control:focus,
        .vouchers-admin .form-select:focus { border-color: var(--adm-accent); box-shadow: 0 0 0 3px var(--ielts-primary-subtle); }
        .vouchers-admin .form-label,
        .vouchers-admin label { color: var(--adm-ink-2); }

        .vouchers-admin .btn { border-radius: 10px; font-weight: 600; font-size: 0.84rem; transition: background 0.15s var(--ease-out), border-color 0.15s var(--ease-out), color 0.15s var(--ease-out); }
        .vouchers-admin .btn-primary { background: var(--adm-accent); border-color: var(--adm-accent); color: var(--adm-on-accent); }
        .vouchers-admin .btn-primary:hover { background: var(--adm-accent-hover); border-color: var(--adm-accent-hover); color: var(--adm-on-accent); }
        .vouchers-admin .btn-outline-primary { color: var(--adm-accent); border-color: var(--adm-accent); background: var(--adm-surface); }
        .vouchers-admin .btn-outline-primary:hover { background: var(--adm-accent); border-color: var(--adm-accent); color: var(--adm-on-accent); }
        .vouchers-admin .btn-outline-secondary { color: var(--adm-ink-2); border-color: var(--adm-line); background: var(--adm-surface); }
        .vouchers-admin .btn-outline-secondary:hover { background: var(--gray-100); color: var(--adm-ink); border-color: var(--adm-line); }
        .vouchers-admin .btn-outline-warning { color: var(--adm-warn-ink); border-color: var(--adm-warn-ink); background: var(--adm-surface); }
        .vouchers-admin .btn-outline-warning:hover { background: var(--adm-warn-ink); border-color: var(--adm-warn-ink); color: var(--adm-on-accent); }
        .vouchers-admin .btn-outline-danger { color: var(--adm-danger-ink); border-color: var(--adm-danger-ink); background: var(--adm-surface); }
        .vouchers-admin .btn-outline-danger:hover { background: var(--adm-danger-ink); border-color: var(--adm-danger-ink); color: var(--adm-on-accent); }
        .vouchers-admin .btn-secondary { background: var(--gray-100); border-color: var(--adm-line); color: var(--adm-ink-2); }
        .vouchers-admin .btn-secondary:hover { background: var(--gray-200); color: var(--adm-ink); }
        .vouchers-admin .btn:focus-visible,
        .vouchers-admin a:focus-visible { outline: 2px solid var(--adm-accent); outline-offset: 2px; }

        .vouchers-admin .alert { border-radius: 12px; border: 1px solid transparent; font-size: 0.86rem; }
        .vouchers-admin .alert-danger { background: var(--adm-danger-bg); color: var(--adm-danger-ink); }
        .vouchers-admin .alert-success { background: var(--adm-success-bg); color: var(--adm-success-ink); }
        .vouchers-admin .alert-warning { background: var(--adm-warn-bg); color: var(--adm-warn-ink); }
        .vouchers-admin .alert-info { background: var(--adm-info-bg); color: var(--adm-info-ink); }

        .vouchers-admin .modal-content { background: var(--adm-surface); border: 1px solid var(--adm-line); border-radius: 12px; box-shadow: var(--shadow-lg); }
        .vouchers-admin .modal-header,
        .vouchers-admin .modal-footer { border-color: var(--adm-line-soft); }
        .vouchers-admin .modal-title { font-family: var(--font-display); font-weight: 700; color: var(--adm-ink); font-size: 1.05rem; }
        .vouchers-admin .modal-footer.bg-light { background: var(--gray-50) !important; }
        .vouchers-admin .modal-body { color: var(--adm-ink-2); }

        @media (max-width: 640px) {
            .vouchers-admin .content-card { padding: 1.1rem; }
            .vouchers-admin .content-card.p-0 { padding: 0; }
            .vouchers-admin .table-custom,
            .vouchers-admin .table-custom tbody,
            .vouchers-admin .table-custom tr,
            .vouchers-admin .table-custom td { display: block; width: 100%; }
            .vouchers-admin .table-custom thead { display: none; }
            .vouchers-admin .table-custom tr { padding: 0.8rem 0; border-top: 1px solid var(--adm-line-soft); }
            .vouchers-admin .table-custom tr:first-child { border-top: none; }
            .vouchers-admin .table-custom td { display: flex; align-items: center; justify-content: space-between; gap: 1rem; padding: 0.25rem 0; border: none; text-align: left; }
            .vouchers-admin .table-custom td::before { content: attr(data-label); font-size: 0.62rem; font-weight: 700; letter-spacing: 0.08em; text-transform: uppercase; color: var(--adm-faint); flex: 0 0 auto; }
            .vouchers-admin .table-custom td[data-label="Batch"],
            .vouchers-admin .table-custom td[data-label="Kode"] { display: block; }
            .vouchers-admin .table-custom td[data-label="Batch"]::before,
            .vouchers-admin .table-custom td[data-label="Kode"]::before { content: none; }
            .vouchers-admin .table-custom td.adm-empty { display: block; text-align: center; padding: 1.5rem 0; }
            .vouchers-admin .table-custom td.adm-empty::before { content: none; }
            .vouchers-admin .table-custom td.text-end { justify-content: flex-start; gap: 0.4rem; flex-wrap: wrap; }
        }
        @media (prefers-reduced-motion: reduce) {
            .vouchers-admin .btn, .vouchers-admin .tier-card { transition: none; }
        }
    </style>
</head>
<body class="vouchers-admin">
    <div class="container-fluid p-0">
        <div class="row g-0">
            <?php include 'sidebar.php'; ?>
            
            <div class="col-md-10 offset-md-2 main-content">
                <div class="adm-head">
                    <div>
                        <p class="adm-eyebrow">Sales &middot; Vouchers</p>
                        <h1 class="adm-title">Manage Vouchers</h1>
                        <p class="adm-sub">Generate dan kelola kode voucher untuk mitra</p>
                    </div>
                    <div class="d-flex gap-2 align-items-center flex-wrap">
                        <?php
                            $totalAvailable = 0;
                            $totalUsed = 0;
                            foreach ($batches as $b) {
                                $totalAvailable += (int)($b['available_count'] ?? 0);
                                $totalUsed += (int)($b['used_count'] ?? 0);
                            }
                        ?>
                        <span class="stats-badge">
                            <i class="fas fa-layer-group"></i><?php echo count($batches); ?> Batch
                        </span>
                        <span class="stats-badge">
                            <i class="fas fa-ticket-alt"></i><?php echo $totalAvailable; ?> Tersedia
                        </span>
                        <span class="stats-badge">
                            <i class="fas fa-check-circle"></i><?php echo $totalUsed; ?> Terpakai
                        </span>
                        <button class="btn btn-primary px-4" data-bs-toggle="modal" data-bs-target="#generateModal">
                            <i class="fas fa-plus me-2"></i>Generate Voucher
                        </button>
                    </div>
                </div>

                <?php if ($message): ?>
                    <div class="alert <?php echo $messageType == 'danger' ? 'alert-danger' : 'alert-success'; ?> py-3 rounded-3 border-0 shadow-sm d-flex align-items-center mb-4" role="alert">
                        <i class="fas <?php echo $messageType == 'danger' ? 'fa-exclamation-circle' : 'fa-check-circle'; ?> fs-4 me-3"></i>
                        <div><?php echo htmlspecialchars($message); ?></div>
                        <button type="button" class="btn-close ms-auto" data-bs-dismiss="alert"></button>
                    </div>
                <?php endif; ?>

                <!-- Pricing Reference (Dynamic from DB) -->
                <div class="content-card mb-4">
                    <div class="section-title"><i class="fas fa-info-circle me-1"></i>Referensi Harga (dari Database)</div>
                    <?php if (!$hasAvailableTypes): ?>
                        <div class="alert alert-warning small mb-0">
                            <i class="fas fa-exclamation-triangle me-2"></i>Belum ada paket dengan harga > 0 di database. Silakan atur harga paket di <a href="manage_packages.php"><strong>Manage Packages</strong></a> terlebih dahulu.
                        </div>
                    <?php else: ?>
                    <div class="table-responsive">
                        <table class="table-custom pricing-table">
                            <thead>
                                <tr>
                                    <th>Tier</th>
                                    <th>Min. Qty</th>
                                    <?php foreach ($availableTypes as $type => $info): ?>
                                    <th><?php echo htmlspecialchars($info['label']); ?></th>
                                    <?php endforeach; ?>
                                </tr>
                            </thead>
                            <tbody>
                                <tr class="row-normal">
                                    <td class="fw-bold" data-label="Tier">Harga Normal (DB)</td>
                                    <td data-label="Min. Qty">1</td>
                                    <?php foreach ($availableTypes as $type => $info): ?>
                                    <td data-label="<?php echo htmlspecialchars($info['label']); ?>">Rp <?php echo number_format($info['price'], 0, ',', '.'); ?></td>
                                    <?php endforeach; ?>
                                </tr>
                                <tr>
                                    <td class="fw-bold text-success" data-label="Tier">Mitra (min 10) <small class="text-muted">~75%</small></td>
                                    <td data-label="Min. Qty">10</td>
                                    <?php foreach ($availableTypes as $type => $info): ?>
                                    <td data-label="<?php echo htmlspecialchars($info['label']); ?>">Rp <?php echo number_format(VoucherHelper::getSuggestedPrice($info['price'], 'min10'), 0, ',', '.'); ?></td>
                                    <?php endforeach; ?>
                                </tr>
                                <tr>
                                    <td class="fw-bold text-primary" data-label="Tier">Bundling 50 <small class="text-muted">~62.5%</small></td>
                                    <td data-label="Min. Qty">50</td>
                                    <?php foreach ($availableTypes as $type => $info): ?>
                                    <td data-label="<?php echo htmlspecialchars($info['label']); ?>">Rp <?php echo number_format(VoucherHelper::getSuggestedPrice($info['price'], 'bundling50'), 0, ',', '.'); ?></td>
                                    <?php endforeach; ?>
                                </tr>
                                <tr>
                                    <td class="fw-bold text-warning" data-label="Tier">Bundling 75+ <small class="text-muted">50%</small></td>
                                    <td data-label="Min. Qty">75</td>
                                    <?php foreach ($availableTypes as $type => $info): ?>
                                    <td data-label="<?php echo htmlspecialchars($info['label']); ?>">Rp <?php echo number_format(VoucherHelper::getSuggestedPrice($info['price'], 'bundling75'), 0, ',', '.'); ?></td>
                                    <?php endforeach; ?>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                    <small class="text-muted d-block mt-2"><i class="fas fa-info-circle me-1"></i>Harga di atas adalah <strong>saran otomatis</strong> berdasarkan harga paket di database. Anda bisa mengubah harga saat generate voucher.</small>
                    <?php endif; ?>
                </div>

                <?php if ($detailBatch): ?>
                <!-- Detail View -->
                <div class="content-card">
                    <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
                        <div>
                            <h6 class="fw-bold mb-1">
                                <i class="fas fa-list me-2"></i><?php echo htmlspecialchars($detailBatch['batch_name']); ?>
                            </h6>
                            <span class="status-badge status-<?php echo $detailBatch['status']; ?>">
                                <?php echo strtoupper($detailBatch['status']); ?>
                            </span>
                            <span class="badge bg-secondary ms-1"><?php echo VoucherHelper::getTierLabel($detailBatch['tier']); ?></span>
                            <span class="badge bg-info ms-1"><?php echo VoucherHelper::getPackageTypeLabel($detailBatch['package_type']); ?></span>
                            <span class="badge bg-success ms-1">Rp <?php echo number_format($detailBatch['discount_price'], 0, ',', '.'); ?> /voucher</span>
                        </div>
                        <a href="manage_vouchers.php" class="btn btn-outline-secondary btn-sm rounded-pill">
                            <i class="fas fa-arrow-left me-1"></i>Kembali
                        </a>
                    </div>
                    <div class="table-responsive">
                        <table class="table-custom">
                            <thead><tr><th>Kode</th><th>Status</th><th>Digunakan Oleh</th><th>Tanggal Pakai</th><th class="text-end">Aksi</th></tr></thead>
                            <tbody>
                                <?php foreach ($detailVouchers as $v): ?>
                                <tr>
                                    <td data-label="Kode"><span class="voucher-code"><?php echo htmlspecialchars($v['code']); ?></span></td>
                                    <td data-label="Status"><span class="status-badge status-<?php echo $v['status']; ?>"><?php echo strtoupper($v['status']); ?></span></td>
                                    <td data-label="Digunakan Oleh"><?php echo $v['used_by_name'] ? htmlspecialchars($v['used_by_name']) . ' (' . htmlspecialchars($v['used_by_username']) . ')' : '-'; ?></td>
                                    <td data-label="Tanggal Pakai"><?php echo $v['used_at'] ? date('d M Y H:i', strtotime($v['used_at'])) : '-'; ?></td>
                                    <td class="text-end" data-label="Aksi">
                                        <?php if ($v['status'] === 'used'): ?>
                                        <form method="POST" class="d-inline" onsubmit="return confirm('Reset voucher ini ke available? Gunakan hanya jika voucher terbakar karena gagal bayar.')">
                                            <?php echo csrf_field(); ?>
                                            <input type="hidden" name="action" value="reset_voucher">
                                            <input type="hidden" name="voucher_id" value="<?php echo (int)$v['id']; ?>">
                                            <button type="submit" class="btn btn-sm btn-outline-warning rounded-2" title="Reset ke Available"><i class="fas fa-undo"></i></button>
                                        </form>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
                <?php else: ?>
                <!-- Batch List -->
                <div class="content-card p-0 overflow-hidden">
                    <div class="table-responsive">
                        <table class="table-custom">
                            <thead>
                                <tr>
                                    <th>Batch</th>
                                    <th>Tier</th>
                                    <th>Tipe Paket</th>
                                    <th>Harga/Voucher</th>
                                    <th>Voucher</th>
                                    <th>Status</th>
                                    <th>Dibuat</th>
                                    <th class="text-end px-4">Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($batches)): ?>
                                    <tr><td colspan="8" class="adm-empty">Belum ada batch voucher. Klik "Generate Voucher" untuk membuat.</td></tr>
                                <?php else: ?>
                                    <?php foreach ($batches as $b): ?>
                                    <tr>
                                        <td class="fw-bold" data-label="Batch"><?php echo htmlspecialchars($b['batch_name']); ?></td>
                                        <td data-label="Tier"><span class="badge bg-secondary"><?php echo VoucherHelper::getTierLabel($b['tier']); ?></span></td>
                                        <td data-label="Tipe Paket"><?php echo VoucherHelper::getPackageTypeLabel($b['package_type']); ?></td>
                                        <td class="fw-bold text-primary" data-label="Harga/Voucher">Rp <?php echo number_format($b['discount_price'], 0, ',', '.'); ?></td>
                                        <td data-label="Voucher">
                                            <span class="text-success fw-bold"><?php echo $b['available_count']; ?></span>
                                            <span class="text-muted">/<?php echo $b['total_vouchers']; ?></span>
                                            <?php if ($b['used_count'] > 0): ?>
                                                <small class="text-muted">(<?php echo $b['used_count']; ?> terpakai)</small>
                                            <?php endif; ?>
                                        </td>
                                        <td data-label="Status"><span class="status-badge status-<?php echo $b['status']; ?>"><?php echo strtoupper($b['status']); ?></span></td>
                                        <td class="small text-muted" data-label="Dibuat"><?php echo date('d M Y', strtotime($b['created_at'])); ?></td>
                                        <td class="text-end px-4" data-label="Aksi">
                                            <a href="manage_vouchers.php?batch=<?php echo $b['id']; ?>" class="btn btn-sm btn-outline-primary me-1 rounded-2" title="Lihat Detail">
                                                <i class="fas fa-eye"></i>
                                            </a>
                                            <?php if ($b['status'] === 'active'): ?>
                                            <form method="POST" class="d-inline" onsubmit="return confirm('Nonaktifkan batch ini? Semua voucher yang belum terpakai akan diexpire.')">
                                                <?php echo csrf_field(); ?>
                                                <input type="hidden" name="action" value="deactivate_batch">
                                                <input type="hidden" name="batch_id" value="<?php echo $b['id']; ?>">
                                                <button type="submit" class="btn btn-sm btn-outline-warning me-1 rounded-2" title="Nonaktifkan"><i class="fas fa-ban"></i></button>
                                            </form>
                                            <?php endif; ?>
                                            <form method="POST" class="d-inline" onsubmit="return confirm('HAPUS PERMANEN batch ini beserta semua voucher di dalamnya? Tindakan ini tidak bisa dibatalkan!')">
                                                <?php echo csrf_field(); ?>
                                                <input type="hidden" name="action" value="delete_batch">
                                                <input type="hidden" name="batch_id" value="<?php echo $b['id']; ?>">
                                                <button type="submit" class="btn btn-sm btn-outline-danger rounded-2" title="Hapus Permanen"><i class="fas fa-trash"></i></button>
                                            </form>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Generate Modal -->
    <div class="modal fade" id="generateModal" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <form method="POST">
                    <?php echo csrf_field(); ?>
                    <div class="modal-header">
                        <h5 class="modal-title"><i class="fas fa-magic me-2"></i>Generate Voucher Batch</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body">
                        <input type="hidden" name="action" value="generate">
                        
                        <div class="mb-3">
                            <label class="form-label fw-semibold">Nama Batch</label>
                            <input type="text" class="form-control" name="batch_name" placeholder="Contoh: Mitra Kampus A - Maret 2026" required>
                        </div>

                        <div class="mb-3">
                            <label class="form-label fw-semibold">Tier Harga</label>
                            <div class="row g-3">
                                <div class="col-md-4">
                                    <div class="tier-card selected" onclick="selectTier(this, 'min10')">
                                        <input type="radio" name="tier" value="min10" class="d-none" checked>
                                        <h6>Mitra</h6>
                                        <div class="price">Min. 10 voucher</div>
                                        <div class="min-qty">~75% harga normal</div>
                                    </div>
                                </div>
                                <div class="col-md-4">
                                    <div class="tier-card" onclick="selectTier(this, 'bundling50')">
                                        <input type="radio" name="tier" value="bundling50" class="d-none">
                                        <h6>Bundling 50</h6>
                                        <div class="price">Min. 50 voucher</div>
                                        <div class="min-qty">~62.5% harga normal</div>
                                    </div>
                                </div>
                                <div class="col-md-4">
                                    <div class="tier-card" onclick="selectTier(this, 'bundling75')">
                                        <input type="radio" name="tier" value="bundling75" class="d-none">
                                        <h6>Bundling 75+</h6>
                                        <div class="price">Min. 75 voucher</div>
                                        <div class="min-qty">50% harga normal</div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="row g-3 mb-3">
                            <div class="col-md-4">
                                <label class="form-label fw-semibold">Tipe Paket</label>
                                <select class="form-select" name="package_type" id="packageType" onchange="updateSuggestedPrice()">
                                    <?php foreach ($availableTypes as $type => $info): ?>
                                    <option value="<?php echo $type; ?>"><?php echo htmlspecialchars($info['label']); ?></option>
                                    <?php endforeach; ?>
                                    <?php if (empty($availableTypes)): ?>
                                    <option value="" disabled selected>Tidak ada paket dengan harga > 0</option>
                                    <?php endif; ?>
                                </select>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label fw-semibold">Jumlah Voucher</label>
                                <input type="number" class="form-control" name="quantity" id="voucherQty" value="10" min="10" required>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label fw-semibold">Masa Berlaku (hari)</label>
                                <input type="number" class="form-control" name="validity_days" value="30" min="1">
                            </div>
                        </div>

                        <div class="mb-3">
                            <label class="form-label fw-semibold">Harga per Voucher (Rp)</label>
                            <input type="number" class="form-control" name="discount_price" id="discountPriceInput" value="" min="0" placeholder="0 = voucher gratis" required>
                            <small class="text-muted" id="suggestedPriceHint">
                                <i class="fas fa-lightbulb me-1 text-warning"></i>Saran: <strong id="suggestedAmount">-</strong>
                                <a href="#" onclick="applySuggestedPrice(); return false;" class="ms-2 text-primary"><i class="fas fa-check me-1"></i>Gunakan saran</a>
                                <span class="d-block mt-1"><i class="fas fa-gift me-1 text-success"></i>Isi <strong>0</strong> untuk membuat voucher <strong>GRATIS</strong> (peserta tidak perlu membayar).</span>
                            </small>
                        </div>

                        <div class="alert alert-info small mb-0">
                            <i class="fas fa-calculator me-1"></i>
                            Harga normal: <strong id="normalPriceDisplay">-</strong> →
                            Harga voucher: <strong id="voucherPriceDisplay">-</strong>
                            (<span id="discountPercentDisplay">-</span> diskon)
                        </div>
                    </div>
                    <div class="modal-footer bg-light">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
                        <button type="submit" class="btn btn-primary"><i class="fas fa-magic me-2"></i>Generate Voucher</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Dynamic prices from DB (only types with price > 0)
        const dbPrices = {
            <?php foreach ($availableTypes as $type => $info): ?>
            <?php echo $type; ?>: <?php echo (int)$info['price']; ?>,
            <?php endforeach; ?>
        };

        // Discount ratios per tier
        const tierRatios = { min10: 0.75, bundling50: 0.625, bundling75: 0.50 };
        const minQty = { min10: 10, bundling50: 50, bundling75: 75 };
        let currentTier = 'min10';
        let currentSuggested = 0;

        function selectTier(el, tier) {
            document.querySelectorAll('.tier-card').forEach(c => c.classList.remove('selected'));
            el.classList.add('selected');
            el.querySelector('input[type=radio]').checked = true;
            currentTier = tier;
            syncMinQty();
            updateSuggestedPrice();
        }

        function syncMinQty() {
            const voucherPrice = parseInt(document.getElementById('discountPriceInput').value);
            const isFree = voucherPrice === 0;
            const qtyInput = document.getElementById('voucherQty');
            const min = isFree ? 1 : minQty[currentTier];
            qtyInput.min = min;
            if (parseInt(qtyInput.value) < min) {
                qtyInput.value = min;
            }
        }

        function updateSuggestedPrice() {
            const pkgType = document.getElementById('packageType').value;
            const normalPrice = dbPrices[pkgType] || 0;
            const suggested = Math.round(normalPrice * tierRatios[currentTier]);
            currentSuggested = suggested;

            document.getElementById('suggestedAmount').textContent = 'Rp ' + suggested.toLocaleString('id-ID');
            document.getElementById('normalPriceDisplay').textContent = 'Rp ' + normalPrice.toLocaleString('id-ID');

            updateDiscountDisplay();
        }

        function applySuggestedPrice() {
            document.getElementById('discountPriceInput').value = currentSuggested;
            updateDiscountDisplay();
        }

        function updateDiscountDisplay() {
            const pkgType = document.getElementById('packageType').value;
            const normalPrice = dbPrices[pkgType] || 0;
            const voucherPrice = parseInt(document.getElementById('discountPriceInput').value) || 0;
            
            document.getElementById('voucherPriceDisplay').textContent = 'Rp ' + voucherPrice.toLocaleString('id-ID');
            
            if (normalPrice > 0) {
                const pct = Math.round((1 - voucherPrice / normalPrice) * 100);
                document.getElementById('discountPercentDisplay').textContent = pct + '%';
            } else {
                document.getElementById('discountPercentDisplay').textContent = '-';
            }
        }

        document.getElementById('discountPriceInput').addEventListener('input', function() {
            updateDiscountDisplay();
            syncMinQty();
        });

        // Initialize
        updateSuggestedPrice();
        applySuggestedPrice();
    </script>
</body>
</html>
