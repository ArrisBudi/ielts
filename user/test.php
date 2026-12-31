<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);

// Configure session
ini_set('session.gc_maxlifetime', 14400); // 4 hours
ini_set('session.cookie_lifetime', 14400);
session_set_cookie_params(14400);

session_start();

// Refresh session activity
if (isset($_SESSION['LAST_ACTIVITY']) && (time() - $_SESSION['LAST_ACTIVITY'] > 1800)) {
    session_unset();
    session_destroy();
    header("Location: ../login.php?message=Session expired.");
    exit();
}
$_SESSION['LAST_ACTIVITY'] = time();

require_once '../includes/config.php';
require_once '../includes/settings.php';
require_once '../includes/test_helper.php';
require_once '../includes/PackageHelper.php';
require_once '../includes/TripayHelper.php';

// Auth Check
if (!isset($_SESSION['user_id']) || !isset($_SESSION['role']) || $_SESSION['role'] !== 'student') {
    header("Location: ../login.php");
    exit();
}

$website_title = getWebsiteTitle();
$section = $_GET['section'] ?? 'listening';
$question_num = (int) ($_GET['q'] ?? 1);
$start_new = $_GET['start'] ?? 0;
$test_type = $_GET['type'] ?? 'exam';
$package_id = $_GET['package'] ?? null;

// Practice mode is treated as a trial-like single-section practice run.
if ($test_type === 'practice_test') {
    $test_type = 'trial';
}
if (!in_array($test_type, ['trial', 'exam'])) {
    $test_type = 'exam';
}
// Build reusable package URL fragment for all internal redirects
$pkg_url = !empty($package_id) ? "&package=" . urlencode($package_id) : "";

// ============================================================
// SESSION MANAGEMENT — Consolidated Flow
// ============================================================

// Helper: restore PHP session from DB row
function restoreSessionFromDB($db_row) {
    $_SESSION['test_session'] = $db_row['test_session'];
    $_SESSION['test_type'] = $db_row['test_type'];
    $_SESSION['current_section'] = $db_row['current_section'] ?? 'listening';
    if (!empty($db_row['test_started_at'])) {
        $_SESSION['test_start_time'] = strtotime($db_row['test_started_at']);
    }
    if (!empty($db_row['section_started_at'])) {
        $_SESSION['section_start_time'] = strtotime($db_row['section_started_at']);
    }
}

function buildResumeUrl($db_row) {
    $s = $db_row['current_section'] ?? 'listening';
    $q = max(1, (int)($db_row['current_question'] ?? 1));
    $t = $db_row['test_type'] ?? 'exam';
    $pkg = !empty($db_row['package_id']) ? "&package=" . urlencode($db_row['package_id']) : "";
    return "test.php?section=$s&q=$q&type=$t$pkg";
}

// ----- STEP 1: START NEW TEST -----
if ($start_new) {
    // Payment gate for paid packages
    if ($test_type === 'exam' && !empty($package_id)) {
        $pkgPrice = TripayHelper::getPackagePrice($conn, $package_id);
        if ($pkgPrice > 0 && !TripayHelper::hasUserPaid($conn, $_SESSION['user_id'], $package_id)) {
            header("Location: checkout.php?package=" . urlencode($package_id));
            exit();
        }
        
        // Check retake limit and expiry
        $access = isPackageAccessible($_SESSION['user_id'], $package_id);
        if (!$access['allowed'] && $access['reason'] !== 'unpaid') {
            $_SESSION['package_error'] = $access['reason'];
            header("Location: packages.php?error=access_denied");
            exit();
        }
    }

    // Abandon ALL active sessions (across all packages) to prevent stale sessions
    abandonAllActiveSessions($_SESSION['user_id']);
    
    // Clear PHP session
    clearTestSessionFromPHP();
    unset($_SESSION['test_content_set_id']);

    // Create fresh session
    $_SESSION['test_session'] = generateTestSession();
    $_SESSION['test_start_time'] = time();
    $_SESSION['test_type'] = $test_type;
    $_SESSION['current_section'] = $section;
    $_SESSION['section_start_time'] = time();

    if ($test_type == 'trial') {
        generateTrialQuestions($_SESSION['test_session'], $_SESSION['user_id'], $section);
    } else {
        $seeded = false;
        if (!empty($package_id)) {
            $seeded = seedTestFromPackage($_SESSION['test_session'], $_SESSION['user_id'], $package_id);
        }
        if (!$seeded) {
            generateRandomizedQuestions($_SESSION['test_session'], $_SESSION['user_id']);
        }
    }

    upsertTestSession(
        $_SESSION['test_session'],
        $_SESSION['user_id'],
        $test_type,
        $section,
        1,
        $_SESSION['test_start_time'],
        $_SESSION['section_start_time'],
        $package_id
    );

    if (function_exists('applyContentSetIdToSession')) {
        applyContentSetIdToSession($_SESSION['test_session'], $_SESSION['test_content_set_id'] ?? null);
    }

    $start_package_param = $package_id ? "&package=" . urlencode($package_id) : "";
    header("Location: test.php?section=$section&q=1&type=$test_type$start_package_param");
    exit();
}

// ----- STEP 2: RESUME OR FIND ACTIVE SESSION -----
// Check if PHP session is valid and matches the current request
$need_db_lookup = false;

if (isset($_SESSION['test_session'])) {
    // PHP session exists — validate it against DB
    $php_session_row = getTestSessionRow($_SESSION['test_session'], $_SESSION['user_id']);
    
    if (!$php_session_row || $php_session_row['status'] !== 'active') {
        clearTestSessionFromPHP();
        $need_db_lookup = true;
    } elseif (!empty($package_id) && ($php_session_row['package_id'] ?? '') !== $package_id) {
        clearTestSessionFromPHP();
        $need_db_lookup = true;
    } else {
        $db_section = $php_session_row['current_section'] ?? $section;
        $db_question = max(1, (int)($php_session_row['current_question'] ?? $question_num));
        $db_type = $php_session_row['test_type'] ?? $test_type;
        $db_pkg = $php_session_row['package_id'] ?? null;
        
        if ($test_type !== $db_type) {
            $pkg_param = $db_pkg ? "&package=" . urlencode($db_pkg) : "";
            header("Location: test.php?section=$section&q=$question_num&type=$db_type$pkg_param");
            exit();
        }
        if (empty($package_id) && !empty($db_pkg)) {
            $package_id = $db_pkg;
            $pkg_url = "&package=" . urlencode($package_id);
        }
    }
} else {
    $need_db_lookup = true;
}

if ($need_db_lookup) {
    $active_session = getActiveTestSessionRow($_SESSION['user_id'], $package_id);
    
    if ($active_session) {
        restoreSessionFromDB($active_session);
        
        $resume_section = $active_session['current_section'] ?? 'listening';
        $resume_q = max(1, (int)($active_session['current_question'] ?? 1));
        $resume_type = $active_session['test_type'] ?? 'exam';
        $resume_pkg = $active_session['package_id'] ?? null;
        
        $url_matches = ($section === $resume_section && $question_num === $resume_q && $test_type === $resume_type);
        $pkg_matches = (empty($package_id) && empty($resume_pkg)) || ($package_id === $resume_pkg);
        
        if (!$url_matches || !$pkg_matches) {
            header("Location: " . buildResumeUrl($active_session));
            exit();
        }
        if (empty($package_id) && !empty($resume_pkg)) {
            $package_id = $resume_pkg;
            $pkg_url = "&package=" . urlencode($package_id);
        }
    } else {
        if (!empty($package_id)) {
            header("Location: packages.php");
            exit();
        }
        header("Location: test.php?start=1&type=$test_type&section=$section");
        exit();
    }
}

