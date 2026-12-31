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
        if ($_POST['action'] == 'add_audio') {
            $judul = trim($_POST['judul']);
            $tipe_part = (int)$_POST['tipe_part'];
            $transcript = trim($_POST['transcript']);
            $file_path = '';

            // Handle file upload or SoundCloud URL
            $soundcloud_url = trim($_POST['soundcloud_url'] ?? '');
            if (!empty($soundcloud_url)) {
                // Strip query parameters for cleaner URLs (e.g. ?si=...&utm_source=...)
                $parsed_url = parse_url($soundcloud_url);
                $file_path = (!empty($parsed_url['scheme']) && !empty($parsed_url['host']))
                    ? $parsed_url['scheme'] . '://' . $parsed_url['host'] . ($parsed_url['path'] ?? '')
                    : $soundcloud_url;
            } elseif (isset($_FILES['audio_file']) && $_FILES['audio_file']['error'] == 0) {
                $upload_dir = '../uploads/audio/';
                $file_extension = strtolower(pathinfo($_FILES['audio_file']['name'], PATHINFO_EXTENSION));
                $allowed_extensions = ['mp3', 'wav', 'ogg'];

                if (in_array($file_extension, $allowed_extensions) && is_valid_audio_upload($_FILES['audio_file']['tmp_name'], $file_extension)) {
                    $file_name = uniqid() . '.' . $file_extension;
                    $file_path = $file_name;

                    if (!move_uploaded_file($_FILES['audio_file']['tmp_name'], $upload_dir . $file_name)) {
                        $error = "Failed to upload audio file.";
                    }
                } else {
                    $error = "Invalid file type. Only MP3, WAV, and OGG files are allowed.";
                }
            }

            if (empty($error)) {
                $tipe_part = (int)$tipe_part;
                $stmt = $conn->prepare("INSERT INTO ielts_audio (part_number, title, audio_url, transcript, status) VALUES (?, ?, ?, ?, 'active')");
                $stmt->bind_param("isss", $tipe_part, $judul, $file_path, $transcript);

                if ($stmt->execute()) {
                    $audio_id = $conn->insert_id;
                    $success = "Audio added successfully with ID: " . $audio_id;
                } else {
                    $error = "Failed to add audio: " . $conn->error;
                }
            }
        } elseif ($_POST['action'] == 'edit_audio') {
            $id_audio = (int)($_POST['id_audio'] ?? 0);
            $judul = trim($_POST['judul']);
            $tipe_part = (int)$_POST['tipe_part'];
            $transcript = trim($_POST['transcript']);

            // Fetch existing audio_url so we can preserve or delete old file
            $old_stmt = $conn->prepare("SELECT audio_url FROM ielts_audio WHERE id = ?");
            $old_stmt->bind_param("i", $id_audio);
            $old_stmt->execute();
            $old_file = $old_stmt->get_result()->fetch_assoc();
            $old_stmt->close();
            $audio_url = $old_file['audio_url'] ?? '';

            // Handle file upload or SoundCloud update for edit
            $soundcloud_url = trim($_POST['soundcloud_url'] ?? '');

            if (!empty($soundcloud_url)) {
                // Strip query parameters for cleaner URLs
                $parsed_url = parse_url($soundcloud_url);
                $clean_url = (!empty($parsed_url['scheme']) && !empty($parsed_url['host']))
                    ? $parsed_url['scheme'] . '://' . $parsed_url['host'] . ($parsed_url['path'] ?? '')
                    : $soundcloud_url;

                // Optional: Delete old physical file if switching to SoundCloud
                if (!empty($audio_url) && !str_contains($audio_url, 'soundcloud.com') && file_exists('../uploads/audio/' . $audio_url)) {
                    unlink('../uploads/audio/' . $audio_url);
                }
                $audio_url = $clean_url;
            } elseif (isset($_FILES['audio_file']) && $_FILES['audio_file']['error'] == 0) {
                $upload_dir = '../uploads/audio/';
                $file_extension = strtolower(pathinfo($_FILES['audio_file']['name'], PATHINFO_EXTENSION));
                $allowed_extensions = ['mp3', 'wav', 'ogg'];

                if (in_array($file_extension, $allowed_extensions) && is_valid_audio_upload($_FILES['audio_file']['tmp_name'], $file_extension)) {
                    $file_name = uniqid() . '.' . $file_extension;

                    if (move_uploaded_file($_FILES['audio_file']['tmp_name'], $upload_dir . $file_name)) {
                        // Delete old file if exists
                        if (!empty($audio_url) && !str_contains($audio_url, 'soundcloud.com') && file_exists($upload_dir . $audio_url)) {
                            unlink($upload_dir . $audio_url);
                        }
                        $audio_url = $file_name;
                    } else {
                        $error = "Failed to upload new audio file.";
                    }
                } else {
                    $error = "Invalid file type. Only MP3, WAV, and OGG files are allowed.";
                }
            }

            if (empty($error)) {
                $stmt = $conn->prepare("UPDATE ielts_audio SET title = ?, part_number = ?, transcript = ?, audio_url = ?, status = 'active' WHERE id = ?");
                $stmt->bind_param("sissi", $judul, $tipe_part, $transcript, $audio_url, $id_audio);

                if ($stmt->execute()) {
                    $success = "Audio updated successfully!";
                } else {
                    $error = "Failed to update audio: " . $conn->error;
                }
            }
        } elseif ($_POST['action'] == 'add_question') {
            $id_audio = (int)$_POST['id_audio'];
            $pertanyaan = trim($_POST['pertanyaan']);
            $opsi_a = trim($_POST['opsi_a']);
            $opsi_b = trim($_POST['opsi_b']);
            $opsi_c = trim($_POST['opsi_c']);
            $opsi_d = trim($_POST['opsi_d']);
            $jawaban_benar = $_POST['jawaban_benar'];
            $posted_type = trim($_POST['question_type'] ?? '');

            // question_type is an ENUM of IELTS question types; the UI dropdown posts
            // micro-skill keys, so keep those in question_tag and default the type.
            $allowed_types = ['multiple_choice', 'matching', 'plan_map_diagram', 'form_completion', 'note_completion', 'table_completion', 'flow_chart_completion', 'summary_completion', 'sentence_completion', 'short_answer'];
            if (in_array($posted_type, $allowed_types, true)) {
                $question_type = $posted_type;
                $question_tag = null;
            } else {
                $question_type = 'multiple_choice';
                $question_tag = $posted_type !== '' ? $posted_type : null;
            }

            // Auto-generate question number per audio (max + 1)
            $max_stmt = $conn->prepare("SELECT COALESCE(MAX(question_number), 0) as max_num FROM ielts_listening_questions WHERE audio_id = ?");
            $max_stmt->bind_param("i", $id_audio);
            $max_stmt->execute();
            $max_result = $max_stmt->get_result()->fetch_assoc();
            $max_stmt->close();
            $question_number = ($max_result['max_num'] ?? 0) + 1;

            $stmt = $conn->prepare("INSERT INTO ielts_listening_questions (audio_id, question_type, question_number, question_text, option_a, option_b, option_c, option_d, correct_answer, question_tag, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'active')");
            $stmt->bind_param("isisssssss", $id_audio, $question_type, $question_number, $pertanyaan, $opsi_a, $opsi_b, $opsi_c, $opsi_d, $jawaban_benar, $question_tag);

            if ($stmt->execute()) {
                $success = "Question added successfully with number: " . $question_number;
            } else {
                $error = "Failed to add question: " . $conn->error;
            }
        } elseif ($_POST['action'] == 'add_audio_with_question') {
            // Add audio first
            $judul = trim($_POST['judul']);
            $tipe_part = (int)$_POST['tipe_part'];
            $transcript = trim($_POST['transcript']);
            $file_path = '';

            // Handle file upload or SoundCloud URL
            $soundcloud_url = trim($_POST['soundcloud_url'] ?? '');
            if (!empty($soundcloud_url)) {
                // Strip query parameters for cleaner URLs
                $parsed_url = parse_url($soundcloud_url);
                if (!empty($parsed_url['scheme']) && !empty($parsed_url['host'])) {
                    $file_path = $parsed_url['scheme'] . '://' . $parsed_url['host'] . ($parsed_url['path'] ?? '');
                } else {
                    $file_path = $soundcloud_url;
                }
            } elseif (isset($_FILES['audio_file']) && $_FILES['audio_file']['error'] == 0) {
                $upload_dir = '../uploads/audio/';
                $file_extension = strtolower(pathinfo($_FILES['audio_file']['name'], PATHINFO_EXTENSION));
                $allowed_extensions = ['mp3', 'wav', 'ogg'];

                if (in_array($file_extension, $allowed_extensions) && is_valid_audio_upload($_FILES['audio_file']['tmp_name'], $file_extension)) {
                    $file_name = uniqid() . '.' . $file_extension;
                    $file_path = $file_name;

                    if (!move_uploaded_file($_FILES['audio_file']['tmp_name'], $upload_dir . $file_name)) {
                        $error = "Failed to upload audio file.";
                    }
                } else {
                    $error = "Invalid file type. Only MP3, WAV, and OGG files are allowed.";
                }
            }

            if (empty($error)) {
                // Insert audio
                $stmt = $conn->prepare("INSERT INTO ielts_audio (part_number, title, audio_url, transcript, status) VALUES (?, ?, ?, ?, 'active')");
                $stmt->bind_param("isss", $tipe_part, $judul, $file_path, $transcript);

                if ($stmt->execute()) {
                    $audio_id = $conn->insert_id;

                    // Add question for this audio
                    $pertanyaan = trim($_POST['pertanyaan']);
                    $opsi_a = trim($_POST['opsi_a']);
                    $opsi_b = trim($_POST['opsi_b']);
                    $opsi_c = trim($_POST['opsi_c']);
                    $opsi_d = trim($_POST['opsi_d']);
                    $jawaban_benar = $_POST['jawaban_benar'];
                    $posted_type = trim($_POST['question_type'] ?? '');

                    $allowed_types = ['multiple_choice', 'matching', 'plan_map_diagram', 'form_completion', 'note_completion', 'table_completion', 'flow_chart_completion', 'summary_completion', 'sentence_completion', 'short_answer'];
                    if (in_array($posted_type, $allowed_types, true)) {
                        $question_type = $posted_type;
                        $question_tag = null;
                    } else {
                        $question_type = 'multiple_choice';
                        $question_tag = $posted_type !== '' ? $posted_type : null;
                    }

                    // Auto-generate question number per audio (max + 1)
                    $max_stmt = $conn->prepare("SELECT COALESCE(MAX(question_number), 0) as max_num FROM ielts_listening_questions WHERE audio_id = ?");
                    $max_stmt->bind_param("i", $audio_id);
                    $max_stmt->execute();
                    $max_result = $max_stmt->get_result()->fetch_assoc();
                    $max_stmt->close();
                    $question_number = ($max_result['max_num'] ?? 0) + 1;

                    $stmt = $conn->prepare("INSERT INTO ielts_listening_questions (audio_id, question_type, question_number, question_text, option_a, option_b, option_c, option_d, correct_answer, question_tag, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'active')");
                    $stmt->bind_param("isisssssss", $audio_id, $question_type, $question_number, $pertanyaan, $opsi_a, $opsi_b, $opsi_c, $opsi_d, $jawaban_benar, $question_tag);

                    if ($stmt->execute()) {
                        $success = "Audio and question added successfully! Audio ID: " . $audio_id . ", Question Number: " . $question_number;
                    } else {
                        $error = "Audio added but failed to add question: " . $conn->error;
                    }
                } else {
                    $error = "Failed to add audio: " . $conn->error;
                }
            }
        } elseif ($_POST['action'] == 'edit_question') {
            $id_soal = (int)$_POST['id_soal'];
            $id_audio = (int)$_POST['id_audio'];
            $pertanyaan = trim($_POST['pertanyaan']);
            $opsi_a = trim($_POST['opsi_a']);
            $opsi_b = trim($_POST['opsi_b']);
            $opsi_c = trim($_POST['opsi_c']);
            $opsi_d = trim($_POST['opsi_d']);
            $jawaban_benar = $_POST['jawaban_benar'];
            $posted_type = trim($_POST['question_type'] ?? '');

            $allowed_types = ['multiple_choice', 'matching', 'plan_map_diagram', 'form_completion', 'note_completion', 'table_completion', 'flow_chart_completion', 'summary_completion', 'sentence_completion', 'short_answer'];
            if (in_array($posted_type, $allowed_types, true)) {
                $question_type = $posted_type;
                $question_tag = null;
            } else {
                // The edit form does not always post a question_type; preserve existing.
                $question_type = null;
                $question_tag = $posted_type !== '' ? $posted_type : null;
            }

            // Keep the existing question number when editing
            $stmt = $conn->prepare("UPDATE ielts_listening_questions SET audio_id = ?, question_type = COALESCE(?, question_type), question_text = ?, option_a = ?, option_b = ?, option_c = ?, option_d = ?, correct_answer = ?, question_tag = COALESCE(?, question_tag), status = 'active' WHERE id = ?");
            $stmt->bind_param("issssssssi", $id_audio, $question_type, $pertanyaan, $opsi_a, $opsi_b, $opsi_c, $opsi_d, $jawaban_benar, $question_tag, $id_soal);

            if ($stmt->execute()) {
                $success = "Question updated successfully!";
            } else {
                $error = "Failed to update question: " . $conn->error;
            }
        }
    }
}

