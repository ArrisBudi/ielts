<?php
/**
 * Practice Page - Choose section and micro-skill for focused practice
 */
session_start();
require_once '../includes/config.php';
require_once '../includes/settings.php';
require_once '../includes/test_helper.php';
require_once '../includes/skill_taxonomy.php';

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'student') {
    header("Location: ../login.php");
    exit();
}

$website_title = getWebsiteTitle();
$website_logo = getWebsiteLogo();

$weak_listening = 0;
$weak_reading = 0;
try {
    $weak_listening = getWeakQuestionCount($_SESSION['user_id'], 'listening');
    $weak_reading = getWeakQuestionCount($_SESSION['user_id'], 'reading');
} catch (Exception $e) {}
$total_weak = $weak_listening + $weak_reading;

$listening_skills = getListeningSkillTaxonomy();
$reading_skills = getReadingSkillTaxonomy();

$msg = $_GET['msg'] ?? '';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Practice Center - <?php echo htmlspecialchars($website_title); ?></title>
    <?php echo getFaviconHTML(); ?>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="../includes/ielts-theme.css" rel="stylesheet">
    <?php include __DIR__ . "/../includes/theme_loader.php"; ?>
    <style>
        .practice-hero {
            background: linear-gradient(135deg, #1e40af, #7c3aed); color: white;
            padding: 2.5rem; border-radius: 20px; margin-bottom: 2rem;
        }
        .practice-hero h1 { font-size: 1.75rem; font-weight: 800; margin-bottom: 0.5rem; }
        .practice-hero p { opacity: 0.9; margin: 0; }

        .weak-banner {
            background: linear-gradient(135deg, #fef3c7, #fde68a); border: 1px solid #f59e0b;
            border-radius: 16px; padding: 1.25rem 1.5rem; margin-bottom: 2rem;
            display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 1rem;
        }
        .weak-banner-text { display: flex; align-items: center; gap: 0.75rem; }
        .weak-banner-icon {
            width: 44px; height: 44px; background: #f59e0b; color: white; border-radius: 12px;
            display: flex; align-items: center; justify-content: center; font-size: 1.25rem;
        }

        .section-card {
            background: white; border-radius: 16px; border: 1px solid #e2e8f0; padding: 1.75rem;
            margin-bottom: 1.5rem; box-shadow: 0 4px 6px -1px rgba(0,0,0,0.05);
        }
        .section-header { display: flex; align-items: center; gap: 1rem; margin-bottom: 1.25rem; }
        .section-icon {
            width: 48px; height: 48px; border-radius: 12px; display: flex; align-items: center;
            justify-content: center; font-size: 1.25rem;
        }
        .section-title { font-size: 1.15rem; font-weight: 700; color: #1e293b; }
        .section-subtitle { font-size: 0.85rem; color: #64748b; }

        .skill-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(200px, 1fr)); gap: 0.75rem; }
        .skill-card {
            background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 12px; padding: 1rem;
            text-decoration: none; color: #374151; transition: all 0.2s; display: flex;
            flex-direction: column; gap: 0.4rem;
        }
        .skill-card:hover { border-color: #3b82f6; background: #eff6ff; transform: translateY(-2px); box-shadow: 0 4px 12px rgba(59,130,246,0.15); }
        .skill-name { font-weight: 600; font-size: 0.9rem; color: #1e293b; }
        .skill-desc { font-size: 0.75rem; color: #64748b; line-height: 1.4; }
        .skill-count { font-size: 0.7rem; color: #94a3b8; margin-top: auto; }

        .quick-start {
            display: flex; gap: 0.75rem; margin-bottom: 1.25rem; flex-wrap: wrap;
        }
        .quick-btn {
            padding: 0.5rem 1rem; border-radius: 10px; border: 1px solid #e2e8f0; background: white;
            color: #374151; font-weight: 600; font-size: 0.85rem; text-decoration: none;
            transition: all 0.2s; display: inline-flex; align-items: center; gap: 0.5rem;
        }
        .quick-btn:hover { border-color: #3b82f6; color: #1e40af; }
        .quick-btn.primary { background: #1e40af; color: white; border-color: #1e40af; }
        .quick-btn.primary:hover { background: #1d4ed8; }
    </style>
</head>
<body>
    <!-- Navbar -->
    <nav class="ielts-navbar">
        <div class="container">
            <a class="ielts-brand" href="../index.php">
                IELTS<span class="brand-accent"> Practice</span>
            </a>
            <div class="ielts-nav-links">
                <a href="index.php"><i class="fas fa-tachometer-alt"></i> Dashboard</a>
                <a href="practice.php" class="active"><i class="fas fa-brain"></i> Practice</a>
                <a href="packages.php"><i class="fas fa-box-open"></i> Packages</a>
                <a href="../logout.php"><i class="fas fa-sign-out-alt"></i> Logout</a>
            </div>
        </div>
    </nav>

    <div style="max-width:var(--max-w); margin:0 auto; padding:1.5rem; margin-top: 48px;">

        <?php if ($msg === 'no_questions'): ?>
            <div class="alert alert-warning"><i class="fas fa-exclamation-triangle me-2"></i>No questions available for that skill. Try a different one.</div>
        <?php endif; ?>

        <div class="practice-hero">
            <h1><i class="fas fa-brain me-2"></i>Practice Center</h1>
            <p>Choose a section and skill to practice. Get instant feedback on every question.</p>
        </div>

        <!-- Spaced Repetition Banner -->
        <?php if ($total_weak > 0): ?>
        <div class="weak-banner">
            <div class="weak-banner-text">
                <div class="weak-banner-icon"><i class="fas fa-redo-alt"></i></div>
                <div>
                    <div style="font-weight:700; color:#92400e;">Review Weak Areas</div>
                    <div style="font-size:0.85rem; color:#a16207;">
                        You have <strong><?php echo $total_weak; ?></strong> questions to review
                        (L: <?php echo $weak_listening; ?> | R: <?php echo $weak_reading; ?>)
                    </div>
                </div>
            </div>
            <div style="display:flex; gap:0.5rem; flex-wrap:wrap;">
                <?php if ($weak_listening > 0): ?>
                    <a href="learn.php?section=listening&start=1&mode=weak" class="quick-btn"><i class="fas fa-headphones"></i> Listening</a>
                <?php endif; ?>
                <?php if ($weak_reading > 0): ?>
                    <a href="learn.php?section=reading&start=1&mode=weak" class="quick-btn"><i class="fas fa-book-open"></i> Reading</a>
                <?php endif; ?>
            </div>
        </div>
        <?php endif; ?>

        <!-- Listening Section -->
        <div class="section-card">
            <div class="section-header">
                <div class="section-icon" style="background:#eff6ff; color:#3b82f6;">
                    <i class="fas fa-headphones"></i>
                </div>
                <div>
                    <div class="section-title">Listening Comprehension</div>
                    <div class="section-subtitle">Practice identifying key information from audio</div>
                </div>
            </div>
            <div class="quick-start">
                <a href="learn.php?section=listening&start=1&mode=practice" class="quick-btn primary">
                    <i class="fas fa-play"></i> Random Practice
                </a>
            </div>
            <div class="skill-grid">
                <?php foreach ($listening_skills as $key => $skill): ?>
                    <a href="learn.php?section=listening&skill=<?php echo $key; ?>&start=1&mode=practice" class="skill-card">
                        <div class="skill-name"><?php echo $skill['label']; ?></div>
                        <div class="skill-desc"><?php echo $skill['description']; ?></div>
                    </a>
                <?php endforeach; ?>
            </div>
        </div>

        <!-- Writing Section -->
        <div class="section-card">
            <div class="section-header">
                <div class="section-icon" style="background:#f3e8ff; color:#a855f7;">
                    <i class="fas fa-pen-nib"></i>
                </div>
                <div>
                    <div class="section-title">Writing Tasks</div>
                    <div class="section-subtitle">Practice essay writing and data description</div>
                </div>
            </div>
            <div class="quick-start">
                <a href="test.php?action=start&id=0&type=trial" class="quick-btn primary">
                    <i class="fas fa-play"></i> Start IELTS Practice
                </a>
            </div>
        </div>

        <!-- Reading Section -->
        <div class="section-card">
            <div class="section-header">
                <div class="section-icon" style="background:#dcfce7; color:#22c55e;">
                    <i class="fas fa-book-open"></i>
                </div>
                <div>
                    <div class="section-title">Reading Comprehension</div>
                    <div class="section-subtitle">Practice understanding academic passages</div>
                </div>
            </div>
            <div class="quick-start">
                <a href="learn.php?section=reading&start=1&mode=practice" class="quick-btn primary">
                    <i class="fas fa-play"></i> Random Practice
                </a>
            </div>
            <div class="skill-grid">
                <?php foreach ($reading_skills as $key => $skill): ?>
                    <a href="learn.php?section=reading&skill=<?php echo $key; ?>&start=1&mode=practice" class="skill-card">
                        <div class="skill-name"><?php echo $skill['label']; ?></div>
                        <div class="skill-desc"><?php echo $skill['description']; ?></div>
                    </a>
                <?php endforeach; ?>
            </div>
        </div>

        <!-- Speaking Section -->
        <div class="section-card">
            <div class="section-header">
                <div class="section-icon" style="background:#fef3c7; color:#f59e0b;">
                    <i class="fas fa-microphone"></i>
                </div>
                <div>
                    <div class="section-title">Speaking Prompts</div>
                    <div class="section-subtitle">Practice face-to-face interview topics</div>
                </div>
            </div>
            <div class="quick-start">
                <a href="test.php?action=start&id=0&type=trial" class="quick-btn primary">
                    <i class="fas fa-play"></i> Start IELTS Practice
                </a>
            </div>
        </div>
    </div>

    <footer style="background:var(--ielts-navy-dark); padding:2rem 0 1rem; margin-top:3rem;">
        <div class="container">
            <div style="border-top:1px solid rgba(255,255,255,0.1); padding-top:1rem;">
                <span style="color:rgba(255,255,255,0.4);font-size:0.75rem;">&copy; 2025 <?php echo htmlspecialchars($website_title); ?>. All rights reserved.</span>
            </div>
        </div>
    </footer>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
