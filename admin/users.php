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

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    if (!csrf_verify()) {
        $error = "Invalid security token. Please refresh the page and try again.";
    } elseif (isset($_POST['action'])) {
        if ($_POST['action'] == 'add_user') {
            $username = trim($_POST['username']);
            $password = $_POST['password'];
            $full_name = trim($_POST['full_name']);
            $role = $_POST['role'] ?? '';
            if (!in_array($role, ['student', 'admin'], true)) {
                $role = 'student';
            }

            // Check if username already exists
            $check_stmt = $conn->prepare("SELECT id_user FROM users WHERE username = ?");
            $check_stmt->bind_param("s", $username);
            $check_stmt->execute();

            if (strlen($password) < 8) {
                $error = "Password must be at least 8 characters.";
            } elseif ($check_stmt->get_result()->num_rows > 0) {
                $error = "Username already exists!";
            } else {
                $hashed_password = password_hash($password, PASSWORD_DEFAULT);
                $stmt = $conn->prepare("INSERT INTO users (username, password, full_name, role) VALUES (?, ?, ?, ?)");
                $stmt->bind_param("ssss", $username, $hashed_password, $full_name, $role);

                if ($stmt->execute()) {
                    $success = "User added successfully!";
                } else {
                    $error = "Failed to add user: " . $conn->error;
                }
            }
        } elseif ($_POST['action'] == 'edit_user') {
            $id = $_POST['id'];
            $username = trim($_POST['username']);
            $full_name = trim($_POST['full_name']);
            $role = $_POST['role'] ?? '';
            if (!in_array($role, ['student', 'admin'], true)) {
                $role = 'student';
            }

            // Check if username already exists (excluding current user)
            $check_stmt = $conn->prepare("SELECT id_user FROM users WHERE username = ? AND id_user != ?");
            $check_stmt->bind_param("si", $username, $id);
            $check_stmt->execute();

            $new_password = $_POST['password'] ?? '';
            if (!empty($new_password) && strlen($new_password) < 8) {
                $error = "Password must be at least 8 characters.";
            } elseif ($check_stmt->get_result()->num_rows > 0) {
                $error = "Username already exists!";
            } else {
                // Update password if provided
                if (!empty($new_password)) {
                    $hashed_password = password_hash($new_password, PASSWORD_DEFAULT);
                    $stmt = $conn->prepare("UPDATE users SET username = ?, password = ?, full_name = ?, role = ? WHERE id_user = ?");
                    $stmt->bind_param("ssssi", $username, $hashed_password, $full_name, $role, $id);
                } else {
                    $stmt = $conn->prepare("UPDATE users SET username = ?, full_name = ?, role = ? WHERE id_user = ?");
                    $stmt->bind_param("sssi", $username, $full_name, $role, $id);
                }

                if ($stmt->execute()) {
                    $success = "User updated successfully!";
                } else {
                    $error = "Failed to update user: " . $conn->error;
                }
            }
        }
    }
}

// Handle delete
if (isset($_GET['delete'])) {
    if (!csrf_verify($_GET['csrf_token'] ?? '')) {
        $error = "Invalid security token. Please try again.";
    } else {
    $id = (int) $_GET['delete'];

    // Don't allow deleting current admin
    if ($id == $_SESSION['user_id']) {
        $error = "You cannot delete your own account!";
    } else {
        // Delete related data first
        $conn->query("DELETE FROM jawaban_user WHERE id_user = $id");
        $conn->query("DELETE FROM test_results WHERE id_user = $id");

        // Delete user
        if ($conn->query("DELETE FROM users WHERE id_user = $id")) {
            $success = "User deleted successfully!";
        } else {
            $error = "Failed to delete user: " . $conn->error;
        }
    }
    }
}