// Handle delete operations
if (isset($_GET['delete_audio'])) {
    if (!csrf_verify($_GET['csrf_token'] ?? '')) {
        $error = "Invalid security token. Please try again.";
    } else {
    $id = (int) $_GET['delete_audio'];

    // Get file path before deleting
    $file_query = $conn->prepare("SELECT audio_url FROM ielts_audio WHERE id = ?");
    $file_query->bind_param("i", $id);
    $file_query->execute();
    $file_data = $file_query->get_result()->fetch_assoc();
    $file_query->close();
    if (!empty($file_data['audio_url']) && !str_contains($file_data['audio_url'], 'soundcloud.com') && file_exists('../uploads/audio/' . $file_data['audio_url'])) {
        unlink('../uploads/audio/' . $file_data['audio_url']);
    }

    // Delete related questions first
    $del_questions = $conn->prepare("DELETE FROM ielts_listening_questions WHERE audio_id = ?");
    $del_questions->bind_param("i", $id);
    $del_questions->execute();
    $del_questions->close();

    // Delete audio
    $del_audio = $conn->prepare("DELETE FROM ielts_audio WHERE id = ?");
    $del_audio->bind_param("i", $id);
    if ($del_audio->execute()) {
        $success = "Audio and related questions deleted successfully!";
    } else {
        $error = "Failed to delete audio: " . $conn->error;
    }
    $del_audio->close();
    }
}

