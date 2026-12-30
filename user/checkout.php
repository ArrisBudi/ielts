<?php
session_start();
require_once '../includes/config.php';
require_once '../includes/settings.php';
require_once '../includes/TripayHelper.php';
require_once '../includes/PackageHelper.php';
require_once '../includes/VoucherHelper.php';
require_once '../includes/security.php';

// AJAX: Validate voucher code
if (isset($_GET['ajax']) && $_GET['ajax'] === 'validate_voucher') {
    header('Content-Type: application/json');
    if (!isset($_SESSION['user_id'])) {
        echo json_encode(['valid' => false, 'message' => 'Not logged in']);
        exit();
    }
    if (!csrf_verify($_GET['csrf_token'] ?? '')) {
        echo json_encode(['valid' => false, 'message' => 'Invalid security token. Please refresh the page.']);
        exit();
    }
    $vCode = $_GET['code'] ?? '';
    $vPkg = $_GET['package'] ?? '';
    $result = VoucherHelper::validateVoucher($conn, $vCode, $vPkg);
    echo json_encode([
        'valid' => $result['valid'],
        'message' => $result['message'],
        'discount_price' => $result['discount_price'] ?? 0
    ]);
    exit();
}

if (!isset($_SESSION['user_id']) || !isset($_SESSION['role']) || $_SESSION['role'] !== 'student') {
    header("Location: ../login.php");
    exit();
}

$website_title = getWebsiteTitle();
$error = '';

// Get package
$packageId = $_GET['package'] ?? '';
if (empty($packageId)) {
    header("Location: packages.php");
    exit();
}

// Get package info
$package = null;
try {
    $stmt = $conn->prepare("SELECT id, name, description, price FROM test_packages WHERE id = ? AND status = 'active'");
    if ($stmt) {
        $stmt->bind_param("s", $packageId);
        $stmt->execute();
        $package = $stmt->get_result()->fetch_assoc();
    }
} catch (Exception $e) {}

if (!$package || (int)($package['price'] ?? 0) <= 0) {
    header("Location: packages.php");
    exit();
}

$profileStmt = $conn->prepare("SELECT email, phone FROM users WHERE id_user = ?");
$profileStmt->bind_param("i", $_SESSION['user_id']);
$profileStmt->execute();
$profileData = $profileStmt->get_result()->fetch_assoc();

if (empty($profileData['email'])) {
    $_SESSION['checkout_warning'] = 'Lengkapi email Anda terlebih dahulu sebelum melakukan pembayaran.';
    header("Location: profile.php");
    exit();
}

// Check if already paid
if (TripayHelper::hasUserPaid($conn, $_SESSION['user_id'], $packageId)) {
    header("Location: test.php?section=listening&start=1&type=exam&package=" . urlencode($packageId));
    exit();
}

// Check for existing unpaid transaction
$existingPayment = TripayHelper::getUserPayment($conn, $_SESSION['user_id'], $packageId);
if ($existingPayment && $existingPayment['status'] === 'UNPAID' && strtotime($existingPayment['expired_time']) > time()) {
    header("Location: payment_status.php?ref=" . urlencode($existingPayment['reference']));
    exit();
}

$tripay = new TripayHelper();
$gatewayReady = $tripay->isConfigured();

// Get channels
$channels = [];
if ($gatewayReady) {
    $channels = $tripay->getPaymentChannels();
}

if (!$gatewayReady) {
    $error = 'Payment system is not configured. Please contact admin.';
} elseif (empty($channels)) {
    $error = 'Unable to load payment methods. Please try again.';
}

