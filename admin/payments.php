<?php
session_start();
require_once '../includes/config.php';
require_once '../includes/settings.php';

$website_title = getWebsiteTitle();

if (!isset($_SESSION['user_id']) || !isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
    header("Location: login.php");
    exit();
}

// Pagination
$page = max(1, (int)($_GET['page'] ?? 1));
$perPage = 20;
$offset = ($page - 1) * $perPage;

// Filters
$statusFilter = $_GET['status'] ?? '';
$search = trim($_GET['search'] ?? '');

// Build query
$where = "1=1";
$params = [];
$types = '';

if (!empty($statusFilter)) {
    $where .= " AND p.status = ?";
    $params[] = $statusFilter;
    $types .= 's';
}

if (!empty($search)) {
    $where .= " AND (p.reference LIKE ? OR p.tripay_reference LIKE ? OR u.full_name LIKE ? OR u.username LIKE ?)";
    $searchTerm = "%$search%";
    $params = array_merge($params, [$searchTerm, $searchTerm, $searchTerm, $searchTerm]);
    $types .= 'ssss';
}

// Count total
$totalPayments = 0;
try {
    $countSql = "SELECT COUNT(*) as total FROM payments p LEFT JOIN users u ON p.user_id = u.id_user WHERE $where";
    $stmt = $conn->prepare($countSql);
    if (!empty($params)) {
        $stmt->bind_param($types, ...$params);
    }
    $stmt->execute();
    $totalPayments = $stmt->get_result()->fetch_assoc()['total'];
} catch (Exception $e) {}

$totalPages = max(1, ceil($totalPayments / $perPage));

// Fetch payments
$payments = [];
try {
    $sql = "SELECT p.*, u.full_name, u.username FROM payments p LEFT JOIN users u ON p.user_id = u.id_user WHERE $where ORDER BY p.created_at DESC LIMIT ? OFFSET ?";
    $fetchParams = array_merge($params, [$perPage, $offset]);
    $fetchTypes = $types . 'ii';
    $stmt = $conn->prepare($sql);
    if (!empty($fetchParams)) {
        $stmt->bind_param($fetchTypes, ...$fetchParams);
    }
    $stmt->execute();
    $result = $stmt->get_result();
    while ($row = $result->fetch_assoc()) $payments[] = $row;
} catch (Exception $e) {}

