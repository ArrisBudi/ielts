<?php
session_start();
require_once '../includes/config.php';
require_once 'includes/admin_config.php';
require_once '../includes/settings.php';
require_once '../includes/security.php';

// Check Authentication
if (!isset($_SESSION['user_id']) || !isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
    header("Location: ../login.php");
    exit();
}

$website_title = getWebsiteTitle();
$message = '';
$messageType = '';

// Handle CRUD Operations
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_verify()) {
        $message = "Invalid security token. Please refresh the page and try again.";
        $messageType = "danger";
        $action = null;
    } else {
    $action = $_POST['action'] ?? '';

    if ($action === 'add') {
        $id = trim($_POST['id']);
        $name = trim($_POST['name']);
        $description = trim($_POST['description']);
        $difficulty = trim($_POST['difficulty']);
        $tags = trim($_POST['tags']);
        $price = (int)$_POST['price'];
        $priority = (int)$_POST['priority'];
        $status = trim($_POST['status']);
        $max_retakes = (int)($_POST['max_retakes'] ?? 0);
        $expiry_days = (int)($_POST['expiry_days'] ?? 0);
        
        // Ensure ID is unique and valid
        if (empty($id) || !preg_match('/^[a-zA-Z0-9_-]+$/', $id)) {
            $message = "Invalid Package ID. Use only alphanumeric characters, dashes, and underscores.";
            $messageType = "danger";
        } else {
            // Check if ID exists
            $stmt = $conn->prepare("SELECT id FROM test_packages WHERE id = ?");
            $stmt->bind_param("s", $id);
            $stmt->execute();
            if ($stmt->get_result()->num_rows > 0) {
                $message = "Package ID already exists. Please choose another.";
                $messageType = "danger";
            } else {
                $stmt = $conn->prepare("INSERT INTO test_packages (id, name, description, difficulty, tags, price, priority, status, max_retakes, expiry_days) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
                $stmt->bind_param("sssssiisii", $id, $name, $description, $difficulty, $tags, $price, $priority, $status, $max_retakes, $expiry_days);
                if ($stmt->execute()) {
                    $message = "Package added successfully.";
                    $messageType = "success";
                } else {
                    $message = "Failed to add package: " . $conn->error;
                    $messageType = "danger";
                }
            }
        }
    } elseif ($action === 'edit') {
        $id = trim($_POST['id']);
        $name = trim($_POST['name']);
        $description = trim($_POST['description']);
        $difficulty = trim($_POST['difficulty']);
        $tags = trim($_POST['tags']);
        $price = (int)$_POST['price'];
        $priority = (int)$_POST['priority'];
        $status = trim($_POST['status']);
        $max_retakes = (int)($_POST['max_retakes'] ?? 0);
        $expiry_days = (int)($_POST['expiry_days'] ?? 0);

        $stmt = $conn->prepare("UPDATE test_packages SET name = ?, description = ?, difficulty = ?, tags = ?, price = ?, priority = ?, status = ?, max_retakes = ?, expiry_days = ? WHERE id = ?");
        $stmt->bind_param("ssssiisiis", $name, $description, $difficulty, $tags, $price, $priority, $status, $max_retakes, $expiry_days, $id);
        if ($stmt->execute()) {
            $message = "Package updated successfully.";
            $messageType = "success";
        } else {
            $message = "Failed to update package: " . $conn->error;
            $messageType = "danger";
        }
    } elseif ($action === 'delete') {
        $id = trim($_POST['id']);
        $stmt = $conn->prepare("DELETE FROM test_packages WHERE id = ?");
        $stmt->bind_param("s", $id);
        if ($stmt->execute()) {
            $message = "Package deleted successfully.";
            $messageType = "success";
        } else {
            $message = "Failed to delete package: " . $conn->error;
            $messageType = "danger";
        }
    }
    }
}

