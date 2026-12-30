<?php
session_start();
require_once '../includes/config.php';
require_once '../includes/settings.php';

// Admin only
if (!isset($_SESSION['user_id']) || !isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
    header("Location: login.php");
    exit();
}

$website_title = function_exists('getWebsiteTitle') ? getWebsiteTitle() : 'IELTS Admin';

function sfTableExists($conn, $table)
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

function sfColumnInfo($conn, $table, $column)
{
    $stmt = $conn->prepare("SELECT COLUMN_NAME, DATA_TYPE, COLUMN_TYPE, IS_NULLABLE, COLLATION_NAME, CHARACTER_SET_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?");
    if (!$stmt) {
        return null;
    }
    $stmt->bind_param("ss", $table, $column);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return $row ?: null;
}

function sfIndexExists($conn, $table, $columns)
{
    $escTable = $conn->real_escape_string($table);
    $res = $conn->query("SHOW INDEX FROM `{$escTable}`");
    if (!$res) {
        return false;
    }
    $indexes = [];
    while ($row = $res->fetch_assoc()) {
        $name = $row['Key_name'];
        $seq = (int)$row['Seq_in_index'];
        if (!isset($indexes[$name])) {
            $indexes[$name] = [];
        }
        $indexes[$name][$seq] = strtolower($row['Column_name']);
    }

    $wanted = array_map('strtolower', $columns);
    foreach ($indexes as $cols) {
        ksort($cols);
        if (array_values($cols) === $wanted) {
            return true;
        }
    }
    return false;
}

