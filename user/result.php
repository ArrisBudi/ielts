<?php
session_start();

// Refresh session activity
if (isset($_SESSION['LAST_ACTIVITY']) && (time() - $_SESSION['LAST_ACTIVITY'] > 1800)) {
    session_regenerate_id(true);
}
$_SESSION['LAST_ACTIVITY'] = time();

require_once '../includes/config.php';
require_once '../includes/settings.php';
require_once '../includes/test_helper.php';

// Auth Check
if (!isset($_SESSION['user_id']) || !isset($_SESSION['role']) || $_SESSION['role'] !== 'student') {
    header("Location: ../login.php");
    exit();
}

$website_title = getWebsiteTitle();

// Test Params
$test_type = $_GET['type'] ?? 'exam';
$trial_section = $_GET['section'] ?? null;
$test_session = $_GET['session'] ?? $_SESSION['test_session'] ?? null;

// Initialize scores
$listening_band = 0;
$reading_band = 0;
$writing_band = 0;
$speaking_band = 0;
$overall_band = 0;

function getExistingTestResults($test_session)
{
    global $conn;
    try {
        $stmt = $conn->prepare("SELECT * FROM test_results WHERE test_session = ?");
        $stmt->bind_param("s", $test_session);
        $stmt->execute();
        return $stmt->get_result()->fetch_assoc();
    } catch (Exception $e) {
        return null;
    }
}

if ($test_session) {
    $existing_results = getExistingTestResults($test_session);

    if ($existing_results) {
        // Load from DB
        $listening_band = $existing_results['listening_band'] ?? calculateListeningBand($existing_results['listening_score'] ?? 0);
        $reading_band = $existing_results['reading_band'] ?? calculateReadingBand($existing_results['reading_score'] ?? 0);
        $writing_band = $existing_results['writing_band'] ?? 0;
        $speaking_band = $existing_results['speaking_band'] ?? 0;
        $overall_band = $existing_results['overall_band'] ?? roundToHalfBand(($listening_band + $reading_band + $writing_band + $speaking_band) / 4);
    } else {
        // If results don't exist yet, we would ideally grade them here
        // For now, default to 0
        $overall_band = 0;
    }

    // Clear session if it matches the current test logic
    if (isset($_SESSION['test_session']) && $_SESSION['test_session'] === $test_session) {
        unset($_SESSION['test_session']);
        unset($_SESSION['test_start_time']);
        unset($_SESSION['test_type']);
        unset($_SESSION['current_section']);
        unset($_SESSION['section_start_time']);
    }
}

$level_info = getScoreLevel($overall_band);
$cefr = $level_info[1];
$level_desc = $level_info[0];

$band_color_class = getBandColorClass($overall_band);
$band_color_hex = getBandColor($overall_band);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Test Results - <?php echo htmlspecialchars($website_title); ?></title>
    <?php echo getHreflangTags(); ?>
    <?php if (function_exists('getFaviconHTML')) echo getFaviconHTML(); ?>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <link href="../includes/ielts-theme.css" rel="stylesheet">
    <?php include __DIR__ . "/../includes/theme_loader.php"; ?>
    <style>
        body {
            background-color: var(--bg-body);
            padding-bottom: 3rem;
            padding-top: 70px;
        }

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

        .container-result {
            max-width: 900px;
            margin: 0 auto;
            padding: 2rem 1.5rem;
        }

        .header {
            text-align: center;
            margin-bottom: 2rem;
        }

        .result-card {
            background: #fff;
            border-radius: var(--radius-2xl);
            box-shadow: var(--shadow-lg);
            border: 1px solid var(--border-color);
            overflow: hidden;
            margin-bottom: 2rem;
        }

        .score-top {
            background: linear-gradient(135deg, var(--ielts-navy-dark), var(--ielts-navy));
            color: white;
            padding: 3rem 2rem;
            text-align: center;
            position: relative;
        }

        .score-top::before {
            content: '';
            position: absolute;
            top: 0; left: 0; right: 0; bottom: 0;
            background: radial-gradient(circle at top right, rgba(200,16,46,0.3) 0%, transparent 60%);
            opacity: 0.5;
        }

        .big-score-container {
            position: relative;
            z-index: 1;
            display: inline-flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            width: 180px;
            height: 180px;
            border-radius: 50%;
            border: 8px solid rgba(255,255,255,0.15);
            background: rgba(255,255,255,0.05);
            margin-bottom: 1.5rem;
        }

        .big-score {
            font-size: 4.5rem;
            font-weight: 900;
            line-height: 1;
            font-family: var(--font-display);
        }

        .result-badge {
            background: rgba(255, 255, 255, 0.15);
            backdrop-filter: blur(8px);
            padding: 0.5rem 1.25rem;
            border-radius: 99px;
            font-size: 0.95rem;
            font-weight: 600;
            letter-spacing: 0.5px;
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            position: relative;
            z-index: 1;
        }

        .score-bottom {
            padding: 2.5rem;
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 1.5rem;
            border-bottom: 1px solid var(--border-light);
        }

        .section-score-box {
            text-align: center;
            padding: 1.25rem 1rem;
            background: var(--gray-50);
            border: 1px solid var(--border-color);
            border-radius: var(--radius-lg);
            transition: transform 0.2s;
        }

        .section-score-box:hover {
            transform: translateY(-3px);
            box-shadow: var(--shadow-sm);
        }

        .section-score-box i {
            font-size: 1.5rem;
            margin-bottom: 0.75rem;
        }

        .section-score-box.listening i { color: var(--section-listening); }
        .section-score-box.reading i { color: var(--section-reading); }
        .section-score-box.writing i { color: var(--section-writing); }
        .section-score-box.speaking i { color: var(--section-speaking); }

        .section-title {
            font-size: 0.8rem;
            font-weight: 700;
            color: var(--gray-500);
            text-transform: uppercase;
            letter-spacing: 0.05em;
            margin-bottom: 0.25rem;
        }

        .section-band {
            font-size: 1.8rem;
            font-weight: 800;
            font-family: var(--font-display);
            color: var(--gray-900);
        }

        .action-row {
            display: flex;
            gap: 1rem;
            padding: 1.5rem 2.5rem;
            background: #fff;
        }

        .btn-custom {
            flex: 1;
            padding: 0.85rem;
            border-radius: var(--radius-md);
            font-weight: 600;
            text-align: center;
            text-decoration: none;
            transition: all 0.2s;
        }

        .btn-dash {
            background: var(--gray-100);
            color: var(--gray-700);
            border: 1px solid var(--gray-200);
        }

        .btn-dash:hover {
            background: var(--gray-200);
            color: var(--gray-800);
        }

        @media (max-width: 768px) {
            .score-bottom { grid-template-columns: 1fr 1fr; gap: 1rem; }
            .action-row { flex-direction: column; padding: 1.5rem; }
            .score-top { padding: 2rem 1.5rem; }
        }
    </style>
