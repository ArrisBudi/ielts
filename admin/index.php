<?php
session_start();
require_once '../includes/config.php';
require_once '../includes/settings.php';
require_once '../includes/test_helper.php';

// Check if user is logged in and is admin
if (!isset($_SESSION['user_id']) || !isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
    header("Location: login.php");
    exit();
}

$website_title = getWebsiteTitle();

// Get statistics
$stats = [];

// IELTS Listening questions
$result = $conn->query("SELECT COUNT(*) as total FROM ielts_listening_questions WHERE status = 'active'");
$stats['listening'] = $result ? $result->fetch_assoc()['total'] : 0;

// IELTS Reading questions
$result = $conn->query("SELECT COUNT(*) as total FROM ielts_reading_questions WHERE status = 'active'");
$stats['reading'] = $result ? $result->fetch_assoc()['total'] : 0;

// IELTS Writing prompts
$result = $conn->query("SELECT COUNT(*) as total FROM ielts_writing_prompts WHERE status = 'active'");
$stats['writing'] = $result ? $result->fetch_assoc()['total'] : 0;

// IELTS Speaking prompts
$result = $conn->query("SELECT COUNT(*) as total FROM ielts_speaking_prompts WHERE status = 'active'");
$stats['speaking'] = $result ? $result->fetch_assoc()['total'] : 0;

// Total users
$result = $conn->query("SELECT COUNT(*) as total FROM users WHERE role = 'student'");
$stats['users'] = $result ? $result->fetch_assoc()['total'] : 0;

// Total tests taken
$result = $conn->query("SELECT COUNT(*) as total FROM test_results");
$stats['tests'] = $result ? $result->fetch_assoc()['total'] : 0;

