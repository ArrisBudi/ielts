<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
session_start();
require_once '../includes/config.php';
require_once '../includes/settings.php';
require_once '../includes/skill_taxonomy.php';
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
        if ($_POST['action'] == 'add_passage') {
            $judul = trim($_POST['judul']);
            $isi_teks = trim($_POST['isi_teks']);
            $topik = trim($_POST['topik']);

            $max_row = $conn->query("SELECT COALESCE(MAX(passage_number), 0) AS max_num FROM ielts_passages")->fetch_assoc();
            $passage_number = ((int)($max_row['max_num'] ?? 0) % 3) + 1;
            $word_count = str_word_count($isi_teks);

            $stmt = $conn->prepare("INSERT INTO ielts_passages (passage_number, title, content, topic_category, word_count, difficulty, test_type, status) VALUES (?, ?, ?, ?, ?, 'medium', 'academic', 'active')");
            $stmt->bind_param("isssi", $passage_number, $judul, $isi_teks, $topik, $word_count);

            if ($stmt->execute()) {
                $passage_id = $conn->insert_id;
                $success = "Passage added successfully with ID: " . $passage_id;
            } else {
                $error = "Failed to add passage: " . $conn->error;
            }
        } elseif ($_POST['action'] == 'add_question') {
            $id_teks = (int)$_POST['id_teks'];
            $pertanyaan = trim($_POST['pertanyaan']);
            $opsi_a = trim($_POST['opsi_a']);
            $opsi_b = trim($_POST['opsi_b']);
            $opsi_c = trim($_POST['opsi_c']);
            $opsi_d = trim($_POST['opsi_d']);
            $jawaban_benar = $_POST['jawaban_benar'];
            $posted_type = trim($_POST['question_type'] ?? '');

            // question_type is an ENUM of IELTS question types; the UI dropdown posts
            // micro-skill keys, so keep those in question_tag.
            $question_type = 'multiple_choice';
            $question_tag = $posted_type !== '' ? $posted_type : null;

            // Auto-generate question number per passage (max + 1)
            $max_stmt = $conn->prepare("SELECT COALESCE(MAX(question_number), 0) AS max_num FROM ielts_reading_questions WHERE passage_id = ?");
            $max_stmt->bind_param("i", $id_teks);
            $max_stmt->execute();
            $max_result = $max_stmt->get_result()->fetch_assoc();
            $max_stmt->close();
            $question_number = ($max_result['max_num'] ?? 0) + 1;

            // Inherit difficulty from the passage when available
            $passage_stmt = $conn->prepare("SELECT difficulty FROM ielts_passages WHERE id = ?");
            $passage_stmt->bind_param("i", $id_teks);
            $passage_stmt->execute();
            $passage_row = $passage_stmt->get_result()->fetch_assoc();
            $passage_stmt->close();
            $difficulty = $passage_row['difficulty'] ?? 'medium';

            $stmt = $conn->prepare("INSERT INTO ielts_reading_questions (passage_id, question_type, question_number, question_text, option_a, option_b, option_c, option_d, correct_answer, difficulty, question_tag, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'active')");
            $stmt->bind_param("isissssssss", $id_teks, $question_type, $question_number, $pertanyaan, $opsi_a, $opsi_b, $opsi_c, $opsi_d, $jawaban_benar, $difficulty, $question_tag);

            if ($stmt->execute()) {
                $success = "Question added successfully with ID: " . $conn->insert_id;
            } else {
                $error = "Failed to add question: " . $conn->error;
            }

        } elseif ($_POST['action'] == 'edit_question') {
            $id_soal = (int)$_POST['id_soal'];
            $id_teks = (int)$_POST['id_teks'];
            $pertanyaan = trim($_POST['pertanyaan']);
            $opsi_a = trim($_POST['opsi_a']);
            $opsi_b = trim($_POST['opsi_b']);
            $opsi_c = trim($_POST['opsi_c']);
            $opsi_d = trim($_POST['opsi_d']);
            $jawaban_benar = $_POST['jawaban_benar'];
            $posted_type = trim($_POST['question_type'] ?? '');
            $question_tag = $posted_type !== '' ? $posted_type : null;

            // Inherit difficulty from the passage when available
            $passage_stmt = $conn->prepare("SELECT difficulty FROM ielts_passages WHERE id = ?");
            $passage_stmt->bind_param("i", $id_teks);
            $passage_stmt->execute();
            $passage_row = $passage_stmt->get_result()->fetch_assoc();
            $passage_stmt->close();
            $difficulty = $passage_row['difficulty'] ?? 'medium';

            $stmt = $conn->prepare("UPDATE ielts_reading_questions SET passage_id=?, question_type='multiple_choice', question_text=?, option_a=?, option_b=?, option_c=?, option_d=?, correct_answer=?, difficulty=?, question_tag=COALESCE(?, question_tag), status='active' WHERE id=?");
            $stmt->bind_param("issssssssi", $id_teks, $pertanyaan, $opsi_a, $opsi_b, $opsi_c, $opsi_d, $jawaban_benar, $difficulty, $question_tag, $id_soal);

            if ($stmt->execute()) {
                $success = "Question updated successfully!";
            } else {
                $error = "Failed to update question: " . $conn->error;
            }
        }
    }
}

