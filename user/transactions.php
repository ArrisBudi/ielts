<?php
session_start();
require_once '../includes/config.php';
require_once '../includes/settings.php';
require_once '../includes/TripayHelper.php';

if (!isset($_SESSION['user_id']) || !isset($_SESSION['role']) || $_SESSION['role'] !== 'student') {
    header("Location: ../login.php");
    exit();
}

$website_title = getWebsiteTitle();
$full_name = $_SESSION['full_name'] ?? 'Student';
$user_id = $_SESSION['user_id'];

$per_page = 20;
$page = max(1, (int)($_GET['page'] ?? 1));
$offset = ($page - 1) * $per_page;

$total_tx = 0; $total_paid = 0; $total_unpaid = 0; $total_amount = 0;
$stats_stmt = $conn->prepare("SELECT COUNT(*) AS total_tx, COALESCE(SUM(CASE WHEN status = 'PAID' THEN 1 ELSE 0 END), 0) AS total_paid, COALESCE(SUM(CASE WHEN status = 'UNPAID' THEN 1 ELSE 0 END), 0) AS total_unpaid, COALESCE(SUM(CASE WHEN status = 'PAID' THEN amount ELSE 0 END), 0) AS total_amount FROM payments WHERE user_id = ?");
if ($stats_stmt) {
    $stats_stmt->bind_param("i", $user_id);
    $stats_stmt->execute();
    $stats = $stats_stmt->get_result()->fetch_assoc();
    $total_tx = (int)($stats['total_tx'] ?? 0);
    $total_paid = (int)($stats['total_paid'] ?? 0);
    $total_unpaid = (int)($stats['total_unpaid'] ?? 0);
    $total_amount = (int)($stats['total_amount'] ?? 0);
    $stats_stmt->close();
}

$total_pages = max(1, (int)ceil($total_tx / $per_page));
if ($page > $total_pages) {
    $page = $total_pages;
    $offset = ($page - 1) * $per_page;
}

$query = "SELECT p.*, tp.name AS package_name FROM payments p LEFT JOIN test_packages tp ON p.package_id = tp.id WHERE p.user_id = ? ORDER BY p.created_at DESC LIMIT ? OFFSET ?";
$stmt = $conn->prepare($query);
$stmt->bind_param("iii", $user_id, $per_page, $offset);
$stmt->execute();
$transactions = $stmt->get_result();