// Recent test results
$recent_tests = $conn->query("
    SELECT tr.*, u.full_name, u.username
    FROM test_results tr
    JOIN users u ON tr.id_user = u.id_user
    ORDER BY tr.completed_at DESC
    LIMIT 10
");
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Dashboard — <?php echo htmlspecialchars($website_title); ?></title>
    <?php if (function_exists('getFaviconHTML')) echo getFaviconHTML(); ?>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <link href="../includes/ielts-theme.css" rel="stylesheet">
    <?php include __DIR__ . "/../includes/theme_loader.php"; ?>
    <style>
        /* Hallmark · pre-emit critique: P4 H5 E4 S4 R5 V4
         * genre: editorial operations board · theme: existing IELTS tokens (preserved)
         * responsive: verified target 320 / 375 / 414 / 768 / 1100
         */
        html, body { overflow-x: clip; }

        .admin-dash {
            --dash-surface: var(--bg-card);
            --dash-line: var(--border-color);
            --dash-line-soft: var(--border-light);
            --dash-ink: var(--gray-900);
            --dash-ink-2: var(--gray-600);
            --dash-muted: var(--gray-500);
            --dash-faint: var(--gray-400);
            --dash-accent: var(--ielts-primary-strong);
            --dash-accent-hover: var(--ielts-primary-strong-hover);
            --dash-on-dark: var(--bg-card);
            --dash-on-dark-soft: rgba(255, 255, 255, 0.72);
            --dash-radius: var(--radius-lg);
            --dash-listening-ink: #1D4ED8;
            --dash-reading-ink: #047857;
            --dash-writing-ink: #6D28D9;
            --dash-speaking-ink: #B45309;
            --dash-band-8: var(--band-expert);
            --dash-band-7: var(--ielts-primary-strong);
            --dash-band-6: var(--band-good);
            --dash-band-5: var(--band-competent);
            --dash-band-4: #EA580C;
            --dash-band-low: var(--band-limited);
            padding: 2rem 2.25rem 2.75rem;
            max-width: 100%;
        }

        /* ---- Header ---- */
        .dash-head {
            display: flex;
            align-items: flex-end;
            justify-content: space-between;
            gap: 1.25rem;
            flex-wrap: wrap;
            margin-bottom: 1.5rem;
        }
        .dash-eyebrow {
            margin: 0 0 0.35rem;
            font-size: 0.7rem;
            font-weight: 700;
            letter-spacing: 0.14em;
            text-transform: uppercase;
            color: var(--dash-accent);
        }
        .dash-title {
            font-family: var(--font-display);
            font-size: clamp(1.7rem, 3vw, 2.1rem);
            font-weight: 800;
            letter-spacing: -0.02em;
            line-height: 1.05;
            color: var(--dash-ink);
            margin: 0;
        }
        .dash-sub {
            margin: 0.5rem 0 0;
            color: var(--dash-muted);
            font-size: 0.9rem;
        }
        .dash-sub strong { color: var(--dash-ink-2); font-weight: 700; }
        .dash-date {
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            padding: 0.55rem 0.95rem;
            border: 1px solid var(--dash-line);
            background: var(--dash-surface);
            border-radius: var(--radius-pill);
            font-size: 0.8rem;
            font-weight: 600;
            color: var(--dash-ink-2);
            white-space: nowrap;
        }
        .dash-date i { color: var(--dash-accent); }

        /* ---- Layout ---- */
        .dash-grid {
            display: grid;
            grid-template-columns: minmax(0, 1fr) 320px;
            gap: 1.25rem;
            align-items: start;
        }
        .dash-main, .dash-rail { display: flex; flex-direction: column; gap: 1.25rem; min-width: 0; }

        /* ---- Hero ledger ---- */
        .dash-hero {
            display: grid;
            grid-template-columns: minmax(0, 0.9fr) minmax(0, 1.4fr);
            background: var(--dash-surface);
            border: 1px solid var(--dash-line);
            border-radius: var(--dash-radius);
            overflow: hidden;
        }
        .dash-hero-primary {
            padding: 1.6rem 1.5rem 1.5rem;
            background: var(--ielts-navy);
            color: var(--dash-on-dark);
            display: flex;
            flex-direction: column;
            justify-content: center;
        }
        .dash-hero-kicker {
            margin: 0 0 0.3rem;
            font-size: 0.68rem;
            font-weight: 700;
            letter-spacing: 0.14em;
            text-transform: uppercase;
            color: var(--dash-on-dark-soft);
        }
        .dash-big {
            margin: 0;
            font-family: var(--font-display);
            font-size: clamp(2.8rem, 5.5vw, 4rem);
            font-weight: 800;
            letter-spacing: -0.03em;
            line-height: 0.95;
            font-variant-numeric: tabular-nums;
        }
        .dash-hero-note {
            margin: 0.65rem 0 0;
            font-size: 0.8rem;
            color: var(--dash-on-dark-soft);
        }
        .dash-banks {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
        }
        .dash-bank {
            display: flex;
            align-items: center;
            gap: 0.8rem;
            padding: 1.05rem 1.15rem;
            border-bottom: 1px solid var(--dash-line-soft);
            border-right: 1px solid var(--dash-line-soft);
            min-width: 0;
        }
        .dash-bank:nth-child(2n) { border-right: none; }
        .dash-bank:nth-last-child(-n+2) { border-bottom: none; }
        .dash-bank-icon {
            width: 38px;
            height: 38px;
            border-radius: 10px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 0.9rem;
            flex: 0 0 auto;
        }
        .dash-bank-label {
            margin: 0 0 0.1rem;
            font-size: 0.66rem;
            font-weight: 700;
            letter-spacing: 0.09em;
            text-transform: uppercase;
            color: var(--dash-faint);
        }
        .dash-bank-value {
            margin: 0;
            font-family: var(--font-display);
            font-size: 1.2rem;
            font-weight: 700;
            line-height: 1.1;
            color: var(--dash-ink);
            font-variant-numeric: tabular-nums;
        }
        .dash-bank.is-listening .dash-bank-icon { background: var(--section-listening-bg); color: var(--dash-listening-ink); }
        .dash-bank.is-reading .dash-bank-icon { background: var(--section-reading-bg); color: var(--dash-reading-ink); }
        .dash-bank.is-writing .dash-bank-icon { background: var(--section-writing-bg); color: var(--dash-writing-ink); }
        .dash-bank.is-speaking .dash-bank-icon { background: var(--section-speaking-bg); color: var(--dash-speaking-ink); }

        /* ---- Cards ---- */
        .dash-card {
            background: var(--dash-surface);
            border: 1px solid var(--dash-line);
            border-radius: var(--dash-radius);
            overflow: hidden;
        }
        .dash-card-pad { padding: 1.2rem 1.35rem 1.35rem; }
        .dash-card-head {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 1rem;
            padding: 1.15rem 1.35rem 1rem;
        }
        .dash-card-title {
            margin: 0;
            font-family: var(--font-display);
            font-size: 1.05rem;
            font-weight: 700;
            letter-spacing: -0.01em;
            color: var(--dash-ink);
        }
        .dash-card-sub { margin: 0.2rem 0 0; font-size: 0.78rem; color: var(--dash-muted); }
        .dash-link {
            display: inline-flex;
            align-items: center;
            gap: 0.35rem;
            padding: 0.25rem 0.4rem;
            border-radius: 6px;
            font-size: 0.8rem;
            font-weight: 700;
            color: var(--dash-accent);
            text-decoration: none;
            white-space: nowrap;
        }
        .dash-link:hover { color: var(--dash-accent-hover); }
        .dash-link:focus-visible { outline: 2px solid var(--dash-accent); outline-offset: 2px; }

        /* ---- Recent table ---- */
        .dash-table-wrap { border-top: 1px solid var(--dash-line-soft); }
        .dash-table { width: 100%; border-collapse: collapse; }
        .dash-table th {
            text-align: left;
            padding: 0.7rem 1.35rem;
            font-size: 0.66rem;
            font-weight: 700;
            letter-spacing: 0.09em;
            text-transform: uppercase;
            color: var(--dash-faint);
            white-space: nowrap;
        }
        .dash-table td {
            padding: 0.8rem 1.35rem;
            border-top: 1px solid var(--dash-line-soft);
            vertical-align: middle;
            font-size: 0.85rem;
            color: var(--dash-ink-2);
        }
        .dash-table tbody tr:hover td { background: var(--gray-50); }
        .dash-student { display: flex; align-items: center; gap: 0.7rem; min-width: 0; }
        .dash-monogram {
            width: 34px;
            height: 34px;
            border-radius: 10px;
            background: var(--ielts-primary-subtle);
            color: var(--dash-accent);
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 0.72rem;
            font-weight: 800;
            flex: 0 0 auto;
        }
        .dash-student-name {
            font-weight: 700;
            font-size: 0.85rem;
            color: var(--dash-ink);
            line-height: 1.25;
            overflow-wrap: anywhere;
            min-width: 0;
        }
        .dash-student-handle { display: block; font-size: 0.7rem; font-weight: 500; color: var(--dash-faint); }
        .dash-band {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-width: 2.5rem;
            padding: 0.34rem 0.55rem;
            border-radius: 8px;
            font-family: var(--font-display);
            font-size: 0.84rem;
            font-weight: 700;
            line-height: 1;
            color: var(--dash-on-dark);
            font-variant-numeric: tabular-nums;
        }
        .dash-band.b8 { background: var(--dash-band-8); }
        .dash-band.b7 { background: var(--dash-band-7); }
        .dash-band.b6 { background: var(--dash-band-6); }
        .dash-band.b5 { background: var(--dash-band-5); }
        .dash-band.b4 { background: var(--dash-band-4); }
        .dash-band.blow { background: var(--dash-band-low); }
        .dash-sections { display: flex; gap: 0.35rem; flex-wrap: wrap; }
        .dash-sec {
            display: inline-flex;
            align-items: center;
            gap: 0.28rem;
            padding: 0.2rem 0.42rem;
            border-radius: 6px;
            font-size: 0.72rem;
            font-weight: 700;
            font-variant-numeric: tabular-nums;
            white-space: nowrap;
        }
        .dash-sec.is-l { background: var(--section-listening-bg); color: var(--dash-listening-ink); }
        .dash-sec.is-r { background: var(--section-reading-bg); color: var(--dash-reading-ink); }
        .dash-sec.is-w { background: var(--section-writing-bg); color: var(--dash-writing-ink); }
        .dash-sec.is-s { background: var(--section-speaking-bg); color: var(--dash-speaking-ink); }
        .dash-when { font-size: 0.8rem; font-weight: 600; color: var(--dash-ink-2); white-space: nowrap; }
        .dash-when small { display: block; font-size: 0.7rem; font-weight: 500; color: var(--dash-faint); }
        .dash-empty { padding: 2.5rem 1.35rem; text-align: center; color: var(--dash-faint); }
        .dash-empty i { display: block; margin-bottom: 0.6rem; font-size: 1.5rem; opacity: 0.35; }
        .dash-empty p { margin: 0; font-size: 0.85rem; }

        /* ---- Rail ---- */
        .dash-actions { list-style: none; margin: 0.85rem 0 0; padding: 0; display: flex; flex-direction: column; gap: 0.3rem; }
        .dash-action {
            display: flex;
            align-items: center;
            gap: 0.7rem;
            padding: 0.48rem 0.5rem;
            border-radius: 10px;
            border: 1px solid transparent;
            text-decoration: none;
            color: var(--dash-ink);
            transition: background 0.15s var(--ease-out), border-color 0.15s var(--ease-out);
        }
        .dash-action:hover { background: var(--gray-50); border-color: var(--dash-line-soft); }
        .dash-action:focus-visible { outline: 2px solid var(--dash-accent); outline-offset: 2px; }
        .dash-action-icon {
            width: 32px;
            height: 32px;
            border-radius: 9px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 0.8rem;
            flex: 0 0 auto;
        }
        .dash-action-label {
            font-size: 0.85rem;
            font-weight: 600;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }
        .dash-action-chevron { margin-left: auto; font-size: 0.62rem; color: var(--dash-faint); }
        .dash-action.is-listening .dash-action-icon { background: var(--section-listening-bg); color: var(--dash-listening-ink); }
        .dash-action.is-reading .dash-action-icon { background: var(--section-reading-bg); color: var(--dash-reading-ink); }
        .dash-action.is-writing .dash-action-icon { background: var(--section-writing-bg); color: var(--dash-writing-ink); }
        .dash-action.is-speaking .dash-action-icon { background: var(--section-speaking-bg); color: var(--dash-speaking-ink); }
        .dash-action.is-users .dash-action-icon { background: var(--ielts-primary-subtle); color: var(--dash-accent); }

        .dash-facts { margin: 0.85rem 0 0; padding: 0; }
        .dash-fact {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 1rem;
            padding: 0.6rem 0;
            border-top: 1px solid var(--dash-line-soft);
        }
        .dash-fact:first-child { border-top: none; padding-top: 0; }
        .dash-fact dt { margin: 0; font-size: 0.79rem; font-weight: 500; color: var(--dash-muted); }
        .dash-fact dd { margin: 0; font-size: 0.82rem; font-weight: 700; color: var(--dash-ink); font-variant-numeric: tabular-nums; white-space: nowrap; }
        .dash-live { display: inline-flex; align-items: center; gap: 0.4rem; color: var(--band-expert); }
        .dash-live-dot { width: 7px; height: 7px; border-radius: 50%; background: var(--band-expert); box-shadow: 0 0 0 3px var(--section-reading-bg); }

        /* ---- Responsive ---- */
        @media (max-width: 1100px) {
            .dash-grid { grid-template-columns: minmax(0, 1fr); }
            .dash-rail { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); align-items: start; }
        }
        @media (max-width: 820px) {
            .admin-dash { padding: 1.25rem 1rem 2rem; }
            .dash-hero { grid-template-columns: minmax(0, 1fr); }
            .dash-hero-primary { padding: 1.35rem 1.25rem; }
        }
        @media (max-width: 680px) {
            .dash-rail { grid-template-columns: minmax(0, 1fr); }
        }
        @media (max-width: 640px) {
            .dash-table { display: block; }
            .dash-table thead { display: none; }
            .dash-table tbody, .dash-table tr, .dash-table td { display: block; width: 100%; }
            .dash-table tr { padding: 0.85rem 1.1rem; border-top: 1px solid var(--dash-line-soft); }
            .dash-table tr:first-child { border-top: none; }
            .dash-table td {
                display: flex;
                align-items: center;
                justify-content: space-between;
                gap: 1rem;
                padding: 0.28rem 0;
                border: none;
            }
            .dash-table td::before {
                content: attr(data-label);
                font-size: 0.64rem;
                font-weight: 700;
                letter-spacing: 0.08em;
                text-transform: uppercase;
                color: var(--dash-faint);
            }
            .dash-table td.dash-td-student::before { content: none; }
            .dash-cell-empty { display: none; }
            .dash-banks { grid-template-columns: minmax(0, 1fr); }
            .dash-bank { border-right: none; }
            .dash-bank:last-child { border-bottom: none; }
        }
        @media (prefers-reduced-motion: reduce) {
            .dash-action, .dash-link { transition: none; }
        }
    </style>