// Get data for editing
$edit_user = null;
if (isset($_GET['edit'])) {
    $edit_id = (int) $_GET['edit'];
    $edit_stmt = $conn->prepare("SELECT *, id_user as id FROM users WHERE id_user = ?");
    $edit_stmt->bind_param("i", $edit_id);
    $edit_stmt->execute();
    $edit_user = $edit_stmt->get_result()->fetch_assoc();
}

// Pagination and filtering
$page = isset($_GET['page']) ? (int) $_GET['page'] : 1;
$per_page = 20;
$offset = ($page - 1) * $per_page;

$search = isset($_GET['search']) ? trim($_GET['search']) : '';
$filter_role = isset($_GET['filter_role']) ? $_GET['filter_role'] : '';

// Build query with filters
$where_conditions = [];
$params = [];
$param_types = '';

if (!empty($search)) {
    $where_conditions[] = "(full_name LIKE ? OR username LIKE ?)";
    $search_term = "%$search%";
    $params = array_merge($params, [$search_term, $search_term]);
    $param_types .= 'ss';
}

if (!empty($filter_role)) {
    $where_conditions[] = "role = ?";
    $params[] = $filter_role;
    $param_types .= 's';
}

$where_clause = !empty($where_conditions) ? 'WHERE ' . implode(' AND ', $where_conditions) : '';

// Get total count
$count_query = "SELECT COUNT(*) as total FROM users $where_clause";
if (!empty($params)) {
    $count_stmt = $conn->prepare($count_query);
    $count_stmt->bind_param($param_types, ...$params);
    $count_stmt->execute();
    $total_users = $count_stmt->get_result()->fetch_assoc()['total'];
} else {
    $total_users = $conn->query($count_query)->fetch_assoc()['total'];
}

$total_pages = ceil($total_users / $per_page);

// Get users with test statistics
$users_query = "
    SELECT u.id_user as id, u.*, 
           COUNT(DISTINCT tr.id) as test_count,
           AVG(tr.total_score) as avg_score,
           MAX(tr.total_score) as best_score,
           MAX(tr.completed_at) as last_test
    FROM users u 
    LEFT JOIN test_results tr ON u.id_user = tr.id_user 
    $where_clause
    GROUP BY u.id_user 
    ORDER BY u.created_at DESC 
    LIMIT $per_page OFFSET $offset
";

if (!empty($params)) {
    $users_stmt = $conn->prepare($users_query);
    $users_stmt->bind_param($param_types, ...$params);
    $users_stmt->execute();
    $users = $users_stmt->get_result();
} else {
    $users = $conn->query($users_query);
}

// Get statistics
$stats = $conn->query("
    SELECT 
        COUNT(*) as total_users,
        SUM(CASE WHEN role = 'student' THEN 1 ELSE 0 END) as students,
        SUM(CASE WHEN role = 'admin' THEN 1 ELSE 0 END) as admins,
        COUNT(CASE WHEN created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY) THEN 1 END) as new_users_30d
    FROM users
