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

if (!in_array($test_type, ['trial', 'exam'])) {
    $test_type = 'exam';
}
// Build reusable package URL fragment for all internal redirects
$pkg_url = !empty($package_id) ? "&package=" . urlencode($package_id) : "";

// TEMPORARY DEBUG - remove after fixing
$_debug_log = "/tmp/test_debug.log";
file_put_contents($_debug_log, "\n\n=== " . date('H:i:s') . " ===\n", FILE_APPEND);
file_put_contents($_debug_log, "URL: section=$section q=$question_num type=$test_type pkg=$package_id start=$start_new\n", FILE_APPEND);
file_put_contents($_debug_log, "SESSION test_session: " . ($_SESSION['test_session'] ?? 'NOT SET') . "\n", FILE_APPEND);
file_put_contents($_debug_log, "SESSION user_id: " . ($_SESSION['user_id'] ?? 'NOT SET') . "\n", FILE_APPEND);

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
        // Session is completed/abandoned/missing — clear it
        clearTestSessionFromPHP();
        $need_db_lookup = true;
    } elseif (!empty($package_id) && ($php_session_row['package_id'] ?? '') !== $package_id) {
        // PHP session is for a DIFFERENT package than URL requested — don't hijack
        clearTestSessionFromPHP();
        $need_db_lookup = true;
    } else {
        // PHP session is valid and matches — ensure URL params align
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
    // Try to find active session in DB
    $active_session = getActiveTestSessionRow($_SESSION['user_id'], $package_id);
    
    if ($active_session) {
        restoreSessionFromDB($active_session);
        
        // Check if resume URL matches current request to avoid infinite redirect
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
        // No active session found for this package
        if (!empty($package_id)) {
            header("Location: packages.php");
            exit();
        }
        // Auto-start a new session instead of kicking back to index
        header("Location: test.php?start=1&type=$test_type&section=$section");
        exit();
    }
}

