<?php
session_start();
require_once '../includes/config.php';
require_once '../includes/settings.php';

// Get website settings
$website_title = getWebsiteTitle();

// Check if user is logged in and is admin
if (!isset($_SESSION['user_id']) || !isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
    header("Location: login.php");
    exit();
}

// Detect optional IELTS columns so legacy deployments do not crash
function trHasColumn($conn, $table, $column)
{
    static $cache = [];
    $key = $table . '.' . $column;
    if (array_key_exists($key, $cache)) {
        return $cache[$key];
    }
    $escTable = $conn->real_escape_string($table);
    $escColumn = $conn->real_escape_string($column);
    $res = $conn->query("SHOW COLUMNS FROM `{$escTable}` LIKE '{$escColumn}'");
    $cache[$key] = ($res && $res->num_rows > 0);
    return $cache[$key];
}

function trSectionBandExpr($conn, $alias, $bandCol, $scoreCol)
{
    $scoreExpr = "COALESCE({$alias}.{$scoreCol}, 0)";
    $fallback = "CASE WHEN {$scoreExpr} <= 9 THEN {$scoreExpr} ELSE ROUND({$scoreExpr} / 10, 1) END";
    if (trHasColumn($conn, 'test_results', $bandCol)) {
        return "COALESCE({$alias}.{$bandCol}, {$fallback})";
    }
    return $fallback;
}

$overallExpr = trHasColumn($conn, 'test_results', 'overall_band')
    ? "COALESCE(tr.overall_band, CASE WHEN COALESCE(tr.total_score, 0) > 90 THEN ROUND(COALESCE(tr.total_score, 0) / 100, 1) WHEN COALESCE(tr.total_score, 0) > 9 THEN ROUND(COALESCE(tr.total_score, 0) / 10, 1) ELSE COALESCE(tr.total_score, 0) END)"
    : "CASE WHEN COALESCE(tr.total_score, 0) > 90 THEN ROUND(COALESCE(tr.total_score, 0) / 100, 1) WHEN COALESCE(tr.total_score, 0) > 9 THEN ROUND(COALESCE(tr.total_score, 0) / 10, 1) ELSE COALESCE(tr.total_score, 0) END";
$listeningBandExpr = trSectionBandExpr($conn, 'tr', 'listening_band', 'listening_score');
$readingBandExpr = trSectionBandExpr($conn, 'tr', 'reading_band', 'reading_score');
$writingBandExpr = trHasColumn($conn, 'test_results', 'writing_band') ? "COALESCE(tr.writing_band, 0)" : "0";
$speakingBandExpr = trHasColumn($conn, 'test_results', 'speaking_band') ? "COALESCE(tr.speaking_band, 0)" : "0";
$listeningCorrectExpr = trHasColumn($conn, 'test_results', 'listening_correct') ? "COALESCE(tr.listening_correct, 0)" : "0";
$readingCorrectExpr = trHasColumn($conn, 'test_results', 'reading_correct') ? "COALESCE(tr.reading_correct, 0)" : "0";

// Handle delete result
if (isset($_GET['delete'])) {
    $id = (int) $_GET['delete'];

    // Delete related answers first
    $conn->query("DELETE FROM jawaban_user WHERE test_session = (SELECT test_session FROM test_results WHERE id = $id)");

    // Delete result
    if ($conn->query("DELETE FROM test_results WHERE id = $id")) {
        $success = "Test result deleted successfully!";
    } else {
        $error = "Failed to delete test result: " . $conn->error;
    }
}

// Pagination and filtering
$page = isset($_GET['page']) ? (int) $_GET['page'] : 1;
$per_page = 20;
$offset = ($page - 1) * $per_page;

$search = isset($_GET['search']) ? trim($_GET['search']) : '';
$filter_score = isset($_GET['filter_score']) ? $_GET['filter_score'] : '';
$filter_date = isset($_GET['filter_date']) ? $_GET['filter_date'] : '';

// Build query with filters
$where_conditions = [];
$params = [];
$param_types = '';

if (!empty($search)) {
    $where_conditions[] = "(u.full_name LIKE ? OR u.username LIKE ? OR tr.test_session LIKE ?)";
    $search_term = "%$search%";
    $params = array_merge($params, [$search_term, $search_term, $search_term]);
    $param_types .= 'sss';
}