if (isset($_GET['delete_question'])) {
    if (!csrf_verify($_GET['csrf_token'] ?? '')) {
        $error = "Invalid security token. Please try again.";
    } else {
    $id = (int) $_GET['delete_question'];

    $del_question = $conn->prepare("DELETE FROM ielts_listening_questions WHERE id = ?");
    $del_question->bind_param("i", $id);
    if ($del_question->execute()) {
        $success = "Question deleted successfully!";
    } else {
        $error = "Failed to delete question: " . $conn->error;
    }
    $del_question->close();
    }
}

// Get data for editing
$edit_audio = null;
$edit_question = null;

if (isset($_GET['edit_audio'])) {
    $edit_id = (int) $_GET['edit_audio'];
    $edit_stmt = $conn->prepare("SELECT * FROM ielts_audio WHERE id = ?");
    $edit_stmt->bind_param("i", $edit_id);
    $edit_stmt->execute();
    $edit_audio = $edit_stmt->get_result()->fetch_assoc();
}

if (isset($_GET['edit_question'])) {
    $edit_id = (int) $_GET['edit_question'];
    $edit_stmt = $conn->prepare("SELECT * FROM ielts_listening_questions WHERE id = ?");
    $edit_stmt->bind_param("i", $edit_id);
    $edit_stmt->execute();
    $edit_question = $edit_stmt->get_result()->fetch_assoc();
}

// Handle part filter
$part_filter = isset($_GET['section']) ? $_GET['section'] : '';
$where_clause = " WHERE q.status = 'active' AND al.status = 'active'";
if ($part_filter && in_array($part_filter, ['1', '2', '3', '4'])) {
    $where_clause .= " AND al.part_number = " . (int)$part_filter;
}

