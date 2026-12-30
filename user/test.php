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
            min-height: 350px;
            padding: 1.25rem;
            font-size: 1rem;
            border: 1px solid #cbd5e1;
            border-radius: 8px;
            line-height: 1.7;
            font-family: 'Inter', sans-serif;
            resize: vertical;
            outline: none;
            transition: border-color 0.2s;
        }
        .writing-textarea:focus { border-color: var(--iot-teal); }

        /* Word count */
        .word-count {
            text-align: right;
            color: #64748b;
            font-size: 0.82rem;
            margin-top: 0.5rem;
        }

        /* Speaking Cue Card */
        .speaking-cue-card {
            background: linear-gradient(135deg, #fef3c7 0%, #fffbeb 100%);
            border: 2px solid #f59e0b;
            border-radius: 16px;
            padding: 2rem;
            margin-bottom: 1.5rem;
            position: relative;
        }
        .speaking-cue-card::before {
            content: 'CUE CARD';
            position: absolute;
            top: -12px;
            left: 20px;
            background: #f59e0b;
            color: white;
            padding: 0.2rem 0.75rem;
            border-radius: 6px;
            font-size: 0.7rem;
            font-weight: 700;
            letter-spacing: 1px;
        }
        .speaking-cue-card h4 {
            color: #92400e;
            font-weight: 700;
            font-size: 1.15rem;
            margin-bottom: 1rem;
        }
        .speaking-cue-card .cue-points {
            list-style: none;
            padding: 0;
            margin: 0;
        }
        .speaking-cue-card .cue-points li {
            padding: 0.4rem 0;
            color: #78350f;
            font-size: 0.95rem;
            display: flex;
            align-items: flex-start;
            gap: 0.5rem;
        }
        .speaking-cue-card .cue-points li::before {
            content: '•';
            color: #f59e0b;
            font-weight: 700;
            font-size: 1.2rem;
            line-height: 1;
        }
        .speaking-timer-info {
            display: flex;
            gap: 1rem;
            margin-bottom: 1rem;
        }
        .speaking-timer-badge {
            display: inline-flex;
            align-items: center;
            gap: 0.4rem;
            padding: 0.4rem 0.8rem;
            border-radius: 20px;
            font-size: 0.8rem;
            font-weight: 600;
        }
        .speaking-timer-badge.prep {
            background: #dbeafe;
            color: #1e40af;
        }
        .speaking-timer-badge.speak {
            background: #dcfce7;
            color: #166534;
        }
        .speaking-followup {
            background: #f0fdf4;
            border: 1px solid #bbf7d0;
            border-radius: 12px;
            padding: 1.25rem;
            margin-top: 1rem;
        }
        .speaking-followup h5 {
            color: #166534;
            font-weight: 700;
            font-size: 0.9rem;
            margin-bottom: 0.75rem;
        }

        /* Navigation buttons in question area */
        .q-nav-btns {
            display: flex;
            gap: 0.75rem;
            margin-top: 2rem;
        }
        .q-nav-btn {
            padding: 0.55rem 1.5rem;
            border-radius: 6px;
            font-weight: 600;
            font-size: 0.88rem;
            cursor: pointer;
            transition: all 0.2s;
            border: 1px solid var(--gray-200);
            background: #fff;
            color: var(--gray-700);
        }
        .q-nav-btn:hover { border-color: var(--iot-teal); color: var(--iot-teal); }
        .q-nav-btn.primary {
            background: var(--iot-teal);
            color: #fff;
            border-color: var(--iot-teal);
        }
        .q-nav-btn.primary:hover { background: var(--iot-teal-hover); }
    </style>
</head>
<body>

    <!-- IOT Test Header -->
    <header class="iot-test-header">
        <div class="th-left">
            <div class="iot-test-logo"><i class="fas fa-graduation-cap" style="font-size:0.7rem;"></i></div>
            <div class="iot-test-tools">
                <button title="Settings"><i class="fas fa-cog"></i></button>
                <button title="IELTS" style="font-weight:700; font-size:0.8rem; color:var(--gray-600);">IELTS</button>
            </div>
            <!-- Section progress line -->
            <div style="display:flex; align-items:center; gap:0.5rem; margin-left:0.5rem;">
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
                    <div style="width:<?php echo $is_current ? '24px' : '16px'; ?>; height:4px; border-radius:2px; background:<?php
                        echo $is_done ? 'var(--iot-teal)' : ($is_current ? 'var(--iot-teal)' : 'var(--gray-200)');
                    ?>; transition: all 0.3s;"></div>
                <?php endforeach; ?>
            </div>
        </div>
        <div class="th-center">
            <div class="iot-timer-badge">
                <i class="far fa-clock"></i>
                <span id="mainTimer" aria-live="polite"><?php echo sprintf('%02d:%02d', floor($remaining_time / 60), $remaining_time % 60); ?></span>
                <span style="font-size:0.75rem; opacity:0.7;">remaining</span>
            </div>
            <span id="saveStatus" aria-live="polite" style="margin-left:0.75rem; font-size:0.8rem; font-weight:600;"></span>
        </div>
        <div class="th-right">
            <button class="btn-text-size" title="Text Size">A<span style="font-size:0.65rem;">A</span></button>
            <button class="btn-text-size" title="Menu" onclick="toggleMenu()"><i class="fas fa-bars"></i></button>
            <?php if (isset($session_row) && ($session_row['status'] ?? '') !== 'active'): ?>
            <a href="review.php?session=<?php echo urlencode($_SESSION['test_session']); ?>&section=<?php echo $section; ?>" class="iot-btn-review">
                <i class="fas fa-eye"></i> Review
            </a>
            <?php endif; ?>
            <button class="iot-btn-turnin" onclick="confirmTurnIn()">
                Turn in <i class="fas fa-arrow-right" style="font-size:0.7rem;"></i>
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
                <audio controls id="audioPlayer" style="flex:1; height:36px;">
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
                    Choose the correct letter, <b>A</b>, <b>B</b>, <b>C</b> or <b>D</b>.
                </div>
            </div>
            <?php elseif ($section == 'reading'): ?>
            <div class="iot-q-group-header">
                <div class="iot-q-group-title">
                    Questions <?php echo $question_num; ?>-<?php echo min($question_num + 2, $total_questions); ?>
                </div>
                <div class="iot-q-group-instruction">
                    Choose the correct letter, <b>A</b>, <b>B</b>, <b>C</b> or <b>D</b> based on the text.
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
                                <p style="color:#92400e; font-weight:600; font-size:0.9rem; margin-bottom:0.5rem;">You should say:</p>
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

                        <div id="speakingRecorder" style="margin-top:1rem; padding:1rem; border:1px solid #e2e8f0; border-radius:12px; background:#f8fafc;">
                            <div style="display:flex; align-items:center; gap:0.75rem; flex-wrap:wrap;">
                                <button type="button" id="recordBtn" class="iot-btn-turnin" style="padding:0.5rem 1.15rem;">
                                    <i class="fas fa-microphone"></i> Record Answer
                                </button>
                                <button type="button" id="stopRecordBtn" class="iot-btn-turnin" style="padding:0.5rem 1.15rem; display:none; background:#dc2626; border-color:#dc2626;">
                                    <i class="fas fa-stop"></i> Stop Recording
                                </button>
                                <span id="recordStatus" style="font-size:0.85rem; color:#475569;">Record your spoken answer (optional).</span>
                            </div>
                            <audio id="recordedAudio" controls style="display:none; width:100%; margin-top:0.75rem;"></audio>
                            <div id="uploadStatus" style="font-size:0.82rem; color:#475569; margin-top:0.35rem;"></div>
                        </div>

                    <?php elseif ($section == 'writing'): ?>
                        <!-- IELTS Writing -->
                        <div class="iot-q-text">
                            <?php echo nl2br(htmlspecialchars($question['prompt_text'] ?? $question['topic'] ?? '')); ?>
                        </div>
                        <?php
                        $min_words = $question['min_words'] ?? 150;
                        ?>
                        <div style="background:#f0f9ff; border:1px solid #bae6fd; border-radius:8px; padding:0.75rem 1rem; margin:1rem 0 0.5rem; font-size:0.85rem; color:#0369a1;">
                            <i class="fas fa-info-circle me-1"></i> Minimum <?php echo $min_words; ?> words required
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
                            <input type="text" name="answer" id="textAnswer" value="<?php echo htmlspecialchars($user_answer, ENT_QUOTES, 'UTF-8'); ?>" placeholder="Type your answer..." autocomplete="off" oninput="autoSaveText()" style="width:100%; padding:0.75rem 1rem; border:1px solid #cbd5e1; border-radius:8px; font-size:1rem;">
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
            if (!recordBtn || !stopBtn) return;

            if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia || typeof MediaRecorder === 'undefined') {
                recordBtn.disabled = true;
                recordBtn.style.opacity = '0.5';
                statusEl.textContent = 'Recording is not supported in this browser. Please type your notes instead.';
                return;
            }

            let mediaRecorder = null;
            let recordedChunks = [];

            function uploadSpeakingRecording(blob) {
                if (speakingPromptId <= 0) {
                    uploadEl.textContent = 'Unable to upload: missing prompt id.';
                    return;
                }
                uploadEl.style.color = '#475569';
                uploadEl.textContent = 'Uploading recording...';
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
                            uploadEl.style.color = '#16a34a';
                            uploadEl.textContent = 'Recording uploaded.';
                        } else {
                            uploadEl.style.color = '#dc2626';
                            uploadEl.textContent = 'Upload failed: ' + ((d && d.error) || 'unknown error');
                        }
                    })
                    .catch(() => {
                        uploadEl.style.color = '#dc2626';
                        uploadEl.textContent = 'Upload failed. Please try again.';
                    });
            }

            recordBtn.addEventListener('click', async () => {
                try {
                    const stream = await navigator.mediaDevices.getUserMedia({ audio: true });
                    recordedChunks = [];
                    const candidates = ['audio/webm', 'audio/ogg'];
                    const preferred = candidates.find(t => typeof MediaRecorder.isTypeSupported === 'function' && MediaRecorder.isTypeSupported(t));
                    mediaRecorder = preferred ? new MediaRecorder(stream, { mimeType: preferred }) : new MediaRecorder(stream);
                    mediaRecorder.ondataavailable = (e) => {
                        if (e.data && e.data.size > 0) recordedChunks.push(e.data);
                    };
                    mediaRecorder.onstop = () => {
                        stream.getTracks().forEach(t => t.stop());
                        const blob = new Blob(recordedChunks, { type: mediaRecorder.mimeType || 'audio/webm' });
                        audioEl.src = URL.createObjectURL(blob);
                        audioEl.style.display = 'block';
                        statusEl.textContent = 'Recording ready.';
                        recordBtn.style.display = '';
                        stopBtn.style.display = 'none';
                        uploadSpeakingRecording(blob);
                    };
                    mediaRecorder.start();
                    recordBtn.style.display = 'none';
                    stopBtn.style.display = '';
                    uploadEl.textContent = '';
                    statusEl.textContent = 'Recording... speak now.';
                } catch (err) {
                    statusEl.textContent = 'Microphone unavailable: ' + (err && err.message ? err.message : 'permission denied');
                }
            });

            stopBtn.addEventListener('click', () => {
                if (mediaRecorder && mediaRecorder.state !== 'inactive') {
                    statusEl.textContent = 'Processing recording...';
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
        document.querySelector('.btn-text-size')?.addEventListener('click', function() {
            textSizeLevel = (textSizeLevel + 1) % 3;
            const sizes = ['0.95rem', '1.1rem', '1.25rem'];
            document.querySelectorAll('.iot-q-text, .iot-q-option label, .passage-text, .writing-textarea').forEach(el => {
                el.style.fontSize = sizes[textSizeLevel];
            });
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
