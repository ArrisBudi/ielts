<?php
session_start();
require_once '../includes/config.php';
require_once 'includes/admin_config.php';
require_once '../includes/settings.php';
require_once '../includes/security.php';

if (!isset($_SESSION['user_id']) || !isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
    header("Location: ../login.php");
    exit();
}

$website_title = getWebsiteTitle();

function suppSchemaTableExists($conn, $table)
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

function suppSchemaDefinitions()
{
    $engine = "ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";
    return [
        'supp_vocabulary' => "CREATE TABLE IF NOT EXISTS `supp_vocabulary` (
            `id` INT NOT NULL,
            `word` VARCHAR(255) NULL,
            `ipa` VARCHAR(255) NULL,
            `pos` VARCHAR(64) NULL,
            `definition` TEXT NULL,
            `indonesian` TEXT NULL,
            `example` TEXT NULL,
            `topic` VARCHAR(100) NULL,
            `cefr_level` VARCHAR(16) NULL,
            `tested_in` TEXT NULL,
            `frequency` VARCHAR(32) NULL,
            `word_family` TEXT NULL,
            `collocations` TEXT NULL,
            PRIMARY KEY (`id`)
        ) $engine",
        'supp_grammar_topics' => "CREATE TABLE IF NOT EXISTS `supp_grammar_topics` (
            `id` INT NOT NULL,
            `topic_key` VARCHAR(128) NULL,
            `category` VARCHAR(100) NULL,
            `subcategory` VARCHAR(100) NULL,
            `name` VARCHAR(255) NULL,
            `description` TEXT NULL,
            `cefr_level` VARCHAR(16) NULL,
            `rule` TEXT NULL,
            `examples` TEXT NULL,
            `common_mistakes` TEXT NULL,
            `tested_in` TEXT NULL,
            `frequency` VARCHAR(32) NULL,
            `order_index` INT NULL,
            PRIMARY KEY (`id`)
        ) $engine",
        'supp_pronunciation' => "CREATE TABLE IF NOT EXISTS `supp_pronunciation` (
            `id` INT NOT NULL,
            `word` VARCHAR(255) NULL,
            `ipa` VARCHAR(255) NULL,
            `category` VARCHAR(100) NULL,
            `subcategory` VARCHAR(100) NULL,
            `difficulty` VARCHAR(32) NULL,
            `test_type` VARCHAR(32) NULL,
            `part_of_speech` VARCHAR(64) NULL,
            `example_sentence` TEXT NULL,
            `common_mistake` TEXT NULL,
            `tip` TEXT NULL,
            `audio_cached` VARCHAR(16) NULL,
            PRIMARY KEY (`id`)
        ) $engine",
        'supp_speaking_drills' => "CREATE TABLE IF NOT EXISTS `supp_speaking_drills` (
            `id` INT NOT NULL,
            `phrase` VARCHAR(255) NULL,
            `ipa` VARCHAR(255) NULL,
            `category` VARCHAR(100) NULL,
            `difficulty` VARCHAR(32) NULL,
            `test_type` VARCHAR(32) NULL,
            `target_rhythm` TEXT NULL,
            `common_mistake` TEXT NULL,
            `tip` TEXT NULL,
            `cefr_level` VARCHAR(16) NULL,
            `audio_cached` VARCHAR(16) NULL,
            PRIMARY KEY (`id`)
        ) $engine",
        'supp_lesson_topics' => "CREATE TABLE IF NOT EXISTS `supp_lesson_topics` (
            `id` INT NOT NULL,
            `topic_key` VARCHAR(128) NULL,
            `test_type` VARCHAR(64) NULL,
            `section` VARCHAR(64) NULL,
            `subcategory` VARCHAR(100) NULL,
            `name` VARCHAR(255) NULL,
            `description` TEXT NULL,
            `theory` TEXT NULL,
            `key_strategies` TEXT NULL,
            `common_mistakes` TEXT NULL,
            `example_prompt` TEXT NULL,
            `cefr_level` VARCHAR(16) NULL,
            `frequency` VARCHAR(32) NULL,
            `order_index` INT NULL,
            PRIMARY KEY (`id`)
        ) $engine",
        'supp_writing_templates' => "CREATE TABLE IF NOT EXISTS `supp_writing_templates` (
            `id` INT NOT NULL,
            `test_type` VARCHAR(64) NULL,
            `task_type` VARCHAR(32) NULL,
            `title` VARCHAR(255) NULL,
            `description` TEXT NULL,
            `cefr_level` VARCHAR(16) NULL,
            `structure` TEXT NULL,
            `example` TEXT NULL,
            `key_phrases` TEXT NULL,
            `common_mistakes` TEXT NULL,
            `estimated_words` VARCHAR(16) NULL,
            PRIMARY KEY (`id`)
        ) $engine",
        'supp_test_strategies' => "CREATE TABLE IF NOT EXISTS `supp_test_strategies` (
            `id` INT NOT NULL,
            `strategy_key` VARCHAR(128) NULL,
            `test_type` VARCHAR(64) NULL,
            `category` VARCHAR(100) NULL,
            `name` VARCHAR(255) NULL,
            `description` TEXT NULL,
            `framework` TEXT NULL,
            `key_actions` TEXT NULL,
            `examples` TEXT NULL,
            `cefr_level` VARCHAR(16) NULL,
            `order_index` INT NULL,
            PRIMARY KEY (`id`)
        ) $engine",
        'supp_video_lessons' => "CREATE TABLE IF NOT EXISTS `supp_video_lessons` (
            `id` INT NOT NULL,
            `title` VARCHAR(255) NULL,
            `youtube_id` VARCHAR(64) NULL,
            `description` TEXT NULL,
            `category` VARCHAR(100) NULL,
            `topic` VARCHAR(100) NULL,
            `test_type` VARCHAR(64) NULL,
            `difficulty` VARCHAR(32) NULL,
            `cefr_level` VARCHAR(16) NULL,
            `duration_seconds` INT NULL,
            `channel` VARCHAR(128) NULL,
            `key_vocabulary` TEXT NULL,
            `comprehension_questions` TEXT NULL,
            PRIMARY KEY (`id`)
        ) $engine",
        'supp_diagnostic_questions' => "CREATE TABLE IF NOT EXISTS `supp_diagnostic_questions` (
            `id` INT NOT NULL,
            `test_type` VARCHAR(64) NULL,
            `section` VARCHAR(64) NULL,
            `topic` VARCHAR(100) NULL,
            `question` TEXT NULL,
            `options` TEXT NULL,
            `correct_answer` VARCHAR(255) NULL,
            `explanation` TEXT NULL,
            `audio_text` TEXT NULL,
            `difficulty` VARCHAR(32) NULL,
            `is_active` VARCHAR(8) NULL,
            `source` VARCHAR(64) NULL,
            PRIMARY KEY (`id`)
        ) $engine",
        'supp_listening_passages' => "CREATE TABLE IF NOT EXISTS `supp_listening_passages` (
            `id` INT NOT NULL,
            `title` VARCHAR(255) NULL,
            `passage` TEXT NULL,
            `category` VARCHAR(100) NULL,
            `test_type` VARCHAR(64) NULL,
            `difficulty` VARCHAR(32) NULL,
            `cefr_level` VARCHAR(16) NULL,
            `duration_seconds` INT NULL,
            `voice` VARCHAR(64) NULL,
            `source` VARCHAR(64) NULL,
            `comprehension_questions` TEXT NULL,
            PRIMARY KEY (`id`)
        ) $engine",
        'supp_band_score_lookup' => "CREATE TABLE IF NOT EXISTS `supp_band_score_lookup` (
            `id` INT NOT NULL,
            `test_type` VARCHAR(64) NULL,
            `section` VARCHAR(64) NULL,
            `raw_min` INT NULL,
            `raw_max` INT NULL,
            `band` DECIMAL(2,1) NULL,
            PRIMARY KEY (`id`)
        ) $engine",
    ];
}

