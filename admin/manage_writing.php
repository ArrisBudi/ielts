<?php
session_start();
require_once '../includes/config.php';
require_once '../includes/settings.php';
require_once '../includes/security.php';

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header("Location: login.php");
    exit();
}

$website_title = getWebsiteTitle();
$message = '';
$message_type = '';

// Optional test_type support (only if the column exists)
$has_test_type = false;
$tt_col_res = $conn->query("SHOW COLUMNS FROM ielts_writing_prompts LIKE 'test_type'");
if ($tt_col_res && $tt_col_res->num_rows > 0) {
    $has_test_type = true;
}

// Optional image_url support (only if the column exists; guarded add when missing)
$has_image_url = false;
$img_col_res = $conn->query("SHOW COLUMNS FROM ielts_writing_prompts LIKE 'image_url'");
if ($img_col_res && $img_col_res->num_rows > 0) {
    $has_image_url = true;
} else {
    try {
        $altered = @$conn->query("ALTER TABLE ielts_writing_prompts ADD COLUMN image_url VARCHAR(500) DEFAULT NULL");
        if ($altered) {
            $has_image_url = true;
        }
    } catch (Throwable $e) {
        $has_image_url = false;
    }
    if (!$has_image_url) {
        $message = 'Note: image_url column is missing. Please add it via migration to enable Task 1 images.';
        $message_type = 'error';
    }
}

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_verify()) {
        $message = 'Invalid security token. Please refresh the page and try again.';
        $message_type = 'error';
        $action = null;
    } else {
    $action = $_POST['action'] ?? '';
    
    if ($action === 'add') {
        $task_number = (int)($_POST['task_number'] ?? 1);
        $prompt_text = trim($_POST['prompt_text'] ?? '');
        $topic_category = trim($_POST['topic_category'] ?? '');
        $model_answer = trim($_POST['model_answer'] ?? '');
        $min_words = $task_number === 1 ? 150 : 250;
        $difficulty = $_POST['difficulty'] ?? 'medium';
        $test_type = in_array($_POST['test_type'] ?? 'academic', ['academic', 'general'], true) ? $_POST['test_type'] : 'academic';
        
        if (!empty($prompt_text)) {
            $image_url = null;
            $upload_error = '';
            if (isset($_FILES['image_file']) && is_array($_FILES['image_file']) && ($_FILES['image_file']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
                $file = $_FILES['image_file'];
                if (($file['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK) {
                    $upload_error = 'Image upload failed. Please try again.';
                } elseif (($file['size'] ?? 0) > 5 * 1024 * 1024) {
                    $upload_error = 'Image is too large (max 5MB).';
                } else {
                    $ext = strtolower(pathinfo($file['name'] ?? '', PATHINFO_EXTENSION));
                    $allowed = ['png', 'jpg', 'jpeg', 'webp', 'gif'];
                    if (!in_array($ext, $allowed, true) || !is_valid_image_upload($file['tmp_name'] ?? '', $ext, $allowed)) {
                        $upload_error = 'Invalid image. Allowed: PNG, JPG, JPEG, WEBP, GIF.';
                    } else {
                        $upload_dir = '../uploads/writing/';
                        if (!is_dir($upload_dir)) {
                            @mkdir($upload_dir, 0755, true);
                        }
                        if (!is_dir($upload_dir) || !is_writable($upload_dir)) {
                            $upload_error = 'Upload directory is not available.';
                        } else {
                            $new_name = bin2hex(random_bytes(8)) . '.' . $ext;
                            $target = $upload_dir . $new_name;
                            if (move_uploaded_file($file['tmp_name'], $target)) {
                                $image_url = 'uploads/writing/' . $new_name;
                            } else {
                                $upload_error = 'Failed to save uploaded image.';
                            }
                        }
                    }
                }
            }
            if ($upload_error !== '') {
                $message = $upload_error;
                $message_type = 'error';
            } else {
                $cols = ['task_number', 'prompt_text', 'topic_category', 'model_answer', 'min_words', 'difficulty'];
                $types = 'isssis';
                $vals = [$task_number, $prompt_text, $topic_category, $model_answer, $min_words, $difficulty];
                if ($has_test_type) {
                    $cols[] = 'test_type';
                    $types .= 's';
                    $vals[] = $test_type;
                }
                if ($has_image_url) {
                    $cols[] = 'image_url';
                    $types .= 's';
                    $vals[] = $image_url;
                }
                $placeholders = implode(', ', array_fill(0, count($cols), '?'));
                $stmt = $conn->prepare("INSERT INTO ielts_writing_prompts (" . implode(', ', $cols) . ") VALUES ({$placeholders})");
                $stmt->bind_param($types, ...$vals);
                if ($stmt->execute()) {
                    $message = 'Writing prompt added successfully.';
                    $message_type = 'success';
                } else {
                    $message = 'Failed to add prompt.';
                    $message_type = 'error';
                }
                $stmt->close();
            }
        }
    } elseif ($action === 'remove_image') {
        $id = (int)($_POST['id'] ?? 0);
        if ($has_image_url && $id > 0) {
            $old_res = $conn->prepare("SELECT image_url FROM ielts_writing_prompts WHERE id = ?");
            $old_res->bind_param("i", $id);
            $old_res->execute();
            $old_row = $old_res->get_result()->fetch_assoc();
            $old_res->close();
            if (!empty($old_row['image_url'])) {
                $old_path = '../' . $old_row['image_url'];
                $real_base = realpath('../uploads/writing');
                $real_old = realpath($old_path);
                if ($real_base && $real_old && strpos($real_old, $real_base . DIRECTORY_SEPARATOR) === 0 && is_file($real_old)) {
                    @unlink($real_old);
                }
            }
            $stmt = $conn->prepare("UPDATE ielts_writing_prompts SET image_url = NULL WHERE id = ?");
            $stmt->bind_param("i", $id);
            $stmt->execute();
            $stmt->close();
            $message = 'Image removed.';
            $message_type = 'success';
        }
    } elseif ($action === 'delete') {
        $id = (int)($_POST['id'] ?? 0);
        $stmt = $conn->prepare("UPDATE ielts_writing_prompts SET status = 'archived' WHERE id = ?");
        $stmt->bind_param("i", $id);
        $stmt->execute();
        $message = 'Prompt archived.';
        $message_type = 'success';
        $stmt->close();
    }
    }
}

// Fetch prompts
$filter_task = $_GET['task'] ?? '';
$where = "WHERE status = 'active'";
if ($filter_task === '1' || $filter_task === '2') {
    $where .= " AND task_number = " . (int)$filter_task;
}
$prompts = $conn->query("SELECT * FROM ielts_writing_prompts $where ORDER BY task_number ASC, created_at DESC");
$task_counts = ['total' => 0, '1' => 0, '2' => 0];
$count_rows = $conn->query("SELECT task_number, COUNT(*) AS c FROM ielts_writing_prompts WHERE status = 'active' GROUP BY task_number");
if ($count_rows) {
    while ($cr = $count_rows->fetch_assoc()) {
        $k = (string)$cr['task_number'];
        if (isset($task_counts[$k])) $task_counts[$k] = (int)$cr['c'];
        $task_counts['total'] += (int)$cr['c'];
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Writing — <?php echo htmlspecialchars($website_title); ?></title>
    <?php if (function_exists('getFaviconHTML')) echo getFaviconHTML(); ?>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <link href="../includes/ielts-theme.css" rel="stylesheet">
    <?php include __DIR__ . "/../includes/theme_loader.php"; ?>
    <style>
        /* Hallmark · pre-emit critique: P4 H5 E4 S4 R5 V4
         * genre: editorial operations board · theme: existing IELTS tokens (preserved)
         * responsive: verified target 320 / 375 / 414 / 768 / 1100
         */
        html, body { overflow-x: clip; }
        body { background: var(--bg-body); font-family: var(--font-primary); }

        .writing-page {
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
            --adm-task-1-ink: #6D28D9;
            --adm-task-1-bg: var(--section-writing-bg);
            --adm-task-2-ink: #B45309;
            --adm-task-2-bg: var(--section-speaking-bg);
        }

        .writing-page .main-content { margin-left: 16.66667%; padding: 2rem 2.25rem 2.75rem; min-height: 100vh; }
        @media (max-width: 768px) { .writing-page .main-content { margin-left: 0; padding: 1rem; padding-top: 5rem; } }

        .writing-page .adm-head { display: flex; align-items: flex-end; justify-content: space-between; gap: 1.25rem; flex-wrap: wrap; margin-bottom: 1.4rem; }
        .writing-page .adm-eyebrow { margin: 0 0 0.35rem; font-size: 0.7rem; font-weight: 700; letter-spacing: 0.14em; text-transform: uppercase; color: var(--adm-accent); }
        .writing-page .adm-title { margin: 0; font-family: var(--font-display); font-size: clamp(1.6rem, 2.8vw, 2rem); font-weight: 800; letter-spacing: -0.02em; line-height: 1.05; color: var(--adm-ink); }
        .writing-page .adm-sub { margin: 0.5rem 0 0; color: var(--adm-muted); font-size: 0.9rem; }

        .writing-page .content-card { background: var(--adm-surface); border: 1px solid var(--adm-line); border-radius: var(--adm-radius); overflow: hidden; box-shadow: var(--shadow-xs); }
        .writing-page .card-header-clean { padding: 1.15rem 1.35rem; border-bottom: 1px solid var(--adm-line-soft); display: flex; justify-content: space-between; align-items: center; gap: 1rem; }
        .writing-page .card-header-clean h5 { font-family: var(--font-display); font-weight: 700; font-size: 1.02rem !important; color: var(--adm-ink); margin: 0; }

        .writing-page .adm-tabs { display: flex; flex-wrap: wrap; gap: 0.35rem; margin-bottom: 0.85rem; }
        .writing-page .adm-tab { display: inline-flex; align-items: center; padding: 0.4rem 0.7rem; border: 1px solid var(--adm-line); border-radius: 8px; font-size: 0.76rem; font-weight: 600; color: var(--adm-ink-2); text-decoration: none; background: var(--adm-surface); white-space: nowrap; }
        .writing-page .adm-tab:hover { background: var(--gray-50); color: var(--adm-ink); }
        .writing-page .adm-tab.active { background: var(--adm-accent); border-color: var(--adm-accent); color: var(--adm-on-accent); }

        .writing-page .prompt-card { border: 1px solid var(--adm-line); background: var(--adm-surface); border-radius: 14px; padding: 1.15rem 1.25rem; margin-bottom: 0.75rem; transition: box-shadow 0.15s var(--ease-out), border-color 0.15s var(--ease-out); }
        .writing-page .prompt-card:hover { box-shadow: var(--shadow-sm); border-color: var(--gray-300); }
        .writing-page .prompt-card p { color: var(--adm-ink-2) !important; }

        .writing-page .task-badge { display: inline-flex; align-items: center; padding: 0.22rem 0.55rem; border-radius: 6px; font-size: 0.72rem; font-weight: 700; }
        .writing-page .task-1 { background: var(--adm-task-1-bg); color: var(--adm-task-1-ink); }
        .writing-page .task-2 { background: var(--adm-task-2-bg); color: var(--adm-task-2-ink); }

        .writing-page .btn-ielts-primary { background: var(--adm-accent); border: 1px solid var(--adm-accent); color: var(--adm-on-accent); border-radius: 10px; font-weight: 600; font-size: 0.84rem; padding: 0.55rem 1rem; display: inline-flex; align-items: center; gap: 0.45rem; text-decoration: none; }
        .writing-page .btn-ielts-primary:hover { background: var(--adm-accent-hover); border-color: var(--adm-accent-hover); color: var(--adm-on-accent); }
        .writing-page .btn-ielts-ghost { background: var(--adm-surface); border: 1px solid var(--adm-line); color: var(--adm-ink-2) !important; border-radius: 10px; font-weight: 600; font-size: 0.84rem; padding: 0.55rem 1rem; display: inline-flex; align-items: center; gap: 0.45rem; text-decoration: none; }
        .writing-page .btn-ielts-ghost:hover { background: var(--gray-100); color: var(--adm-ink) !important; }
        .writing-page .btn:focus-visible, .writing-page .btn-ielts-primary:focus-visible, .writing-page .btn-ielts-ghost:focus-visible, .writing-page a:focus-visible { outline: 2px solid var(--adm-accent); outline-offset: 2px; }

        .writing-page .form-control,
        .writing-page .form-select { border-radius: 10px; border: 1px solid var(--adm-line); color: var(--adm-ink); font-size: 0.88rem; padding: 0.55rem 0.75rem; }
        .writing-page .form-control:focus,
        .writing-page .form-select:focus { border-color: var(--adm-accent); box-shadow: 0 0 0 3px var(--ielts-primary-subtle); }
        .writing-page .form-label { color: var(--adm-ink-2); }
        .writing-page .btn-light { background: var(--gray-100); border-color: var(--adm-line); color: var(--adm-ink-2); border-radius: 10px; font-weight: 600; }
        .writing-page .btn-light:hover { background: var(--gray-200); color: var(--adm-ink); }
        .writing-page .btn-success { background: var(--adm-accent); border-color: var(--adm-accent); color: var(--adm-on-accent); border-radius: 10px; }
        .writing-page .btn-success:hover { background: var(--adm-accent-hover); border-color: var(--adm-accent-hover); color: var(--adm-on-accent); }

        /* modals live outside .main-content but inside body.writing-page */
        .writing-page .modal-content { border-radius: var(--adm-radius); border: 0; box-shadow: var(--shadow-xl); }
        .writing-page .modal-header { border-bottom: 1px solid var(--adm-line-soft); padding: 1.15rem 1.35rem; }
        .writing-page .modal-footer { border-top: 1px solid var(--adm-line-soft); padding: 1rem 1.35rem; }
        .writing-page .modal-title { font-family: var(--font-display); font-weight: 700; font-size: 1.05rem; color: var(--adm-ink); }
        .writing-page .modal-body { padding: 1.35rem; }

        @media (max-width: 640px) {
            .writing-page .content-card .card-header-clean { padding: 1rem; }
            .writing-page .prompt-card { padding: 1rem; }
            .writing-page .adm-head { align-items: flex-start; }
        }
        @media (prefers-reduced-motion: reduce) {
            .writing-page .prompt-card, .writing-page .btn { transition: none; }
        }

        .writing-page .adm-tab-count { margin-left: 0.35rem; font-size: 0.68rem; font-weight: 700; opacity: 0.75; font-variant-numeric: tabular-nums; }
        .writing-page .write-stats { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 0.75rem; margin-bottom: 1rem; }
        .writing-page .write-stat { background: var(--adm-surface); border: 1px solid var(--adm-line); border-radius: 12px; padding: 0.85rem 1rem; min-width: 0; }
        .writing-page .write-stat-label { margin: 0 0 0.1rem; font-size: 0.66rem; font-weight: 700; letter-spacing: 0.09em; text-transform: uppercase; color: var(--adm-faint); }
        .writing-page .write-stat-value { margin: 0; font-family: var(--font-display); font-weight: 800; font-size: 1.5rem; line-height: 1.1; color: var(--adm-ink); font-variant-numeric: tabular-nums; }
        .writing-page .write-stat.is-t1 .write-stat-value { color: var(--adm-task-1-ink); }
        .writing-page .write-stat.is-t2 .write-stat-value { color: var(--adm-task-2-ink); }
        .writing-page .prompt-card { padding: 1.1rem 1.25rem; }
        .writing-page .prompt-head { display: flex; align-items: flex-start; justify-content: space-between; gap: 0.75rem; margin-bottom: 0.55rem; }
        .writing-page .prompt-tags { display: flex; flex-wrap: wrap; align-items: center; gap: 0.35rem; min-width: 0; }
        .writing-page .prompt-meta { display: inline-flex; align-items: center; padding: 0.2rem 0.5rem; border-radius: 6px; background: var(--gray-100); color: var(--adm-ink-2); font-size: 0.7rem; font-weight: 600; white-space: nowrap; }
        .writing-page .prompt-actions { display: flex; align-items: center; gap: 0.35rem; flex: 0 0 auto; }
        .writing-page .prompt-id { font-size: 0.7rem; font-weight: 600; color: var(--adm-faint); font-variant-numeric: tabular-nums; }
        .writing-page .icon-btn { width: 30px; height: 30px; display: inline-flex; align-items: center; justify-content: center; border-radius: 8px; border: 1px solid transparent; background: var(--gray-100); color: var(--adm-muted); font-size: 0.78rem; }
        .writing-page .icon-btn:hover { background: var(--gray-200); color: var(--adm-ink); }
        .writing-page .icon-btn.danger:hover { background: var(--adm-danger-bg); color: var(--adm-danger-ink); }
        .writing-page .icon-btn:focus-visible { outline: 2px solid var(--adm-accent); outline-offset: 2px; }
        .writing-page .prompt-text { font-size: 0.88rem; color: var(--adm-ink-2); margin: 0 0 0.55rem; white-space: pre-line; line-height: 1.55; }
        .writing-page .prompt-image { display: flex; align-items: flex-end; gap: 0.75rem; flex-wrap: wrap; margin-top: 0.5rem; }
        .writing-page .prompt-image img { max-width: 220px; max-height: 140px; border: 1px solid var(--adm-line); border-radius: 10px; object-fit: contain; background: var(--gray-50); }
        .writing-page .prompt-link-danger { border: none; background: none; padding: 0; color: var(--adm-danger-ink); font-size: 0.75rem; font-weight: 600; display: inline-flex; align-items: center; gap: 0.3rem; }
        .writing-page .prompt-link-danger:hover { text-decoration: underline; }
        .writing-page .write-empty { padding: 2.5rem 1rem; text-align: center; color: var(--adm-faint); }
        .writing-page .write-empty i { display: block; font-size: 1.5rem; opacity: 0.35; margin-bottom: 0.6rem; }
        .writing-page .write-empty p { margin: 0; font-size: 0.86rem; }
        @media (max-width: 480px) {
            .writing-page .write-stat { padding: 0.7rem 0.8rem; }
            .writing-page .write-stat-value { font-size: 1.25rem; }
            .writing-page .prompt-head { flex-wrap: wrap; }
        }
    </style>
</head>
<body class="writing-page">
    <div class="container-fluid p-0">
        <div class="row g-0">
            <?php include 'sidebar.php'; ?>
            <div class="col-md-10 offset-md-2 main-content writing-admin">
                <div class="adm-head">
                    <div>
                        <p class="adm-eyebrow">Content management &middot; Writing</p>
                        <h1 class="adm-title">Writing</h1>
                        <p class="adm-sub">IELTS Academic Writing &mdash; Task 1 &amp; Task 2 prompts</p>
                    </div>
                    <div class="d-flex gap-2">
                        <button class="btn-ielts-ghost" data-bs-toggle="modal" data-bs-target="#aiWritingModal">
                            <i class="fas fa-robot"></i> AI Generate
                        </button>
                        <button class="btn-ielts-primary" data-bs-toggle="modal" data-bs-target="#addModal">
                            <i class="fas fa-plus"></i> Add Prompt
                        </button>
                    </div>
                </div>

                <?php if ($message): ?>
                    <div class="ielts-alert <?php echo $message_type; ?> mb-3">
                        <i class="fas fa-<?php echo $message_type === 'success' ? 'check-circle' : 'exclamation-circle'; ?>"></i>
                        <?php echo htmlspecialchars($message); ?>
                    </div>
                <?php endif; ?>

                <!-- Filter -->
                <nav class="adm-tabs" aria-label="Filter prompts by task">
                    <a href="manage_writing.php" class="adm-tab <?php echo empty($filter_task) ? 'active' : ''; ?>">All <span class="adm-tab-count"><?php echo (int)$task_counts['total']; ?></span></a>
                    <a href="manage_writing.php?task=1" class="adm-tab <?php echo $filter_task === '1' ? 'active' : ''; ?>">Task 1 <span class="adm-tab-count"><?php echo (int)$task_counts['1']; ?></span></a>
                    <a href="manage_writing.php?task=2" class="adm-tab <?php echo $filter_task === '2' ? 'active' : ''; ?>">Task 2 <span class="adm-tab-count"><?php echo (int)$task_counts['2']; ?></span></a>
                </nav>

                <div class="write-stats" aria-label="Writing prompt summary">
                    <div class="write-stat">
                        <p class="write-stat-label">All prompts</p>
                        <p class="write-stat-value"><?php echo (int)$task_counts['total']; ?></p>
                    </div>
                    <div class="write-stat is-t1">
                        <p class="write-stat-label">Task 1</p>
                        <p class="write-stat-value"><?php echo (int)$task_counts['1']; ?></p>
                    </div>
                    <div class="write-stat is-t2">
                        <p class="write-stat-label">Task 2</p>
                        <p class="write-stat-value"><?php echo (int)$task_counts['2']; ?></p>
                    </div>
                </div>

                <!-- Prompts list -->
                <div class="content-card">
                    <div class="card-header-clean">
                        <h5 style="font-weight:700;font-size:0.95rem;margin:0;">Writing Prompts</h5>
                        <span style="font-size:0.82rem;color:var(--gray-500);"><?php echo $prompts ? $prompts->num_rows : 0; ?> total</span>
                    </div>
                    <div style="padding:1rem 1.5rem;">
                        <?php if ($prompts && $prompts->num_rows > 0): ?>
                            <?php while ($p = $prompts->fetch_assoc()): ?>
                                <?php
                                $is_task1 = ($p['task_number'] == 1);
                                $test_type_label = '';
                                if (!empty($has_test_type) && !empty($p['test_type'])) {
                                    $test_type_label = ($p['test_type'] === 'general') ? 'General Training' : 'Academic';
                                }
                                ?>
                                <article class="prompt-card">
                                    <div class="prompt-head">
                                        <div class="prompt-tags">
                                            <span class="task-badge <?php echo $is_task1 ? 'task-1' : 'task-2'; ?>">
                                                Task <?php echo (int)$p['task_number']; ?> &middot; <?php echo (int)$p['min_words']; ?>+ words
                                            </span>
                                            <span class="prompt-meta"><?php echo htmlspecialchars(ucfirst($p['difficulty'])); ?></span>
                                            <?php if ($test_type_label !== ''): ?>
                                            <span class="prompt-meta"><?php echo htmlspecialchars($test_type_label); ?></span>
                                            <?php endif; ?>
                                            <?php if (!empty($p['topic_category'])): ?>
                                            <span class="prompt-meta"><?php echo htmlspecialchars($p['topic_category']); ?></span>
                                            <?php endif; ?>
                                        </div>
                                        <div class="prompt-actions">
                                            <span class="prompt-id">#<?php echo (int)$p['id']; ?></span>
                                            <form method="POST" onsubmit="return confirm('Archive this prompt?')">
                                                <?php echo csrf_field(); ?>
                                                <input type="hidden" name="action" value="delete">
                                                <input type="hidden" name="id" value="<?php echo (int)$p['id']; ?>">
                                                <button type="submit" class="icon-btn danger" title="Archive prompt" aria-label="Archive prompt"><i class="fas fa-trash-alt"></i></button>
                                            </form>
                                        </div>
                                    </div>
                                    <p class="prompt-text"><?php echo htmlspecialchars(substr($p['prompt_text'], 0, 360)); ?><?php echo strlen($p['prompt_text']) > 360 ? '…' : ''; ?></p>
                                    <?php if ($has_image_url && !empty($p['image_url'])): ?>
                                        <div class="prompt-image">
                                            <a href="../<?php echo htmlspecialchars($p['image_url']); ?>" target="_blank" rel="noopener">
                                                <img src="../<?php echo htmlspecialchars($p['image_url']); ?>" alt="Task 1 image">
                                            </a>
                                            <form method="POST" onsubmit="return confirm('Remove this image?')">
                                                <?php echo csrf_field(); ?>
                                                <input type="hidden" name="action" value="remove_image">
                                                <input type="hidden" name="id" value="<?php echo (int)$p['id']; ?>">
                                                <button type="submit" class="prompt-link-danger"><i class="fas fa-image-slash"></i> Remove image</button>
                                            </form>
                                        </div>
                                    <?php endif; ?>
                                </article>
                            <?php endwhile; ?>
                        <?php else: ?>
                            <div class="write-empty">
                                <i class="fas fa-pen-nib" aria-hidden="true"></i>
                                <p>No writing prompts found. Add one to get started.</p>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Add Modal -->
    <div class="modal fade" id="addModal" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div class="modal-content" style="border-radius:var(--radius-xl);border:none;">
                <div class="modal-header" style="border-bottom:1px solid var(--border-light);padding:1.25rem 1.5rem;">
                    <h5 class="modal-title fw-bold">Add Writing Prompt</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <form method="POST" enctype="multipart/form-data">
                    <?php echo csrf_field(); ?>
                    <input type="hidden" name="action" value="add">
                    <div class="modal-body" style="padding:1.5rem;">
                        <div class="row g-3">
                            <div class="col-md-3">
                                <label class="form-label fw-bold" style="font-size:0.85rem;">Task Number</label>
                                <select name="task_number" class="form-select" required>
                                    <option value="1">Task 1 — Data Description (150+ words)</option>
                                    <option value="2">Task 2 — Essay (250+ words)</option>
                                </select>
                            </div>
                            <div class="col-md-3">
                                <label class="form-label fw-bold" style="font-size:0.85rem;">Topic Category</label>
                                <input type="text" name="topic_category" class="form-control" placeholder="e.g. Education, Technology">
                            </div>
                            <div class="col-md-3">
                                <label class="form-label fw-bold" style="font-size:0.85rem;">Difficulty</label>
                                <select name="difficulty" class="form-select">
                                    <option value="easy">Easy</option>
                                    <option value="medium" selected>Medium</option>
                                    <option value="hard">Hard</option>
                                </select>
                            </div>
                            <?php if ($has_test_type): ?>
                            <div class="col-md-3">
                                <label class="form-label fw-bold" style="font-size:0.85rem;">Test Type</label>
                                <select name="test_type" class="form-select">
                                    <option value="academic" selected>Academic</option>
                                    <option value="general">General Training</option>
                                </select>
                            </div>
                            <?php endif; ?>
                            <div class="col-12">
                                <label class="form-label fw-bold" style="font-size:0.85rem;">Prompt Text</label>
                                <textarea name="prompt_text" class="form-control" rows="5" required placeholder="Enter the writing prompt..."></textarea>
                            </div>
                            <?php if ($has_image_url): ?>
                            <div class="col-12">
                                <label class="form-label fw-bold" style="font-size:0.85rem;">Task 1 Image <small class="text-muted">(optional, PNG/JPG/JPEG/WEBP/GIF, max 5MB)</small></label>
                                <input type="file" name="image_file" class="form-control" accept="image/png,image/jpeg,image/webp,image/gif">
                            </div>
                            <?php endif; ?>
                            <div class="col-12">
                                <label class="form-label fw-bold" style="font-size:0.85rem;">Model Answer (Band 9 sample)</label>
                                <textarea name="model_answer" class="form-control" rows="6" placeholder="Optional: provide a model answer for reference"></textarea>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer" style="border-top:1px solid var(--border-light);padding:1rem 1.5rem;">
                        <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn-ielts-primary">
                            <i class="fas fa-plus"></i> Add Prompt
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- AI Generate Modal -->
    <div class="modal fade" id="aiWritingModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content" style="border-radius:var(--radius-xl);border:none;">
                <div class="modal-header" style="border-bottom:1px solid var(--border-light);padding:1.25rem 1.5rem;">
                    <h5 class="modal-title fw-bold"><i class="fas fa-robot text-primary me-2"></i>AI Generate Writing Prompts</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body" style="padding:1.5rem;">
                    <form id="aiWritingForm">
                        <div class="mb-3">
                            <label class="form-label fw-bold" style="font-size:0.85rem;">Task Number</label>
                            <select name="task_number" class="form-select" required>
                                <option value="1">Task 1 — Data Description</option>
                                <option value="2">Task 2 — Essay</option>
                            </select>
                        </div>
                        <div class="mb-3">
                            <label class="form-label fw-bold" style="font-size:0.85rem;">Topic Category</label>
                            <input type="text" name="topic_category" class="form-control" placeholder="e.g. Education, Technology, Environment" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label fw-bold" style="font-size:0.85rem;">Additional Instructions (Optional)</label>
                            <textarea name="prompt" class="form-control" rows="2" placeholder="e.g. Include a difficult question about globalization..."></textarea>
                        </div>
                        <div class="mb-3">
                            <label class="form-label fw-bold" style="font-size:0.85rem;">Number of Prompts</label>
                            <input type="number" name="jumlah" class="form-control" min="1" max="5" value="1" required>
                        </div>
                    </form>
                    <div id="aiWritingResult" class="mt-3 d-none">
                        <hr>
                        <h6 class="fw-bold text-success mb-2"><i class="fas fa-check-circle me-1"></i> Generated Prompts</h6>
                        <div id="aiWritingContainer" class="d-flex flex-column gap-3"></div>
                    </div>
                </div>
                <div class="modal-footer" style="border-top:1px solid var(--border-light);padding:1rem 1.5rem;">
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Close</button>
                    <button type="button" class="btn-ielts-primary" id="btnGenerateAI" onclick="generateAIWriting()">
                        <i class="fas fa-magic"></i> Generate Now
                    </button>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        function generateAIWriting() {
            const form = document.getElementById('aiWritingForm');
            if(!form.checkValidity()) {
                form.reportValidity();
                return;
            }

            const btn = document.getElementById('btnGenerateAI');
            const originalHtml = btn.innerHTML;
            btn.innerHTML = '<i class="fas fa-spinner fa-spin me-1"></i> Generating...';
            btn.disabled = true;

            const formData = new FormData(form);

            fetch('ajax_generate_writing.php', {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    const resultContainer = document.getElementById('aiWritingResult');
                    const promptsContainer = document.getElementById('aiWritingContainer');
                    promptsContainer.innerHTML = '';
                    
                    data.prompts.forEach((prompt, index) => {
                        const taskNum = formData.get('task_number');
                        const diff = 'medium';
                        promptsContainer.innerHTML += `
                            <div class="card bg-light border">
                                <div class="card-body p-3">
                                    <form method="POST" action="manage_writing.php" class="mb-0">
                                        <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8'); ?>">
                                        <input type="hidden" name="action" value="add">
                                        <input type="hidden" name="task_number" value="${taskNum}">
                                        <input type="hidden" name="topic_category" value="${prompt.topic_category}">
                                        <input type="hidden" name="difficulty" value="${diff}">
                                        <div class="mb-2">
                                            <label class="form-label fw-bold mb-1" style="font-size:0.8rem;">Prompt Text</label>
                                            <textarea name="prompt_text" class="form-control" rows="4" required>${prompt.prompt_text}</textarea>
                                        </div>
                                        <div class="mb-2">
                                            <label class="form-label fw-bold mb-1" style="font-size:0.8rem;">Model Answer</label>
                                            <textarea name="model_answer" class="form-control" rows="4">${prompt.model_answer}</textarea>
                                        </div>
                                        <div class="text-end mt-2">
                                            <button type="submit" class="btn btn-sm btn-success"><i class="fas fa-save me-1"></i>Save Prompt</button>
                                        </div>
                                    </form>
                                </div>
                            </div>
                        `;
                    });
                    
                    resultContainer.classList.remove('d-none');
                } else {
                    alert('Error generating questions: ' + (data.error || 'Unknown error'));
                }
            })
            .catch(error => {
                console.error('Error:', error);
                alert('An error occurred during generation.');
            })
            .finally(() => {
                btn.innerHTML = originalHtml;
                btn.disabled = false;
            });
        }
    </script>
</body>
</html>