if (!empty($filter_score)) {
    switch ($filter_score) {
        case 'excellent':
            $where_conditions[] = "({$overallExpr}) >= 8.0";
            break;
        case 'good':
            $where_conditions[] = "({$overallExpr}) >= 7.0 AND ({$overallExpr}) < 8.0";
            break;
        case 'fair':
            $where_conditions[] = "({$overallExpr}) >= 6.0 AND ({$overallExpr}) < 7.0";
            break;
        case 'limited':
            $where_conditions[] = "({$overallExpr}) >= 5.0 AND ({$overallExpr}) < 6.0";
            break;
        case 'weak':
            $where_conditions[] = "({$overallExpr}) < 5.0";
            break;
    }
}

if (!empty($filter_date)) {
    $where_conditions[] = "DATE(tr.completed_at) = ?";
    $params[] = $filter_date;
    $param_types .= 's';
}

$where_clause = !empty($where_conditions) ? 'WHERE ' . implode(' AND ', $where_conditions) : '';

// Get total count
$count_query = "SELECT COUNT(*) as total FROM test_results tr JOIN users u ON tr.id_user = u.id_user $where_clause";
if (!empty($params)) {
    $count_stmt = $conn->prepare($count_query);
    $count_stmt->bind_param($param_types, ...$params);
    $count_stmt->execute();
    $total_results = $count_stmt->get_result()->fetch_assoc()['total'];
} else {
    $total_results = $conn->query($count_query)->fetch_assoc()['total'];
}

$total_pages = ceil($total_results / $per_page);

// Get results
$results_query = "
    SELECT tr.*, u.full_name, u.username,
           ({$overallExpr}) AS overall_band_display,
           ({$listeningBandExpr}) AS listening_band_display,
           ({$readingBandExpr}) AS reading_band_display,
           ({$writingBandExpr}) AS writing_band_display,
           ({$speakingBandExpr}) AS speaking_band_display,
           ({$listeningCorrectExpr}) AS listening_correct_display,
           ({$readingCorrectExpr}) AS reading_correct_display
    FROM test_results tr 
    JOIN users u ON tr.id_user = u.id_user 
    $where_clause
    ORDER BY tr.completed_at DESC 
    LIMIT $per_page OFFSET $offset
";

if (!empty($params)) {
    $results_stmt = $conn->prepare($results_query);
    $results_stmt->bind_param($param_types, ...$params);
    $results_stmt->execute();
    $results = $results_stmt->get_result();
} else {
    $results = $conn->query($results_query);
}

