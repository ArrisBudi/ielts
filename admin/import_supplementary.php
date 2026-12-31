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

function suppImportMap()
{
    return [
        'vocabulary_banks.json' => [
            'table' => 'supp_vocabulary',
            'columns' => [
                'id' => 'int',
                'word' => 'str', 'ipa' => 'str', 'pos' => 'str', 'definition' => 'str',
                'indonesian' => 'str', 'example' => 'str', 'topic' => 'str',
                'cefr_level' => 'str', 'tested_in' => 'str', 'frequency' => 'str',
                'word_family' => 'str', 'collocations' => 'str',
            ],
        ],
        'grammar_topics.json' => [
            'table' => 'supp_grammar_topics',
            'columns' => [
                'id' => 'int',
                'topic_key' => 'str', 'category' => 'str', 'subcategory' => 'str',
                'name' => 'str', 'description' => 'str', 'cefr_level' => 'str',
                'rule' => 'str', 'examples' => 'str', 'common_mistakes' => 'str',
                'tested_in' => 'str', 'frequency' => 'str', 'order_index' => 'int',
            ],
        ],
        'pronunciation_bank.json' => [
            'table' => 'supp_pronunciation',
            'columns' => [
                'id' => 'int',
                'word' => 'str', 'ipa' => 'str', 'category' => 'str',
                'subcategory' => 'str', 'difficulty' => 'str', 'test_type' => 'str',
                'part_of_speech' => 'str', 'example_sentence' => 'str',
                'common_mistake' => 'str', 'tip' => 'str', 'audio_cached' => 'str',
            ],
        ],
        'speaking_drills.json' => [
            'table' => 'supp_speaking_drills',
            'columns' => [
                'id' => 'int',
                'phrase' => 'str', 'ipa' => 'str', 'category' => 'str',
                'difficulty' => 'str', 'test_type' => 'str', 'target_rhythm' => 'str',
                'common_mistake' => 'str', 'tip' => 'str', 'cefr_level' => 'str',
                'audio_cached' => 'str',
            ],
        ],
        'lesson_topics.json' => [
            'table' => 'supp_lesson_topics',
            'columns' => [
                'id' => 'int',
                'topic_key' => 'str', 'test_type' => 'str', 'section' => 'str',
                'subcategory' => 'str', 'name' => 'str', 'description' => 'str',
                'theory' => 'str', 'key_strategies' => 'str', 'common_mistakes' => 'str',
                'example_prompt' => 'str', 'cefr_level' => 'str', 'frequency' => 'str',
                'order_index' => 'int',
            ],
        ],
        'writing_templates.json' => [
            'table' => 'supp_writing_templates',
            'columns' => [
                'id' => 'int',
                'test_type' => 'str', 'task_type' => 'str', 'title' => 'str',
                'description' => 'str', 'cefr_level' => 'str', 'structure' => 'str',
                'example' => 'str', 'key_phrases' => 'str', 'common_mistakes' => 'str',
                'estimated_words' => 'str',
            ],
        ],
        'test_strategies.json' => [
            'table' => 'supp_test_strategies',
            'columns' => [
                'id' => 'int',
                'strategy_key' => 'str', 'test_type' => 'str', 'category' => 'str',
                'name' => 'str', 'description' => 'str', 'framework' => 'str',
                'key_actions' => 'str', 'examples' => 'str', 'cefr_level' => 'str',
                'order_index' => 'int',
            ],
        ],
        'video_lessons.json' => [
            'table' => 'supp_video_lessons',
            'columns' => [
                'id' => 'int',
                'title' => 'str', 'youtube_id' => 'str', 'description' => 'str',
                'category' => 'str', 'topic' => 'str', 'test_type' => 'str',
                'difficulty' => 'str', 'cefr_level' => 'str',
                'duration_seconds' => 'int', 'channel' => 'str',
                'key_vocabulary' => 'str', 'comprehension_questions' => 'str',
            ],
        ],
        'diagnostic_question_bank.json' => [
            'table' => 'supp_diagnostic_questions',
            'columns' => [
                'id' => 'int',
                'test_type' => 'str', 'section' => 'str', 'topic' => 'str',
                'question' => 'str', 'options' => 'str', 'correct_answer' => 'str',
                'explanation' => 'str', 'audio_text' => 'str', 'difficulty' => 'str',
                'is_active' => 'str', 'source' => 'str',
            ],
        ],
        'listening_passages.json' => [
            'table' => 'supp_listening_passages',
            'columns' => [
                'id' => 'int',
                'title' => 'str', 'passage' => 'str', 'category' => 'str',
                'test_type' => 'str', 'difficulty' => 'str', 'cefr_level' => 'str',
                'duration_seconds' => 'int', 'voice' => 'str', 'source' => 'str',
                'comprehension_questions' => 'str',
            ],
        ],
        'band_score_lookup.json' => [
            'table' => 'supp_band_score_lookup',
            'columns' => [
                'id' => 'int',
                'test_type' => 'str', 'section' => 'str',
                'raw_min' => 'int', 'raw_max' => 'int', 'band' => 'float',
            ],
        ],
    ];
}

