<?php
session_start();
if (isset($_SESSION['LAST_ACTIVITY']) && (time() - $_SESSION['LAST_ACTIVITY'] > 1800)) {
    session_regenerate_id(true);
}
$_SESSION['LAST_ACTIVITY'] = time();

require_once '../includes/config.php';
require_once '../includes/settings.php';
require_once '../includes/test_helper.php';

if (!isset($_SESSION['user_id']) || !isset($_SESSION['role']) || $_SESSION['role'] !== 'student') {
    header("Location: ../login.php");
    exit();
}

$website_title = getWebsiteTitle();
$full_name = $_SESSION['full_name'] ?? 'Student';

$test_type = $_GET['type'] ?? 'exam';
$test_session = $_GET['session'] ?? $_SESSION['test_session'] ?? null;

$listening_band = 0; $reading_band = 0; $writing_band = 0; $speaking_band = 0; $overall_band = 0;
$existing_results = null;

function getExistingTestResults($test_session) {
    global $conn;
    try {
        $stmt = $conn->prepare("SELECT * FROM test_results WHERE test_session = ? AND id_user = ? LIMIT 1");
        $stmt->bind_param("si", $test_session, $_SESSION['user_id']);
        $stmt->execute();
        return $stmt->get_result()->fetch_assoc();
    } catch (Exception $e) { return null; }
}

// If no session in URL/PHP session, fall back to the user's latest result
if (!$test_session) {
    try {
        $latest_stmt = $conn->prepare("SELECT test_session FROM test_results WHERE id_user = ? ORDER BY completed_at DESC LIMIT 1");
        $latest_stmt->bind_param("i", $_SESSION['user_id']);
        $latest_stmt->execute();
        $latest_row = $latest_stmt->get_result()->fetch_assoc();
        $latest_stmt->close();
        if (!empty($latest_row['test_session'])) {
            $test_session = $latest_row['test_session'];
        }
    } catch (Exception $e) {}
}

if ($test_session) {
    $existing_results = getExistingTestResults($test_session);

    // If no result yet, compute & save it when the session is completed
    if (!$existing_results) {
        $sess_row = getTestSessionRow($test_session, $_SESSION['user_id']);
        if ($sess_row && ($sess_row['status'] ?? '') === 'completed') {
            $trial_section = ($test_type === 'trial') ? ($_GET['section'] ?? null) : null;
            $existing_results = finalizeIeltsTestResult($_SESSION['user_id'], $test_session, $sess_row['test_type'] ?? $test_type, $trial_section);
        }
    }

    if ($existing_results) {
        $listening_band = $existing_results['listening_band'] ?? null;
        if ($listening_band === null) {
            $ls = (float)($existing_results['listening_score'] ?? 0);
            $listening_band = ($ls >= 0 && $ls <= 9) ? $ls : calculateListeningBand($ls);
        }
        $reading_band = $existing_results['reading_band'] ?? null;
        if ($reading_band === null) {
            $rs = (float)($existing_results['reading_score'] ?? 0);
            $reading_band = ($rs >= 0 && $rs <= 9) ? $rs : calculateReadingBand($rs);
        }
        $writing_band = $existing_results['writing_band'] ?? 0;
        $speaking_band = $existing_results['speaking_band'] ?? 0;
        $overall_band = $existing_results['overall_band'] ?? roundToHalfBand(($listening_band + $reading_band + $writing_band + $speaking_band) / 4);
    }
    if (isset($_SESSION['test_session']) && $_SESSION['test_session'] === $test_session) {
        unset($_SESSION['test_session'], $_SESSION['test_start_time'], $_SESSION['test_type'], $_SESSION['current_section'], $_SESSION['section_start_time']);
    }
}

$has_result = !empty($existing_results);
$level_info = getScoreLevel($overall_band);
$cefr = $level_info[1];
$level_desc = $level_info[0];
$band_color_hex = getBandColor($overall_band);
$result_date = date('F j, Y');
if ($has_result && !empty($existing_results['completed_at'])) {
    $result_date = date('F j, Y', strtotime($existing_results['completed_at']));
}