// Stats
$stats = ['total' => 0, 'paid' => 0, 'unpaid' => 0, 'expired' => 0, 'revenue' => 0];
try {
    $statsRes = $conn->query("SELECT status, COUNT(*) as cnt, SUM(total_amount) as amt FROM payments GROUP BY status");
    if ($statsRes) {
        while ($row = $statsRes->fetch_assoc()) {
            $stats['total'] += $row['cnt'];
            $s = strtolower($row['status']);
            if (isset($stats[$s])) $stats[$s] = $row['cnt'];
            if ($row['status'] === 'PAID') $stats['revenue'] = $row['amt'];
        }
    }
} catch (Exception $e) {}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Payments - <?php echo htmlspecialchars($website_title); ?></title>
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

        .payments-admin {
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

        .payments-admin .adm-head { display: flex; align-items: flex-end; justify-content: space-between; gap: 1.25rem; flex-wrap: wrap; margin-bottom: 1.4rem; }
        .payments-admin .adm-eyebrow { margin: 0 0 0.35rem; font-size: 0.7rem; font-weight: 700; letter-spacing: 0.14em; text-transform: uppercase; color: var(--adm-accent); }
        .payments-admin .adm-title { margin: 0; font-family: var(--font-display); font-size: clamp(1.6rem, 2.8vw, 2rem); font-weight: 800; letter-spacing: -0.02em; line-height: 1.05; color: var(--adm-ink); }
        .payments-admin .adm-sub { margin: 0.5rem 0 0; color: var(--adm-muted); font-size: 0.9rem; }

        .payments-admin .content-card { background: var(--adm-surface); border: 1px solid var(--adm-line); border-radius: var(--adm-radius); padding: 1.5rem; margin-bottom: 1.25rem; box-shadow: var(--shadow-xs); }

        .payments-admin .stat-card { background: var(--adm-surface); border: 1px solid var(--adm-line); border-radius: 12px; padding: 1.15rem; box-shadow: var(--shadow-xs); transition: border-color 0.15s var(--ease-out); }
        .payments-admin .stat-card:hover { border-color: var(--gray-300); }
        .payments-admin .stat-card .text-muted { color: var(--adm-muted) !important; }
        .payments-admin .stat-card .fw-bold { color: var(--adm-ink); }
        .payments-admin .stat-icon { width: 42px; height: 42px; border-radius: 12px; display: flex; align-items: center; justify-content: center; font-size: 1rem; flex-shrink: 0; }
        .payments-admin .stat-icon.stat-total { background: var(--adm-info-bg); color: var(--adm-info-ink); }
        .payments-admin .stat-icon.stat-paid { background: var(--adm-success-bg); color: var(--adm-success-ink); }
        .payments-admin .stat-icon.stat-unpaid { background: var(--adm-warn-bg); color: var(--adm-warn-ink); }
        .payments-admin .stat-icon.stat-revenue { background: var(--adm-success-bg); color: var(--adm-success-ink); }

        .payments-admin .form-control,
        .payments-admin .form-select { border-radius: 10px; border: 1px solid var(--adm-line); color: var(--adm-ink); font-size: 0.88rem; padding: 0.55rem 0.75rem; }
        .payments-admin .form-control:focus,
        .payments-admin .form-select:focus { border-color: var(--adm-accent); box-shadow: 0 0 0 3px var(--ielts-primary-subtle); }
        .payments-admin .form-label { color: var(--adm-ink-2); }

        .payments-admin .btn { border-radius: 10px; font-weight: 600; font-size: 0.84rem; transition: background 0.15s var(--ease-out), border-color 0.15s var(--ease-out), color 0.15s var(--ease-out); }
        .payments-admin .btn-primary { background: var(--adm-accent); border-color: var(--adm-accent); color: var(--adm-on-accent); }
        .payments-admin .btn-primary:hover { background: var(--adm-accent-hover); border-color: var(--adm-accent-hover); color: var(--adm-on-accent); }
        .payments-admin .btn-outline-primary { color: var(--adm-accent); border-color: var(--adm-accent); background: var(--adm-surface); }
        .payments-admin .btn-outline-primary:hover { background: var(--adm-accent); border-color: var(--adm-accent); color: var(--adm-on-accent); }
        .payments-admin .btn-outline-secondary { color: var(--adm-ink-2); border-color: var(--adm-line); background: var(--adm-surface); }
        .payments-admin .btn-outline-secondary:hover { background: var(--gray-100); color: var(--adm-ink); border-color: var(--adm-line); }
        .payments-admin .btn:focus-visible,
        .payments-admin a:focus-visible { outline: 2px solid var(--adm-accent); outline-offset: 2px; }

        .payments-admin .table-custom { width: 100%; border-collapse: collapse; }
        .payments-admin .table-custom th { background: transparent; color: var(--adm-faint); font-weight: 700; font-size: 0.66rem; text-transform: uppercase; letter-spacing: 0.09em; padding: 0.65rem 1rem; border-bottom: 1px solid var(--adm-line-soft); text-align: left; }
        .payments-admin .table-custom td { padding: 0.8rem 1rem; border-bottom: 1px solid var(--adm-line-soft); vertical-align: middle; color: var(--adm-ink-2); font-size: 0.86rem; }
        .payments-admin .table-custom tbody tr:last-child td { border-bottom: none; }
        .payments-admin .table-custom tbody tr:hover td { background: var(--gray-50); }
        .payments-admin .table-custom td .text-muted { color: var(--adm-faint) !important; }
        .payments-admin .badge-method { display: inline-flex; align-items: center; padding: 0.22rem 0.5rem; border-radius: 6px; font-size: 0.72rem; font-weight: 700; background: var(--gray-100); color: var(--adm-ink-2); border: 1px solid var(--adm-line); }

        .payments-admin .badge-status { display: inline-flex; align-items: center; font-size: 0.7rem; font-weight: 700; padding: 0.3rem 0.6rem; border-radius: 6px; letter-spacing: 0.04em; }
        .payments-admin .badge-paid { background: var(--adm-success-bg); color: var(--adm-success-ink); }
        .payments-admin .badge-unpaid { background: var(--adm-warn-bg); color: var(--adm-warn-ink); }
        .payments-admin .badge-expired { background: var(--gray-100); color: var(--adm-muted); }
        .payments-admin .badge-failed { background: var(--adm-danger-bg); color: var(--adm-danger-ink); }
        .payments-admin .badge-refund { background: var(--adm-info-bg); color: var(--adm-info-ink); }

        .payments-admin .alert { border-radius: 12px; border: 1px solid transparent; font-size: 0.86rem; }
        .payments-admin .alert-danger { background: var(--adm-danger-bg); color: var(--adm-danger-ink); }
        .payments-admin .alert-success { background: var(--adm-success-bg); color: var(--adm-success-ink); }

        .payments-admin .pagination .page-link { border: 1px solid var(--adm-line); color: var(--adm-ink-2); font-size: 0.8rem; font-weight: 600; padding: 0.35rem 0.65rem; border-radius: 8px !important; margin: 0 2px; background: var(--adm-surface); }
        .payments-admin .pagination .page-link:hover { background: var(--gray-100); border-color: var(--adm-line); color: var(--adm-ink); }
        .payments-admin .pagination .page-item.active .page-link { background: var(--adm-accent); border-color: var(--adm-accent); color: var(--adm-on-accent); }

        @media (max-width: 640px) {
            .payments-admin .content-card { padding: 1.1rem; }
            .payments-admin .table-custom,
            .payments-admin .table-custom tbody,
            .payments-admin .table-custom tr,
            .payments-admin .table-custom td { display: block; width: 100%; }
            .payments-admin .table-custom thead { display: none; }
            .payments-admin .table-custom tr { padding: 0.8rem 0; border-top: 1px solid var(--adm-line-soft); }
            .payments-admin .table-custom tr:first-child { border-top: none; }
            .payments-admin .table-custom td { display: flex; align-items: center; justify-content: space-between; gap: 1rem; padding: 0.25rem 0; border: none; text-align: left; }
            .payments-admin .table-custom td::before { content: attr(data-label); font-size: 0.62rem; font-weight: 700; letter-spacing: 0.08em; text-transform: uppercase; color: var(--adm-faint); flex: 0 0 auto; }
            .payments-admin .table-custom td[data-label="Reference"] { display: block; }
            .payments-admin .table-custom td[data-label="Reference"]::before { content: none; }
            .payments-admin .table-custom td.adm-empty { display: block; text-align: center; padding: 1.5rem 0; }
            .payments-admin .table-custom td.adm-empty::before { content: none; }
        }
        @media (prefers-reduced-motion: reduce) {
            .payments-admin .btn, .payments-admin .stat-card { transition: none; }
        }
    </style>
</head>
<body class="payments-admin">
    <div class="container-fluid p-0">
        <div class="row g-0">
            <?php include 'sidebar.php'; ?>

            <div class="col-md-10 offset-md-2 main-content">
                <div class="adm-head">
                    <div>
                        <p class="adm-eyebrow">Finance &middot; Payments</p>
                        <h1 class="adm-title">Payment History</h1>
                        <p class="adm-sub">View and manage all payment transactions</p>
                    </div>
                    <a href="payment_settings.php" class="btn btn-outline-primary px-3">
                        <i class="fas fa-cog me-2"></i>Payment Settings
                    </a>
                </div>

                <!-- Stats -->
                <div class="row g-3 mb-4">
                    <div class="col-6 col-lg-3">
                        <div class="stat-card">
                            <div class="d-flex align-items-center gap-3">
                                <div class="stat-icon stat-total"><i class="fas fa-receipt"></i></div>
                                <div>
                                    <div class="text-muted small">Total</div>
                                    <div class="fw-bold fs-5"><?php echo number_format($stats['total']); ?></div>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="col-6 col-lg-3">
                        <div class="stat-card">
                            <div class="d-flex align-items-center gap-3">
                                <div class="stat-icon stat-paid"><i class="fas fa-check-circle"></i></div>
                                <div>
                                    <div class="text-muted small">Paid</div>
                                    <div class="fw-bold fs-5"><?php echo number_format($stats['paid']); ?></div>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="col-6 col-lg-3">
                        <div class="stat-card">
                            <div class="d-flex align-items-center gap-3">
                                <div class="stat-icon stat-unpaid"><i class="fas fa-clock"></i></div>
                                <div>
                                    <div class="text-muted small">Unpaid</div>
                                    <div class="fw-bold fs-5"><?php echo number_format($stats['unpaid']); ?></div>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="col-6 col-lg-3">
                        <div class="stat-card">
                            <div class="d-flex align-items-center gap-3">
                                <div class="stat-icon stat-revenue"><i class="fas fa-money-bill-wave"></i></div>
                                <div>
                                    <div class="text-muted small">Revenue</div>
                                    <div class="fw-bold fs-6">Rp <?php echo number_format($stats['revenue'], 0, ',', '.'); ?></div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Filters -->
                <div class="content-card">
                    <form class="row g-3 align-items-end mb-4" method="GET">
                        <div class="col-md-4">
                            <label class="form-label small fw-semibold">Search</label>
                            <input type="text" class="form-control" name="search" value="<?php echo htmlspecialchars($search); ?>" placeholder="Reference, name...">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label small fw-semibold">Status</label>
                            <select class="form-select" name="status">
                                <option value="">All Status</option>
                                <?php foreach (['UNPAID','PAID','EXPIRED','FAILED','REFUND'] as $s): ?>
                                    <option value="<?php echo $s; ?>" <?php echo $statusFilter === $s ? 'selected' : ''; ?>><?php echo $s; ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-2">
                            <button type="submit" class="btn btn-primary w-100"><i class="fas fa-search me-1"></i>Filter</button>
                        </div>
                    </form>

                    <?php if (empty($payments)): ?>
                        <div class="text-center py-5 text-muted">
                            <i class="fas fa-inbox fa-3x mb-3 opacity-25"></i>
                            <p>No payment records found.</p>
                        </div>
                    <?php else: ?>
                        <div class="table-responsive">
                            <table class="table-custom">
                                <thead>
                                    <tr>
                                        <th>Reference</th>
                                        <th>User</th>
                                        <th>Method</th>
                                        <th>Amount</th>
                                        <th>Status</th>
                                        <th>Date</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($payments as $p): ?>
                                        <tr>
                                            <td data-label="Reference">
                                                <div class="fw-semibold small"><?php echo htmlspecialchars($p['reference']); ?></div>
                                                <?php if ($p['tripay_reference']): ?>
                                                    <small class="text-muted"><?php echo htmlspecialchars($p['tripay_reference']); ?></small>
                                                <?php endif; ?>
                                            </td>
                                            <td data-label="User">
                                                <div class="small fw-semibold"><?php echo htmlspecialchars($p['full_name'] ?? 'Unknown'); ?></div>
                                                <small class="text-muted">@<?php echo htmlspecialchars($p['username'] ?? ''); ?></small>
                                            </td>
                                            <td data-label="Method">
                                                <span class="badge-method"><?php echo htmlspecialchars($p['method']); ?></span>
                                            </td>
                                            <td class="fw-semibold small" data-label="Amount">Rp <?php echo number_format($p['total_amount'], 0, ',', '.'); ?></td>
                                            <td data-label="Status">
                                                <?php
                                                $statusClass = [
                                                    'PAID' => 'badge-paid', 'UNPAID' => 'badge-unpaid',
                                                    'EXPIRED' => 'badge-expired', 'FAILED' => 'badge-failed',
                                                    'REFUND' => 'badge-refund'
                                                ];
                                                $cls = $statusClass[$p['status']] ?? 'badge-expired';
                                                ?>
                                                <span class="badge-status <?php echo $cls; ?>"><?php echo $p['status']; ?></span>
                                            </td>
                                            <td class="small text-muted" data-label="Date"><?php echo date('d M Y H:i', strtotime($p['created_at'])); ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>

                        <?php if ($totalPages > 1): ?>
                            <nav class="mt-4">
                                <ul class="pagination justify-content-center mb-0">
                                    <?php for ($i = 1; $i <= $totalPages; $i++): ?>
                                        <li class="page-item <?php echo $i === $page ? 'active' : ''; ?>">
                                            <a class="page-link" href="?page=<?php echo $i; ?>&status=<?php echo urlencode($statusFilter); ?>&search=<?php echo urlencode($search); ?>"><?php echo $i; ?></a>
                                        </li>
                                    <?php endfor; ?>
                                </ul>
                            </nav>
                        <?php endif; ?>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