function suppNormalizeValue($type, $v)
{
    if ($v === null) {
        return null;
    }
    if (is_array($v) || is_object($v)) {
        return json_encode($v, JSON_UNESCAPED_UNICODE);
    }
    if ($type === 'int') {
        if (is_int($v)) return $v;
        if (is_numeric($v)) return (int)$v;
        return null;
    }
    if ($type === 'float') {
        if (is_int($v) || is_float($v) || is_numeric($v)) return (float)$v;
        return null;
    }
    if (is_bool($v)) {
        return $v ? '1' : '0';
    }
    return $v;
}

function suppDbInsert($conn, $table, $row)
{
    $cols = array_keys($row);
    $ph = implode(',', array_fill(0, count($cols), '?'));
    $types = '';
    $vals = [];
    foreach ($cols as $c) {
        $v = $row[$c];
        if ($v === null) {
            $types .= 's';
        } elseif (is_int($v)) {
            $types .= 'i';
        } elseif (is_float($v)) {
            $types .= 'd';
        } else {
            $types .= 's';
        }
        $vals[] = $v;
    }
    $sql = "INSERT INTO `$table` (`" . implode('`,`', $cols) . "`) VALUES ($ph)";
    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        throw new Exception("Prepare failed ($table): " . $conn->error);
    }
    $refs = [];
    foreach ($vals as $k => &$v) {
        $refs[$k] = &$v;
    }
    unset($v);
    call_user_func_array([$stmt, 'bind_param'], array_merge([$types], $refs));
    if (!$stmt->execute()) {
        $e = $stmt->error;
        $stmt->close();
        throw new Exception("Insert failed ($table): " . $e);
    }
    $stmt->close();
    return true;
}

function suppLoadPlan()
{
    $dir = __DIR__ . '/../import/ielts_handoff/supplementary';
    $plan = [];
    foreach (suppImportMap() as $file => $meta) {
        $path = $dir . '/' . $file;
        $entry = [
            'file' => $file,
            'table' => $meta['table'],
            'columns' => $meta['columns'],
            'status' => 'ok',
            'rows' => [],
            'count' => 0,
            'message' => '',
        ];
        if (!is_file($path)) {
            $entry['status'] = 'missing';
            $entry['message'] = 'File not found';
            $plan[] = $entry;
            continue;
        }
        $raw = file_get_contents($path);
        $data = json_decode($raw, true);
        if (!is_array($data)) {
            $entry['status'] = 'error';
            $entry['message'] = 'Invalid JSON';
            $plan[] = $entry;
            continue;
        }
        if (!array_is_list($data)) {
            $entry['status'] = 'error';
            $entry['message'] = 'JSON is not a list of rows';
            $plan[] = $entry;
            continue;
        }
        $entry['rows'] = $data;
        $entry['count'] = count($data);
        $plan[] = $entry;
    }
    return $plan;
}

function suppBuildRows($entry)
{
    $columns = $entry['columns'];
    $rows = [];
    foreach ($entry['rows'] as $src) {
        if (!is_array($src)) {
            continue;
        }
        $row = [];
        foreach ($src as $key => $val) {
            if (!array_key_exists($key, $columns)) {
                continue;
            }
            $row[$key] = suppNormalizeValue($columns[$key], $val);
        }
        if (!empty($row)) {
            $rows[] = $row;
        }
    }
    return $rows;
}