// Get statistics
$stats = $conn->query("
    SELECT 
        COUNT(*) as total_tests,
        AVG({$overallExpr}) as avg_score,
        MAX({$overallExpr}) as max_score,
        MIN({$overallExpr}) as min_score,
        COUNT(DISTINCT tr.id_user) as unique_users
    FROM test_results tr
")->fetch_assoc();

// Get score distribution
$score_distribution = $conn->query("
    SELECT 
        SUM(CASE WHEN ({$overallExpr}) >= 8.0 THEN 1 ELSE 0 END) as excellent,
        SUM(CASE WHEN ({$overallExpr}) >= 7.0 AND ({$overallExpr}) < 8.0 THEN 1 ELSE 0 END) as good,
        SUM(CASE WHEN ({$overallExpr}) >= 6.0 AND ({$overallExpr}) < 7.0 THEN 1 ELSE 0 END) as fair,
        SUM(CASE WHEN ({$overallExpr}) >= 5.0 AND ({$overallExpr}) < 6.0 THEN 1 ELSE 0 END) as limited,
        SUM(CASE WHEN ({$overallExpr}) < 5.0 THEN 1 ELSE 0 END) as weak
    FROM test_results tr
")->fetch_assoc();

function getScoreLevel($band)
{
    if ($band >= 8.0)
        return ['Excellent', 'success'];
    if ($band >= 7.0)
        return ['Good', 'primary'];
    if ($band >= 6.0)
        return ['Fair', 'warning'];
    if ($band >= 5.0)
        return ['Limited', 'info'];
    return ['Weak', 'danger'];
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Test Results - <?php echo htmlspecialchars($website_title); ?></title>
    <?php echo getFaviconHTML(); ?>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="../includes/ielts-theme.css" rel="stylesheet">
    <?php include __DIR__ . "/../includes/theme_loader.php"; ?>
    <style>
        html, body { overflow-x: clip; }
        body.results-page { background-color: var(--bg-body); font-family: var(--font-primary); }
        .results-page .main-content { margin-left: 16.66667%; padding: 2rem 2.25rem 2.75rem; min-height: 100vh; }
        @media (max-width: 768px) {
            .results-page .main-content { margin-left: 0; padding: 1rem; padding-top: 5rem; }
        }

        .results-page {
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
            --adm-danger-bg: #FEF2F2;
            --adm-danger-ink: #B91C1C;
            --adm-success-bg: #ECFDF5;
            --adm-success-ink: #047857;
            --adm-excellent-bg: var(--section-reading-bg);
            --adm-excellent-ink: var(--section-reading);
            --adm-good-bg: var(--section-listening-bg);
            --adm-good-ink: var(--section-listening);
            --adm-fair-bg: var(--section-speaking-bg);
            --adm-fair-ink: var(--section-speaking);
            --adm-limited-bg: var(--ielts-primary-subtle);
            --adm-limited-ink: var(--ielts-primary-strong);
            --adm-weak-bg: var(--adm-danger-bg);
            --adm-weak-ink: var(--adm-danger-ink);
            max-width: 100%;
        }

        .results-page .adm-head { display: flex; align-items: flex-end; justify-content: space-between; gap: 1.25rem; flex-wrap: wrap; margin-bottom: 1.4rem; }
        .results-page .adm-eyebrow { margin: 0 0 0.35rem; font-size: 0.7rem; font-weight: 700; letter-spacing: 0.14em; text-transform: uppercase; color: var(--adm-accent); }
        .results-page .adm-title { margin: 0; font-family: var(--font-display); font-size: clamp(1.6rem, 2.8vw, 2rem); font-weight: 800; letter-spacing: -0.02em; line-height: 1.05; color: var(--adm-ink); }
        .results-page .adm-sub { margin: 0.5rem 0 0; color: var(--adm-muted); font-size: 0.9rem; }
        .results-page .adm-head-actions { display: flex; gap: 0.5rem; align-items: center; flex-wrap: wrap; }

        .results-page .stats-badge { background: var(--adm-surface); border: 1px solid var(--adm-line); border-radius: 10px; padding: 0.5rem 0.8rem; font-size: 0.78rem; font-weight: 600; color: var(--adm-ink-2); display: inline-flex; align-items: center; gap: 0.45rem; white-space: nowrap; }
        .results-page .stats-badge i { color: var(--adm-accent); }

        .results-page .content-card { background: var(--adm-surface); border: 1px solid var(--adm-line); border-radius: var(--adm-radius); padding: 1.5rem; margin-bottom: 1.25rem; box-shadow: var(--shadow-xs); }
        .results-page .content-card.p-0 { padding: 0; }
        .results-page .section-title { display: flex; align-items: center; gap: 0.25rem; font-family: var(--font-display); font-size: 1.02rem; font-weight: 700; font-style: normal; color: var(--adm-ink); margin: 0 0 1.15rem; padding-bottom: 0.85rem; border-bottom: 1px solid var(--adm-line-soft); }
        .results-page .section-title i { color: var(--adm-accent); }

        .results-page .stat-card { background: var(--adm-surface); border-radius: 12px; border: 1px solid var(--adm-line); padding: 1.25rem 1rem; text-align: center; box-shadow: var(--shadow-xs); transition: box-shadow 0.2s var(--ease-out), border-color 0.2s var(--ease-out); }
        .results-page .stat-card:hover { box-shadow: var(--shadow-md); border-color: var(--adm-line); }
        .results-page .stat-card .stat-icon { width: 44px; height: 44px; border-radius: 12px; display: inline-flex; align-items: center; justify-content: center; font-size: 1.1rem; margin-bottom: 0.65rem; }
        .results-page .stat-card .stat-value { font-size: 1.8rem; font-weight: 800; color: var(--adm-ink); line-height: 1; margin-bottom: 0.3rem; }
        .results-page .stat-card .stat-label { font-size: 0.72rem; color: var(--adm-faint); font-weight: 700; text-transform: uppercase; letter-spacing: 0.06em; }
        .results-page .stat-icon.blue { background: var(--section-listening-bg); color: var(--section-listening); }
        .results-page .stat-icon.amber { background: var(--section-speaking-bg); color: var(--section-speaking); }
        .results-page .stat-icon.green { background: var(--section-reading-bg); color: var(--section-reading); }
        .results-page .stat-icon.violet { background: var(--section-writing-bg); color: var(--section-writing); }

        .results-page .dist-item { display: flex; align-items: center; gap: 1rem; padding: 0.55rem 0; }
        .results-page .dist-item .dist-label { min-width: 90px; font-size: 0.82rem; font-weight: 600; color: var(--adm-ink-2); }
        .results-page .dist-label.excellent { color: var(--adm-excellent-ink); }
        .results-page .dist-label.good { color: var(--adm-good-ink); }
        .results-page .dist-label.fair { color: var(--adm-fair-ink); }
        .results-page .dist-label.limited { color: var(--adm-limited-ink); }
        .results-page .dist-label.weak { color: var(--adm-weak-ink); }
        .results-page .dist-item .dist-range { font-size: 0.72rem; color: var(--adm-faint); min-width: 60px; }
        .results-page .dist-item .dist-bar-wrap { flex: 1; background: var(--gray-100); border-radius: 999px; height: 8px; overflow: hidden; }
        .results-page .dist-item .dist-bar { height: 100%; border-radius: 999px; transition: width 0.5s ease; }
        .results-page .dist-bar.excellent { background: var(--adm-excellent-ink); }
        .results-page .dist-bar.good { background: var(--adm-good-ink); }
        .results-page .dist-bar.fair { background: var(--adm-fair-ink); }
        .results-page .dist-bar.limited { background: var(--adm-limited-ink); }
        .results-page .dist-bar.weak { background: var(--adm-weak-ink); }
        .results-page .dist-item .dist-count { font-size: 0.85rem; font-weight: 700; color: var(--adm-ink); min-width: 28px; text-align: right; }

        .results-page .table-responsive { border-radius: 0 0 var(--adm-radius) var(--adm-radius); }
        .results-page .table-custom { width: 100%; border-collapse: collapse; margin: 0; }
        .results-page .table-custom th { background: transparent; color: var(--adm-faint); font-weight: 700; font-size: 0.66rem; text-transform: uppercase; letter-spacing: 0.09em; padding: 0.7rem 1rem; border-bottom: 1px solid var(--adm-line-soft); text-align: left; white-space: nowrap; }
        .results-page .table-custom td { padding: 0.8rem 1rem; border-bottom: 1px solid var(--adm-line-soft); vertical-align: middle; color: var(--adm-ink-2); font-size: 0.86rem; }
        .results-page .table-custom tbody tr:last-child td { border-bottom: none; }
        .results-page .table-custom tbody tr:hover td { background: var(--gray-50); }
        .results-page .table-custom .cell-strong { font-weight: 600; color: var(--adm-ink); }
        .results-page .table-custom .cell-sub { color: var(--adm-faint); font-size: 0.74rem; }
        .results-page .table-custom .cell-date { font-weight: 500; font-size: 0.82rem; color: var(--adm-ink); }
        .results-page .session-code { font-size: 0.74rem; background: var(--gray-100); padding: 0.2rem 0.5rem; border-radius: 6px; color: var(--adm-ink-2); }
        .results-page .table-head { padding: 0.9rem 1.25rem; display: flex; justify-content: space-between; align-items: center; gap: 0.75rem; flex-wrap: wrap; border-bottom: 1px solid var(--adm-line-soft); }
        .results-page .table-head h6 { margin: 0; font-weight: 700; color: var(--adm-ink); font-size: 0.92rem; }
        .results-page .table-head .table-count { color: var(--adm-faint); font-size: 0.78rem; }

        .results-page .score-pill { display: inline-flex; align-items: center; justify-content: center; font-weight: 700; font-size: 0.85rem; padding: 0.3rem 0.8rem; border-radius: 999px; min-width: 52px; }
        .results-page .score-pill.excellent { background: var(--adm-excellent-bg); color: var(--adm-excellent-ink); }
        .results-page .score-pill.good { background: var(--adm-good-bg); color: var(--adm-good-ink); }
        .results-page .score-pill.fair { background: var(--adm-fair-bg); color: var(--adm-fair-ink); }
        .results-page .score-pill.limited { background: var(--adm-limited-bg); color: var(--adm-limited-ink); }
        .results-page .score-pill.weak { background: var(--adm-weak-bg); color: var(--adm-weak-ink); }

        .results-page .level-badge { font-size: 0.66rem; font-weight: 700; padding: 0.22rem 0.5rem; border-radius: 6px; text-transform: uppercase; letter-spacing: 0.05em; white-space: nowrap; }

        .results-page .section-scores { font-size: 0.78rem; line-height: 1.6; color: var(--adm-ink-2); }
        .results-page .section-scores .label { font-weight: 700; color: var(--adm-faint); min-width: 14px; display: inline-block; }

        .results-page .btn-icon { width: 32px; height: 32px; display: inline-flex; align-items: center; justify-content: center; border-radius: 9px; transition: background 0.15s var(--ease-out), color 0.15s var(--ease-out); color: var(--adm-muted); background: var(--gray-100); border: none; font-size: 0.8rem; text-decoration: none; }
        .results-page .btn-icon:hover { color: var(--adm-on-accent); background: var(--adm-accent); }
        .results-page .btn-icon.delete:hover { background: var(--adm-danger-ink); }

        .results-page .btn { border-radius: 10px; font-weight: 600; font-size: 0.84rem; transition: background 0.15s var(--ease-out), border-color 0.15s var(--ease-out), color 0.15s var(--ease-out); }
        .results-page .btn-primary, .results-page .btn-success, .results-page .btn-warning { background: var(--adm-accent); border-color: var(--adm-accent); color: var(--adm-on-accent); }
        .results-page .btn-primary:hover, .results-page .btn-success:hover, .results-page .btn-warning:hover { background: var(--adm-accent-hover); border-color: var(--adm-accent-hover); color: var(--adm-on-accent); }
        .results-page .btn-outline-secondary { color: var(--adm-ink-2); border-color: var(--adm-line); background: var(--adm-surface); }
        .results-page .btn-outline-secondary:hover { background: var(--gray-100); color: var(--adm-ink); border-color: var(--adm-line); }
        .results-page .btn:focus-visible,
        .results-page .btn-icon:focus-visible,
        .results-page a:focus-visible { outline: 2px solid var(--adm-accent); outline-offset: 2px; }

        .results-page .form-control, .results-page .form-select { border-radius: 10px; border: 1px solid var(--adm-line); color: var(--adm-ink); font-size: 0.88rem; padding: 0.55rem 0.75rem; }
        .results-page .form-control:focus, .results-page .form-select:focus { border-color: var(--adm-accent); box-shadow: 0 0 0 3px var(--ielts-primary-subtle); }
        .results-page .form-label { color: var(--adm-ink-2); }
        .results-page .filter-form .form-label { font-size: 0.7rem; font-weight: 700; color: var(--adm-faint); text-transform: uppercase; letter-spacing: 0.07em; }

        .results-page .alert { border-radius: 12px; border: 1px solid transparent; font-size: 0.86rem; }
        .results-page .alert-danger { background: var(--adm-danger-bg); color: var(--adm-danger-ink); }
        .results-page .alert-success { background: var(--adm-success-bg); color: var(--adm-success-ink); }

        .results-page .pagination .page-link { border: 1px solid var(--adm-line); color: var(--adm-ink-2); font-size: 0.8rem; font-weight: 600; padding: 0.35rem 0.65rem; border-radius: 8px !important; margin: 0 2px; background: var(--adm-surface); }
        .results-page .pagination .page-link:hover { background: var(--gray-100); border-color: var(--adm-line); color: var(--adm-ink); }
        .results-page .pagination .page-item.active .page-link { background: var(--adm-accent); border-color: var(--adm-accent); color: var(--adm-on-accent); }
        .results-page .pagination .page-item.disabled .page-link { color: var(--adm-faint); }

        .results-page .adm-empty { text-align: center; padding: 3rem 1rem; color: var(--adm-muted); }
        .results-page .adm-empty i { color: var(--gray-300); }

        @media (max-width: 640px) {
            .results-page .content-card { padding: 1.1rem; }
            .results-page .content-card.p-0 { padding: 0; }
            .results-page .dist-item { flex-wrap: wrap; gap: 0.5rem; }
            .results-page .dist-item .dist-bar-wrap { flex-basis: 100%; order: 3; }
            .results-page .table-custom,
            .results-page .table-custom tbody,
            .results-page .table-custom tr,
            .results-page .table-custom td { display: block; width: 100%; }
            .results-page .table-custom thead { display: none; }
            .results-page .table-custom tr { padding: 0.9rem 1.1rem; border-top: 1px solid var(--adm-line-soft); }
            .results-page .table-custom tr:first-child { border-top: none; }
            .results-page .table-custom td { display: flex; align-items: flex-start; justify-content: space-between; gap: 1rem; padding: 0.28rem 0; border: none; text-align: left; }
            .results-page .table-custom td::before { content: attr(data-label); font-size: 0.62rem; font-weight: 700; letter-spacing: 0.08em; text-transform: uppercase; color: var(--adm-faint); flex: 0 0 auto; padding-top: 0.15rem; }
            .results-page .table-custom td[data-label="Student"] { display: block; margin-bottom: 0.3rem; }
            .results-page .table-custom td[data-label="Student"]::before { content: none; }
            .results-page .table-custom td[data-label="Section Bands"],
            .results-page .table-custom td[data-label="Listening / Reading Correct"] { display: flex; }
            .results-page .table-custom td.adm-empty { display: block; text-align: center; padding: 1.5rem 0; }
            .results-page .table-custom td.adm-empty::before { content: none; }
            .results-page .table-custom td.text-end { justify-content: flex-start; gap: 0.4rem; flex-wrap: wrap; }
        }
        @media (prefers-reduced-motion: reduce) {
            .results-page .btn, .results-page .btn-icon, .results-page .stat-card { transition: none; }
        }
    </style>
</head>
<body class="results-page">
    <div class="container-fluid p-0">
        <div class="row g-0">
            <!-- Sidebar -->
            <?php include 'sidebar.php'; ?>

            <!-- Main Content -->
            <div class="col-md-10 offset-md-2 main-content results-admin">

                <!-- Header -->
                <div class="adm-head">
                    <div>
                        <p class="adm-eyebrow">Operations &middot; Results</p>
                        <h1 class="adm-title">Test Results</h1>
                        <p class="adm-sub">View and analyze student performance data</p>
                    </div>
                    <div class="adm-head-actions">
                        <div class="stats-badge">
                            <i class="fas fa-clipboard-list"></i>
                            <span><?php echo $stats['total_tests']; ?> Tests</span>
                        </div>
                        <div class="stats-badge">
                            <i class="fas fa-users"></i>
                            <span><?php echo $stats['unique_users']; ?> Users</span>
                        </div>
                    </div>
                </div>

                <?php if (isset($success)): ?>
                    <div class="alert alert-success py-3 rounded-3 border-0 shadow-sm d-flex align-items-center mb-4" role="alert">
                        <i class="fas fa-check-circle fs-4 me-3"></i>
                        <div><?php echo $success; ?></div>
                        <button type="button" class="btn-close ms-auto" data-bs-dismiss="alert"></button>
                    </div>
                <?php endif; ?>

                <?php if (isset($error)): ?>
                    <div class="alert alert-danger py-3 rounded-3 border-0 shadow-sm d-flex align-items-center mb-4" role="alert">
                        <i class="fas fa-exclamation-triangle fs-4 me-3"></i>
                        <div><?php echo $error; ?></div>
                        <button type="button" class="btn-close ms-auto" data-bs-dismiss="alert"></button>
                    </div>
                <?php endif; ?>

                <!-- Statistics -->
                <div class="row g-3 mb-4">
                    <div class="col-6 col-lg-3">
                        <div class="stat-card">
                            <div class="stat-icon blue">
                                <i class="fas fa-clipboard-list"></i>
                            </div>
                            <div class="stat-value"><?php echo $stats['total_tests']; ?></div>
                            <div class="stat-label">Total Tests</div>
                        </div>
                    </div>
                    <div class="col-6 col-lg-3">
                        <div class="stat-card">
                            <div class="stat-icon amber">
                                <i class="fas fa-chart-bar"></i>
                            </div>
                            <div class="stat-value"><?php echo number_format((float)($stats['avg_score'] ?? 0), 1); ?></div>
                            <div class="stat-label">Average Band</div>
                        </div>
                    </div>
                    <div class="col-6 col-lg-3">
                        <div class="stat-card">
                            <div class="stat-icon green">
                                <i class="fas fa-trophy"></i>
                            </div>
                            <div class="stat-value"><?php echo number_format((float)($stats['max_score'] ?? 0), 1); ?></div>
                            <div class="stat-label">Highest Band</div>
                        </div>
                    </div>
                    <div class="col-6 col-lg-3">
                        <div class="stat-card">
                            <div class="stat-icon violet">
                                <i class="fas fa-users"></i>
                            </div>
                            <div class="stat-value"><?php echo $stats['unique_users']; ?></div>
                            <div class="stat-label">Unique Users</div>
                        </div>
                    </div>
                </div>

                <!-- Score Distribution -->
                <?php
                    $total_for_dist = max(1, (int)($score_distribution['excellent'] + $score_distribution['good'] + $score_distribution['fair'] + $score_distribution['limited'] + $score_distribution['weak']));
                ?>
                <div class="content-card">
                    <div class="section-title">
                        <i class="fas fa-chart-pie text-primary"></i>
                        Score Distribution
                    </div>
                    <div class="dist-item">
                        <span class="dist-label excellent">Excellent</span>
                        <span class="dist-range">8.0-9.0</span>
                        <div class="dist-bar-wrap"><div class="dist-bar excellent" style="width: <?php echo round(($score_distribution['excellent'] / $total_for_dist) * 100); ?>%;"></div></div>
                        <span class="dist-count"><?php echo $score_distribution['excellent'] ?? 0; ?></span>
                    </div>
                    <div class="dist-item">
                        <span class="dist-label good">Good</span>
                        <span class="dist-range">7.0-7.9</span>
                        <div class="dist-bar-wrap"><div class="dist-bar good" style="width: <?php echo round(($score_distribution['good'] / $total_for_dist) * 100); ?>%;"></div></div>
                        <span class="dist-count"><?php echo $score_distribution['good'] ?? 0; ?></span>
                    </div>
                    <div class="dist-item">
                        <span class="dist-label fair">Fair</span>
                        <span class="dist-range">6.0-6.9</span>
                        <div class="dist-bar-wrap"><div class="dist-bar fair" style="width: <?php echo round(($score_distribution['fair'] / $total_for_dist) * 100); ?>%;"></div></div>
                        <span class="dist-count"><?php echo $score_distribution['fair'] ?? 0; ?></span>
                    </div>
                    <div class="dist-item">
                        <span class="dist-label limited">Limited</span>
                        <span class="dist-range">5.0-5.9</span>
                        <div class="dist-bar-wrap"><div class="dist-bar limited" style="width: <?php echo round(($score_distribution['limited'] / $total_for_dist) * 100); ?>%;"></div></div>
                        <span class="dist-count"><?php echo $score_distribution['limited'] ?? 0; ?></span>
                    </div>
                    <div class="dist-item">
                        <span class="dist-label weak">Weak</span>
                        <span class="dist-range">0.0-4.9</span>
                        <div class="dist-bar-wrap"><div class="dist-bar weak" style="width: <?php echo round(($score_distribution['weak'] / $total_for_dist) * 100); ?>%;"></div></div>
                        <span class="dist-count"><?php echo $score_distribution['weak'] ?? 0; ?></span>
                    </div>
                </div>

                <!-- Filter and Search -->
                <div class="content-card">
                    <div class="section-title">
                        <i class="fas fa-filter text-info"></i>
                        Filter & Search
                    </div>
                    <form method="GET" class="row g-3 filter-form">
                        <div class="col-md-3">
                            <label class="form-label">Search</label>
                            <input type="text" name="search" class="form-control"
                                value="<?php echo htmlspecialchars($search); ?>"
                                placeholder="Name, username, or session...">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">Score Level</label>
                            <select name="filter_score" class="form-select">
                                <option value="">All Levels</option>
                                <option value="excellent" <?php echo $filter_score == 'excellent' ? 'selected' : ''; ?>>Excellent (8.0+)</option>
                                <option value="good" <?php echo $filter_score == 'good' ? 'selected' : ''; ?>>Good (7.0-7.9)</option>
                                <option value="fair" <?php echo $filter_score == 'fair' ? 'selected' : ''; ?>>Fair (6.0-6.9)</option>
                                <option value="limited" <?php echo $filter_score == 'limited' ? 'selected' : ''; ?>>Limited (5.0-5.9)</option>
                                <option value="weak" <?php echo $filter_score == 'weak' ? 'selected' : ''; ?>>Weak (0.0-4.9)</option>
                            </select>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">Date</label>
                            <input type="date" name="filter_date" class="form-control"
                                value="<?php echo htmlspecialchars($filter_date); ?>">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">&nbsp;</label>
                            <div class="d-flex gap-2">
                                <button type="submit" class="btn btn-primary rounded-pill px-3">
                                    <i class="fas fa-search me-1"></i>Filter
                                </button>
                                <a href="test_results.php" class="btn btn-outline-secondary rounded-pill px-3">
                                    <i class="fas fa-times me-1"></i>Clear
                                </a>
                            </div>
                        </div>
                    </form>
                </div>

                <!-- Results Table -->
                <div class="content-card p-0 overflow-hidden">
                    <div class="table-head">
                        <h6><i class="fas fa-list me-2"></i>Test Results</h6>
                        <span class="table-count">Showing <?php echo $results->num_rows; ?> of <?php echo $total_results; ?> results</span>
                    </div>

                    <div class="table-responsive">
                        <table class="table-custom">
                            <thead>
                                <tr>
                                    <th>Student</th>
                                    <th>Overall Band</th>
                                    <th>Level</th>
                                    <th>Section Bands</th>
                                    <th>Listening / Reading Correct</th>
                                    <th>Date</th>
                                    <th>Session</th>
                                    <th class="text-end">Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php while ($result = $results->fetch_assoc()):
                                    $overallBand = (float)($result['overall_band_display'] ?? 0);
                                    $level = getScoreLevel($overallBand);
                                    $levelClass = strtolower($level[0]);
                                    ?>
                                    <tr>
                                        <td data-label="Student">
                                            <div class="cell-strong"><?php echo htmlspecialchars($result['full_name']); ?></div>
                                            <div class="cell-sub">@<?php echo htmlspecialchars($result['username']); ?></div>
                                        </td>
                                        <td data-label="Overall Band">
                                            <span class="score-pill <?php echo $levelClass; ?>">
                                                <?php echo number_format($overallBand, 1); ?>
                                            </span>
                                        </td>
                                        <td data-label="Level">
                                            <span class="level-badge bg-<?php echo $level[1]; ?> bg-opacity-10 text-<?php echo $level[1]; ?>">
                                                <?php echo $level[0]; ?>
                                            </span>
                                        </td>
                                        <td data-label="Section Bands">
                                            <div class="section-scores">
                                                <span class="label">L</span> <?php echo number_format((float)($result['listening_band_display'] ?? 0), 1); ?><br>
                                                <span class="label">R</span> <?php echo number_format((float)($result['reading_band_display'] ?? 0), 1); ?><br>
                                                <span class="label">W</span> <?php echo number_format((float)($result['writing_band_display'] ?? 0), 1); ?><br>
                                                <span class="label">S</span> <?php echo number_format((float)($result['speaking_band_display'] ?? 0), 1); ?>
                                            </div>
                                        </td>
                                        <td data-label="Listening / Reading Correct">
                                            <div class="section-scores">
                                                <span class="label">L</span> <?php echo (int)($result['listening_correct_display'] ?? 0); ?>/40<br>
                                                <span class="label">R</span> <?php echo (int)($result['reading_correct_display'] ?? 0); ?>/40
                                            </div>
                                        </td>
                                        <td data-label="Date">
                                            <div class="cell-date"><?php echo date('M j, Y', strtotime($result['completed_at'])); ?></div>
                                            <div class="cell-sub"><?php echo date('g:i A', strtotime($result['completed_at'])); ?></div>
                                        </td>
                                        <td data-label="Session">
                                            <code class="session-code">
                                                <?php echo htmlspecialchars(substr($result['test_session'], -8)); ?>
                                            </code>
                                        </td>
                                        <td class="text-end" data-label="Actions">
                                            <div class="d-flex gap-1 justify-content-end">
                                                <a href="view_result.php?id=<?php echo $result['id']; ?>"
                                                    class="btn-icon" title="View Details">
                                                    <i class="fas fa-eye"></i>
                                                </a>
                                                <a href="?delete=<?php echo $result['id']; ?>" class="btn-icon delete"
                                                    onclick="return confirm('Delete this test result?')" title="Delete">
                                                    <i class="fas fa-trash"></i>
                                                </a>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endwhile; ?>

                                <?php if ($results->num_rows === 0): ?>
                                    <tr>
                                        <td colspan="8" class="adm-empty">
                                            <div>
                                                <i class="fas fa-inbox fa-2x mb-3 d-block"></i>
                                                <p class="mb-0 fw-medium">No test results found</p>
                                                <p class="small mb-0">Try adjusting your search or filters</p>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>

                    <!-- Pagination -->
                    <?php if ($total_pages > 1): ?>
                        <div class="px-4 py-3 border-top d-flex justify-content-center">
                            <nav aria-label="Results pagination">
                                <ul class="pagination mb-0">
                                    <?php if ($page > 1): ?>
                                        <li class="page-item">
                                            <a class="page-link"
                                                href="?page=<?php echo $page - 1; ?>&search=<?php echo urlencode($search); ?>&filter_score=<?php echo $filter_score; ?>&filter_date=<?php echo $filter_date; ?>">
                                                <i class="fas fa-chevron-left"></i>
                                            </a>
                                        </li>
                                    <?php endif; ?>

                                    <?php for ($i = max(1, $page - 2); $i <= min($total_pages, $page + 2); $i++): ?>
                                        <li class="page-item <?php echo $i == $page ? 'active' : ''; ?>">
                                            <a class="page-link"
                                                href="?page=<?php echo $i; ?>&search=<?php echo urlencode($search); ?>&filter_score=<?php echo $filter_score; ?>&filter_date=<?php echo $filter_date; ?>"><?php echo $i; ?></a>
                                        </li>
                                    <?php endfor; ?>

                                    <?php if ($page < $total_pages): ?>
                                        <li class="page-item">
                                            <a class="page-link"
                                                href="?page=<?php echo $page + 1; ?>&search=<?php echo urlencode($search); ?>&filter_score=<?php echo $filter_score; ?>&filter_date=<?php echo $filter_date; ?>">
                                                <i class="fas fa-chevron-right"></i>
                                            </a>
                                        </li>
                                    <?php endif; ?>
                                </ul>
                            </nav>
                        </div>
                    <?php endif; ?>
                </div>

            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>