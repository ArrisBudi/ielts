<?php
session_start();
require_once '../includes/config.php';
require_once '../includes/settings.php';
require_once '../includes/test_helper.php';

// Check if user is logged in and is student
if (!isset($_SESSION['user_id']) || !isset($_SESSION['role']) || $_SESSION['role'] !== 'student') {
    header("Location: ../login.php");
    exit();
}

// Fetch dynamic website settings
$website_title = getWebsiteTitle();
$website_logo = getWebsiteLogo();

// Simple demo data
$test_type = $_GET['type'] ?? 'exam';
$trial_section = $_GET['section'] ?? null;

// Demo scores
$listening_band = 7.5;
$reading_band = 7.0;
$writing_band = 6.5;
$speaking_band = 7.0;

// Calculate Overall Band
$overall_band = calculateOverallBand($listening_band, $reading_band, $writing_band, $speaking_band);

$level = getScoreLevel($overall_band);
$test_session = 'DEMO_' . $_SESSION['user_id'] . '_' . time();
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($website_title); ?> - Test Results</title>
    <?php echo getFaviconHTML(); ?>
    <?php echo getHreflangTags(); ?>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700;800&display=swap"
        rel="stylesheet">
    <link href="../includes/maroon-theme.css" rel="stylesheet">
    <?php include __DIR__ . "/../includes/theme_loader.php"; ?>

    <style>
        body {
            font-family: 'Poppins', sans-serif;
            background: linear-gradient(135deg, #ffffff 0%, #f8f9fa 100%);
            padding-top: 76px;
        }

        .result-container {
            background: #ffffff;
            border: 2px solid var(--primary, #2859bd);
            border-radius: 20px;
            padding: 3rem;
            box-shadow: 0 10px 30px rgba(0, 0, 0, 0.1);
            margin: 2rem 0;
        }

        .score-circle {
            width: 200px;
            height: 200px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto 2rem;
            background: linear-gradient(135deg, var(--primary, #2859bd) 0%, var(--primary-light, #4a7be0) 100%);
            color: #ffffff;
            font-size: 4rem;
            font-weight: bold;
            box-shadow: 0 10px 30px rgba(40, 89, 189, 0.3);
            border: 3px solid var(--primary-dark, #1a3c8a);
        }

        .section-score {
            background: #ffffff;
            border: 2px solid #e2e8f0;
            border-radius: 15px;
            padding: 1.5rem;
            margin-bottom: 1rem;
            border-left: 6px solid var(--primary, #2859bd);
            box-shadow: 0 4px 15px rgba(0, 0, 0, 0.05);
            transition: all 0.3s ease;
        }

        .section-score h5 { margin-bottom: 0.5rem; font-weight: 600; color: #1e293b; }
        .section-score .band-score { font-size: 2rem; font-weight: bold; color: var(--primary, #2859bd); }

        .exam-badge {
            background: linear-gradient(135deg, var(--primary, #2859bd), var(--primary-light, #4a7be0));
            color: #ffffff;
            padding: 0.5rem 1rem;
            border-radius: 20px;
            font-size: 0.9rem;
            font-weight: 600;
            border: 2px solid var(--primary-dark, #1a3c8a);
        }

        .certificate-section {
            background: linear-gradient(135deg, var(--primary, #2859bd) 0%, var(--primary-light, #4a7be0) 100%);
            color: #ffffff;
            border-radius: 15px;
            padding: 2rem;
            text-align: center;
            margin-top: 2rem;
            border: 2px solid var(--primary-dark, #1a3c8a);
        }

        .navbar {
            background: linear-gradient(135deg, var(--primary, #2859bd) 0%, var(--primary-light, #4a7be0) 100%) !important;
            box-shadow: 0 2px 15px rgba(0, 0, 0, 0.1);
            padding: 1rem 0;
        }

        .navbar-brand {
            color: #ffffff !important;
            font-weight: 600;
            font-size: 1.25rem;
            text-decoration: none;
        }

        .nav-link {
            color: rgba(255, 255, 255, 0.9) !important;
            font-weight: 500;
            transition: all 0.3s ease;
            padding: 0.5rem 1rem !important;
            border-radius: 8px;
            margin: 0 0.25rem;
            text-decoration: none;
            display: flex;
            align-items: center;
        }

        .nav-link:hover {
            color: #ffffff !important;
            background: rgba(255, 255, 255, 0.15);
            transform: translateY(-1px);
        }

        .btn-primary {
            background: linear-gradient(135deg, var(--primary, #2859bd), var(--primary-light, #4a7be0));
            border: 2px solid var(--primary, #2859bd);
            color: #ffffff;
            font-weight: 600;
            border-radius: 12px;
            padding: 12px 25px;
            transition: all 0.3s ease;
        }

        .btn-primary:hover {
            background: linear-gradient(135deg, var(--primary-light, #4a7be0), var(--primary-dark, #1a3c8a));
            color: #ffffff;
            transform: translateY(-2px);
        }

        .btn-light {
            background: #ffffff;
            border: 2px solid var(--primary, #2859bd);
            color: var(--primary, #2859bd);
            font-weight: 600;
            border-radius: 12px;
            padding: 12px 25px;
            transition: all 0.3s ease;
        }

        .btn-light:hover {
            background: var(--primary, #2859bd);
            color: #ffffff;
            transform: translateY(-2px);
        }

        .alert-info {
            background: #f8fafc;
            border: 2px solid var(--primary-light, #4a7be0);
            border-radius: 12px;
            color: var(--primary-dark, #1a3c8a);
        }
    </style>
</head>

<body>
    <!-- Navigation -->
    <nav class="navbar navbar-expand-lg navbar-light fixed-top">
        <div class="container">
            <a class="navbar-brand" href="../index.php">
                <?php if (!empty($website_logo) && file_exists('../' . $website_logo)): ?>
                    <img src="../<?php echo htmlspecialchars($website_logo); ?>" alt="Logo"
                        style="height: 40px; margin-right: 10px;">
                <?php else: ?>
                    <i class="fas fa-graduation-cap me-2"></i>
                <?php endif; ?>
                <?php echo htmlspecialchars($website_title); ?>
            </a>
            <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav">
                <span class="navbar-toggler-icon"></span>
            </button>
            <div class="collapse navbar-collapse" id="navbarNav">
                <ul class="navbar-nav ms-auto">
                    <li class="nav-item">
                        <a class="nav-link" href="../index.php"><i class="fas fa-home me-1"></i>Home</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="index.php"><i class="fas fa-tachometer-alt me-1"></i>Dashboard</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="profile.php"><i class="fas fa-user-cog me-1"></i>Profile</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="../logout.php"><i class="fas fa-sign-out-alt me-1"></i>Logout</a>
                    </li>
                </ul>
            </div>
        </div>
    </nav>

    <div class="container">
        <div class="result-container">
            <div class="text-center mb-4">
                <span class="exam-badge">
                    <i class="fas fa-certificate me-2"></i>Simulation Result • Predictive Score
                </span>

                <h1 class="mt-3">IELTS Academic Predicted Band</h1>
            </div>

            <!-- Full Exam Result -->
            <div class="text-center">
                <div class="score-circle">
                    <?php echo number_format($overall_band, 1); ?>
                </div>

                <h2>Overall Band: <?php echo number_format($overall_band, 1); ?></h2>
                <h4>
                    <span class="badge fs-6 bg-primary">
                        <?php echo $level[0]; ?> Level
                    </span>
                </h4>
                <p class="text-muted"><?php echo $level[1]; ?> CEFR</p>
            </div>

            <!-- Section Breakdown -->
            <div class="row mt-5">
                <div class="col-md-3 col-sm-6">
                    <div class="section-score" style="border-left-color: #3b82f6;">
                        <div class="text-center">
                            <h5><i class="fas fa-headphones text-primary me-2"></i>Listening</h5>
                            <div class="band-score"><?php echo number_format($listening_band, 1); ?></div>
                        </div>
                    </div>
                </div>

                <div class="col-md-3 col-sm-6">
                    <div class="section-score" style="border-left-color: #10b981;">
                        <div class="text-center">
                            <h5><i class="fas fa-book-open text-success me-2"></i>Reading</h5>
                            <div class="band-score" style="color:#10b981;"><?php echo number_format($reading_band, 1); ?></div>
                        </div>
                    </div>
                </div>

                <div class="col-md-3 col-sm-6">
                    <div class="section-score" style="border-left-color: #8b5cf6;">
                        <div class="text-center">
                            <h5><i class="fas fa-pen-nib me-2" style="color:#8b5cf6;"></i>Writing</h5>
                            <div class="band-score" style="color:#8b5cf6;"><?php echo number_format($writing_band, 1); ?></div>
                        </div>
                    </div>
                </div>
                
                <div class="col-md-3 col-sm-6">
                    <div class="section-score" style="border-left-color: #f59e0b;">
                        <div class="text-center">
                            <h5><i class="fas fa-microphone me-2" style="color:#f59e0b;"></i>Speaking</h5>
                            <div class="band-score" style="color:#f59e0b;"><?php echo number_format($speaking_band, 1); ?></div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Certificate Section -->
            <div class="certificate-section">
                <h3><i class="fas fa-certificate me-2"></i>Practice Completion Certificate</h3>
                <p>This acknowledges that <strong><?php echo htmlspecialchars($_SESSION['full_name']); ?></strong> has
                    completed a IELTS Academic-style practice session</p>
                <p><strong>Overall Band: <?php echo number_format($overall_band, 1); ?> / 9.0</strong></p>
                <p><strong>Proficiency Level: <?php echo $level[0]; ?></strong></p>
                <p><small>Test Session: <?php echo $test_session; ?> | Date: <?php echo date('F j, Y'); ?></small></p>
            </div>

            <!-- Interpretation -->
            <div class="alert alert-info mt-4">
                <h5><i class="fas fa-info-circle me-2"></i>IELTS Band Interpretation</h5>
                <div class="row">
                    <div class="col-md-6">
                        <ul class="list-unstyled">
                            <li><strong>Band 9.0:</strong> Expert User</li>
                            <li><strong>Band 8.0 - 8.5:</strong> Very Good User</li>
                            <li><strong>Band 7.0 - 7.5:</strong> Good User</li>
                        </ul>
                    </div>
                    <div class="col-md-6">
                        <ul class="list-unstyled">
                            <li><strong>Band 6.0 - 6.5:</strong> Competent User</li>
                            <li><strong>Band 5.0 - 5.5:</strong> Modest User</li>
                            <li><strong>Band < 5.0:</strong> Limited User</li>
                        </ul>
                    </div>
                </div>
                <p class="mb-0"><strong>Formula:</strong> Overall Band = Average of the four section bands (L+R+W+S)/4, rounded to the nearest 0.5</p>
            </div>

            <!-- Action Buttons -->
            <div class="text-center mt-4">
                <a href="index.php" class="btn btn-primary btn-lg me-3">
                    <i class="fas fa-home me-2"></i>Back to Dashboard
                </a>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