function suppSchemaBuildPlan($conn)
{
    $actions = [];
    $notes = [];
    foreach (suppSchemaDefinitions() as $table => $sql) {
        if (!suppSchemaTableExists($conn, $table)) {
            $actions[] = ['table' => $table, 'label' => 'Create table ' . $table, 'sql' => $sql];
        } else {
            $notes[] = 'Table ' . $table . ' already exists.';
        }
    }
    return [$actions, $notes];
}

$executionResults = null;
$planError = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'apply_supplementary_schema') {
    if (!csrf_verify()) {
        $planError = 'Invalid security token. Please refresh the page and try again.';
    } else {
        [$plannedActions] = suppSchemaBuildPlan($conn);
        $executionResults = [];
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
    }
}

[$actions, $notes] = suppSchemaBuildPlan($conn);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Apply Supplementary Schema - <?php echo htmlspecialchars($website_title); ?></title>
    <?php if (function_exists('getFaviconHTML')) echo getFaviconHTML(); ?>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <link href="../includes/ielts-theme.css" rel="stylesheet">
    <?php include __DIR__ . "/../includes/theme_loader.php"; ?>
</head>
<body class="bg-light">
<div class="container py-4">
    <h1 class="fw-bold mb-1">Apply Supplementary Schema</h1>
    <p class="text-muted">Admin-only, idempotent schema setup. No tables are dropped.</p>

    <?php if ($planError): ?>
        <div class="alert alert-danger"><?php echo htmlspecialchars($planError); ?></div>
    <?php endif; ?>

    <?php if ($executionResults !== null): ?>
        <div class="card mb-4">
            <div class="card-body">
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
        </div>
    <?php endif; ?>

    <div class="card mb-4">
        <div class="card-body">
            <h5 class="fw-bold mb-3">Preview</h5>
            <?php if (empty($actions)): ?>
                <div class="alert alert-success mb-0">All 11 supplementary tables already exist. Nothing to apply.</div>
            <?php else: ?>
                <p class="mb-2"><?php echo count($actions); ?> table(s) will be created:</p>
                <ul class="list-group mb-3">
                    <?php foreach ($actions as $a): ?>
                        <li class="list-group-item"><code><?php echo htmlspecialchars($a['table']); ?></code></li>
                    <?php endforeach; ?>
                </ul>
                <form method="post" onsubmit="return confirm('Create the listed supplementary tables?');">
                    <?php echo csrf_field(); ?>
                    <input type="hidden" name="action" value="apply_supplementary_schema">
                    <button type="submit" class="btn btn-primary"><i class="fas fa-play me-1"></i> Apply Schema</button>
                </form>
            <?php endif; ?>
            <?php if (!empty($notes)): ?>
                <hr>
                <small class="text-muted"><?php echo htmlspecialchars(implode(' ', $notes)); ?></small>
            <?php endif; ?>
        </div>
    </div>

    <a href="index.php" class="text-decoration-none">&larr; Back to Admin</a>
</div>
</body>
</html>