// Handle form submit
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_verify()) {
        $error = 'Invalid security token. Please refresh the page and try again.';
    } else {
    $method = $_POST['method'] ?? '';
    $voucherCode = trim($_POST['voucher_code'] ?? '');
    $amount = (int)$package['price'];
    $appliedVoucher = null;

    // Validate voucher first (does not consume it) so a free voucher can bypass the payment gateway
    if (!empty($voucherCode)) {
        $vResult = VoucherHelper::validateVoucher($conn, $voucherCode, $packageId);
        if ($vResult['valid']) {
            $amount = (int)$vResult['discount_price'];
            $appliedVoucher = $vResult['voucher'];
            $error = ''; // voucher valid — ignore earlier gateway/channel warning
        } else {
            $error = $vResult['message'];
        }
    } elseif (!$gatewayReady) {
        $error = 'Payment system is not configured. Please contact admin.';
    }

    if (empty($error) && $amount <= 0 && $appliedVoucher) {
        // FREE checkout — voucher covers the full price. Skip Tripay and grant access directly.
        $merchantRef = TripayHelper::generateMerchantRef();
        $paymentData = [
            'user_id' => $_SESSION['user_id'],
            'package_id' => $packageId,
            'reference' => $merchantRef,
            'tripay_reference' => '',
            'method' => 'voucher',
            'method_name' => 'Voucher Gratis',
            'amount' => 0,
            'fee' => 0,
            'total_amount' => 0,
            'status' => 'PAID',
            'pay_url' => '',
            'checkout_url' => '',
            'pay_code' => '',
            'qr_url' => '',
            'instructions' => '',
            'expired_time' => date('Y-m-d H:i:s', time() + 86400),
            'voucher_code' => $voucherCode ?: null,
            'paid_at' => date('Y-m-d H:i:s'),
        ];

        try {
            $conn->begin_transaction();
            $applyResult = VoucherHelper::applyVoucher($conn, $voucherCode, $_SESSION['user_id'], $packageId);
            if (!$applyResult['valid']) {
                $conn->rollback();
                $error = $applyResult['message'];
            } elseif (TripayHelper::savePayment($conn, $paymentData)) {
                $conn->commit();
                header("Location: payment_status.php?ref=" . urlencode($merchantRef));
                exit();
            } else {
                $conn->rollback();
                VoucherHelper::rollbackVoucher($conn, $voucherCode);
                $error = 'Failed to save payment. Please try again.';
            }
        } catch (Throwable $e) {
            $conn->rollback();
            VoucherHelper::rollbackVoucher($conn, $voucherCode);
            $error = 'Failed to save payment. Please try again.';
        }
    } elseif (empty($error) && $amount > 0) {
        if (!$gatewayReady) {
            if ($appliedVoucher) VoucherHelper::rollbackVoucher($conn, $voucherCode);
            $error = 'Payment system is not configured. Please contact admin.';
        } elseif (empty($method)) {
            if ($appliedVoucher) VoucherHelper::rollbackVoucher($conn, $voucherCode);
            $error = 'Please select a payment method.';
        } else {
            $merchantRef = TripayHelper::generateMerchantRef();
            $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
            $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
            $basePath = dirname($_SERVER['SCRIPT_NAME']);

            // Fetch user email and phone from database
            $userEmail = '';
            $userPhone = '';
            try {
                $uStmt = $conn->prepare("SELECT email, phone FROM users WHERE id_user = ?");
                if ($uStmt) {
                    $uStmt->bind_param("i", $_SESSION['user_id']);
                    $uStmt->execute();
                    $uRes = $uStmt->get_result()->fetch_assoc();
                    if ($uRes) {
                        $userEmail = !empty($uRes['email']) ? $uRes['email'] : '';
                        $userPhone = !empty($uRes['phone']) ? $uRes['phone'] : '';
                    }
                }
            } catch (Exception $e) {}
            // Fallback if user has no email/phone
            if (empty($userEmail)) $userEmail = ($_SESSION['username'] ?? 'user') . '@example.com';
            if (empty($userPhone)) $userPhone = '08000000000';

            $result = $tripay->createTransaction([
                'method' => $method,
                'merchant_ref' => $merchantRef,
                'amount' => $amount,
                'customer_name' => $_SESSION['full_name'] ?? 'Student',
                'customer_email' => $userEmail,
                'customer_phone' => $userPhone,
                'item_name' => $package['name'] . ' - IELTS Academic',
                'return_url' => $scheme . '://' . $host . $basePath . '/payment_status.php?ref=' . urlencode($merchantRef),
            ]);

            if ($result && ($result['success'] ?? false)) {
                $txData = $result['data'];

                $instructions = '';
                if (isset($txData['instructions'])) {
                    $instructions = json_encode($txData['instructions']);
                }

                $paymentData = [
                    'user_id' => $_SESSION['user_id'],
                    'package_id' => $packageId,
                    'reference' => $merchantRef,
                    'tripay_reference' => $txData['reference'] ?? '',
                    'method' => $method,
                    'method_name' => $txData['payment_name'] ?? $method,
                    'amount' => $amount,
                    'fee' => (int)($txData['total_fee'] ?? 0),
                    'total_amount' => (int)($txData['amount'] ?? $amount),
                    'status' => 'UNPAID',
                    'pay_url' => $txData['pay_url'] ?? '',
                    'checkout_url' => $txData['checkout_url'] ?? '',
                    'pay_code' => $txData['pay_code'] ?? '',
                    'qr_url' => $txData['qr_url'] ?? '',
                    'instructions' => $instructions,
                    'expired_time' => date('Y-m-d H:i:s', $txData['expired_time'] ?? (time() + 86400)),
                    'voucher_code' => $voucherCode ?: null,
                ];

                try {
                    $conn->begin_transaction();
                    $voucherFailed = false;
                    if (!empty($voucherCode)) {
                        $applyResult = VoucherHelper::applyVoucher($conn, $voucherCode, $_SESSION['user_id'], $packageId);
                        if (!$applyResult['valid']) {
                            $voucherFailed = true;
                            $conn->rollback();
                            VoucherHelper::rollbackVoucher($conn, $voucherCode);
                            $error = $applyResult['message'];
                        }
                    }
                    if (!$voucherFailed) {
                        if (TripayHelper::savePayment($conn, $paymentData)) {
                            $conn->commit();
                            header("Location: payment_status.php?ref=" . urlencode($merchantRef));
                            exit();
                        }
                        $conn->rollback();
                        if ($appliedVoucher) {
                            VoucherHelper::rollbackVoucher($conn, $voucherCode);
                        }
                        $error = 'Failed to save payment. Please try again.';
                    }
                } catch (Throwable $e) {
                    $conn->rollback();
                    if ($appliedVoucher) {
                        VoucherHelper::rollbackVoucher($conn, $voucherCode);
                    }
                    $error = 'Failed to save payment. Please try again.';
                }
            } else {
                // Payment creation failed — restore the voucher so it is not burned
                if ($appliedVoucher) {
                    VoucherHelper::rollbackVoucher($conn, $voucherCode);
                }
                $error = 'Failed to create transaction: ' . ($result['message'] ?? 'Unknown error');
            }
        }
    }
    }
}