// ----- STEP 2b: PACKAGE ACCESS CHECK ON RESUME -----
if ($test_type === 'exam' && !empty($package_id)) {
    $access = isPackageAccessible($_SESSION['user_id'], $package_id);
    if (!$access['allowed'] && $access['reason'] !== 'unpaid') {
        if (isset($_SESSION['test_session'])) {
            markTestSessionCompleted($_SESSION['test_session'], $_SESSION['user_id']);
            clearTestSessionFromPHP();
        }
        $_SESSION['package_error'] = $access['reason'];
        header("Location: packages.php?error=access_denied");
        exit();
    }
}

$session_row = getTestSessionRow($_SESSION['test_session'], $_SESSION['user_id']);
if (!$session_row) {
    $fallback_test_started = $_SESSION['test_start_time'] ?? time();
    $fallback_section_started = $_SESSION['section_start_time'] ?? time();
    upsertTestSession(
        $_SESSION['test_session'],
        $_SESSION['user_id'],
        $test_type,
        $section,
        $question_num,
        $fallback_test_started,
        $fallback_section_started,
        $package_id
    );
    $session_row = getTestSessionRow($_SESSION['test_session'], $_SESSION['user_id']);
}

if ($session_row && (int)$session_row['violation_count'] >= 5) {
    markTestSessionCompleted($_SESSION['test_session'], $_SESSION['user_id']);
    if ($test_type == 'trial') {
        header("Location: result.php?type=trial&section=$section");
    } else {
        header("Location: result.php?type=exam");
    }
    exit();
}

$remaining_time = getRemainingTimeForSection($_SESSION['test_session'], $_SESSION['user_id'], $section);

// Sequence Validation for Exam
if ($_SESSION['test_type'] == 'exam') {
    $required_sections = ['listening', 'reading', 'writing', 'speaking'];
    $current_section_index = array_search($section, $required_sections);

    for ($i = 0; $i < $current_section_index; $i++) {
        $prev_section = $required_sections[$i];
        if (!checkSectionCompleted($_SESSION['test_session'], $prev_section)) {
            header("Location: test.php?section=$prev_section&q=1&type=exam$pkg_url");
            exit();
        }
    }
}

// Handle Answer Submission
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    if ($remaining_time <= 0) {
        if ($test_type == 'trial') {
            markTestSessionCompleted($_SESSION['test_session'], $_SESSION['user_id']);
            header("Location: result.php?type=trial&section=$section");
        } else {
            if ($section == 'listening') {
                $_SESSION['section_start_time'] = time();
                updateSectionStart($_SESSION['test_session'], $_SESSION['user_id'], 'reading');
                header("Location: test.php?section=reading&q=1&type=exam$pkg_url");
            } elseif ($section == 'reading') {
                $_SESSION['section_start_time'] = time();
                updateSectionStart($_SESSION['test_session'], $_SESSION['user_id'], 'writing');
                header("Location: test.php?section=writing&q=1&type=exam$pkg_url");
            } elseif ($section == 'writing') {
                $_SESSION['section_start_time'] = time();
                updateSectionStart($_SESSION['test_session'], $_SESSION['user_id'], 'speaking');
                header("Location: test.php?section=speaking&q=1&type=exam$pkg_url");
            } else {
                markTestSessionCompleted($_SESSION['test_session'], $_SESSION['user_id']);
                header("Location: result.php?type=exam");
            }
        }
        exit();
    }

    $answer = isset($_POST['answer']) && is_string($_POST['answer']) ? trim($_POST['answer']) : '';
    $question_id = (int)($_POST['question_id'] ?? 0);
    $section_type = $_POST['section'] ?? $section;

    // Only save when there is an answer; skipping prevents NULL/empty rows when
    // the form is submitted without selecting an option (e.g. Turn in / timer).
    if ($question_id > 0 && $answer !== '') {
        saveUserAnswer($_SESSION['user_id'], $_SESSION['test_session'], $question_id, $answer, $section_type, $_SESSION['test_type']);
    }

    $next_q = $question_num + 1;
    $total_qs = getTotalQuestions($_SESSION['test_session'], $section);

    if ($test_type == 'trial') {
        if ($next_q <= $total_qs) {
            header("Location: test.php?section=$section&q=$next_q&type=trial$pkg_url");
        } else {
            markTestSessionCompleted($_SESSION['test_session'], $_SESSION['user_id']);
            header("Location: result.php?type=trial&section=$section");
        }
    } else {
        if ($section == 'listening') {
            if ($next_q <= $total_qs) {
                header("Location: test.php?section=listening&q=$next_q&type=exam$pkg_url");
            } else {
                $_SESSION['section_start_time'] = time();
                updateSectionStart($_SESSION['test_session'], $_SESSION['user_id'], 'reading');
                header("Location: test.php?section=reading&q=1&type=exam$pkg_url");
            }
        } elseif ($section == 'reading') {
            if ($next_q <= $total_qs) {
                header("Location: test.php?section=reading&q=$next_q&type=exam$pkg_url");
            } else {
                $_SESSION['section_start_time'] = time();
                updateSectionStart($_SESSION['test_session'], $_SESSION['user_id'], 'writing');
                header("Location: test.php?section=writing&q=1&type=exam$pkg_url");
            }
        } elseif ($section == 'writing') {
            if ($next_q <= $total_qs) {
                header("Location: test.php?section=writing&q=$next_q&type=exam$pkg_url");
            } else {
                $_SESSION['section_start_time'] = time();
                updateSectionStart($_SESSION['test_session'], $_SESSION['user_id'], 'speaking');
                header("Location: test.php?section=speaking&q=1&type=exam$pkg_url");
            }
        } else { // speaking
            if ($next_q <= $total_qs) {
                header("Location: test.php?section=speaking&q=$next_q&type=exam$pkg_url");
            } else {
                markTestSessionCompleted($_SESSION['test_session'], $_SESSION['user_id']);
                header("Location: result.php?type=exam");
            }
        }
    }
    exit();
}

// Fetch Data for Display
$question = getRandomizedQuestion($_SESSION['test_session'], $section, $question_num);

if (!$question) {
    header("Location: index.php");
    exit();
}

// Fetch User's Previous Answer
$user_answer = '';
$q_id = $question['id_soal'] ?? $question['id'] ?? $question['question_id'] ?? null;
if ($q_id) {
    $stmt = $conn->prepare("SELECT jawaban FROM jawaban_user WHERE test_session = ? AND id_soal = ? AND section = ?");
    $stmt->bind_param("sis", $_SESSION['test_session'], $q_id, $section);
    $stmt->execute();
    $res = $stmt->get_result();
    if ($res->num_rows > 0) {
        $row = $res->fetch_assoc();
        $user_answer = $row['jawaban'];
    }
}

// Fetch Section Progress (Question Map)
$progress_map = getSectionProgress($_SESSION['test_session'], $section);

// Validate sequential access
$highest_answered = 0;
foreach ($progress_map as $num => $answered) {
    if ($answered) $highest_answered = $num;
}
$max_accessible = max($highest_answered + 1, 1);

if ($question_num > $max_accessible) {
    header("Location: test.php?section=$section&q=$max_accessible&type=$test_type$pkg_url");
    exit();
}

updateTestSessionProgress($_SESSION['test_session'], $_SESSION['user_id'], $section, $question_num);

// Fetch Audio/Passage Info
$audio = null;
$passage = null;
$audio_questions = [];
$is_new_audio = false;

