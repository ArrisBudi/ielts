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
$passages = $conn->query("SELECT * FROM ielts_passages ORDER BY passage_number, id");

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

$stats = $conn->query("SELECT (SELECT COUNT(*) FROM ielts_passages) as total_passages, (SELECT COUNT(*) FROM ielts_reading_questions) as total_questions")->fetch_assoc();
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
        body {
            background-color: #f1f5f9;
            font-family: 'Inter', sans-serif;
        }

        .main-content {
            margin-left: 16.66667%; /* 2/12 columns */
            padding: 2rem;
            min-height: 100vh;
        }

        @media (max-width: 768px) {
            .main-content {
                margin-left: 0;
                padding: 1rem;
                padding-top: 5rem;
            }
        }

        /* Stats Badge */
        .stats-badge {
            background: white;
            border: 1px solid #e2e8f0;
            border-radius: 9999px;
            padding: 0.5rem 1rem;
            font-size: 0.85rem;
            font-weight: 600;
            color: #64748b;
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            box-shadow: 0 1px 2px rgba(0,0,0,0.05);
        }

        /* Content Card */
        .content-card {
            background: white;
            border-radius: 16px;
            border: 1px solid #e2e8f0;
            padding: 2rem;
            margin-bottom: 2rem;
            box-shadow: 0 1px 3px rgba(0,0,0,0.05);
        }

        .section-title {
            font-size: 1.1rem;
            font-weight: 700;
            color: #1e293b;
            margin-bottom: 1.5rem;
            padding-bottom: 1rem;
            border-bottom: 1px solid #e2e8f0;
        }

        /* Table */
        .table-custom {
            width: 100%;
            border-collapse: separate;
            border-spacing: 0;
        }
        .table-custom th {
            background: #f8fafc;
            color: #64748b;
            font-weight: 600;
            font-size: 0.75rem;
            text-transform: uppercase;
            letter-spacing: 0.05em;
            padding: 1rem;
            border-bottom: 1px solid #e2e8f0;
        }
        .table-custom td {
            padding: 1rem;
            border-bottom: 1px solid #f1f5f9;
            vertical-align: middle;
            color: #334155;
            font-size: 0.9rem;
        }
        .table-custom tr:last-child td {
            border-bottom: none;
        }
        .table-custom tr:hover td {
            background-color: #f8fafc;
        }

        .badge-topic {
            padding: 0.25rem 0.6rem;
            border-radius: 6px;
            font-size: 0.75rem;
            font-weight: 600;
            background: #eff6ff; 
            color: #2563eb;
        }
        
        .badge-skill {
            padding: 0.25rem 0.6rem;
            border-radius: 9999px;
            font-size: 0.7rem;
            font-weight: 600;
            background: #f0fdf4;
            color: #166534; 
            border: 1px solid #bbf7d0;
        }

        .btn-icon {
            width: 32px;
            height: 32px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            border-radius: 8px;
            transition: all 0.2s;
            color: #64748b;
            background: #f1f5f9;
            border: none;
        }
        .btn-icon:hover {
            color: white;
            background: #2563eb;
        }
        .btn-icon.delete:hover {
            background: #ef4444;
        }
        
        /* Form Specifics */
        .option-group {
            background: #f8fafc;
            padding: 1rem;
            border-radius: 8px;
            border: 1px solid #e2e8f0;
        }

        /* Pagination */
        .pagination .page-link {
            border: 1px solid #e2e8f0;
            color: #475569;
            font-size: 0.82rem;
            font-weight: 500;
            padding: 0.35rem 0.7rem;
            border-radius: 8px !important;
            margin: 0 2px;
        }
        .pagination .page-item.active .page-link {
            background: #0f172a;
            border-color: #0f172a;
            color: white;
        }
        .pagination .page-link:hover {
            background: #f1f5f9;
            border-color: #cbd5e1;
        }
        .pagination .page-item.disabled .page-link {
            color: #cbd5e1;
        }
    </style>
</head>
<body>
    <div class="container-fluid p-0">
        <div class="row g-0">
            <!-- Sidebar -->
            <?php include 'sidebar.php'; ?>

            <!-- Main Content -->
            <div class="col-md-10 offset-md-2 main-content">
                
                <!-- Header -->
                <div class="d-flex justify-content-between align-items-center mb-5">
                    <div>
                        <h1 class="fw-bold mb-1" style="color: #0f172a;">Reading Management</h1>
                        <p class="text-muted mb-0">Manage Reading Passages and Questions</p>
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
                                                <td><span class="text-muted small">#<?php echo $passage['id']; ?></span></td>
                                                <td class="fw-medium"><?php echo htmlspecialchars($passage['title']); ?></td>
                                                <td><span class="badge-topic"><?php echo htmlspecialchars($passage['topic_category'] ?? ''); ?></span></td>
                                                <td>
                                                    <small class="text-muted"><?php echo substr(strip_tags($passage['content']), 0, 80); ?>...</small>
                                                </td>
                                                <td class="text-end">
                                                    <a href="?delete_passage=<?php echo $passage['id']; ?>&amp;csrf_token=<?php echo urlencode(csrf_token()); ?>" class="btn-icon delete" onclick="return confirm('Delete this passage and all related questions?')" title="Delete">
                                                        <i class="fas fa-trash"></i>
                                                    </a>
                                                </td>
                                            </tr>
                                        <?php endwhile;
                                    } else { ?>
                                        <tr><td colspan="5" class="text-center py-4 text-muted">No passages found.</td></tr>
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
                                                <td><span class="text-muted small">#<?php echo $question['id']; ?></span></td>
                                                <td>
                                                    <div class="small fw-bold text-dark"><?php echo htmlspecialchars($question['passage_title']); ?></div>
                                                    <div class="text-muted" style="font-size: 0.75rem;"><?php echo $question['content_source']; ?></div>
                                                </td>
                                                <td>
                                                    <div class="mb-1" style="max-width: 300px;"><?php echo htmlspecialchars($question['question_text']); ?></div>
                                                </td>
                                                <td>
                                                    <?php if (!empty($question['question_tag'])): ?>
                                                        <span class="badge-skill"><?php echo getSkillLabel('reading', $question['question_tag']); ?></span>
                                                    <?php else: ?>
                                                        <span class="badge bg-light text-secondary border">Untagged</span>
                                                    <?php endif; ?>
                                                </td>
                                                <td>
                                                    <span class="fw-bold text-success"><?php echo $question['correct_answer']; ?></span>
                                                </td>
                                                <td class="text-end">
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
                                        <tr><td colspan="6" class="text-center py-4 text-muted">No questions found.</td></tr>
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