<?php
session_start();
require_once '../includes/config.php';
require_once '../includes/settings.php';
require_once '../includes/test_helper.php';
require_once '../includes/security.php';

if (!isset($_SESSION['user_id']) || !isset($_SESSION['role']) || $_SESSION['role'] !== 'student') {
    header("Location: ../login.php");
    exit();
}

$website_title = getWebsiteTitle();
$full_name = $_SESSION['full_name'] ?? 'Student';
$error = '';
$success = '';

if (isset($_SESSION['checkout_warning'])) {
    $error = $_SESSION['checkout_warning'];
    unset($_SESSION['checkout_warning']);
}

// Handle profile update
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    if (!csrf_verify()) {
        $error = "Invalid security token. Please refresh the page and try again.";
    } elseif (isset($_POST['action'])) {
        if ($_POST['action'] == 'update_profile') {
            $full_name_input = trim($_POST['full_name']);
            $username = trim($_POST['username']);
            $email = trim($_POST['email'] ?? '');
            $phone = trim($_POST['phone'] ?? '');

            if (empty($full_name_input) || empty($username) || empty($email)) {
                $error = "Name, username, and email are required.";
            } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $error = "Invalid email format.";
            } else {
                $check_stmt = $conn->prepare("SELECT id_user FROM users WHERE username = ? AND id_user != ?");
                $check_stmt->bind_param("si", $username, $_SESSION['user_id']);
                $check_stmt->execute();
                if ($check_stmt->get_result()->num_rows > 0) {
                    $error = "Username is already taken.";
                } else {
                    $check_email = $conn->prepare("SELECT id_user FROM users WHERE email = ? AND id_user != ?");
                    $check_email->bind_param("si", $email, $_SESSION['user_id']);
                    $check_email->execute();
                    if ($check_email->get_result()->num_rows > 0) {
                        $error = "Email is already taken.";
                    } else {
                        try {
                            $phoneVal = !empty($phone) ? $phone : null;
                            $stmt = $conn->prepare("UPDATE users SET full_name = ?, username = ?, email = ?, phone = ? WHERE id_user = ?");
                            $stmt->bind_param("ssssi", $full_name_input, $username, $email, $phoneVal, $_SESSION['user_id']);
                            if ($stmt->execute()) {
                                $_SESSION['full_name'] = $full_name_input;
                                $_SESSION['username'] = $username;
                                $full_name = $full_name_input;
                                $success = "Profile updated successfully!";
                            } else {
                                $error = "Failed to update profile.";
                            }
                        } catch (Exception $e) {
                            $error = "Failed to update profile.";
                        }
                    }
                }
            }
        } elseif ($_POST['action'] == 'change_password') {
            $current_password = $_POST['current_password'];
            $new_password = $_POST['new_password'];
            $confirm_password = $_POST['confirm_password'];
            if (empty($current_password) || empty($new_password) || empty($confirm_password)) {
                $error = "All password fields are required.";
            } elseif ($new_password !== $confirm_password) {
                $error = "New passwords do not match.";
            } elseif (strlen($new_password) < 8) {
                $error = "New password must be at least 8 characters long.";
            } else {
                $stmt = $conn->prepare("SELECT password FROM users WHERE id_user = ?");
                $stmt->bind_param("i", $_SESSION['user_id']);
                $stmt->execute();
                $result = $stmt->get_result();
                if ($result->num_rows === 1) {
                    $user = $result->fetch_assoc();
                    if (password_verify($current_password, $user['password'])) {
                        $hashed_password = password_hash($new_password, PASSWORD_DEFAULT);
                        $update_stmt = $conn->prepare("UPDATE users SET password = ? WHERE id_user = ?");
                        $update_stmt->bind_param("si", $hashed_password, $_SESSION['user_id']);
                        if ($update_stmt->execute()) {
                            $success = "Password changed successfully!";
                        } else {
                            $error = "Failed to change password.";
                        }
                    } else {
                        $error = "Current password is incorrect.";
                    }
                }
            }
        }
    }
}