$plan = suppLoadPlan();
$executionResults = null;
$runError = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'import_supplementary') {
    if (!csrf_verify()) {
        $runError = 'Invalid security token. Please refresh the page and try again.';
    } else {
        $conn->begin_transaction();
        try {
            $executionResults = [];
            foreach ($plan as $entry) {
                if ($entry['status'] !== 'ok') {
                    $executionResults[] = [
                        'status' => 'warning',
                        'table' => $entry['table'],
                        'message' => $entry['status'] === 'missing' ? 'Skipped: file missing (' . $entry['file'] . ')' : 'Skipped: ' . $entry['message'] . ' (' . $entry['file'] . ')',
                        'inserted' => 0,
                    ];
                    continue;
                }
                $conn->query("DELETE FROM `{$entry['table']}`");
                $rows = suppBuildRows($entry);
                $inserted = 0;
                foreach ($rows as $row) {
                    suppDbInsert($conn, $entry['table'], $row);
                    $inserted++;
                }
                $executionResults[] = [
                    'status' => 'success',
                    'table' => $entry['table'],
                    'message' => 'Replaced cleanly',
                    'inserted' => $inserted,
                ];
            }
            $conn->commit();
        } catch (Throwable $e) {
            $conn->rollback();
            $runError = 'Import failed and was rolled back: ' . $e->getMessage();
            $executionResults = null;
        }
    }
}

$totalRows = 0;
foreach ($plan as $e) {
    if ($e['status'] === 'ok') {
        $totalRows += $e['count'];
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Import Supplementary Data - <?php echo htmlspecialchars($website_title); ?></title>
    <?php if (function_exists('getFaviconHTML')) echo getFaviconHTML(); ?>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <link href="../includes/ielts-theme.css" rel="stylesheet">
    <?php include __DIR__ . "/../includes/theme_loader.php"; ?>
</head>
<body class="bg-light">
<div class="container py-4">
    <h1 class="fw-bold mb-1">Import Supplementary Data</h1>
    <p class="text-muted">Admin-only. Replaces each supplementary table inside one transaction.</p>

    <?php if ($runError): ?>
        <div class="alert alert-danger"><?php echo htmlspecialchars($runError); ?></div>
    <?php endif; ?>

    <?php if ($executionResults !== null): ?>
        <div class="card mb-4">
            <div class="card-body">
                <h5 class="fw-bold mb-3"><i class="fas fa-clipboard-check me-2 text-primary"></i>Import Report</h5>
                <table class="table table-sm align-middle mb-0">
                    <thead><tr><th>Table</th><th>Inserted</th><th>Status</th></tr></thead>
                    <tbody>
                    <?php foreach ($executionResults as $r): ?>
                        <tr>
                            <td><code><?php echo htmlspecialchars($r['table']); ?></code></td>
                            <td><?php echo (int)$r['inserted']; ?></td>
                            <td>
                                <span class="badge bg-<?php echo $r['status'] === 'success' ? 'success' : 'warning text-dark'; ?>">
                                    <?php echo htmlspecialchars($r['message']); ?>
                                </span>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    <?php endif; ?>

    <div class="card mb-4">
        <div class="card-body">
            <h5 class="fw-bold mb-3">Preview</h5>
            <table class="table table-sm align-middle">
                <thead><tr><th>JSON File</th><th>Target Table</th><th class="text-end">Rows</th><th>Status</th></tr></thead>
                <tbody>
                <?php foreach ($plan as $e): ?>
                    <tr>
                        <td><code><?php echo htmlspecialchars($e['file']); ?></code></td>
                        <td><code><?php echo htmlspecialchars($e['table']); ?></code></td>
                        <td class="text-end"><?php echo (int)$e['count']; ?></td>
                        <td>
                            <?php if ($e['status'] === 'ok'): ?>
                                <span class="badge bg-success">ready</span>
                            <?php elseif ($e['status'] === 'missing'): ?>
                                <span class="badge bg-warning text-dark">missing file (will skip)</span>
                            <?php else: ?>
                                <span class="badge bg-danger"><?php echo htmlspecialchars($e['message']); ?></span>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
                <tfoot>
                    <tr class="fw-bold">
                        <td colspan="2">Total rows ready</td>
                        <td class="text-end"><?php echo (int)$totalRows; ?></td>
                        <td></td>
                    </tr>
                </tfoot>
            </table>
            <form method="post" onsubmit="return confirm('This replaces all rows in the supplementary tables. Continue?');">
                <?php echo csrf_field(); ?>
                <input type="hidden" name="action" value="import_supplementary">
                <button type="submit" class="btn btn-primary"><i class="fas fa-file-import me-1"></i> Import Now</button>
            </form>
        </div>
    </div>

    <a href="index.php" class="text-decoration-none">&larr; Back to Admin</a>
</div>
</body>
</html>