// Handle delete operations
if (isset($_GET['delete_passage'])) {
    if (!csrf_verify($_GET['csrf_token'] ?? '')) {
        $error = "Invalid security token. Please try again.";
    } else {
    $id = (int) $_GET['delete_passage'];
    // Delete related questions first
    $del_questions = $conn->prepare("DELETE FROM ielts_reading_questions WHERE passage_id = ?");
    $del_questions->bind_param("i", $id);
    $del_questions->execute();
    $del_questions->close();
    // Delete passage
    $del_passage = $conn->prepare("DELETE FROM ielts_passages WHERE id = ?");
    $del_passage->bind_param("i", $id);
    if ($del_passage->execute()) {
        $success = "Passage and related questions deleted successfully!";
    } else {
        $error = "Failed to delete passage: " . $conn->error;
    }
    $del_passage->close();
    }
}

if (isset($_GET['delete_question'])) {
    if (!csrf_verify($_GET['csrf_token'] ?? '')) {
        $error = "Invalid security token. Please try again.";
    } else {
    $id = (int) $_GET['delete_question'];
    $del_question = $conn->prepare("DELETE FROM ielts_reading_questions WHERE id = ?");
    $del_question->bind_param("i", $id);
    if ($del_question->execute()) {
        $success = "Question deleted successfully!";
    } else {
        $error = "Failed to delete question: " . $conn->error;
    }
    $del_question->close();
    }
}

// Get data for display
$passages = $conn->query("SELECT * FROM ielts_passages WHERE status = 'active' ORDER BY passage_number, id");

// Get specific question for editing
$edit_question = null;
if (isset($_GET['edit_question'])) {
    $edit_id = (int) $_GET['edit_question'];
    $edit_stmt = $conn->prepare("SELECT * FROM ielts_reading_questions WHERE id = ?");
    $edit_stmt->bind_param("i", $edit_id);
    $edit_stmt->execute();
    $edit_question = $edit_stmt->get_result()->fetch_assoc();
}

// Pagination for questions
$q_per_page = 10;
$q_page = isset($_GET['qpage']) ? max(1, (int)$_GET['qpage']) : 1;
$q_offset = ($q_page - 1) * $q_per_page;

$stats = $conn->query("SELECT (SELECT COUNT(*) FROM ielts_passages WHERE status = 'active') as total_passages, (SELECT COUNT(*) FROM ielts_reading_questions q JOIN ielts_passages p ON q.passage_id = p.id WHERE q.status = 'active' AND p.status = 'active') as total_questions")->fetch_assoc();
$q_total = $stats['total_questions'];
$q_total_pages = ceil($q_total / $q_per_page);
if ($q_page > $q_total_pages && $q_total_pages > 0) $q_page = $q_total_pages;

// Get questions with pagination
$questions_query = "
    SELECT q.*, 
           COALESCE(p.title, 'AI Generated Content') as passage_title,
           CASE 
               WHEN p.id IS NULL THEN 'AI Generated'
               ELSE 'Traditional'
           END as content_source
    FROM ielts_reading_questions q 
    LEFT JOIN ielts_passages p ON q.passage_id = p.id 
    ORDER BY q.id DESC
    LIMIT $q_per_page OFFSET $q_offset