$page_title = 'Transactions';
$active_page = 'wallet';
$page_css = '
    .stat-mini{background:#fff;border:1px solid var(--border-color);border-radius:12px;padding:0.75rem 1rem;text-align:center;transition:all 0.2s;}
    .stat-mini:hover{border-color:var(--iot-teal);box-shadow:0 4px 12px rgba(0,0,0,0.04);}
    .stat-mini .val{font-size:1.2rem;font-weight:800;line-height:1.2;}
    .stat-mini .lbl{font-size:0.68rem;color:var(--gray-500);font-weight:500;}
    .tx-card{background:#fff;border:1px solid var(--border-color);border-radius:14px;overflow:hidden;margin-bottom:0.6rem;transition:all 0.2s;display:flex;}
    .tx-card:hover{border-color:var(--iot-teal);box-shadow:0 6px 16px -4px rgba(0,0,0,0.06);}
    .tx-accent{width:4px;flex-shrink:0;}
    .tx-accent-paid{background:linear-gradient(180deg,#22c55e,#16a34a);}
    .tx-accent-unpaid{background:linear-gradient(180deg,#f59e0b,#d97706);}
    .tx-accent-failed{background:linear-gradient(180deg,#ef4444,#dc2626);}
    .tx-accent-other{background:linear-gradient(180deg,#94a3b8,#64748b);}
    .tx-body{flex:1;padding:0.85rem 1rem;display:flex;justify-content:space-between;align-items:center;gap:1rem;}
    .tx-left{min-width:0;flex:1;}
    .tx-name{font-size:0.88rem;font-weight:700;color:var(--gray-900);margin:0;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;}
    .tx-meta{font-size:0.68rem;color:var(--gray-400);display:flex;gap:0.6rem;margin-top:0.15rem;flex-wrap:wrap;align-items:center;}
    .tx-meta i{font-size:0.55rem;margin-right:0.15rem;}
    .tx-right{text-align:right;flex-shrink:0;display:flex;flex-direction:column;align-items:flex-end;gap:0.25rem;}
    .tx-amount{font-size:0.95rem;font-weight:800;color:var(--gray-900);}
    .tx-badge{display:inline-flex;align-items:center;gap:0.2rem;font-size:0.58rem;font-weight:700;padding:0.12rem 0.45rem;border-radius:20px;letter-spacing:0.3px;text-transform:uppercase;}
    .tx-paid{background:#dcfce7;color:#15803d;}
    .tx-unpaid{background:#fef3c7;color:#92400e;}
    .tx-failed{background:#fee2e2;color:#b91c1c;}
    .tx-expired{background:#f1f5f9;color:#64748b;}
    .btn-tx{display:inline-flex;align-items:center;gap:0.25rem;font-size:0.68rem;font-weight:700;padding:0.28rem 0.65rem;border-radius:6px;text-decoration:none;transition:all 0.2s;white-space:nowrap;}
    .btn-tx-pay{background:linear-gradient(135deg,#f59e0b,#d97706);color:#fff;}
    .btn-tx-pay:hover{color:#fff;transform:translateY(-1px);}
    .btn-tx-start{background:linear-gradient(135deg,var(--iot-teal),var(--iot-teal-hover));color:#fff;}
    .btn-tx-start:hover{color:#fff;transform:translateY(-1px);}
    .filter-tabs{display:flex;gap:0.4rem;flex-wrap:wrap;}
    .filter-tab{padding:0.3rem 0.85rem;border-radius:20px;font-size:0.72rem;font-weight:600;border:1px solid var(--border-color);background:#fff;color:var(--gray-500);cursor:pointer;transition:all 0.2s;}
    .filter-tab:hover,.filter-tab.active{background:var(--iot-navy);color:#fff;border-color:var(--iot-navy);}
    @media(max-width:768px){.tx-body{flex-direction:column;align-items:flex-start;gap:0.5rem;}.tx-right{text-align:left;width:100%;flex-direction:row;align-items:center;justify-content:space-between;padding-top:0.5rem;border-top:1px solid var(--border-light);}}
';
$page_js = '
    function filterTx(status, btn) {
        document.querySelectorAll(".filter-tab").forEach(t => t.classList.remove("active"));
        btn.classList.add("active");
        document.querySelectorAll(".tx-filter-item").forEach(item => {
            if (status === "all") { item.style.display = ""; return; }
            item.style.display = item.dataset.status === status ? "" : "none";
        });
    }
';
include '../includes/user_header.php';
?>

<h4 style="font-weight: 800; margin-bottom: 0.3rem;">Transaction History</h4>
<p style="color: var(--gray-500); font-size: 0.88rem; margin-bottom: 1.5rem;">Manage your invoices and payment history.</p>

<!-- Quick Stats -->
<div class="row g-3 mb-4">
    <div class="col-6 col-md-3"><div class="stat-mini"><div class="val" style="color:var(--iot-teal);"><?php echo $total_tx; ?></div><div class="lbl">Total Transactions</div></div></div>
    <div class="col-6 col-md-3"><div class="stat-mini"><div class="val" style="color:#16a34a;"><?php echo $total_paid; ?></div><div class="lbl">Completed</div></div></div>
    <div class="col-6 col-md-3"><div class="stat-mini"><div class="val" style="color:#d97706;"><?php echo $total_unpaid; ?></div><div class="lbl">Pending</div></div></div>
    <div class="col-6 col-md-3"><div class="stat-mini"><div class="val" style="color:var(--gray-900); font-size:1rem;">Rp <?php echo number_format($total_amount, 0, ',', '.'); ?></div><div class="lbl">Total Paid</div></div></div>
</div>

<div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
    <div style="font-size:0.82rem;font-weight:700;color:var(--gray-700);"><i class="fas fa-file-invoice-dollar me-1" style="color:var(--iot-teal);"></i> Transaction List</div>
    <div class="filter-tabs">
        <div class="filter-tab active" onclick="filterTx('all',this)">All</div>
        <div class="filter-tab" onclick="filterTx('PAID',this)">Completed</div>
        <div class="filter-tab" onclick="filterTx('UNPAID',this)">Pending</div>
    </div>
</div>

<?php if ($transactions->num_rows > 0): ?>
    <?php 
    $tripayHelper = new TripayHelper();
    while ($tx = $transactions->fetch_assoc()):
        $status = $tx['status'];
        if ($status === 'UNPAID' && !empty($tx['tripay_reference'])) {
            $shouldExpire = false;
            $liveDetail = $tripayHelper->getTransactionDetail($tx['tripay_reference']);
            if (isset($liveDetail['success']) && $liveDetail['success'] && isset($liveDetail['data']['status'])) {
                $liveStatus = $liveDetail['data']['status'];
                if ($liveStatus !== 'UNPAID' && in_array($liveStatus, ['PAID', 'EXPIRED', 'FAILED'])) {
                    TripayHelper::updatePaymentStatus($conn, $tx['tripay_reference'], $liveStatus, json_encode($liveDetail));
                    $status = $liveStatus;
                }
                if ($status === 'UNPAID' && isset($liveDetail['data']['expired_time'])) {
                    if (time() > (int)$liveDetail['data']['expired_time']) { $shouldExpire = true; }
                }
            } else { $shouldExpire = true; }
            if ($status === 'UNPAID' && $shouldExpire) {
                if (!empty($tx['expired_time'])) {
                    $expTs = is_numeric($tx['expired_time']) ? (int)$tx['expired_time'] : strtotime($tx['expired_time']);
                    if ($expTs > 0 && time() > $expTs) { TripayHelper::updatePaymentStatus($conn, $tx['tripay_reference'], 'EXPIRED', null); $status = 'EXPIRED'; }
                } else { TripayHelper::updatePaymentStatus($conn, $tx['tripay_reference'], 'EXPIRED', null); $status = 'EXPIRED'; }
            }
        }
        $badge_class = match($status) { 'PAID'=>'tx-paid','UNPAID'=>'tx-unpaid','FAILED'=>'tx-failed', default=>'tx-expired' };
        $accent_class = match($status) { 'PAID'=>'tx-accent-paid','UNPAID'=>'tx-accent-unpaid','FAILED'=>'tx-accent-failed', default=>'tx-accent-other' };
        $status_icon = match($status) { 'PAID'=>'check-circle','UNPAID'=>'clock','FAILED'=>'times-circle', default=>'minus-circle' };
        $status_label = match($status) { 'PAID'=>'Paid','UNPAID'=>'Pending','FAILED'=>'Failed', default=>$status };
        $tx_date = date('d M Y, H:i', strtotime($tx['created_at']));
        $paid_date = !empty($tx['paid_at']) ? date('d M Y', strtotime($tx['paid_at'])) : null;
    ?>
        <div class="tx-card tx-filter-item" data-status="<?php echo $status; ?>">
            <div class="tx-accent <?php echo $accent_class; ?>"></div>
            <div class="tx-body">
                <div class="tx-left">
                    <div class="tx-name"><?php echo htmlspecialchars($tx['package_name'] ?? 'Unknown Package'); ?></div>
                    <div class="tx-meta">
                        <span><i class="fas fa-hashtag"></i><?php echo htmlspecialchars($tx['reference']); ?></span>
                        <span><i class="fas fa-calendar-alt"></i><?php echo $tx_date; ?></span>
                        <?php if ($paid_date && $status === 'PAID'): ?><span><i class="fas fa-check"></i>Paid <?php echo $paid_date; ?></span><?php endif; ?>
                    </div>
                </div>
                <div class="tx-right">
                    <div class="tx-amount">Rp <?php echo number_format($tx['amount'], 0, ',', '.'); ?></div>
                    <span class="tx-badge <?php echo $badge_class; ?>"><i class="fas fa-<?php echo $status_icon; ?>"></i> <?php echo $status_label; ?></span>
                    <?php if ($status === 'UNPAID'): ?>
                        <a href="<?php echo htmlspecialchars($tx['checkout_url']); ?>" class="btn-tx btn-tx-pay" target="_blank"><i class="fas fa-credit-card"></i> Pay Now</a>
                    <?php elseif ($status === 'PAID'): ?>
                        <a href="#" onclick="openStartModal('listening')" class="btn-tx btn-tx-start"><i class="fas fa-play"></i> Start Test</a>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    <?php endwhile; ?>
    <?php if ($total_pages > 1): ?>
        <nav aria-label="Transaction pagination" class="mt-3">
            <ul class="pagination justify-content-center mb-0">
                <li class="page-item <?php echo $page <= 1 ? 'disabled' : ''; ?>">
                    <a class="page-link" href="?page=<?php echo $page - 1; ?>">&laquo; Prev</a>
                </li>
                <?php for ($p = 1; $p <= $total_pages; $p++): ?>
                    <li class="page-item <?php echo $p === $page ? 'active' : ''; ?>">
                        <a class="page-link" href="?page=<?php echo $p; ?>"><?php echo $p; ?></a>
                    </li>
                <?php endfor; ?>
                <li class="page-item <?php echo $page >= $total_pages ? 'disabled' : ''; ?>">
                    <a class="page-link" href="?page=<?php echo $page + 1; ?>">Next &raquo;</a>
                </li>
            </ul>
        </nav>
    <?php endif; ?>
<?php else: ?>
    <div class="iot-empty-state" style="padding: 3rem 2rem;">
        <p>No transactions yet.</p>
        <div class="sub">Purchase a test package to start practicing IELTS.</div>
        <a href="packages.php" class="iot-btn-dark"><i class="fas fa-shopping-cart me-1"></i>Browse Packages</a>
    </div>
<?php endif; ?>

<?php include '../includes/user_footer.php'; ?>
