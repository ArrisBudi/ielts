<?php
session_start();
require_once '../includes/config.php';
require_once '../includes/settings.php';
require_once '../includes/test_helper.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: ../login.php");
    exit();
}

$user_id = $_SESSION['user_id'];
$full_name = $_SESSION['full_name'] ?? 'Student';

$stats = getUserQuickStats($user_id);

// Recent test results
$recent_stmt = $conn->prepare("
    SELECT test_session, test_type, listening_score, reading_score, 
           listening_band, reading_band, writing_band, speaking_band, overall_band,
           total_score, completed_at 
    FROM test_results WHERE id_user = ? ORDER BY completed_at DESC LIMIT 5
");
$recent_stmt->bind_param("i", $user_id);
$recent_stmt->execute();
$recent_tests = $recent_stmt->get_result();

$website_title = getWebsiteTitle();

// Compute average time (safe)
$avg_minutes = 0;
$avg_time_stmt = $conn->prepare("SELECT AVG(TIMESTAMPDIFF(MINUTE, ts.test_started_at, tr.completed_at)) as avg_minutes
    FROM test_results tr JOIN test_sessions ts ON ts.test_session = tr.test_session WHERE tr.id_user = ?");
if ($avg_time_stmt) {
    $avg_time_stmt->bind_param("i", $user_id);
    $avg_time_stmt->execute();
    $avg_time_row = $avg_time_stmt->get_result()->fetch_assoc();
    $avg_minutes = round($avg_time_row['avg_minutes'] ?? 0);
    $avg_time_stmt->close();
}

// Compute accuracy (safe)
$accuracy = 0;
if (($stats['total_tests'] ?? 0) > 0) {
    $acc_stmt = $conn->prepare("SELECT SUM(COALESCE(listening_score,0) + COALESCE(reading_score,0)) as total_correct, COUNT(*) * 80 as total_possible FROM test_results WHERE id_user = ?");
    if ($acc_stmt) {
        $acc_stmt->bind_param("i", $user_id);
        $acc_stmt->execute();
        $acc_row = $acc_stmt->get_result()->fetch_assoc();
        if (($acc_row['total_possible'] ?? 0) > 0) {
            $accuracy = round(($acc_row['total_correct'] / $acc_row['total_possible']) * 100);
        }
        $acc_stmt->close();
    }
}

// Header
$page_title = 'Dashboard';
$active_page = 'dashboard';
include '../includes/user_header.php';
?>

<!-- My Test Performance -->
<div class="iot-stats-row">
    <div class="iot-stat-card">
        <div class="stat-icon active"><i class="fas fa-bullseye"></i></div>
        <div class="stat-label">Target Score</div>
        <div class="stat-value"><?php echo ($stats['best_score'] ?? 0) > 9 ? '0' : number_format($stats['best_score'] ?? 0, 1); ?></div>
    </div>
    <div class="iot-stat-card">
        <div class="stat-icon"><i class="fas fa-chart-line"></i></div>
        <div class="stat-label">Average Score</div>
        <div class="stat-value"><?php echo ($stats['avg_score'] ?? 0) > 9 ? '0' : number_format($stats['avg_score'] ?? 0, 1); ?></div>
    </div>
    <div class="iot-stat-card">
        <div class="stat-icon"><i class="fas fa-file-alt"></i></div>
        <div class="stat-label">Total Tests Taken</div>
        <div class="stat-value"><?php echo $stats['total_tests'] ?? 0; ?></div>
    </div>
    <div class="iot-stat-card">
        <div class="stat-icon"><i class="far fa-clock"></i></div>
        <div class="stat-label">Average Time</div>
        <div class="stat-value"><?php echo $avg_minutes; ?> <span style="font-size:0.7rem; font-weight:400;">mins</span></div>
    </div>
    <div class="iot-stat-card">
        <div class="stat-icon"><i class="fas fa-trophy"></i></div>
        <div class="stat-label">Accuracy</div>
        <div class="stat-value"><?php echo $accuracy; ?>%</div>
    </div>
</div>

<!-- Skill Tabs -->
<div class="iot-skill-tabs">
    <div class="iot-skill-tab active" data-skill="listening">Listening</div>
    <div class="iot-skill-tab" data-skill="reading">Reading</div>
    <div class="iot-skill-tab" data-skill="writing">Writing</div>
    <div class="iot-skill-tab" data-skill="speaking">Speaking</div>
</div>

<!-- Test Results -->
<div class="iot-content-card">
    <div class="iot-content-card-body">
        <?php if ($recent_tests->num_rows > 0): ?>
            <?php while ($test = $recent_tests->fetch_assoc()): ?>
                <?php 
                $band = $test['overall_band'] ?? roundToHalfBand(
                    (($test['listening_band'] ?? calculateListeningBand($test['listening_score'] ?? 0)) + 
                     ($test['reading_band'] ?? calculateReadingBand($test['reading_score'] ?? 0))) / 2
                );
                $bandColor = getBandColor($band);
                ?>
                <div class="d-flex align-items-center justify-content-between py-2 border-bottom" style="border-color: var(--border-light) !important;">
                    <div>
                        <div style="font-weight: 600; font-size: 0.9rem; color: var(--gray-800);"><?php echo ucfirst($test['test_type'] ?? 'Practice'); ?> Test</div>
                        <div style="font-size: 0.78rem; color: var(--gray-400);"><?php echo date('M j, Y · H:i', strtotime($test['completed_at'])); ?></div>
                    </div>
                    <span style="font-family: var(--font-display); font-weight: 800; font-size: 1.2rem; padding: 0.2rem 0.65rem; border-radius: 8px; background: <?php echo $bandColor; ?>15; color: <?php echo $bandColor; ?>;">
                        <?php echo number_format($band, 1); ?>
                    </span>
                </div>
            <?php endwhile; ?>
        <?php else: ?>
            <div class="iot-empty-state">
                <p>You haven't taken any test yet.</p>
                <div class="sub">How about give it a try?</div>
                <a href="#" onclick="openStartModal('listening')" class="iot-btn-dark">Take a free test</a>
            </div>
        <?php endif; ?>
    </div>
</div>

<!-- My Practice Test History -->
<div class="iot-content-card">
    <div class="iot-content-card-header">
        <h5>My Practice Test History</h5>
        <a href="history.php" class="view-link">View details</a>
    </div>
    <div class="iot-content-card-body">
        <?php if (($stats['total_tests'] ?? 0) > 0): ?>
            <p style="color: var(--gray-600); font-size: 0.9rem;">
                You have completed <strong><?php echo $stats['total_tests']; ?></strong> practice tests.
                <a href="history.php" style="color: var(--iot-teal); font-weight:600;">View all results →</a>
            </p>
        <?php else: ?>
            <div class="iot-empty-state">
                <p>You haven't taken any test yet.</p>
                <div class="sub">How about give it a try?</div>
                <a href="#" onclick="openStartModal('listening')" class="iot-btn-dark">Take a free test</a>
            </div>
        <?php endif; ?>
    </div>
</div>

<!-- Upcoming Live Lessons -->
<div class="iot-content-card">
    <div class="iot-content-card-header">
        <h5>Upcoming live lessons</h5>
        <a href="learn.php" class="view-link">View all</a>
    </div>
    <div class="iot-content-card-body">
        <div class="iot-empty-state">
            <p>You haven't joined any live lesson yet.</p>
            <div class="sub">How about give it a try?</div>
            <a href="learn.php" class="iot-btn-dark">See Upcoming Live Lessons</a>
        </div>
    </div>
</div>

<script>
document.querySelectorAll('.iot-skill-tab').forEach(tab => {
    tab.addEventListener('click', function() {
        document.querySelectorAll('.iot-skill-tab').forEach(t => t.classList.remove('active'));
        this.classList.add('active');
    });
});
</script>

<?php include '../includes/user_footer.php'; ?>