</head>
<body>
    <div class="container-fluid p-0">
        <div class="row g-0">
            <?php include 'sidebar.php'; ?>

            <main class="col-md-10 offset-md-2 main-content admin-dash">
                <header class="dash-head">
                    <div>
                        <p class="dash-eyebrow">Operations overview</p>
                        <h1 class="dash-title">Admin Dashboard</h1>
                        <p class="dash-sub">Welcome back, <strong><?php echo htmlspecialchars($_SESSION['full_name'] ?? 'Admin'); ?></strong>. Here is your academy snapshot.</p>
                    </div>
                    <span class="dash-date">
                        <i class="far fa-calendar-alt" aria-hidden="true"></i>
                        <?php echo date('l, F j, Y'); ?>
                    </span>
                </header>

                <div class="dash-grid">
                    <div class="dash-main">
                        <!-- Primary ledger -->
                        <section class="dash-hero" aria-labelledby="dash-hero-kicker">
                            <div class="dash-hero-primary">
                                <p class="dash-hero-kicker" id="dash-hero-kicker">Tests completed</p>
                                <p class="dash-big"><?php echo number_format((int)$stats['tests']); ?></p>
                                <p class="dash-hero-note"><?php echo number_format((int)$stats['users']); ?> students registered</p>
                            </div>
                            <div class="dash-banks" aria-label="Active question bank">
                                <div class="dash-bank is-listening">
                                    <span class="dash-bank-icon"><i class="fas fa-headphones" aria-hidden="true"></i></span>
                                    <div>
                                        <p class="dash-bank-label">Listening</p>
                                        <p class="dash-bank-value"><?php echo number_format((int)$stats['listening']); ?></p>
                                    </div>
                                </div>
                                <div class="dash-bank is-reading">
                                    <span class="dash-bank-icon"><i class="fas fa-book-open" aria-hidden="true"></i></span>
                                    <div>
                                        <p class="dash-bank-label">Reading</p>
                                        <p class="dash-bank-value"><?php echo number_format((int)$stats['reading']); ?></p>
                                    </div>
                                </div>
                                <div class="dash-bank is-writing">
                                    <span class="dash-bank-icon"><i class="fas fa-pen-nib" aria-hidden="true"></i></span>
                                    <div>
                                        <p class="dash-bank-label">Writing prompts</p>
                                        <p class="dash-bank-value"><?php echo number_format((int)$stats['writing']); ?></p>
                                    </div>
                                </div>
                                <div class="dash-bank is-speaking">
                                    <span class="dash-bank-icon"><i class="fas fa-microphone" aria-hidden="true"></i></span>
                                    <div>
                                        <p class="dash-bank-label">Speaking topics</p>
                                        <p class="dash-bank-value"><?php echo number_format((int)$stats['speaking']); ?></p>
                                    </div>
                                </div>
                            </div>
                        </section>

                        <!-- Recent attempts -->
                        <section class="dash-card" aria-labelledby="dash-recent-title">
                            <div class="dash-card-head">
                                <div>
                                    <h2 class="dash-card-title" id="dash-recent-title">Recent attempts</h2>
                                    <p class="dash-card-sub">Latest completed test results</p>
                                </div>
                                <a class="dash-link" href="test_results.php">View all <span aria-hidden="true">&rarr;</span></a>
                            </div>

                            <?php if ($recent_tests && $recent_tests->num_rows > 0): ?>
                            <div class="dash-table-wrap">
                                <table class="dash-table">
                                    <thead>
                                        <tr>
                                            <th scope="col">Student</th>
                                            <th scope="col">Overall</th>
                                            <th scope="col">Sections</th>
                                            <th scope="col">Completed</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php while ($test = $recent_tests->fetch_assoc()): ?>
                                            <?php
                                            $lb = $test['listening_band'] ?? calculateListeningBand($test['listening_score'] ?? 0);
                                            $rb = $test['reading_band'] ?? calculateReadingBand($test['reading_score'] ?? 0);
                                            $wb = $test['writing_band'] ?? 0;
                                            $sb = $test['speaking_band'] ?? 0;
                                            $ob = $test['overall_band'] ?? roundToHalfBand(($lb + $rb + $wb + $sb) / 4);
                                            if ($ob >= 8.0) $bandClass = 'b8';
                                            elseif ($ob >= 7.0) $bandClass = 'b7';
                                            elseif ($ob >= 6.0) $bandClass = 'b6';
                                            elseif ($ob >= 5.0) $bandClass = 'b5';
                                            elseif ($ob >= 4.0) $bandClass = 'b4';
                                            else $bandClass = 'blow';
                                            $initials = strtoupper(substr(trim((string)($test['full_name'] ?? '')), 0, 2));
                                            ?>
                                            <tr>
                                                <td class="dash-td-student" data-label="Student">
                                                    <div class="dash-student">
                                                        <span class="dash-monogram" aria-hidden="true"><?php echo htmlspecialchars($initials !== '' ? $initials : '?'); ?></span>
                                                        <div>
                                                            <div class="dash-student-name"><?php echo htmlspecialchars($test['full_name']); ?></div>
                                                            <span class="dash-student-handle">@<?php echo htmlspecialchars($test['username']); ?></span>
                                                        </div>
                                                    </div>
                                                </td>
                                                <td data-label="Overall">
                                                    <span class="dash-band <?php echo $bandClass; ?>"><?php echo number_format((float)$ob, 1); ?></span>
                                                </td>
                                                <td data-label="Sections">
                                                    <div class="dash-sections">
                                                        <span class="dash-sec is-l">L <?php echo number_format((float)$lb, 1); ?></span>
                                                        <span class="dash-sec is-r">R <?php echo number_format((float)$rb, 1); ?></span>
                                                        <span class="dash-sec is-w">W <?php echo number_format((float)$wb, 1); ?></span>
                                                        <span class="dash-sec is-s">S <?php echo number_format((float)$sb, 1); ?></span>
                                                    </div>
                                                </td>
                                                <td data-label="Completed">
                                                    <span class="dash-when">
                                                        <?php echo date('M j, Y', strtotime($test['completed_at'])); ?>
                                                        <small><?php echo date('H:i', strtotime($test['completed_at'])); ?></small>
                                                    </span>
                                                </td>
                                            </tr>
                                        <?php endwhile; ?>
                                    </tbody>
                                </table>
                            </div>
                            <?php else: ?>
                            <div class="dash-empty">
                                <i class="fas fa-clipboard-list" aria-hidden="true"></i>
                                <p>No completed attempts yet.</p>
                            </div>
                            <?php endif; ?>
                        </section>
                    </div>

                    <aside class="dash-rail" aria-label="Shortcuts and system">
                        <section class="dash-card dash-card-pad" aria-labelledby="dash-workspace-title">
                            <h2 class="dash-card-title" id="dash-workspace-title">Workspace</h2>
                            <ul class="dash-actions">
                                <li>
                                    <a class="dash-action is-listening" href="manage_listening.php">
                                        <span class="dash-action-icon"><i class="fas fa-headphones" aria-hidden="true"></i></span>
                                        <span class="dash-action-label">Manage Listening</span>
                                        <i class="fas fa-chevron-right dash-action-chevron" aria-hidden="true"></i>
                                    </a>
                                </li>
                                <li>
                                    <a class="dash-action is-reading" href="manage_reading.php">
                                        <span class="dash-action-icon"><i class="fas fa-book-open" aria-hidden="true"></i></span>
                                        <span class="dash-action-label">Manage Reading</span>
                                        <i class="fas fa-chevron-right dash-action-chevron" aria-hidden="true"></i>
                                    </a>
                                </li>
                                <li>
                                    <a class="dash-action is-writing" href="manage_writing.php">
                                        <span class="dash-action-icon"><i class="fas fa-pen-nib" aria-hidden="true"></i></span>
                                        <span class="dash-action-label">Manage Writing</span>
                                        <i class="fas fa-chevron-right dash-action-chevron" aria-hidden="true"></i>
                                    </a>
                                </li>
                                <li>
                                    <a class="dash-action is-speaking" href="manage_speaking.php">
                                        <span class="dash-action-icon"><i class="fas fa-microphone" aria-hidden="true"></i></span>
                                        <span class="dash-action-label">Manage Speaking</span>
                                        <i class="fas fa-chevron-right dash-action-chevron" aria-hidden="true"></i>
                                    </a>
                                </li>
                                <li>
                                    <a class="dash-action is-users" href="users.php">
                                        <span class="dash-action-icon"><i class="fas fa-users-cog" aria-hidden="true"></i></span>
                                        <span class="dash-action-label">Manage Users</span>
                                        <i class="fas fa-chevron-right dash-action-chevron" aria-hidden="true"></i>
                                    </a>
                                </li>
                            </ul>
                        </section>

                        <section class="dash-card dash-card-pad" aria-labelledby="dash-system-title">
                            <h2 class="dash-card-title" id="dash-system-title">System</h2>
                            <dl class="dash-facts">
                                <div class="dash-fact">
                                    <dt>Status</dt>
                                    <dd><span class="dash-live"><span class="dash-live-dot" aria-hidden="true"></span>Online</span></dd>
                                </div>
                                <div class="dash-fact">
                                    <dt>Question bank</dt>
                                    <dd><?php echo number_format((int)$stats['listening'] + (int)$stats['reading'] + (int)$stats['writing'] + (int)$stats['speaking']); ?></dd>
                                </div>
                                <div class="dash-fact">
                                    <dt>PHP version</dt>
                                    <dd><?php echo htmlspecialchars(PHP_VERSION); ?></dd>
                                </div>
                            </dl>
                        </section>
                    </aside>
                </div>
            </main>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
