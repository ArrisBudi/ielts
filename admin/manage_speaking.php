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
$tt_col_res = $conn->query("SHOW COLUMNS FROM ielts_speaking_prompts LIKE 'test_type'");
if ($tt_col_res && $tt_col_res->num_rows > 0) {
    $has_test_type = true;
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
        $part_number = (int)($_POST['part_number'] ?? 1);
        $topic = trim($_POST['topic'] ?? '');
        $prompt_text = trim($_POST['prompt_text'] ?? '');
        $follow_up = trim($_POST['follow_up_questions'] ?? '');
        $cue_card = trim($_POST['cue_card_points'] ?? '');
        $model_answer = trim($_POST['model_answer'] ?? '');
        $difficulty = $_POST['difficulty'] ?? 'medium';
        $test_type = in_array($_POST['test_type'] ?? 'academic', ['academic', 'general'], true) ? $_POST['test_type'] : 'academic';

        // Convert line-separated text to JSON arrays
        $follow_up_json = !empty($follow_up) ? json_encode(array_filter(array_map('trim', explode("\n", $follow_up)))) : null;
        $cue_card_json = !empty($cue_card) ? json_encode(array_filter(array_map('trim', explode("\n", $cue_card)))) : null;

        if (!empty($topic) && !empty($prompt_text)) {
            if ($has_test_type) {
                $stmt = $conn->prepare("INSERT INTO ielts_speaking_prompts (part_number, topic, prompt_text, follow_up_questions, cue_card_points, model_answer, difficulty, test_type) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
                $stmt->bind_param("isssssss", $part_number, $topic, $prompt_text, $follow_up_json, $cue_card_json, $model_answer, $difficulty, $test_type);
            } else {
                $stmt = $conn->prepare("INSERT INTO ielts_speaking_prompts (part_number, topic, prompt_text, follow_up_questions, cue_card_points, model_answer, difficulty) VALUES (?, ?, ?, ?, ?, ?, ?)");
                $stmt->bind_param("issssss", $part_number, $topic, $prompt_text, $follow_up_json, $cue_card_json, $model_answer, $difficulty);
            }
            if ($stmt->execute()) {
                $message = 'Speaking prompt added successfully.';
                $message_type = 'success';
            } else {
                $message = 'Failed to add prompt.';
                $message_type = 'error';
            }
            $stmt->close();
        }
    } elseif ($action === 'delete') {
        $id = (int)($_POST['id'] ?? 0);
        $stmt = $conn->prepare("UPDATE ielts_speaking_prompts SET status = 'archived' WHERE id = ?");
        $stmt->bind_param("i", $id);
        $stmt->execute();
        $message = 'Prompt archived.';
        $message_type = 'success';
        $stmt->close();
    }
    }
}