// Group channels by type
$groupedChannels = [];
foreach ($channels as $ch) {
    if (!($ch['active'] ?? false)) continue;
    $group = $ch['group'] ?? 'Other';
    $groupedChannels[$group][] = $ch;
}
$full_name = $_SESSION['full_name'] ?? 'Student';
$page_title = 'Checkout';
$active_page = '';
$hide_sidebar = true;
$page_css = '
    .checkout-wrapper { max-width: 900px; margin: 0 auto; padding: 2rem 1rem; }
    .checkout-card { background: var(--bg-card); border-radius: var(--radius-xl); border: 1px solid var(--border-color); padding: 2rem; box-shadow: var(--shadow-sm); margin-bottom: 1.5rem; }
    .channel-option { border: 2px solid var(--border-color); border-radius: var(--radius-md); padding: 1rem; cursor: pointer; transition: all 0.2s; display: flex; align-items: center; gap: 1rem; position: relative; }
    .channel-option:hover { border-color: var(--iot-teal); background: var(--iot-teal-light); }
    .channel-option.selected { border-color: var(--iot-teal); background: var(--iot-teal-light); box-shadow: 0 0 0 3px rgba(var(--iot-teal-rgb), 0.1); }
    .channel-option:focus-within { border-color: var(--iot-teal); box-shadow: 0 0 0 3px rgba(var(--iot-teal-rgb), 0.25); }
    .channel-radio { position: absolute; opacity: 0; width: 1px; height: 1px; margin: 0; pointer-events: none; }
    .channel-option img { height: 28px; object-fit: contain; max-width: 80px; }
    .channel-fee { font-size: 0.78rem; color: var(--gray-500); }
    .group-title { font-size: 0.75rem; font-weight: 700; color: var(--gray-500); text-transform: uppercase; letter-spacing: 0.08em; margin: 1.5rem 0 0.75rem; }
    .group-title:first-child { margin-top: 0; }
    .summary-row { display: flex; justify-content: space-between; padding: 0.5rem 0; font-size: 0.9rem; }
    .summary-row.total { border-top: 2px solid var(--border-color); padding-top: 0.75rem; margin-top: 0.5rem; font-weight: 700; font-size: 1.1rem; color: var(--gray-900); }
    .text-ielts { color: var(--iot-teal) !important; }