try {
    $stmt = $conn->prepare("SELECT username, full_name, email, phone, created_at FROM users WHERE id_user = ?");
    $stmt->bind_param("i", $_SESSION['user_id']);
    $stmt->execute();
    $user_data = $stmt->get_result()->fetch_assoc();
} catch (Exception $e) {
    try {
        $stmt = $conn->prepare("SELECT username, full_name, created_at FROM users WHERE id_user = ?");
        $stmt->bind_param("i", $_SESSION['user_id']);
        $stmt->execute();
        $user_data = $stmt->get_result()->fetch_assoc();
        if ($user_data) {
            $user_data['email'] = $user_data['email'] ?? '';
            $user_data['phone'] = $user_data['phone'] ?? '';
        }
    } catch (Exception $e2) {
        $user_data = null;
    }
}
if (!$user_data) {
    $user_data = [
        'username' => $_SESSION['username'] ?? '',
        'full_name' => $full_name,
        'email' => '',
        'phone' => '',
        'created_at' => null,
    ];
}
$full_name = $user_data['full_name'] ?? $full_name;

$stats_stmt = $conn->prepare("SELECT COUNT(*) as total_tests, MAX(overall_band) as best_score, AVG(overall_band) as avg_score, MIN(completed_at) as first_test, MAX(completed_at) as last_test FROM test_results WHERE id_user = ?");
$stats_stmt->bind_param("i", $_SESSION['user_id']);
$stats_stmt->execute();
$user_stats = $stats_stmt->get_result()->fetch_assoc();

$latest_stmt = $conn->prepare("SELECT listening_band, reading_band, writing_band, speaking_band, overall_band FROM test_results WHERE id_user = ? ORDER BY completed_at DESC LIMIT 1");
$latest_stmt->bind_param("i", $_SESSION['user_id']);
$latest_stmt->execute();
$latest_result = $latest_stmt->get_result()->fetch_assoc();
$latest_bands = [
    'listening' => $latest_result['listening_band'] ?? 0,
    'reading' => $latest_result['reading_band'] ?? 0,
    'writing' => $latest_result['writing_band'] ?? 0,
    'speaking' => $latest_result['speaking_band'] ?? 0,
    'overall' => $latest_result['overall_band'] ?? 0,
];