</head>

<body>
    <!-- Navbar -->
    <nav class="dash-navbar">
        <div class="container">
            <a href="index.php" class="dash-brand">
                IELTS<span class="accent"> Practice</span>
            </a>
            <div>
                <a href="index.php" class="btn-ielts-ghost" style="padding: 0.4rem 0.85rem; font-size: 0.82rem; color: rgba(255,255,255,0.7) !important; border-color: rgba(255,255,255,0.2);">
                    <i class="fas fa-home me-1"></i> Dashboard
                </a>
            </div>
        </div>
    </nav>

    <div class="container-result">
        <div class="header">
            <h1 class="h3 fw-bold mb-2">
                <?php echo $test_type == 'trial' ? 'Practice Test Results' : 'Mock Test Results'; ?>
            </h1>
            <p class="text-muted" style="font-size: 0.9rem;">
                Session ID: #<?php echo substr($test_session ?? '', -6); ?> • <?php echo date('F j, Y'); ?>
            </p>
        </div>

        <div class="result-card">
            <div class="score-top">
                <h5 style="color:rgba(255,255,255,0.8);font-size:0.95rem;font-weight:600;margin-bottom:1.5rem;text-transform:uppercase;letter-spacing:1px;">Overall Band Score</h5>
                <div class="big-score-container">
                    <div class="big-score"><?php echo number_format($overall_band, 1); ?></div>
                </div>
                <div>
                    <div class="result-badge">
                        <i class="fas fa-certificate"></i>
                        <?php echo htmlspecialchars($level_desc); ?> (CEFR <?php echo htmlspecialchars($cefr); ?>)
                    </div>
                </div>
            </div>

            <div class="score-bottom">
                <div class="section-score-box listening">
                    <i class="fas fa-headphones"></i>
                    <div class="section-title">Listening</div>
                    <div class="section-band"><?php echo number_format($listening_band, 1); ?></div>
                </div>
                <div class="section-score-box reading">
                    <i class="fas fa-book-open"></i>
                    <div class="section-title">Reading</div>
                    <div class="section-band"><?php echo number_format($reading_band, 1); ?></div>
                </div>
                <div class="section-score-box writing">
                    <i class="fas fa-pen-nib"></i>
                    <div class="section-title">Writing</div>
                    <div class="section-band"><?php echo number_format($writing_band, 1); ?></div>
                </div>
                <div class="section-score-box speaking">
                    <i class="fas fa-microphone"></i>
                    <div class="section-title">Speaking</div>
                    <div class="section-band"><?php echo number_format($speaking_band, 1); ?></div>
                </div>
            </div>

            <div class="action-row">
                <a href="index.php" class="btn-custom btn-dash">
                    <i class="fas fa-arrow-left me-2"></i> Back to Dashboard
                </a>
                <a href="test.php?type=exam" class="btn-custom btn-ielts-primary" style="justify-content: center;">
                    <i class="fas fa-redo-alt me-2"></i> Take Another Test
                </a>
            </div>
        </div>
        
        <div class="text-center mt-4">
            <p style="color: var(--gray-500); font-size: 0.85rem;">
                This is an estimated band score based on your performance. It may not exactly reflect your true IELTS score under official testing conditions.
            </p>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
