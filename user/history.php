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
$website_title = getWebsiteTitle();

// Pagination
$page = max(1, intval($_GET['page'] ?? 1));
$per_page = 10;
$offset = ($page - 1) * $per_page;

// Count total results
$count_stmt = $conn->prepare("SELECT COUNT(*) as total FROM test_results WHERE id_user = ?");
$count_stmt->bind_param("i", $user_id);
$count_stmt->execute();
$total = $count_stmt->get_result()->fetch_assoc()['total'];
$total_pages = max(1, ceil($total / $per_page));

// Fetch results with pagination
$stmt = $conn->prepare("
    SELECT test_session, test_type, 
           listening_score, reading_score,
           listening_band, reading_band, writing_band, speaking_band, overall_band,
           total_score, completed_at 
    FROM test_results 
    WHERE id_user = ? 
    ORDER BY completed_at DESC 
    LIMIT ? OFFSET ?
");
$stmt->bind_param("iii", $user_id, $per_page, $offset);
$stmt->execute();
$results = $stmt->get_result();

// Stats
$stats_stmt = $conn->prepare("
    SELECT COUNT(*) as total_tests,
           MAX(overall_band) as best_band,
           AVG(overall_band) as avg_band
    FROM test_results WHERE id_user = ?
");
$stats_stmt->bind_param("i", $user_id);
$stats_stmt->execute();
$stats = $stats_stmt->get_result()->fetch_assoc();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Test History — <?php echo htmlspecialchars($website_title); ?></title>
    <?php if (function_exists('getFaviconHTML')) echo getFaviconHTML(); ?>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <link href="../includes/ielts-theme.css" rel="stylesheet">
    <?php include __DIR__ . '/../includes/theme_loader.php'; ?>
    <style>
        body { background: var(--bg-body); padding-top: 70px; }

        .dash-navbar {
            position: fixed; top: 0; left: 0; right: 0; z-index: 1000;
            background: var(--ielts-navy-dark);
            border-bottom: 1px solid rgba(255,255,255,0.08);
            padding: 0.55rem 0;
        }
        .dash-navbar .container {
            display: flex; align-items: center; justify-content: space-between;
            max-width: var(--max-w); margin: 0 auto; padding: 0 1.5rem;
        }
        .dash-brand {
            display: flex; align-items: center; gap: 0.5rem; text-decoration: none;
            font-family: var(--font-display); font-weight: 800; font-size: 1.2rem; color: #fff;
        }
        .dash-brand:hover { color: #fff; }
        .dash-brand .accent { color: var(--ielts-gold-light); }
        .dash-nav-right { display: flex; align-items: center; gap: 0.75rem; }

        .history-container {
            max-width: var(--max-w); margin: 0 auto; padding: 1.5rem;
        }

        /* Page Header */
        .page-header {
            display: flex; align-items: center; justify-content: space-between;
            margin-bottom: 1.5rem; flex-wrap: wrap; gap: 0.75rem;
        }
        .page-header h1 { font-size: 1.5rem; font-weight: 800; margin: 0; }
        .page-header p { color: var(--gray-500); font-size: 0.9rem; margin: 0; }

        /* Stats summary */
        .history-stats {
            display: grid; grid-template-columns: repeat(3, 1fr); gap: 0.75rem;
            margin-bottom: 1.5rem;
        }
        .hs-card {
            background: #fff; border: 1px solid var(--border-color); border-radius: var(--radius-lg);
            padding: 1rem 1.25rem; display: flex; align-items: center; gap: 0.85rem;
        }
        .hs-icon {
            width: 42px; height: 42px; border-radius: var(--radius-md);
            display: flex; align-items: center; justify-content: center;
            font-size: 1rem; flex-shrink: 0;
        }
        .hs-value {
            font-family: var(--font-display); font-size: 1.4rem; font-weight: 800;
            line-height: 1; color: var(--gray-900);
        }
        .hs-label { font-size: 0.72rem; color: var(--gray-500); font-weight: 500; margin-top: 0.15rem; }

        /* Results Table */
        .results-card {
            background: #fff; border: 1px solid var(--border-color);
            border-radius: var(--radius-xl); overflow: hidden;
        }
        .results-card-header {
            padding: 1.15rem 1.5rem; border-bottom: 1px solid var(--border-light);
            display: flex; justify-content: space-between; align-items: center;
        }
        .results-card-header h5 { font-size: 0.95rem; font-weight: 700; margin: 0; }
        .results-card-body { padding: 0; }

        .result-row {
            display: grid; grid-template-columns: 2fr 1fr 2.5fr 1.5fr 0.5fr;
            align-items: center; padding: 1rem 1.5rem;
            border-bottom: 1px solid var(--border-light);
            transition: background 0.15s;
        }
        .result-row:last-child { border-bottom: none; }
        .result-row:hover { background: var(--gray-50); }

        .result-row .r-type {
            font-weight: 600; font-size: 0.9rem; color: var(--gray-800);
        }
        .result-row .r-type small {
            display: block; font-weight: 400; font-size: 0.75rem; color: var(--gray-400);
            margin-top: 0.15rem;
        }
        .r-band {
            font-family: var(--font-display); font-weight: 800; font-size: 1.3rem;
            padding: 0.2rem 0.65rem; border-radius: var(--radius-md);
            display: inline-block;
        }
        .r-sections {
            display: flex; gap: 0.65rem; font-size: 0.78rem; font-weight: 500;
            color: var(--gray-600); font-family: var(--font-mono, monospace);
        }
        .r-sections span { display: inline-flex; align-items: center; gap: 0.2rem; }
        .r-date { font-size: 0.82rem; color: var(--gray-500); }
        .r-action a {
            color: var(--gray-400); font-size: 0.9rem; transition: color 0.15s;
        }
        .r-action a:hover { color: var(--ielts-primary); }

        .result-header-row {
            display: grid; grid-template-columns: 2fr 1fr 2.5fr 1.5fr 0.5fr;
            padding: 0.65rem 1.5rem; background: var(--gray-50);
            font-size: 0.72rem; font-weight: 600; color: var(--gray-500);
            text-transform: uppercase; letter-spacing: 0.04em;
            border-bottom: 1px solid var(--border-light);
        }

        /* Pagination */
        .pagination-bar {
            display: flex; justify-content: space-between; align-items: center;
            padding: 1rem 1.5rem; background: var(--gray-50);
            font-size: 0.82rem; color: var(--gray-500);
            border-top: 1px solid var(--border-light);
        }
        .pag-links { display: flex; gap: 0.3rem; }
        .pag-links a, .pag-links span {
            padding: 0.45rem 0.75rem; border-radius: var(--radius-sm);
            text-decoration: none; font-weight: 600; font-size: 0.82rem;
            transition: all 0.15s;
        }
        .pag-links a {
            color: var(--gray-600); background: #fff; border: 1px solid var(--border-color);
        }
        .pag-links a:hover { border-color: var(--ielts-primary); color: var(--ielts-primary); }
        .pag-links span.current {
            background: var(--ielts-navy); color: #fff; border: 1px solid var(--ielts-navy);
        }

        /* Empty state */
        .empty-state {
            text-align: center; padding: 3rem 2rem; color: var(--gray-400);
        }
        .empty-state i { font-size: 2.5rem; margin-bottom: 1rem; display: block; }
        .empty-state p { margin: 0; }

        @media (max-width: 768px) {
            .history-stats { grid-template-columns: 1fr; }
            .result-row, .result-header-row { grid-template-columns: 1fr; gap: 0.4rem; }
            .result-header-row { display: none; }
            .r-sections { flex-wrap: wrap; }
        }
    </style>
</head>
<body>
    <!-- Navbar -->
    <nav class="dash-navbar">
        <div class="container">
            <a href="../index.php" class="dash-brand">
                IELTS<span class="accent"> Practice</span>
            </a>
            <div class="dash-nav-right">
                <a href="index.php" class="btn-ielts-ghost" style="padding: 0.4rem 0.85rem; font-size: 0.82rem; color: rgba(255,255,255,0.7) !important; border-color: rgba(255,255,255,0.2);">
                    <i class="fas fa-arrow-left me-1"></i> Dashboard
                </a>
            </div>
        </div>
    </nav>

    <div class="history-container">
        <!-- Header -->
        <div class="page-header">
            <div>
                <h1>Test History</h1>
                <p>View all your past IELTS practice test results</p>
            </div>
            <a href="test.php?type=exam" class="btn-ielts-primary" style="padding: 0.6rem 1.25rem; font-size: 0.85rem;">
                <i class="fas fa-play-circle"></i> New Test
            </a>
        </div>

        <!-- Stats Summary -->
        <div class="history-stats">
            <div class="hs-card">
                <div class="hs-icon" style="background: var(--ielts-primary-subtle); color: var(--ielts-primary);">
                    <i class="fas fa-clipboard-list"></i>
                </div>
                <div>
                    <div class="hs-value"><?php echo $stats['total_tests'] ?? 0; ?></div>
                    <div class="hs-label">Total Tests</div>
                </div>
            </div>
            <div class="hs-card">
                <div class="hs-icon" style="background: #ECFDF5; color: #10B981;">
                    <i class="fas fa-trophy"></i>
                </div>
                <div>
                    <div class="hs-value" style="color: #10B981;">
                        <?php echo $stats['best_band'] ? number_format($stats['best_band'], 1) : '—'; ?>
                    </div>
                    <div class="hs-label">Best Band</div>
                </div>
            </div>
            <div class="hs-card">
                <div class="hs-icon" style="background: #EFF6FF; color: #3B82F6;">
                    <i class="fas fa-chart-line"></i>
                </div>
                <div>
                    <div class="hs-value" style="color: #3B82F6;">
                        <?php echo $stats['avg_band'] ? number_format($stats['avg_band'], 1) : '—'; ?>
                    </div>
                    <div class="hs-label">Average Band</div>
                </div>
            </div>
        </div>

        <!-- Results Table -->
        <div class="results-card">
            <div class="results-card-header">
                <h5><i class="fas fa-list-check me-2" style="color: var(--gray-400);"></i>All Test Results</h5>
                <span style="font-size: 0.82rem; color: var(--gray-400);">
                    <?php echo $total; ?> results
                </span>
            </div>
            <div class="results-card-body">
                <?php if ($results->num_rows > 0): ?>
                    <div class="result-header-row">
                        <div>Test</div>
                        <div>Band</div>
                        <div>Section Scores</div>
                        <div>Date</div>
                        <div></div>
                    </div>
                    <?php while ($row = $results->fetch_assoc()):
                        $band = $row['overall_band'] ?? roundToHalfBand(
                            (($row['listening_band'] ?? calculateListeningBand($row['listening_score'] ?? 0)) +
                             ($row['reading_band'] ?? calculateReadingBand($row['reading_score'] ?? 0))) / 2
                        );
                        $lb = $row['listening_band'] ?? calculateListeningBand($row['listening_score'] ?? 0);
                        $rb = $row['reading_band'] ?? calculateReadingBand($row['reading_score'] ?? 0);
                        $wb = $row['writing_band'] ?? 0;
                        $sb = $row['speaking_band'] ?? 0;
                        $bandColor = getBandColor($band);
                    ?>
                        <div class="result-row">
                            <div class="r-type">
                                <?php echo ucfirst($row['test_type'] ?? 'Practice'); ?> Test
                                <small>#<?php echo substr($row['test_session'] ?? '', -6); ?></small>
                            </div>
                            <div>
                                <span class="r-band" style="background: <?php echo $bandColor; ?>15; color: <?php echo $bandColor; ?>;">
                                    <?php echo number_format($band, 1); ?>
                                </span>
                            </div>
                            <div class="r-sections">
                                <span style="color: var(--section-listening);">L:<?php echo number_format($lb, 1); ?></span>
                                <span style="color: var(--section-reading);">R:<?php echo number_format($rb, 1); ?></span>
                                <span style="color: var(--section-writing);">W:<?php echo number_format($wb, 1); ?></span>
                                <span style="color: var(--section-speaking);">S:<?php echo number_format($sb, 1); ?></span>
                            </div>
                            <div class="r-date">
                                <i class="far fa-calendar me-1"></i>
                                <?php echo date('M j, Y · H:i', strtotime($row['completed_at'])); ?>
                            </div>
                            <div class="r-action">
                                <a href="result.php?session=<?php echo urlencode($row['test_session']); ?>&type=<?php echo urlencode($row['test_type'] ?? 'exam'); ?>" title="View Details">
                                    <i class="fas fa-chevron-right"></i>
                                </a>
                            </div>
                        </div>
                    <?php endwhile; ?>

                    <?php if ($total_pages > 1): ?>
                        <div class="pagination-bar">
                            <span>Page <?php echo $page; ?> of <?php echo $total_pages; ?></span>
                            <div class="pag-links">
                                <?php if ($page > 1): ?>
                                    <a href="?page=<?php echo $page - 1; ?>"><i class="fas fa-chevron-left"></i></a>
                                <?php endif; ?>
                                <?php
                                $start = max(1, $page - 2);
                                $end = min($total_pages, $page + 2);
                                for ($i = $start; $i <= $end; $i++): ?>
                                    <?php if ($i == $page): ?>
                                        <span class="current"><?php echo $i; ?></span>
                                    <?php else: ?>
                                        <a href="?page=<?php echo $i; ?>"><?php echo $i; ?></a>
                                    <?php endif; ?>
                                <?php endfor; ?>
                                <?php if ($page < $total_pages): ?>
                                    <a href="?page=<?php echo $page + 1; ?>"><i class="fas fa-chevron-right"></i></a>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php endif; ?>
                <?php else: ?>
                    <div class="empty-state">
                        <i class="fas fa-clipboard-list"></i>
                        <p>No tests taken yet.<br>
                            <a href="test.php?type=exam" style="font-weight: 600;">Take your first mock test</a>
                        </p>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
