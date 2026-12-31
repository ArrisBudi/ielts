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

$package_id = $_GET['id'] ?? '';
if (empty($package_id)) {
    header("Location: manage_packages.php");
    exit();
}

// Ensure the package exists
$stmt = $conn->prepare("SELECT name, description FROM test_packages WHERE id = ?");
$stmt->bind_param("s", $package_id);
$stmt->execute();
$pkg_res = $stmt->get_result();
if ($pkg_res->num_rows === 0) {
    echo "Package not found.";
    exit();
}
$package = $pkg_res->fetch_assoc();

// Handle Form Submission (Saving selected questions)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'save_questions') {
    if (!csrf_verify()) {
        $message = "Invalid security token. Please refresh the page and try again.";
        $messageType = "danger";
    } else {
    $section = $_POST['section'] ?? '';
    // Format: array of question_ids passed as questions[]
    $selected_questions = $_POST['questions'] ?? [];
    
    if (in_array($section, ['listening', 'reading', 'writing', 'speaking'], true)) {
        $conn->begin_transaction();
        try {
            // Clear existing questions for this package and section
            $stmt_del = $conn->prepare("DELETE FROM test_package_questions WHERE package_id = ? AND section = ?");
            $stmt_del->bind_param("ss", $package_id, $section);
            $stmt_del->execute();
            
            // Insert new selections
            if (!empty($selected_questions)) {
                $stmt_ins = $conn->prepare("INSERT INTO test_package_questions (package_id, section, question_id, sequence_num) VALUES (?, ?, ?, ?)");
                $seq = 1;
                foreach ($selected_questions as $qid) {
                    $qid_int = (int)$qid;
                    $stmt_ins->bind_param("ssii", $package_id, $section, $qid_int, $seq);
                    $stmt_ins->execute();
                    $seq++;
                }
            }
            $conn->commit();
            $message = ucfirst($section) . " questions updated successfully!";
            $messageType = "success";
        } catch (Exception $e) {
            $conn->rollback();
            $message = "Failed to update " . $section . " questions: " . $e->getMessage();
            $messageType = "danger";
        }
    }
    }
}

// Get current selections for the package
$current_selections = [
    'listening' => [],
    'reading' => [],
    'writing' => [],
    'speaking' => []
];
$stmt_sel = $conn->prepare("SELECT section, question_id FROM test_package_questions WHERE package_id = ? ORDER BY section, sequence_num ASC");
$stmt_sel->bind_param("s", $package_id);
$stmt_sel->execute();
$res_sel = $stmt_sel->get_result();
while ($row = $res_sel->fetch_assoc()) {
    if (isset($current_selections[$row['section']])) {
        $current_selections[$row['section']][] = (int)$row['question_id'];
    }
}

