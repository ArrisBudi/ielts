<?php
session_start();
require_once '../includes/config.php';
require_once 'includes/admin_config.php';
require_once '../includes/settings.php';
require_once '../includes/security.php';

// Admin only
if (!isset($_SESSION['user_id']) || !isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
    header("Location: ../login.php");
    exit();
}

$website_title = getWebsiteTitle();

function csTableExists($conn, $table)
{
    $stmt = $conn->prepare("SELECT COUNT(*) AS c FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?");
    if (!$stmt) {
        return false;
    }
    $stmt->bind_param("s", $table);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return ((int)($row['c'] ?? 0)) > 0;
}

function csColumnInfo($conn, $table, $column)
{
    $stmt = $conn->prepare("SELECT COLUMN_NAME, COLUMN_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?");
    if (!$stmt) {
        return null;
    }
    $stmt->bind_param("ss", $table, $column);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return $row ?: null;
}

function csBuildPlan($conn)
{
    $actions = [];
    $notes = [];

    if (!csTableExists($conn, 'content_sets')) {
        $actions[] = [
            'label' => 'Create table content_sets',
            'sql' => "CREATE TABLE IF NOT EXISTS `content_sets` (
                `id` INT AUTO_INCREMENT PRIMARY KEY,
                `code` VARCHAR(64) NULL,
                `name` VARCHAR(150) NOT NULL,
                `test_type` VARCHAR(20) NOT NULL DEFAULT 'academic',
                `period_key` VARCHAR(20) NULL,
                `status` ENUM('draft','active','archived') NOT NULL DEFAULT 'active',
                `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        ];
    } else {
        $notes[] = 'Table content_sets already exists.';
    }

    if (!csTableExists($conn, 'content_set_questions')) {
        $actions[] = [
            'label' => 'Create table content_set_questions',
            'sql' => "CREATE TABLE IF NOT EXISTS `content_set_questions` (
                `id` INT AUTO_INCREMENT PRIMARY KEY,
                `set_id` INT NOT NULL,
                `section` ENUM('listening','reading','writing','speaking') NOT NULL,
                `question_id` INT NOT NULL,
                `sequence_num` INT DEFAULT 1,
                INDEX `idx_csq_set_section` (`set_id`, `section`),
                INDEX `idx_csq_question` (`question_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        ];
    } else {
        $notes[] = 'Table content_set_questions already exists.';
    }

    if (!csTableExists($conn, 'package_content_schedule')) {
        $actions[] = [
            'label' => 'Create table package_content_schedule',
            'sql' => "CREATE TABLE IF NOT EXISTS `package_content_schedule` (
                `id` INT AUTO_INCREMENT PRIMARY KEY,
                `package_id` VARCHAR(64) NOT NULL,
                `set_id` INT NOT NULL,
                `period_start` DATE NOT NULL,
                `period_end` DATE NOT NULL,
                `priority` INT DEFAULT 0,
                `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
                INDEX `idx_pcs_package_period` (`package_id`, `period_start`, `period_end`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        ];
    } else {
        $notes[] = 'Table package_content_schedule already exists.';
    }

    if (csTableExists($conn, 'test_sessions')) {
        if (!csColumnInfo($conn, 'test_sessions', 'set_id')) {
            $actions[] = [
                'label' => 'Add column test_sessions.set_id (INT NULL)',
                'sql' => "ALTER TABLE `test_sessions` ADD COLUMN `set_id` INT NULL DEFAULT NULL AFTER `package_id`"
            ];
        } else {
            $notes[] = 'Column test_sessions.set_id already exists.';
        }
    } else {
        $notes[] = 'Table test_sessions not found; skipped set_id column.';
    }

    return [$actions, $notes];
}

$executionResults = null;
$planError = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'apply_content_set_schema') {
    if (!csrf_verify()) {
        $planError = 'Invalid security token. Please refresh the page and try again.';
    } else {
        [$plannedActions] = csBuildPlan($conn);
        $executionResults = [];
        try {
            foreach ($plannedActions as $action) {
                try {
                    $ok = $conn->query($action['sql']);
                    if ($ok) {
                        $executionResults[] = ['status' => 'success', 'label' => $action['label'], 'message' => 'Applied successfully.'];
                    } else {
                        $executionResults[] = ['status' => 'danger', 'label' => $action['label'], 'message' => 'Failed: ' . $conn->error];
                    }
                } catch (Throwable $e) {
                    $executionResults[] = ['status' => 'danger', 'label' => $action['label'], 'message' => 'Exception: ' . $e->getMessage()];
                }
            }
        } catch (Throwable $e) {
            $planError = 'Schema run failed: ' . $e->getMessage();
        }
    }
}

[$actions, $notes] = csBuildPlan($conn);
$actionCount = count($actions);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Apply Content Set Schema - <?php echo htmlspecialchars($website_title); ?></title>
    <?php if (function_exists('getFaviconHTML')) echo getFaviconHTML(); ?>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="../includes/ielts-theme.css" rel="stylesheet">
    <?php include __DIR__ . "/../includes/theme_loader.php"; ?>
    <style>
        .content-sets-page { background: var(--bg-body); font-family: var(--font-primary); }
        .content-sets-page .main-content { margin-left: 16.66667%; padding: 2rem 2.25rem 2.75rem; min-height: 100vh; }
        @media (max-width: 768px) { .content-sets-page .main-content { margin-left: 0; padding: 1rem; padding-top: 5rem; } }
        .content-sets-page .content-card { background: var(--bg-card); border: 1px solid var(--border-color); border-radius: var(--radius-lg); padding: 1.5rem; margin-bottom: 1.5rem; box-shadow: var(--shadow-xs); }
        .content-sets-page .adm-title { font-family: var(--font-display); font-weight: 800; letter-spacing: -0.02em; color: var(--gray-900); }
        .content-sets-page .sql-preview { font-size: 0.78rem; background: var(--gray-50); border: 1px solid var(--border-color); border-radius: 8px; padding: 0.5rem 0.75rem; color: var(--gray-700); white-space: pre-wrap; word-break: break-word; }
        .content-sets-page .btn { border-radius: 10px; font-weight: 600; font-size: 0.84rem; }
        .content-sets-page .btn-primary { background: var(--ielts-primary-strong); border-color: var(--ielts-primary-strong); }
    </style>
</head>
<body class="content-sets-page">
    <div class="container-fluid p-0">
        <div class="row g-0">
            <?php include 'sidebar.php'; ?>
            <div class="col-md-10 offset-md-2 main-content">
                <a href="manage_content_sets.php" class="text-secondary text-decoration-none small mb-2 d-inline-block">
                    <i class="fas fa-arrow-left me-1"></i> Back to Content Sets
                </a>
                <h1 class="adm-title fw-bold mb-1">Apply Content Set Schema</h1>
                <p class="text-muted mb-4">Admin-only, idempotent schema setup. No tables or columns are dropped.</p>

                <?php if ($planError): ?>
                    <div class="alert alert-danger rounded-3 border-0"><?php echo htmlspecialchars($planError); ?></div>
                <?php endif; ?>

                <?php if ($executionResults !== null): ?>
                    <div class="content-card">
                        <h5 class="fw-bold mb-3"><i class="fas fa-clipboard-check me-2 text-primary"></i>Execution Report</h5>
                        <?php if (empty($executionResults)): ?>
                            <div class="alert alert-info mb-0">No schema changes were needed.</div>
                        <?php else: ?>
                            <?php foreach ($executionResults as $r): ?>
                                <div class="alert alert-<?php echo htmlspecialchars($r['status']); ?> py-2 mb-2">
                                    <strong><?php echo htmlspecialchars($r['label']); ?></strong><br>
                                    <small><?php echo htmlspecialchars($r['message']); ?></small>
                                </div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>

                <div class="content-card">
                    <h5 class="fw-bold mb-3"><i class="fas fa-list-check me-2 text-primary"></i>Preview (<?php echo $actionCount; ?> change<?php echo $actionCount === 1 ? '' : 's'; ?>)</h5>
                    <?php if ($actionCount === 0): ?>
                        <div class="alert alert-success mb-0">
                            <i class="fas fa-check-circle me-2"></i>Content set schema is already up to date. Nothing to apply.
                        </div>
                    <?php else: ?>
                        <div class="table-responsive">
                            <table class="table align-middle">
                                <thead>
                                    <tr>
                                        <th style="width:45px;">#</th>
                                        <th>Change</th>
                                        <th>SQL</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($actions as $i => $action): ?>
                                        <tr>
                                            <td class="text-muted fw-bold"><?php echo $i + 1; ?></td>
                                            <td><?php echo htmlspecialchars($action['label']); ?></td>
                                            <td><div class="sql-preview"><?php echo htmlspecialchars($action['sql']); ?></div></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                        <form method="POST" class="mt-3" onsubmit="return confirm('Apply these content set schema changes now? Nothing will be dropped.');">
                            <?php echo csrf_field(); ?>
                            <input type="hidden" name="action" value="apply_content_set_schema">
                            <button type="submit" class="btn btn-primary rounded-pill px-4">
                                <i class="fas fa-play me-2"></i>Confirm &amp; Apply Changes
                            </button>
                        </form>
                    <?php endif; ?>

                    <?php if (!empty($notes)): ?>
                        <hr>
                        <h6 class="fw-bold text-muted">Notes / Skipped Items</h6>
                        <ul class="mb-0 small text-muted">
                            <?php foreach ($notes as $note): ?>
                                <li><?php echo htmlspecialchars($note); ?></li>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