function sfBuildPlan($conn)
{
    $actions = [];
    $notes = [];

    // 1. test_results columns
    if (sfTableExists($conn, 'test_results')) {
        $testResultColumns = [
            'listening_correct' => 'INT NOT NULL DEFAULT 0',
            'structure_correct' => 'INT NOT NULL DEFAULT 0',
            'reading_correct' => 'INT NOT NULL DEFAULT 0',
            'duration_seconds' => 'INT NOT NULL DEFAULT 0',
            'listening_band' => 'DECIMAL(2,1) DEFAULT NULL',
            'reading_band' => 'DECIMAL(2,1) DEFAULT NULL',
            'writing_band' => 'DECIMAL(2,1) DEFAULT NULL',
            'speaking_band' => 'DECIMAL(2,1) DEFAULT NULL',
            'overall_band' => 'DECIMAL(2,1) DEFAULT NULL'
        ];
        foreach ($testResultColumns as $col => $definition) {
            if (!sfColumnInfo($conn, 'test_results', $col)) {
                $actions[] = [
                    'label' => "Add column test_results.{$col}",
                    'sql' => "ALTER TABLE `test_results` ADD COLUMN `{$col}` {$definition}"
                ];
            }
        }
    } else {
        $notes[] = "Table test_results not found; skipped column additions.";
    }

    // 2. jawaban_user fixes
    if (sfTableExists($conn, 'jawaban_user')) {
        $jawabanInfo = sfColumnInfo($conn, 'jawaban_user', 'jawaban');
        if (!$jawabanInfo) {
            $actions[] = [
                'label' => "Add column jawaban_user.jawaban (MEDIUMTEXT)",
                'sql' => "ALTER TABLE `jawaban_user` ADD COLUMN `jawaban` MEDIUMTEXT NULL"
            ];
        } elseif (!in_array(strtolower($jawabanInfo['DATA_TYPE']), ['text', 'mediumtext', 'longtext'], true)) {
            $actions[] = [
                'label' => "Widen jawaban_user.jawaban from {$jawabanInfo['COLUMN_TYPE']} to MEDIUMTEXT",
                'sql' => "ALTER TABLE `jawaban_user` MODIFY COLUMN `jawaban` MEDIUMTEXT NULL"
            ];
        }

        if (!sfColumnInfo($conn, 'jawaban_user', 'answered_at')) {
            $actions[] = [
                'label' => "Add column jawaban_user.answered_at (DATETIME NULL)",
                'sql' => "ALTER TABLE `jawaban_user` ADD COLUMN `answered_at` DATETIME NULL DEFAULT NULL"
            ];
        }
    } else {
        $notes[] = "Table jawaban_user not found; skipped jawaban fixes.";
    }

    // 3. test_package_questions section enum cleanup
    if (sfTableExists($conn, 'test_package_questions')) {
        $sectionInfo = sfColumnInfo($conn, 'test_package_questions', 'section');
        $sectionType = $sectionInfo['COLUMN_TYPE'] ?? '';
        if (stripos($sectionType, "'structure'") !== false) {
            $countRes = $conn->query("SELECT COUNT(*) AS c FROM test_package_questions WHERE section = 'structure'");
            $structureCount = 0;
            if ($countRes && ($cr = $countRes->fetch_assoc())) {
                $structureCount = (int)($cr['c'] ?? 0);
            }
            if ($structureCount > 0) {
                $actions[] = [
                    'label' => "Delete {$structureCount} test_package_questions rows with section='structure'",
                    'sql' => "DELETE FROM `test_package_questions` WHERE `section` = 'structure'"
                ];
            } else {
                $notes[] = "No test_package_questions rows with section='structure' to delete.";
            }
            $actions[] = [
                'label' => "Alter test_package_questions.section ENUM to listening/reading/writing/speaking",
                'sql' => "ALTER TABLE `test_package_questions` MODIFY COLUMN `section` ENUM('listening','reading','writing','speaking') NOT NULL"
            ];
        } else {
            $notes[] = "test_package_questions.section already uses IELTS-only values.";
        }
    } else {
        $notes[] = "Table test_package_questions not found; skipped section enum cleanup.";
    }

    // 4. contact_messages table
    if (!sfTableExists($conn, 'contact_messages')) {
        $actions[] = [
            'label' => "Create table contact_messages",
            'sql' => "CREATE TABLE IF NOT EXISTS `contact_messages` (
                `id` INT AUTO_INCREMENT PRIMARY KEY,
                `name` VARCHAR(255) NOT NULL,
                `email` VARCHAR(255) NOT NULL,
                `subject` VARCHAR(255) NOT NULL,
                `message` TEXT NOT NULL,
                `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        ];
    } else {
        $notes[] = "Table contact_messages already exists.";
    }

    // 5. ielts_writing_responses table
    if (!sfTableExists($conn, 'ielts_writing_responses')) {
        $writingFk = sfTableExists($conn, 'ielts_writing_prompts')
            ? ",\n                FOREIGN KEY (`prompt_id`) REFERENCES `ielts_writing_prompts`(`id`)"
            : "";
        $actions[] = [
            'label' => "Create table ielts_writing_responses",
            'sql' => "CREATE TABLE IF NOT EXISTS `ielts_writing_responses` (
                `id` INT AUTO_INCREMENT PRIMARY KEY,
                `user_id` INT NOT NULL,
                `test_session` VARCHAR(100) NOT NULL,
                `prompt_id` INT NOT NULL,
                `task_number` TINYINT NOT NULL,
                `response_text` TEXT NOT NULL,
                `word_count` INT DEFAULT 0,
                `band_score` DECIMAL(2,1) DEFAULT NULL,
                `task_achievement` DECIMAL(2,1) DEFAULT NULL,
                `coherence_cohesion` DECIMAL(2,1) DEFAULT NULL,
                `lexical_resource` DECIMAL(2,1) DEFAULT NULL,
                `grammatical_range` DECIMAL(2,1) DEFAULT NULL,
                `ai_feedback` TEXT,
                `submitted_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
                INDEX `idx_user` (`user_id`),
                INDEX `idx_session` (`test_session`){$writingFk}
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        ];
    } else {
        $notes[] = "Table ielts_writing_responses already exists.";
    }

    // 6. ielts_speaking_responses table
    if (!sfTableExists($conn, 'ielts_speaking_responses')) {
        $speakingFk = sfTableExists($conn, 'ielts_speaking_prompts')
            ? ",\n                FOREIGN KEY (`prompt_id`) REFERENCES `ielts_speaking_prompts`(`id`)"
            : "";
        $actions[] = [
            'label' => "Create table ielts_speaking_responses",
            'sql' => "CREATE TABLE IF NOT EXISTS `ielts_speaking_responses` (
                `id` INT AUTO_INCREMENT PRIMARY KEY,
                `user_id` INT NOT NULL,
                `test_session` VARCHAR(100) NOT NULL,
                `prompt_id` INT NOT NULL,
                `part_number` TINYINT NOT NULL,
                `response_text` TEXT,
                `audio_path` VARCHAR(255) NULL,
                `band_score` DECIMAL(2,1) DEFAULT NULL,
                `fluency_coherence` DECIMAL(2,1) DEFAULT NULL,
                `lexical_resource` DECIMAL(2,1) DEFAULT NULL,
                `grammatical_range` DECIMAL(2,1) DEFAULT NULL,
                `pronunciation` DECIMAL(2,1) DEFAULT NULL,
                `ai_feedback` TEXT,
                `submitted_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
                INDEX `idx_user` (`user_id`),
                INDEX `idx_session` (`test_session`){$speakingFk}
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        ];
    } else {
        $notes[] = "Table ielts_speaking_responses already exists.";
        if (!sfColumnInfo($conn, 'ielts_speaking_responses', 'audio_path')) {
            $actions[] = [
                'label' => "Add column ielts_speaking_responses.audio_path (VARCHAR(255) NULL)",
                'sql' => "ALTER TABLE `ielts_speaking_responses` ADD COLUMN `audio_path` VARCHAR(255) NULL"
            ];
        } else {
            $notes[] = "Column ielts_speaking_responses.audio_path already exists.";
        }
    }

    // 7. Writing/speaking prompt optional columns
    $promptColumnSpecs = [
        ['table' => 'ielts_writing_prompts', 'column' => 'image_url', 'definition' => 'VARCHAR(255) NULL'],
        ['table' => 'ielts_writing_prompts', 'column' => 'test_type', 'definition' => 'VARCHAR(20) NULL'],
        ['table' => 'ielts_speaking_prompts', 'column' => 'test_type', 'definition' => 'VARCHAR(20) NULL'],
    ];
    foreach ($promptColumnSpecs as $spec) {
        $table = $spec['table'];
        $column = $spec['column'];
        if (!sfTableExists($conn, $table)) {
            $notes[] = "Table {$table} not found; skipped column {$column}.";
            continue;
        }
        if (sfColumnInfo($conn, $table, $column)) {
            $notes[] = "Column {$table}.{$column} already exists.";
            continue;
        }
        $actions[] = [
            'label' => "Add column {$table}.{$column} ({$spec['definition']})",
            'sql' => "ALTER TABLE `{$table}` ADD COLUMN `{$column}` {$spec['definition']}"
        ];
    }

    // 8. Unify test_session collation to utf8mb4_unicode_ci where different
    $collationTables = ['test_sessions', 'test_questions', 'jawaban_user', 'test_results', 'test_transactions'];
    $stringDataTypes = ['varchar', 'char', 'tinytext', 'text', 'mediumtext', 'longtext'];
    foreach ($collationTables as $table) {
        if (!sfTableExists($conn, $table)) {
            $notes[] = "Table {$table} not found; skipped collation check.";
            continue;
        }
        $colInfo = sfColumnInfo($conn, $table, 'test_session');
        if (!$colInfo) {
            $notes[] = "Column {$table}.test_session not found; skipped collation check.";
            continue;
        }
        $currentCollation = $colInfo['COLLATION_NAME'] ?? null;
        if ($currentCollation === 'utf8mb4_unicode_ci') {
            $notes[] = "Column {$table}.test_session already uses utf8mb4_unicode_ci.";
            continue;
        }
        $dataType = strtolower((string)($colInfo['DATA_TYPE'] ?? ''));
        if ($currentCollation === null || !in_array($dataType, $stringDataTypes, true)) {
            $notes[] = "Column {$table}.test_session is not a collatable string column; skipped collation change.";
            continue;
        }
        $columnType = (string)$colInfo['COLUMN_TYPE'];
        if (!preg_match('/^[A-Za-z]+(?:\([0-9,]+\))?/', $columnType)) {
            $notes[] = "Column {$table}.test_session has unexpected type metadata; skipped collation change.";
            continue;
        }
        $actions[] = [
            'label' => "Unify collation {$table}.test_session ({$currentCollation} -> utf8mb4_unicode_ci)",
            'sql' => "ALTER TABLE `{$table}` MODIFY COLUMN `test_session` {$columnType} COLLATE utf8mb4_unicode_ci"
        ];
    }

    // 9. Composite indexes
    $indexSpecs = [
        ['table' => 'test_results', 'name' => 'idx_tr_user_completed', 'columns' => ['id_user', 'completed_at']],
        ['table' => 'test_questions', 'name' => 'idx_tq_session_section_order', 'columns' => ['test_session', 'section', 'question_order']],
        ['table' => 'jawaban_user', 'name' => 'idx_ju_session_section_soal', 'columns' => ['test_session', 'section', 'id_soal']],
        ['table' => 'test_sessions', 'name' => 'idx_ts_user_status_package', 'columns' => ['user_id', 'status', 'package_id']],
        ['table' => 'payments', 'name' => 'idx_pay_user_package_status', 'columns' => ['user_id', 'package_id', 'status']]
    ];

    foreach ($indexSpecs as $spec) {
        $table = $spec['table'];
        if (!sfTableExists($conn, $table)) {
            $notes[] = "Table {$table} not found; skipped index {$spec['name']}.";
            continue;
        }
        $allColumnsExist = true;
        foreach ($spec['columns'] as $col) {
            if (!sfColumnInfo($conn, $table, $col)) {
                $allColumnsExist = false;
                $notes[] = "Column {$table}.{$col} missing; skipped index {$spec['name']}.";
            }
        }
        if (!$allColumnsExist) {
            continue;
        }
        if (sfIndexExists($conn, $table, $spec['columns'])) {
            $notes[] = "Composite index on {$table}(" . implode(', ', $spec['columns']) . ") already exists.";
            continue;
        }
        $colList = implode(', ', array_map(function ($c) {
            return "`{$c}`";
        }, $spec['columns']));
        $actions[] = [
            'label' => "Add index {$spec['name']} on {$table}(" . implode(', ', $spec['columns']) . ")",
            'sql' => "ALTER TABLE `{$table}` ADD INDEX `{$spec['name']}` ({$colList})"
        ];
    }

    return [$actions, $notes];
}

$executionResults = null;
$planError = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'apply_schema_fixes') {
    [$plannedActions, $plannedNotes] = sfBuildPlan($conn);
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
        $planError = 'Schema fix run failed: ' . $e->getMessage();
    }
}

[$actions, $notes] = sfBuildPlan($conn);
$actionCount = count($actions);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Apply IELTS Schema Fixes - <?php echo htmlspecialchars($website_title); ?></title>
    <?php if (function_exists('getFaviconHTML')) echo getFaviconHTML(); ?>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="../includes/tg-theme.css" rel="stylesheet">
    <?php include __DIR__ . "/../includes/theme_loader.php"; ?>
    <style>
        body { background-color: #f1f5f9; font-family: 'Inter', sans-serif; }
        .main-content { margin-left: 16.66667%; padding: 2rem; min-height: 100vh; }
        @media (max-width: 768px) { .main-content { margin-left: 0; padding: 1rem; padding-top: 5rem; } }
        .content-card { background: white; border-radius: 16px; border: 1px solid #e2e8f0; padding: 2rem; margin-bottom: 1.5rem; box-shadow: 0 1px 3px rgba(0,0,0,0.05); }
        .sql-preview { font-size: 0.78rem; background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 8px; padding: 0.5rem 0.75rem; color: #334155; white-space: pre-wrap; word-break: break-word; }
    </style>
</head>
<body>
    <div class="container-fluid p-0">
        <div class="row g-0">
            <?php include 'sidebar.php'; ?>
            <div class="col-md-10 offset-md-2 main-content">
                <div class="d-flex justify-content-between align-items-center mb-4">
                    <div>
                        <a href="index.php" class="text-secondary text-decoration-none small mb-2 d-inline-block">
                            <i class="fas fa-arrow-left me-1"></i> Back to Dashboard
                        </a>
                        <h1 class="fw-bold mb-1" style="color:#0f172a;">Apply IELTS Schema Fixes</h1>
                        <p class="text-muted mb-0">Admin-only, idempotent sync. No tables or columns are dropped.</p>
                    </div>
                </div>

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
                            <i class="fas fa-check-circle me-2"></i>Database schema is already up to date. Nothing to apply.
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
                        <form method="POST" class="mt-3" onsubmit="return confirm('Apply these schema changes now? Nothing will be dropped.');">
                            <input type="hidden" name="action" value="apply_schema_fixes">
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