// ----- STEP 2b: PACKAGE ACCESS CHECK ON RESUME -----
// For exam sessions with a package, check if access is still valid (expiry, retakes)
if ($test_type === 'exam' && !empty($package_id)) {
    $access = isPackageAccessible($_SESSION['user_id'], $package_id);
    if (!$access['allowed'] && $access['reason'] !== 'unpaid') {
        // Package expired or retakes exceeded — auto-complete the active session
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

    $answer = $_POST['answer'];
    $question_id = $_POST['question_id'];
    $section_type = $_POST['section'];

    saveUserAnswer($_SESSION['user_id'], $_SESSION['test_session'], $question_id, $answer, $section_type, $_SESSION['test_type']);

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
                $_SESSION['section_start_time'] = time(); // Reset for next section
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
    // If question not found (e.g., out of bounds), redirect or error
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

// Validate sequential access - prevent jumping ahead via URL
$highest_answered = 0;
foreach ($progress_map as $num => $answered) {
    if ($answered) $highest_answered = $num;
}
$max_accessible = max($highest_answered + 1, 1);

if ($question_num > $max_accessible) {
    // Redirect to the next unanswered question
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

    // Get Audio Details from ielts_audio table
    $audio_id = $question['audio_id'] ?? $question['id_audio'] ?? null;
    if ($audio_id) {
        $stmt = $conn->prepare("SELECT * FROM ielts_audio WHERE id = ?");
        $stmt->bind_param("i", $audio_id);
        $stmt->execute();
        $res = $stmt->get_result();
        if ($res->num_rows > 0) {
            $audio = $res->fetch_assoc();
            // Normalize column names for template
            $audio['audio_file'] = $audio['audio_url'] ?? $audio['audio_file'] ?? '';
        }
    }
} elseif ($section == 'reading') {
    // Use ielts_passages table with passage_id from ielts_reading_questions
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
    'listening' => 'Listening Comprehension',
    'reading' => 'Reading Comprehension',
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

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Test Interface - <?php echo htmlspecialchars($website_title); ?></title>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        * { box-sizing: border-box; }
        body { 
            background: #fff; color: #333; font-family: 'Inter', sans-serif; 
            margin: 0; display: flex; flex-direction: column; height: 100vh; overflow: hidden; 
        }
        a { text-decoration: none; color: inherit; }
        
        /* Fixed Header */
        .test-header {
            background: #fff;
            height: 60px;
            border-bottom: 1px solid #e2e8f0;
            display: grid;
            grid-template-columns: 1fr 120px 1fr;
            align-items: center;
            padding: 0 1.5rem;
            flex-shrink: 0;
            z-index: 100;
        }
        .th-left { display: flex; align-items: center; gap: 1rem; }
        .th-left img { height: 32px; }
        .th-left .pkg-title { font-weight: 600; color: #1e293b; font-size: 1rem; border-left: 1px solid #e2e8f0; padding-left: 1rem; }
        
        .th-center { 
            display: flex; align-items: center; justify-content: center; gap: 0.5rem; 
            color: #0f766e; font-weight: 600; font-size: 1.15rem; 
            font-variant-numeric: tabular-nums;
            width: 100%;
        }
        #mainTimer {
            display: inline-block;
            width: 55px; /* Rigid width to encapsulate digits completely */
            text-align: center;
        }
        
        .th-right { display: flex; align-items: center; justify-content: flex-end; gap: 1rem; }
        .btn-action { 
            border: 1px solid #d1d5db; background: #fff; color: #4b5563; 
            padding: 0.4rem 1rem; border-radius: 6px; font-weight: 500; 
            font-size: 0.85rem; cursor: pointer; transition: 0.2s;
        }
        .btn-action:hover { background: #f3f4f6; color: #111; }
        
        .btn-submit { background: #2563eb; color: #fff; border: 1px solid #2563eb; }
        .btn-submit:hover { background: #1d4ed8; color: #fff; border-color: #1d4ed8; }
        
        /* Main Application Area (Row layout for reading, Column for listening) */
        .test-body-wrapper {
            display: flex;
            flex: 1;
            overflow: hidden;
            background: #f8fafc;
        }
        
        .reading-passage-panel {
            width: 50%;
            background: #fff;
            border-right: 1px solid #e2e8f0;
            overflow-y: auto;
            padding: 2rem;
            display: <?php echo ($section == 'reading' && $passage) ? 'block' : 'none'; ?>;
        }
        
        .test-main {
            flex: 1;
            overflow-y: auto;
            position: relative;
            background: #fff;
            padding: 2rem;
        }
        
        /* Audio Player section */
        .audio-container {
            max-width: <?php echo ($section == 'reading') ? '100%' : '800px'; ?>;
            margin: 0 auto 2rem auto;
            background: #f1f5f9;
            padding: 1.25rem;
            border-radius: 8px;
            border: 1px solid #e2e8f0;
        }
        
        /* Standard Red italic Instructions */
        .directions { 
            color: #b91c1c; font-style: italic; font-size: 0.95rem; 
            font-weight: 500; margin-bottom: 2rem; max-width: 800px; margin-left: auto; margin-right: auto; 
        }
        .directions b { font-weight: 700; display: block; margin-bottom: 0.4rem; font-style: normal; }
        
        /* Questions */
        .q-card { max-width: 800px; margin: 0 auto 2.5rem auto; }
        .q-title { font-weight: 700; color: #1e293b; margin-bottom: 1rem; font-size: 1.1rem; }
        .q-text { font-size: 1.05rem; margin-bottom: 1rem; line-height: 1.6; color: #334155; }
        
        .q-options { display: flex; flex-direction: column; gap: 0.5rem; margin-top: 1rem; }
        .q-option { display: flex; align-items: flex-start; gap: 0.75rem; padding: 0.5rem 0; cursor: pointer; }
        .q-option input[type="radio"] { 
            width: 1.2rem; height: 1.2rem; cursor: pointer; margin-top: 0.2rem; 
            accent-color: #0f766e;
        }
        .q-option label { cursor: pointer; font-size: 1rem; color: #1e293b; line-height: 1.5; }
        
        /* Bottom Fixed Navigation */
        .test-footer {
            background: #1e293b;
            height: 60px;
            display: flex;
            align-items: center;
            flex-shrink: 0;
            z-index: 100;
        }
        .footer-parts {
            display: flex; height: 100%; border-right: 1px solid rgba(255,255,255,0.1);
        }
        .f-part {
            padding: 0 1.5rem; display: flex; align-items: center; justify-content: center;
            color: rgba(255,255,255,0.6); font-size: 0.9rem; font-weight: 600;
            border-right: 1px solid rgba(255,255,255,0.1); cursor: pointer;
            transition: 0.2s;
        }
        .f-part.active, .f-part:hover { background: rgba(255,255,255,0.1); color: #fff; }
        
        .footer-questions {
            display: flex; align-items: center; gap: 0.4rem; padding: 0 1.5rem;
            overflow-x: auto; flex: 1;
        }
        .footer-questions::-webkit-scrollbar { display: none; }
        
        .fq-node {
            width: 40px; height: 40px; border-radius: 4px;
            display: flex; align-items: center; justify-content: center;
            background: rgba(255,255,255,0.05); color: #94a3b8;
            font-size: 0.85rem; font-weight: 600; border: 1px solid transparent;
            cursor: pointer; flex-shrink: 0; text-decoration: none;
        }
        .fq-node:hover { background: rgba(255,255,255,0.1); color: #fff; }
        .fq-node.active { background: #0ea5e9; color: #fff; border-color: #0ea5e9; }
        .fq-node.answered { border-color: #0ea5e9; color: #0ea5e9; }
        .fq-node.answered.active { background: #0ea5e9; color: #fff; }
    </style>
</head>
<body>

    <!-- Header -->
    <header class="test-header">
        <div class="th-left">
            <img src="../assets/images/logo_dark.svg" alt="Logo" onerror="this.onerror=null; this.style.display='none';">
            <div class="pkg-title"><?php echo htmlspecialchars($section_titles[$section]); ?> <?php echo ucfirst($test_type); ?> Mode</div>
        </div>
        <div class="th-center">
            <i class="fas fa-clock"></i> <span id="mainTimer"><?php echo gmdate('i:s', $remaining_time); ?></span>
        </div>
        <div class="th-right">
            <button class="btn-action" onclick="window.location.href='index.php'"><i class="fas fa-pause me-1"></i> Pause</button>
            <button class="btn-action btn-submit" onclick="document.getElementById('saveForm').submit()"><i class="fas fa-check me-1"></i> Submit Section</button>
        </div>
    </header>

    <!-- Main Wrapper -->
    <div class="test-body-wrapper">
        
        <?php if ($section == 'reading' && $passage): ?>
        <aside class="reading-passage-panel">
            <h2 style="font-size:1.5rem; font-weight:700; margin-top:0; color:#1e293b;"><?php echo htmlspecialchars($passage['title'] ?? $passage['judul'] ?? 'Reading Passage'); ?></h2>
            <div style="font-size:1.05rem; line-height:1.8; color:#334155; margin-top:1.5rem;">
                <?php echo nl2br(htmlspecialchars($passage['content'] ?? $passage['isi_teks'] ?? '')); ?>
            </div>
        </aside>
        <?php endif; ?>

        <main class="test-main">
            <!-- Audio -->
            <?php if ($section == 'listening' && $audio): ?>
                <div class="audio-container">
                    <div style="font-size:0.9rem; color:#475569; margin-bottom:0.8rem; font-weight:600;">
                        <i class="fas fa-volume-up"></i> <?php echo htmlspecialchars($audio['title'] ?? $audio['audio_file'] ?? 'Audio Segment'); ?>
                    </div>
                    <?php 
                    $audio_src = $audio['audio_url'] ?? $audio['audio_file'] ?? '';
                    if (!empty($audio_src)): 
                        $audio_path = (strpos($audio_src, 'http') === 0) ? $audio_src : '../uploads/audio/' . $audio_src;
                    ?>
                        <audio controls class="w-100" style="width: 100%; border-radius: 6px;">
                            <source src="<?php echo htmlspecialchars($audio_path); ?>" type="audio/mpeg">
                        </audio>
                    <?php endif; ?>
                </div>
            <?php endif; ?>

            <!-- Directions -->
            <div class="directions">
                <?php if ($section == 'listening'): ?>
                    <b>Questions <?php echo $question_num; ?>-<?php echo min($question_num + 3, $total_questions); ?></b>
                    Choose the correct letter, A, B, C or D.
                <?php elseif ($section == 'reading'): ?>
                    <b>Questions <?php echo $question_num; ?>-<?php echo min($question_num + 2, $total_questions); ?></b>
                    Choose the correct letter, A, B, C or D based on the text.
                <?php else: ?>
                    <b>Task <?php echo $question['task_number'] ?? $question_num; ?></b>
                    Follow the instructions below.
                <?php endif; ?>
            </div>

            <!-- Question Area -->
            <div class="q-card">
                <form method="POST" id="saveForm">
                    <input type="hidden" name="question_id" value="<?php echo isset($question['id_soal']) ? $question['id_soal'] : $question['id']; ?>">
                    <input type="hidden" name="section" value="<?php echo $section; ?>">

                    <div class="q-text">
                        <span style="font-weight:700; display:inline-block; margin-right:0.5rem;"><?php echo $question_num; ?></span>
                        <?php if ($section == 'writing' || $section == 'speaking'): ?>
                            <?php echo nl2br(htmlspecialchars($question['prompt_text'] ?? $question['topic'] ?? '')); ?>
                        <?php else: ?>
                            <?php echo html_entity_decode($question['question_text'] ?? $question['pertanyaan'] ?? ''); ?>
                        <?php endif; ?>
                    </div>

                    <?php if ($section == 'writing' || $section == 'speaking'): ?>
                        <textarea name="answer" id="textAnswer" style="width:100%; height:300px; padding:1.25rem; font-size:1.05rem; border:1px solid #cbd5e1; border-radius:8px; line-height:1.6; font-family:'Inter', sans-serif; margin-top:1.5rem;" placeholder="Type your answer here..." oninput="autoSaveText()"><?php echo htmlspecialchars($user_answer); ?></textarea>
                        <div style="text-align:right; color:#64748b; font-size:0.85rem; margin-top:0.5rem;" id="wordCount">Words: 0</div>
                    <?php else: ?>
                        <div class="q-options">
                            <?php foreach (['A', 'B', 'C', 'D'] as $opt):
                                $opt_val = $question['option_' . strtolower($opt)] ?? $question['opsi_' . strtolower($opt)] ?? null;
                                if (!$opt_val) continue; 
                                $is_selected = ($user_answer == $opt);
                            ?>
                                <div class="q-option">
                                    <input type="radio" name="answer" id="opt_<?php echo $opt; ?>" value="<?php echo $opt; ?>" <?php echo $is_selected ? 'checked' : ''; ?> onchange="saveAnswer('<?php echo $opt; ?>')">
                                    <label for="opt_<?php echo $opt; ?>"><?php echo htmlspecialchars($opt_val); ?></label>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>

                    <div style="margin-top: 3rem; display:flex; gap:1rem;">
                        <?php if ($question_num > 1): ?>
                            <a href="test.php?section=<?php echo $section; ?>&q=<?php echo $question_num-1; ?>&type=<?php echo $test_type.$pkg_url; ?>" class="btn-action">Previous</a>
                        <?php endif; ?>
                        <?php if ($question_num < $total_questions): ?>
                            <a href="test.php?section=<?php echo $section; ?>&q=<?php echo $question_num+1; ?>&type=<?php echo $test_type.$pkg_url; ?>" class="btn-action btn-submit" style="padding:0.6rem 1.5rem; text-decoration:none;">Next</a>
                        <?php endif; ?>
                    </div>
                </form>
            </div>
        </main>
    </div>

    <!-- Bottom Footer Map -->
    <footer class="test-footer">
        <div class="footer-parts">
            <?php 
                $num_parts = ($section == 'reading') ? 3 : (($section == 'listening') ? 4 : 1);
                for ($p=1; $p<=$num_parts; $p++):
            ?>
                <div class="f-part <?php echo ($p==1) ? 'active' : ''; ?>">Part <?php echo $p; ?></div>
            <?php endfor; ?>
        </div>
        <div class="footer-questions" id="qMapWrap">
            <?php for ($i=1; $i<=$total_questions; $i++): 
                $is_answered = !empty($progress_map[$i]);
                $is_current = ($i == $question_num);
                $cls = 'fq-node';
                if ($is_answered) $cls .= ' answered';
                if ($is_current) $cls .= ' active';
            ?>
                <a href="test.php?section=<?php echo $section; ?>&q=<?php echo $i; ?>&type=<?php echo $test_type.$pkg_url; ?>" class="<?php echo $cls; ?>" id="nav_q_<?php echo $i; ?>"><?php echo $i; ?></a>
            <?php endfor; ?>
        </div>
    </footer>

    <script>
        let remainingTime = <?php echo $remaining_time; ?>;
        const mainTimer = document.getElementById('mainTimer');

        setInterval(() => {
            if(remainingTime <= 0) {
                document.getElementById('saveForm').submit();
            } else {
                remainingTime--;
                const m = Math.floor(remainingTime / 60).toString().padStart(2, '0');
                const s = (remainingTime % 60).toString().padStart(2, '0');
                mainTimer.textContent = `${m}:${s}`;
            }
        }, 1000);

        function saveAnswer(val) {
            const qId = document.querySelector('input[name="question_id"]').value;
            const sec = document.querySelector('input[name="section"]').value;
            fetch('save_answer.php', {
                method: 'POST',
                headers: {'Content-Type': 'application/x-www-form-urlencoded'},
                body: `question_id=${qId}&answer=${encodeURIComponent(val)}&section=${sec}`
            }).then(r=>r.json()).then(d=>{
                const navBtn = document.getElementById('nav_q_<?php echo $question_num; ?>');
                if (navBtn && !navBtn.classList.contains('answered')) navBtn.classList.add('answered');
            });
        }
        
        let saveTimeout;
        function autoSaveText() {
            clearTimeout(saveTimeout);
            const val = document.getElementById('textAnswer').value;
            document.getElementById('wordCount').textContent = `Words: ${val.trim().split(/\s+/).filter(x=>x.length>0).length}`;
            saveTimeout = setTimeout(() => { saveAnswer(val); }, 1000);
        }
        if(document.getElementById('textAnswer')) autoSaveText();
    </script>
</body>
</html>