if ($section == 'listening') {
    $is_new_audio = isNewAudio($_SESSION['test_session'], $section, $question_num);
    $audio_questions = getQuestionsForCurrentAudio($_SESSION['test_session'], $section, $question_num);

    $audio_id = $question['audio_id'] ?? $question['id_audio'] ?? null;
    if ($audio_id) {
        $stmt = $conn->prepare("SELECT * FROM ielts_audio WHERE id = ?");
        $stmt->bind_param("i", $audio_id);
        $stmt->execute();
        $res = $stmt->get_result();
        if ($res->num_rows > 0) {
            $audio = $res->fetch_assoc();
            $audio['audio_file'] = resolveAudioSource($audio);
        }
    }
} elseif ($section == 'reading') {
    $passage_id = $question['passage_id'] ?? $question['id_teks'] ?? null;
    if ($passage_id) {
        $stmt = $conn->prepare("SELECT * FROM ielts_passages WHERE id = ?");
        $stmt->bind_param("i", $passage_id);
        $stmt->execute();
        $res = $stmt->get_result();
        if ($res->num_rows > 0) {
            $passage = $res->fetch_assoc();
        } else {
            $passage = ['title' => 'Passage', 'content' => 'Passage content not available.'];
        }
    } else {
        $passage = ['title' => 'Reading Passage', 'content' => 'No passage linked to this question.'];
    }
}

// Timer Logic
$timer_settings = getTimerSettings();
$section_titles = [
    'listening' => 'Listening',
    'reading' => 'Reading',
    'writing' => 'Writing Task',
    'speaking' => 'Speaking Task'
];

$remaining_time = getRemainingTimeForSection($_SESSION['test_session'], $_SESSION['user_id'], $section);

if ($remaining_time <= 0) {
    if ($test_type == 'trial') {
        markTestSessionCompleted($_SESSION['test_session'], $_SESSION['user_id']);
        header("Location: result.php?type=trial&section=$section");
    } else {
        if ($section == 'listening') {
            $_SESSION['section_start_time'] = time();
            updateSectionStart($_SESSION['test_session'], $_SESSION['user_id'], 'reading');
            header("Location: test.php?section=reading&q=1&type=exam$pkg_url");
        } elseif ($section == 'reading') {
            $_SESSION['section_start_time'] = time();
            updateSectionStart($_SESSION['test_session'], $_SESSION['user_id'], 'writing');
            header("Location: test.php?section=writing&q=1&type=exam$pkg_url");
        } elseif ($section == 'writing') {
            $_SESSION['section_start_time'] = time();
            updateSectionStart($_SESSION['test_session'], $_SESSION['user_id'], 'speaking');
            header("Location: test.php?section=speaking&q=1&type=exam$pkg_url");
        } else {
            markTestSessionCompleted($_SESSION['test_session'], $_SESSION['user_id']);
            header("Location: result.php?type=exam");
        }
    }
    exit();
}

// Total questions for map
$total_questions = getTotalQuestions($_SESSION['test_session'], $section);