';
include '../includes/user_header.php';
?>

    <div class="checkout-wrapper">
        <h4 class="fw-bold mb-4"><i class="fas fa-shopping-cart me-2 text-primary"></i>Checkout</h4>

        <?php if (!empty($error)): ?>
            <div class="alert alert-danger rounded-3"><i class="fas fa-exclamation-circle me-2"></i><?php echo htmlspecialchars($error); ?></div>
        <?php endif; ?>

        <form method="POST" id="checkoutForm">
            <?php echo csrf_field(); ?>
            <div class="row g-4">
                <!-- Payment Methods -->
                <div class="col-lg-7">
                    <div class="checkout-card">
        <h6 class="fw-bold mb-3"><i class="fas fa-wallet me-2" style="color:var(--iot-teal)"></i>Pilih Metode Pembayaran</h6>
                        
                        <?php foreach ($groupedChannels as $groupName => $chs): ?>
                            <div class="group-title"><?php echo htmlspecialchars($groupName); ?></div>
                            <div class="d-flex flex-column gap-2">
                                <?php foreach ($chs as $ch): ?>
                                    <?php
                                    $fee = '';
                                    if (isset($ch['fee_merchant'])) {
                                        $flatFee = (int)($ch['fee_merchant']['flat'] ?? 0);
                                        $percentFee = (float)($ch['fee_merchant']['percent'] ?? 0);
                                        $parts = [];
                                        if ($flatFee > 0) $parts[] = 'Rp ' . number_format($flatFee, 0, ',', '.');
                                        if ($percentFee > 0) $parts[] = $percentFee . '%';
                                        $fee = implode(' + ', $parts);
                                    }
                                    ?>
                                    <label class="channel-option">
                                        <input type="radio" name="method" value="<?php echo htmlspecialchars($ch['code']); ?>" class="channel-radio" onchange="selectChannel(this)">
                                        <?php if (!empty($ch['icon_url'])): ?>
                                            <img src="<?php echo htmlspecialchars($ch['icon_url']); ?>" alt="<?php echo htmlspecialchars($ch['name']); ?>">
                                        <?php endif; ?>
                                        <div class="flex-grow-1">
                                            <div class="fw-semibold small"><?php echo htmlspecialchars($ch['name']); ?></div>
                                            <?php if ($fee): ?>
                                                <div class="channel-fee">Fee: <?php echo $fee; ?></div>
                                            <?php endif; ?>
                                        </div>
                                    </label>
                                <?php endforeach; ?>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>

                <!-- Order Summary -->
                <div class="col-lg-5">
                    <div class="checkout-card" style="position: sticky; top: 1rem;">
                        <h6 class="fw-bold mb-3"><i class="fas fa-file-invoice me-2" style="color:var(--iot-teal)"></i>Ringkasan Pesanan</h6>
                        
                        <div class="p-3 rounded-3 mb-3" style="background: #f8fafc; border: 1px solid #e2e8f0;">
                            <div class="fw-bold"><?php echo htmlspecialchars($package['name']); ?></div>
                            <small class="text-muted"><?php echo htmlspecialchars($package['description'] ?? ''); ?></small>
                        </div>

                        <!-- Voucher Code Input - Premium Design -->
                        <div class="mb-3 p-3 rounded-3" style="background: linear-gradient(135deg, #f0fdf4 0%, #ecfdf5 50%, #f0f9ff 100%); border: 2px dashed #86efac; position: relative; overflow: hidden;">
                            <div style="position: absolute; top: -15px; right: -15px; width: 60px; height: 60px; background: rgba(34,197,94,0.08); border-radius: 50%;"></div>
                            <div style="position: absolute; bottom: -10px; left: -10px; width: 40px; height: 40px; background: rgba(59,130,246,0.06); border-radius: 50%;"></div>
                            
                            <div class="d-flex align-items-center gap-2 mb-2">
                                <div class="d-flex align-items-center justify-content-center" style="width: 28px; height: 28px; background: linear-gradient(135deg, #22c55e, #16a34a); border-radius: 8px;">
                                    <i class="fas fa-ticket-alt text-white" style="font-size: 0.7rem;"></i>
                                </div>
                                <span class="fw-bold" style="font-size: 0.85rem; color: #166534;">Punya Kode Voucher?</span>
                            </div>
                            
                            <div class="d-flex gap-2">
                                <div class="flex-grow-1 position-relative">
                                    <i class="fas fa-tag position-absolute" style="left: 12px; top: 50%; transform: translateY(-50%); color: #94a3b8; font-size: 0.8rem;"></i>
                                    <input type="text" class="form-control" name="voucher_code" id="voucherCode" 
                                        placeholder="Masukkan kode voucher" 
                                        style="text-transform: uppercase; padding-left: 2.2rem; border-radius: 10px; border: 1.5px solid #d1d5db; font-weight: 600; letter-spacing: 0.05em; font-size: 12px; height: 44px; transition: all 0.2s;"
                                        onfocus="this.style.borderColor='#22c55e'; this.style.boxShadow='0 0 0 3px rgba(34,197,94,0.1)'"
                                        onblur="this.style.borderColor='#d1d5db'; this.style.boxShadow='none'">
                                </div>
                                <button type="button" class="btn px-3 fw-bold" id="btnValidateVoucher" onclick="validateVoucher()"
                                    style="background: linear-gradient(135deg, #22c55e, #16a34a); color: white; border: none; border-radius: 10px; font-size: 0.82rem; white-space: nowrap; height: 44px; transition: all 0.2s; box-shadow: 0 2px 6px rgba(34,197,94,0.3);"
                                    onmouseover="this.style.transform='translateY(-1px)'; this.style.boxShadow='0 4px 12px rgba(34,197,94,0.4)'"
                                    onmouseout="this.style.transform='translateY(0)'; this.style.boxShadow='0 2px 6px rgba(34,197,94,0.3)'">
                                    <i class="fas fa-check-circle me-1"></i>Cek
                                </button>
                            </div>
                            
                            <div id="voucherFeedback" style="display:none; margin-top: 0.6rem; padding: 0.5rem 0.75rem; border-radius: 8px; font-size: 0.8rem; transition: all 0.3s;"></div>
                        </div>

                        <div class="summary-row">
                            <span class="text-muted">Harga Paket</span>
                            <span id="originalPrice">Rp <?php echo number_format($package['price'], 0, ',', '.'); ?></span>
                        </div>
                        <div class="summary-row" id="discountRow" style="display:none;">
                            <span class="text-muted">Diskon Voucher</span>
                            <span class="fw-bold" id="discountAmount" style="color: #16a34a;">-Rp 0</span>
                        </div>
                        <div class="summary-row total">
                            <span>Total Pembayaran</span>
                            <span class="fw-bold text-ielts" id="totalPrice">Rp <?php echo number_format($package['price'], 0, ',', '.'); ?></span>
                        </div>

                        <!-- Savings badge (shown when voucher applied) -->
                        <div id="savingsBadge" style="display:none; margin-top: 0.5rem;">
                            <div class="d-flex align-items-center gap-2 p-2 rounded-2" style="background: #f0fdf4; border: 1px solid #bbf7d0;">
                                <i class="fas fa-piggy-bank" style="color: #16a34a;"></i>
                                <span class="fw-semibold" style="font-size: 0.8rem; color: #166534;">Anda hemat <span id="savingsAmount">Rp 0</span> dengan voucher!</span>
                            </div>
                        </div>

                        <button type="submit" class="iot-btn-dark" style="width:100%;padding:0.85rem;margin-top:1.5rem;text-align:center;" id="payBtn" disabled>
                            <i class="fas fa-lock me-2"></i>Bayar Sekarang
                        </button>
                        <p class="text-center text-muted small mt-2 mb-0">
                            <i class="fas fa-shield-alt me-1"></i>Pembayaran aman via Tripay
                        </p>
                    </div>
                </div>
            </div>
        </form>
    </div>



    <script>
        window.addEventListener('scroll', function() {});

        function escHtml(str) {
            return String(str == null ? '' : str).replace(/[&<>"']/g, function(c) {
                return {'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[c];
            });
        }

        function selectChannel(input) {
            document.querySelectorAll('.channel-option').forEach(o => o.classList.remove('selected'));
            const label = input.closest('.channel-option');
            if (label) label.classList.add('selected');
            input.checked = true;
            document.getElementById('payBtn').disabled = false;
        }

        let voucherMakesFree = false;

        document.getElementById('checkoutForm').addEventListener('submit', function(e) {
            const selected = document.querySelector('input[name=method]:checked');
            if (!selected && !voucherMakesFree) {
                e.preventDefault();
                alert('Pilih metode pembayaran terlebih dahulu');
                return;
            }
            document.getElementById('payBtn').disabled = true;
            document.getElementById('payBtn').innerHTML = '<i class="fas fa-spinner fa-spin me-2"></i>Memproses...';
        });

        // Voucher validation
        const originalPrice = <?php echo (int)$package['price']; ?>;
        function validateVoucher() {
            const code = document.getElementById('voucherCode').value.trim();
            const feedback = document.getElementById('voucherFeedback');
            const discountRow = document.getElementById('discountRow');
            const discountAmount = document.getElementById('discountAmount');
            const totalPrice = document.getElementById('totalPrice');
            const savingsBadge = document.getElementById('savingsBadge');
            const savingsAmount = document.getElementById('savingsAmount');

            if (!code) {
                feedback.style.display = 'block';
                feedback.style.background = '#fef2f2';
                feedback.style.color = '#dc2626';
                feedback.innerHTML = '<i class="fas fa-exclamation-circle me-1"></i>Masukkan kode voucher terlebih dahulu.';
                return;
            }

            feedback.style.display = 'block';
            feedback.style.background = '#f8fafc';
            feedback.style.color = '#64748b';
            feedback.innerHTML = '<i class="fas fa-spinner fa-spin me-1"></i>Memvalidasi kode voucher...';

            // Disable button during validation
            const btn = document.getElementById('btnValidateVoucher');
            btn.disabled = true;
            btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i>';

            fetch('checkout.php?ajax=validate_voucher&code=' + encodeURIComponent(code) + '&package=<?php echo urlencode($packageId); ?>&csrf_token=' + encodeURIComponent(document.querySelector('#checkoutForm input[name=csrf_token]').value))
                .then(r => r.json())
                .then(data => {
                    btn.disabled = false;
                    btn.innerHTML = '<i class="fas fa-check-circle me-1"></i>Cek';

                    if (data.valid) {
                        const discountPrice = Number(data.discount_price) || 0;
                        feedback.style.background = '#f0fdf4';
                        feedback.style.color = '#166534';
                        feedback.innerHTML = '<i class="fas fa-check-circle me-1"></i>' + escHtml(data.message);
                        const discount = originalPrice - discountPrice;
                        discountRow.style.display = 'flex';
                        discountAmount.textContent = '-Rp ' + discount.toLocaleString('id-ID');
                        totalPrice.textContent = 'Rp ' + discountPrice.toLocaleString('id-ID');
                        // Show savings badge
                        savingsBadge.style.display = 'block';
                        savingsAmount.textContent = 'Rp ' + discount.toLocaleString('id-ID');

                        // Free voucher: no payment channel needed, enable the claim button
                        voucherMakesFree = (discountPrice <= 0);
                        if (voucherMakesFree) {
                            feedback.innerHTML = '<i class="fas fa-gift me-1"></i>Voucher GRATIS! Klik tombol di bawah untuk mengaktifkan akses.';
                            document.getElementById('payBtn').disabled = false;
                            document.getElementById('payBtn').innerHTML = '<i class="fas fa-gift me-2"></i>Klaim Akses Gratis';
                        }
                    } else {
                        feedback.style.background = '#fef2f2';
                        feedback.style.color = '#dc2626';
                        feedback.innerHTML = '<i class="fas fa-times-circle me-1"></i>' + escHtml(data.message);
                        discountRow.style.display = 'none';
                        totalPrice.textContent = 'Rp ' + originalPrice.toLocaleString('id-ID');
                        savingsBadge.style.display = 'none';
                        voucherMakesFree = false;
                        document.getElementById('payBtn').innerHTML = '<i class="fas fa-lock me-2"></i>Bayar Sekarang';
                        document.getElementById('payBtn').disabled = !document.querySelector('input[name=method]:checked');
                    }
                })
                .catch(() => {
                    btn.disabled = false;
                    btn.innerHTML = '<i class="fas fa-check-circle me-1"></i>Cek';
                    feedback.style.background = '#fef2f2';
                    feedback.style.color = '#dc2626';
                    feedback.innerHTML = '<i class="fas fa-exclamation-triangle me-1"></i>Gagal memvalidasi voucher.';
                });
        }
    </script>
<?php include '../includes/user_footer.php'; ?>
