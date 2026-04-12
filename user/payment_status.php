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
$reference = $_GET['ref'] ?? '';

if (empty($reference)) {
    header("Location: packages.php");
    exit();
}

$payment = TripayHelper::getPaymentByReference($conn, $reference);
if (!$payment || (int)$payment['user_id'] !== (int)$_SESSION['user_id']) {
    header("Location: packages.php");
    exit();
}

// JSON status check endpoint (for AJAX polling)
if (isset($_GET['check']) && $_GET['check'] === '1') {
    header('Content-Type: application/json');
    echo json_encode(['status' => $payment['status'] ?? 'UNKNOWN']);
    exit();
}

// Get package info
$package = null;
try {
    $stmt = $conn->prepare("SELECT name, description FROM test_packages WHERE id = ?");
    if ($stmt) {
        $stmt->bind_param("s", $payment['package_id']);
        $stmt->execute();
        $package = $stmt->get_result()->fetch_assoc();
    }
} catch (Exception $e) {}

$isExpired = strtotime($payment['expired_time']) < time();
$isPaid = $payment['status'] === 'PAID';
$instructions = !empty($payment['instructions']) ? json_decode($payment['instructions'], true) : [];
$full_name = $_SESSION['full_name'] ?? 'Student';
$page_title = 'Payment Status';
$active_page = 'wallet';
$hide_sidebar = true;
$page_css = '
    .status-wrapper { max-width: 640px; margin: 0 auto; padding: 2rem 1rem; }
    .status-card { background: var(--bg-card); border-radius: var(--radius-xl); border: 1px solid var(--border-color); padding: 2rem; box-shadow: var(--shadow-sm); margin-bottom: 1.5rem; }
    .status-badge { font-size: 0.85rem; font-weight: 700; padding: 0.4rem 1rem; border-radius: 8px; letter-spacing: 0.04em; }
    .status-paid { background: #dcfce7; color: #16a34a; }
    .status-unpaid { background: #fef3c7; color: #d97706; }
    .status-expired { background: var(--gray-100); color: var(--gray-500); }
    .status-failed { background: #fee2e2; color: #dc2626; }
    .detail-row { display: flex; justify-content: space-between; padding: 0.6rem 0; border-bottom: 1px solid var(--border-light); font-size: 0.9rem; }
    .detail-row:last-child { border-bottom: none; }
    .pay-code-box { background: var(--iot-teal-light); border: 2px dashed var(--iot-teal); border-radius: var(--radius-md); padding: 1.5rem; text-align: center; margin: 1rem 0; }
    .pay-code { font-size: 1.4rem; font-weight: 800; letter-spacing: 2px; color: var(--iot-teal-dark); font-family: monospace; }
    .countdown { font-size: 1.1rem; font-weight: 700; color: #dc2626; }
    .instruction-step { padding: 0.5rem 0; font-size: 0.85rem; line-height: 1.6; }
    .pulse { animation: pulse 2s ease-in-out infinite; }
    @keyframes pulse { 0%, 100% { opacity: 1; } 50% { opacity: 0.5; } }
    .text-ielts { color: var(--iot-teal) !important; }
';
include '../includes/user_header.php';
?>

    <div class="status-wrapper">

        <?php if ($isPaid): ?>
            <!-- PAID STATUS -->
            <div class="text-center mb-4">
                <div class="d-inline-flex align-items-center justify-content-center mb-3" style="width: 80px; height: 80px; background: #dcfce7; border-radius: 50%;">
                    <i class="fas fa-check-circle fa-3x" style="color: #16a34a;"></i>
                </div>
                <h4 class="fw-bold text-success">Pembayaran Berhasil!</h4>
                <p class="text-muted">Terima kasih, pembayaran Anda telah dikonfirmasi.</p>
            </div>
            <div class="status-card">
                <div class="detail-row">
                    <span class="text-muted">Paket</span>
                    <span class="fw-semibold"><?php echo htmlspecialchars($package['name'] ?? $payment['package_id']); ?></span>
                </div>
                <div class="detail-row">
                    <span class="text-muted">Total Bayar</span>
                    <span class="fw-bold text-ielts">Rp <?php echo number_format($payment['total_amount'], 0, ',', '.'); ?></span>
                </div>
                <div class="detail-row">
                    <span class="text-muted">Metode</span>
                    <span><?php echo htmlspecialchars($payment['method_name'] ?? $payment['method']); ?></span>
                </div>
                <div class="detail-row">
                    <span class="text-muted">Dibayar</span>
                    <span><?php echo date('d M Y H:i', strtotime($payment['paid_at'])); ?></span>
                </div>
            </div>
            <a href="test.php?section=listening&start=1&type=exam&package=<?php echo urlencode($payment['package_id']); ?>" class="iot-btn-dark" style="display:block;width:100%;text-align:center;padding:0.85rem;">
                <i class="fas fa-play me-2"></i>Mulai simulasi IELTS Academic
            </a>

        <?php elseif ($isExpired || $payment['status'] === 'EXPIRED'): ?>
            <!-- EXPIRED STATUS -->
            <div class="text-center mb-4">
                <div class="d-inline-flex align-items-center justify-content-center mb-3" style="width: 80px; height: 80px; background: #f1f5f9; border-radius: 50%;">
                    <i class="fas fa-clock fa-3x" style="color: #64748b;"></i>
                </div>
                <h4 class="fw-bold text-muted">Pembayaran Kadaluarsa</h4>
                <p class="text-muted">Waktu pembayaran telah habis. Silakan buat transaksi baru.</p>
            </div>
            <a href="checkout.php?package=<?php echo urlencode($payment['package_id']); ?>" class="iot-btn-dark" style="display:block;width:100%;text-align:center;padding:0.85rem;">
                <i class="fas fa-redo me-2"></i>Buat Pembayaran Baru
            </a>

        <?php else: ?>
            <!-- UNPAID STATUS - WAITING FOR PAYMENT -->
            <div class="text-center mb-4">
                <div class="d-inline-flex align-items-center justify-content-center mb-3 pulse" style="width: 80px; height: 80px; background: #fef3c7; border-radius: 50%;">
                    <i class="fas fa-hourglass-half fa-3x" style="color: #d97706;"></i>
                </div>
                <h4 class="fw-bold" style="color: #92400e;">Menunggu Pembayaran</h4>
                <p class="text-muted">Selesaikan pembayaran sebelum batas waktu berakhir</p>
            </div>

            <!-- Countdown -->
            <div class="status-card text-center">
                <small class="text-muted d-block mb-1">Batas waktu pembayaran</small>
                <div class="countdown" id="countdown"></div>
            </div>

            <!-- Pay Code -->
            <?php if (!empty($payment['pay_code'])): ?>
                <div class="status-card">
                    <h6 class="fw-bold text-center mb-3"><?php echo htmlspecialchars($payment['method_name'] ?? $payment['method']); ?></h6>
                    <div class="pay-code-box">
                        <small class="text-muted d-block mb-1">Kode Pembayaran / Nomor VA</small>
                        <div class="pay-code" id="payCode"><?php echo htmlspecialchars($payment['pay_code']); ?></div>
                        <button class="btn btn-sm btn-outline-primary mt-2" onclick="copyCode()">
                            <i class="fas fa-copy me-1"></i>Salin
                        </button>
                    </div>
                    <div class="detail-row">
                        <span class="text-muted">Total Bayar</span>
                        <span class="fw-bold text-ielts fs-5">Rp <?php echo number_format($payment['total_amount'], 0, ',', '.'); ?></span>
                    </div>
                </div>
            <?php endif; ?>

            <!-- QR Code -->
            <?php if (!empty($payment['qr_url'])): ?>
                <div class="status-card text-center">
                    <h6 class="fw-bold mb-3">Scan QR Code</h6>
                    <img src="<?php echo htmlspecialchars($payment['qr_url']); ?>" alt="QR Code" style="max-width: 200px; border-radius: 12px;">
                    <div class="mt-2">
                        <span class="fw-bold text-ielts fs-5">Rp <?php echo number_format($payment['total_amount'], 0, ',', '.'); ?></span>
                    </div>
                </div>
            <?php endif; ?>

            <!-- Instructions -->
            <?php if (!empty($instructions)): ?>
                <div class="status-card">
                    <h6 class="fw-bold mb-3"><i class="fas fa-info-circle me-2" style="color:var(--iot-teal)"></i>Cara Pembayaran</h6>
                    <?php foreach ($instructions as $group): ?>
                        <div class="mb-3">
                            <div class="fw-semibold small mb-2"><?php echo htmlspecialchars($group['title'] ?? ''); ?></div>
                            <?php if (!empty($group['steps'])): ?>
                                <ol class="mb-0">
                                    <?php foreach ($group['steps'] as $step): ?>
                                        <li class="instruction-step"><?php echo $step; ?></li>
                                    <?php endforeach; ?>
                                </ol>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>

            <!-- Checkout URL fallback -->
            <?php if (!empty($payment['checkout_url'])): ?>
                <a href="<?php echo htmlspecialchars($payment['checkout_url']); ?>" target="_blank" class="btn btn-outline-primary w-100 mb-3 py-2">
                    <i class="fas fa-external-link-alt me-2"></i>Buka Halaman Pembayaran Tripay
                </a>
            <?php endif; ?>

            <div class="text-center mt-3">
                <small class="text-muted"><i class="fas fa-sync-alt me-1"></i>Halaman ini akan otomatis update saat pembayaran dikonfirmasi</small>
            </div>
        <?php endif; ?>

        <div class="text-center mt-4">
            <a href="packages.php" class="text-muted text-decoration-none small">
                <i class="fas fa-arrow-left me-1"></i>Kembali ke Paket
            </a>
        </div>
    </div>



    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>


        function copyCode() {
            const code = document.getElementById('payCode').textContent;
            navigator.clipboard.writeText(code).then(() => {
                const btn = event.target.closest('button');
                btn.innerHTML = '<i class="fas fa-check me-1"></i>Tersalin!';
                setTimeout(() => btn.innerHTML = '<i class="fas fa-copy me-1"></i>Salin', 2000);
            });
        }

        <?php if (!$isPaid && !$isExpired && $payment['status'] === 'UNPAID'): ?>
        // Countdown
        const expiredTime = <?php echo strtotime($payment['expired_time']); ?> * 1000;
        function updateCountdown() {
            const now = Date.now();
            const diff = expiredTime - now;
            if (diff <= 0) {
                document.getElementById('countdown').textContent = 'Waktu habis!';
                return;
            }
            const hours = Math.floor(diff / 3600000);
            const mins = Math.floor((diff % 3600000) / 60000);
            const secs = Math.floor((diff % 60000) / 1000);
            document.getElementById('countdown').textContent = 
                String(hours).padStart(2, '0') + ':' + String(mins).padStart(2, '0') + ':' + String(secs).padStart(2, '0');
        }
        updateCountdown();
        setInterval(updateCountdown, 1000);

        // Auto-check status every 10 seconds
        setInterval(() => {
            fetch('<?php echo "payment_status.php?ref=" . urlencode($reference) . "&check=1"; ?>')
                .then(r => r.json())
                .then(data => {
                    if (data.status === 'PAID') location.reload();
                })
                .catch(() => {});
        }, 10000);
        <?php endif; ?>
    </script>
<?php include '../includes/user_footer.php'; ?>