// Fetch prompts
$filter_part = $_GET['part'] ?? '';
$where = "WHERE status = 'active'";
if (in_array($filter_part, ['1','2','3'])) {
    $where .= " AND part_number = " . (int)$filter_part;
}
$prompts = $conn->query("SELECT * FROM ielts_speaking_prompts $where ORDER BY part_number ASC, created_at DESC");
$part_counts = ['total' => 0, '1' => 0, '2' => 0, '3' => 0];
$count_rows = $conn->query("SELECT part_number, COUNT(*) AS c FROM ielts_speaking_prompts WHERE status = 'active' GROUP BY part_number");
if ($count_rows) {
    while ($cr = $count_rows->fetch_assoc()) {
        $k = (string)$cr['part_number'];
        if (isset($part_counts[$k])) $part_counts[$k] = (int)$cr['c'];
        $part_counts['total'] += (int)$cr['c'];
    }
}
$part_labels = [1 => 'Introduction & Interview', 2 => 'Long Turn (Cue Card)', 3 => 'Two-way Discussion'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Speaking — <?php echo htmlspecialchars($website_title); ?></title>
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

        .speaking-page {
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
            --adm-part-1-ink: #1D4ED8; --adm-part-1-bg: var(--section-listening-bg);
            --adm-part-2-ink: #B45309; --adm-part-2-bg: var(--section-speaking-bg);
            --adm-part-3-ink: #047857; --adm-part-3-bg: var(--section-reading-bg);
        }

        .speaking-page .main-content { margin-left: 16.66667%; padding: 2rem 2.25rem 2.75rem; min-height: 100vh; }
        @media (max-width: 768px) { .speaking-page .main-content { margin-left: 0; padding: 1rem; padding-top: 5rem; } }

        .speaking-page .adm-head { display: flex; align-items: flex-end; justify-content: space-between; gap: 1.25rem; flex-wrap: wrap; margin-bottom: 1.4rem; }
        .speaking-page .adm-eyebrow { margin: 0 0 0.35rem; font-size: 0.7rem; font-weight: 700; letter-spacing: 0.14em; text-transform: uppercase; color: var(--adm-accent); }
        .speaking-page .adm-title { margin: 0; font-family: var(--font-display); font-size: clamp(1.6rem, 2.8vw, 2rem); font-weight: 800; letter-spacing: -0.02em; line-height: 1.05; color: var(--adm-ink); }
        .speaking-page .adm-sub { margin: 0.5rem 0 0; color: var(--adm-muted); font-size: 0.9rem; }

        .speaking-page .content-card { background: var(--adm-surface); border: 1px solid var(--adm-line); border-radius: var(--adm-radius); overflow: hidden; box-shadow: var(--shadow-xs); }
        .speaking-page .card-header-clean { padding: 1.15rem 1.35rem; border-bottom: 1px solid var(--adm-line-soft); display: flex; justify-content: space-between; align-items: center; gap: 1rem; }
        .speaking-page .card-header-clean h5 { font-family: var(--font-display); font-weight: 700; font-size: 1.02rem !important; color: var(--adm-ink); margin: 0; }

        .speaking-page .adm-tabs { display: flex; flex-wrap: wrap; gap: 0.35rem; margin-bottom: 0.85rem; }
        .speaking-page .adm-tab { display: inline-flex; align-items: center; padding: 0.4rem 0.7rem; border: 1px solid var(--adm-line); border-radius: 8px; font-size: 0.76rem; font-weight: 600; color: var(--adm-ink-2); text-decoration: none; background: var(--adm-surface); white-space: nowrap; }
        .speaking-page .adm-tab:hover { background: var(--gray-50); color: var(--adm-ink); }
        .speaking-page .adm-tab.active { background: var(--adm-accent); border-color: var(--adm-accent); color: var(--adm-on-accent); }
        .speaking-page .adm-tab-count { margin-left: 0.35rem; font-size: 0.68rem; font-weight: 700; opacity: 0.75; font-variant-numeric: tabular-nums; }

        .speaking-page .write-stats { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 0.75rem; margin-bottom: 1rem; }
        .speaking-page .write-stat { background: var(--adm-surface); border: 1px solid var(--adm-line); border-radius: 12px; padding: 0.85rem 1rem; min-width: 0; }
        .speaking-page .write-stat-label { margin: 0 0 0.1rem; font-size: 0.66rem; font-weight: 700; letter-spacing: 0.09em; text-transform: uppercase; color: var(--adm-faint); }
        .speaking-page .write-stat-value { margin: 0; font-family: var(--font-display); font-weight: 800; font-size: 1.5rem; line-height: 1.1; color: var(--adm-ink); font-variant-numeric: tabular-nums; }
        .speaking-page .write-stat.is-p1 .write-stat-value { color: var(--adm-part-1-ink); }
        .speaking-page .write-stat.is-p2 .write-stat-value { color: var(--adm-part-2-ink); }
        .speaking-page .write-stat.is-p3 .write-stat-value { color: var(--adm-part-3-ink); }

        .speaking-page .prompt-card { border: 1px solid var(--adm-line); background: var(--adm-surface); border-radius: 14px; padding: 1.1rem 1.25rem; margin-bottom: 0.75rem; transition: box-shadow 0.15s var(--ease-out), border-color 0.15s var(--ease-out); }
        .speaking-page .prompt-card:hover { box-shadow: var(--shadow-sm); border-color: var(--gray-300); }
        .speaking-page .prompt-head { display: flex; align-items: flex-start; justify-content: space-between; gap: 0.75rem; margin-bottom: 0.55rem; }
        .speaking-page .prompt-tags { display: flex; flex-wrap: wrap; align-items: center; gap: 0.35rem; min-width: 0; }
        .speaking-page .prompt-meta { display: inline-flex; align-items: center; padding: 0.2rem 0.5rem; border-radius: 6px; background: var(--gray-100); color: var(--adm-ink-2); font-size: 0.7rem; font-weight: 600; white-space: nowrap; }
        .speaking-page .prompt-actions { display: flex; align-items: center; gap: 0.35rem; flex: 0 0 auto; }
        .speaking-page .prompt-id { font-size: 0.7rem; font-weight: 600; color: var(--adm-faint); font-variant-numeric: tabular-nums; }
        .speaking-page .icon-btn { width: 30px; height: 30px; display: inline-flex; align-items: center; justify-content: center; border-radius: 8px; border: 1px solid transparent; background: var(--gray-100); color: var(--adm-muted); font-size: 0.78rem; }
        .speaking-page .icon-btn:hover { background: var(--gray-200); color: var(--adm-ink); }
        .speaking-page .icon-btn.danger:hover { background: var(--adm-danger-bg); color: var(--adm-danger-ink); }
        .speaking-page .icon-btn:focus-visible { outline: 2px solid var(--adm-accent); outline-offset: 2px; }
        .speaking-page .prompt-topic { font-family: var(--font-display); font-size: 0.98rem; font-weight: 700; color: var(--adm-ink); margin: 0 0 0.3rem; }
        .speaking-page .prompt-text { font-size: 0.88rem; color: var(--adm-ink-2); margin: 0 0 0.5rem; line-height: 1.55; }
        .speaking-page .prompt-group { margin-top: 0.5rem; }
        .speaking-page .prompt-group-label { display: block; font-size: 0.68rem; font-weight: 700; letter-spacing: 0.07em; text-transform: uppercase; color: var(--adm-faint); margin-bottom: 0.3rem; }
        .speaking-page .follow-up-tag { font-size: 0.76rem; background: var(--gray-50); border: 1px solid var(--adm-line); padding: 0.2rem 0.5rem; border-radius: 8px; color: var(--adm-ink-2); display: inline-block; margin: 0.15rem 0.2rem 0.15rem 0; }
        .speaking-page .follow-up-tag.more { color: var(--adm-accent); font-weight: 600; }

        .speaking-page .part-badge { display: inline-flex; align-items: center; padding: 0.22rem 0.55rem; border-radius: 6px; font-size: 0.72rem; font-weight: 700; }
        .speaking-page .part-1 { background: var(--adm-part-1-bg); color: var(--adm-part-1-ink); }
        .speaking-page .part-2 { background: var(--adm-part-2-bg); color: var(--adm-part-2-ink); }
        .speaking-page .part-3 { background: var(--adm-part-3-bg); color: var(--adm-part-3-ink); }

        .speaking-page .btn-ielts-primary { background: var(--adm-accent); border: 1px solid var(--adm-accent); color: var(--adm-on-accent); border-radius: 10px; font-weight: 600; font-size: 0.84rem; padding: 0.55rem 1rem; display: inline-flex; align-items: center; gap: 0.45rem; text-decoration: none; }
        .speaking-page .btn-ielts-primary:hover { background: var(--adm-accent-hover); border-color: var(--adm-accent-hover); color: var(--adm-on-accent); }
        .speaking-page .btn-ielts-ghost { background: var(--adm-surface); border: 1px solid var(--adm-line); color: var(--adm-ink-2) !important; border-radius: 10px; font-weight: 600; font-size: 0.84rem; padding: 0.55rem 1rem; display: inline-flex; align-items: center; gap: 0.45rem; text-decoration: none; }
        .speaking-page .btn-ielts-ghost:hover { background: var(--gray-100); color: var(--adm-ink) !important; }
        .speaking-page .btn:focus-visible, .speaking-page .btn-ielts-primary:focus-visible, .speaking-page .btn-ielts-ghost:focus-visible, .speaking-page a:focus-visible { outline: 2px solid var(--adm-accent); outline-offset: 2px; }

        .speaking-page .form-control,
        .speaking-page .form-select { border-radius: 10px; border: 1px solid var(--adm-line); color: var(--adm-ink); font-size: 0.88rem; padding: 0.55rem 0.75rem; }
        .speaking-page .form-control:focus,
        .speaking-page .form-select:focus { border-color: var(--adm-accent); box-shadow: 0 0 0 3px var(--ielts-primary-subtle); }
        .speaking-page .form-label { color: var(--adm-ink-2); }
        .speaking-page .btn-light { background: var(--gray-100); border-color: var(--adm-line); color: var(--adm-ink-2); border-radius: 10px; font-weight: 600; }
        .speaking-page .btn-light:hover { background: var(--gray-200); color: var(--adm-ink); }
        .speaking-page .btn-success { background: var(--adm-accent); border-color: var(--adm-accent); color: var(--adm-on-accent); border-radius: 10px; }
        .speaking-page .btn-success:hover { background: var(--adm-accent-hover); border-color: var(--adm-accent-hover); color: var(--adm-on-accent); }

        .speaking-page .modal-content { border-radius: var(--adm-radius); border: 0; box-shadow: var(--shadow-xl); }
        .speaking-page .modal-header { border-bottom: 1px solid var(--adm-line-soft); padding: 1.15rem 1.35rem; }
        .speaking-page .modal-footer { border-top: 1px solid var(--adm-line-soft); padding: 1rem 1.35rem; }
        .speaking-page .modal-title { font-family: var(--font-display); font-weight: 700; font-size: 1.05rem; color: var(--adm-ink); }
        .speaking-page .modal-body { padding: 1.35rem; }

        .speaking-page .write-empty { padding: 2.5rem 1rem; text-align: center; color: var(--adm-faint); }
        .speaking-page .write-empty i { display: block; font-size: 1.5rem; opacity: 0.35; margin-bottom: 0.6rem; }
        .speaking-page .write-empty p { margin: 0; font-size: 0.86rem; }

        @media (max-width: 640px) {
            .speaking-page .content-card .card-header-clean { padding: 1rem; }
            .speaking-page .prompt-card { padding: 1rem; }
            .speaking-page .adm-head { align-items: flex-start; }
            .speaking-page .write-stats { grid-template-columns: repeat(2, minmax(0, 1fr)); }
        }
        @media (max-width: 400px) {
            .speaking-page .write-stat { padding: 0.7rem 0.8rem; }
            .speaking-page .write-stat-value { font-size: 1.25rem; }
        }
        @media (prefers-reduced-motion: reduce) {
            .speaking-page .prompt-card, .speaking-page .btn { transition: none; }
        }
    </style>
</head>
<body class="speaking-page">
    <div class="container-fluid p-0">
        <div class="row g-0">
            <?php include 'sidebar.php'; ?>
            <div class="col-md-10 offset-md-2 main-content speaking-admin">
                <div class="adm-head">
                    <div>
                        <p class="adm-eyebrow">Content management &middot; Speaking</p>
                        <h1 class="adm-title">Speaking</h1>
                        <p class="adm-sub">IELTS Speaking &mdash; Part 1 (Interview), Part 2 (Cue Card), Part 3 (Discussion)</p>
                    </div>
                    <div class="d-flex gap-2">
                        <button class="btn-ielts-ghost" data-bs-toggle="modal" data-bs-target="#aiSpeakingModal">
                            <i class="fas fa-robot"></i> AI Generate
                        </button>
                        <button class="btn-ielts-primary" data-bs-toggle="modal" data-bs-target="#addModal">
                            <i class="fas fa-plus"></i> Add Topic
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
                <nav class="adm-tabs" aria-label="Filter speaking topics by part">
                    <a href="manage_speaking.php" class="adm-tab <?php echo empty($filter_part) ? 'active' : ''; ?>">All <span class="adm-tab-count"><?php echo (int)$part_counts['total']; ?></span></a>
                    <a href="manage_speaking.php?part=1" class="adm-tab <?php echo $filter_part === '1' ? 'active' : ''; ?>">Part 1 <span class="adm-tab-count"><?php echo (int)$part_counts['1']; ?></span></a>
                    <a href="manage_speaking.php?part=2" class="adm-tab <?php echo $filter_part === '2' ? 'active' : ''; ?>">Part 2 <span class="adm-tab-count"><?php echo (int)$part_counts['2']; ?></span></a>
                    <a href="manage_speaking.php?part=3" class="adm-tab <?php echo $filter_part === '3' ? 'active' : ''; ?>">Part 3 <span class="adm-tab-count"><?php echo (int)$part_counts['3']; ?></span></a>
                </nav>

                <div class="write-stats" aria-label="Speaking topic summary">
                    <div class="write-stat">
                        <p class="write-stat-label">All topics</p>
                        <p class="write-stat-value"><?php echo (int)$part_counts['total']; ?></p>
                    </div>
                    <div class="write-stat is-p1">
                        <p class="write-stat-label">Part 1</p>
                        <p class="write-stat-value"><?php echo (int)$part_counts['1']; ?></p>
                    </div>
                    <div class="write-stat is-p2">
                        <p class="write-stat-label">Part 2</p>
                        <p class="write-stat-value"><?php echo (int)$part_counts['2']; ?></p>
                    </div>
                    <div class="write-stat is-p3">
                        <p class="write-stat-label">Part 3</p>
                        <p class="write-stat-value"><?php echo (int)$part_counts['3']; ?></p>
                    </div>
                </div>

                <!-- Topics List -->
                <div class="content-card">
                    <div class="card-header-clean">
                        <h5 style="font-weight:700;font-size:0.95rem;margin:0;">Speaking Topics</h5>
                        <span style="font-size:0.82rem;color:var(--gray-500);"><?php echo $prompts ? $prompts->num_rows : 0; ?> total</span>
                    </div>
                    <div style="padding:1rem 1.5rem;">
                        <?php if ($prompts && $prompts->num_rows > 0): ?>
                            <?php while ($p = $prompts->fetch_assoc()): ?>
                                <?php
                                $follow_ups = json_decode($p['follow_up_questions'] ?? '[]', true);
                                $cue_points = json_decode($p['cue_card_points'] ?? '[]', true);
                                $test_type_label = '';
                                if (!empty($has_test_type) && !empty($p['test_type'])) {
                                    $test_type_label = ($p['test_type'] === 'general') ? 'General Training' : 'Academic';
                                }
                                ?>
                                <article class="prompt-card">
                                    <div class="prompt-head">
                                        <div class="prompt-tags">
                                            <span class="part-badge part-<?php echo (int)$p['part_number']; ?>">
                                                Part <?php echo (int)$p['part_number']; ?> &mdash; <?php echo htmlspecialchars($part_labels[$p['part_number']] ?? ''); ?>
                                            </span>
                                            <span class="prompt-meta"><?php echo htmlspecialchars(ucfirst($p['difficulty'])); ?></span>
                                            <?php if ($test_type_label !== ''): ?>
                                            <span class="prompt-meta"><?php echo htmlspecialchars($test_type_label); ?></span>
                                            <?php endif; ?>
                                        </div>
                                        <div class="prompt-actions">
                                            <span class="prompt-id">#<?php echo (int)$p['id']; ?></span>
                                            <form method="POST" onsubmit="return confirm('Archive this topic?')">
                                                <?php echo csrf_field(); ?>
                                                <input type="hidden" name="action" value="delete">
                                                <input type="hidden" name="id" value="<?php echo (int)$p['id']; ?>">
                                                <button type="submit" class="icon-btn danger" title="Archive topic" aria-label="Archive topic"><i class="fas fa-trash-alt"></i></button>
                                            </form>
                                        </div>
                                    </div>
                                    <h6 class="prompt-topic"><?php echo htmlspecialchars($p['topic']); ?></h6>
                                    <p class="prompt-text"><?php echo htmlspecialchars($p['prompt_text']); ?></p>

                                    <?php if (!empty($cue_points)): ?>
                                        <div class="prompt-group">
                                            <span class="prompt-group-label">Cue Card Points</span>
                                            <div>
                                                <?php foreach ($cue_points as $point): ?>
                                                    <span class="follow-up-tag"><?php echo htmlspecialchars($point); ?></span>
                                                <?php endforeach; ?>
                                            </div>
                                        </div>
                                    <?php endif; ?>

                                    <?php if (!empty($follow_ups)): ?>
                                        <div class="prompt-group">
                                            <span class="prompt-group-label">Follow-up Questions (<?php echo count($follow_ups); ?>)</span>
                                            <div>
                                                <?php foreach (array_slice($follow_ups, 0, 3) as $q): ?>
                                                    <span class="follow-up-tag"><?php echo htmlspecialchars($q); ?></span>
                                                <?php endforeach; ?>
                                                <?php if (count($follow_ups) > 3): ?>
                                                    <span class="follow-up-tag more">+<?php echo count($follow_ups) - 3; ?> more</span>
                                                <?php endif; ?>
                                            </div>
                                        </div>
                                    <?php endif; ?>
                                </article>
                            <?php endwhile; ?>
                        <?php else: ?>
                            <div class="write-empty">
                                <i class="fas fa-microphone" aria-hidden="true"></i>
                                <p>No speaking topics found. Add one to get started.</p>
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
                    <h5 class="modal-title fw-bold">Add Speaking Topic</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <form method="POST">
                    <?php echo csrf_field(); ?>
                    <input type="hidden" name="action" value="add">
                    <div class="modal-body" style="padding:1.5rem;">
                        <div class="row g-3">
                            <div class="col-md-4">
                                <label class="form-label fw-bold" style="font-size:0.85rem;">Part Number</label>
                                <select name="part_number" class="form-select" required id="partSelect" onchange="toggleFields()">
                                    <option value="1">Part 1 — Interview</option>
                                    <option value="2">Part 2 — Cue Card</option>
                                    <option value="3">Part 3 — Discussion</option>
                                </select>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label fw-bold" style="font-size:0.85rem;">Topic</label>
                                <input type="text" name="topic" class="form-control" required placeholder="e.g. Hometown, Travel">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label fw-bold" style="font-size:0.85rem;">Difficulty</label>
                                <select name="difficulty" class="form-select">
                                    <option value="easy">Easy</option>
                                    <option value="medium" selected>Medium</option>
                                    <option value="hard">Hard</option>
                                </select>
                            </div>
                            <?php if ($has_test_type): ?>
                            <div class="col-md-4">
                                <label class="form-label fw-bold" style="font-size:0.85rem;">Test Type</label>
                                <select name="test_type" class="form-select">
                                    <option value="academic" selected>Academic</option>
                                    <option value="general">General Training</option>
                                </select>
                            </div>
                            <?php endif; ?>
                            <div class="col-12">
                                <label class="form-label fw-bold" style="font-size:0.85rem;">Prompt Text</label>
                                <textarea name="prompt_text" class="form-control" rows="3" required placeholder="Main instruction / prompt for this part"></textarea>
                            </div>
                            <div class="col-12" id="followUpField">
                                <label class="form-label fw-bold" style="font-size:0.85rem;">Follow-up Questions <small class="text-muted">(one per line)</small></label>
                                <textarea name="follow_up_questions" class="form-control" rows="4" placeholder="Where is your hometown?&#10;What do you like about it?&#10;Has it changed recently?"></textarea>
                            </div>
                            <div class="col-12" id="cueCardField" style="display:none;">
                                <label class="form-label fw-bold" style="font-size:0.85rem;">Cue Card Points <small class="text-muted">(one per line)</small></label>
                                <textarea name="cue_card_points" class="form-control" rows="4" placeholder="What the book was called&#10;What it was about&#10;When you read it&#10;Why you enjoyed it"></textarea>
                            </div>
                            <div class="col-12">
                                <label class="form-label fw-bold" style="font-size:0.85rem;">Model Answer <small class="text-muted">(optional)</small></label>
                                <textarea name="model_answer" class="form-control" rows="4" placeholder="Sample answer for reference"></textarea>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer" style="border-top:1px solid var(--border-light);padding:1rem 1.5rem;">
                        <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn-ielts-primary"><i class="fas fa-plus"></i> Add Topic</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- AI Generate Modal -->
    <div class="modal fade" id="aiSpeakingModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content" style="border-radius:var(--radius-xl);border:none;">
                <div class="modal-header" style="border-bottom:1px solid var(--border-light);padding:1.25rem 1.5rem;">
                    <h5 class="modal-title fw-bold"><i class="fas fa-robot text-primary me-2"></i>AI Generate Speaking Prompts</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body" style="padding:1.5rem;">
                    <form id="aiSpeakingForm">
                        <div class="mb-3">
                            <label class="form-label fw-bold" style="font-size:0.85rem;">Part Number</label>
                            <select name="part_number" class="form-select" required>
                                <option value="1">Part 1 — Interview</option>
                                <option value="2">Part 2 — Cue Card Monologue</option>
                                <option value="3">Part 3 — Discussion</option>
                            </select>
                        </div>
                        <div class="mb-3">
                            <label class="form-label fw-bold" style="font-size:0.85rem;">Topic</label>
                            <input type="text" name="topic" class="form-control" placeholder="e.g. Hometown, Work, Technology" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label fw-bold" style="font-size:0.85rem;">Additional Instructions (Optional)</label>
                            <textarea name="prompt" class="form-control" rows="2" placeholder="e.g. Focus on past tense experiences..."></textarea>
                        </div>
                        <div class="mb-3">
                            <label class="form-label fw-bold" style="font-size:0.85rem;">Number of Items</label>
                            <input type="number" name="jumlah" class="form-control" min="1" max="5" value="1" required>
                        </div>
                    </form>
                    <div id="aiSpeakingResult" class="mt-3 d-none">
                        <hr>
                        <h6 class="fw-bold text-success mb-2"><i class="fas fa-check-circle me-1"></i> Generated Prompts</h6>
                        <div id="aiSpeakingContainer" class="d-flex flex-column gap-3"></div>
                    </div>
                </div>
                <div class="modal-footer" style="border-top:1px solid var(--border-light);padding:1rem 1.5rem;">
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Close</button>
                    <button type="button" class="btn-ielts-primary" id="btnGenerateAI" onclick="generateAISpeaking()">
                        <i class="fas fa-magic"></i> Generate Now
                    </button>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        function generateAISpeaking() {
            const form = document.getElementById('aiSpeakingForm');
            if(!form.checkValidity()) {
                form.reportValidity();
                return;
            }

            const btn = document.getElementById('btnGenerateAI');
            const originalHtml = btn.innerHTML;
            btn.innerHTML = '<i class="fas fa-spinner fa-spin me-1"></i> Generating...';
            btn.disabled = true;

            const formData = new FormData(form);

            fetch('ajax_generate_speaking.php', {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    const resultContainer = document.getElementById('aiSpeakingResult');
                    const promptsContainer = document.getElementById('aiSpeakingContainer');
                    promptsContainer.innerHTML = '';
                    
                    data.prompts.forEach((prompt, index) => {
                        const partNum = formData.get('part_number');
                        const diff = 'medium';
                        
                        let followUpsText = '';
                        if (prompt.follow_up_questions && prompt.follow_up_questions.length > 0) {
                            followUpsText = prompt.follow_up_questions.join('\n');
                        }
                        
                        let cueCardText = '';
                        if (prompt.cue_card_points && prompt.cue_card_points.length > 0) {
                            cueCardText = prompt.cue_card_points.join('\n');
                        }

                        promptsContainer.innerHTML += `
                            <div class="card bg-light border">
                                <div class="card-body p-3">
                                    <form method="POST" action="manage_speaking.php" class="mb-0">
                                        <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8'); ?>">
                                        <input type="hidden" name="action" value="add">
                                        <input type="hidden" name="part_number" value="${partNum}">
                                        <input type="hidden" name="topic" value="${prompt.topic}">
                                        <input type="hidden" name="difficulty" value="${diff}">
                                        <div class="mb-2">
                                            <label class="form-label fw-bold mb-1" style="font-size:0.8rem;">Prompt Text</label>
                                            <textarea name="prompt_text" class="form-control" rows="3" required>${prompt.prompt_text}</textarea>
                                        </div>
                                        ${partNum == 2 ? `
                                        <div class="mb-2">
                                            <label class="form-label fw-bold mb-1" style="font-size:0.8rem;">Cue Card Points</label>
                                            <textarea name="cue_card_points" class="form-control" rows="3">${cueCardText}</textarea>
                                        </div>` : ''}
                                        <div class="mb-2">
                                            <label class="form-label fw-bold mb-1" style="font-size:0.8rem;">Follow-up Questions</label>
                                            <textarea name="follow_up_questions" class="form-control" rows="3">${followUpsText}</textarea>
                                        </div>
                                        <div class="mb-2">
                                            <label class="form-label fw-bold mb-1" style="font-size:0.8rem;">Model Answer</label>
                                            <textarea name="model_answer" class="form-control" rows="3">${prompt.model_answer}</textarea>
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
    <script>
        function toggleFields() {
            const part = document.getElementById('partSelect').value;
            document.getElementById('cueCardField').style.display = part === '2' ? 'block' : 'none';
            document.getElementById('followUpField').style.display = part !== '2' ? 'block' : 'none';
        }
    </script>
</body>
</html>
