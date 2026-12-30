<?php
if (php_sapi_name() !== 'cli') { http_response_code(403); exit('Forbidden'); }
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
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&family=Outfit:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="../includes/ielts-theme.css" rel="stylesheet">
    <?php include __DIR__ . "/../includes/theme_loader.php"; ?>
    <style>
        /* ===== IELTS Test Interface ===== */
        :root {
            --test-bg: #F0F2F5;
            --test-surface: #fff;
            --test-border: #E2E8F0;
            --test-text: #1E293B;
            --test-text-secondary: #64748B;
        }

        body {
            background-color: var(--test-bg);
            height: 100vh;
            overflow: hidden;
            display: flex;
            flex-direction: column;
            font-family: var(--font-primary);
        }

        /* ===== SECTION TABS BAR ===== */
        .section-tabs-bar {
            background: var(--ielts-navy-dark);
            display: flex;
            align-items: center;
            padding: 0;
            border-bottom: 1px solid rgba(255,255,255,0.08);
            flex-shrink: 0;
        }
        .section-tab {
            display: flex;
            align-items: center;
            gap: 0.45rem;
            padding: 0.75rem 1.5rem;
            font-size: 0.82rem;
            font-weight: 600;
            color: rgba(255,255,255,0.45);
            text-decoration: none;
            border-bottom: 3px solid transparent;
            transition: all 0.2s;
            position: relative;
        }
        .section-tab i { font-size: 0.85rem; }
        .section-tab.active {
            color: #fff;
            border-bottom-color: var(--ielts-primary);
            background: rgba(255,255,255,0.05);
        }
        .section-tab.completed {
            color: rgba(255,255,255,0.65);
        }
        .section-tab.completed::after {
            content: '\f00c';
            font-family: 'Font Awesome 6 Free';
            font-weight: 900;
            font-size: 0.6rem;
            background: #10B981;
            color: #fff;
            width: 16px;
            height: 16px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
        }
        .section-tab.locked {
            cursor: default;
            pointer-events: none;
        }
        .section-tab-right {
            margin-left: auto;
            padding: 0.75rem 1.5rem;
            display: flex;
            align-items: center;
            gap: 0.35rem;
            font-size: 0.82rem;
            font-weight: 600;
            color: rgba(255,255,255,0.7);
        }
        .section-tab-right .badge-mode {
            background: rgba(var(--ielts-primary-rgb), 0.3);
            color: var(--ielts-primary-light);
            padding: 0.2rem 0.6rem;
            border-radius: 999px;
            font-size: 0.7rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.04em;
        }

        /* ===== MAIN LAYOUT ===== */
        .test-layout {
            display: flex;
            flex: 1;
            overflow: hidden;
        }

        .sidebar {
            width: 300px;
            background: var(--test-surface);
            border-right: 1px solid var(--test-border);
            display: flex;
            flex-direction: column;
            padding: 1.25rem;
            overflow-y: auto;
            flex-shrink: 0;
            z-index: 10;
        }

        .main-content {
            flex: 1;
            padding: 2rem;
            overflow-y: auto;
            position: relative;
        }

        /* ===== TIMER ===== */
        .timer-card {
            background: linear-gradient(135deg, var(--ielts-navy), var(--ielts-navy-dark));
            color: white;
            padding: 1.25rem;
            border-radius: 14px;
            text-align: center;
            margin-bottom: 1.5rem;
            box-shadow: 0 8px 20px -5px rgba(27, 54, 93, 0.4);
            position: sticky;
            top: 0;
            z-index: 10;
        }

        .timer-display {
            font-size: 2.25rem;
            font-weight: 700;
            font-family: var(--font-display);
            font-variant-numeric: tabular-nums;
            letter-spacing: -1px;
            line-height: 1;
            margin-top: 0.5rem;
        }

        .timer-label {
            font-size: 0.72rem;
            text-transform: uppercase;
            letter-spacing: 1.2px;
            opacity: 0.85;
            font-weight: 600;
        }

        /* ===== QUESTION MAP ===== */
        .map-header {
            font-size: 0.8rem;
            color: var(--test-text-secondary);
            text-transform: uppercase;
            letter-spacing: 0.05em;
            font-weight: 600;
            margin-bottom: 0.85rem;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .question-grid {
            display: grid;
            grid-template-columns: repeat(5, 1fr);
            gap: 0.45rem;
        }

        .q-node {
            aspect-ratio: 1;
            border-radius: 8px;
            background: var(--test-bg);
            border: 1px solid var(--test-border);
            display: flex;
            align-items: center;
            justify-content: center;
            cursor: pointer;
            font-size: 0.85rem;
            font-weight: 500;
            color: var(--test-text-secondary);
            transition: all 0.2s cubic-bezier(0.4, 0, 0.2, 1);
            text-decoration: none;
        }

        .q-node:hover {
            border-color: var(--ielts-navy);
            background: #f1f5f9;
            transform: translateY(-1px);
        }

        .q-node.active {
            background: var(--ielts-navy);
            color: white;
            border-color: var(--ielts-navy);
            box-shadow: 0 3px 8px rgba(27, 54, 93, 0.25);
            font-weight: 700;
        }

        .q-node.answered {
            background: rgba(var(--ielts-primary-rgb), 0.1);
            color: var(--ielts-primary);
            border-color: rgba(var(--ielts-primary-rgb), 0.25);
        }

        .q-node.answered:hover {
            background: rgba(var(--ielts-primary-rgb), 0.15);
        }

        .q-node.disabled {
            opacity: 0.35;
            cursor: not-allowed;
            pointer-events: none;
            background: #e5e7eb;
            border-color: #d1d5db;
            color: #9ca3af;
        }

        .q-node.disabled:hover {
            transform: none;
            border-color: #d1d5db;
        }

        /* ===== CONTENT AREA ===== */
        .section-header {
            margin-bottom: 1.5rem;
            display: flex;
            align-items: center;
            justify-content: space-between;
        }

        .section-badge {
            background: rgba(var(--ielts-primary-rgb), 0.08);
            color: var(--ielts-primary);
            padding: 0.45rem 1rem;
            border-radius: 100px;
            font-weight: 600;
            font-size: 0.82rem;
            border: 1px solid rgba(var(--ielts-primary-rgb), 0.15);
        }

        /* ===== AUDIO PLAYER ===== */
        .audio-player-container {
            background: white;
            padding: 1.25rem;
            border-radius: 14px;
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.04);
            margin-bottom: 1.5rem;
            border: 1px solid var(--test-border);
            display: flex;
            flex-direction: column;
            gap: 1rem;
        }

        .audio-info {
            display: flex;
            align-items: center;
            gap: 0.75rem;
            font-weight: 600;
            color: var(--test-text);
        }

        /* ===== PASSAGE ===== */
        .passage-container {
            background: white;
            padding: 1.75rem;
            border-radius: 14px;
            border: 1px solid var(--test-border);
            margin-bottom: 1.5rem;
            max-height: 400px;
            overflow-y: auto;
            line-height: 1.8;
            font-size: 1rem;
            box-shadow: inset 0 2px 4px rgba(0, 0, 0, 0.02);
        }

        /* ===== QUESTION CARD ===== */
        .question-card {
            background: white;
            padding: 2rem;
            border-radius: 16px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.04);
            border: 1px solid var(--test-border);
        }

        .question-text {
            font-size: 1.15rem;
            font-weight: 500;
            color: var(--test-text);
            margin-bottom: 1.75rem;
            line-height: 1.6;
        }

        .options-list {
            display: flex;
            flex-direction: column;
            gap: 0.85rem;
        }

        .option-item {
            display: flex;
            align-items: center;
            padding: 1.1rem 1.35rem;
            border: 2px solid var(--test-border);
            border-radius: 12px;
            cursor: pointer;
            transition: all 0.2s;
            position: relative;
            background: white;
        }

        .option-item:hover {
            border-color: var(--ielts-navy);
            background: #f8fafc;
            transform: translateX(3px);
        }

        .option-item.selected {
            border-color: var(--ielts-primary);
            background: rgba(var(--ielts-primary-rgb), 0.05);
        }

        .option-marker {
            width: 28px;
            height: 28px;
            border-radius: 50%;
            border: 2px solid #cbd5e1;
            margin-right: 1.15rem;
            flex-shrink: 0;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: 600;
            color: var(--test-text-secondary);
            font-size: 0.9rem;
            background: white;
        }

        .option-item.selected .option-marker {
            border-color: var(--ielts-primary);
            background: var(--ielts-primary);
            color: white;
        }

        .actions {
            margin-top: 2.5rem;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .btn-prev {
            color: var(--text-secondary);
            background: white;
            border: 1px solid var(--border);
            padding: 0.75rem 1.5rem;
        }

        .btn-prev:hover {
            border-color: var(--text-secondary);
            color: var(--text);
        }

        .btn-next {
            padding: 1rem 2.5rem;
            font-size: 1.1rem;
        }

        /* ===== SECTION DIRECTIONS ===== */
        .section-directions {
            background: rgba(var(--ielts-primary-rgb), 0.03);
            border: 1px solid rgba(var(--ielts-primary-rgb), 0.12);
            border-radius: 12px;
            margin-bottom: 1.25rem;
            overflow: hidden;
            transition: all 0.3s ease;
        }

        .section-directions-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 0.8rem 1.25rem;
            cursor: pointer;
            user-select: none;
            background: rgba(var(--ielts-primary-rgb), 0.06);
            border-bottom: 1px solid transparent;
            transition: all 0.2s;
        }

        .section-directions-header:hover {
            background: rgba(var(--ielts-primary-rgb), 0.09);
        }

        .section-directions-header .directions-title {
            font-weight: 600;
            font-size: 0.82rem;
            color: var(--ielts-navy);
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }

        .section-directions-header .toggle-icon {
            color: var(--ielts-primary);
            font-size: 0.75rem;
            transition: transform 0.3s;
        }

        .section-directions.collapsed .toggle-icon {
            transform: rotate(-90deg);
        }

        .section-directions-body {
            padding: 1.15rem 1.25rem;
            font-size: 0.88rem;
            line-height: 1.7;
            color: #475569;
            max-height: 500px;
            transition: max-height 0.3s ease, padding 0.3s ease, opacity 0.3s ease;
            opacity: 1;
        }

        .section-directions.collapsed .section-directions-body {
            max-height: 0;
            padding: 0 1.25rem;
            opacity: 0;
            overflow: hidden;
        }

        .section-directions.collapsed .section-directions-header {
            border-bottom-color: transparent;
        }

        .section-directions:not(.collapsed) .section-directions-header {
            border-bottom-color: rgba(var(--ielts-primary-rgb), 0.12);
        }

        /* ===== MOBILE TOGGLE BUTTON ===== */
        .mobile-sidebar-toggle {
            display: none;
            position: fixed;
            bottom: 1.25rem;
            right: 1.25rem;
            z-index: 100;
            width: 54px;
            height: 54px;
            border-radius: 50%;
            background: linear-gradient(135deg, var(--ielts-navy), var(--ielts-navy-dark));
            color: #fff;
            border: none;
            font-size: 1.15rem;
            cursor: pointer;
            box-shadow: 0 6px 24px rgba(27,54,93,0.45), 0 0 0 4px rgba(27,54,93,0.12);
            transition: transform 0.2s, box-shadow 0.2s;
        }
        .mobile-sidebar-toggle:active { transform: scale(0.9); }
        .mobile-sidebar-toggle .toggle-badge {
            position: absolute;
            top: -4px;
            right: -4px;
            background: var(--ielts-primary);
            color: #fff;
            font-size: 0.6rem;
            font-weight: 700;
            width: 20px;
            height: 20px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            border: 2px solid #fff;
        }

        /* ===== MOBILE FLOATING TIMER ===== */
        .mobile-timer-bar {
            display: none;
        }

        /* ===== RESPONSIVE — MOBILE TEST ===== */
        @media (max-width: 768px) {
            .section-tabs-bar {
                display: none;
            }
            .test-layout {
                flex-direction: column;
            }
            body {
                flex-direction: column;
                height: auto;
                overflow: auto;
            }

            /* --- Mobile Timer Bar (sticky top) --- */
            .mobile-timer-bar {
                display: flex;
                align-items: center;
                justify-content: space-between;
                position: sticky;
                top: 0;
                z-index: 50;
                background: linear-gradient(135deg, var(--ielts-navy), var(--ielts-navy-dark));
                color: #fff;
                padding: 0.65rem 1rem;
                box-shadow: 0 4px 12px rgba(27,54,93,0.3);
            }
            .mobile-timer-bar .mtb-section {
                font-size: 0.75rem;
                font-weight: 600;
                opacity: 0.9;
                text-transform: uppercase;
                letter-spacing: 0.5px;
            }
            .mobile-timer-bar .mtb-time {
                font-family: var(--font-display);
                font-size: 1.25rem;
                font-weight: 700;
                font-variant-numeric: tabular-nums;
            }
            .mobile-timer-bar .mtb-progress {
                font-size: 0.72rem;
                opacity: 0.85;
                font-weight: 500;
            }

            /* --- Mobile Sidebar → Bottom Sheet Overlay --- */
            .sidebar {
                display: none;
                position: fixed;
                top: 0;
                left: 0;
                right: 0;
                bottom: 0;
                width: 100%;
                z-index: 200;
                background: rgba(15,23,42,0.6);
                backdrop-filter: blur(4px);
                -webkit-backdrop-filter: blur(4px);
                padding: 0;
                border-right: none;
                box-shadow: none;
                align-items: flex-end;
                justify-content: flex-end;
            }
            .sidebar.mobile-open {
                display: flex;
                flex-direction: column;
                justify-content: flex-end;
                animation: sheetBackdropIn 0.25s ease;
            }
            @keyframes sheetBackdropIn {
                from { opacity: 0; }
                to   { opacity: 1; }
            }

            /* --- Bottom Sheet Panel Container --- */
            .sidebar .mobile-sheet-panel {
                display: block !important;
                background: #fff;
                border-radius: 20px 20px 0 0;
                max-height: 80vh;
                overflow-y: auto;
                -webkit-overflow-scrolling: touch;
                box-shadow: 0 -8px 40px rgba(0,0,0,0.15);
                animation: sheetSlideUp 0.35s cubic-bezier(0.32, 0.72, 0, 1);
                padding: 0;
            }
            @keyframes sheetSlideUp {
                from { transform: translateY(100%); }
                to   { transform: translateY(0); }
            }

            /* --- Sheet Handle Bar --- */
            .mobile-sheet-handle {
                display: flex !important;
                justify-content: center;
                padding: 0.6rem 0 0.25rem;
            }
            .mobile-sheet-handle span {
                width: 36px;
                height: 4px;
                border-radius: 999px;
                background: #d1d5db;
            }

            /* --- Sheet Header --- */
            .mobile-sheet-header {
                display: flex !important;
                align-items: center;
                justify-content: space-between;
                padding: 0.5rem 1.25rem 0.75rem;
                border-bottom: 1px solid #f1f5f9;
            }
            .mobile-sheet-header .sheet-title {
                font-size: 1rem;
                font-weight: 700;
                color: #1e293b;
                display: flex;
                align-items: center;
                gap: 0.5rem;
            }
            .mobile-sheet-header .sheet-title i {
                color: var(--ielts-primary);
                font-size: 0.9rem;
            }
            .mobile-sheet-header .sheet-close {
                width: 34px;
                height: 34px;
                border-radius: 50%;
                border: none;
                background: #f1f5f9;
                color: #64748b;
                font-size: 0.85rem;
                cursor: pointer;
                display: flex;
                align-items: center;
                justify-content: center;
                transition: all 0.15s;
            }
            .mobile-sheet-header .sheet-close:active { background: #e2e8f0; }

            /* --- Sheet Body (wraps existing content) --- */
            .mobile-sheet-body {
                display: block !important;
                padding: 1rem 1.25rem 1.5rem;
            }

            /* --- Legend --- */
            .mobile-sheet-legend {
                display: flex !important;
                gap: 1rem;
                padding: 0 1.25rem 0.75rem;
                flex-wrap: wrap;
            }
            .mobile-sheet-legend .legend-item {
                display: flex;
                align-items: center;
                gap: 0.35rem;
                font-size: 0.68rem;
                color: #64748b;
                font-weight: 500;
            }
            .mobile-sheet-legend .legend-dot {
                width: 12px;
                height: 12px;
                border-radius: 4px;
                flex-shrink: 0;
            }
            .mobile-sheet-legend .legend-dot.current { background: var(--ielts-navy); }
            .mobile-sheet-legend .legend-dot.answered { background: rgba(var(--ielts-primary-rgb),0.12); border: 1px solid rgba(var(--ielts-primary-rgb),0.25); }
            .mobile-sheet-legend .legend-dot.unanswered { background: #f8fafc; border: 1px solid #e2e8f0; }
            .mobile-sheet-legend .legend-dot.locked { background: #e5e7eb; }

            /* --- Hide raw sidebar children, show only the panel --- */
            .sidebar.mobile-open > *:not(.mobile-sheet-panel) {
                display: none !important;
            }

            /* --- Timer card inside sheet --- */
            .mobile-sheet-body .timer-card {
                border-radius: 14px;
                padding: 0.85rem;
                margin-bottom: 1rem;
                box-shadow: 0 4px 12px rgba(27,54,93,0.2);
            }
            .mobile-sheet-body .timer-label { font-size: 0.65rem; letter-spacing: 1.5px; }
            .mobile-sheet-body .timer-display { font-size: 1.5rem; margin-bottom: 4px !important; }
            .mobile-sheet-body .timer-card a { font-size: 11px; }

            /* --- Question Map Grid mobile --- */
            .question-grid {
                grid-template-columns: repeat(6, 1fr);
                gap: 0.4rem;
            }
            .q-node {
                font-size: 0.78rem;
                border-radius: 8px;
            }
            .map-header { font-size: 0.8rem; margin-bottom: 0.75rem; }

            /* --- Show mobile toggle --- */
            .mobile-sidebar-toggle { display: flex; align-items: center; justify-content: center; }

            /* --- Main Content --- */
            .main-content {
                padding: 1rem;
                min-height: 100vh;
            }

            .section-header { margin-bottom: 1.25rem; flex-wrap: wrap; gap: 0.5rem; }
            .section-header h2 { font-size: 1.1rem; }
            .section-badge { font-size: 0.75rem; padding: 0.35rem 0.75rem; }

            /* --- Section Directions --- */
            .section-directions { margin-bottom: 1rem; }
            .section-directions-header { padding: 0.7rem 1rem; }
            .section-directions-header .directions-title { font-size: 0.78rem; }
            .section-directions-body { padding: 1rem; font-size: 0.82rem; }

            /* --- Audio Player --- */
            .audio-player-container {
                padding: 1rem;
                border-radius: 14px;
                margin-bottom: 1.25rem;
            }
            .audio-info { font-size: 0.85rem; }

            /* --- Passage Container --- */
            .passage-container {
                padding: 1.25rem;
                border-radius: 14px;
                margin-bottom: 1.25rem;
                max-height: 300px;
                font-size: 0.95rem;
                line-height: 1.7;
                -webkit-overflow-scrolling: touch;
            }

            /* --- Question Card --- */
            .question-card {
                padding: 1.25rem;
                border-radius: 16px;
            }
            .question-text {
                font-size: 1.05rem;
                margin-bottom: 1.25rem;
                line-height: 1.55;
            }

            /* --- Options --- */
            .options-list { gap: 0.65rem; }
            .option-item {
                padding: 0.9rem 1rem;
                border-radius: 10px;
                border-width: 1.5px;
                min-height: 48px;
            }
            .option-item:hover { transform: none; } /* disable hover shift on touch */
            .option-marker {
                width: 26px;
                height: 26px;
                margin-right: 0.85rem;
                font-size: 0.8rem;
            }
            .option-item span { font-size: 0.92rem; }

            /* --- Actions --- */
            .actions {
                margin-top: 1.5rem;
                gap: 0.75rem;
            }
            .btn-prev {
                padding: 0.65rem 1rem;
                font-size: 0.85rem;
                border-radius: 10px;
            }
            .btn-next {
                padding: 0.75rem 1.5rem;
                font-size: 0.95rem;
                border-radius: 10px;
                flex: 1;
                text-align: center;
            }
        }

        /* Extra small mobile */
        @media (max-width: 380px) {
            .question-text { font-size: 0.95rem; }
            .option-item { padding: 0.8rem 0.85rem; }
            .question-grid { grid-template-columns: repeat(5, 1fr); }
            .mobile-timer-bar .mtb-time { font-size: 1.1rem; }
        }
    </style>
</head>

<body>

    <?php
    // Section tabs configuration
    $all_sections = ['listening', 'reading', 'writing', 'speaking'];
    $section_icons = [
        'listening' => 'fas fa-headphones',
        'reading' => 'fas fa-book-open',
        'writing' => 'fas fa-pen-nib',
        'speaking' => 'fas fa-microphone'
    ];
    $section_labels = [
        'listening' => 'Listening',
        'reading' => 'Reading',
        'writing' => 'Writing',
        'speaking' => 'Speaking'
    ];
    $current_section_index = array_search($section, $all_sections);
    ?>

    <!-- Section Tabs Bar -->
    <div class="section-tabs-bar">
        <?php foreach ($all_sections as $idx => $sec): 
            $tab_class = '';
            if ($sec === $section) {
                $tab_class = 'active';
            } elseif ($test_type === 'exam' && $idx < $current_section_index) {
                $tab_class = 'completed';
            } elseif ($test_type === 'trial' && $sec !== $section) {
                $tab_class = 'locked';
            } elseif ($test_type === 'exam' && $idx > $current_section_index) {
                $tab_class = 'locked';
            }
        ?>
            <span class="section-tab <?php echo $tab_class; ?>">
                <i class="<?php echo $section_icons[$sec]; ?>"></i>
                <?php echo $section_labels[$sec]; ?>
            </span>
        <?php endforeach; ?>
        <div class="section-tab-right">
            <span class="badge-mode"><?php echo ucfirst($test_type); ?> Mode</span>
        </div>
    </div>

    <!-- Mobile Timer Bar (visible only on mobile) -->
    <div class="mobile-timer-bar" id="mobileTimerBar">
        <div>
            <div class="mtb-section"><?php echo $section_titles[$section]; ?></div>
            <div class="mtb-progress">Q<?php echo $question_num; ?>/<?php echo $total_questions; ?> · <?php echo ucfirst($test_type); ?></div>
        </div>
        <div class="mtb-time" id="mobileTimerDisplay"><?php echo gmdate('i:s', $remaining_time); ?></div>
    </div>

    <!-- Test Layout Wrapper -->
    <div class="test-layout">

    <!-- Sidebar -->
    <aside class="sidebar" id="testSidebar">
        <!-- Timer -->
        <div class="timer-card" id="timerCard">
            <div class="timer-label">Time Remaining</div>
            <div class="timer-display" id="timerDisplay" style="margin-bottom: 12px;">
                <?php echo gmdate('i:s', $remaining_time); ?>
            </div>
            <a href="index.php" class="btn btn-sm btn-outline-light w-100 mt-3" style="border-radius:8px; background: rgba(255,255,255,0.1); color: white; border: none; text-align: center; text-decoration: none; padding: 0.5rem;font-size: 12px;font-weight: 500;">
                <i class="fas fa-compress-alt me-1"></i> Minimize Test
            </a>
        </div>

        <!-- Question Map -->
        <div class="map-header">
            <span>Question Map</span>
            <span class="badge bg-light text-dark"
                style="font-size: 0.7rem; padding: 4px 8px;"><?php echo count(array_filter($progress_map)); ?> /
                <?php echo $total_questions; ?></span>
        </div>

        <div class="question-grid">
            <?php 
            // Calculate highest answered question for sequential navigation
            $highest_answered = 0;
            foreach ($progress_map as $num => $answered) {
                if ($answered) $highest_answered = $num;
            }
            // User can only access questions up to (highest_answered + 1)
            $max_accessible = max($highest_answered + 1, 1);
            for ($i = 1; $i <= $total_questions; $i++):

                
                $status_class = '';
                $is_disabled = false;
                
                if ($i == $question_num) {
                    $status_class = 'active';
                } elseif (isset($progress_map[$i]) && $progress_map[$i]) {
                    $status_class = 'answered';
                } elseif ($i > $max_accessible) {
                    // This question is ahead and not yet accessible
                    $status_class = 'disabled';
                    $is_disabled = true;
                }
                
                $link = $is_disabled ? 'javascript:void(0)' : "test.php?section=$section&q=$i&type=$test_type$pkg_url";
            ?>
                <a href="<?php echo $link; ?>" 
                   class="q-node <?php echo $status_class; ?>"
                   <?php if($is_disabled): ?>onclick="return false;" title="Selesaikan soal sebelumnya terlebih dahulu"<?php endif; ?>>
                    <?php echo $i; ?>
                </a>
            <?php endfor; ?>
        </div>


        <!-- Skip Section Button Removed -->


        <!-- Mobile Bottom Sheet Panel (hidden on desktop, shown on mobile via CSS) -->
        <div class="mobile-sheet-panel" style="display:none;">
            <div class="mobile-sheet-handle" style="display:none;"><span></span></div>
            <div class="mobile-sheet-header" style="display:none;">
                <div class="sheet-title"><i class="fas fa-th-large"></i> Question Map</div>
                <button class="sheet-close" onclick="toggleMobileSidebar()" aria-label="Close"><i class="fas fa-times"></i></button>
            </div>
            <div class="mobile-sheet-legend" style="display:none;">
                <div class="legend-item"><span class="legend-dot current"></span> Current</div>
                <div class="legend-item"><span class="legend-dot answered"></span> Answered</div>
                <div class="legend-item"><span class="legend-dot unanswered"></span> Unanswered</div>
                <div class="legend-item"><span class="legend-dot locked"></span> Locked</div>
            </div>
            <div class="mobile-sheet-body" style="display:none;">
                <!-- Timer (compact) -->
                <div class="timer-card" id="timerCardMobile">
                    <div class="timer-label">Time Remaining</div>
                    <div class="timer-display" id="timerDisplayMobile">
                        <?php echo gmdate('i:s', $remaining_time); ?>
                    </div>
                    <a href="index.php" style="border-radius:8px; background: rgba(255,255,255,0.15); color: white; border: none; text-align: center; text-decoration: none; padding: 0.4rem; display: block; margin-top: 0.5rem;">
                        <i class="fas fa-compress-alt me-1"></i> Minimize Test
                    </a>
                </div>

                <!-- Question Map -->
                <div class="map-header">
                    <span>Progress</span>
                    <span class="badge bg-light text-dark" style="font-size: 0.7rem; padding: 4px 8px;">
                        <?php echo count(array_filter($progress_map)); ?> / <?php echo $total_questions; ?>
                    </span>
                </div>
                <div class="question-grid">
                    <?php
                    for ($mi = 1; $mi <= $total_questions; $mi++):

                        $m_status = '';
                        $m_disabled = false;
                        if ($mi == $question_num) {
                            $m_status = 'active';
                        } elseif (isset($progress_map[$mi]) && $progress_map[$mi]) {
                            $m_status = 'answered';
                        } elseif ($mi > $max_accessible) {
                            $m_status = 'disabled';
                            $m_disabled = true;
                        }
                        $m_link = $m_disabled ? 'javascript:void(0)' : "test.php?section=$section&q=$mi&type=$test_type$pkg_url";
                    ?>
                        <a href="<?php echo $m_link; ?>"
                           class="q-node <?php echo $m_status; ?>"
                           <?php if($m_disabled): ?>onclick="return false;" title="Selesaikan soal sebelumnya"<?php endif; ?>>
                            <?php echo $mi; ?>
                        </a>
                    <?php endfor; ?>
                </div>
            </div>
        </div>

    </aside>

    <!-- Mobile Floating Toggle Button -->
    <button class="mobile-sidebar-toggle" id="mobileSidebarToggle" onclick="toggleMobileSidebar()" aria-label="Toggle Question Map">
        <i class="fas fa-th" id="mobileSidebarIcon"></i>
        <span class="toggle-badge"><?php echo $question_num; ?></span>
    </button>

    <!-- Main Content -->
    <main class="main-content">
        <div class="container" style="max-width: 900px;">

            <div class="section-header">
                <div>
                    <h2 class="h4 mb-1">
                        <?php echo $section_titles[$section]; ?>
                    </h2>
                    <span class="text-muted">
                        <?php 
                        if ($section == 'listening') {
                            echo 'Audio Tracks';
                        } elseif ($section == 'reading') {
                            echo 'Passages';
                        } elseif ($section == 'writing') {
                            echo 'Tasks';
                        } elseif ($section == 'speaking') {
                            echo 'Parts';
                        }
                        ?></span>
                </div>
                <span class="section-badge">
                    <i class="fas fa-layer-group me-1"></i>
                    <?php echo ucfirst($test_type); ?> Mode
                </span>
            </div>

            <?php
            // Section Directions — IELTS Academic style
            $directions_collapsed = ($question_num > 1) ? 'collapsed' : '';
            ?>
            <div class="section-directions <?php echo $directions_collapsed; ?>" id="sectionDirections">
                <div class="section-directions-header" onclick="toggleDirections()">
                    <span class="directions-title">
                        <i class="fas fa-book-open"></i> Directions
                    </span>
                    <i class="fas fa-chevron-down toggle-icon"></i>
                </div>
                <div class="section-directions-body">
                    <?php if ($section == 'listening'): ?>
                        In this section you will hear a number of different recordings and you will have to answer questions on what you hear. Read the questions completely before listening to the audio.
                    <?php elseif ($section == 'reading'): ?>
                        In this section you will read several passages. Each passage is followed by a number of questions. Choose the one best answer based on what is stated or implied in the passage.
                    <?php elseif ($section == 'writing'): ?>
                        You should spend about 20 minutes on Task 1 and about 40 minutes on Task 2. Pay attention to the minimum word count required for each task. Write your answer in full sentences.
                    <?php elseif ($section == 'speaking'): ?>
                        For this practice module, please type your spoken response. In the actual test, this section will be an interview with an examiner lasting between 11 to 14 minutes.
                    <?php endif; ?>
                </div>
            </div>

            <form method="POST" id="questionForm">
                <input type="hidden" name="question_id" value="<?php echo isset($question['id_soal']) ? $question['id_soal'] : $question['id']; ?>">
                <input type="hidden" name="section" value="<?php echo $section; ?>">

                <!-- Listening Section: Audio Player -->
                <?php if ($section == 'listening' && $audio): ?>
                    <div class="audio-player-container">
                        <div class="d-flex justify-content-between align-items-start">
                            <div class="audio-info">
                                <span class="p-2 bg-blue-50 text-blue-600 rounded-lg">
                                    <i class="fas fa-volume-up"></i>
                                </span>
                                <div>
                                    <div class="text-sm text-gray-900"><?php echo htmlspecialchars($audio['title'] ?? $audio['audio_file'] ?? 'Audio Segment'); ?></div>
                                </div>
                            </div>
                        </div>

                        <?php 
                        $audio_src = $audio['audio_url'] ?? $audio['audio_file'] ?? '';
                        if (!empty($audio_src)): 
                            // Check if it's a full URL or local file
                            $audio_path = (strpos($audio_src, 'http') === 0) ? $audio_src : '../uploads/audio/' . $audio_src;
                        ?>
                            <audio controls preload="metadata" class="w-100" style="width: 100%; border-radius: 8px;">
                                <source src="<?php echo htmlspecialchars($audio_path); ?>" type="audio/mpeg">
                                Your browser does not support the audio element.
                            </audio>
                        <?php endif; ?>

                        <?php if ($is_new_audio): ?>
                            <div class="alert alert-info py-2 px-3 mb-0 fs-6 border-0 bg-blue-50 text-blue-700">
                                <i class="fas fa-info-circle me-2"></i> Listen carefully.
                            </div>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>

                <div class="row">
                    <!-- Reading Section: Passage (Left Panel) -->
                    <?php if ($section == 'reading' && $passage): ?>
                    <div class="col-md-6 mb-4">
                        <div class="passage-container sticky-top" style="top: 2rem; max-height: calc(100vh - 4rem); overflow-y: auto;">
                            <h5 class="mb-3 font-bold text-gray-800"><?php echo htmlspecialchars($passage['title'] ?? $passage['judul'] ?? 'Reading Passage'); ?></h5>
                            <div class="text-gray-700">
                                <?php echo nl2br(htmlspecialchars($passage['content'] ?? $passage['isi_teks'] ?? '')); ?>
                            </div>
                        </div>
                    </div>
                    <?php endif; ?>

                    <!-- Question Card (Right Panel for Reading, Full for others) -->
                    <div class="<?php echo ($section == 'reading' && $passage) ? 'col-md-6' : 'col-12'; ?>">
                        <div class="question-card">
                            <div class="mb-2 text-primary font-weight-bold text-uppercase" style="font-size: 0.8rem; letter-spacing: 1px;">
                                <?php 
                                    if ($section == 'writing') {
                                        echo "Task " . ($question['task_number'] ?? 1);
                                    } elseif ($section == 'speaking') {
                                        echo "Part " . ($question['part_number'] ?? 1);
                                    } else {
                                        echo "Question " . $question_num;
                                    }
                                ?>
                            </div>

                            <!-- Question Prompts -->
                            <?php if ($section == 'writing'): ?>
                                <p class="question-text" style="font-size: 1.1rem; border-left: 4px solid var(--primary); padding-left: 1rem; background: #f8fafc; padding: 1.5rem; border-radius: 8px;">
                                    <?php echo nl2br(htmlspecialchars($question['prompt_text'])); ?>
                                </p>
                                <div class="alert alert-warning py-2 mb-4" style="font-size: 0.85rem;">
                                    <i class="fas fa-pen-nib me-1"></i> You must write at least <strong><?php echo $question['min_words']; ?> words</strong>.
                                </div>
                            <?php elseif ($section == 'speaking'): ?>
                                <div class="alert alert-info py-3 mb-4">
                                    <h6 class="font-bold"><i class="fas fa-microphone me-2"></i> Topic: <?php echo htmlspecialchars($question['topic']); ?></h6>
                                    <p class="mb-0 mt-2"><?php echo nl2br(htmlspecialchars($question['prompt_text'])); ?></p>
                                </div>
                                
                                <?php if (!empty($question['cue_card_points']) && $question['cue_card_points'] !== 'null'): ?>
                                    <div class="cue-card p-4 border rounded mb-4 bg-white" style="box-shadow: 0 4px 6px -1px rgba(0,0,0,0.05);">
                                        <strong>You should say:</strong>
                                        <ul class="mt-2 text-muted">
                                        <?php 
                                            $pts = json_decode($question['cue_card_points'], true);
                                            if ($pts) {
                                                foreach($pts as $p) { echo "<li>".htmlspecialchars($p)."</li>"; }
                                            }
                                        ?>
                                        </ul>
                                    </div>
                                <?php endif; ?>
                                
                                <?php if (!empty($question['follow_up_questions']) && $question['follow_up_questions'] !== 'null'): ?>
                                    <div class="follow-up mt-3 mb-4">
                                        <details class="p-3 border rounded bg-light">
                                            <summary class="font-weight-bold cursor-pointer text-primary">View Follow-Up Questions</summary>
                                            <ul class="mt-2 mb-0">
                                            <?php 
                                                $follow = json_decode($question['follow_up_questions'], true);
                                                if ($follow) {
                                                    foreach($follow as $f) { echo "<li class='text-muted'>".htmlspecialchars($f)."</li>"; }
                                                }
                                            ?>
                                            </ul>
                                        </details>
                                    </div>
                                <?php endif; ?>
                            <?php else: ?>
                                <p class="question-text">
                                    <?php echo html_entity_decode($question['question_text'] ?? $question['pertanyaan'] ?? ''); ?>
                                </p>
                            <?php endif; ?>

                            <!-- Answer Options / Input forms -->
                            <?php if ($section == 'writing' || $section == 'speaking'): ?>
                                <div class="form-group mt-4">
                                    <?php if ($section == 'speaking'): ?>
                                        <label class="text-muted small mb-2"><i class="fas fa-info-circle me-1"></i> Speaking Simulator: For this practice, please type your spoken response.</label>
                                    <?php endif; ?>
                                    <textarea name="answer" id="essayAnswer" class="form-control p-3 border-2" rows="12" placeholder="Type your answer here..." style="font-size: 1rem; border-color: #cbd5e1; box-shadow: none; border-radius: 12px; transition: border-color 0.3s;" oninput="updateWordCount()"><?php echo htmlspecialchars($user_answer); ?></textarea>
                                    <div class="d-flex justify-content-between mt-2 text-muted" style="font-size: 0.85rem;">
                                        <span id="wordCount">Word count: 0</span>
                                        <?php if ($section == 'writing'): ?>
                                            <span id="wordTarget">Target: <?php echo $question['min_words']; ?> words</span>
                                        <?php endif; ?>
                                    </div>
                                </div>

                                <!-- Inline Script for word count -->
                                <script>
                                function updateWordCount() {
                                    const text = document.getElementById('essayAnswer').value.trim();
                                    const words = text ? text.split(/\s+/).length : 0;
                                    document.getElementById('wordCount').textContent = `Word count: ${words}`;
                                    
                                    const nextBtn = document.getElementById('nextBtn');
                                    if (nextBtn) {
                                        if (text.length > 5) {
                                            nextBtn.removeAttribute('disabled');
                                            nextBtn.style.opacity = '1';
                                            nextBtn.style.cursor = 'pointer';
                                        } else {
                                            nextBtn.setAttribute('disabled', 'disabled');
                                            nextBtn.style.opacity = '0.5';
                                            nextBtn.style.cursor = 'not-allowed';
                                        }
                                    }
                                }
                                // Init word count
                                document.addEventListener('DOMContentLoaded', updateWordCount);
                                </script>

                            <?php else: // Listening & Reading (Multiple Choice) ?>
                                <div class="options-list">
                                    <?php foreach (['A', 'B', 'C', 'D'] as $opt):
                                        // Support both IELTS (option_a) and legacy (opsi_a) column names
                                        $opt_val = $question['option_' . strtolower($opt)] ?? $question['opsi_' . strtolower($opt)] ?? null;
                                        if (!$opt_val) continue; // Some may have 3 options
                                        $is_selected = ($user_answer == $opt);
                                        ?>
                                        <div class="option-item <?php echo $is_selected ? 'selected' : ''; ?>"
                                            onclick="selectOption('<?php echo $opt; ?>')">
                                            <div class="option-marker">(<?php echo $opt; ?>)</div>
                                            <span class="flex-grow-1"><?php echo htmlspecialchars($opt_val); ?></span>
                                            <input type="radio" name="answer" value="<?php echo $opt; ?>" style="position: absolute; opacity: 0; pointer-events: none;" <?php echo $is_selected ? 'checked' : ''; ?>>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            <?php endif; ?>

                            <!-- Flow Buttons -->
                            <div class="actions">
                                <a href="<?php echo $question_num > 1 ? "test.php?section=$section&q=" . ($question_num - 1) . "&type=$test_type$pkg_url" : '#'; ?>"
                                    class="btn btn-primary-outline btn-prev <?php echo $question_num == 1 ? 'disabled' : ''; ?>"
                                    <?php echo $question_num == 1 ? 'style="opacity:0.5; pointer-events:none;"' : ''; ?>>
                                    <i class="fas fa-arrow-left me-2"></i> Previous
                                </a>

                                <?php
                                    $is_answered_text = ($section == 'writing' || $section == 'speaking') ? strlen(trim($user_answer)) > 5 : !empty($user_answer);
                                    $btn_disabled_attr = $is_answered_text ? '' : 'disabled="disabled"';
                                    $btn_opacity = $is_answered_text ? '1' : '0.5';
                                    $btn_cursor = $is_answered_text ? 'pointer' : 'not-allowed';
                                ?>
                                <button type="submit" id="nextBtn" class="btn btn-primary btn-next shadow-lg" style="color: white; opacity: <?php echo $btn_opacity; ?>; cursor: <?php echo $btn_cursor; ?>;" <?php echo $btn_disabled_attr; ?>>
                                    <?php if ($question_num == $total_questions): ?>
                                        Finish Section <i class="fas fa-check-circle ms-2"></i>
                                    <?php else: ?>
                                        Next <?php echo ($section=='writing' || $section=='speaking') ? 'Task' : 'Question'; ?> <i class="fas fa-arrow-right ms-2"></i>
                                    <?php endif; ?>
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
            </form>
        </div>
    </main>

    </div><!-- /.test-layout -->

    <script>
        // Timer Logic
        let remainingTime = <?php echo $remaining_time; ?>;
        const timerDisplay = document.getElementById('timerDisplay');
        const timerCard = document.getElementById('timerCard');

        function updateTimer() {
            if (remainingTime <= 0) {
                clearInterval(timerInterval);
                timerDisplay.textContent = "00:00";
                alert("Time is up! Submitting your answers.");
                document.getElementById('questionForm').submit();
                return;
            }

            const minutes = Math.floor(remainingTime / 60);
            const seconds = remainingTime % 60;
            const formatted =
                minutes.toString().padStart(2, '0') + ':' +
                seconds.toString().padStart(2, '0');

            timerDisplay.textContent = formatted;

            // Visual warnings
            if (remainingTime < 300) { // 5 mins
                timerCard.style.background = "linear-gradient(135deg, #ef4444, #dc2626)";
            } else if (remainingTime < 600) { // 10 mins
                timerCard.style.background = "linear-gradient(135deg, #f59e0b, #d97706)";
            }

            remainingTime--;
        }

        const timerInterval = setInterval(updateTimer, 1000);
        updateTimer(); // Init

        // Directions toggle
        function toggleDirections() {
            const box = document.getElementById('sectionDirections');
            if (box) box.classList.toggle('collapsed');
        }

        let violationCount = 0;
        let lastViolationAt = 0;
        const MAX_VIOLATIONS = 5;

        function reportViolation(type) {
            const now = Date.now();
            if (now - lastViolationAt < 5000) {
                return;
            }
            lastViolationAt = now;
            const section = document.querySelector('input[name="section"]').value;
            fetch('save_answer.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                },
                body: `action=log_violation&type=${encodeURIComponent(type)}&section=${encodeURIComponent(section)}`
            })
            .then(response => response.json())
            .then(data => {
                if (data.success && typeof data.violation_count !== 'undefined') {
                    violationCount = data.violation_count;
                    if (violationCount >= 1 && violationCount < MAX_VIOLATIONS) {
                        alert(`PERINGATAN KECURANGAN (${violationCount}/${MAX_VIOLATIONS})\n\nAnda terdeteksi meninggalkan halaman ujian, berpindah tab, atau melakukan klik kanan. Jika mencapai ${MAX_VIOLATIONS} kali, ujian akan dihentikan otomatis!`);
                    } else if (violationCount >= MAX_VIOLATIONS) {
                        alert(`PELANGGARAN MAKSIMAL (${MAX_VIOLATIONS}/${MAX_VIOLATIONS})\n\nAnda telah melanggar aturan ujian sebanyak ${MAX_VIOLATIONS} kali. Ujian Anda ditarik secara paksa dan diakhiri sekarang juga.`);
                        document.getElementById('questionForm').submit();
                    }
                }
            })
            .catch(() => {});
        }

        document.addEventListener('visibilitychange', () => {
            if (document.visibilityState === 'hidden') {
                reportViolation('tab_hidden');
            }
        });

        // window.blur removed — it fires too aggressively on mobile
        // (notifications, system dialogs, URL bar tap) causing false positives.
        // visibilitychange alone is sufficient to detect genuine tab-switches.

        document.addEventListener('copy', (e) => {
            e.preventDefault();
            reportViolation('copy');
        });

        document.addEventListener('cut', (e) => {
            e.preventDefault();
            reportViolation('cut');
        });

        document.addEventListener('paste', (e) => {
            e.preventDefault();
            reportViolation('paste');
        });

        document.addEventListener('contextmenu', (e) => {
            e.preventDefault();
            // We just prevent right-click without aggressively reporting it as a violation
        });

        // Option Selection with Auto-Save
        function selectOption(val) {
            // Remove selected class
            document.querySelectorAll('.option-item').forEach(el => el.classList.remove('selected'));
            // Add to clicked
            const clicked = document.querySelector(`.option-item input[value="${val}"]`).closest('.option-item');
            clicked.classList.add('selected');
            // Check radio
            document.querySelector(`input[value="${val}"]`).checked = true;
            
            // Enable next button
            const nextBtn = document.getElementById('nextBtn');
            if (nextBtn) {
                nextBtn.removeAttribute('disabled');
                nextBtn.style.opacity = '1';
                nextBtn.style.cursor = 'pointer';
            }
            
            // Auto-save answer via AJAX
            const questionId = document.querySelector('input[name="question_id"]').value;
            const section = document.querySelector('input[name="section"]').value;
            
            fetch('save_answer.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                },
                body: `question_id=${questionId}&answer=${val}&section=${section}`
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    console.log('Answer saved successfully');
                }
            })
            .catch(error => {
                console.error('Error saving answer:', error);
            });
        }
        
        document.getElementById('questionForm').addEventListener('submit', function(e) {
            const selected = document.querySelector('input[name="answer"]:checked');
            if (!selected) {
                e.preventDefault();
                alert('Silakan pilih jawaban Anda sebelum melanjutkan ke soal berikutnya.');
            }
        });

        // Prevent browser back button
        history.pushState(null, null, location.href);
        window.onpopstate = function () {
            history.go(1);
        };

        // ===== MOBILE SIDEBAR TOGGLE =====
        function toggleMobileSidebar() {
            const sidebar = document.getElementById('testSidebar');
            const icon = document.getElementById('mobileSidebarIcon');
            sidebar.classList.toggle('mobile-open');
            if (sidebar.classList.contains('mobile-open')) {
                icon.className = 'fas fa-times';
            } else {
                icon.className = 'fas fa-th';
            }
        }
        // Close sidebar on backdrop click (the sidebar itself is the backdrop on mobile)
        document.getElementById('testSidebar').addEventListener('click', function(e) {
            if (e.target === this) {
                toggleMobileSidebar();
            }
        });

        // ===== SYNC MOBILE TIMER =====
        const mobileTimerDisplay = document.getElementById('mobileTimerDisplay');
        const mobileTimerBar = document.getElementById('mobileTimerBar');
        const sheetTimerDisplay = document.getElementById('timerDisplayMobile');
        const sheetTimerCard = document.getElementById('timerCardMobile');
        // Sync all mobile timers with the main timer every second
        const _timerObserver = setInterval(() => {
            if (timerDisplay) {
                const txt = timerDisplay.textContent;
                if (mobileTimerDisplay) mobileTimerDisplay.textContent = txt;
                if (sheetTimerDisplay) sheetTimerDisplay.textContent = txt;
                // Color warnings
                if (remainingTime < 300) {
                    const warn = 'linear-gradient(135deg, #ef4444, #dc2626)';
                    if (mobileTimerBar) mobileTimerBar.style.background = warn;
                    if (sheetTimerCard) sheetTimerCard.style.background = warn;
                } else if (remainingTime < 600) {
                    const warn = 'linear-gradient(135deg, #f59e0b, #d97706)';
                    if (mobileTimerBar) mobileTimerBar.style.background = warn;
                    if (sheetTimerCard) sheetTimerCard.style.background = warn;
                }
            }
        }, 1000);
    </script>
</body>

</html>
