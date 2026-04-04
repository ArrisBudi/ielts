<?php
session_start();
require_once '../includes/config.php';
require_once '../includes/settings.php';
require_once '../includes/test_helper.php';

// Auth check
if (!isset($_SESSION['user_id'])) {
    header("Location: ../login.php");
    exit();
}

$user_id = $_SESSION['user_id'];
$full_name = $_SESSION['full_name'] ?? 'Student';
$username = $_SESSION['username'] ?? '';

// Get user stats
$stats = getUserQuickStats($user_id);
$score_history = getUserScoreHistory($user_id, 10);
$weak_count = getWeakQuestionCount($user_id);

// Get recent test results
$recent_stmt = $conn->prepare("
    SELECT test_session, test_type, listening_score, reading_score, 
           listening_band, reading_band, writing_band, speaking_band, overall_band,
           total_score, completed_at 
    FROM test_results 
    WHERE id_user = ? 
    ORDER BY completed_at DESC 
    LIMIT 5
");
$recent_stmt->bind_param("i", $user_id);
$recent_stmt->execute();
$recent_tests = $recent_stmt->get_result();

// Get available packages
$pkg_stmt = $conn->prepare("
    SELECT p.*, 
           (SELECT COUNT(*) FROM user_packages up WHERE up.package_id = p.id AND up.user_id = ?) as owned
    FROM packages p 
    WHERE p.status = 'active'
    ORDER BY p.created_at DESC 
    LIMIT 4
");
$pkg_stmt->bind_param("i", $user_id);
$pkg_stmt->execute();
$packages = $pkg_stmt->get_result();

$website_title = getWebsiteTitle();

// Calculate latest bands (from most recent test)
$latest_bands = [
    'listening' => 0, 'reading' => 0, 'writing' => 0, 'speaking' => 0, 'overall' => 0
];
if ($recent_tests->num_rows > 0) {
    $latest = $recent_tests->fetch_assoc();
    $latest_bands['listening'] = $latest['listening_band'] ?? calculateListeningBand($latest['listening_score'] ?? 0);
    $latest_bands['reading'] = $latest['reading_band'] ?? calculateReadingBand($latest['reading_score'] ?? 0);
    $latest_bands['writing'] = $latest['writing_band'] ?? 0;
    $latest_bands['speaking'] = $latest['speaking_band'] ?? 0;
    $latest_bands['overall'] = $latest['overall_band'] ?? roundToHalfBand(
        ($latest_bands['listening'] + $latest_bands['reading'] + $latest_bands['writing'] + $latest_bands['speaking']) / 4
    );
    // Reset pointer
    $recent_tests->data_seek(0);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard — <?php echo htmlspecialchars($website_title); ?></title>
    <?php if (function_exists('getFaviconHTML')) echo getFaviconHTML(); ?>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <link href="../includes/ielts-theme.css" rel="stylesheet">
    <?php include __DIR__ . '/../includes/theme_loader.php'; ?>
    <style>
        body { background: var(--bg-body); padding-top: 70px; }

        /* Dashboard Navbar */
        .dash-navbar {
            position: fixed;
            top: 0;
            left: 0;
            right: 0;
            z-index: 1000;
            background: var(--ielts-navy-dark);
            border-bottom: 1px solid rgba(255,255,255,0.08);
            padding: 0.55rem 0;
        }
        .dash-navbar .container {
            display: flex;
            align-items: center;
            justify-content: space-between;
            max-width: var(--max-w);
            margin: 0 auto;
            padding: 0 1.5rem;
        }
        .dash-brand {
            display: flex;
            align-items: center;
            gap: 0.5rem;
            text-decoration: none;
            font-family: var(--font-display);
            font-weight: 800;
            font-size: 1.2rem;
            color: #fff;
        }
        .dash-brand:hover { color: #fff; }
        .dash-brand .accent { color: var(--ielts-gold-light); }
        .dash-nav-right {
            display: flex;
            align-items: center;
            gap: 0.75rem;
        }
        .user-chip {
            display: flex;
            align-items: center;
            gap: 0.5rem;
            background: rgba(255,255,255,0.08);
            border: 1px solid rgba(255,255,255,0.15);
            border-radius: var(--radius-pill);
            padding: 0.35rem 0.85rem 0.35rem 0.35rem;
            font-size: 0.85rem;
            font-weight: 600;
            color: rgba(255,255,255,0.85);
            text-decoration: none;
            cursor: pointer;
            transition: all 0.2s;
        }
        .user-chip:hover { border-color: rgba(255,255,255,0.3); color: #fff; }
        .user-avatar {
            width: 28px;
            height: 28px;
            border-radius: 50%;
            background: linear-gradient(135deg, var(--ielts-primary), var(--ielts-primary-hover));
            color: #fff;
            font-weight: 700;
            font-size: 0.7rem;
            display: flex;
            align-items: center;
            justify-content: center;
        }

        /* Dashboard Layout */
        .dash-container {
            max-width: var(--max-w);
            margin: 0 auto;
            padding: 1.5rem;
        }

        /* Welcome Header */
        .welcome-header {
            margin-bottom: 1.75rem;
        }
        .welcome-header h1 {
            font-size: 1.6rem;
            font-weight: 800;
        }
        .welcome-header p { color: var(--gray-500); font-size: 0.9rem; }

        /* Band Score Overview */
        .band-overview-card {
            background: linear-gradient(135deg, var(--ielts-navy-dark), var(--ielts-navy));
            border-radius: var(--radius-2xl);
            padding: 2rem;
            color: #fff;
            position: relative;
            overflow: hidden;
            margin-bottom: 1.5rem;
        }
        .band-overview-card::before {
            content: '';
            position: absolute;
            top: -60px;
            right: -60px;
            width: 200px;
            height: 200px;
            background: radial-gradient(circle, rgba(200,16,46,0.2), transparent);
            border-radius: 50%;
        }
        .band-overview-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            margin-bottom: 1.5rem;
            position: relative;
            z-index: 1;
        }
        .band-overview-header h5 {
            color: #fff;
            font-size: 0.95rem;
            font-weight: 600;
        }
        .band-overall {
            display: flex;
            align-items: center;
            gap: 1.75rem;
            position: relative;
            z-index: 1;
        }
        .overall-circle {
            width: 100px;
            height: 100px;
            border-radius: 50%;
            border: 4px solid rgba(255,255,255,0.2);
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            position: relative;
        }
        .overall-circle .value {
            font-family: var(--font-display);
            font-size: 2.5rem;
            font-weight: 900;
            color: #fff;
            line-height: 1;
        }
        .overall-circle .label {
            font-size: 0.65rem;
            color: rgba(255,255,255,0.6);
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }
        .band-sections {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 0.5rem;
            flex: 1;
        }
        .band-section-item {
            display: flex;
            align-items: center;
            gap: 0.65rem;
            background: rgba(255,255,255,0.07);
            border-radius: var(--radius-md);
            padding: 0.6rem 0.85rem;
        }
        .band-section-icon {
            width: 32px;
            height: 32px;
            border-radius: 8px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 0.8rem;
        }
        .band-section-name {
            font-size: 0.72rem;
            color: rgba(255,255,255,0.55);
            font-weight: 500;
        }
        .band-section-score {
            font-family: var(--font-display);
            font-weight: 800;
            font-size: 1.15rem;
            color: #fff;
        }

        /* Quick Actions */
        .quick-actions {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(220px, 1fr));
            gap: 0.75rem;
            margin-bottom: 1.5rem;
        }
        .action-card {
            display: flex;
            align-items: center;
            gap: 0.85rem;
            padding: 1rem 1.25rem;
            background: #fff;
            border: 1px solid var(--border-color);
            border-radius: var(--radius-lg);
            text-decoration: none;
            color: var(--gray-800);
            transition: all 0.25s var(--ease-out);
        }
        .action-card:hover {
            transform: translateY(-2px);
            box-shadow: var(--shadow-md);
            border-color: transparent;
            color: var(--gray-800);
        }
        .action-icon {
            width: 42px;
            height: 42px;
            border-radius: var(--radius-md);
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.1rem;
            flex-shrink: 0;
        }
        .action-card h6 {
            font-size: 0.88rem;
            font-weight: 700;
            margin-bottom: 0.1rem;
        }
        .action-card small {
            color: var(--gray-500);
            font-size: 0.75rem;
        }

        /* Content Grid */
        .content-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 1.25rem;
        }
        .content-card {
            background: #fff;
            border: 1px solid var(--border-color);
            border-radius: var(--radius-xl);
            overflow: hidden;
        }
        .content-card-header {
            padding: 1.15rem 1.5rem;
            border-bottom: 1px solid var(--border-light);
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        .content-card-header h5 {
            font-size: 0.95rem;
            font-weight: 700;
            margin: 0;
        }
        .content-card-body { padding: 1rem 1.5rem; }

        /* History Item */
        .history-item {
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 0.75rem 0;
            border-bottom: 1px solid var(--border-light);
        }
        .history-item:last-child { border-bottom: none; }
        .history-meta h6 {
            font-size: 0.88rem;
            font-weight: 600;
            margin-bottom: 0.1rem;
        }
        .history-meta small {
            color: var(--gray-500);
            font-size: 0.75rem;
        }
        .history-band {
            font-family: var(--font-display);
            font-weight: 800;
            font-size: 1.2rem;
            padding: 0.25rem 0.75rem;
            border-radius: var(--radius-md);
        }

        /* Stats Grid */
        .stats-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 0.75rem;
        }
        .stat-box {
            background: var(--gray-50);
            border-radius: var(--radius-md);
            padding: 1rem;
            text-align: center;
        }
        .stat-box .value {
            font-family: var(--font-display);
            font-size: 1.5rem;
            font-weight: 800;
            color: var(--gray-900);
        }
        .stat-box .label {
            font-size: 0.72rem;
            color: var(--gray-500);
            font-weight: 500;
            margin-top: 0.15rem;
        }

        /* Empty state */
        .empty-state {
            text-align: center;
            padding: 2rem;
            color: var(--gray-400);
        }
        .empty-state i {
            font-size: 2rem;
            margin-bottom: 0.75rem;
            display: block;
        }

        @media (max-width: 768px) {
            .content-grid { grid-template-columns: 1fr; }
            .band-overall { flex-direction: column; gap: 1rem; }
            .band-sections { grid-template-columns: 1fr 1fr; }
            .quick-actions { grid-template-columns: 1fr 1fr; }
        }
        @media (max-width: 480px) {
            .quick-actions { grid-template-columns: 1fr; }
        }
    </style>
</head>
<body>
    <!-- Dashboard Navbar -->
    <nav class="dash-navbar">
        <div class="container">
            <a href="../index.php" class="dash-brand">
                IELTS<span class="accent"> Practice</span>
            </a>
            <div class="dash-nav-right">
                <a href="profile.php" class="user-chip" title="Profile">
                    <div class="user-avatar"><?php echo strtoupper(substr($full_name, 0, 1)); ?></div>
                    <span><?php echo htmlspecialchars($full_name); ?></span>
                </a>
                <a href="../logout.php" class="btn-ielts-ghost" style="padding: 0.4rem 0.85rem; font-size: 0.82rem; color: rgba(255,255,255,0.7) !important; border-color: rgba(255,255,255,0.2);">
                    <i class="fas fa-right-from-bracket"></i>
                </a>
            </div>
        </div>
    </nav>

    <div class="dash-container">
        <!-- Welcome -->
        <div class="welcome-header">
            <h1>Welcome back, <?php echo htmlspecialchars(explode(' ', $full_name)[0]); ?> 👋</h1>
            <p>Continue your IELTS preparation journey. Here's your progress summary.</p>
        </div>

        <!-- Band Score Overview -->
        <div class="band-overview-card">
            <div class="band-overview-header">
                <h5><i class="fas fa-chart-simple me-2"></i>Your Band Score</h5>
                <?php 
                $level = getScoreLevel($latest_bands['overall']);
                ?>
                <span class="ielts-badge" style="background:rgba(255,255,255,0.1);color:#fff;border-color:rgba(255,255,255,0.2);">
                    <?php echo $level[0]; ?> (<?php echo $level[1]; ?>)
                </span>
            </div>
            <div class="band-overall">
                <div class="overall-circle">
                    <span class="value"><?php echo number_format($latest_bands['overall'], 1); ?></span>
                    <span class="label">Overall</span>
                </div>
                <div class="band-sections">
                    <div class="band-section-item">
                        <div class="band-section-icon" style="background:rgba(59,130,246,0.2);color:#60A5FA;">
                            <i class="fas fa-headphones"></i>
                        </div>
                        <div>
                            <div class="band-section-name">Listening</div>
                            <div class="band-section-score"><?php echo number_format($latest_bands['listening'], 1); ?></div>
                        </div>
                    </div>
                    <div class="band-section-item">
                        <div class="band-section-icon" style="background:rgba(16,185,129,0.2);color:#34D399;">
                            <i class="fas fa-book-open"></i>
                        </div>
                        <div>
                            <div class="band-section-name">Reading</div>
                            <div class="band-section-score"><?php echo number_format($latest_bands['reading'], 1); ?></div>
                        </div>
                    </div>
                    <div class="band-section-item">
                        <div class="band-section-icon" style="background:rgba(139,92,246,0.2);color:#A78BFA;">
                            <i class="fas fa-pen-nib"></i>
                        </div>
                        <div>
                            <div class="band-section-name">Writing</div>
                            <div class="band-section-score"><?php echo number_format($latest_bands['writing'], 1); ?></div>
                        </div>
                    </div>
                    <div class="band-section-item">
                        <div class="band-section-icon" style="background:rgba(245,158,11,0.2);color:#FBBF24;">
                            <i class="fas fa-microphone"></i>
                        </div>
                        <div>
                            <div class="band-section-name">Speaking</div>
                            <div class="band-section-score"><?php echo number_format($latest_bands['speaking'], 1); ?></div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Quick Actions -->
        <div class="quick-actions">
            <a href="#" onclick="openStartModal('listening')" class="action-card">
                <div class="action-icon" style="background:var(--ielts-primary-subtle);color:var(--ielts-primary);">
                    <i class="fas fa-play-circle"></i>
                </div>
                <div>
                    <h6>Full Mock Test</h6>
                    <small>All 4 sections • 2h 45m</small>
                </div>
            </a>
            <a href="#" onclick="openStartModal('listening')" class="action-card">
                <div class="action-icon" style="background:var(--section-listening-bg);color:var(--section-listening);">
                    <i class="fas fa-headphones"></i>
                </div>
                <div>
                    <h6>Listening Practice</h6>
                    <small>40 questions • 30 min</small>
                </div>
            </a>
            <a href="#" onclick="openStartModal('reading')" class="action-card">
                <div class="action-icon" style="background:var(--section-reading-bg);color:var(--section-reading);">
                    <i class="fas fa-book-open"></i>
                </div>
                <div>
                    <h6>Reading Practice</h6>
                    <small>40 questions • 60 min</small>
                </div>
            </a>
            <a href="#" onclick="openStartModal('writing')" class="action-card">
                <div class="action-icon" style="background:var(--section-writing-bg);color:var(--section-writing);">
                    <i class="fas fa-pen-nib"></i>
                </div>
                <div>
                    <h6>Writing Practice</h6>
                    <small>2 tasks • 60 min</small>
                </div>
            </a>
        </div>

        <!-- Content Grid -->
        <div class="content-grid">
            <!-- Recent Test History -->
            <div class="content-card">
                <div class="content-card-header">
                    <h5><i class="fas fa-history me-2" style="color:var(--gray-400);"></i>Recent Tests</h5>
                    <a href="history.php" style="font-size:0.82rem;font-weight:600;">View All</a>
                </div>
                <div class="content-card-body" style="padding: 0.5rem 1.5rem;">
                    <?php if ($recent_tests->num_rows > 0): ?>
                        <?php while ($test = $recent_tests->fetch_assoc()): ?>
                            <?php 
                            $band = $test['overall_band'] ?? roundToHalfBand(
                                (($test['listening_band'] ?? calculateListeningBand($test['listening_score'] ?? 0)) + 
                                 ($test['reading_band'] ?? calculateReadingBand($test['reading_score'] ?? 0))) / 2
                            );
                            $bandClass = getBandColorClass($band);
                            $bandColor = getBandColor($band);
                            ?>
                            <div class="history-item">
                                <div class="history-meta">
                                    <h6><?php echo ucfirst($test['test_type'] ?? 'Practice'); ?> Test</h6>
                                    <small>
                                        <i class="far fa-calendar me-1"></i>
                                        <?php echo date('M j, Y • H:i', strtotime($test['completed_at'])); ?>
                                    </small>
                                </div>
                                <div class="history-band" style="background: <?php echo $bandColor; ?>15; color: <?php echo $bandColor; ?>;">
                                    <?php echo number_format($band, 1); ?>
                                </div>
                            </div>
                        <?php endwhile; ?>
                    <?php else: ?>
                        <div class="empty-state">
                            <i class="fas fa-clipboard-list"></i>
                            <p>No tests taken yet.<br><a href="test.php?type=exam">Take your first test</a></p>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Right Column -->
            <div>
                <!-- Stats -->
                <div class="content-card" style="margin-bottom: 1.25rem;">
                    <div class="content-card-header">
                        <h5><i class="fas fa-chart-pie me-2" style="color:var(--gray-400);"></i>Statistics</h5>
                    </div>
                    <div class="content-card-body">
                        <div class="stats-grid">
                            <div class="stat-box">
                                <div class="value"><?php echo $stats['total_tests']; ?></div>
                                <div class="label">Tests Taken</div>
                            </div>
                            <div class="stat-box">
                                <div class="value" style="color:var(--band-expert);">
                                    <?php echo $stats['best_score'] > 9 ? '—' : number_format($stats['best_score'], 1); ?>
                                </div>
                                <div class="label">Best Band</div>
                            </div>
                            <div class="stat-box">
                                <div class="value" style="color:var(--band-good);">
                                    <?php echo $stats['avg_score'] > 9 ? '—' : number_format($stats['avg_score'], 1); ?>
                                </div>
                                <div class="label">Average Band</div>
                            </div>
                            <div class="stat-box">
                                <div class="value" style="color:var(--section-speaking);">
                                    <?php echo $weak_count; ?>
                                </div>
                                <div class="label">Weak Areas</div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- IELTS Test Structure -->
                <div class="content-card">
                    <div class="content-card-header">
                        <h5><i class="fas fa-info-circle me-2" style="color:var(--gray-400);"></i>IELTS Test Format</h5>
                    </div>
                    <div class="content-card-body" style="padding: 0.75rem 1.5rem;">
                        <div class="d-flex align-items-center gap-3 py-2 border-bottom" style="border-color:var(--border-light)!important;">
                            <i class="fas fa-headphones" style="color:var(--section-listening);width:20px;"></i>
                            <div style="flex:1;"><span style="font-weight:600;font-size:0.88rem;">Listening</span></div>
                            <span style="font-size:0.78rem;color:var(--gray-500);">30 min • 40 Qs</span>
                        </div>
                        <div class="d-flex align-items-center gap-3 py-2 border-bottom" style="border-color:var(--border-light)!important;">
                            <i class="fas fa-book-open" style="color:var(--section-reading);width:20px;"></i>
                            <div style="flex:1;"><span style="font-weight:600;font-size:0.88rem;">Reading</span></div>
                            <span style="font-size:0.78rem;color:var(--gray-500);">60 min • 40 Qs</span>
                        </div>
                        <div class="d-flex align-items-center gap-3 py-2 border-bottom" style="border-color:var(--border-light)!important;">
                            <i class="fas fa-pen-nib" style="color:var(--section-writing);width:20px;"></i>
                            <div style="flex:1;"><span style="font-weight:600;font-size:0.88rem;">Writing</span></div>
                            <span style="font-size:0.78rem;color:var(--gray-500);">60 min • 2 Tasks</span>
                        </div>
                        <div class="d-flex align-items-center gap-3 py-2">
                            <i class="fas fa-microphone" style="color:var(--section-speaking);width:20px;"></i>
                            <div style="flex:1;"><span style="font-weight:600;font-size:0.88rem;">Speaking</span></div>
                            <span style="font-size:0.78rem;color:var(--gray-500);">11–14 min • 3 Parts</span>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <?php include 'start_test_modal.php'; ?>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