")->fetch_assoc();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Users - <?php echo htmlspecialchars($website_title); ?></title>
    <?php echo getFaviconHTML(); ?>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="../includes/ielts-theme.css" rel="stylesheet">
    <?php include __DIR__ . "/../includes/theme_loader.php"; ?>
    <style>
        html, body { overflow-x: clip; }
        body.users-page { background-color: var(--bg-body); font-family: var(--font-primary); }
        .users-page .main-content { margin-left: 16.66667%; padding: 2rem 2.25rem 2.75rem; min-height: 100vh; }
        @media (max-width: 768px) {
            .users-page .main-content { margin-left: 0; padding: 1rem; padding-top: 5rem; }
        }

        .users-page {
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

        .users-page .adm-head { display: flex; align-items: flex-end; justify-content: space-between; gap: 1.25rem; flex-wrap: wrap; margin-bottom: 1.4rem; }
        .users-page .adm-eyebrow { margin: 0 0 0.35rem; font-size: 0.7rem; font-weight: 700; letter-spacing: 0.14em; text-transform: uppercase; color: var(--adm-accent); }
        .users-page .adm-title { margin: 0; font-family: var(--font-display); font-size: clamp(1.6rem, 2.8vw, 2rem); font-weight: 800; letter-spacing: -0.02em; line-height: 1.05; color: var(--adm-ink); }
        .users-page .adm-sub { margin: 0.5rem 0 0; color: var(--adm-muted); font-size: 0.9rem; }
        .users-page .adm-head-actions { display: flex; gap: 0.5rem; align-items: center; flex-wrap: wrap; }

        .users-page .stats-badge { background: var(--adm-surface); border: 1px solid var(--adm-line); border-radius: 10px; padding: 0.5rem 0.8rem; font-size: 0.78rem; font-weight: 600; color: var(--adm-ink-2); display: inline-flex; align-items: center; gap: 0.45rem; white-space: nowrap; }
        .users-page .stats-badge i { color: var(--adm-accent); }

        .users-page .content-card { background: var(--adm-surface); border: 1px solid var(--adm-line); border-radius: var(--adm-radius); padding: 1.5rem; margin-bottom: 1.25rem; box-shadow: var(--shadow-xs); }
        .users-page .content-card.p-0 { padding: 0; }
        .users-page .section-title { display: flex; align-items: center; gap: 0.25rem; font-family: var(--font-display); font-size: 1.02rem; font-weight: 700; font-style: normal; color: var(--adm-ink); margin: 0 0 1.15rem; padding-bottom: 0.85rem; border-bottom: 1px solid var(--adm-line-soft); }
        .users-page .section-title i { color: var(--adm-accent); }

        .users-page .stat-card { background: var(--adm-surface); border-radius: 12px; border: 1px solid var(--adm-line); padding: 1.25rem 1rem; text-align: center; box-shadow: var(--shadow-xs); transition: box-shadow 0.2s var(--ease-out); }
        .users-page .stat-card:hover { box-shadow: var(--shadow-md); }
        .users-page .stat-card .stat-icon { width: 44px; height: 44px; border-radius: 12px; display: inline-flex; align-items: center; justify-content: center; font-size: 1.1rem; margin-bottom: 0.65rem; }
        .users-page .stat-card .stat-value { font-size: 1.8rem; font-weight: 800; color: var(--adm-ink); line-height: 1; margin-bottom: 0.3rem; }
        .users-page .stat-card .stat-label { font-size: 0.72rem; color: var(--adm-faint); font-weight: 700; text-transform: uppercase; letter-spacing: 0.06em; }
        .users-page .stat-icon.blue { background: var(--section-listening-bg); color: var(--section-listening); }
        .users-page .stat-icon.amber { background: var(--section-speaking-bg); color: var(--section-speaking); }
        .users-page .stat-icon.green { background: var(--section-reading-bg); color: var(--section-reading); }
        .users-page .stat-icon.violet { background: var(--section-writing-bg); color: var(--section-writing); }

        .users-page .edit-card { background: var(--adm-surface); border-radius: var(--adm-radius); border: 1px solid var(--adm-line); border-left: 3px solid var(--adm-warn-ink); padding: 1.5rem; margin-bottom: 1.25rem; box-shadow: var(--shadow-xs); }
        .users-page .edit-card .section-title { border-bottom-color: var(--adm-line-soft); }
        .users-page .edit-card .section-title i { color: var(--adm-warn-ink); }

        .users-page .table-responsive { border-radius: 0 0 var(--adm-radius) var(--adm-radius); }
        .users-page .table-custom { width: 100%; border-collapse: collapse; margin: 0; }
        .users-page .table-custom th { background: transparent; color: var(--adm-faint); font-weight: 700; font-size: 0.66rem; text-transform: uppercase; letter-spacing: 0.09em; padding: 0.7rem 1rem; border-bottom: 1px solid var(--adm-line-soft); text-align: left; white-space: nowrap; }
        .users-page .table-custom td { padding: 0.8rem 1rem; border-bottom: 1px solid var(--adm-line-soft); vertical-align: middle; color: var(--adm-ink-2); font-size: 0.86rem; }
        .users-page .table-custom tbody tr:last-child td { border-bottom: none; }
        .users-page .table-custom tbody tr:hover td { background: var(--gray-50); }
        .users-page .table-custom .cell-strong { font-weight: 600; color: var(--adm-ink); }
        .users-page .table-custom .cell-sub { color: var(--adm-faint); font-size: 0.74rem; }
        .users-page .table-custom .cell-date { font-weight: 500; font-size: 0.82rem; color: var(--adm-ink); }
        .users-page .table-head { padding: 0.9rem 1.25rem; display: flex; justify-content: space-between; align-items: center; gap: 0.75rem; flex-wrap: wrap; border-bottom: 1px solid var(--adm-line-soft); }
        .users-page .table-head h6 { margin: 0; font-weight: 700; color: var(--adm-ink); font-size: 0.92rem; }
        .users-page .table-head .table-count { color: var(--adm-faint); font-size: 0.78rem; }

        .users-page .role-badge { display: inline-flex; align-items: center; gap: 0.35rem; font-size: 0.66rem; font-weight: 700; padding: 0.28rem 0.6rem; border-radius: 6px; text-transform: uppercase; letter-spacing: 0.05em; white-space: nowrap; }
        .users-page .role-badge.admin { background: var(--adm-warn-bg); color: var(--adm-warn-ink); }
        .users-page .role-badge.student { background: var(--adm-info-bg); color: var(--adm-info-ink); }

        .users-page .test-stats { font-size: 0.78rem; line-height: 1.6; color: var(--adm-ink-2); }
        .users-page .test-stats .label { font-weight: 700; color: var(--adm-faint); min-width: 35px; display: inline-block; }

        .users-page .current-user-badge { font-size: 0.66rem; font-weight: 700; padding: 0.2rem 0.5rem; border-radius: 6px; background: var(--adm-success-bg); color: var(--adm-success-ink); text-transform: uppercase; letter-spacing: 0.05em; }

        .users-page .btn-icon { width: 32px; height: 32px; display: inline-flex; align-items: center; justify-content: center; border-radius: 9px; transition: background 0.15s var(--ease-out), color 0.15s var(--ease-out); color: var(--adm-muted); background: var(--gray-100); border: none; font-size: 0.8rem; text-decoration: none; }
        .users-page .btn-icon:hover { color: var(--adm-on-accent); background: var(--adm-accent); }
        .users-page .btn-icon.delete:hover { background: var(--adm-danger-ink); }

        .users-page .btn { border-radius: 10px; font-weight: 600; font-size: 0.84rem; transition: background 0.15s var(--ease-out), border-color 0.15s var(--ease-out), color 0.15s var(--ease-out); }
        .users-page .btn-primary, .users-page .btn-success { background: var(--adm-accent); border-color: var(--adm-accent); color: var(--adm-on-accent); }
        .users-page .btn-primary:hover, .users-page .btn-success:hover { background: var(--adm-accent-hover); border-color: var(--adm-accent-hover); color: var(--adm-on-accent); }
        .users-page .btn-outline-secondary { color: var(--adm-ink-2); border-color: var(--adm-line); background: var(--adm-surface); }
        .users-page .btn-outline-secondary:hover { background: var(--gray-100); color: var(--adm-ink); border-color: var(--adm-line); }
        .users-page .btn:focus-visible,
        .users-page .btn-icon:focus-visible,
        .users-page a:focus-visible { outline: 2px solid var(--adm-accent); outline-offset: 2px; }

        .users-page .form-control, .users-page .form-select { border-radius: 10px; border: 1px solid var(--adm-line); color: var(--adm-ink); font-size: 0.88rem; padding: 0.55rem 0.75rem; }
        .users-page .form-control:focus, .users-page .form-select:focus { border-color: var(--adm-accent); box-shadow: 0 0 0 3px var(--ielts-primary-subtle); }
        .users-page .form-label { color: var(--adm-ink-2); }
        .users-page .filter-form .form-label { font-size: 0.7rem; font-weight: 700; color: var(--adm-faint); text-transform: uppercase; letter-spacing: 0.07em; }

        .users-page .alert { border-radius: 12px; border: 1px solid transparent; font-size: 0.86rem; }
        .users-page .alert-danger { background: var(--adm-danger-bg); color: var(--adm-danger-ink); }
        .users-page .alert-success { background: var(--adm-success-bg); color: var(--adm-success-ink); }

        .users-page .pagination .page-link { border: 1px solid var(--adm-line); color: var(--adm-ink-2); font-size: 0.8rem; font-weight: 600; padding: 0.35rem 0.65rem; border-radius: 8px !important; margin: 0 2px; background: var(--adm-surface); }
        .users-page .pagination .page-link:hover { background: var(--gray-100); border-color: var(--adm-line); color: var(--adm-ink); }
        .users-page .pagination .page-item.active .page-link { background: var(--adm-accent); border-color: var(--adm-accent); color: var(--adm-on-accent); }
        .users-page .pagination .page-item.disabled .page-link { color: var(--adm-faint); }

        .users-page .adm-empty { text-align: center; padding: 3rem 1rem; color: var(--adm-muted); }
        .users-page .adm-empty i { color: var(--gray-300); }

        @media (max-width: 640px) {
            .users-page .content-card, .users-page .edit-card { padding: 1.1rem; }
            .users-page .content-card.p-0 { padding: 0; }
            .users-page .table-custom,
            .users-page .table-custom tbody,
            .users-page .table-custom tr,
            .users-page .table-custom td { display: block; width: 100%; }
            .users-page .table-custom thead { display: none; }
            .users-page .table-custom tr { padding: 0.9rem 1.1rem; border-top: 1px solid var(--adm-line-soft); }
            .users-page .table-custom tr:first-child { border-top: none; }
            .users-page .table-custom td { display: flex; align-items: flex-start; justify-content: space-between; gap: 1rem; padding: 0.28rem 0; border: none; text-align: left; }
            .users-page .table-custom td::before { content: attr(data-label); font-size: 0.62rem; font-weight: 700; letter-spacing: 0.08em; text-transform: uppercase; color: var(--adm-faint); flex: 0 0 auto; padding-top: 0.15rem; }
            .users-page .table-custom td[data-label="User"] { display: block; margin-bottom: 0.3rem; }
            .users-page .table-custom td[data-label="User"]::before { content: none; }
            .users-page .table-custom td.adm-empty { display: block; text-align: center; padding: 1.5rem 0; }
            .users-page .table-custom td.adm-empty::before { content: none; }
            .users-page .table-custom td.text-end { justify-content: flex-start; gap: 0.4rem; flex-wrap: wrap; }
        }
        @media (prefers-reduced-motion: reduce) {
            .users-page .btn, .users-page .btn-icon, .users-page .stat-card { transition: none; }
        }
    </style>
</head>
<body class="users-page">
    <div class="container-fluid p-0">
        <div class="row g-0">
            <!-- Sidebar -->
            <?php include 'sidebar.php'; ?>

            <!-- Main Content -->
            <div class="col-md-10 offset-md-2 main-content users-admin">

                <!-- Header -->
                <div class="adm-head">
                    <div>
                        <p class="adm-eyebrow">Operations &middot; Users</p>
                        <h1 class="adm-title">Manage Users</h1>
                        <p class="adm-sub">Create, edit, and manage user accounts</p>
                    </div>
                    <div class="adm-head-actions">
                        <div class="stats-badge">
                            <i class="fas fa-users"></i>
                            <span><?php echo $stats['total_users']; ?> Total</span>
                        </div>
                        <div class="stats-badge">
                            <i class="fas fa-user-graduate"></i>
                            <span><?php echo $stats['students']; ?> Students</span>
                        </div>
                        <div class="stats-badge">
                            <i class="fas fa-user-shield"></i>
                            <span><?php echo $stats['admins']; ?> Admins</span>
                        </div>
                    </div>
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

                <!-- Statistics -->
                <div class="row g-3 mb-4">
                    <div class="col-6 col-lg-3">
                        <div class="stat-card">
                            <div class="stat-icon blue">
                                <i class="fas fa-users"></i>
                            </div>
                            <div class="stat-value"><?php echo $stats['total_users']; ?></div>
                            <div class="stat-label">Total Users</div>
                        </div>
                    </div>
                    <div class="col-6 col-lg-3">
                        <div class="stat-card">
                            <div class="stat-icon blue">
                                <i class="fas fa-user-graduate"></i>
                            </div>
                            <div class="stat-value"><?php echo $stats['students']; ?></div>
                            <div class="stat-label">Students</div>
                        </div>
                    </div>
                    <div class="col-6 col-lg-3">
                        <div class="stat-card">
                            <div class="stat-icon amber">
                                <i class="fas fa-user-shield"></i>
                            </div>
                            <div class="stat-value"><?php echo $stats['admins']; ?></div>
                            <div class="stat-label">Admins</div>
                        </div>
                    </div>
                    <div class="col-6 col-lg-3">
                        <div class="stat-card">
                            <div class="stat-icon green">
                                <i class="fas fa-user-plus"></i>
                            </div>
                            <div class="stat-value"><?php echo $stats['new_users_30d']; ?></div>
                            <div class="stat-label">New (30 days)</div>
                        </div>
                    </div>
                </div>

                <!-- Edit User Form -->
                <?php if ($edit_user): ?>
                    <div class="edit-card">
                        <div class="section-title">
                            <i class="fas fa-edit"></i>
                            Edit User — <?php echo htmlspecialchars($edit_user['full_name']); ?>
                        </div>
                        <form method="POST">
                            <?php echo csrf_field(); ?>
                            <input type="hidden" name="action" value="edit_user">
                            <input type="hidden" name="id" value="<?php echo $edit_user['id']; ?>">
                            <div class="row g-3">
                                <div class="col-md-6">
                                    <label class="form-label small fw-bold text-muted">Username</label>
                                    <input type="text" name="username" class="form-control"
                                        value="<?php echo htmlspecialchars($edit_user['username']); ?>" required>
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label small fw-bold text-muted">Full Name</label>
                                    <input type="text" name="full_name" class="form-control"
                                        value="<?php echo htmlspecialchars($edit_user['full_name']); ?>" required>
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label small fw-bold text-muted">Password <span class="text-muted fw-normal">(leave empty to keep current)</span></label>
                                    <input type="password" name="password" class="form-control" minlength="8" placeholder="Min 8 characters">
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label small fw-bold text-muted">Role</label>
                                    <select name="role" class="form-select" required>
                                        <option value="student" <?php echo $edit_user['role'] == 'student' ? 'selected' : ''; ?>>Student</option>
                                        <option value="admin" <?php echo $edit_user['role'] == 'admin' ? 'selected' : ''; ?>>Admin</option>
                                    </select>
                                </div>
                            </div>
                            <div class="mt-3 d-flex gap-2">
                                <button type="submit" class="btn btn-primary rounded-pill px-4">
                                    <i class="fas fa-save me-2"></i>Update User
                                </button>
                                <a href="users.php" class="btn btn-outline-secondary rounded-pill px-4">
                                    <i class="fas fa-times me-2"></i>Cancel
                                </a>
                            </div>
                        </form>
                    </div>
                <?php endif; ?>

                <!-- Add New User -->
                <?php if (!$edit_user): ?>
                    <div class="content-card">
                        <div class="section-title">
                            <i class="fas fa-user-plus text-success"></i>
                            Add New User
                        </div>
                        <form method="POST">
                            <?php echo csrf_field(); ?>
                            <input type="hidden" name="action" value="add_user">
                            <div class="row g-3">
                                <div class="col-md-3">
                                    <label class="form-label small fw-bold text-muted">Username</label>
                                    <input type="text" name="username" class="form-control" placeholder="Enter username" required>
                                </div>
                                <div class="col-md-3">
                                    <label class="form-label small fw-bold text-muted">Full Name</label>
                                    <input type="text" name="full_name" class="form-control" placeholder="Enter full name" required>
                                </div>
                                <div class="col-md-3">
                                    <label class="form-label small fw-bold text-muted">Password</label>
                                    <input type="password" name="password" class="form-control" placeholder="Min 8 characters" required minlength="8">
                                </div>
                                <div class="col-md-3">
                                    <label class="form-label small fw-bold text-muted">Role</label>
                                    <div class="d-flex gap-2">
                                        <select name="role" class="form-select" required>
                                            <option value="">Select</option>
                                            <option value="student">Student</option>
                                            <option value="admin">Admin</option>
                                        </select>
                                        <button type="submit" class="btn btn-primary rounded-pill px-3 flex-shrink-0">
                                            <i class="fas fa-plus me-1"></i>Add
                                        </button>
                                    </div>
                                </div>
                            </div>
                        </form>
                    </div>
                <?php endif; ?>

                <!-- Filter and Search -->
                <div class="content-card">
                    <div class="section-title">
                        <i class="fas fa-filter text-info"></i>
                        Filter & Search
                    </div>
                    <form method="GET" class="row g-3 filter-form">
                        <div class="col-md-4">
                            <label class="form-label">Search</label>
                            <input type="text" name="search" class="form-control"
                                value="<?php echo htmlspecialchars($search); ?>"
                                placeholder="Name or username...">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Role</label>
                            <select name="filter_role" class="form-select">
                                <option value="">All Roles</option>
                                <option value="student" <?php echo $filter_role == 'student' ? 'selected' : ''; ?>>Students</option>
                                <option value="admin" <?php echo $filter_role == 'admin' ? 'selected' : ''; ?>>Admins</option>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">&nbsp;</label>
                            <div class="d-flex gap-2">
                                <button type="submit" class="btn btn-primary rounded-pill px-3">
                                    <i class="fas fa-search me-1"></i>Filter
                                </button>
                                <a href="users.php" class="btn btn-outline-secondary rounded-pill px-3">
                                    <i class="fas fa-times me-1"></i>Clear
                                </a>
                            </div>
                        </div>
                    </form>
                </div>

                <!-- Users Table -->
                <div class="content-card p-0 overflow-hidden">
                    <div class="table-head">
                        <h6><i class="fas fa-list me-2"></i>Users</h6>
                        <span class="table-count">Showing <?php echo $users->num_rows; ?> of <?php echo $total_users; ?> users</span>
                    </div>

                    <div class="table-responsive">
                        <table class="table-custom">
                            <thead>
                                <tr>
                                    <th>User</th>
                                    <th>Role</th>
                                    <th>Test Statistics</th>
                                    <th>Last Activity</th>
                                    <th>Joined</th>
                                    <th class="text-end">Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php while ($user = $users->fetch_assoc()): ?>
                                    <tr>
                                        <td data-label="User">
                                            <div class="cell-strong"><?php echo htmlspecialchars($user['full_name']); ?></div>
                                            <div class="cell-sub">@<?php echo htmlspecialchars($user['username']); ?></div>
                                        </td>
                                        <td data-label="Role">
                                            <span class="role-badge <?php echo $user['role']; ?>">
                                                <i class="fas fa-<?php echo $user['role'] == 'admin' ? 'shield-alt' : 'user-graduate'; ?>"></i>
                                                <?php echo ucfirst($user['role']); ?>
                                            </span>
                                        </td>
                                        <td data-label="Test Statistics">
                                            <?php if ($user['test_count'] > 0): ?>
                                                <div class="test-stats">
                                                    <span class="label">Tests</span> <?php echo $user['test_count']; ?><br>
                                                    <span class="label">Avg</span> <?php echo round($user['avg_score']); ?><br>
                                                    <span class="label">Best</span> <?php echo $user['best_score']; ?>
                                                </div>
                                            <?php else: ?>
                                                <span class="cell-sub">No tests taken</span>
                                            <?php endif; ?>
                                        </td>
                                        <td data-label="Last Activity">
                                            <?php if ($user['last_test']): ?>
                                                <div class="cell-date"><?php echo date('M j, Y', strtotime($user['last_test'])); ?></div>
                                                <div class="cell-sub"><?php echo date('g:i A', strtotime($user['last_test'])); ?></div>
                                            <?php else: ?>
                                                <span class="cell-sub">Never</span>
                                            <?php endif; ?>
                                        </td>
                                        <td data-label="Joined">
                                            <div class="cell-date"><?php echo date('M j, Y', strtotime($user['created_at'])); ?></div>
                                        </td>
                                        <td class="text-end" data-label="Actions">
                                            <div class="d-flex gap-1 justify-content-end align-items-center">
                                                <a href="?edit=<?php echo $user['id']; ?>" class="btn-icon" title="Edit">
                                                    <i class="fas fa-edit"></i>
                                                </a>
                                                <?php if ($user['id'] != $_SESSION['user_id']): ?>
                                                    <a href="?delete=<?php echo $user['id']; ?>&amp;csrf_token=<?php echo urlencode(csrf_token()); ?>" class="btn-icon delete"
                                                        onclick="return confirm('Delete this user and all their data?')" title="Delete">
                                                        <i class="fas fa-trash"></i>
                                                    </a>
                                                <?php else: ?>
                                                    <span class="current-user-badge">You</span>
                                                <?php endif; ?>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endwhile; ?>

                                <?php if ($users->num_rows === 0): ?>
                                    <tr>
                                        <td colspan="6" class="adm-empty">
                                            <div>
                                                <i class="fas fa-users fa-2x mb-3 d-block"></i>
                                                <p class="mb-0 fw-medium">No users found</p>
                                                <p class="small mb-0">Try adjusting your search or filters</p>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>

                    <!-- Pagination -->
                    <?php if ($total_pages > 1): ?>
                        <div class="px-4 py-3 border-top d-flex justify-content-center">
                            <nav aria-label="Users pagination">
                                <ul class="pagination mb-0">
                                    <?php if ($page > 1): ?>
                                        <li class="page-item">
                                            <a class="page-link"
                                                href="?page=<?php echo $page - 1; ?>&search=<?php echo urlencode($search); ?>&filter_role=<?php echo $filter_role; ?>">
                                                <i class="fas fa-chevron-left"></i>
                                            </a>
                                        </li>
                                    <?php endif; ?>

                                    <?php for ($i = max(1, $page - 2); $i <= min($total_pages, $page + 2); $i++): ?>
                                        <li class="page-item <?php echo $i == $page ? 'active' : ''; ?>">
                                            <a class="page-link"
                                                href="?page=<?php echo $i; ?>&search=<?php echo urlencode($search); ?>&filter_role=<?php echo $filter_role; ?>"><?php echo $i; ?></a>
                                        </li>
                                    <?php endfor; ?>

                                    <?php if ($page < $total_pages): ?>
                                        <li class="page-item">
                                            <a class="page-link"
                                                href="?page=<?php echo $page + 1; ?>&search=<?php echo urlencode($search); ?>&filter_role=<?php echo $filter_role; ?>">
                                                <i class="fas fa-chevron-right"></i>
                                            </a>
                                        </li>
                                    <?php endif; ?>
                                </ul>
                            </nav>
                        </div>
                    <?php endif; ?>
                </div>

            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>