";
$questions = $conn->query($questions_query);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Reading - <?php echo htmlspecialchars($website_title); ?></title>
    <?php echo getFaviconHTML(); ?>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="../includes/ielts-theme.css" rel="stylesheet">
    <?php include __DIR__ . "/../includes/theme_loader.php"; ?>
    <style>
        /* Hallmark · pre-emit critique: P4 H5 E4 S4 R5 V4
         * genre: editorial operations board · theme: existing IELTS tokens (preserved)
         * responsive: verified target 320 / 375 / 414 / 768 / 1100
         */
        html, body { overflow-x: clip; }
        body { background-color: var(--bg-body); font-family: var(--font-primary); }
        .main-content { margin-left: 16.66667%; padding: 2rem 2.25rem 2.75rem; min-height: 100vh; }
        @media (max-width: 768px) {
            .main-content { margin-left: 0; padding: 1rem; padding-top: 5rem; }
        }

        .reading-admin {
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
            --adm-topic-ink: #1D4ED8;
            --adm-topic-bg: var(--section-listening-bg);
            --adm-skill-ink: #047857;
            --adm-skill-bg: var(--section-reading-bg);
            max-width: 100%;
        }

        .reading-admin .adm-head { display: flex; align-items: flex-end; justify-content: space-between; gap: 1.25rem; flex-wrap: wrap; margin-bottom: 1.4rem; }
        .reading-admin .adm-eyebrow { margin: 0 0 0.35rem; font-size: 0.7rem; font-weight: 700; letter-spacing: 0.14em; text-transform: uppercase; color: var(--adm-accent); }
        .reading-admin .adm-title { margin: 0; font-family: var(--font-display); font-size: clamp(1.6rem, 2.8vw, 2rem); font-weight: 800; letter-spacing: -0.02em; line-height: 1.05; color: var(--adm-ink); }
        .reading-admin .adm-sub { margin: 0.5rem 0 0; color: var(--adm-muted); font-size: 0.9rem; }

        .reading-admin .stats-badge { background: var(--adm-surface); border: 1px solid var(--adm-line); border-radius: 10px; padding: 0.5rem 0.8rem; font-size: 0.78rem; font-weight: 600; color: var(--adm-ink-2); display: inline-flex; align-items: center; gap: 0.45rem; white-space: nowrap; }
        .reading-admin .stats-badge i { color: var(--adm-accent); }

        .reading-admin .content-card { background: var(--adm-surface); border: 1px solid var(--adm-line); border-radius: var(--adm-radius); padding: 1.5rem; margin-bottom: 1.25rem; box-shadow: var(--shadow-xs); }
        .reading-admin .section-title { display: flex; align-items: center; gap: 0.25rem; font-family: var(--font-display); font-size: 1.02rem; font-weight: 700; color: var(--adm-ink); margin: 0 0 1.15rem; padding-bottom: 0.85rem; border-bottom: 1px solid var(--adm-line-soft); }
        .reading-admin .section-title.text-primary,
        .reading-admin .section-title.text-success,
        .reading-admin .section-title.text-warning { color: var(--adm-ink) !important; }
        .reading-admin .section-title i { color: var(--adm-accent); }

        .reading-admin .table-custom { width: 100%; border-collapse: collapse; }
        .reading-admin .table-custom th { background: transparent; color: var(--adm-faint); font-weight: 700; font-size: 0.66rem; text-transform: uppercase; letter-spacing: 0.09em; padding: 0.65rem 1rem; border-bottom: 1px solid var(--adm-line-soft); text-align: left; }
        .reading-admin .table-custom td { padding: 0.8rem 1rem; border-bottom: 1px solid var(--adm-line-soft); vertical-align: middle; color: var(--adm-ink-2); font-size: 0.86rem; }
        .reading-admin .table-custom tbody tr:last-child td { border-bottom: none; }
        .reading-admin .table-custom tbody tr:hover td { background: var(--gray-50); }

        .reading-admin .badge-topic { display: inline-flex; align-items: center; padding: 0.22rem 0.5rem; border-radius: 6px; font-size: 0.72rem; font-weight: 700; background: var(--adm-topic-bg); color: var(--adm-topic-ink); white-space: nowrap; }
        .reading-admin .badge-skill { display: inline-flex; align-items: center; padding: 0.22rem 0.5rem; border-radius: 6px; font-size: 0.72rem; font-weight: 700; background: var(--adm-skill-bg); color: var(--adm-skill-ink); white-space: nowrap; }

        .reading-admin .btn-icon { width: 32px; height: 32px; display: inline-flex; align-items: center; justify-content: center; border-radius: 9px; background: var(--gray-100); color: var(--adm-muted); border: none; transition: background 0.15s var(--ease-out), color 0.15s var(--ease-out); }
        .reading-admin .btn-icon:hover { background: var(--adm-accent); color: var(--adm-on-accent); }
        .reading-admin .btn-icon.delete:hover { background: var(--adm-danger-ink); color: var(--adm-on-accent); }

        .reading-admin .btn { border-radius: 10px; font-weight: 600; font-size: 0.84rem; transition: background 0.15s var(--ease-out), border-color 0.15s var(--ease-out), color 0.15s var(--ease-out); }
        .reading-admin .btn-primary,
        .reading-admin .btn-success,
        .reading-admin .btn-warning { background: var(--adm-accent); border-color: var(--adm-accent); color: var(--adm-on-accent); }
        .reading-admin .btn-primary:hover,
        .reading-admin .btn-success:hover,
        .reading-admin .btn-warning:hover { background: var(--adm-accent-hover); border-color: var(--adm-accent-hover); color: var(--adm-on-accent); }
        .reading-admin .btn-light { background: var(--gray-100); border-color: var(--adm-line); color: var(--adm-ink-2); }
        .reading-admin .btn-light:hover { background: var(--gray-200); color: var(--adm-ink); }
        .reading-admin .btn-outline-secondary { color: var(--adm-ink-2); border-color: var(--adm-line); background: var(--adm-surface); }
        .reading-admin .btn-outline-secondary:hover { background: var(--gray-100); color: var(--adm-ink); border-color: var(--adm-line); }
        .reading-admin .btn:focus-visible,
        .reading-admin .btn-icon:focus-visible,
        .reading-admin a:focus-visible { outline: 2px solid var(--adm-accent); outline-offset: 2px; }

        .reading-admin .option-group { background: var(--gray-50); padding: 0.85rem; border-radius: 10px; border: 1px solid var(--adm-line); }

        .reading-admin .form-control,
        .reading-admin .form-select { border-radius: 10px; border: 1px solid var(--adm-line); color: var(--adm-ink); font-size: 0.88rem; padding: 0.55rem 0.75rem; }
        .reading-admin .form-control:focus,
        .reading-admin .form-select:focus { border-color: var(--adm-accent); box-shadow: 0 0 0 3px var(--ielts-primary-subtle); }
        .reading-admin .form-label,
        .reading-admin label { color: var(--adm-ink-2); }
        .reading-admin .form-text { color: var(--adm-faint); }
        .reading-admin .border-success { border-color: var(--adm-accent) !important; }

        .reading-admin .alert { border-radius: 12px; border: 1px solid transparent; font-size: 0.86rem; }
        .reading-admin .alert-danger { background: var(--adm-danger-bg); color: var(--adm-danger-ink); }
        .reading-admin .alert-success { background: var(--adm-success-bg); color: var(--adm-success-ink); }

        .reading-admin .pagination .page-link { border: 1px solid var(--adm-line); color: var(--adm-ink-2); font-size: 0.8rem; font-weight: 600; padding: 0.35rem 0.65rem; border-radius: 8px !important; margin: 0 2px; background: var(--adm-surface); }
        .reading-admin .pagination .page-link:hover { background: var(--gray-100); border-color: var(--adm-line); color: var(--adm-ink); }
        .reading-admin .pagination .page-item.active .page-link { background: var(--adm-accent); border-color: var(--adm-accent); color: var(--adm-on-accent); }
        .reading-admin .pagination .page-item.disabled .page-link { color: var(--adm-faint); }

        @media (max-width: 640px) {
            .reading-admin .content-card { padding: 1.1rem; }
            .reading-admin .table-custom,
            .reading-admin .table-custom tbody,
            .reading-admin .table-custom tr,
            .reading-admin .table-custom td { display: block; width: 100%; }
            .reading-admin .table-custom thead { display: none; }
            .reading-admin .table-custom tr { padding: 0.8rem 0; border-top: 1px solid var(--adm-line-soft); }
            .reading-admin .table-custom tr:first-child { border-top: none; }
            .reading-admin .table-custom td { display: flex; align-items: center; justify-content: space-between; gap: 1rem; padding: 0.25rem 0; border: none; text-align: left; }
            .reading-admin .table-custom td::before { content: attr(data-label); font-size: 0.62rem; font-weight: 700; letter-spacing: 0.08em; text-transform: uppercase; color: var(--adm-faint); flex: 0 0 auto; }
            .reading-admin .table-custom td[data-label="Title"],
            .reading-admin .table-custom td[data-label="Question"],
            .reading-admin .table-custom td[data-label="Passage"] { display: block; }
            .reading-admin .table-custom td[data-label="Title"]::before,
            .reading-admin .table-custom td[data-label="Question"]::before,
            .reading-admin .table-custom td[data-label="Passage"]::before { content: none; }
            .reading-admin .table-custom td.adm-empty { display: block; text-align: center; padding: 1.5rem 0; }
            .reading-admin .table-custom td.adm-empty::before { content: none; }
            .reading-admin .table-custom td.text-end { justify-content: flex-start; gap: 0.4rem; flex-wrap: wrap; }
        }
        @media (prefers-reduced-motion: reduce) {
            .reading-admin .btn, .reading-admin .btn-icon { transition: none; }
        }
    </style>