// Fetch all packages
$packages = [];
$res = $conn->query("SELECT * FROM test_packages ORDER BY priority DESC, created_at DESC");
if ($res) {
    while ($row = $res->fetch_assoc()) {
        $packages[] = $row;
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Packages - <?php echo htmlspecialchars($website_title); ?> Admin</title>
    <?php echo getFaviconHTML(); ?>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="../includes/ielts-theme.css" rel="stylesheet">
    <?php include __DIR__ . "/../includes/theme_loader.php"; ?>
    <style>
        html, body { overflow-x: clip; }
        body.packages-page { background-color: var(--bg-body); font-family: var(--font-primary); }
        .packages-page .main-content { margin-left: 16.66667%; padding: 2rem 2.25rem 2.75rem; min-height: 100vh; }
        @media (max-width: 768px) {
            .packages-page .main-content { margin-left: 0; padding: 1rem; padding-top: 5rem; }
        }

        .packages-page {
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
            max-width: 100%;
        }

        .packages-page .adm-head { display: flex; align-items: flex-end; justify-content: space-between; gap: 1.25rem; flex-wrap: wrap; margin-bottom: 1.4rem; }
        .packages-page .adm-eyebrow { margin: 0 0 0.35rem; font-size: 0.7rem; font-weight: 700; letter-spacing: 0.14em; text-transform: uppercase; color: var(--adm-accent); }
        .packages-page .adm-title { margin: 0; font-family: var(--font-display); font-size: clamp(1.6rem, 2.8vw, 2rem); font-weight: 800; letter-spacing: -0.02em; line-height: 1.05; color: var(--adm-ink); }
        .packages-page .adm-sub { margin: 0.5rem 0 0; color: var(--adm-muted); font-size: 0.9rem; }
        .packages-page .adm-head-actions { display: flex; gap: 0.5rem; align-items: center; flex-wrap: wrap; }

        .packages-page .stats-badge { background: var(--adm-surface); border: 1px solid var(--adm-line); border-radius: 10px; padding: 0.5rem 0.8rem; font-size: 0.78rem; font-weight: 600; color: var(--adm-ink-2); display: inline-flex; align-items: center; gap: 0.45rem; white-space: nowrap; }
        .packages-page .stats-badge i { color: var(--adm-accent); }

        .packages-page .content-card { background: var(--adm-surface); border: 1px solid var(--adm-line); border-radius: var(--adm-radius); padding: 1.5rem; margin-bottom: 1.25rem; box-shadow: var(--shadow-xs); }
        .packages-page .content-card.p-0 { padding: 0; }

        .packages-page .table-responsive { border-radius: var(--adm-radius); }
        .packages-page .table-custom { width: 100%; border-collapse: collapse; margin: 0; }
        .packages-page .table-custom th { background: transparent; color: var(--adm-faint); font-weight: 700; font-size: 0.66rem; text-transform: uppercase; letter-spacing: 0.09em; padding: 0.7rem 1rem; border-bottom: 1px solid var(--adm-line-soft); text-align: left; white-space: nowrap; }
        .packages-page .table-custom td { padding: 0.85rem 1rem; border-bottom: 1px solid var(--adm-line-soft); vertical-align: middle; color: var(--adm-ink-2); font-size: 0.86rem; }
        .packages-page .table-custom tbody tr:last-child td { border-bottom: none; }
        .packages-page .table-custom tbody tr:hover td { background: var(--gray-50); }
        .packages-page .table-custom .cell-strong { font-weight: 700; color: var(--adm-ink); }
        .packages-page .table-custom .cell-sub { color: var(--adm-faint); font-size: 0.74rem; }
        .packages-page .table-custom .cell-date { font-weight: 500; font-size: 0.82rem; color: var(--adm-ink); }
        .packages-page .pkg-badge { display: inline-flex; align-items: center; padding: 0.2rem 0.5rem; border-radius: 6px; font-size: 0.68rem; font-weight: 700; letter-spacing: 0.04em; text-transform: capitalize; background: var(--gray-100); color: var(--adm-ink-2); }

        .packages-page .status-badge { display: inline-flex; align-items: center; padding: 0.25rem 0.6rem; border-radius: 6px; font-size: 0.68rem; font-weight: 700; letter-spacing: 0.05em; }
        .packages-page .status-active { background: var(--adm-success-bg); color: var(--adm-success-ink); }
        .packages-page .status-inactive { background: var(--adm-danger-bg); color: var(--adm-danger-ink); }
        .packages-page .price-free { color: var(--adm-success-ink); font-weight: 700; }
        .packages-page .price-paid { color: var(--adm-accent); font-weight: 700; }

        .packages-page .btn { border-radius: 10px; font-weight: 600; font-size: 0.84rem; transition: background 0.15s var(--ease-out), border-color 0.15s var(--ease-out), color 0.15s var(--ease-out); }
        .packages-page .btn-primary, .packages-page .btn-success { background: var(--adm-accent); border-color: var(--adm-accent); color: var(--adm-on-accent); }
        .packages-page .btn-primary:hover, .packages-page .btn-success:hover { background: var(--adm-accent-hover); border-color: var(--adm-accent-hover); color: var(--adm-on-accent); }
        .packages-page .btn-secondary { background: var(--gray-100); border-color: var(--adm-line); color: var(--adm-ink-2); }
        .packages-page .btn-secondary:hover { background: var(--gray-200); color: var(--adm-ink); border-color: var(--adm-line); }
        .packages-page .btn-outline-success { color: var(--adm-accent); border-color: var(--adm-line); background: var(--adm-surface); }
        .packages-page .btn-outline-success:hover { background: var(--adm-accent); border-color: var(--adm-accent); color: var(--adm-on-accent); }
        .packages-page .btn-outline-primary,
        .packages-page .btn-outline-danger { width: 32px; height: 32px; padding: 0; display: inline-flex; align-items: center; justify-content: center; border-radius: 9px; background: var(--gray-100); border-color: transparent; color: var(--adm-muted); font-size: 0.8rem; }
        .packages-page .btn-outline-primary:hover { background: var(--adm-accent); border-color: var(--adm-accent); color: var(--adm-on-accent); }
        .packages-page .btn-outline-danger:hover { background: var(--adm-danger-ink); border-color: var(--adm-danger-ink); color: var(--adm-on-accent); }
        .packages-page .btn-sm { font-size: 0.8rem; }
        .packages-page .btn:focus-visible,
        .packages-page a:focus-visible { outline: 2px solid var(--adm-accent); outline-offset: 2px; }

        .packages-page .form-control, .packages-page .form-select { border-radius: 10px; border: 1px solid var(--adm-line); color: var(--adm-ink); font-size: 0.88rem; padding: 0.55rem 0.75rem; }
        .packages-page .form-control:focus, .packages-page .form-select:focus { border-color: var(--adm-accent); box-shadow: 0 0 0 3px var(--ielts-primary-subtle); }
        .packages-page .form-label { color: var(--adm-ink-2); }
        .packages-page .form-text { color: var(--adm-faint); font-size: 0.76rem; }
        .packages-page .input-group-text { background: var(--gray-50); border: 1px solid var(--adm-line); color: var(--adm-muted); border-radius: 10px 0 0 10px; font-size: 0.86rem; }

        .packages-page .alert { border-radius: 12px; border: 1px solid transparent; font-size: 0.86rem; }
        .packages-page .alert-danger { background: var(--adm-danger-bg); color: var(--adm-danger-ink); }
        .packages-page .alert-success { background: var(--adm-success-bg); color: var(--adm-success-ink); }

        .packages-page .modal-content { border: 1px solid var(--adm-line); border-radius: var(--adm-radius); box-shadow: var(--shadow-lg); background: var(--adm-surface); }
        .packages-page .modal-header { border-bottom: 1px solid var(--adm-line-soft); padding: 1.1rem 1.4rem; }
        .packages-page .modal-title { font-family: var(--font-display); font-weight: 700; color: var(--adm-ink); font-size: 1.05rem; }
        .packages-page .modal-body { padding: 1.4rem; }
        .packages-page .modal-footer { border-top: 1px solid var(--adm-line-soft); padding: 1rem 1.4rem; background: var(--gray-50); }

        .packages-page .adm-empty { text-align: center; padding: 3rem 1rem; color: var(--adm-muted); }

        @media (max-width: 640px) {
            .packages-page .content-card { padding: 1.1rem; }
            .packages-page .content-card.p-0 { padding: 0; }
            .packages-page .table-custom,
            .packages-page .table-custom tbody,
            .packages-page .table-custom tr,
            .packages-page .table-custom td { display: block; width: 100%; }
            .packages-page .table-custom thead { display: none; }
            .packages-page .table-custom tr { padding: 0.9rem 1.1rem; border-top: 1px solid var(--adm-line-soft); }
            .packages-page .table-custom tr:first-child { border-top: none; }
            .packages-page .table-custom td { display: flex; align-items: flex-start; justify-content: space-between; gap: 1rem; padding: 0.28rem 0; border: none; text-align: left; }
            .packages-page .table-custom td::before { content: attr(data-label); font-size: 0.62rem; font-weight: 700; letter-spacing: 0.08em; text-transform: uppercase; color: var(--adm-faint); flex: 0 0 auto; padding-top: 0.15rem; }
            .packages-page .table-custom td[data-label="ID / Name"] { display: block; margin-bottom: 0.3rem; }
            .packages-page .table-custom td[data-label="ID / Name"]::before { content: none; }
            .packages-page .table-custom td.adm-empty { display: block; text-align: center; padding: 1.5rem 0; }
            .packages-page .table-custom td.adm-empty::before { content: none; }
            .packages-page .table-custom td.text-end { justify-content: flex-start; gap: 0.4rem; flex-wrap: wrap; }
        }
        @media (prefers-reduced-motion: reduce) {
            .packages-page .btn { transition: none; }
        }
    </style>
</head>
<body class="packages-page">
    <div class="container-fluid p-0">
        <div class="row g-0">
            <!-- Sidebar -->
            <?php include 'sidebar.php'; ?>
            
            <!-- Main Content -->
            <div class="col-md-10 offset-md-2 main-content packages-admin">
                
                <div class="adm-head">
                    <div>
                        <p class="adm-eyebrow">Operations &middot; Packages</p>
                        <h1 class="adm-title">Manage Packages</h1>
                        <p class="adm-sub">Create and modify study packages for students</p>
                    </div>
                    <div class="adm-head-actions">
                        <div class="stats-badge">
                            <i class="fas fa-box"></i>
                            <span><?php echo count($packages); ?> Packages</span>
                        </div>
                        <button class="btn btn-primary px-4" data-bs-toggle="modal" data-bs-target="#packageModal" onclick="openAddModal()">
                            <i class="fas fa-plus me-2"></i>Add New Package
                        </button>
                    </div>
                </div>

                <?php if ($message): ?>
                    <div class="alert <?php echo $messageType == 'danger' ? 'alert-danger' : 'alert-success'; ?> py-3 rounded-3 border-0 shadow-sm d-flex align-items-center mb-4" role="alert">
                        <i class="fas <?php echo $messageType == 'danger' ? 'fa-exclamation-circle' : 'fa-check-circle'; ?> fs-4 me-3"></i>
                        <div><?php echo htmlspecialchars($message); ?></div>
                        <button type="button" class="btn-close ms-auto" data-bs-dismiss="alert" aria-label="Close"></button>
                    </div>
                <?php endif; ?>

                <div class="content-card p-0 overflow-hidden">
                    <div class="table-responsive">
                        <table class="table-custom">
                            <thead>
                                <tr>
                                    <th>ID / Name</th>
                                    <th>Difficulty</th>
                                    <th>Price</th>
                                    <th>Retakes</th>
                                    <th>Expiry</th>
                                    <th>Priority</th>
                                    <th>Status</th>
                                    <th class="text-end px-4">Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($packages)): ?>
                                    <tr>
                                        <td colspan="6" class="adm-empty">No packages found. Click 'Add New Package' to create one.</td>
                                    </tr>
                                <?php else: ?>
                                    <?php foreach ($packages as $p): ?>
                                        <tr>
                                            <td class="px-4" data-label="ID / Name">
                                                <div class="cell-strong"><?php echo htmlspecialchars($p['name']); ?></div>
                                                <div class="cell-sub font-monospace"><i class="fas fa-tag me-1"></i><?php echo htmlspecialchars($p['id']); ?></div>
                                            </td>
                                            <td data-label="Difficulty">
                                                <span class="pkg-badge"><?php echo htmlspecialchars($p['difficulty'] ?? 'standard'); ?></span>
                                            </td>
                                            <td data-label="Price">
                                                <?php if ((int)$p['price'] === 0): ?>
                                                    <span class="price-free">Rp 0 (Free)</span>
                                                <?php else: ?>
                                                    <span class="price-paid">Rp <?php echo number_format($p['price'], 0, ',', '.'); ?></span>
                                                <?php endif; ?>
                                            </td>
                                            <td data-label="Retakes">
                                                <?php $mr = (int)($p['max_retakes'] ?? 0); ?>
                                                <?php if ($mr === 0): ?>
                                                    <span class="text-muted">Unlimited</span>
                                                <?php else: ?>
                                                    <span class="fw-bold"><?php echo $mr; ?>x</span>
                                                <?php endif; ?>
                                            </td>
                                            <td data-label="Expiry">
                                                <?php $ed = (int)($p['expiry_days'] ?? 0); ?>
                                                <?php if ($ed === 0): ?>
                                                    <span class="text-muted">Never</span>
                                                <?php else: ?>
                                                    <span class="fw-bold"><?php echo $ed; ?> hari</span>
                                                <?php endif; ?>
                                            </td>
                                            <td data-label="Priority"><?php echo (int)$p['priority']; ?></td>
                                            <td data-label="Status">
                                                <span class="status-badge <?php echo $p['status'] === 'active' ? 'status-active' : 'status-inactive'; ?>">
                                                    <?php echo strtoupper($p['status']); ?>
                                                </span>
                                            </td>
                                            <td class="text-end px-4" data-label="Actions">
                                                <a href="manage_package_questions.php?id=<?php echo urlencode($p['id']); ?>" class="btn btn-sm btn-outline-success me-1" title="Manage Questions">
                                                    <i class="fas fa-list-ol"></i> Manage Questions
                                                </a>
                                                <button class="btn btn-sm btn-outline-primary me-2 rounded-2" 
                                                        onclick='openEditModal(<?php echo json_encode($p); ?>)'
                                                        title="Edit">
                                                    <i class="fas fa-edit"></i>
                                                </button>
                                                <button class="btn btn-sm btn-outline-danger rounded-2" 
                                                        onclick="confirmDelete('<?php echo htmlspecialchars($p['id']); ?>', '<?php echo htmlspecialchars(addslashes($p['name'])); ?>')"
                                                        title="Delete">
                                                    <i class="fas fa-trash"></i>
                                                </button>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Add/Edit Modal -->
    <div class="modal fade" id="packageModal" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <form method="POST" id="packageForm">
                    <?php echo csrf_field(); ?>
                    <div class="modal-header">
                        <h5 class="modal-title" id="modalTitle">Add New Package</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body">
                        <input type="hidden" name="action" id="formAction" value="add">
                        
                        <div class="row g-3">
                            <div class="col-md-6">
                                <label class="form-label fw-semibold">Package ID</label>
                                <input type="text" class="form-control" name="id" id="pkgId" required pattern="[a-zA-Z0-9_-]+" title="Alphanumeric, dashes, and underscores only.">
                                <div class="form-text">Unique identifier (e.g., sim-2). Cannot be changed later.</div>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label fw-semibold">Package Name</label>
                                <input type="text" class="form-control" name="name" id="pkgName" required>
                            </div>
                            
                            <div class="col-12">
                                <label class="form-label fw-semibold">Description</label>
                                <textarea class="form-control" name="description" id="pkgDesc" rows="3" required></textarea>
                            </div>
                            
                            <div class="col-md-6">
                                <label class="form-label fw-semibold">Price (Rp)</label>
                                <div class="input-group">
                                    <span class="input-group-text">Rp</span>
                                    <input type="number" class="form-control" name="price" id="pkgPrice" value="0" min="0" required>
                                </div>
                                <div class="form-text">Set to 0 for free packages.</div>
                            </div>
                            
                            <div class="col-md-6">
                                <label class="form-label fw-semibold">Status</label>
                                <select class="form-select" name="status" id="pkgStatus" required>
                                    <option value="active">Active (Visible)</option>
                                    <option value="inactive">Inactive (Hidden)</option>
                                </select>
                            </div>

                            <div class="col-md-4">
                                <label class="form-label fw-semibold">Difficulty</label>
                                <select class="form-select" name="difficulty" id="pkgDiff" required>
                                    <option value="standard">Standard</option>
                                    <option value="advanced">Advanced</option>
                                    <option value="beginner">Beginner</option>
                                </select>
                            </div>
                            
                            <div class="col-md-4">
                                <label class="form-label fw-semibold">Priority</label>
                                <input type="number" class="form-control" name="priority" id="pkgPriority" value="0">
                                <div class="form-text">Higher number = shows first</div>
                            </div>

                            <div class="col-md-4">
                                <label class="form-label fw-semibold">Tags</label>
                                <input type="text" class="form-control" name="tags" id="pkgTags" placeholder="e.g. listening,full">
                                <div class="form-text">Comma separated</div>
                            </div>

                            <div class="col-md-6">
                                <label class="form-label fw-semibold">Max Retakes</label>
                                <input type="number" class="form-control" name="max_retakes" id="pkgMaxRetakes" value="0" min="0">
                                <div class="form-text">0 = unlimited retakes</div>
                            </div>

                            <div class="col-md-6">
                                <label class="form-label fw-semibold">Expiry (hari setelah beli)</label>
                                <input type="number" class="form-control" name="expiry_days" id="pkgExpiryDays" value="0" min="0">
                                <div class="form-text">0 = never expires</div>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-primary"><i class="fas fa-save me-2"></i>Save Package</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Delete Form (Hidden) -->
    <form method="POST" id="deleteForm" class="d-none">
        <?php echo csrf_field(); ?>
        <input type="hidden" name="action" value="delete">
        <input type="hidden" name="id" id="deleteId">
    </form>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        const packageModal = new bootstrap.Modal(document.getElementById('packageModal'));
        const form = document.getElementById('packageForm');
        
        function openAddModal() {
            document.getElementById('modalTitle').textContent = 'Add New Package';
            document.getElementById('formAction').value = 'add';
            document.getElementById('pkgId').readOnly = false;
            form.reset();
            document.getElementById('pkgStatus').value = 'active';
            document.getElementById('pkgDiff').value = 'standard';
            document.getElementById('pkgPrice').value = '0';
            document.getElementById('pkgPriority').value = '0';
            document.getElementById('pkgMaxRetakes').value = '0';
            document.getElementById('pkgExpiryDays').value = '0';
        }

        function openEditModal(pkg) {
            document.getElementById('modalTitle').textContent = 'Edit Package';
            document.getElementById('formAction').value = 'edit';
            
            document.getElementById('pkgId').value = pkg.id;
            document.getElementById('pkgId').readOnly = true; // Cannot change ID
            
            document.getElementById('pkgName').value = pkg.name;
            document.getElementById('pkgDesc').value = pkg.description;
            document.getElementById('pkgPrice').value = pkg.price;
            document.getElementById('pkgStatus').value = pkg.status;
            document.getElementById('pkgDiff').value = pkg.difficulty;
            document.getElementById('pkgPriority').value = pkg.priority;
            document.getElementById('pkgTags').value = pkg.tags;
            document.getElementById('pkgMaxRetakes').value = pkg.max_retakes || 0;
            document.getElementById('pkgExpiryDays').value = pkg.expiry_days || 0;
            
            packageModal.show();
        }

        function confirmDelete(id, name) {
            if (confirm(`Are you sure you want to delete package "${name}"?\nThis cannot be undone and may break test history for students who took this package.`)) {
                document.getElementById('deleteId').value = id;
                document.getElementById('deleteForm').submit();
            }
        }
    </script>
</body>
</html>
