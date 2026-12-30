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
    .container-result { max-width: 900px; margin: 0 auto; padding: 2rem 1.5rem 3rem; }
    .header { text-align: center; margin-bottom: 2rem; }
    .header h1 { font-family: var(--font-display); color: var(--gray-900); }
    .result-card { background: #fff; border-radius: var(--radius-2xl); box-shadow: var(--shadow-lg); border: 1px solid var(--border-color); overflow: hidden; margin-bottom: 1.5rem; }
    .score-top { background: linear-gradient(135deg, var(--ielts-navy-dark) 0%, var(--ielts-navy) 45%, var(--ielts-primary-strong) 100%); color: #fff; padding: 3rem 2rem; text-align: center; position: relative; overflow: hidden; }
    .score-top::before { content:""; position:absolute; inset:0; background:radial-gradient(circle at top right, rgba(47,185,195,0.28) 0%, transparent 60%); opacity:0.6; pointer-events:none; }
    .big-score-container { position: relative; z-index: 1; display: inline-flex; flex-direction: column; align-items: center; justify-content: center; width: 180px; height: 180px; border-radius: 50%; border: 8px solid rgba(255,255,255,0.16); background: rgba(255,255,255,0.06); margin-bottom: 1.5rem; }
    .big-score { font-size: 4.5rem; font-weight: 900; line-height: 1; font-family: var(--font-display); }
    .result-badge { background: rgba(255,255,255,0.16); backdrop-filter: blur(8px); padding: 0.5rem 1.25rem; border-radius: var(--radius-pill); font-size: 0.92rem; font-weight: 600; display: inline-flex; align-items: center; gap: 0.5rem; position: relative; z-index: 1; }
    .score-bottom { padding: 2rem; display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 1rem; border-bottom: 1px solid var(--border-light); }
    .section-score-box { display: flex; flex-direction: column; align-items: center; text-align: center; padding: 1.25rem 0.75rem; background: var(--gray-50); border: 1px solid var(--border-color); border-radius: var(--radius-lg); transition: transform 0.2s, box-shadow 0.2s; min-width: 0; }
    .section-score-box:hover { transform: translateY(-3px); box-shadow: var(--shadow-sm); }
    .section-score-box i { width: 42px; height: 42px; border-radius: 50%; display: inline-flex; align-items: center; justify-content: center; font-size: 1.05rem; margin-bottom: 0.65rem; background: var(--bg-body); }
    .section-score-box.listening i { color: var(--section-listening); }
    .section-score-box.reading i { color: var(--section-reading); }
    .section-score-box.writing i { color: var(--section-writing); }
    .section-score-box.speaking i { color: var(--section-speaking); }
    .section-title { font-size: 0.78rem; font-weight: 700; color: var(--gray-500); text-transform: uppercase; letter-spacing: 0.05em; margin-bottom: 0.25rem; }
    .section-band { font-size: 1.8rem; font-weight: 800; font-family: var(--font-display); color: var(--gray-900); line-height: 1.1; }
    .section-note { font-size: 0.68rem; font-weight: 600; color: var(--gray-500); margin-top: 0.3rem; }
    .action-row { display: flex; gap: 0.75rem; padding: 1.5rem 2rem; background: #fff; flex-wrap: wrap; }
    .btn-custom { flex: 1 1 180px; min-height: 48px; padding: 0.8rem 1rem; border-radius: var(--radius-md); font-weight: 600; font-size: 0.9rem; text-align: center; text-decoration: none; transition: all 0.2s; display: flex; align-items: center; justify-content: center; gap: 0.5rem; }
    .btn-dash { background: var(--gray-100); color: var(--gray-700); border: 1px solid var(--gray-200); }
    .btn-dash:hover { background: var(--gray-200); color: var(--gray-800); }
    .btn-teal { background: var(--ielts-primary-strong); color: #fff; border: 1px solid var(--ielts-primary-strong); }
    .btn-teal:hover { background: var(--ielts-primary-strong-hover); color: #fff; }
    .btn-navy { background: var(--ielts-navy); color: #fff; border: 1px solid var(--ielts-navy); }
    .btn-navy:hover { background: var(--ielts-navy-light); color: #fff; }
    .empty-state { padding: 3rem 1.5rem; text-align: center; }
    .empty-state-icon { width: 72px; height: 72px; border-radius: 50%; background: var(--gray-100); color: var(--gray-400); display: inline-flex; align-items: center; justify-content: center; font-size: 1.75rem; margin-bottom: 1rem; }
    .empty-state h4 { color: var(--gray-900); margin-bottom: 0.5rem; }
    .empty-state p { max-width: 420px; margin: 0 auto; }
    .empty-state .action-row { padding: 0; background: transparent; max-width: 520px; margin: 1.5rem auto 0; }
    @media (max-width: 768px) {
        .container-result { padding: 1.25rem 1rem 2.5rem; }
        .score-top { padding: 2rem 1.25rem; }
        .big-score-container { width: 142px; height: 142px; }
        .big-score { font-size: 3.25rem; }
        .score-bottom { grid-template-columns: repeat(2, minmax(0, 1fr)); padding: 1.25rem; gap: 0.75rem; }
        .action-row { flex-direction: column; padding: 1.25rem; }
        .btn-custom { flex: 1 1 auto; width: 100%; }
        .empty-state { padding: 2.25rem 1.25rem; }
    }
';
include '../includes/user_header.php';
?>

<div class="container-result">
    <div class="header">
        <h1 class="h3 fw-bold mb-2"><?php echo $test_type == 'trial' ? 'Practice Test Results' : 'Mock Test Results'; ?></h1>
        <p class="text-muted" style="font-size: 0.9rem;">Session ID: #<?php echo htmlspecialchars(substr($test_session ?? '', -6)); ?> • <?php echo htmlspecialchars($result_date); ?></p>
    </div>

    <?php if ($has_result): ?>
    <?php
    $writing_has_score = (float) $writing_band > 0;
    $speaking_has_score = (float) $speaking_band > 0;
    ?>
    <div class="result-card">
        <div class="score-top">
            <h5 style="color:rgba(255,255,255,0.8);font-size:0.95rem;font-weight:600;margin-bottom:1.5rem;text-transform:uppercase;letter-spacing:1px;position:relative;z-index:1;">Overall Band Score</h5>
            <div class="big-score-container"><div class="big-score"><?php echo number_format($overall_band, 1); ?></div></div>
            <div><div class="result-badge"><i class="fas fa-certificate"></i> <?php echo htmlspecialchars($level_desc); ?> (CEFR <?php echo htmlspecialchars($cefr); ?>)</div></div>
        </div>
        <div class="score-bottom">
            <div class="section-score-box listening"><i class="fas fa-headphones" aria-hidden="true"></i><div class="section-title">Listening</div><div class="section-band"><?php echo number_format($listening_band, 1); ?></div></div>
            <div class="section-score-box reading"><i class="fas fa-book-open" aria-hidden="true"></i><div class="section-title">Reading</div><div class="section-band"><?php echo number_format($reading_band, 1); ?></div></div>
            <div class="section-score-box writing"><i class="fas fa-pen-nib" aria-hidden="true"></i><div class="section-title">Writing</div><div class="section-band"><?php echo $writing_has_score ? number_format($writing_band, 1) : '&mdash;'; ?></div><div class="section-note"><?php echo $writing_has_score ? 'AI estimate' : 'Not scored yet'; ?></div></div>
            <div class="section-score-box speaking"><i class="fas fa-microphone" aria-hidden="true"></i><div class="section-title">Speaking</div><div class="section-band"><?php echo $speaking_has_score ? number_format($speaking_band, 1) : '&mdash;'; ?></div><div class="section-note"><?php echo $speaking_has_score ? 'AI estimate' : 'Not scored yet'; ?></div></div>
        </div>
        <div class="action-row">
            <a href="index.php" class="btn-custom btn-dash"><i class="fas fa-arrow-left"></i> Back to Dashboard</a>
            <a href="review.php?session=<?php echo urlencode($test_session); ?>" class="btn-custom btn-navy"><i class="fas fa-clipboard-check"></i> Review Answers</a>
            <a href="#" onclick="openStartModal('listening')" class="btn-custom btn-teal"><i class="fas fa-redo-alt"></i> Take Another Test</a>
        </div>
    </div>
    <?php else: ?>
    <div class="result-card">
        <div class="empty-state">
            <div class="empty-state-icon" aria-hidden="true"><i class="fas fa-hourglass-half"></i></div>
            <h4 class="fw-bold mb-2">Hasil belum tersedia</h4>
            <p class="text-muted mb-0">Sesi ini belum selesai atau hasil tes belum dapat ditampilkan.</p>
            <div class="action-row">
                <a href="index.php" class="btn-custom btn-dash"><i class="fas fa-arrow-left" aria-hidden="true"></i> Back to Dashboard</a>
                <a href="#" onclick="openStartModal('listening')" class="btn-custom btn-teal"><i class="fas fa-redo-alt" aria-hidden="true"></i> Take Another Test</a>
            </div>
        </div>
    </div>
    <?php endif; ?>
    <div class="text-center mt-4">
        <p style="color: var(--gray-500); font-size: 0.85rem;">This is an estimated band score. It may not exactly reflect your true IELTS score under official testing conditions.</p>
    </div>
</div>

<?php include '../includes/user_footer.php'; ?>