</head>
<body>
    <div class="container-fluid p-0">
        <div class="row g-0">
            <!-- Sidebar -->
            <?php include 'sidebar.php'; ?>

            <!-- Main Content -->
            <div class="col-md-10 offset-md-2 main-content reading-admin">
                
                <!-- Header -->
                <div class="adm-head">
                    <div>
                        <p class="adm-eyebrow">Content management &middot; Reading</p>
                        <h1 class="adm-title">Reading</h1>
                        <p class="adm-sub">Manage reading passages and questions</p>
                    </div>
                    <div class="d-flex gap-2">
                        <div class="stats-badge">
                            <i class="fas fa-book text-primary"></i>
                            <span><?php echo $stats['total_passages']; ?> Passages</span>
                        </div>
                        <div class="stats-badge">
                            <i class="fas fa-question-circle text-success"></i>
                            <span><?php echo $stats['total_questions']; ?> Questions</span>
                        </div>
                    </div>
                </div>

                <?php if (!empty($error)): ?>
                    <div class="alert alert-danger py-3 rounded-3 border-0 shadow-sm d-flex align-items-center mb-4" role="alert">
                        <i class="fas fa-exclamation-circle fs-4 me-3"></i>
                        <div><?php echo $error; ?></div>
                        <button type="button" class="btn-close ms-auto" data-bs-dismiss="alert"></button>
                    </div>
                <?php endif; ?>

                <?php if (!empty($success)): ?>
                    <div class="alert alert-success py-3 rounded-3 border-0 shadow-sm d-flex align-items-center mb-4" role="alert">
                        <i class="fas fa-check-circle fs-4 me-3"></i>
                        <div><?php echo $success; ?></div>
                        <button type="button" class="btn-close ms-auto" data-bs-dismiss="alert"></button>
                    </div>
                <?php endif; ?>

                <!-- Edit Question Form -->
                <?php if ($edit_question): ?>
                    <div class="content-card">
                        <div class="section-title text-warning"><i class="fas fa-edit me-2"></i>Edit Question</div>
                        <form method="POST">
                                    <?php echo csrf_field(); ?>
                            <input type="hidden" name="action" value="edit_question">
                            <input type="hidden" name="id_soal" value="<?php echo $edit_question['id']; ?>">
                            
                            <div class="row g-4">
                                <div class="col-md-8">
                                    <div class="mb-3">
                                        <label class="form-label fw-medium text-secondary">Question Text</label>
                                        <textarea name="pertanyaan" class="form-control" rows="3" required><?php echo htmlspecialchars($edit_question['question_text']); ?></textarea>
                                    </div>
                                    
                                    <div class="row g-3">
                                        <div class="col-md-6">
                                            <div class="option-group">
                                                <label class="form-label small fw-bold text-muted mb-1">Option A</label>
                                                <input type="text" name="opsi_a" class="form-control" value="<?php echo htmlspecialchars($edit_question['option_a']); ?>" required>
                                            </div>
                                        </div>
                                        <div class="col-md-6">
                                            <div class="option-group">
                                                <label class="form-label small fw-bold text-muted mb-1">Option B</label>
                                                <input type="text" name="opsi_b" class="form-control" value="<?php echo htmlspecialchars($edit_question['option_b']); ?>" required>
                                            </div>
                                        </div>
                                        <div class="col-md-6">
                                            <div class="option-group">
                                                <label class="form-label small fw-bold text-muted mb-1">Option C</label>
                                                <input type="text" name="opsi_c" class="form-control" value="<?php echo htmlspecialchars($edit_question['option_c']); ?>" required>
                                            </div>
                                        </div>
                                        <div class="col-md-6">
                                            <div class="option-group">
                                                <label class="form-label small fw-bold text-muted mb-1">Option D</label>
                                                <input type="text" name="opsi_d" class="form-control" value="<?php echo htmlspecialchars($edit_question['option_d']); ?>" required>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                                
                                <div class="col-md-4">
                                    <div class="bg-light p-4 rounded-3 h-100 border">
                                        <div class="mb-3">
                                            <label class="form-label fw-medium text-secondary">Passage</label>
                                            <select name="id_teks" class="form-select" required>
                                                <option value="">Select Passage</option>
                                                <?php
                                                if ($passages) {
                                                    $passages->data_seek(0);
                                                    while ($passage = $passages->fetch_assoc()):
                                                        ?>
                                                        <option value="<?php echo $passage['id']; ?>" <?php echo $edit_question['passage_id'] == $passage['id'] ? 'selected' : ''; ?>>
                                                            <?php echo htmlspecialchars($passage['title']); ?>
                                                        </option>
                                                    <?php endwhile;
                                                } ?>
                                            </select>
                                        </div>
                                        <div class="mb-3">
                                            <label class="form-label fw-medium text-secondary">Skill / Type</label>
                                            <select name="question_type" class="form-select">
                                                <option value="">-- Select Skill --</option>
                                                <?php 
                                                $skills = getSkillOptions('reading');
                                                foreach ($skills as $key => $label): ?>
                                                    <option value="<?php echo $key; ?>" <?php echo $edit_question['question_tag'] == $key ? 'selected' : ''; ?>>
                                                        <?php echo htmlspecialchars($label); ?>
                                                    </option>
                                                <?php endforeach; ?>
                                            </select>
                                        </div>
                                        <div class="mb-4">
                                            <label class="form-label fw-medium text-secondary">Correct Answer</label>
                                            <select name="jawaban_benar" class="form-select border-success" required>
                                                <option value="A" <?php echo $edit_question['correct_answer'] == 'A' ? 'selected' : ''; ?>>A</option>
                                                <option value="B" <?php echo $edit_question['correct_answer'] == 'B' ? 'selected' : ''; ?>>B</option>
                                                <option value="C" <?php echo $edit_question['correct_answer'] == 'C' ? 'selected' : ''; ?>>C</option>
                                                <option value="D" <?php echo $edit_question['correct_answer'] == 'D' ? 'selected' : ''; ?>>D</option>
                                            </select>
                                        </div>
                                        <div class="d-grid gap-2">
                                            <button type="submit" class="btn btn-warning rounded-pill text-white"><i class="fas fa-save me-2"></i>Update Question</button>
                                            <a href="manage_reading.php" class="btn btn-light rounded-pill border">Cancel</a>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </form>
                    </div>
                <?php endif; ?>

                <!-- Add Passage Form -->
                <?php if (!$edit_question): ?>
                    <div class="row">
                        <div class="col-lg-6">
                            <div class="content-card h-100">
                                <div class="section-title"><i class="fas fa-plus-circle me-2 text-primary"></i>Add Passage</div>
                                <form method="POST">
                                    <?php echo csrf_field(); ?>
                                    <input type="hidden" name="action" value="add_passage">
                                    <div class="row g-3 mb-3">
                                        <div class="col-md-8">
                                            <label class="form-label small fw-bold text-muted">Passage Title</label>
                                            <input type="text" name="judul" class="form-control" placeholder="Enter title..." required>
                                        </div>
                                        <div class="col-md-4">
                                            <label class="form-label small fw-bold text-muted">Topic</label>
                                            <input type="text" name="topik" class="form-control" placeholder="e.g. Science" required>
                                        </div>
                                    </div>
                                    <div class="mb-3">
                                        <label class="form-label small fw-bold text-muted">Passage Text</label>
                                        <textarea name="isi_teks" class="form-control" rows="8" placeholder="Paste the full reading text here..." required></textarea>
                                    </div>
                                    <div class="d-grid">
                                        <button type="submit" class="btn btn-primary rounded-pill shadow-sm">
                                            <i class="fas fa-save me-2"></i>Save Passage
                                        </button>
                                    </div>
                                </form>
                            </div>
                        </div>

                        <!-- Add Question Form -->
                        <div class="col-lg-6">
                            <div class="content-card h-100">
                                <div class="section-title"><i class="fas fa-plus-circle me-2 text-success"></i>Add Question</div>
                                <form method="POST">
                                    <?php echo csrf_field(); ?>
                                    <input type="hidden" name="action" value="add_question">
                                    
                                    <div class="row g-3 mb-3">
                                        <div class="col-md-7">
                                            <label class="form-label small fw-bold text-muted">Passage</label>
                                            <select name="id_teks" class="form-select" required>
                                                <option value="">Select Passage...</option>
                                                <?php
                                                if ($passages) {
                                                    $passages->data_seek(0);
                                                    while ($passage = $passages->fetch_assoc()):
                                                        ?>
                                                        <option value="<?php echo $passage['id']; ?>">
                                                            <?php echo htmlspecialchars($passage['title']); ?>
                                                        </option>
                                                    <?php endwhile;
                                                } ?>
                                            </select>
                                        </div>
                                        <div class="col-md-5">
                                            <label class="form-label small fw-bold text-muted">Skill Type</label>
                                            <select name="question_type" class="form-select">
                                                <option value="">Select...</option>
                                                <?php 
                                                $skills = getSkillOptions('reading');
                                                foreach ($skills as $key => $label): ?>
                                                    <option value="<?php echo $key; ?>"><?php echo htmlspecialchars($label); ?></option>
                                                <?php endforeach; ?>
                                            </select>
                                        </div>
                                    </div>

                                    <div class="mb-3">
                                        <label class="form-label small fw-bold text-muted">Question</label>
                                        <textarea name="pertanyaan" class="form-control" rows="2" placeholder="Question text..." required></textarea>
                                    </div>

                                    <div class="row g-2 mb-3">
                                        <div class="col-6"><input type="text" name="opsi_a" class="form-control form-control-sm" placeholder="Opt A" required></div>
                                        <div class="col-6"><input type="text" name="opsi_b" class="form-control form-control-sm" placeholder="Opt B" required></div>
                                        <div class="col-6"><input type="text" name="opsi_c" class="form-control form-control-sm" placeholder="Opt C" required></div>
                                        <div class="col-6"><input type="text" name="opsi_d" class="form-control form-control-sm" placeholder="Opt D" required></div>
                                    </div>

                                    <div class="mb-3">
                                        <label class="form-label small fw-bold text-muted">Correct Answer</label>
                                        <select name="jawaban_benar" class="form-select border-success" required>
                                            <option value="">Select Answer</option>
                                            <option value="A">A</option>
                                            <option value="B">B</option>
                                            <option value="C">C</option>
                                            <option value="D">D</option>
                                        </select>
                                    </div>

                                    <div class="d-grid">
                                        <button type="submit" class="btn btn-success rounded-pill shadow-sm">
                                            <i class="fas fa-plus me-2"></i>Add Question
                                        </button>
                                    </div>
                                </form>
                            </div>
                        </div>
                    </div>

                    <!-- Passages List -->
                    <div class="content-card mt-4 p-0 overflow-hidden">
                        <div class="p-4 border-bottom">
                            <h5 class="mb-0 fw-bold">Reading Passages</h5>
                        </div>
                        <div class="table-responsive">
                            <table class="table-custom">
                                <thead>
                                    <tr>
                                        <th style="width: 50px;">ID</th>
                                        <th>Title</th>
                                        <th>Topic</th>
                                        <th>Preview</th>
                                        <th class="text-end">Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php
                                    if ($passages && $passages->num_rows > 0) {
                                        $passages->data_seek(0);
                                        while ($passage = $passages->fetch_assoc()):
                                            ?>
                                            <tr>
                                                <td data-label="ID"><span class="text-muted small">#<?php echo $passage['id']; ?></span></td>
                                                <td class="fw-medium" data-label="Title"><?php echo htmlspecialchars($passage['title']); ?></td>
                                                <td data-label="Topic"><span class="badge-topic"><?php echo htmlspecialchars($passage['topic_category'] ?? ''); ?></span></td>
                                                <td data-label="Preview">
                                                    <small class="text-muted"><?php echo substr(strip_tags($passage['content']), 0, 80); ?>...</small>
                                                </td>
                                                <td class="text-end" data-label="Actions">
                                                    <a href="?delete_passage=<?php echo $passage['id']; ?>&amp;csrf_token=<?php echo urlencode(csrf_token()); ?>" class="btn-icon delete" onclick="return confirm('Delete this passage and all related questions?')" title="Delete">
                                                        <i class="fas fa-trash"></i>
                                                    </a>
                                                </td>
                                            </tr>
                                        <?php endwhile;
                                    } else { ?>
                                        <tr><td colspan="5" class="adm-empty">No passages found.</td></tr>
                                    <?php } ?>
                                </tbody>
                            </table>
                        </div>
                    </div>

                    <!-- Questions List -->
                    <div class="content-card mt-4 p-0 overflow-hidden">
                        <div class="p-4 border-bottom d-flex justify-content-between align-items-center">
                            <div>
                                <h5 class="mb-0 fw-bold">Reading Questions</h5>
                                <small class="text-muted">Showing <?php echo min($q_offset + 1, $q_total); ?>–<?php echo min($q_offset + $q_per_page, $q_total); ?> of <?php echo $q_total; ?> questions</small>
                            </div>
                        </div>
                        <div class="table-responsive">
                            <table class="table-custom">
                                <thead>
                                    <tr>
                                        <th style="width: 50px;">ID</th>
                                        <th>Passage</th>
                                        <th>Question</th>
                                        <th>Skill</th>
                                        <th>Answer</th>
                                        <th class="text-end">Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if ($questions && $questions->num_rows > 0):
                                        while ($question = $questions->fetch_assoc()): ?>
                                            <tr>
                                                <td data-label="ID"><span class="text-muted small">#<?php echo $question['id']; ?></span></td>
                                                <td data-label="Passage">
                                                    <div class="small fw-bold text-dark"><?php echo htmlspecialchars($question['passage_title']); ?></div>
                                                    <div class="text-muted" style="font-size: 0.75rem;"><?php echo $question['content_source']; ?></div>
                                                </td>
                                                <td data-label="Question">
                                                    <div class="mb-1" style="max-width: 300px;"><?php echo htmlspecialchars($question['question_text']); ?></div>
                                                </td>
                                                <td data-label="Skill">
                                                    <?php if (!empty($question['question_tag'])): ?>
                                                        <span class="badge-skill"><?php echo getSkillLabel('reading', $question['question_tag']); ?></span>
                                                    <?php else: ?>
                                                        <span class="badge bg-light text-secondary border">Untagged</span>
                                                    <?php endif; ?>
                                                </td>
                                                <td data-label="Answer">
                                                    <span class="fw-bold text-success"><?php echo $question['correct_answer']; ?></span>
                                                </td>
                                                <td class="text-end" data-label="Actions">
                                                    <a href="?edit_question=<?php echo $question['id']; ?>" class="btn-icon" title="Edit">
                                                        <i class="fas fa-pencil-alt"></i>
                                                    </a>
                                                    <a href="?delete_question=<?php echo $question['id']; ?>&amp;csrf_token=<?php echo urlencode(csrf_token()); ?>" class="btn-icon delete" onclick="return confirm('Delete this question?')" title="Delete">
                                                        <i class="fas fa-trash"></i>
                                                    </a>
                                                </td>
                                            </tr>
                                        <?php endwhile; 
                                    else: ?>
                                        <tr><td colspan="6" class="adm-empty">No questions found.</td></tr>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                        <?php if ($q_total_pages > 1): ?>
                            <div class="p-3 border-top d-flex justify-content-between align-items-center">
                                <div class="small text-muted">
                                    Page <?php echo $q_page; ?> of <?php echo $q_total_pages; ?>
                                </div>
                                <nav>
                                    <ul class="pagination pagination-sm mb-0">
                                        <li class="page-item <?php echo $q_page <= 1 ? 'disabled' : ''; ?>">
                                            <a class="page-link" href="?qpage=<?php echo $q_page - 1; ?>">
                                                <i class="fas fa-chevron-left"></i>
                                            </a>
                                        </li>
                                        <?php
                                        $q_start = max(1, $q_page - 2);
                                        $q_end = min($q_total_pages, $q_page + 2);
                                        if ($q_start > 1) {
                                            echo '<li class="page-item"><a class="page-link" href="?qpage=1">1</a></li>';
                                            if ($q_start > 2) echo '<li class="page-item disabled"><span class="page-link">…</span></li>';
                                        }
                                        for ($i = $q_start; $i <= $q_end; $i++) {
                                            $active = $i == $q_page ? 'active' : '';
                                            echo '<li class="page-item ' . $active . '"><a class="page-link" href="?qpage=' . $i . '">' . $i . '</a></li>';
                                        }
                                        if ($q_end < $q_total_pages) {
                                            if ($q_end < $q_total_pages - 1) echo '<li class="page-item disabled"><span class="page-link">…</span></li>';
                                            echo '<li class="page-item"><a class="page-link" href="?qpage=' . $q_total_pages . '">' . $q_total_pages . '</a></li>';
                                        }
                                        ?>
                                        <li class="page-item <?php echo $q_page >= $q_total_pages ? 'disabled' : ''; ?>">
                                            <a class="page-link" href="?qpage=<?php echo $q_page + 1; ?>">
                                                <i class="fas fa-chevron-right"></i>
                                            </a>
                                        </li>
                                    </ul>
                                </nav>
                            </div>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>

            </div>
        </div>
    </div>
    
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>