$page_title = 'Test Results';
$active_page = 'history';
$hide_sidebar = true;
$page_css = '
    .container-result { max-width: 900px; margin: 0 auto; padding: 2rem 1.5rem; }
    .header { text-align: center; margin-bottom: 2rem; }
    .result-card { background: #fff; border-radius: var(--radius-2xl); box-shadow: var(--shadow-lg); border: 1px solid var(--border-color); overflow: hidden; margin-bottom: 2rem; }
    .score-top { background: linear-gradient(135deg, var(--iot-navy), var(--iot-teal)); color: white; padding: 3rem 2rem; text-align: center; position: relative; }
    .score-top::before { content:""; position:absolute; top:0; left:0; right:0; bottom:0; background:radial-gradient(circle at top right, rgba(47,185,195,0.3) 0%, transparent 60%); opacity:0.5; }
    .big-score-container { position: relative; z-index: 1; display: inline-flex; flex-direction: column; align-items: center; justify-content: center; width: 180px; height: 180px; border-radius: 50%; border: 8px solid rgba(255,255,255,0.15); background: rgba(255,255,255,0.05); margin-bottom: 1.5rem; }
    .big-score { font-size: 4.5rem; font-weight: 900; line-height: 1; font-family: var(--font-display); }
    .result-badge { background: rgba(255,255,255,0.15); backdrop-filter: blur(8px); padding: 0.5rem 1.25rem; border-radius: 99px; font-size: 0.95rem; font-weight: 600; display: inline-flex; align-items: center; gap: 0.5rem; position: relative; z-index: 1; }
    .score-bottom { padding: 2.5rem; display: grid; grid-template-columns: repeat(4, 1fr); gap: 1.5rem; border-bottom: 1px solid var(--border-light); }
    .section-score-box { text-align: center; padding: 1.25rem 1rem; background: var(--gray-50); border: 1px solid var(--border-color); border-radius: var(--radius-lg); transition: transform 0.2s; }
    .section-score-box:hover { transform: translateY(-3px); box-shadow: var(--shadow-sm); }
    .section-score-box i { font-size: 1.5rem; margin-bottom: 0.75rem; }
    .section-score-box.listening i { color: var(--section-listening); }
    .section-score-box.reading i { color: var(--section-reading); }
    .section-score-box.writing i { color: var(--section-writing); }
    .section-score-box.speaking i { color: var(--section-speaking); }
    .section-title { font-size: 0.8rem; font-weight: 700; color: var(--gray-500); text-transform: uppercase; letter-spacing: 0.05em; margin-bottom: 0.25rem; }
    .section-band { font-size: 1.8rem; font-weight: 800; font-family: var(--font-display); color: var(--gray-900); }
    .action-row { display: flex; gap: 1rem; padding: 1.5rem 2.5rem; background: #fff; }
    .btn-custom { flex: 1; padding: 0.85rem; border-radius: var(--radius-md); font-weight: 600; text-align: center; text-decoration: none; transition: all 0.2s; display: flex; align-items: center; justify-content: center; gap: 0.5rem; }
    .btn-dash { background: var(--gray-100); color: var(--gray-700); border: 1px solid var(--gray-200); }
    .btn-dash:hover { background: var(--gray-200); color: var(--gray-800); }
    .btn-teal { background: var(--iot-teal); color: #fff; border: 1px solid var(--iot-teal); }
    .btn-teal:hover { background: var(--iot-teal-hover,#27A2AC); color: #fff; }
    .btn-navy { background: var(--iot-navy); color: #fff; border: 1px solid var(--iot-navy); }
    .btn-navy:hover { background: var(--ielts-navy-light,#2D5F8A); color: #fff; }
    @media (max-width: 768px) { .score-bottom { grid-template-columns: 1fr 1fr; gap: 1rem; } .action-row { flex-direction: column; padding: 1.5rem; } }
';
include '../includes/user_header.php';
?>

<div class="container-result">
    <div class="header">
        <h1 class="h3 fw-bold mb-2"><?php echo $test_type == 'trial' ? 'Practice Test Results' : 'Mock Test Results'; ?></h1>
        <p class="text-muted" style="font-size: 0.9rem;">Session ID: #<?php echo htmlspecialchars(substr($test_session ?? '', -6)); ?> • <?php echo htmlspecialchars($result_date); ?></p>
    </div>

    <?php if ($has_result): ?>
    <div class="result-card">
        <div class="score-top">
            <h5 style="color:rgba(255,255,255,0.8);font-size:0.95rem;font-weight:600;margin-bottom:1.5rem;text-transform:uppercase;letter-spacing:1px;position:relative;z-index:1;">Overall Band Score</h5>
            <div class="big-score-container"><div class="big-score"><?php echo number_format($overall_band, 1); ?></div></div>
            <div><div class="result-badge"><i class="fas fa-certificate"></i> <?php echo htmlspecialchars($level_desc); ?> (CEFR <?php echo htmlspecialchars($cefr); ?>)</div></div>
        </div>
        <div class="score-bottom">
            <div class="section-score-box listening"><i class="fas fa-headphones"></i><div class="section-title">Listening</div><div class="section-band"><?php echo number_format($listening_band, 1); ?></div></div>
            <div class="section-score-box reading"><i class="fas fa-book-open"></i><div class="section-title">Reading</div><div class="section-band"><?php echo number_format($reading_band, 1); ?></div></div>
            <div class="section-score-box writing"><i class="fas fa-pen-nib"></i><div class="section-title">Writing</div><div class="section-band"><?php echo number_format($writing_band, 1); ?></div></div>
            <div class="section-score-box speaking"><i class="fas fa-microphone"></i><div class="section-title">Speaking</div><div class="section-band"><?php echo number_format($speaking_band, 1); ?></div></div>
        </div>
        <div class="action-row">
            <a href="index.php" class="btn-custom btn-dash"><i class="fas fa-arrow-left"></i> Back to Dashboard</a>
            <a href="review.php?session=<?php echo urlencode($test_session); ?>" class="btn-custom btn-navy"><i class="fas fa-clipboard-check"></i> Review Answers</a>
            <a href="#" onclick="openStartModal('listening')" class="btn-custom btn-teal"><i class="fas fa-redo-alt"></i> Take Another Test</a>
        </div>
    </div>
    <?php else: ?>
    <div class="result-card">
        <div style="padding: 3rem 2rem; text-align: center;">
            <i class="fas fa-hourglass-half mb-3" style="font-size: 2.5rem; color: var(--gray-300);"></i>
            <h4 class="fw-bold mb-2">Hasil belum tersedia</h4>
            <p class="text-muted mb-4">Sesi ini belum selesai atau hasil tes belum dapat ditampilkan.</p>
            <div class="action-row" style="padding: 0; background: transparent;">
                <a href="index.php" class="btn-custom btn-dash"><i class="fas fa-arrow-left"></i> Back to Dashboard</a>
                <a href="#" onclick="openStartModal('listening')" class="btn-custom btn-teal"><i class="fas fa-redo-alt"></i> Take Another Test</a>
            </div>
        </div>
    </div>
    <?php endif; ?>
    <div class="text-center mt-4">
        <p style="color: var(--gray-500); font-size: 0.85rem;">This is an estimated band score. It may not exactly reflect your true IELTS score under official testing conditions.</p>
    </div>
</div>

<?php include '../includes/user_footer.php'; ?>