// Get data for display
$audio_list = $conn->query("SELECT * FROM ielts_audio WHERE status = 'active' ORDER BY part_number, id");
$questions = $conn->query("
    SELECT q.*, al.title as audio_title, al.part_number 
    FROM ielts_listening_questions q 
    JOIN ielts_audio al ON q.audio_id = al.id 
    " . $where_clause . "
    ORDER BY al.part_number, q.id
");
$total_questions_query = $conn->query("SELECT COUNT(*) as total FROM ielts_listening_questions q JOIN ielts_audio al ON q.audio_id = al.id WHERE q.status = 'active' AND al.status = 'active'");
$total_questions = $total_questions_query->fetch_assoc()['total'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Listening - <?php echo htmlspecialchars($website_title); ?></title>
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

        .listening-admin {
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
            --adm-mono: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;
            --adm-danger-bg: #FEF2F2;
            --adm-danger-ink: #B91C1C;
            --adm-success-bg: #ECFDF5;
            --adm-success-ink: #047857;
            --adm-part-1-ink: #1D4ED8; --adm-part-1-bg: var(--section-listening-bg);
            --adm-part-2-ink: #B45309; --adm-part-2-bg: var(--section-speaking-bg);
            --adm-part-3-ink: #047857; --adm-part-3-bg: var(--section-reading-bg);
            --adm-part-4-ink: #6D28D9; --adm-part-4-bg: var(--section-writing-bg);
            max-width: 100%;
        }

        .listening-admin .adm-head { display: flex; align-items: flex-end; justify-content: space-between; gap: 1.25rem; flex-wrap: wrap; margin-bottom: 1.4rem; }
        .listening-admin .adm-eyebrow { margin: 0 0 0.35rem; font-size: 0.7rem; font-weight: 700; letter-spacing: 0.14em; text-transform: uppercase; color: var(--adm-accent); }
        .listening-admin .adm-title { margin: 0; font-family: var(--font-display); font-size: clamp(1.6rem, 2.8vw, 2rem); font-weight: 800; letter-spacing: -0.02em; line-height: 1.05; color: var(--adm-ink); }
        .listening-admin .adm-sub { margin: 0.5rem 0 0; color: var(--adm-muted); font-size: 0.9rem; }

        .listening-admin .stats-badge { background: var(--adm-surface); border: 1px solid var(--adm-line); border-radius: 10px; padding: 0.5rem 0.8rem; font-size: 0.78rem; font-weight: 600; color: var(--adm-ink-2); display: inline-flex; align-items: center; gap: 0.45rem; white-space: nowrap; }
        .listening-admin .stats-badge i { color: var(--adm-accent); }

        .listening-admin .content-card { background: var(--adm-surface); border: 1px solid var(--adm-line); border-radius: var(--adm-radius); padding: 1.5rem; margin-bottom: 1.25rem; box-shadow: var(--shadow-xs); }
        .listening-admin .section-title { display: flex; align-items: center; gap: 0.25rem; font-family: var(--font-display); font-size: 1.02rem; font-weight: 700; color: var(--adm-ink); margin: 0 0 1.15rem; padding-bottom: 0.85rem; border-bottom: 1px solid var(--adm-line-soft); }
        .listening-admin .section-title.text-primary,
        .listening-admin .section-title.text-success { color: var(--adm-ink) !important; }
        .listening-admin .section-title i { color: var(--adm-accent); }

        .listening-admin .table-custom { width: 100%; border-collapse: collapse; }
        .listening-admin .table-custom th { background: transparent; color: var(--adm-faint); font-weight: 700; font-size: 0.66rem; text-transform: uppercase; letter-spacing: 0.09em; padding: 0.65rem 1rem; border-bottom: 1px solid var(--adm-line-soft); text-align: left; }
        .listening-admin .table-custom td { padding: 0.8rem 1rem; border-bottom: 1px solid var(--adm-line-soft); vertical-align: middle; color: var(--adm-ink-2); font-size: 0.86rem; }
        .listening-admin .table-custom tbody tr:last-child td { border-bottom: none; }
        .listening-admin .table-custom tbody tr:hover td { background: var(--gray-50); }

        .listening-admin .badge-part { display: inline-flex; align-items: center; gap: 0.3rem; padding: 0.22rem 0.5rem; border-radius: 6px; font-size: 0.72rem; font-weight: 700; white-space: nowrap; }
        .listening-admin .badge-part-1 { background: var(--adm-part-1-bg); color: var(--adm-part-1-ink); }
        .listening-admin .badge-part-2 { background: var(--adm-part-2-bg); color: var(--adm-part-2-ink); }
        .listening-admin .badge-part-3 { background: var(--adm-part-3-bg); color: var(--adm-part-3-ink); }
        .listening-admin .badge-part-4 { background: var(--adm-part-4-bg); color: var(--adm-part-4-ink); }

        .listening-admin .btn-icon { width: 32px; height: 32px; display: inline-flex; align-items: center; justify-content: center; border-radius: 9px; background: var(--gray-100); color: var(--adm-muted); border: none; transition: background 0.15s var(--ease-out), color 0.15s var(--ease-out); }
        .listening-admin .btn-icon:hover { background: var(--adm-accent); color: var(--adm-on-accent); }
        .listening-admin .btn-icon.delete:hover { background: var(--adm-danger-ink); color: var(--adm-on-accent); }

        .listening-admin .btn { border-radius: 10px; font-weight: 600; font-size: 0.84rem; transition: background 0.15s var(--ease-out), border-color 0.15s var(--ease-out), color 0.15s var(--ease-out); }
        .listening-admin .btn-primary { background: var(--adm-accent); border-color: var(--adm-accent); color: var(--adm-on-accent); }
        .listening-admin .btn-primary:hover { background: var(--adm-accent-hover); border-color: var(--adm-accent-hover); color: var(--adm-on-accent); }
        .listening-admin .btn-success { background: var(--adm-accent); border-color: var(--adm-accent); color: var(--adm-on-accent); }
        .listening-admin .btn-success:hover { background: var(--adm-accent-hover); border-color: var(--adm-accent-hover); color: var(--adm-on-accent); }
        .listening-admin .btn-light { background: var(--gray-100); border-color: var(--adm-line); color: var(--adm-ink-2); }
        .listening-admin .btn-light:hover { background: var(--gray-200); color: var(--adm-ink); }
        .listening-admin .btn-outline-secondary { color: var(--adm-ink-2); border-color: var(--adm-line); background: var(--adm-surface); }
        .listening-admin .btn-outline-secondary:hover { background: var(--gray-100); color: var(--adm-ink); border-color: var(--adm-line); }
        .listening-admin .btn-outline-primary { color: var(--adm-accent); border-color: var(--adm-accent); }
        .listening-admin .btn-outline-primary:hover { background: var(--adm-accent); border-color: var(--adm-accent); color: var(--adm-on-accent); }
        .listening-admin .btn:focus-visible,
        .listening-admin .btn-icon:focus-visible,
        .listening-admin a:focus-visible { outline: 2px solid var(--adm-accent); outline-offset: 2px; }

        .listening-admin .adm-tabs { display: flex; flex-wrap: wrap; gap: 0.35rem; }
        .listening-admin .adm-tab { display: inline-flex; align-items: center; padding: 0.4rem 0.7rem; border: 1px solid var(--adm-line); border-radius: 8px; font-size: 0.76rem; font-weight: 600; color: var(--adm-ink-2); text-decoration: none; background: var(--adm-surface); white-space: nowrap; }
        .listening-admin .adm-tab:hover { background: var(--gray-50); color: var(--adm-ink); }
        .listening-admin .adm-tab.active { background: var(--adm-accent); border-color: var(--adm-accent); color: var(--adm-on-accent); }

        .listening-admin .info-card { background: var(--gray-50); border: 1px solid var(--adm-line); border-radius: 12px; padding: 1.25rem; margin-bottom: 1.25rem; }
        .listening-admin .section-header { font-size: 0.92rem; font-weight: 700; color: var(--adm-ink); margin-bottom: 0.9rem; display: flex; align-items: center; gap: 0.5rem; }
        .listening-admin .code-block { background: var(--ielts-navy); color: var(--gray-100); padding: 0.45rem 0.8rem; border-radius: 6px; font-family: var(--adm-mono); font-size: 0.82rem; }

        .listening-admin .form-control,
        .listening-admin .form-select { border-radius: 10px; border: 1px solid var(--adm-line); color: var(--adm-ink); font-size: 0.88rem; padding: 0.55rem 0.75rem; }
        .listening-admin .form-control:focus,
        .listening-admin .form-select:focus { border-color: var(--adm-accent); box-shadow: 0 0 0 3px var(--ielts-primary-subtle); }
        .listening-admin .form-label,
        .listening-admin label { color: var(--adm-ink-2); }
        .listening-admin .input-group-text { background: var(--gray-100); border-color: var(--adm-line); color: var(--adm-ink-2); }
        .listening-admin .form-text { color: var(--adm-faint); }

        .listening-admin .alert { border-radius: 12px; border: 1px solid transparent; font-size: 0.86rem; }
        .listening-admin .alert-danger { background: var(--adm-danger-bg); color: var(--adm-danger-ink); }
        .listening-admin .alert-success { background: var(--adm-success-bg); color: var(--adm-success-ink); }

        @media (max-width: 640px) {
            .listening-admin .content-card { padding: 1.1rem; }
            .listening-admin .table-custom,
            .listening-admin .table-custom tbody,
            .listening-admin .table-custom tr,
            .listening-admin .table-custom td { display: block; width: 100%; }
            .listening-admin .table-custom thead { display: none; }
            .listening-admin .table-custom tr { padding: 0.8rem 0; border-top: 1px solid var(--adm-line-soft); }
            .listening-admin .table-custom tr:first-child { border-top: none; }
            .listening-admin .table-custom td { display: flex; align-items: center; justify-content: space-between; gap: 1rem; padding: 0.25rem 0; border: none; text-align: left; }
            .listening-admin .table-custom td::before { content: attr(data-label); font-size: 0.62rem; font-weight: 700; letter-spacing: 0.08em; text-transform: uppercase; color: var(--adm-faint); flex: 0 0 auto; }
            .listening-admin .table-custom td[data-label="Title"] { display: block; }
            .listening-admin .table-custom td[data-label="Title"]::before { content: none; }
            .listening-admin .table-custom td.adm-empty { display: block; text-align: center; padding: 1.5rem 0; }
            .listening-admin .table-custom td.adm-empty::before { content: none; }
            .listening-admin .table-custom td.text-end { justify-content: flex-start; gap: 0.4rem; flex-wrap: wrap; }
        }
        @media (prefers-reduced-motion: reduce) {
            .listening-admin .btn, .listening-admin .btn-icon { transition: none; }
        }
    </style>
</head>
<body>
    <div class="container-fluid p-0">
        <div class="row g-0">
            <!-- Sidebar -->
            <?php include 'sidebar.php'; ?>

            <!-- Main Content -->
            <div class="col-md-10 offset-md-2 main-content listening-admin">
                
                <!-- Header -->
                <div class="adm-head">
                    <div>
                        <p class="adm-eyebrow">Content management &middot; Listening</p>
                        <h1 class="adm-title">Listening</h1>
                        <p class="adm-sub">Manage IELTS Academic listening audio and questions &mdash; Sections 1&ndash;4</p>
                    </div>
                    <div class="d-flex gap-2">
                        <div class="stats-badge">
                            <i class="fas fa-music text-primary"></i>
                            <span><?php echo $audio_list->num_rows; ?> Audio Files</span>
                        </div>
                        <div class="stats-badge">
                            <i class="fas fa-question-circle text-success"></i>
                            <span><?php echo $questions->num_rows; ?> Questions</span>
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

                <!-- Edit Forms -->
                <?php if ($edit_audio): ?>
                    <div class="content-card">
                        <div class="section-title text-primary"><i class="fas fa-edit me-2"></i>Edit Audio</div>
                        <form method="POST" enctype="multipart/form-data">
                            <?php echo csrf_field(); ?>
                            <input type="hidden" name="action" value="edit_audio">
                            <input type="hidden" name="id_audio" value="<?php echo $edit_audio['id']; ?>">
                            
                            <div class="row g-3">
                                <div class="col-md-6">
                                    <label class="form-label fw-medium text-secondary">Audio Title</label>
                                    <input type="text" name="judul" class="form-control" value="<?php echo htmlspecialchars($edit_audio['title']); ?>" required>
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label fw-medium text-secondary">Section</label>
                                    <select name="tipe_part" class="form-select" required>
                                        <option value="1" <?php echo $edit_audio['part_number'] == '1' ? 'selected' : ''; ?>>Section 1 — Social/Survival Conversation</option>
                                        <option value="2" <?php echo $edit_audio['part_number'] == '2' ? 'selected' : ''; ?>>Section 2 — Social Monologue</option>
                                        <option value="3" <?php echo $edit_audio['part_number'] == '3' ? 'selected' : ''; ?>>Section 3 — Academic Discussion</option>
                                        <option value="4" <?php echo $edit_audio['part_number'] == '4' ? 'selected' : ''; ?>>Section 4 — Academic Monologue</option>
                                    </select>
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label fw-medium text-secondary">SoundCloud URL (Optional)</label>
                                    <input type="url" name="soundcloud_url" class="form-control" placeholder="https://soundcloud.com/..." value="<?php echo str_contains((string)$edit_audio['audio_url'], 'soundcloud.com') ? htmlspecialchars($edit_audio['audio_url']) : ''; ?>">
                                    <div class="form-text mt-1">Paste a full SoundCloud track URL here. This overrides any uploaded file.</div>
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label fw-medium text-secondary">Audio File (.mp3)</label>
                                    <input type="file" name="audio_file" class="form-control" accept=".mp3,.wav,.ogg">
                                    <?php if (!empty($edit_audio['audio_url'])): ?>
                                        <div class="mt-2 text-muted small"><i class="fas fa-file-audio me-1"></i> Current file: <?php echo htmlspecialchars($edit_audio['audio_url']); ?></div>
                                    <?php endif; ?>
                                </div>
                                <div class="col-12">
                                    <label class="form-label fw-medium text-secondary">Transcript</label>
                                    <textarea name="transcript" class="form-control" rows="4" required><?php echo htmlspecialchars($edit_audio['transcript']); ?></textarea>
                                </div>
                                <div class="col-12 mt-4">
                                    <button type="submit" class="btn btn-primary px-4 rounded-pill"><i class="fas fa-save me-2"></i>Update Audio</button>
                                    <a href="manage_listening.php" class="btn btn-light px-4 rounded-pill ms-2 text-secondary">Cancel</a>
                                </div>
                            </div>
                        </form>
                    </div>
                <?php endif; ?>

                <?php if ($edit_question): ?>
                    <div class="content-card">
                        <div class="section-title text-primary"><i class="fas fa-edit me-2"></i>Edit Question</div>
                        <form method="POST">
                            <?php echo csrf_field(); ?>
                            <input type="hidden" name="action" value="edit_question">
                            <input type="hidden" name="id_soal" value="<?php echo $edit_question['id']; ?>">
                            
                            <div class="row g-3">
                                <div class="col-md-6">
                                    <label class="form-label fw-medium text-secondary">Linked Audio</label>
                                    <select name="id_audio" class="form-select" required>
                                        <?php
                                        $audio_list->data_seek(0);
                                        while ($audio = $audio_list->fetch_assoc()):
                                            ?>
                                            <option value="<?php echo $audio['id']; ?>" <?php echo $edit_question['audio_id'] == $audio['id'] ? 'selected' : ''; ?>>
                                                Section <?php echo $audio['part_number']; ?> — <?php echo htmlspecialchars($audio['title']); ?>
                                            </option>
                                        <?php endwhile; ?>
                                    </select>
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label fw-medium text-secondary">Question ID</label>
                                    <input type="text" class="form-control bg-light" value="#<?php echo $edit_question['id']; ?>" readonly>
                                </div>
                                <div class="col-12">
                                    <label class="form-label fw-medium text-secondary">Question Text</label>
                                    <textarea name="pertanyaan" class="form-control" rows="2" required><?php echo htmlspecialchars($edit_question['question_text']); ?></textarea>
                                </div>
                                <div class="col-md-6">
                                    <div class="input-group">
                                        <span class="input-group-text bg-light fw-bold text-secondary">A</span>
                                        <input type="text" name="opsi_a" class="form-control" value="<?php echo htmlspecialchars($edit_question['option_a']); ?>" required>
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <div class="input-group">
                                        <span class="input-group-text bg-light fw-bold text-secondary">B</span>
                                        <input type="text" name="opsi_b" class="form-control" value="<?php echo htmlspecialchars($edit_question['option_b']); ?>" required>
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <div class="input-group">
                                        <span class="input-group-text bg-light fw-bold text-secondary">C</span>
                                        <input type="text" name="opsi_c" class="form-control" value="<?php echo htmlspecialchars($edit_question['option_c']); ?>" required>
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <div class="input-group">
                                        <span class="input-group-text bg-light fw-bold text-secondary">D</span>
                                        <input type="text" name="opsi_d" class="form-control" value="<?php echo htmlspecialchars($edit_question['option_d']); ?>" required>
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label fw-medium text-secondary mt-2">Correct Answer</label>
                                    <select name="jawaban_benar" class="form-select" required>
                                        <option value="A" <?php echo $edit_question['correct_answer'] == 'A' ? 'selected' : ''; ?>>A</option>
                                        <option value="B" <?php echo $edit_question['correct_answer'] == 'B' ? 'selected' : ''; ?>>B</option>
                                        <option value="C" <?php echo $edit_question['correct_answer'] == 'C' ? 'selected' : ''; ?>>C</option>
                                        <option value="D" <?php echo $edit_question['correct_answer'] == 'D' ? 'selected' : ''; ?>>D</option>
                                    </select>
                                </div>
                                <div class="col-12 mt-4">
                                    <button type="submit" class="btn btn-primary px-4 rounded-pill"><i class="fas fa-save me-2"></i>Update Question</button>
                                    <a href="manage_listening.php" class="btn btn-light px-4 rounded-pill ms-2 text-secondary">Cancel</a>
                                </div>
                            </div>
                        </form>
                    </div>
                <?php endif; ?>

                <!-- Manage Specific Audio View -->
                <?php if (isset($_GET['manage_audio'])): 
                    $manage_audio_id = (int) $_GET['manage_audio'];
                    $audio_stmt = $conn->prepare("SELECT * FROM ielts_audio WHERE id = ?");
                    $audio_stmt->bind_param("i", $manage_audio_id);
                    $audio_stmt->execute();
                    $manage_audio = $audio_stmt->get_result()->fetch_assoc();

                    if (!$manage_audio): echo '<div class="alert alert-danger">Audio not found!</div>';
                    else:
                        $questions_stmt = $conn->prepare("SELECT * FROM ielts_listening_questions WHERE audio_id = ? ORDER BY question_number, id");
                        $questions_stmt->bind_param("i", $manage_audio_id);
                        $questions_stmt->execute();
                        $audio_questions = $questions_stmt->get_result();
                ?>
                    <div class="content-card">
                        <div class="d-flex justify-content-between align-items-center mb-4 pb-3 border-bottom">
                            <div>
                                <h4 class="mb-1 fw-bold text-dark"><?php echo htmlspecialchars($manage_audio['title']); ?></h4>
                                <div class="d-flex gap-2 align-items-center">
                                    <span class="badge-part badge-part-<?php echo strtolower($manage_audio['part_number']); ?>">
                                        <i class="fas fa-layer-group me-1"></i> Section <?php echo $manage_audio['part_number']; ?>
                                    </span>
                                    <span class="text-muted small"><i class="fas fa-clock me-1"></i> ID: <?php echo $manage_audio['id']; ?></span>
                                </div>
                            </div>
                            <a href="manage_listening.php" class="btn btn-outline-secondary btn-sm rounded-pill px-3">
                                <i class="fas fa-arrow-left me-2"></i>Back
                            </a>
                        </div>

                        <div class="row g-4">
                            <div class="col-lg-8">
                                <div class="info-card">
                                    <div class="d-flex align-items-center gap-2 mb-3">
                                        <i class="fas fa-align-left text-primary"></i>
                                        <h6 class="mb-0 fw-bold">Transcript</h6>
                                    </div>
                                    <p class="text-secondary small mb-4" style="line-height: 1.6; white-space: pre-wrap;"><?php echo htmlspecialchars($manage_audio['transcript']); ?></p>
                                    
                                    <?php if (!empty($manage_audio['audio_url'])): ?>
                                        <div class="bg-white p-3 rounded border">
                                            <div class="mb-2 small fw-bold text-muted">Audio Preview</div>
                                            <?php if (str_contains((string)$manage_audio['audio_url'], 'soundcloud.com')): ?>
                                                <iframe width="100%" height="166" scrolling="no" frameborder="no" allow="autoplay; encrypted-media" src="https://w.soundcloud.com/player/?url=<?php echo urlencode($manage_audio['audio_url']); ?>&color=%232563eb&auto_play=false&hide_related=true&show_comments=false&show_user=false&show_reposts=false&show_teaser=false&sharing=false&like=false&show_playcount=false&visual=false"></iframe>
                                            <?php else: ?>
                                                <audio controls class="w-100">
                                                    <source src="../uploads/audio/<?php echo htmlspecialchars($manage_audio['audio_url']); ?>" type="audio/mpeg">
                                                </audio>
                                            <?php endif; ?>
                                        </div>
                                    <?php endif; ?>
                                </div>
                            </div>
                            <div class="col-lg-4">
                                <div class="info-card bg-white h-100">
                                    <h6 class="mb-3 fw-bold text-dark">Actions</h6>
                                    <div class="d-grid gap-2">
                                        <button type="button" class="btn btn-success btn-sm py-2 rounded-pill" onclick="document.getElementById('addQuestionForm').style.display = 'block'; window.location.hash = 'addQuestionForm';">
                                            <i class="fas fa-plus me-2"></i>Add Question
                                        </button>
                                        <a href="?edit_audio=<?php echo $manage_audio_id; ?>" class="btn btn-light btn-sm py-2 rounded-pill text-start px-3 border">
                                            <i class="fas fa-pencil-alt me-2 text-warning"></i>Edit Information
                                        </a>
                                        <a href="?delete_audio=<?php echo $manage_audio_id; ?>&amp;csrf_token=<?php echo urlencode(csrf_token()); ?>" class="btn btn-light btn-sm py-2 rounded-pill text-start px-3 border text-danger" onclick="return confirm('Delete this audio and all its questions?')">
                                            <i class="fas fa-trash me-2"></i>Delete Entire Set
                                        </a>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Add Question Inline Form -->
                        <div id="addQuestionForm" class="mt-4 p-4 border rounded-3 bg-light" style="display: none;">
                            <h5 class="mb-3 section-title border-0 pb-0 text-success"><i class="fas fa-plus-circle me-2"></i>Add New Question</h5>
                            <form method="POST">
                            <?php echo csrf_field(); ?>
                                <input type="hidden" name="action" value="add_question">
                                <input type="hidden" name="id_audio" value="<?php echo $manage_audio_id; ?>">
                                
                                <div class="row g-3">
                                    <div class="col-12">
                                        <textarea name="pertanyaan" class="form-control" rows="2" placeholder="Question text..." required></textarea>
                                    </div>
                                    <div class="col-md-6">
                                        <input type="text" name="opsi_a" class="form-control" placeholder="Option A" required>
                                    </div>
                                    <div class="col-md-6">
                                        <input type="text" name="opsi_b" class="form-control" placeholder="Option B" required>
                                    </div>
                                    <div class="col-md-6">
                                        <input type="text" name="opsi_c" class="form-control" placeholder="Option C" required>
                                    </div>
                                    <div class="col-md-6">
                                        <input type="text" name="opsi_d" class="form-control" placeholder="Option D" required>
                                    </div>
                                    <div class="col-md-6">
                                        <select name="jawaban_benar" class="form-select" required>
                                            <option value="">Select Correct Answer...</option>
                                            <option value="A">Answer A</option>
                                            <option value="B">Answer B</option>
                                            <option value="C">Answer C</option>
                                            <option value="D">Answer D</option>
                                        </select>
                                    </div>
                                    <div class="col-md-6">
                                        <select name="question_type" class="form-select">
                                            <option value="">Skill Type (Optional)</option>
                                            <?php $skills = getSkillOptions('listening'); foreach ($skills as $key => $label): ?>
                                                <option value="<?php echo $key; ?>"><?php echo htmlspecialchars($label); ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                    <div class="col-12 text-end">
                                        <button type="submit" class="btn btn-success px-4 rounded-pill">Add Question</button>
                                    </div>
                                </div>
                            </form>
                        </div>
                    </div>
                <?php endif; endif; ?>

                <!-- Default View: Add New & List -->
                <?php if (!$edit_audio && !$edit_question && !isset($_GET['manage_audio'])): ?>
                    <div class="content-card">
                        <div class="section-title"><i class="fas fa-cloud-upload-alt me-2 text-primary"></i>Add New Material</div>
                        <p class="text-muted small mb-4">Upload a new audio file and add its first question to get started.</p>
                        
                        <form method="POST" enctype="multipart/form-data">
                            <?php echo csrf_field(); ?>
                            <input type="hidden" name="action" value="add_audio_with_question">
                            
                            <div class="row g-4">
                                <div class="col-lg-5">
                                    <div class="info-card h-100">
                                        <div class="section-header text-primary"><i class="fas fa-music"></i> Audio Details</div>
                                        <div class="mb-3">
                                            <label class="form-label small fw-bold">Title</label>
                                            <input type="text" name="judul" class="form-control" required>
                                        </div>
                                        <div class="mb-3">
                                            <label class="form-label small fw-bold">Section</label>
                                            <select name="tipe_part" class="form-select" required>
                                                <option value="1">Section 1 — Social/Survival</option>
                                                <option value="2">Section 2 — Social Monologue</option>
                                                <option value="3">Section 3 — Academic Discussion</option>
                                                <option value="4">Section 4 — Academic Monologue</option>
                                            </select>
                                        </div>
                                        <div class="mb-3">
                                            <label class="form-label small fw-bold">SoundCloud URL (Optional)</label>
                                            <input type="url" name="soundcloud_url" class="form-control" placeholder="https://soundcloud.com/...">
                                        </div>
                                        <div class="mb-3">
                                            <label class="form-label small fw-bold">OR File (.mp3)</label>
                                            <input type="file" name="audio_file" class="form-control" accept=".mp3,.wav,.ogg">
                                        </div>
                                        <div>
                                            <label class="form-label small fw-bold">Transcript</label>
                                            <textarea name="transcript" class="form-control" rows="3" required></textarea>
                                        </div>
                                    </div>
                                </div>
                                <div class="col-lg-7">
                                    <div class="info-card h-100 bg-white border-warning">
                                        <div class="section-header text-warning"><i class="fas fa-question-circle"></i> First Question</div>
                                        <div class="mb-3">
                                            <textarea name="pertanyaan" class="form-control" rows="2" placeholder="Question..." required></textarea>
                                        </div>
                                        <div class="row g-2 mb-3">
                                            <div class="col-6"><input type="text" name="opsi_a" class="form-control form-control-sm" placeholder="A" required></div>
                                            <div class="col-6"><input type="text" name="opsi_b" class="form-control form-control-sm" placeholder="B" required></div>
                                            <div class="col-6"><input type="text" name="opsi_c" class="form-control form-control-sm" placeholder="C" required></div>
                                            <div class="col-6"><input type="text" name="opsi_d" class="form-control form-control-sm" placeholder="D" required></div>
                                        </div>
                                        <div class="row g-2 align-items-center">
                                            <div class="col-md-6">
                                                <select name="jawaban_benar" class="form-select form-select-sm" required>
                                                    <option value="">Correct Answer...</option>
                                                    <option value="A">A</option><option value="B">B</option><option value="C">C</option><option value="D">D</option>
                                                </select>
                                            </div>
                                            <div class="col-md-6 text-end">
                                                <button type="submit" class="btn btn-primary rounded-pill px-4 btn-sm">Save & Add</button>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </form>
                    </div>

                    <div class="content-card p-0 overflow-hidden">
                        <div class="p-4 border-bottom d-flex justify-content-between align-items-center">
                            <h5 class="mb-0 fw-bold">Audio Library</h5>
                            <nav class="adm-tabs" aria-label="Filter audio by section">
                                <a href="manage_listening.php" class="adm-tab <?php echo $part_filter == '' ? 'active' : ''; ?>">All</a>
                                <a href="?section=1" class="adm-tab <?php echo $part_filter == '1' ? 'active' : ''; ?>">Section 1</a>
                                <a href="?section=2" class="adm-tab <?php echo $part_filter == '2' ? 'active' : ''; ?>">Section 2</a>
                                <a href="?section=3" class="adm-tab <?php echo $part_filter == '3' ? 'active' : ''; ?>">Section 3</a>
                                <a href="?section=4" class="adm-tab <?php echo $part_filter == '4' ? 'active' : ''; ?>">Section 4</a>
                            </nav>
                        </div>
                        <div class="table-responsive">
                            <table class="table-custom">
                                <thead>
                                    <tr>
                                        <th style="width: 50px;">ID</th>
                                        <th>Title & Transcript</th>
                                        <th>Section</th>
                                        <th>Audio</th>
                                        <th class="text-end">Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php 
                                    $audio_list->data_seek(0);
                                    if ($audio_list->num_rows > 0):
                                        while ($row = $audio_list->fetch_assoc()):
                                            // Handle filtering
                                            if ($part_filter && $row['part_number'] != $part_filter) continue;
                                    ?>
                                    <tr>
                                        <td data-label="ID"><span class="text-muted small">#<?php echo $row['id']; ?></span></td>
                                        <td data-label="Title">
                                            <div class="fw-bold text-dark mb-1"><?php echo htmlspecialchars($row['title']); ?></div>
                                            <div class="text-muted small text-truncate" style="max-width: 300px;"><?php echo htmlspecialchars($row['transcript']); ?></div>
                                        </td>
                                        <td data-label="Section">
                                            <span class="badge-part badge-part-<?php echo strtolower($row['part_number']); ?>">
                                                Section <?php echo $row['part_number']; ?>
                                            </span>
                                        </td>
                                        <td data-label="Audio">
                                            <?php if (str_contains((string)$row['audio_url'], 'soundcloud.com')): ?>
                                                <span class="badge bg-primary text-white"><i class="fab fa-soundcloud me-1"></i> SoundCloud</span>
                                            <?php elseif (!empty($row['audio_url'])): ?>
                                                <i class="fas fa-volume-up text-secondary" title="<?php echo htmlspecialchars($row['audio_url']); ?>"></i>
                                            <?php else: ?>
                                                <span class="text-muted">-</span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="text-end" data-label="Actions">
                                            <a href="?manage_audio=<?php echo $row['id']; ?>" class="btn-icon" title="Manage Questions">
                                                <i class="fas fa-list-ul"></i>
                                            </a>
                                            <a href="?edit_audio=<?php echo $row['id']; ?>" class="btn-icon" title="Edit">
                                                <i class="fas fa-pencil-alt"></i>
                                            </a>
                                            <a href="?delete_audio=<?php echo $row['id']; ?>&amp;csrf_token=<?php echo urlencode(csrf_token()); ?>" class="btn-icon delete" onclick="return confirm('Are you sure? This will delete the audio and ALL its questions.')" title="Delete">
                                                <i class="fas fa-trash"></i>
                                            </a>
                                        </td>
                                    </tr>
                                    <?php endwhile; else: ?>
                                    <tr><td colspan="5" class="adm-empty">No audio files found.</td></tr>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                <?php endif; ?>

            </div>
        </div>
    </div>
    
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>