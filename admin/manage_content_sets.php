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

function mcsTableExists($conn, $table)
{
    try {
        $res = $conn->query("SHOW TABLES LIKE '" . $conn->real_escape_string($table) . "'");
        return $res && $res->num_rows > 0;
    } catch (Exception $e) {
        return false;
    }
}

$tablesReady = mcsTableExists($conn, 'content_sets')
    && mcsTableExists($conn, 'content_set_questions')
    && mcsTableExists($conn, 'package_content_schedule');
$hasTestPackages = mcsTableExists($conn, 'test_packages');

function mcsFetchListeningBank($conn) {
    $data = [];
    $res = $conn->query("
        SELECT q.id, q.question_text, q.question_number, q.audio_id,
               a.title AS audio_title, a.part_number AS tipe_part
        FROM ielts_listening_questions q
        JOIN ielts_audio a ON q.audio_id = a.id
        WHERE q.status = 'active'
        ORDER BY a.part_number ASC, a.id ASC, q.question_number ASC, q.id ASC
    ");
    if ($res) {
        while ($r = $res->fetch_assoc()) {
            $data[] = $r;
        }
    }
    return $data;
}

function mcsFetchReadingBank($conn) {
    $data = [];
    $res = $conn->query("
        SELECT q.id, q.question_text, q.question_number, q.passage_id, p.title AS judul
        FROM ielts_reading_questions q
        JOIN ielts_passages p ON q.passage_id = p.id
        WHERE q.status = 'active'
        ORDER BY p.passage_number ASC, p.id ASC, q.question_number ASC, q.id ASC
    ");
    if ($res) {
        while ($r = $res->fetch_assoc()) {
            $data[] = $r;
        }
    }
    return $data;
}

function mcsFetchWritingBank($conn) {
    $data = [];
    $res = $conn->query("SELECT id, task_number, prompt_text, topic_category FROM ielts_writing_prompts WHERE status = 'active' ORDER BY task_number ASC, id ASC");
    if ($res) {
        while ($r = $res->fetch_assoc()) {
            $data[] = $r;
        }
    }
    return $data;
}

function mcsFetchSpeakingBank($conn) {
    $data = [];
    $res = $conn->query("SELECT id, part_number, topic, prompt_text FROM ielts_speaking_prompts WHERE status = 'active' ORDER BY part_number ASC, id ASC");
    if ($res) {
        while ($r = $res->fetch_assoc()) {
            $data[] = $r;
        }
    }
    return $data;
}

function mcsValidDate($value) {
    $d = DateTime::createFromFormat('Y-m-d', $value);
    return $d && $d->format('Y-m-d') === $value;
}

function mcsContentSetExists($conn, $set_id) {
    $stmt = $conn->prepare("SELECT id FROM content_sets WHERE id = ?");
    $stmt->bind_param("i", $set_id);
    $stmt->execute();
    $found = $stmt->get_result()->num_rows > 0;
    $stmt->close();
    return $found;
}

function mcsGeneratePicks($listening_bank, $reading_bank, $writing_bank, $speaking_bank) {
    $picks = ['listening' => [], 'reading' => [], 'writing' => [], 'speaking' => []];

    // Listening: prefer whole audio groups (up to 10 audios x 4 questions), then fill to 40
    $audioGroups = [];
    foreach ($listening_bank as $q) {
        $aid = (int)($q['audio_id'] ?? 0);
        if (!isset($audioGroups[$aid])) $audioGroups[$aid] = [];
        $audioGroups[$aid][] = (int)$q['id'];
    }
    $used = [];
    $groupsTaken = 0;
    foreach ($audioGroups as $group) {
        if (count($group) >= 4 && $groupsTaken < 10) {
            $take = array_slice($group, 0, 4);
            foreach ($take as $qid) {
                $picks['listening'][] = $qid;
                $used[$qid] = true;
            }
            $groupsTaken++;
        }
    }
    if (count($picks['listening']) < 40) {
        foreach ($audioGroups as $group) {
            foreach ($group as $qid) {
                if (count($picks['listening']) >= 40) break 2;
                if (!isset($used[$qid])) {
                    $picks['listening'][] = $qid;
                    $used[$qid] = true;
                }
            }
        }
    }

    // Reading: first 40 active questions in bank order
    foreach ($reading_bank as $q) {
        if (count($picks['reading']) >= 40) break;
        $picks['reading'][] = (int)$q['id'];
    }

    // Writing: 1 Task 1 + 1 Task 2
    $task1 = null;
    $task2 = null;
    foreach ($writing_bank as $q) {
        $task = (int)($q['task_number'] ?? 0);
        if ($task === 1 && $task1 === null) $task1 = (int)$q['id'];
        if ($task === 2 && $task2 === null) $task2 = (int)$q['id'];
    }
    if ($task1 !== null) $picks['writing'][] = $task1;
    if ($task2 !== null) $picks['writing'][] = $task2;

    // Speaking: 1 per part (1, 2, 3)
    $byPart = [1 => null, 2 => null, 3 => null];
    foreach ($speaking_bank as $q) {
        $part = (int)($q['part_number'] ?? 0);
        if (isset($byPart[$part]) && $byPart[$part] === null) {
            $byPart[$part] = (int)$q['id'];
        }
    }
    foreach ([1, 2, 3] as $part) {
        if ($byPart[$part] !== null) $picks['speaking'][] = $byPart[$part];
    }

    return $picks;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!$tablesReady) {
        $message = "Content set tables are not ready. Please apply the schema first.";
        $messageType = "danger";
    } elseif (!csrf_verify()) {
        $message = "Invalid security token. Please refresh the page and try again.";
        $messageType = "danger";
    } else {
        $action = $_POST['action'] ?? '';

        if ($action === 'create_set' || $action === 'update_set') {
            $set_id = (int)($_POST['set_id'] ?? 0);
            $name = trim($_POST['name'] ?? '');
            $code = trim($_POST['code'] ?? '');
            $period_key = trim($_POST['period_key'] ?? '');
            $test_type = trim($_POST['test_type'] ?? 'academic');
            $status = trim($_POST['status'] ?? 'active');
            if (!in_array($test_type, ['academic', 'general'], true)) $test_type = 'academic';
            if (!in_array($status, ['draft', 'active', 'archived'], true)) $status = 'active';
            $codeVal = $code === '' ? null : $code;
            $periodVal = $period_key === '' ? null : $period_key;

            if ($name === '') {
                $message = "Set name is required.";
                $messageType = "danger";
            } elseif ($action === 'update_set' && $set_id > 0) {
                $stmt = $conn->prepare("UPDATE content_sets SET code = ?, name = ?, test_type = ?, period_key = ?, status = ? WHERE id = ?");
                $stmt->bind_param("sssssi", $codeVal, $name, $test_type, $periodVal, $status, $set_id);
                if ($stmt->execute()) {
                    $message = "Content set updated successfully.";
                    $messageType = "success";
                } else {
                    $message = "Failed to update content set: " . $conn->error;
                    $messageType = "danger";
                }
            } else {
                $stmt = $conn->prepare("INSERT INTO content_sets (code, name, test_type, period_key, status) VALUES (?, ?, ?, ?, ?)");
                $stmt->bind_param("sssss", $codeVal, $name, $test_type, $periodVal, $status);
                if ($stmt->execute()) {
                    $message = "Content set created successfully.";
                    $messageType = "success";
                } else {
                    $message = "Failed to create content set: " . $conn->error;
                    $messageType = "danger";
                }
            }
        } elseif ($action === 'save_questions') {
            $set_id = (int)($_POST['set_id'] ?? 0);
            $section = $_POST['section'] ?? '';
            $selected_questions = $_POST['questions'] ?? [];
            if ($set_id <= 0 || !mcsContentSetExists($conn, $set_id)) {
                $message = "Content set not found.";
                $messageType = "danger";
            } elseif (!in_array($section, ['listening', 'reading', 'writing', 'speaking'], true)) {
                $message = "Invalid section.";
                $messageType = "danger";
            } else {
                $conn->begin_transaction();
                try {
                    $stmt_del = $conn->prepare("DELETE FROM content_set_questions WHERE set_id = ? AND section = ?");
                    $stmt_del->bind_param("is", $set_id, $section);
                    $stmt_del->execute();

                    if (!empty($selected_questions)) {
                        $stmt_ins = $conn->prepare("INSERT INTO content_set_questions (set_id, section, question_id, sequence_num) VALUES (?, ?, ?, ?)");
                        $seq = 1;
                        foreach ($selected_questions as $qid) {
                            $qid_int = (int)$qid;
                            if ($qid_int <= 0) continue;
                            $stmt_ins->bind_param("isii", $set_id, $section, $qid_int, $seq);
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
        } elseif ($action === 'generate_set') {
            $set_id = (int)($_POST['set_id'] ?? 0);
            if ($set_id <= 0 || !mcsContentSetExists($conn, $set_id)) {
                $message = "Content set not found.";
                $messageType = "danger";
            } else {
                $picks = mcsGeneratePicks(
                    mcsFetchListeningBank($conn),
                    mcsFetchReadingBank($conn),
                    mcsFetchWritingBank($conn),
                    mcsFetchSpeakingBank($conn)
                );
                $totalPicks = 0;
                foreach ($picks as $list) $totalPicks += count($list);

                if ($totalPicks === 0) {
                    $message = "No active bank questions available to generate a set.";
                    $messageType = "danger";
                } else {
                    $conn->begin_transaction();
                    try {
                        $stmt_del = $conn->prepare("DELETE FROM content_set_questions WHERE set_id = ?");
                        $stmt_del->bind_param("i", $set_id);
                        $stmt_del->execute();

                        $stmt_ins = $conn->prepare("INSERT INTO content_set_questions (set_id, section, question_id, sequence_num) VALUES (?, ?, ?, ?)");
                        foreach ($picks as $section => $list) {
                            $seq = 1;
                            foreach ($list as $qid) {
                                $qid_int = (int)$qid;
                                $stmt_ins->bind_param("isii", $set_id, $section, $qid_int, $seq);
                                $stmt_ins->execute();
                                $seq++;
                            }
                        }
                        $conn->commit();
                        $message = "Generated set: Listening " . count($picks['listening']) . ", Reading " . count($picks['reading']) . ", Writing " . count($picks['writing']) . ", Speaking " . count($picks['speaking']) . ". You can edit selections below.";
                        $messageType = "success";
                    } catch (Exception $e) {
                        $conn->rollback();
                        $message = "Failed to generate set: " . $e->getMessage();
                        $messageType = "danger";
                    }
                }
            }
        } elseif ($action === 'add_schedule') {
            $package_id = trim($_POST['package_id'] ?? '');
            $set_id = (int)($_POST['set_id'] ?? 0);
            $period_start = trim($_POST['period_start'] ?? '');
            $period_end = trim($_POST['period_end'] ?? '');
            $priority = (int)($_POST['priority'] ?? 0);

            if ($package_id === '' || $set_id <= 0) {
                $message = "Package and content set are required.";
                $messageType = "danger";
            } elseif (!mcsValidDate($period_start) || !mcsValidDate($period_end)) {
                $message = "Period dates must be valid YYYY-MM-DD dates.";
                $messageType = "danger";
            } elseif ($period_start > $period_end) {
                $message = "Period end must be on or after period start.";
                $messageType = "danger";
            } elseif (!mcsContentSetExists($conn, $set_id)) {
                $message = "Content set not found.";
                $messageType = "danger";
            } else {
                $stmt = $conn->prepare("INSERT INTO package_content_schedule (package_id, set_id, period_start, period_end, priority) VALUES (?, ?, ?, ?, ?)");
                $stmt->bind_param("sissi", $package_id, $set_id, $period_start, $period_end, $priority);
                if ($stmt->execute()) {
                    $message = "Schedule added successfully.";
                    $messageType = "success";
                } else {
                    $message = "Failed to add schedule: " . $conn->error;
                    $messageType = "danger";
                }
            }
        } elseif ($action === 'delete_schedule') {
            $schedule_id = (int)($_POST['schedule_id'] ?? 0);
            if ($schedule_id > 0) {
                $stmt = $conn->prepare("DELETE FROM package_content_schedule WHERE id = ?");
                $stmt->bind_param("i", $schedule_id);
                if ($stmt->execute()) {
                    $message = "Schedule deleted.";
                    $messageType = "success";
                } else {
                    $message = "Failed to delete schedule: " . $conn->error;
                    $messageType = "danger";
                }
            }
        }
    }
}

$active_set_id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
$edit_id = isset($_GET['edit']) ? (int)$_GET['edit'] : 0;
$active_tab = $_GET['tab'] ?? 'listening';
if (!in_array($active_tab, ['listening', 'reading', 'writing', 'speaking'], true)) {
    $active_tab = 'listening';
}

$sets = [];
$edit_set = null;
$active_set = null;
$current_selections = ['listening' => [], 'reading' => [], 'writing' => [], 'speaking' => []];
$packages = [];
$schedules = [];
$listening_bank = [];
$reading_bank = [];
$writing_bank = [];
$speaking_bank = [];

if ($tablesReady) {
    $res = $conn->query("
        SELECT cs.*,
            (SELECT COUNT(*) FROM content_set_questions q WHERE q.set_id = cs.id AND q.section = 'listening') AS c_listening,
            (SELECT COUNT(*) FROM content_set_questions q WHERE q.set_id = cs.id AND q.section = 'reading') AS c_reading,
            (SELECT COUNT(*) FROM content_set_questions q WHERE q.set_id = cs.id AND q.section = 'writing') AS c_writing,
            (SELECT COUNT(*) FROM content_set_questions q WHERE q.set_id = cs.id AND q.section = 'speaking') AS c_speaking
        FROM content_sets cs
        ORDER BY cs.id DESC
    ");
    if ($res) {
        while ($row = $res->fetch_assoc()) $sets[] = $row;
    }

    foreach ($sets as $row) {
        if ($edit_id > 0 && (int)$row['id'] === $edit_id) $edit_set = $row;
        if ($active_set_id > 0 && (int)$row['id'] === $active_set_id) $active_set = $row;
    }

    if ($active_set) {
        $stmt_sel = $conn->prepare("SELECT section, question_id FROM content_set_questions WHERE set_id = ? ORDER BY sequence_num ASC, id ASC");
        $stmt_sel->bind_param("i", $active_set_id);
        $stmt_sel->execute();
        $res_sel = $stmt_sel->get_result();
        while ($row = $res_sel->fetch_assoc()) {
            if (isset($current_selections[$row['section']])) {
                $current_selections[$row['section']][] = (int)$row['question_id'];
            }
        }

        $listening_bank = mcsFetchListeningBank($conn);
        $reading_bank = mcsFetchReadingBank($conn);
        $writing_bank = mcsFetchWritingBank($conn);
        $speaking_bank = mcsFetchSpeakingBank($conn);
    }

    if ($hasTestPackages) {
        $res = $conn->query("SELECT id, name, status FROM test_packages ORDER BY priority DESC, id ASC");
        if ($res) {
            while ($row = $res->fetch_assoc()) $packages[] = $row;
        }
    }

    $res = $conn->query("SELECT pcs.*, cs.name AS set_name, cs.status AS set_status FROM package_content_schedule pcs LEFT JOIN content_sets cs ON cs.id = pcs.set_id ORDER BY pcs.period_start DESC, pcs.priority DESC, pcs.id DESC");
    if ($res) {
        while ($row = $res->fetch_assoc()) $schedules[] = $row;
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Content Sets - <?php echo htmlspecialchars($website_title); ?> Admin</title>
    <?php echo getFaviconHTML(); ?>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link href="../includes/ielts-theme.css" rel="stylesheet">
    <?php include __DIR__ . "/../includes/theme_loader.php"; ?>
    <style>
        html, body { overflow-x: clip; }
        body { background: var(--bg-body); font-family: var(--font-primary); }

        .content-sets-page {
            --adm-surface: var(--bg-card);
            --adm-line: var(--border-color);
            --adm-line-soft: var(--border-light);
            --adm-ink: var(--gray-900);
            --adm-ink-2: var(--gray-600);
            --adm-muted: var(--gray-500);
            --adm-accent: var(--ielts-primary-strong);
            --adm-accent-hover: var(--ielts-primary-strong-hover);
            --adm-on-accent: var(--bg-card);
            --adm-radius: var(--radius-lg);
            --adm-danger-bg: #FEF2F2;
            --adm-danger-ink: #B91C1C;
            --adm-success-bg: #ECFDF5;
            --adm-success-ink: #047857;
        }

        .content-sets-page .main-content { margin-left: 16.66667%; padding: 2rem 2.25rem 2.75rem; min-height: 100vh; }
        @media (max-width: 768px) { .content-sets-page .main-content { margin-left: 0; padding: 1rem; padding-top: 5rem; } }

        .content-sets-page .adm-head { display: flex; align-items: flex-end; justify-content: space-between; gap: 1.25rem; flex-wrap: wrap; margin-bottom: 1.4rem; }
        .content-sets-page .adm-eyebrow { margin: 0 0 0.35rem; font-size: 0.7rem; font-weight: 700; letter-spacing: 0.14em; text-transform: uppercase; color: var(--adm-accent); }
        .content-sets-page .adm-title { margin: 0; font-family: var(--font-display); font-size: clamp(1.6rem, 2.8vw, 2rem); font-weight: 800; letter-spacing: -0.02em; line-height: 1.05; color: var(--adm-ink); }
        .content-sets-page .adm-sub { margin: 0.5rem 0 0; color: var(--adm-muted); font-size: 0.9rem; }

        .content-sets-page .content-card { background: var(--adm-surface); border: 1px solid var(--adm-line); border-radius: var(--adm-radius); overflow: hidden; box-shadow: var(--shadow-xs); margin-bottom: 1.25rem; }
        .content-sets-page .card-pad { padding: 1.25rem 1.35rem; }
        .content-sets-page .card-head { padding: 1rem 1.35rem; border-bottom: 1px solid var(--adm-line-soft); display: flex; justify-content: space-between; align-items: center; gap: 1rem; flex-wrap: wrap; }
        .content-sets-page .card-head h5 { margin: 0; font-family: var(--font-display); font-size: 1rem; font-weight: 700; color: var(--adm-ink); }

        .content-sets-page .adm-tabbar { display: flex; flex-wrap: wrap; gap: 0.35rem; padding: 1rem 1.15rem; border-bottom: 1px solid var(--adm-line-soft); }
        .content-sets-page .tab-btn { display: inline-flex; align-items: center; gap: 0.35rem; padding: 0.45rem 0.75rem; border: 1px solid var(--adm-line); border-radius: 9px; background: var(--adm-surface); color: var(--adm-ink-2); font-size: 0.8rem; font-weight: 600; }
        .content-sets-page .tab-btn:hover { background: var(--gray-50); color: var(--adm-ink); }
        .content-sets-page .tab-btn.active { background: var(--adm-accent); border-color: var(--adm-accent); color: var(--adm-on-accent); }

        .content-sets-page .sticky-toolbar { position: sticky; top: 0; background: var(--adm-surface); z-index: 10; border: 1px solid var(--adm-line); border-radius: 12px; padding: 0.75rem 0.95rem; margin-bottom: 1.15rem; display: flex; justify-content: space-between; align-items: center; gap: 1rem; flex-wrap: wrap; }

        .content-sets-page .pq-group { font-family: var(--font-display); font-size: 0.82rem; font-weight: 700; color: var(--adm-ink); margin: 1.1rem 0 0.6rem; padding-bottom: 0.45rem; border-bottom: 1px solid var(--adm-line-soft); }
        .content-sets-page .question-row { transition: background-color 0.15s var(--ease-out), border-color 0.15s var(--ease-out); border-radius: 10px; margin-bottom: 0.45rem; padding: 0.65rem 0.9rem; border: 1px solid var(--adm-line); background: var(--adm-surface); }
        .content-sets-page .question-row:hover { background: var(--gray-50); cursor: pointer; }
        .content-sets-page .question-row.selected { background: var(--ielts-primary-subtle); border-color: var(--ielts-primary); }
        .content-sets-page .form-check-input { cursor: pointer; accent-color: var(--adm-accent); width: 1.05em; height: 1.05em; margin-top: 0; }
        .content-sets-page .form-check-label { cursor: pointer; width: 100%; display: block; margin: 0; font-size: 0.86rem; color: var(--adm-ink-2) !important; line-height: 1.45; }
        .content-sets-page .badge.bg-secondary { background: var(--gray-100) !important; color: var(--adm-ink-2) !important; font-weight: 700; }
        .content-sets-page .badge.bg-light { background: var(--gray-50) !important; color: var(--adm-ink-2) !important; border-color: var(--adm-line) !important; }

        .content-sets-page .form-label { font-size: 0.78rem; font-weight: 700; color: var(--adm-ink-2); text-transform: uppercase; letter-spacing: 0.05em; }
        .content-sets-page .form-control, .content-sets-page .form-select { border-radius: 9px; border-color: var(--adm-line); font-size: 0.86rem; }
        .content-sets-page .btn { border-radius: 10px; font-weight: 600; font-size: 0.84rem; }
        .content-sets-page .btn-primary { background: var(--adm-accent); border-color: var(--adm-accent); color: var(--adm-on-accent); }
        .content-sets-page .btn-primary:hover { background: var(--adm-accent-hover); border-color: var(--adm-accent-hover); color: var(--adm-on-accent); }

        .content-sets-page .alert { border-radius: 12px; border: 1px solid transparent; font-size: 0.86rem; }
        .content-sets-page .alert-danger { background: var(--adm-danger-bg); color: var(--adm-danger-ink); }
        .content-sets-page .alert-success { background: var(--adm-success-bg); color: var(--adm-success-ink); }
        .content-sets-page .table { font-size: 0.84rem; }
        .content-sets-page table.table thead th { font-size: 0.7rem; text-transform: uppercase; letter-spacing: 0.06em; color: var(--adm-muted); border-bottom-color: var(--adm-line); }
        .content-sets-page table.table td { vertical-align: middle; border-color: var(--adm-line-soft); }
        .content-sets-page .status-pill { display: inline-block; padding: 0.15rem 0.5rem; border-radius: 999px; font-size: 0.7rem; font-weight: 700; }
        .content-sets-page .status-active { background: var(--adm-success-bg); color: var(--adm-success-ink); }
        .content-sets-page .status-draft { background: var(--gray-100); color: var(--adm-ink-2); }
        .content-sets-page .status-archived { background: #FEF3C7; color: #92400E; }

        @media (max-width: 640px) {
            .content-sets-page .adm-tabbar { padding: 0.8rem; }
            .content-sets-page .tab-btn { flex: 1 1 calc(50% - 0.35rem); justify-content: center; }
        }
        @media (prefers-reduced-motion: reduce) {
            .content-sets-page .question-row { transition: none; }
        }
    </style>
</head>
<body class="content-sets-page">
    <div class="container-fluid p-0">
        <div class="row g-0">
            <?php include 'sidebar.php'; ?>

            <div class="col-md-10 offset-md-2 main-content">
                <div class="adm-head">
                    <div>
                        <p class="adm-eyebrow">Content management &middot; Rotation</p>
                        <h1 class="adm-title">Content sets</h1>
                        <p class="adm-sub">Group questions into rotatable sets and schedule them per package by period.</p>
                    </div>
                    <?php if (!$tablesReady): ?>
                        <a href="apply_content_set_schema.php" class="btn btn-primary rounded-pill px-4"><i class="fas fa-database me-2"></i>Apply Schema</a>
                    <?php endif; ?>
                </div>

                <?php if ($message): ?>
                    <div class="alert <?php echo $messageType == 'danger' ? 'alert-danger' : 'alert-success'; ?> py-3 rounded-3 border-0 shadow-sm d-flex align-items-center mb-4" role="alert">
                        <i class="fas <?php echo $messageType == 'danger' ? 'fa-exclamation-circle' : 'fa-check-circle'; ?> fs-4 me-3"></i>
                        <div><?php echo htmlspecialchars($message); ?></div>
                        <button type="button" class="btn-close ms-auto" data-bs-dismiss="alert"></button>
                    </div>
                <?php endif; ?>

                <?php if (!$tablesReady): ?>
                    <div class="content-card">
                        <div class="card-pad">
                            <p class="mb-2 fw-semibold">Content set tables are not installed yet.</p>
                            <p class="text-muted mb-3">Run the admin-only schema script to create <code>content_sets</code>, <code>content_set_questions</code>, <code>package_content_schedule</code>, and the <code>test_sessions.set_id</code> column.</p>
                            <a href="apply_content_set_schema.php" class="btn btn-primary rounded-pill px-4"><i class="fas fa-database me-2"></i>Go to Apply Schema</a>
                        </div>
                    </div>
                <?php else: ?>

                    <?php if ($active_set): ?>
                        <div class="content-card">
                            <div class="card-head">
                                <div>
                                    <a href="manage_content_sets.php" class="text-decoration-none small text-muted d-inline-block mb-1"><i class="fas fa-arrow-left me-1"></i> Back to Content Sets</a>
                                    <h5>Questions in: <?php echo htmlspecialchars($active_set['name']); ?></h5>
                                    <div class="small text-muted">
                                        ID #<?php echo (int)$active_set['id']; ?>
                                        <?php if (!empty($active_set['code'])): ?>&middot; Code: <?php echo htmlspecialchars($active_set['code']); ?><?php endif; ?>
                                        <?php if (!empty($active_set['period_key'])): ?>&middot; Period: <?php echo htmlspecialchars($active_set['period_key']); ?><?php endif; ?>
                                        &middot; Status: <?php echo htmlspecialchars($active_set['status']); ?>
                                    </div>
                                </div>
                                <form method="POST" onsubmit="return confirm('Generate picks from the active bank? This replaces all existing questions in this set.');">
                                    <?php echo csrf_field(); ?>
                                    <input type="hidden" name="action" value="generate_set">
                                    <input type="hidden" name="set_id" value="<?php echo (int)$active_set['id']; ?>">
                                    <button type="submit" class="btn btn-primary rounded-pill px-3"><i class="fas fa-wand-magic-sparkles me-2"></i>Generate set</button>
                                </form>
                            </div>

                            <div class="adm-tabbar" role="tablist">
                                <button type="button" class="tab-btn <?php echo $active_tab === 'listening' ? 'active' : ''; ?>" onclick="switchTab('listening')">
                                    <i class="fas fa-headphones me-2"></i>Listening (<span id="count-listening"><?php echo count($current_selections['listening']); ?></span>)
                                </button>
                                <button type="button" class="tab-btn <?php echo $active_tab === 'reading' ? 'active' : ''; ?>" onclick="switchTab('reading')">
                                    <i class="fas fa-book-open me-2"></i>Reading (<span id="count-reading"><?php echo count($current_selections['reading']); ?></span>)
                                </button>
                                <button type="button" class="tab-btn <?php echo $active_tab === 'writing' ? 'active' : ''; ?>" onclick="switchTab('writing')">
                                    <i class="fas fa-pen-nib me-2"></i>Writing (<span id="count-writing"><?php echo count($current_selections['writing']); ?></span>)
                                </button>
                                <button type="button" class="tab-btn <?php echo $active_tab === 'speaking' ? 'active' : ''; ?>" onclick="switchTab('speaking')">
                                    <i class="fas fa-microphone me-2"></i>Speaking (<span id="count-speaking"><?php echo count($current_selections['speaking']); ?></span>)
                                </button>
                            </div>

                            <div class="card-pad">
                                <!-- LISTENING TAB -->
                                <div id="tab-listening" class="tab-pane" style="display: <?php echo $active_tab === 'listening' ? 'block' : 'none'; ?>;">
                                    <form method="POST">
                                        <?php echo csrf_field(); ?>
                                        <input type="hidden" name="action" value="save_questions">
                                        <input type="hidden" name="section" value="listening">
                                        <input type="hidden" name="set_id" value="<?php echo (int)$active_set['id']; ?>">
                                        <div class="sticky-toolbar">
                                            <div class="text-muted small">Select questions from the Listening bank. (IELTS: 40 questions, grouped by audio)</div>
                                            <button type="submit" class="btn btn-primary rounded-pill px-4"><i class="fas fa-save me-2"></i>Save Listening</button>
                                        </div>
                                        <?php if (empty($listening_bank)): ?>
                                            <div class="text-muted">No questions found in bank.</div>
                                        <?php else: ?>
                                            <?php $current_group = ''; foreach ($listening_bank as $q):
                                                $group = "Part " . $q['tipe_part'] . " - " . $q['audio_title'];
                                                if ($group !== $current_group):
                                                    $current_group = $group; ?>
                                                    <h6 class="pq-group"><?php echo htmlspecialchars($group); ?></h6>
                                                <?php endif;
                                                $is_selected = in_array((int)$q['id'], $current_selections['listening'], true); ?>
                                                <div class="question-row <?php echo $is_selected ? 'selected' : ''; ?>" onclick="toggleCheckbox('list-<?php echo (int)$q['id']; ?>')">
                                                    <div class="form-check d-flex align-items-center">
                                                        <input class="form-check-input me-3" type="checkbox" name="questions[]" value="<?php echo (int)$q['id']; ?>" id="list-<?php echo (int)$q['id']; ?>" <?php echo $is_selected ? 'checked' : ''; ?> onclick="event.stopPropagation(); toggleRowClass(this);">
                                                        <label class="form-check-label text-dark" for="list-<?php echo (int)$q['id']; ?>" onclick="event.stopPropagation();">
                                                            <span class="badge bg-secondary me-2">#<?php echo (int)$q['id']; ?></span>
                                                            <?php echo htmlspecialchars(strip_tags($q['question_text'] ?? '')) ?: '(Audio only question)'; ?>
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
                                        <input type="hidden" name="set_id" value="<?php echo (int)$active_set['id']; ?>">
                                        <div class="sticky-toolbar">
                                            <div class="text-muted small">Select questions from the Reading bank. (IELTS: 40 questions)</div>
                                            <button type="submit" class="btn btn-primary rounded-pill px-4"><i class="fas fa-save me-2"></i>Save Reading</button>
                                        </div>
                                        <?php if (empty($reading_bank)): ?>
                                            <div class="text-muted">No questions found in bank.</div>
                                        <?php else: ?>
                                            <?php $current_group = ''; foreach ($reading_bank as $q):
                                                $group = $q['judul'];
                                                if ($group !== $current_group):
                                                    $current_group = $group; ?>
                                                    <h6 class="pq-group"><i class="fas fa-file-alt me-2"></i><?php echo htmlspecialchars($group); ?></h6>
                                                <?php endif;
                                                $is_selected = in_array((int)$q['id'], $current_selections['reading'], true); ?>
                                                <div class="question-row <?php echo $is_selected ? 'selected' : ''; ?>" onclick="toggleCheckbox('read-<?php echo (int)$q['id']; ?>')">
                                                    <div class="form-check d-flex align-items-center">
                                                        <input class="form-check-input me-3" type="checkbox" name="questions[]" value="<?php echo (int)$q['id']; ?>" id="read-<?php echo (int)$q['id']; ?>" <?php echo $is_selected ? 'checked' : ''; ?> onclick="event.stopPropagation(); toggleRowClass(this);">
                                                        <label class="form-check-label text-dark" for="read-<?php echo (int)$q['id']; ?>" onclick="event.stopPropagation();">
                                                            <span class="badge bg-secondary me-2">#<?php echo (int)$q['id']; ?></span>
                                                            <?php echo htmlspecialchars(strip_tags($q['question_text'] ?? '')); ?>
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
                                        <input type="hidden" name="set_id" value="<?php echo (int)$active_set['id']; ?>">
                                        <div class="sticky-toolbar">
                                            <div class="text-muted small">Select Writing prompts for this set. (IELTS: Task 1 + Task 2)</div>
                                            <button type="submit" class="btn btn-primary rounded-pill px-4"><i class="fas fa-save me-2"></i>Save Writing</button>
                                        </div>
                                        <?php if (empty($writing_bank)): ?>
                                            <div class="text-muted">No writing prompts found. <a href="manage_writing.php">Create some first</a>.</div>
                                        <?php else: ?>
                                            <?php $current_type = ''; foreach ($writing_bank as $q):
                                                $type_label = 'Task ' . $q['task_number'];
                                                if ($type_label !== $current_type):
                                                    $current_type = $type_label; ?>
                                                    <h6 class="pq-group"><i class="fas fa-pen-nib me-2"></i><?php echo htmlspecialchars($type_label); ?></h6>
                                                <?php endif;
                                                $is_selected = in_array((int)$q['id'], $current_selections['writing'], true); ?>
                                                <div class="question-row <?php echo $is_selected ? 'selected' : ''; ?>" onclick="toggleCheckbox('write-<?php echo (int)$q['id']; ?>')">
                                                    <div class="form-check d-flex align-items-center">
                                                        <input class="form-check-input me-3" type="checkbox" name="questions[]" value="<?php echo (int)$q['id']; ?>" id="write-<?php echo (int)$q['id']; ?>" <?php echo $is_selected ? 'checked' : ''; ?> onclick="event.stopPropagation(); toggleRowClass(this);">
                                                        <label class="form-check-label text-dark" for="write-<?php echo (int)$q['id']; ?>" onclick="event.stopPropagation();">
                                                            <span class="badge bg-secondary me-2">#<?php echo (int)$q['id']; ?></span>
                                                            <span class="badge bg-light text-dark border me-2"><?php echo htmlspecialchars($type_label); ?></span>
                                                            <?php echo htmlspecialchars(substr(strip_tags($q['prompt_text'] ?? ''), 0, 100)); ?>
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
                                        <input type="hidden" name="set_id" value="<?php echo (int)$active_set['id']; ?>">
                                        <div class="sticky-toolbar">
                                            <div class="text-muted small">Select Speaking topics for this set. (IELTS: Parts 1-3)</div>
                                            <button type="submit" class="btn btn-primary rounded-pill px-4"><i class="fas fa-save me-2"></i>Save Speaking</button>
                                        </div>
                                        <?php if (empty($speaking_bank)): ?>
                                            <div class="text-muted">No speaking topics found. <a href="manage_speaking.php">Create some first</a>.</div>
                                        <?php else: ?>
                                            <?php $current_part = ''; foreach ($speaking_bank as $q):
                                                $part_label = 'Part ' . $q['part_number'];
                                                if ($part_label !== $current_part):
                                                    $current_part = $part_label; ?>
                                                    <h6 class="pq-group"><i class="fas fa-microphone me-2"></i><?php echo htmlspecialchars($part_label); ?></h6>
                                                <?php endif;
                                                $is_selected = in_array((int)$q['id'], $current_selections['speaking'], true); ?>
                                                <div class="question-row <?php echo $is_selected ? 'selected' : ''; ?>" onclick="toggleCheckbox('speak-<?php echo (int)$q['id']; ?>')">
                                                    <div class="form-check d-flex align-items-center">
                                                        <input class="form-check-input me-3" type="checkbox" name="questions[]" value="<?php echo (int)$q['id']; ?>" id="speak-<?php echo (int)$q['id']; ?>" <?php echo $is_selected ? 'checked' : ''; ?> onclick="event.stopPropagation(); toggleRowClass(this);">
                                                        <label class="form-check-label text-dark" for="speak-<?php echo (int)$q['id']; ?>" onclick="event.stopPropagation();">
                                                            <span class="badge bg-secondary me-2">#<?php echo (int)$q['id']; ?></span>
                                                            <span class="badge bg-light text-dark border me-2"><?php echo htmlspecialchars($part_label); ?></span>
                                                            <?php echo htmlspecialchars($q['topic'] ?: substr(strip_tags($q['prompt_text'] ?? ''), 0, 100)); ?>
                                                        </label>
                                                    </div>
                                                </div>
                                            <?php endforeach; ?>
                                        <?php endif; ?>
                                    </form>
                                </div>
                            </div>
                        </div>
                    <?php endif; ?>

                    <div class="content-card">
                        <div class="card-head">
                            <h5><i class="fas fa-layer-group me-2"></i>Content sets (<?php echo count($sets); ?>)</h5>
                        </div>
                        <div class="table-responsive">
                            <table class="table mb-0">
                                <thead>
                                    <tr>
                                        <th>ID</th>
                                        <th>Name</th>
                                        <th>Code</th>
                                        <th>Period Key</th>
                                        <th>Type</th>
                                        <th>Status</th>
                                        <th>L / R / W / S</th>
                                        <th class="text-end">Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (empty($sets)): ?>
                                        <tr><td colspan="8" class="text-center text-muted py-4">No content sets yet. Create one below.</td></tr>
                                    <?php else: ?>
                                        <?php foreach ($sets as $s): ?>
                                            <tr>
                                                <td class="fw-bold">#<?php echo (int)$s['id']; ?></td>
                                                <td class="fw-semibold"><?php echo htmlspecialchars($s['name']); ?></td>
                                                <td><?php echo htmlspecialchars($s['code'] ?? '-'); ?></td>
                                                <td><?php echo htmlspecialchars($s['period_key'] ?? '-'); ?></td>
                                                <td><?php echo htmlspecialchars($s['test_type']); ?></td>
                                                <td><span class="status-pill status-<?php echo htmlspecialchars($s['status']); ?>"><?php echo htmlspecialchars($s['status']); ?></span></td>
                                                <td class="text-nowrap"><?php echo (int)$s['c_listening']; ?> / <?php echo (int)$s['c_reading']; ?> / <?php echo (int)$s['c_writing']; ?> / <?php echo (int)$s['c_speaking']; ?></td>
                                                <td class="text-end text-nowrap">
                                                    <a href="manage_content_sets.php?id=<?php echo (int)$s['id']; ?>" class="btn btn-sm btn-primary rounded-pill px-3"><i class="fas fa-list-check me-1"></i>Questions</a>
                                                    <a href="manage_content_sets.php?edit=<?php echo (int)$s['id']; ?>" class="btn btn-sm btn-outline-secondary rounded-pill px-3"><i class="fas fa-pen me-1"></i>Edit</a>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>

                    <div class="content-card">
                        <div class="card-head">
                            <h5><i class="fas fa-circle-plus me-2"></i><?php echo $edit_set ? 'Edit content set #' . (int)$edit_set['id'] : 'Create content set'; ?></h5>
                            <?php if ($edit_set): ?>
                                <a href="manage_content_sets.php" class="btn btn-sm btn-outline-secondary rounded-pill px-3">Cancel edit</a>
                            <?php endif; ?>
                        </div>
                        <div class="card-pad">
                            <form method="POST">
                                <?php echo csrf_field(); ?>
                                <input type="hidden" name="action" value="<?php echo $edit_set ? 'update_set' : 'create_set'; ?>">
                                <?php if ($edit_set): ?>
                                    <input type="hidden" name="set_id" value="<?php echo (int)$edit_set['id']; ?>">
                                <?php endif; ?>
                                <div class="row g-3">
                                    <div class="col-md-4">
                                        <label class="form-label" for="cs-name">Name</label>
                                        <input type="text" class="form-control" id="cs-name" name="name" required maxlength="150" value="<?php echo htmlspecialchars($edit_set['name'] ?? ''); ?>">
                                    </div>
                                    <div class="col-md-3">
                                        <label class="form-label" for="cs-code">Code (optional)</label>
                                        <input type="text" class="form-control" id="cs-code" name="code" maxlength="64" value="<?php echo htmlspecialchars($edit_set['code'] ?? ''); ?>">
                                    </div>
                                    <div class="col-md-2">
                                        <label class="form-label" for="cs-period">Period key (optional)</label>
                                        <input type="text" class="form-control" id="cs-period" name="period_key" maxlength="20" placeholder="e.g. 2026-01" value="<?php echo htmlspecialchars($edit_set['period_key'] ?? ''); ?>">
                                    </div>
                                    <div class="col-md-2">
                                        <label class="form-label" for="cs-type">Test type</label>
                                        <select class="form-select" id="cs-type" name="test_type">
                                            <option value="academic" <?php echo (($edit_set['test_type'] ?? '') === 'academic') ? 'selected' : ''; ?>>academic</option>
                                            <option value="general" <?php echo (($edit_set['test_type'] ?? '') === 'general') ? 'selected' : ''; ?>>general</option>
                                        </select>
                                    </div>
                                    <div class="col-md-1">
                                        <label class="form-label" for="cs-status">Status</label>
                                        <select class="form-select" id="cs-status" name="status">
                                            <?php foreach (['draft', 'active', 'archived'] as $st): ?>
                                                <option value="<?php echo $st; ?>" <?php echo (($edit_set['status'] ?? 'active') === $st) ? 'selected' : ''; ?>><?php echo $st; ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                </div>
                                <div class="mt-3">
                                    <button type="submit" class="btn btn-primary rounded-pill px-4"><i class="fas fa-save me-2"></i><?php echo $edit_set ? 'Update set' : 'Create set'; ?></button>
                                </div>
                            </form>
                        </div>
                    </div>

                    <div class="content-card">
                        <div class="card-head">
                            <h5><i class="fas fa-calendar-days me-2"></i>Package rotation schedule</h5>
                        </div>
                        <div class="card-pad">
                            <form method="POST" class="mb-4">
                                <?php echo csrf_field(); ?>
                                <input type="hidden" name="action" value="add_schedule">
                                <div class="row g-3">
                                    <div class="col-md-4">
                                        <label class="form-label" for="sch-package">Package</label>
                                        <select class="form-select" id="sch-package" name="package_id" required>
                                            <option value="">-- Select package --</option>
                                            <?php foreach ($packages as $p): ?>
                                                <option value="<?php echo htmlspecialchars($p['id']); ?>"><?php echo htmlspecialchars($p['name']); ?> (<?php echo htmlspecialchars($p['id']); ?>)</option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                    <div class="col-md-3">
                                        <label class="form-label" for="sch-set">Content set</label>
                                        <select class="form-select" id="sch-set" name="set_id" required>
                                            <option value="">-- Select set --</option>
                                            <?php foreach ($sets as $s): ?>
                                                <option value="<?php echo (int)$s['id']; ?>">#<?php echo (int)$s['id']; ?> - <?php echo htmlspecialchars($s['name']); ?> (<?php echo htmlspecialchars($s['status']); ?>)</option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                    <div class="col-md-2">
                                        <label class="form-label" for="sch-start">Period start</label>
                                        <input type="date" class="form-control" id="sch-start" name="period_start" required>
                                    </div>
                                    <div class="col-md-2">
                                        <label class="form-label" for="sch-end">Period end</label>
                                        <input type="date" class="form-control" id="sch-end" name="period_end" required>
                                    </div>
                                    <div class="col-md-1">
                                        <label class="form-label" for="sch-priority">Priority</label>
                                        <input type="number" class="form-control" id="sch-priority" name="priority" value="0">
                                    </div>
                                </div>
                                <div class="mt-3">
                                    <button type="submit" class="btn btn-primary rounded-pill px-4"><i class="fas fa-plus me-2"></i>Add schedule</button>
                                </div>
                            </form>

                            <div class="table-responsive">
                                <table class="table mb-0">
                                    <thead>
                                        <tr>
                                            <th>ID</th>
                                            <th>Package</th>
                                            <th>Content Set</th>
                                            <th>Period</th>
                                            <th>Priority</th>
                                            <th class="text-end">Action</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php if (empty($schedules)): ?>
                                            <tr><td colspan="6" class="text-center text-muted py-4">No schedules yet.</td></tr>
                                        <?php else: ?>
                                            <?php foreach ($schedules as $sch): ?>
                                                <tr>
                                                    <td class="fw-bold">#<?php echo (int)$sch['id']; ?></td>
                                                    <td><?php echo htmlspecialchars($sch['package_id']); ?></td>
                                                    <td>
                                                        <?php if (!empty($sch['set_name'])): ?>
                                                            #<?php echo (int)$sch['set_id']; ?> - <?php echo htmlspecialchars($sch['set_name']); ?>
                                                            <span class="status-pill status-<?php echo htmlspecialchars($sch['set_status']); ?>"><?php echo htmlspecialchars($sch['set_status']); ?></span>
                                                        <?php else: ?>
                                                            #<?php echo (int)$sch['set_id']; ?>
                                                        <?php endif; ?>
                                                    </td>
                                                    <td class="text-nowrap"><?php echo htmlspecialchars($sch['period_start']); ?> &rarr; <?php echo htmlspecialchars($sch['period_end']); ?></td>
                                                    <td><?php echo (int)$sch['priority']; ?></td>
                                                    <td class="text-end">
                                                        <form method="POST" class="d-inline" onsubmit="return confirm('Delete this schedule?');">
                                                            <?php echo csrf_field(); ?>
                                                            <input type="hidden" name="action" value="delete_schedule">
                                                            <input type="hidden" name="schedule_id" value="<?php echo (int)$sch['id']; ?>">
                                                            <button type="submit" class="btn btn-sm btn-outline-danger rounded-pill px-3"><i class="fas fa-trash me-1"></i>Delete</button>
                                                        </form>
                                                    </td>
                                                </tr>
                                            <?php endforeach; ?>
                                        <?php endif; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        function switchTab(tabName) {
            const url = new URL(window.location);
            url.searchParams.set('tab', tabName);
            window.history.pushState({}, '', url);

            document.querySelectorAll('.tab-pane').forEach(el => el.style.display = 'none');
            document.querySelectorAll('.tab-btn').forEach(el => el.classList.remove('active'));

            const pane = document.getElementById('tab-' + tabName);
            if (pane) pane.style.display = 'block';
            const btn = document.querySelector(`.tab-btn[onclick="switchTab('${tabName}')"]`);
            if (btn) btn.classList.add('active');
        }

        function toggleCheckbox(id) {
            const cb = document.getElementById(id);
            if (!cb) return;
            cb.checked = !cb.checked;
            toggleRowClass(cb);
        }

        function toggleRowClass(checkbox) {
            const row = checkbox.closest('.question-row');
            if (row) row.classList.toggle('selected', checkbox.checked);
            updateCounts();
        }

        function updateCounts() {
            ['listening', 'reading', 'writing', 'speaking'].forEach(function(sec) {
                const pane = document.getElementById('tab-' + sec);
                const countEl = document.getElementById('count-' + sec);
                if (!pane || !countEl) return;
                countEl.textContent = pane.querySelectorAll('input[type="checkbox"]:checked').length;
            });
        }

        document.addEventListener('DOMContentLoaded', function() {
            updateCounts();
        });
    </script>
</body>
</html>