// Fetch bank data
function fetchListeningBank($conn) {
    $data = [];
    $res = $conn->query("
        SELECT q.id, q.question_text, q.question_number,
               a.title AS audio_title, a.part_number AS tipe_part
        FROM ielts_listening_questions q
        JOIN ielts_audio a ON q.audio_id = a.id
        WHERE q.status = 'active'
        ORDER BY a.part_number ASC, q.question_number ASC, q.id ASC
    ");
    if ($res) {
        while ($r = $res->fetch_assoc()) {
            $data[] = $r;
        }
    }
    return $data;
}

function fetchReadingBank($conn) {
    $data = [];
    $res = $conn->query("
        SELECT q.id, q.question_text, q.question_number, p.title AS judul
        FROM ielts_reading_questions q
        JOIN ielts_passages p ON q.passage_id = p.id
        WHERE q.status = 'active'
        ORDER BY p.passage_number ASC, q.question_number ASC, q.id ASC
    ");
    if ($res) {
        while ($r = $res->fetch_assoc()) {
            $data[] = $r;
        }
    }
    return $data;
}

function fetchWritingBank($conn) {
    $data = [];
    $res = $conn->query("SELECT id, task_number, prompt_text, topic_category FROM ielts_writing_prompts WHERE status = 'active' ORDER BY task_number ASC, id ASC");
    if ($res) {
        while ($r = $res->fetch_assoc()) {
            $data[] = $r;
        }
    }
    return $data;
}

function fetchSpeakingBank($conn) {
    $data = [];
    $res = $conn->query("SELECT id, part_number, topic, prompt_text FROM ielts_speaking_prompts WHERE status = 'active' ORDER BY part_number ASC, id ASC");
    if ($res) {
        while ($r = $res->fetch_assoc()) {
            $data[] = $r;
        }
    }
    return $data;
}

$listening_bank = fetchListeningBank($conn);
$reading_bank = fetchReadingBank($conn);
$writing_bank = fetchWritingBank($conn);
$speaking_bank = fetchSpeakingBank($conn);

$active_tab = $_GET['tab'] ?? 'listening';
if (!in_array($active_tab, ['listening', 'reading', 'writing', 'speaking'])) {
    $active_tab = 'listening';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Questions: <?php echo htmlspecialchars($package['name']); ?> - <?php echo htmlspecialchars($website_title); ?></title>
    <?php echo getFaviconHTML(); ?>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link href="../includes/ielts-theme.css" rel="stylesheet">
    <?php include __DIR__ . "/../includes/theme_loader.php"; ?>
    <style>
        /* Hallmark · pre-emit critique: P4 H5 E4 S4 R5 V4
         * genre: editorial operations board · theme: existing IELTS tokens (preserved)
         * responsive: verified target 320 / 375 / 414 / 768 / 1100
         */
        html, body { overflow-x: clip; }
        body { background: var(--bg-body); font-family: var(--font-primary); }

        .package-questions-page {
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
        }

        .package-questions-page .main-content { margin-left: 16.66667%; padding: 2rem 2.25rem 2.75rem; min-height: 100vh; }
        @media (max-width: 768px) { .package-questions-page .main-content { margin-left: 0; padding: 1rem; padding-top: 5rem; } }

        .package-questions-page .adm-head { display: flex; align-items: flex-end; justify-content: space-between; gap: 1.25rem; flex-wrap: wrap; margin-bottom: 1.4rem; }
        .package-questions-page .adm-back { display: inline-flex; align-items: center; gap: 0.35rem; font-size: 0.78rem; font-weight: 600; color: var(--adm-muted); text-decoration: none; margin-bottom: 0.6rem; }
        .package-questions-page .adm-back:hover { color: var(--adm-accent); }
        .package-questions-page .adm-eyebrow { margin: 0 0 0.35rem; font-size: 0.7rem; font-weight: 700; letter-spacing: 0.14em; text-transform: uppercase; color: var(--adm-accent); }
        .package-questions-page .adm-title { margin: 0; font-family: var(--font-display); font-size: clamp(1.6rem, 2.8vw, 2rem); font-weight: 800; letter-spacing: -0.02em; line-height: 1.05; color: var(--adm-ink); }
        .package-questions-page .adm-sub { margin: 0.5rem 0 0; color: var(--adm-muted); font-size: 0.9rem; }
        .package-questions-page .adm-sub strong { color: var(--adm-ink-2); }

        .package-questions-page .content-card { background: var(--adm-surface); border: 1px solid var(--adm-line); border-radius: var(--adm-radius); overflow: hidden; box-shadow: var(--shadow-xs); }

        .package-questions-page .adm-tabbar { display: flex; flex-wrap: wrap; gap: 0.35rem; padding: 1rem 1.15rem; border-bottom: 1px solid var(--adm-line-soft); }
        .package-questions-page .tab-btn { display: inline-flex; align-items: center; gap: 0.35rem; padding: 0.45rem 0.75rem; border: 1px solid var(--adm-line); border-radius: 9px; background: var(--adm-surface); color: var(--adm-ink-2); font-size: 0.8rem; font-weight: 600; }
        .package-questions-page .tab-btn:hover { background: var(--gray-50); color: var(--adm-ink); }
        .package-questions-page .tab-btn.active { background: var(--adm-accent); border-color: var(--adm-accent); color: var(--adm-on-accent); }
        .package-questions-page .tab-btn:focus-visible { outline: 2px solid var(--adm-accent); outline-offset: 2px; }
        .package-questions-page .tab-btn span { font-variant-numeric: tabular-nums; opacity: 0.8; }

        .package-questions-page .sticky-toolbar { position: sticky; top: 0; background: var(--adm-surface); z-index: 10; border: 1px solid var(--adm-line); border-radius: 12px; padding: 0.75rem 0.95rem; margin-bottom: 1.15rem; display: flex; justify-content: space-between; align-items: center; gap: 1rem; flex-wrap: wrap; }
        .package-questions-page .sticky-toolbar .text-muted { color: var(--adm-muted) !important; font-size: 0.82rem; }

        .package-questions-page .pq-group { display: flex; align-items: center; gap: 0.4rem; font-family: var(--font-display); font-size: 0.82rem; font-weight: 700; color: var(--adm-ink); margin: 1.1rem 0 0.6rem; padding-bottom: 0.45rem; border-bottom: 1px solid var(--adm-line-soft); }
        .package-questions-page .pq-group i { color: var(--adm-accent); }

        .package-questions-page .question-row { transition: background-color 0.15s var(--ease-out), border-color 0.15s var(--ease-out); border-radius: 10px; margin-bottom: 0.45rem; padding: 0.65rem 0.9rem; border: 1px solid var(--adm-line); background: var(--adm-surface); }
        .package-questions-page .question-row:hover { background: var(--gray-50); cursor: pointer; }
        .package-questions-page .question-row.selected { background: var(--ielts-primary-subtle); border-color: var(--ielts-primary); }
        .package-questions-page .form-check-input { cursor: pointer; accent-color: var(--adm-accent); width: 1.05em; height: 1.05em; margin-top: 0; }
        .package-questions-page .form-check-label { cursor: pointer; width: 100%; display: block; margin: 0; font-size: 0.86rem; color: var(--adm-ink-2) !important; line-height: 1.45; }
        .package-questions-page .badge.bg-secondary { background: var(--gray-100) !important; color: var(--adm-ink-2) !important; font-weight: 700; }
        .package-questions-page .badge.bg-light { background: var(--gray-50) !important; color: var(--adm-ink-2) !important; border-color: var(--adm-line) !important; }

        .package-questions-page .btn { border-radius: 10px; font-weight: 600; font-size: 0.84rem; }
        .package-questions-page .btn-primary { background: var(--adm-accent); border-color: var(--adm-accent); color: var(--adm-on-accent); }
        .package-questions-page .btn-primary:hover { background: var(--adm-accent-hover); border-color: var(--adm-accent-hover); color: var(--adm-on-accent); }

        .package-questions-page .alert { border-radius: 12px; border: 1px solid transparent; font-size: 0.86rem; }
        .package-questions-page .alert-danger { background: var(--adm-danger-bg); color: var(--adm-danger-ink); }
        .package-questions-page .alert-success { background: var(--adm-success-bg); color: var(--adm-success-ink); }

        @media (max-width: 640px) {
            .package-questions-page .adm-tabbar { padding: 0.8rem; }
            .package-questions-page .tab-btn { flex: 1 1 calc(50% - 0.35rem); justify-content: center; }
            .package-questions-page .sticky-toolbar { border-radius: 10px; }
        }
        @media (prefers-reduced-motion: reduce) {
            .package-questions-page .question-row { transition: none; }
        }
    </style>
</head>
<body class="package-questions-page">
    <div class="container-fluid p-0">
        <div class="row g-0">
            <?php include 'sidebar.php'; ?>
            
            <div class="col-md-10 offset-md-2 main-content pq-admin">
                <div class="adm-head">
                    <div>
                        <a href="manage_packages.php" class="adm-back"><i class="fas fa-arrow-left" aria-hidden="true"></i> Back to Packages</a>
                        <p class="adm-eyebrow">Content management &middot; Test packages</p>
                        <h1 class="adm-title">Package questions</h1>
                        <p class="adm-sub">Assigning specific questions to: <strong><?php echo htmlspecialchars($package['name']); ?></strong> (ID: <?php echo htmlspecialchars($package_id); ?>)</p>
                    </div>
                </div>

                <?php if ($message): ?>
                    <div class="alert <?php echo $messageType == 'danger' ? 'alert-danger' : 'alert-success'; ?> py-3 rounded-3 border-0 shadow-sm d-flex align-items-center mb-4" role="alert">
                        <i class="fas <?php echo $messageType == 'danger' ? 'fa-exclamation-circle' : 'fa-check-circle'; ?> fs-4 me-3"></i>
                        <div><?php echo htmlspecialchars($message); ?></div>
                        <button type="button" class="btn-close ms-auto" data-bs-dismiss="alert"></button>
                    </div>
                <?php endif; ?>

                <div class="content-card p-0 overflow-hidden">
                    <div class="adm-tabbar" role="tablist">
                        <button class="tab-btn <?php echo $active_tab === 'listening' ? 'active' : ''; ?>" onclick="switchTab('listening')">
                            <i class="fas fa-headphones me-2"></i>Listening (<span id="count-listening"><?php echo count($current_selections['listening']); ?></span>)
                        </button>
                        <button class="tab-btn <?php echo $active_tab === 'reading' ? 'active' : ''; ?>" onclick="switchTab('reading')">
                            <i class="fas fa-book-open me-2"></i>Reading (<span id="count-reading"><?php echo count($current_selections['reading']); ?></span>)
                        </button>
                        <button class="tab-btn <?php echo $active_tab === 'writing' ? 'active' : ''; ?>" onclick="switchTab('writing')">
                            <i class="fas fa-pen-nib me-2"></i>Writing (<span id="count-writing"><?php echo count($current_selections['writing']); ?></span>)
                        </button>
                        <button class="tab-btn <?php echo $active_tab === 'speaking' ? 'active' : ''; ?>" onclick="switchTab('speaking')">
                            <i class="fas fa-microphone me-2"></i>Speaking (<span id="count-speaking"><?php echo count($current_selections['speaking']); ?></span>)
                        </button>
                    </div>

                    <div class="p-4">
                        <!-- LISTENING TAB -->
                        <div id="tab-listening" class="tab-pane" style="display: <?php echo $active_tab === 'listening' ? 'block' : 'none'; ?>;">
                            <form method="POST">
                                <?php echo csrf_field(); ?>
                                <input type="hidden" name="action" value="save_questions">
                                <input type="hidden" name="section" value="listening">
                                
                                <div class="sticky-toolbar d-flex justify-content-between align-items-center">
                                    <div class="text-muted small">Select questions from the Listening bank. (IELTS: 40 questions)</div>
                                    <button type="submit" class="btn btn-primary rounded-pill px-4"><i class="fas fa-save me-2"></i>Save Listening</button>
                                </div>
                                
                                <?php if(empty($listening_bank)): echo "<div class='text-muted'>No questions found in bank.</div>"; else: ?>
                                    <?php 
                                    $current_group = '';
                                    foreach ($listening_bank as $q): 
                                        $group = "Part " . $q['tipe_part'] . " - " . $q['audio_title'];
                                        if ($group !== $current_group):
                                            $current_group = $group;
                                            echo '<h6 class="pq-group">' . htmlspecialchars($group) . '</h6>';
                                        endif;
                                        $is_selected = in_array($q['id'], $current_selections['listening']);
                                    ?>
                                    <div class="question-row <?php echo $is_selected ? 'selected' : ''; ?>" onclick="toggleCheckbox('list-<?php echo $q['id']; ?>')">
                                        <div class="form-check d-flex align-items-center">
                                            <input class="form-check-input me-3" type="checkbox" name="questions[]" value="<?php echo $q['id']; ?>" id="list-<?php echo $q['id']; ?>" <?php echo $is_selected ? 'checked' : ''; ?> onclick="event.stopPropagation(); toggleRowClass(this);">
                                            <label class="form-check-label text-dark" for="list-<?php echo $q['id']; ?>" onclick="event.stopPropagation();">
                                                <span class="badge bg-secondary me-2">#<?php echo $q['id']; ?></span> 
                                                <?php echo htmlspecialchars(strip_tags($q['question_text'])) ?: '(Audio only question)'; ?>
                                            </label>
                                        </div>
                                    </div>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </form>
                        </div>

                        <!-- READING TAB -->
                        <div id="tab-reading" class="tab-pane" style="display: <?php echo $active_tab === 'reading' ? 'block' : 'none'; ?>;">
                            <form method="POST">
                                <?php echo csrf_field(); ?>
                                <input type="hidden" name="action" value="save_questions">
                                <input type="hidden" name="section" value="reading">
                                
                                <div class="sticky-toolbar d-flex justify-content-between align-items-center">
                                    <div class="text-muted small">Select questions from the Reading bank. (IELTS: 40 questions)</div>
                                    <button type="submit" class="btn btn-primary rounded-pill px-4"><i class="fas fa-save me-2"></i>Save Reading</button>
                                </div>
                                
                                <?php if(empty($reading_bank)): echo "<div class='text-muted'>No questions found in bank.</div>"; else: ?>
                                    <?php 
                                    $current_group = '';
                                    foreach ($reading_bank as $q): 
                                        $group = $q['judul'];
                                        if ($group !== $current_group):
                                            $current_group = $group;
                                            echo '<h6 class="pq-group"><i class="fas fa-file-alt me-2"></i>' . htmlspecialchars($group) . '</h6>';
                                        endif;
                                        $is_selected = in_array($q['id'], $current_selections['reading']);
                                    ?>
                                    <div class="question-row <?php echo $is_selected ? 'selected' : ''; ?>" onclick="toggleCheckbox('read-<?php echo $q['id']; ?>')">
                                        <div class="form-check d-flex align-items-center">
                                            <input class="form-check-input me-3" type="checkbox" name="questions[]" value="<?php echo $q['id']; ?>" id="read-<?php echo $q['id']; ?>" <?php echo $is_selected ? 'checked' : ''; ?> onclick="event.stopPropagation(); toggleRowClass(this);">
                                            <label class="form-check-label text-dark" for="read-<?php echo $q['id']; ?>" onclick="event.stopPropagation();">
                                                <span class="badge bg-secondary me-2">#<?php echo $q['id']; ?></span> 
                                                <?php echo htmlspecialchars(strip_tags($q['question_text'])); ?>
                                            </label>
                                        </div>
                                    </div>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </form>
                        </div>

                        <!-- WRITING TAB -->
                        <div id="tab-writing" class="tab-pane" style="display: <?php echo $active_tab === 'writing' ? 'block' : 'none'; ?>;">
                            <form method="POST">
                                <?php echo csrf_field(); ?>
                                <input type="hidden" name="action" value="save_questions">
                                <input type="hidden" name="section" value="writing">
                                
                                <div class="sticky-toolbar d-flex justify-content-between align-items-center">
                                    <div class="text-muted small">Select Writing prompts for this package. (IELTS: Task 1 + Task 2)</div>
                                    <button type="submit" class="btn btn-primary rounded-pill px-4"><i class="fas fa-save me-2"></i>Save Writing</button>
                                </div>
                                
                                <?php if(empty($writing_bank)): echo "<div class='text-muted'>No writing prompts found. <a href='manage_writing.php'>Create some first</a>.</div>"; else: ?>
                                    <?php 
                                    $current_type = '';
                                    foreach ($writing_bank as $q): 
                                        $type_label = 'Task ' . $q['task_number'];
                                        if ($type_label !== $current_type):
                                            $current_type = $type_label;
                                            echo '<h6 class="pq-group"><i class="fas fa-pen-nib me-2"></i>' . htmlspecialchars($type_label) . '</h6>';
                                        endif;
                                        $is_selected = in_array($q['id'], $current_selections['writing']);
                                    ?>
                                    <div class="question-row <?php echo $is_selected ? 'selected' : ''; ?>" onclick="toggleCheckbox('write-<?php echo $q['id']; ?>')">
                                        <div class="form-check d-flex align-items-center">
                                            <input class="form-check-input me-3" type="checkbox" name="questions[]" value="<?php echo $q['id']; ?>" id="write-<?php echo $q['id']; ?>" <?php echo $is_selected ? 'checked' : ''; ?> onclick="event.stopPropagation(); toggleRowClass(this);">
                                            <label class="form-check-label text-dark" for="write-<?php echo $q['id']; ?>" onclick="event.stopPropagation();">
                                                <span class="badge bg-secondary me-2">#<?php echo $q['id']; ?></span>
                                                <span class="badge bg-light text-dark border me-2"><?php echo htmlspecialchars($type_label); ?></span>
                                                <?php echo htmlspecialchars(substr(strip_tags($q['prompt_text']), 0, 100)); ?>
                                            </label>
                                        </div>
                                    </div>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </form>
                        </div>

                        <!-- SPEAKING TAB -->
                        <div id="tab-speaking" class="tab-pane" style="display: <?php echo $active_tab === 'speaking' ? 'block' : 'none'; ?>;">
                            <form method="POST">
                                <?php echo csrf_field(); ?>
                                <input type="hidden" name="action" value="save_questions">
                                <input type="hidden" name="section" value="speaking">
                                
                                <div class="sticky-toolbar d-flex justify-content-between align-items-center">
                                    <div class="text-muted small">Select Speaking topics for this package. (IELTS: Parts 1-3)</div>
                                    <button type="submit" class="btn btn-primary rounded-pill px-4"><i class="fas fa-save me-2"></i>Save Speaking</button>
                                </div>
                                
                                <?php if(empty($speaking_bank)): echo "<div class='text-muted'>No speaking topics found. <a href='manage_speaking.php'>Create some first</a>.</div>"; else: ?>
                                    <?php 
                                    $current_part = '';
                                    foreach ($speaking_bank as $q): 
                                        $part_label = 'Part ' . $q['part_number'];
                                        if ($part_label !== $current_part):
                                            $current_part = $part_label;
                                            echo '<h6 class="pq-group"><i class="fas fa-microphone me-2"></i>' . htmlspecialchars($part_label) . '</h6>';
                                        endif;
                                        $is_selected = in_array($q['id'], $current_selections['speaking']);
                                    ?>
                                    <div class="question-row <?php echo $is_selected ? 'selected' : ''; ?>" onclick="toggleCheckbox('speak-<?php echo $q['id']; ?>')">
                                        <div class="form-check d-flex align-items-center">
                                            <input class="form-check-input me-3" type="checkbox" name="questions[]" value="<?php echo $q['id']; ?>" id="speak-<?php echo $q['id']; ?>" <?php echo $is_selected ? 'checked' : ''; ?> onclick="event.stopPropagation(); toggleRowClass(this);">
                                            <label class="form-check-label text-dark" for="speak-<?php echo $q['id']; ?>" onclick="event.stopPropagation();">
                                                <span class="badge bg-secondary me-2">#<?php echo $q['id']; ?></span>
                                                <span class="badge bg-light text-dark border me-2"><?php echo htmlspecialchars($part_label); ?></span>
                                                <?php echo htmlspecialchars($q['topic'] ?: substr(strip_tags($q['prompt_text']), 0, 100)); ?>
                                            </label>
                                        </div>
                                    </div>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </form>
                        </div>
                    </div>
                </div>

            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        function switchTab(tabName) {
            // Update URL argument without page reload
            const url = new URL(window.location);
            url.searchParams.set('tab', tabName);
            window.history.pushState({}, '', url);

            // Hide all
            document.querySelectorAll('.tab-pane').forEach(el => el.style.display = 'none');
            document.querySelectorAll('.tab-btn').forEach(el => el.classList.remove('active'));
            
            // Show new
            document.getElementById('tab-' + tabName).style.display = 'block';
            document.querySelector(`.tab-btn[onclick="switchTab('${tabName}')"]`).classList.add('active');
        }

        // Handle Row Clicks for Checkboxes
        function toggleCheckbox(id) {
            const cb = document.getElementById(id);
            cb.checked = !cb.checked;
            toggleRowClass(cb);
            updateCounts();
        }

        function toggleRowClass(checkbox) {
            if (checkbox.checked) {
                checkbox.closest('.question-row').classList.add('selected');
            } else {
                checkbox.closest('.question-row').classList.remove('selected');
            }
            updateCounts();
        }

        function updateCounts() {
            // Count listening
            const listeningCount = document.querySelectorAll('#tab-listening input[type="checkbox"]:checked').length;
            document.getElementById('count-listening').textContent = listeningCount;
            
            // Count reading
            const readingCount = document.querySelectorAll('#tab-reading input[type="checkbox"]:checked').length;
            document.getElementById('count-reading').textContent = readingCount;

            // Count writing
            const writingCount = document.querySelectorAll('#tab-writing input[type="checkbox"]:checked').length;
            document.getElementById('count-writing').textContent = writingCount;

            // Count speaking
            const speakingCount = document.querySelectorAll('#tab-speaking input[type="checkbox"]:checked').length;
            document.getElementById('count-speaking').textContent = speakingCount;
        }

        // Initialize counts on load
        document.addEventListener('DOMContentLoaded', function() {
            updateCounts();
            
            // Prevent double triggering when clicking label directly
            document.querySelectorAll('.form-check-label').forEach(label => {
                label.addEventListener('click', function(e) {
                    const cb = document.getElementById(this.getAttribute('for'));
                    setTimeout(() => toggleRowClass(cb), 10);
                });
            });
        });
    </script>
</body>
</html>