// Determine part structure for the bottom nav
$part_structure = [];
if ($section == 'listening') {
    // Group by audio_id to determine parts
    $parts_stmt = $conn->prepare("
        SELECT tq.question_order, sl.audio_id 
        FROM test_questions tq
        JOIN ielts_listening_questions sl ON tq.question_id = sl.id
        WHERE tq.test_session = ? AND tq.section = 'listening'
        ORDER BY tq.question_order
    ");
    $parts_stmt->bind_param("s", $_SESSION['test_session']);
    $parts_stmt->execute();
    $parts_result = $parts_stmt->get_result();
    $current_audio = null;
    $part_num = 0;
    while ($pr = $parts_result->fetch_assoc()) {
        if ($pr['audio_id'] !== $current_audio) {
            $current_audio = $pr['audio_id'];
            $part_num++;
            $part_structure[$part_num] = ['label' => "Part $part_num", 'questions' => []];
        }
        $part_structure[$part_num]['questions'][] = $pr['question_order'];
    }
} elseif ($section == 'reading') {
    // Group by passage_id
    $parts_stmt = $conn->prepare("
        SELECT tq.question_order, sr.passage_id 
        FROM test_questions tq
        JOIN ielts_reading_questions sr ON tq.question_id = sr.id
        WHERE tq.test_session = ? AND tq.section = 'reading'
        ORDER BY tq.question_order
    ");
    $parts_stmt->bind_param("s", $_SESSION['test_session']);
    $parts_stmt->execute();
    $parts_result = $parts_stmt->get_result();
    $current_passage = null;
    $part_num = 0;
    while ($pr = $parts_result->fetch_assoc()) {
        if ($pr['passage_id'] !== $current_passage) {
            $current_passage = $pr['passage_id'];
            $part_num++;
            $part_structure[$part_num] = ['label' => "Part $part_num", 'questions' => []];
        }
        $part_structure[$part_num]['questions'][] = $pr['question_order'];
    }
} else {
    // Writing/Speaking: single part
    $part_structure[1] = ['label' => $section_titles[$section], 'questions' => range(1, $total_questions)];
}

// Determine which part the current question belongs to
$current_part = 1;
foreach ($part_structure as $p => $info) {
    if (in_array($question_num, $info['questions'])) {
        $current_part = $p;
        break;
    }
}

// Section header label  
$part_label = "Part " . $current_part;
if ($section == 'reading') $part_label = "Part " . $current_part;

// Calculate answered count per part
$answered_count_per_part = [];
foreach ($part_structure as $p => $info) {
    $cnt = 0;
    foreach ($info['questions'] as $qn) {
        if (!empty($progress_map[$qn])) $cnt++;
    }
    $answered_count_per_part[$p] = $cnt;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($section_titles[$section]); ?> — <?php echo htmlspecialchars($website_title); ?></title>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="../includes/ielts-theme.css" rel="stylesheet">
    <?php include __DIR__ . "/../includes/theme_loader.php"; ?>
    <style>
        * { box-sizing: border-box; }
        body { 
            background: #fff; color: #333; font-family: 'Inter', sans-serif; 
            margin: 0; overflow: hidden; height: 100vh;
        }
        a { text-decoration: none; color: inherit; }

        /* Override test body height for footer */
        .iot-test-body {
            height: calc(100vh - 100px);
            margin-top: 50px;
            margin-bottom: 0;
        }

        /* Question content within the scroll panel */
        .iot-questions-panel .section-label {
            font-size: 1.1rem;
            font-weight: 700;
            color: var(--gray-900);
            margin-bottom: 1.5rem;
        }

        /* Writing textarea */
        .writing-textarea {
            width: 100%;
            min-height: clamp(220px, 42vh, 350px);
            padding: 1.1rem 1.2rem;
            font-size: 1rem;
            border: 1.5px solid var(--gray-300);
            border-radius: var(--radius-md);
            line-height: 1.7;
            font-family: var(--font-primary);
            color: var(--gray-800);
            background: #fff;
            resize: vertical;
            outline: none;
            transition: border-color 0.2s, box-shadow 0.2s;
        }
        .writing-textarea:focus {
            border-color: var(--ielts-primary-strong);
            box-shadow: 0 0 0 3px rgba(var(--ielts-primary-rgb), 0.14);
        }
        .writing-textarea:focus-visible {
            outline: 2px solid var(--ielts-primary-strong);
            outline-offset: 1px;
        }
        .writing-textarea::placeholder { color: var(--gray-400); }

        /* Word count */
        .word-count {
            text-align: right;
            color: var(--gray-500);
            font-size: 0.82rem;
            font-weight: 600;
            margin-top: 0.5rem;
            font-variant-numeric: tabular-nums;
        }

        .writing-hint {
            display: flex;
            align-items: center;
            gap: 0.5rem;
            background: #F0F9FF;
            border: 1px solid #BAE6FD;
            border-radius: var(--radius-md);
            padding: 0.7rem 0.9rem;
            margin: 1rem 0 0.75rem;
            font-size: 0.85rem;
            font-weight: 500;
            color: #075985;
        }
        .writing-hint i { color: #0284C7; }

        /* Speaking Cue Card */
        .speaking-cue-card {
            background: linear-gradient(135deg, var(--section-speaking-bg) 0%, #FFFBEB 100%);
            border: 1.5px solid rgba(245, 158, 11, 0.45);
            border-radius: var(--radius-lg);
            padding: 1.85rem 1.5rem 1.5rem;
            margin-bottom: 1.25rem;
            position: relative;
            box-shadow: var(--shadow-xs);
        }
        .speaking-cue-card::before {
            content: 'CUE CARD';
            position: absolute;
            top: -11px;
            left: 20px;
            background: var(--section-speaking);
            color: #fff;
            padding: 0.2rem 0.75rem;
            border-radius: var(--radius-pill);
            font-size: 0.68rem;
            font-weight: 700;
            letter-spacing: 0.08em;
        }
        .speaking-cue-card h4 {
            color: #92400e;
            font-weight: 700;
            font-size: 1.15rem;
            margin-bottom: 0.75rem;
            overflow-wrap: anywhere;
        }
        .speaking-cue-card .iot-q-text { color: #78350f; }
        .speaking-cue-card .cue-points,
        .speaking-followup .cue-points {
            list-style: none;
            padding: 0;
            margin: 0;
        }
        .speaking-cue-card .cue-points li,
        .speaking-followup .cue-points li {
            padding: 0.4rem 0;
            color: #78350f;
            font-size: 0.95rem;
            display: flex;
            align-items: flex-start;
            gap: 0.5rem;
            line-height: 1.5;
        }
        .speaking-cue-card .cue-points li::before,
        .speaking-followup .cue-points li::before {
            content: '';
            flex-shrink: 0;
            width: 6px;
            height: 6px;
            border-radius: 50%;
            background: var(--section-speaking);
            margin-top: 0.55em;
        }
        .speaking-followup .cue-points li { color: #14532D; }
        .speaking-followup .cue-points li::before { background: var(--section-reading); }
        .cue-lead {
            color: #92400e;
            font-weight: 600;
            font-size: 0.9rem;
            margin-bottom: 0.5rem;
        }
        .speaking-timer-info {
            display: flex;
            flex-wrap: wrap;
            gap: 0.6rem;
            margin-bottom: 1rem;
        }
        .speaking-timer-badge {
            display: inline-flex;
            align-items: center;
            gap: 0.4rem;
            padding: 0.4rem 0.8rem;
            border-radius: var(--radius-pill);
            font-size: 0.8rem;
            font-weight: 600;
        }
        .speaking-timer-badge.prep {
            background: #DBEAFE;
            color: #1E40AF;
        }
        .speaking-timer-badge.speak {
            background: #DCFCE7;
            color: #166534;
        }
        .speaking-followup {
            background: #F0FDF4;
            border: 1px solid #BBF7D0;
            border-radius: var(--radius-md);
            padding: 1.15rem 1.25rem;
            margin-top: 1rem;
        }
        .speaking-followup h5 {
            color: #166534;
            font-weight: 700;
            font-size: 0.9rem;
            margin-bottom: 0.6rem;
            display: flex;
            align-items: center;
            gap: 0.4rem;
        }

        /* Answer text input */
        .answer-input {
            width: 100%;
            padding: 0.8rem 1rem;
            border: 1.5px solid var(--gray-300);
            border-radius: var(--radius-md);
            font-size: 1rem;
            font-family: var(--font-primary);
            color: var(--gray-800);
            background: #fff;
            transition: border-color 0.2s, box-shadow 0.2s;
        }
        .answer-input:focus {
            outline: none;
            border-color: var(--ielts-primary-strong);
            box-shadow: 0 0 0 3px rgba(var(--ielts-primary-rgb), 0.14);
        }
        .answer-input:focus-visible {
            outline: 2px solid var(--ielts-primary-strong);
            outline-offset: 1px;
        }

        /* Speaking recorder card */
        .rec-card {
            margin-top: 1.25rem;
            padding: 1rem 1.1rem;
            border: 1.5px solid var(--border-color);
            border-radius: var(--radius-lg);
            background: var(--gray-50);
            transition: border-color 0.2s, background 0.2s, box-shadow 0.2s;
        }
        .rec-card[data-state="recording"] {
            border-color: #FCA5A5;
            background: #FEF2F2;
            box-shadow: 0 0 0 4px rgba(220, 38, 38, 0.08);
        }
        .rec-card[data-state="recorded"] {
            border-color: #86EFAC;
            background: #F0FDF4;
        }
        .rec-card[data-state="uploading"] {
            border-color: #FCD34D;
            background: #FFFBEB;
        }
        .rec-card[data-state="error"] {
            border-color: #FCA5A5;
            background: #FEF2F2;
        }
        .rec-card-head {
            display: flex;
            align-items: center;
            gap: 0.75rem;
        }
        .rec-card-icon {
            width: 40px;
            height: 40px;
            border-radius: var(--radius-md);
            background: var(--ielts-primary-subtle);
            color: var(--ielts-primary-strong);
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1rem;
            flex-shrink: 0;
            transition: background 0.2s, color 0.2s;
        }
        .rec-card[data-state="recording"] .rec-card-icon {
            background: #FEE2E2;
            color: #B91C1C;
        }
        .rec-card[data-state="recorded"] .rec-card-icon {
            background: #DCFCE7;
            color: #15803D;
        }
        .rec-card[data-state="uploading"] .rec-card-icon {
            background: #FEF3C7;
            color: #B45309;
        }
        .rec-card[data-state="error"] .rec-card-icon {
            background: #FEE2E2;
            color: #B91C1C;
        }
        .rec-card-meta { min-width: 0; flex: 1; }
        .rec-card-title {
            font-family: var(--font-display);
            font-weight: 700;
            font-size: 0.95rem;
            color: var(--gray-900);
            display: flex;
            align-items: center;
            gap: 0.4rem;
            flex-wrap: wrap;
        }
        .rec-optional {
            font-family: var(--font-primary);
            font-size: 0.66rem;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.04em;
            color: var(--gray-500);
            background: var(--gray-100);
            padding: 0.1rem 0.45rem;
            border-radius: var(--radius-pill);
        }
        .rec-card-status {
            display: flex;
            align-items: center;
            gap: 0.4rem;
            margin-top: 0.2rem;
            font-size: 0.82rem;
            color: var(--gray-600);
            line-height: 1.4;
        }
        .rec-dot {
            width: 8px;
            height: 8px;
            border-radius: 50%;
            background: var(--gray-400);
            flex-shrink: 0;
            transition: background 0.2s;
        }
        .rec-card[data-state="recording"] .rec-dot {
            background: #DC2626;
            animation: recPulse 1.2s ease-in-out infinite;
        }
        .rec-card[data-state="recorded"] .rec-dot { background: #16A34A; }
        .rec-card[data-state="uploading"] .rec-dot {
            background: var(--section-speaking);
            animation: recPulse 1.2s ease-in-out infinite;
        }
        .rec-card[data-state="error"] .rec-dot { background: #DC2626; }
        @keyframes recPulse {
            0%, 100% { box-shadow: 0 0 0 0 rgba(220, 38, 38, 0.35); }
            50% { box-shadow: 0 0 0 6px rgba(220, 38, 38, 0); }
        }
        .rec-card-actions {
            display: flex;
            flex-wrap: wrap;
            gap: 0.6rem;
            margin-top: 0.85rem;
        }
        .rec-btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 0.45rem;
            border-radius: var(--radius-pill);
            padding: 0.55rem 1.15rem;
            font-weight: 600;
            font-size: 0.85rem;
            cursor: pointer;
            border: 1px solid transparent;
            transition: all 0.2s var(--ease-out);
        }
        .rec-btn-record {
            background: var(--ielts-primary-strong);
            color: #fff;
            box-shadow: 0 2px 8px rgba(var(--ielts-primary-rgb), 0.28);
        }
        .rec-btn-record:hover {
            background: var(--ielts-primary-strong-hover);
            transform: translateY(-1px);
        }
        .rec-btn-stop { background: #DC2626; color: #fff; }
        .rec-btn-stop:hover { background: #B91C1C; transform: translateY(-1px); }
        .rec-btn:disabled { opacity: 0.5; cursor: not-allowed; transform: none; box-shadow: none; }
        .rec-audio {
            width: 100%;
            margin-top: 0.85rem;
            border-radius: var(--radius-md);
            display: block;
        }
        .rec-upload {
            font-size: 0.82rem;
            margin-top: 0.45rem;
            color: var(--gray-600);
            line-height: 1.4;
        }
        .rec-upload:empty { display: none; }
        .rec-upload.is-success { color: #15803D; font-weight: 600; }
        .rec-upload.is-error { color: #B91C1C; font-weight: 600; }

        /* Header helpers */
        .th-section-name {
            font-family: var(--font-display);
            font-weight: 700;
            font-size: 0.9rem;
            color: var(--gray-800);
            white-space: nowrap;
        }
        .th-progress {
            display: flex;
            align-items: center;
            gap: 0.3rem;
            margin-left: 0.35rem;
        }
        .th-progress span {
            display: block;
            width: 16px;
            height: 4px;
            border-radius: 2px;
            background: var(--gray-200);
            transition: all 0.3s;
        }
        .th-progress span.is-done { background: var(--ielts-primary-strong); }
        .th-progress span.is-current { width: 24px; background: var(--ielts-primary-strong); }
        .btn-header-icon {
            width: 36px;
            height: 36px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            background: #fff;
            border: 1px solid var(--gray-200);
            color: var(--gray-600);
            border-radius: 8px;
            cursor: pointer;
            transition: all 0.2s;
        }
        .btn-header-icon:hover {
            border-color: var(--ielts-primary-strong);
            color: var(--ielts-primary-strong);
            background: var(--ielts-primary-subtle);
        }

        /* Navigation buttons in question area */
        .q-nav-btns {
            display: flex;
            flex-wrap: wrap;
            gap: 0.75rem;
            margin-top: 2rem;
        }
        .q-nav-btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            padding: 0.6rem 1.5rem;
            border-radius: var(--radius-md);
            font-weight: 600;
            font-size: 0.88rem;
            cursor: pointer;
            transition: all 0.2s;
            border: 1.5px solid var(--gray-200);
            background: #fff;
            color: var(--gray-700);
        }
        .q-nav-btn:hover {
            border-color: var(--ielts-primary-strong);
            color: var(--ielts-primary-strong);
            background: var(--ielts-primary-subtle);
        }
        .q-nav-btn.primary {
            background: var(--ielts-primary-strong);
            color: #fff;
            border-color: var(--ielts-primary-strong);
        }
        .q-nav-btn.primary:hover {
            background: var(--ielts-primary-strong-hover);
            color: #fff;
        }

        @media (max-width: 768px) {
            .iot-test-header { padding: 0 0.6rem; gap: 0.35rem; }
            .iot-test-header .th-left { gap: 0.4rem; }
            .th-section-name, .th-progress { display: none; }
            .iot-test-header .th-center {
                position: static;
                transform: none;
                display: flex;
                align-items: center;
                gap: 0.35rem;
                margin-left: auto;
            }
            .iot-test-header .th-center .timer-remaining { display: none; }
            .iot-timer-badge { padding: 0.3rem 0.65rem; font-size: 0.8rem; }
            .iot-test-header .th-right { gap: 0.3rem; }
            .iot-test-header .th-right .btn-text-size { padding: 0.3rem 0.45rem; }
            .btn-header-icon { width: 34px; height: 34px; }
            .iot-btn-review, .iot-btn-turnin { padding: 0.38rem 0.65rem; font-size: 0.76rem; }
            .iot-questions-panel { padding: 1rem 0.9rem 1.5rem; }
            .speaking-cue-card { padding: 1.5rem 1rem 1rem; }
            .speaking-cue-card::before { left: 16px; }
            .rec-card { padding: 0.9rem; }
            .rec-btn { flex: 1; }
            .q-nav-btn { flex: 1; }
        }
    </style>
</head>
<body>

    <!-- IOT Test Header -->
    <header class="iot-test-header">
        <div class="th-left">
            <div class="iot-test-logo" aria-hidden="true"><i class="fas fa-graduation-cap" style="font-size:0.7rem;"></i></div>
            <span class="th-section-name"><?php echo htmlspecialchars($section_titles[$section]); ?></span>
            <!-- Section progress line -->
            <div class="th-progress" aria-hidden="true">
                <?php
                $all_sections = ['listening', 'reading', 'writing', 'speaking'];
                foreach ($all_sections as $si => $sec_name):
                    $is_current = ($sec_name === $section);
                    $is_done = false;
                    if ($test_type == 'exam') {
                        $sec_order = array_search($sec_name, $all_sections);
                        $cur_order = array_search($section, $all_sections);
                        $is_done = ($sec_order < $cur_order);
                    }
                ?>
                    <span class="<?php echo $is_done ? 'is-done' : ($is_current ? 'is-current' : ''); ?>"></span>
                <?php endforeach; ?>
            </div>
        </div>
        <div class="th-center">
            <div class="iot-timer-badge">
                <i class="far fa-clock" aria-hidden="true"></i>
                <span id="mainTimer" role="timer" aria-live="off"><?php echo sprintf('%02d:%02d', floor($remaining_time / 60), $remaining_time % 60); ?></span>
                <span class="timer-remaining" style="font-size:0.75rem; opacity:0.7;">remaining</span>
            </div>
            <span id="saveStatus" aria-live="polite" style="margin-left:0.5rem; font-size:0.8rem; font-weight:600;"></span>
        </div>
        <div class="th-right">
            <button type="button" class="btn-text-size" id="textSizeBtn" title="Text size" aria-label="Change text size">A<span style="font-size:0.65rem;" aria-hidden="true">A</span></button>
            <button type="button" class="btn-header-icon" title="Pause and return to dashboard" aria-label="Pause and return to dashboard" onclick="toggleMenu()"><i class="fas fa-bars" aria-hidden="true"></i></button>
            <?php if (isset($session_row) && ($session_row['status'] ?? '') !== 'active'): ?>
            <a href="review.php?session=<?php echo urlencode($_SESSION['test_session']); ?>&section=<?php echo $section; ?>" class="iot-btn-review">
                <i class="fas fa-eye" aria-hidden="true"></i> Review
            </a>
            <?php endif; ?>
            <button type="button" class="iot-btn-turnin" onclick="confirmTurnIn()">
                Turn in <i class="fas fa-arrow-right" style="font-size:0.7rem;" aria-hidden="true"></i>
            </button>
        </div>
    </header>

    <!-- Main Body -->
    <div class="iot-test-body <?php echo ($section == 'listening') ? 'listening-mode' : ''; ?>">

        <?php if ($section == 'listening' && $audio): ?>
        <!-- Listening: Audio bar -->
        <div class="iot-audio-bar">
            <div class="audio-label"><i class="fas fa-volume-up"></i> <?php echo htmlspecialchars($audio['title'] ?? 'Audio'); ?></div>
            <?php 
            $audio_src = resolveAudioSource($audio);
            if ($audio_src !== ''):
                if (stripos($audio_src, 'soundcloud.com') !== false):
            ?>
                <iframe id="audioPlayer" width="100%" height="166" scrolling="no" frameborder="no" allow="autoplay; encrypted-media" style="flex:1; border-radius:8px;" src="https://w.soundcloud.com/player/?url=<?php echo urlencode($audio_src); ?>&color=%232563eb&auto_play=false&hide_related=true&show_comments=false&show_user=false&show_reposts=false&show_teaser=false&sharing=false&like=false&show_playcount=false&visual=true"></iframe>
            <?php else:
                $audio_path = buildAudioPath($audio_src);
            ?>
                <audio controls preload="metadata" id="audioPlayer" style="flex:1; height:36px;">
                    <source src="<?php echo htmlspecialchars($audio_path); ?>" type="audio/mpeg">
                </audio>
            <?php endif; endif; ?>
        </div>
        <?php endif; ?>

        <?php if ($section == 'reading' && $passage): ?>
        <!-- Reading: Left passage panel -->
        <div class="iot-passage-panel" id="passagePanel">
            <h2><?php echo htmlspecialchars($passage['title'] ?? $passage['judul'] ?? 'Reading Passage'); ?></h2>
            <div class="passage-text">
                <?php echo nl2br(htmlspecialchars($passage['content'] ?? $passage['isi_teks'] ?? '')); ?>
            </div>
        </div>
        <div class="iot-resize-handle" id="resizeHandle"></div>
        <?php endif; ?>

        <!-- Questions Panel -->
        <div class="iot-questions-panel" id="questionsPanel">
            <div class="section-label"><?php echo $part_label; ?></div>

            <?php if ($section == 'listening'): ?>
            <div class="iot-q-group-header">
                <div class="iot-q-group-title">
                    Questions <?php echo $question_num; ?>-<?php echo min($question_num + 3, $total_questions); ?>
                    <button class="iot-listen-btn" onclick="listenFromHere()" title="Listen from here">
                        <i class="fas fa-volume-up"></i> Listen from here
                    </button>
                </div>
                <div class="iot-q-group-instruction">
                    <?php echo getIeltsQuestionInstruction($question, $section); ?>
                </div>
            </div>
            <?php elseif ($section == 'reading'): ?>
            <div class="iot-q-group-header">
                <div class="iot-q-group-title">
                    Questions <?php echo $question_num; ?>-<?php echo min($question_num + 2, $total_questions); ?>
                </div>
                <div class="iot-q-group-instruction">
                    <?php echo getIeltsQuestionInstruction($question, $section); ?>
                </div>
            </div>
            <?php endif; ?>

            <!-- Question Card -->
            <div class="iot-q-card">
                <form method="POST" id="saveForm">
                    <input type="hidden" name="question_id" value="<?php echo $question['id'] ?? $question['id_soal'] ?? 0; ?>">
                    <input type="hidden" name="section" value="<?php echo $section; ?>">

                    <div class="iot-q-label">
                        <span class="iot-q-badge"><?php echo $question_num; ?></span>
                    </div>

                    <?php if ($section == 'speaking'): ?>
                        <!-- IELTS Speaking: Cue Card layout -->
                        <?php
                        $part_number = $question['part_number'] ?? 1;
                        $prep_time = $question['preparation_time'] ?? 60;
                        $speak_time = $question['speaking_time'] ?? 120;
                        $cue_points_raw = $question['cue_card_points'] ?? '';
                        $follow_up_raw = $question['follow_up_questions'] ?? '';
                        $cue_points = decodePromptList($cue_points_raw);
                        $follow_up_items = decodePromptList($follow_up_raw);
                        ?>
                        <div class="speaking-timer-info">
                            <div class="speaking-timer-badge prep">
                                <i class="fas fa-hourglass-half"></i> Prep: <?php echo intval($prep_time); ?>s
                            </div>
                            <div class="speaking-timer-badge speak">
                                <i class="fas fa-microphone"></i> Speak: <?php echo intval($speak_time / 60); ?>-<?php echo intval($speak_time / 60) + 1; ?> min
                            </div>
                        </div>

                        <?php if ($part_number == 2 && !empty($cue_points)): ?>
                            <div class="speaking-cue-card">
                                <h4><?php echo htmlspecialchars($question['topic'] ?? 'Topic'); ?></h4>
                                <div class="iot-q-text" style="margin-bottom:1rem;">
                                    <?php echo nl2br(htmlspecialchars($question['prompt_text'] ?? '')); ?>
                                </div>
                                <p class="cue-lead">You should say:</p>
                                <ul class="cue-points">
                                    <?php foreach ($cue_points as $pt): ?>
                                        <li><?php echo htmlspecialchars($pt); ?></li>
                                    <?php endforeach; ?>
                                </ul>
                            </div>
                        <?php else: ?>
                            <div class="iot-q-text">
                                <?php echo nl2br(htmlspecialchars($question['prompt_text'] ?? $question['topic'] ?? '')); ?>
                            </div>
                        <?php endif; ?>

                        <?php if ($part_number == 3 && !empty($follow_up_items)): ?>
                            <div class="speaking-followup">
                                <h5><i class="fas fa-comments me-1"></i> Discussion Questions</h5>
                                <ul class="cue-points">
                                    <?php foreach ($follow_up_items as $fq): ?>
                                        <li><?php echo htmlspecialchars($fq); ?></li>
                                    <?php endforeach; ?>
                                </ul>
                            </div>
                        <?php endif; ?>

                        <textarea name="answer" id="textAnswer" class="writing-textarea" placeholder="Type your response notes here (for self-review)..." oninput="autoSaveText()"><?php echo htmlspecialchars($user_answer); ?></textarea>
                        <div class="word-count" id="wordCount">Words: 0</div>

                        <div id="speakingRecorder" class="rec-card" data-state="idle">
                            <div class="rec-card-head">
                                <div class="rec-card-icon" aria-hidden="true"><i class="fas fa-microphone-lines"></i></div>
                                <div class="rec-card-meta">
                                    <div class="rec-card-title">Spoken Answer <span class="rec-optional">Optional</span></div>
                                    <div class="rec-card-status">
                                        <span class="rec-dot" aria-hidden="true"></span>
                                        <span id="recordStatus" role="status" aria-live="polite">Record your spoken answer (optional).</span>
                                    </div>
                                </div>
                            </div>
                            <div class="rec-card-actions">
                                <button type="button" id="recordBtn" class="rec-btn rec-btn-record">
                                    <i class="fas fa-microphone" aria-hidden="true"></i> Record Answer
                                </button>
                                <button type="button" id="stopRecordBtn" class="rec-btn rec-btn-stop" style="display:none;">
                                    <i class="fas fa-stop" aria-hidden="true"></i> Stop Recording
                                </button>
                            </div>
                            <audio id="recordedAudio" controls preload="metadata" class="rec-audio" style="display:none;"></audio>
                            <div id="uploadStatus" class="rec-upload" role="status" aria-live="polite"></div>
                        </div>

                    <?php elseif ($section == 'writing'): ?>
                        <!-- IELTS Writing -->
                        <div class="iot-q-text">
                            <?php echo nl2br(htmlspecialchars($question['prompt_text'] ?? $question['topic'] ?? '')); ?>
                        </div>
                        <?php if (!empty($question['image_url'])): ?>
                        <div style="margin: 1rem 0;">
                            <img src="../<?php echo htmlspecialchars(ltrim($question['image_url'], '/')); ?>" alt="Writing Task 1 image" style="max-width:100%; height:auto; border-radius:12px; border:1px solid var(--gray-200, #e2e8f0);">
                        </div>
                        <?php endif; ?>
                        <?php
                        $min_words = $question['min_words'] ?? 150;
                        ?>
                        <div class="writing-hint">
                            <i class="fas fa-info-circle" aria-hidden="true"></i> Minimum <?php echo $min_words; ?> words required
                        </div>
                        <textarea name="answer" id="textAnswer" class="writing-textarea" placeholder="Type your answer here..." oninput="autoSaveText()"><?php echo htmlspecialchars($user_answer); ?></textarea>
                        <div class="word-count" id="wordCount">Words: 0</div>

                    <?php else: ?>
                        <!-- Listening/Reading: MCQ / TFNG / YNNG / completion / short answer -->
                        <?php $question_options = getIeltsQuestionOptions($question); ?>
                        <div class="iot-q-text">
                            <?php echo nl2br(htmlspecialchars(html_entity_decode($question['question_text'] ?? '', ENT_QUOTES, 'UTF-8'), ENT_QUOTES, 'UTF-8')); ?>
                        </div>
                        <?php if (!empty($question_options)): ?>
                        <div class="iot-q-options">
                            <?php foreach ($question_options as $opt):
                                $opt_value = $opt['value'];
                                $is_selected = areIeltsAnswersEquivalent($user_answer, $opt_value);
                                $radio_id = 'opt_' . preg_replace('/[^A-Za-z0-9_-]/', '_', $opt_value);
                                $value_js = htmlspecialchars(json_encode($opt_value), ENT_QUOTES, 'UTF-8');
                            ?>
                                <div class="iot-q-option" onclick="document.getElementById('<?php echo $radio_id; ?>').checked=true; saveAnswer(<?php echo $value_js; ?>);">
                                    <input type="radio" name="answer" id="<?php echo $radio_id; ?>" value="<?php echo htmlspecialchars($opt_value, ENT_QUOTES, 'UTF-8'); ?>" <?php echo $is_selected ? 'checked' : ''; ?> onchange="saveAnswer(<?php echo $value_js; ?>)">
                                    <label for="<?php echo $radio_id; ?>"><?php echo htmlspecialchars($opt['label'], ENT_QUOTES, 'UTF-8'); ?></label>
                                </div>
                            <?php endforeach; ?>
                        </div>
                        <?php else: ?>
                        <div style="margin-top:1rem;">
                            <input type="text" name="answer" id="textAnswer" class="answer-input" value="<?php echo htmlspecialchars($user_answer, ENT_QUOTES, 'UTF-8'); ?>" placeholder="Type your answer..." autocomplete="off" oninput="autoSaveText()">
                        </div>
                        <?php endif; ?>
                    <?php endif; ?>

                    <!-- In-page nav buttons -->
                    <div class="q-nav-btns">
                        <?php if ($question_num > 1): ?>
                            <a href="test.php?section=<?php echo $section; ?>&q=<?php echo $question_num-1; ?>&type=<?php echo $test_type.$pkg_url; ?>" class="q-nav-btn">
                                <i class="fas fa-chevron-left" style="font-size:0.75rem; margin-right:0.3rem;"></i> Previous
                            </a>
                        <?php endif; ?>
                        <?php if ($question_num < $total_questions): ?>
                            <a href="test.php?section=<?php echo $section; ?>&q=<?php echo $question_num+1; ?>&type=<?php echo $test_type.$pkg_url; ?>" class="q-nav-btn primary">
                                Next <i class="fas fa-chevron-right" style="font-size:0.75rem; margin-left:0.3rem;"></i>
                            </a>
                        <?php endif; ?>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- IOT Bottom Footer Nav -->
    <footer class="iot-test-footer">
        <div class="iot-footer-parts">
            <?php foreach ($part_structure as $p => $info): ?>
            <div class="iot-footer-part">
                <div class="iot-footer-part-label <?php echo ($p == $current_part) ? 'active' : ''; ?>" 
                     onclick="scrollToPartQuestion(<?php echo $info['questions'][0]; ?>)">
                    <?php echo $info['label']; ?>
                </div>
                <div class="iot-footer-part-questions">
                    <?php foreach ($info['questions'] as $qn): 
                        $is_answered = !empty($progress_map[$qn]);
                        $is_current = ($qn == $question_num);
                        $cls = 'iot-fq-node';
                        if ($is_answered) $cls .= ' answered';
                        if ($is_current) $cls .= ' active';
                    ?>
                        <a href="test.php?section=<?php echo $section; ?>&q=<?php echo $qn; ?>&type=<?php echo $test_type.$pkg_url; ?>" 
                           class="<?php echo $cls; ?>" id="nav_q_<?php echo $qn; ?>"><?php echo $qn; ?></a>
                    <?php endforeach; ?>
                </div>
                <div class="iot-footer-part-info">
                    <?php echo $answered_count_per_part[$p]; ?> of <?php echo count($info['questions']); ?> questions
                </div>
            </div>
            <?php endforeach; ?>
        </div>
        <div class="iot-footer-nav-arrows">
            <?php if ($question_num > 1): ?>
                <a href="test.php?section=<?php echo $section; ?>&q=<?php echo $question_num-1; ?>&type=<?php echo $test_type.$pkg_url; ?>" class="iot-nav-arrow">
                    <i class="fas fa-chevron-left"></i>
                </a>
            <?php else: ?>
                <div class="iot-nav-arrow disabled"><i class="fas fa-chevron-left"></i></div>
            <?php endif; ?>

            <?php if ($question_num < $total_questions): ?>
                <a href="test.php?section=<?php echo $section; ?>&q=<?php echo $question_num+1; ?>&type=<?php echo $test_type.$pkg_url; ?>" class="iot-nav-arrow">
                    <i class="fas fa-chevron-right"></i>
                </a>
            <?php else: ?>
                <div class="iot-nav-arrow disabled"><i class="fas fa-chevron-right"></i></div>
            <?php endif; ?>
        </div>
    </footer>

    <script>
        // ==================================================
        // TIMER
        // ==================================================
        let remainingTime = <?php echo $remaining_time; ?>;
        const mainTimer = document.getElementById('mainTimer');
        let saveFormSubmitting = false;

        function submitSaveForm() {
            if (saveFormSubmitting) return;
            saveFormSubmitting = true;
            document.getElementById('saveForm').submit();
        }

        function formatTimer(seconds) {
            const s = Math.max(0, seconds);
            const m = Math.floor(s / 60);
            const sec = s % 60;
            return String(m).padStart(2, '0') + ':' + String(sec).padStart(2, '0');
        }

        setInterval(() => {
            if (remainingTime <= 0) {
                submitSaveForm();
            } else {
                remainingTime--;
                mainTimer.textContent = formatTimer(remainingTime);
            }
        }, 1000);

        // ==================================================
        // AJAX ANSWER SAVE
        // ==================================================
        function setSaveStatus(msg, isError) {
            const el = document.getElementById('saveStatus');
            if (!el) return;
            el.textContent = msg;
            el.style.color = isError ? '#dc2626' : '#16a34a';
        }

        function saveAnswer(val) {
            const qId = document.querySelector('input[name="question_id"]').value;
            const sec = document.querySelector('input[name="section"]').value;
            setSaveStatus('Saving...', false);
            fetch('save_answer.php', {
                method: 'POST',
                headers: {'Content-Type': 'application/x-www-form-urlencoded'},
                body: `question_id=${encodeURIComponent(qId)}&answer=${encodeURIComponent(val)}&section=${encodeURIComponent(sec)}`,
                keepalive: true
            }).then(r => r.json()).then(d => {
                if (!d || !d.success) {
                    setSaveStatus('Save failed', true);
                    return;
                }
                setSaveStatus('Saved', false);
                const navBtn = document.getElementById('nav_q_<?php echo $question_num; ?>');
                if (navBtn && !navBtn.classList.contains('answered')) {
                    navBtn.classList.add('answered');
                }
            }).catch(() => {
                setSaveStatus('Save failed', true);
            });
        }
        
        let saveTimeout;
        function autoSaveText() {
            clearTimeout(saveTimeout);
            const el = document.getElementById('textAnswer');
            if (!el) return;
            const val = el.value;
            const wc = document.getElementById('wordCount');
            if (wc) {
                wc.textContent = `Words: ${val.trim().split(/\s+/).filter(x => x.length > 0).length}`;
            }
            saveTimeout = setTimeout(() => { if (val.trim() !== '') { saveAnswer(val); } }, 1000);
        }
        if (document.getElementById('textAnswer')) autoSaveText();

        <?php if ($section == 'speaking'): ?>
        // ==================================================
        // SPEAKING AUDIO RECORDING
        // ==================================================
        const speakingPromptId = <?php echo (int)($question['id'] ?? 0); ?>;
        const speakingPartNumber = <?php echo (int)($question['part_number'] ?? 1); ?>;
        const speakingTestSession = <?php echo json_encode($_SESSION['test_session'] ?? ''); ?>;

        (function initSpeakingRecorder() {
            const recordBtn = document.getElementById('recordBtn');
            const stopBtn = document.getElementById('stopRecordBtn');
            const statusEl = document.getElementById('recordStatus');
            const audioEl = document.getElementById('recordedAudio');
            const uploadEl = document.getElementById('uploadStatus');
            const cardEl = document.getElementById('speakingRecorder');
            if (!recordBtn || !stopBtn) return;

            function setRecorderState(state, message) {
                if (cardEl) cardEl.dataset.state = state;
                if (typeof message === 'string' && statusEl) statusEl.textContent = message;
            }
            function setUploadStatus(message, cls) {
                uploadEl.className = 'rec-upload' + (cls ? ' ' + cls : '');
                uploadEl.textContent = message || '';
            }

            if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia || typeof MediaRecorder === 'undefined') {
                recordBtn.disabled = true;
                setRecorderState('error', 'Recording is not supported in this browser. Please type your notes instead.');
                return;
            }

            let mediaRecorder = null;
            let recordedChunks = [];

            function uploadSpeakingRecording(blob) {
                if (speakingPromptId <= 0) {
                    setRecorderState('error');
                    setUploadStatus('Unable to upload: missing prompt id.', 'is-error');
                    return;
                }
                setRecorderState('uploading');
                setUploadStatus('Uploading recording...', '');
                const type = blob.type || 'audio/webm';
                const ext = type.includes('ogg') ? 'ogg' : 'webm';
                const fd = new FormData();
                fd.append('audio', blob, 'speaking.' + ext);
                fd.append('test_session', speakingTestSession);
                fd.append('prompt_id', String(speakingPromptId));
                fd.append('part_number', String(speakingPartNumber));
                fetch('upload_speaking.php', { method: 'POST', body: fd })
                    .then(r => r.json())
                    .then(d => {
                        if (d && d.success) {
                            setRecorderState('recorded');
                            setUploadStatus('Recording uploaded.', 'is-success');
                        } else {
                            setRecorderState('error');
                            setUploadStatus('Upload failed: ' + ((d && d.error) || 'unknown error'), 'is-error');
                        }
                    })
                    .catch(() => {
                        setRecorderState('error');
                        setUploadStatus('Upload failed. Please try again.', 'is-error');
                    });
            }

            // Optional live transcription (Web Speech API) to fill the notes/answer text
            const answerEl = document.getElementById('textAnswer');
            const SpeechRec = window.SpeechRecognition || window.webkitSpeechRecognition || null;
            let recognition = null;
            let finalTranscript = '';
            function startTranscription() {
                if (!SpeechRec || !answerEl) return;
                try {
                    recognition = new SpeechRec();
                    recognition.lang = 'en-US';
                    recognition.continuous = true;
                    recognition.interimResults = true;
                    recognition.onresult = (ev) => {
                        let interim = '';
                        for (let i = ev.resultIndex; i < ev.results.length; i++) {
                            const res = ev.results[i];
                            if (res.isFinal) finalTranscript += res[0].transcript + ' ';
                            else interim += res[0].transcript;
                        }
                        answerEl.value = (finalTranscript + interim).trim();
                        if (typeof autoSaveText === 'function') autoSaveText();
                    };
                    recognition.onerror = () => {};
                    recognition.start();
                } catch (e) {}
            }
            function stopTranscription() {
                if (recognition) {
                    try { recognition.stop(); } catch (e) {}
                    recognition = null;
                }
            }

            recordBtn.addEventListener('click', async () => {
                try {
                    const stream = await navigator.mediaDevices.getUserMedia({ audio: true });
                    recordedChunks = [];
                    finalTranscript = '';
                    const candidates = ['audio/webm', 'audio/ogg'];
                    const preferred = candidates.find(t => typeof MediaRecorder.isTypeSupported === 'function' && MediaRecorder.isTypeSupported(t));
                    mediaRecorder = preferred ? new MediaRecorder(stream, { mimeType: preferred }) : new MediaRecorder(stream);
                    mediaRecorder.ondataavailable = (e) => {
                        if (e.data && e.data.size > 0) recordedChunks.push(e.data);
                    };
                    mediaRecorder.onstop = () => {
                        stopTranscription();
                        stream.getTracks().forEach(t => t.stop());
                        const blob = new Blob(recordedChunks, { type: mediaRecorder.mimeType || 'audio/webm' });
                        audioEl.src = URL.createObjectURL(blob);
                        audioEl.style.display = 'block';
                        recordBtn.style.display = '';
                        stopBtn.style.display = 'none';
                        setRecorderState('recorded', 'Recording ready.');
                        uploadSpeakingRecording(blob);
                    };
                    mediaRecorder.start();
                    startTranscription();
                    recordBtn.style.display = 'none';
                    stopBtn.style.display = '';
                    setUploadStatus('', '');
                    setRecorderState('recording', 'Recording... speak now.');
                } catch (err) {
                    setRecorderState('error', 'Microphone unavailable: ' + (err && err.message ? err.message : 'permission denied'));
                }
            });

            stopBtn.addEventListener('click', () => {
                if (mediaRecorder && mediaRecorder.state !== 'inactive') {
                    setRecorderState('uploading', 'Processing recording...');
                    mediaRecorder.stop();
                }
            });
        })();
        <?php endif; ?>

        // ==================================================
        // TURN IN / SUBMIT
        // ==================================================
        function confirmTurnIn() {
            if (confirm('Are you sure you want to submit this section? You cannot go back.')) {
                submitSaveForm();
            }
        }

        // ==================================================
        // LISTEN FROM HERE (Audio sync)
        // ==================================================
        function listenFromHere() {
            const player = document.getElementById('audioPlayer');
            if (player && typeof player.play === 'function') {
                player.play();
            } else if (player) {
                player.scrollIntoView({ behavior: 'smooth', block: 'center' });
            }
        }

        // ==================================================
        // SCROLL TO PART QUESTION
        // ==================================================
        function scrollToPartQuestion(qNum) {
            window.location.href = `test.php?section=<?php echo $section; ?>&q=${qNum}&type=<?php echo $test_type.$pkg_url; ?>`;
        }

        // ==================================================
        // RESIZE HANDLE (Reading two-column)
        // ==================================================
        const resizeHandle = document.getElementById('resizeHandle');
        if (resizeHandle) {
            const passagePanel = document.getElementById('passagePanel');
            const questionsPanel = document.getElementById('questionsPanel');
            let startX, startWidth;

            resizeHandle.addEventListener('mousedown', (e) => {
                startX = e.clientX;
                startWidth = passagePanel.offsetWidth;
                resizeHandle.classList.add('dragging');
                
                const onMouseMove = (e) => {
                    const diff = e.clientX - startX;
                    const newWidth = Math.max(300, Math.min(window.innerWidth - 400, startWidth + diff));
                    passagePanel.style.width = newWidth + 'px';
                };

                const onMouseUp = () => {
                    resizeHandle.classList.remove('dragging');
                    document.removeEventListener('mousemove', onMouseMove);
                    document.removeEventListener('mouseup', onMouseUp);
                };

                document.addEventListener('mousemove', onMouseMove);
                document.addEventListener('mouseup', onMouseUp);
            });
        }

        // ==================================================
        // TEXT SIZE TOGGLE
        // ==================================================
        let textSizeLevel = 0;
        const textSizeBtn = document.getElementById('textSizeBtn') || document.querySelector('.btn-text-size');
        textSizeBtn?.addEventListener('click', function() {
            textSizeLevel = (textSizeLevel + 1) % 3;
            const sizes = ['0.95rem', '1.1rem', '1.25rem'];
            document.querySelectorAll('.iot-q-text, .iot-q-option label, .passage-text, .writing-textarea').forEach(el => {
                el.style.fontSize = sizes[textSizeLevel];
            });
            textSizeBtn.setAttribute('aria-label', 'Change text size, current ' + sizes[textSizeLevel]);
        });

        // ==================================================
        // MENU TOGGLE
        // ==================================================
        function toggleMenu() {
            if (confirm('Do you want to pause and return to dashboard?')) {
                window.location.href = 'index.php';
            }
        }
    </script>
</body>
</html>