$page_title = 'Profile';
$active_page = 'profile';
$page_css = '
    .profile-hero { background: linear-gradient(135deg, var(--iot-navy), var(--iot-teal-hover)); padding: 2rem 0; position: relative; overflow: hidden; }
    .profile-hero::before { content:""; position:absolute; top:-60px; right:-60px; width:200px; height:200px; background:radial-gradient(circle,rgba(47,185,195,0.15),transparent); border-radius:50%; }
    .profile-hero-inner { max-width: var(--max-w); margin: 0 auto; padding: 0 1.5rem; display: flex; align-items: center; gap: 1.5rem; position: relative; z-index: 1; }
    .profile-avatar { width: 80px; height: 80px; border-radius: 50%; background: linear-gradient(135deg, var(--iot-teal), var(--iot-teal-hover)); display: flex; align-items: center; justify-content: center; font-family: var(--font-display); font-weight: 800; font-size: 1.8rem; color: #fff; border: 4px solid rgba(255,255,255,0.15); flex-shrink: 0; }
    .profile-hero-info h1 { color: #fff; font-size: 1.5rem; font-weight: 800; margin-bottom: 0.25rem; }
    .profile-hero-info p { color: rgba(255,255,255,0.6); font-size: 0.88rem; margin: 0; }
    .profile-container { max-width: 100%; padding: 0; }
    .profile-stats { display: grid; grid-template-columns: repeat(4, 1fr); gap: 0.75rem; margin-bottom: 1.5rem; }
    .stat-card { background: #fff; border: 1px solid var(--border-color); border-radius: var(--radius-lg); padding: 1.25rem; text-align: center; transition: all 0.25s var(--ease-out); }
    .stat-card:hover { transform: translateY(-2px); box-shadow: var(--shadow-md); }
    .stat-card .stat-value { font-family: var(--font-display); font-size: 1.6rem; font-weight: 800; color: var(--gray-900); line-height: 1; }
    .stat-card .stat-label { font-size: 0.72rem; color: var(--gray-500); font-weight: 500; margin-top: 0.35rem; text-transform: uppercase; letter-spacing: 0.04em; }
    .stat-card .stat-icon { width: 38px; height: 38px; border-radius: var(--radius-md); display: flex; align-items: center; justify-content: center; font-size: 0.95rem; margin: 0 auto 0.75rem; }
    .profile-grid { display: grid; grid-template-columns: 1.5fr 1fr; gap: 1.25rem; }
    .profile-card { background: #fff; border: 1px solid var(--border-color); border-radius: var(--radius-xl); overflow: hidden; }
    .profile-card-header { padding: 1.15rem 1.5rem; border-bottom: 1px solid var(--border-light); display: flex; justify-content: space-between; align-items: center; }
    .profile-card-header h5 { font-size: 0.95rem; font-weight: 700; margin: 0; }
    .profile-card-body { padding: 1.5rem; }
    .profile-tabs { display: flex; gap: 0.25rem; padding: 0.25rem; background: var(--gray-100); border-radius: var(--radius-md); margin-bottom: 1.5rem; }
    .profile-tab-btn { flex: 1; padding: 0.6rem 1rem; border: none; background: transparent; border-radius: var(--radius-sm); font-family: var(--font-primary); font-size: 0.85rem; font-weight: 600; color: var(--gray-500); cursor: pointer; transition: all 0.2s; display: inline-flex; align-items: center; justify-content: center; gap: 0.4rem; }
    .profile-tab-btn.active { background: #fff; color: var(--gray-900); box-shadow: var(--shadow-xs); }
    .profile-tab-content { display: none; } .profile-tab-content.active { display: block; }
    .form-group { margin-bottom: 1.25rem; }
    .form-label-ielts { font-weight: 600; font-size: 0.85rem; color: var(--gray-700); margin-bottom: 0.35rem; display: block; }
    .form-hint { font-size: 0.75rem; color: var(--gray-400); margin-top: 0.25rem; }
    .info-item { display: flex; align-items: center; gap: 0.75rem; padding: 0.85rem 0; border-bottom: 1px solid var(--border-light); }
    .info-item:last-child { border-bottom: none; }
    .info-icon { width: 36px; height: 36px; border-radius: var(--radius-md); display: flex; align-items: center; justify-content: center; font-size: 0.85rem; flex-shrink: 0; }
    .info-item .info-label { font-size: 0.72rem; color: var(--gray-400); font-weight: 500; }
    .info-item .info-value { font-weight: 600; font-size: 0.9rem; }
    .band-mini-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 0.5rem; }
    .band-mini-item { background: var(--gray-50); border-radius: var(--radius-md); padding: 0.75rem; display: flex; align-items: center; gap: 0.6rem; }
    .band-mini-icon { width: 30px; height: 30px; border-radius: 8px; display: flex; align-items: center; justify-content: center; font-size: 0.75rem; }
    .band-mini-name { font-size: 0.72rem; color: var(--gray-500); font-weight: 500; }
    .band-mini-score { font-family: var(--font-display); font-weight: 800; font-size: 1rem; color: var(--gray-900); }
    .security-list { list-style: none; padding: 0; margin: 0; }
    .security-list li { display: flex; align-items: center; gap: 0.5rem; padding: 0.45rem 0; font-size: 0.85rem; color: var(--gray-600); }
    .security-list li i { color: var(--iot-teal); font-size: 0.7rem; }
    @media (max-width: 768px) { .profile-stats { grid-template-columns: 1fr 1fr; } .profile-grid { grid-template-columns: 1fr; } }
';
$page_js = '
    function showTab(tab, btn) {
        document.querySelectorAll(".profile-tab-content").forEach(el => el.classList.remove("active"));
        document.querySelectorAll(".profile-tab-btn").forEach(el => el.classList.remove("active"));
        document.getElementById("tab-" + tab).classList.add("active");
        btn.classList.add("active");
    }
';
include '../includes/user_header.php';
?>

<!-- Profile Hero -->
<section class="profile-hero" style="margin-bottom: 20px; border-radius: var(--radius-xl);">
    <div class="profile-hero-inner">
        <div class="profile-avatar"><?php echo strtoupper(substr($user_data['full_name'] ?? 'S', 0, 2)); ?></div>
        <div class="profile-hero-info">
            <h1><?php echo htmlspecialchars($user_data['full_name']); ?></h1>
            <p>@<?php echo htmlspecialchars($user_data['username']); ?> · Member since
                <?php echo !empty($user_data['created_at']) ? date('M Y', strtotime($user_data['created_at'])) : '—'; ?>
            </p>
        </div>
    </div>
</section>

<div class="profile-container">
    <?php if (!empty($error)): ?>
        <div class="ielts-alert error" style="margin-bottom: 1rem;"><i class="fas fa-circle-exclamation"></i>
            <?php echo htmlspecialchars($error); ?></div>
    <?php endif; ?>
    <?php if (!empty($success)): ?>
        <div class="ielts-alert success" style="margin-bottom: 1rem;"><i class="fas fa-check-circle"></i>
            <?php echo htmlspecialchars($success); ?></div>
    <?php endif; ?>

    <!-- Stats -->
    <div class="profile-stats">
        <div class="stat-card">
            <div class="stat-icon" style="background: var(--ielts-primary-subtle); color: var(--ielts-primary);"><i
                    class="fas fa-clipboard-list"></i></div>
            <div class="stat-value"><?php echo $user_stats['total_tests'] ?? 0; ?></div>
            <div class="stat-label">Tests Completed</div>
        </div>
        <div class="stat-card">
            <div class="stat-icon" style="background: #ECFDF5; color: #10B981;"><i class="fas fa-trophy"></i></div>
            <div class="stat-value" style="color: #10B981;">
                <?php echo $user_stats['best_score'] ? number_format($user_stats['best_score'], 1) : '—'; ?>
            </div>
            <div class="stat-label">Best Band</div>
        </div>
        <div class="stat-card">
            <div class="stat-icon" style="background: #EFF6FF; color: #3B82F6;"><i class="fas fa-chart-line"></i></div>
            <div class="stat-value" style="color: #3B82F6;">
                <?php echo $user_stats['avg_score'] ? number_format($user_stats['avg_score'], 1) : '—'; ?>
            </div>
            <div class="stat-label">Average Band</div>
        </div>
        <div class="stat-card">
            <div class="stat-icon" style="background: #F5F3FF; color: #8B5CF6;"><i class="fas fa-bullseye"></i></div>
            <div class="stat-value" style="color: #8B5CF6;"><?php echo number_format($latest_bands['overall'], 1); ?>
            </div>
            <div class="stat-label">Latest Band</div>
        </div>
    </div>

    <!-- Grid -->
    <div class="profile-grid">
        <div>
            <div class="profile-card">
                <div class="profile-card-header">
                    <h5><i class="fas fa-user-pen me-2" style="color: var(--gray-400);"></i>Account Settings</h5>
                </div>
                <div class="profile-card-body">
                    <div class="profile-tabs">
                        <button class="profile-tab-btn active" onclick="showTab('profile', this)"><i
                                class="fas fa-user"></i> Profile</button>
                        <button class="profile-tab-btn" onclick="showTab('password', this)"><i class="fas fa-lock"></i>
                            Password</button>
                    </div>
                    <div id="tab-profile" class="profile-tab-content active">
                        <form method="POST">
                            <?php echo csrf_field(); ?>
                            <input type="hidden" name="action" value="update_profile">
                            <div class="form-group"><label class="form-label-ielts">Full Name <span
                                        style="color:var(--iot-teal)">*</span></label><input type="text"
                                    name="full_name" class="ielts-input"
                                    value="<?php echo htmlspecialchars($user_data['full_name']); ?>" required></div>
                            <div class="form-group"><label class="form-label-ielts">Email <span
                                        style="color:var(--iot-teal)">*</span></label><input type="email" name="email"
                                    class="ielts-input"
                                    value="<?php echo htmlspecialchars($user_data['email'] ?? ''); ?>" required
                                    placeholder="your@email.com"></div>
                            <div class="form-group"><label class="form-label-ielts">Phone Number</label><input
                                    type="tel" name="phone" class="ielts-input"
                                    value="<?php echo htmlspecialchars($user_data['phone'] ?? ''); ?>"
                                    placeholder="08xxxxxxxxxx">
                                <div class="form-hint">Used for payment notifications</div>
                            </div>
                            <div class="form-group"><label class="form-label-ielts">Username <span
                                        style="color:var(--iot-teal)">*</span></label><input type="text" name="username"
                                    class="ielts-input" value="<?php echo htmlspecialchars($user_data['username']); ?>"
                                    required></div>
                            <div class="form-group"><label class="form-label-ielts">Account Created</label><input
                                    type="text" class="ielts-input"
                                    style="background: var(--gray-50); color: var(--gray-500);"
                                    value="<?php echo !empty($user_data['created_at']) ? date('d F Y', strtotime($user_data['created_at'])) : '—'; ?>" readonly>
                            </div>
                            <button type="submit" class="iot-btn-dark"
                                style="width:100%; justify-content:center; padding: 0.75rem; border-radius: var(--radius-md);"><i
                                    class="fas fa-save"></i> Save Changes</button>
                        </form>
                    </div>
                    <div id="tab-password" class="profile-tab-content">
                        <form method="POST">
                            <?php echo csrf_field(); ?>
                            <input type="hidden" name="action" value="change_password">
                            <div class="form-group"><label class="form-label-ielts">Current Password <span
                                        style="color:var(--iot-teal)">*</span></label><input type="password"
                                    name="current_password" class="ielts-input" required></div>
                            <div class="form-group"><label class="form-label-ielts">New Password <span
                                        style="color:var(--iot-teal)">*</span></label><input type="password"
                                    name="new_password" class="ielts-input" required minlength="8">
                                <div class="form-hint">Minimum 8 characters</div>
                            </div>
                            <div class="form-group"><label class="form-label-ielts">Confirm New Password <span
                                        style="color:var(--iot-teal)">*</span></label><input type="password"
                                    name="confirm_password" class="ielts-input" required minlength="8"></div>
                            <button type="submit" class="iot-btn-dark"
                                style="width:100%; justify-content:center; padding: 0.75rem; border-radius: var(--radius-md);"><i
                                    class="fas fa-key"></i> Change Password</button>
                        </form>
                    </div>
                </div>
            </div>
        </div>
        <div>
            <div class="profile-card" style="margin-bottom: 1.25rem;">
                <div class="profile-card-header">
                    <h5><i class="fas fa-chart-simple me-2" style="color: var(--gray-400);"></i>Latest Band Scores</h5>
                </div>
                <div class="profile-card-body">
                    <div class="band-mini-grid">
                        <div class="band-mini-item">
                            <div class="band-mini-icon"
                                style="background:var(--section-listening-bg);color:var(--section-listening);"><i
                                    class="fas fa-headphones"></i></div>
                            <div>
                                <div class="band-mini-name">Listening</div>
                                <div class="band-mini-score"><?php echo number_format($latest_bands['listening'], 1); ?>
                                </div>
                            </div>
                        </div>
                        <div class="band-mini-item">
                            <div class="band-mini-icon"
                                style="background:var(--section-reading-bg);color:var(--section-reading);"><i
                                    class="fas fa-book-open"></i></div>
                            <div>
                                <div class="band-mini-name">Reading</div>
                                <div class="band-mini-score"><?php echo number_format($latest_bands['reading'], 1); ?>
                                </div>
                            </div>
                        </div>
                        <div class="band-mini-item">
                            <div class="band-mini-icon"
                                style="background:var(--section-writing-bg);color:var(--section-writing);"><i
                                    class="fas fa-pen-nib"></i></div>
                            <div>
                                <div class="band-mini-name">Writing</div>
                                <div class="band-mini-score"><?php echo number_format($latest_bands['writing'], 1); ?>
                                </div>
                            </div>
                        </div>
                        <div class="band-mini-item">
                            <div class="band-mini-icon"
                                style="background:var(--section-speaking-bg);color:var(--section-speaking);"><i
                                    class="fas fa-microphone"></i></div>
                            <div>
                                <div class="band-mini-name">Speaking</div>
                                <div class="band-mini-score"><?php echo number_format($latest_bands['speaking'], 1); ?>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="profile-card" style="margin-bottom: 1.25rem;">
                <div class="profile-card-header">
                    <h5><i class="fas fa-info-circle me-2" style="color: var(--gray-400);"></i>Quick Info</h5>
                </div>
                <div class="profile-card-body" style="padding: 0.5rem 1.5rem;">
                    <div class="info-item">
                        <div class="info-icon" style="background: #EFF6FF; color: #3B82F6;"><i
                                class="fas fa-calendar"></i></div>
                        <div>
                            <div class="info-label">Last Test</div>
                            <div class="info-value">
                                <?php echo $user_stats['last_test'] ? date('M d, Y', strtotime($user_stats['last_test'])) : 'Not yet'; ?>
                            </div>
                        </div>
                    </div>
                    <div class="info-item">
                        <div class="info-icon" style="background: #ECFDF5; color: #10B981;"><i class="fas fa-flag"></i>
                        </div>
                        <div>
                            <div class="info-label">First Test</div>
                            <div class="info-value">
                                <?php echo $user_stats['first_test'] ? date('M d, Y', strtotime($user_stats['first_test'])) : 'Not yet'; ?>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="profile-card">
                <div class="profile-card-header">
                    <h5><i class="fas fa-shield-halved me-2" style="color: var(--gray-400);"></i>Security Tips</h5>
                </div>
                <div class="profile-card-body">
                    <ul class="security-list">
                        <li><i class="fas fa-check-circle"></i> Use a strong, unique password</li>
                        <li><i class="fas fa-check-circle"></i> At least 6 characters required</li>
                        <li><i class="fas fa-check-circle"></i> Never share your credentials</li>
                        <li><i class="fas fa-check-circle"></i> Change password regularly</li>
                    </ul>
                </div>
            </div>
        </div>
    </div>
</div>

<?php include '../includes/user_footer.php'; ?>