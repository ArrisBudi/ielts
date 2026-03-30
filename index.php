<?php
session_start();
require_once 'includes/config.php';
require_once 'includes/settings.php';

$website_title = getWebsiteTitle();
$is_logged_in = isset($_SESSION['user_id']);
$user_role = $_SESSION['role'] ?? 'guest';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($website_title); ?> — Prepare with Confidence</title>
    <meta name="description" content="Practice for your IELTS Academic exam with realistic test simulations, band score tracking, and detailed performance analytics. Listening, Reading, Writing & Speaking practice.">
    <?php if (function_exists('getFaviconHTML')) echo getFaviconHTML(); ?>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <link href="includes/ielts-theme.css" rel="stylesheet">
    <?php include 'includes/theme_loader.php'; ?>
    <style>
        /* ===== HERO ===== */
        .hero-section {
            background: linear-gradient(135deg, var(--ielts-navy-dark) 0%, var(--ielts-navy) 45%, var(--ielts-primary) 100%);
            min-height: 92vh;
            display: flex;
            align-items: center;
            position: relative;
            overflow: hidden;
            padding-top: 80px;
        }
        .hero-section::before {
            content: '';
            position: absolute;
            top: -120px;
            right: -80px;
            width: 600px;
            height: 600px;
            background: radial-gradient(circle, rgba(200,16,46,0.2) 0%, transparent 70%);
            border-radius: 50%;
            animation: pulse 8s ease-in-out infinite;
        }
        .hero-section::after {
            content: '';
            position: absolute;
            bottom: -150px;
            left: -100px;
            width: 500px;
            height: 500px;
            background: radial-gradient(circle, rgba(212,168,67,0.1) 0%, transparent 70%);
            border-radius: 50%;
        }
        .hero-badge {
            display: inline-flex;
            align-items: center;
            gap: 0.4rem;
            background: rgba(255,255,255,0.12);
            backdrop-filter: blur(8px);
            border: 1px solid rgba(255,255,255,0.2);
            border-radius: 999px;
            padding: 0.4rem 1rem;
            font-size: 0.82rem;
            font-weight: 600;
            color: rgba(255,255,255,0.9);
            margin-bottom: 1.5rem;
        }
        .hero-badge i { color: var(--ielts-gold); }
        .hero-title {
            font-family: var(--font-display);
            font-size: 3.2rem;
            font-weight: 800;
            color: #fff;
            line-height: 1.15;
            letter-spacing: -0.03em;
            margin-bottom: 1.25rem;
        }
        .hero-title .accent { color: var(--ielts-gold-light); }
        .hero-subtitle {
            font-size: 1.15rem;
            color: rgba(255,255,255,0.8);
            max-width: 520px;
            line-height: 1.7;
            margin-bottom: 2rem;
        }
        .hero-cta { display: flex; gap: 0.75rem; flex-wrap: wrap; margin-bottom: 2.5rem; }
        .hero-stats {
            display: flex;
            gap: 2.5rem;
            padding-top: 1.5rem;
            border-top: 1px solid rgba(255,255,255,0.1);
        }
        .hero-stat-value {
            font-family: var(--font-display);
            font-size: 1.8rem;
            font-weight: 800;
            color: #fff;
        }
        .hero-stat-label {
            font-size: 0.82rem;
            color: rgba(255,255,255,0.6);
            margin-top: 0.1rem;
        }

        /* Hero right — Band illustration */
        .hero-visual {
            position: relative;
            z-index: 1;
        }
        .band-preview-card {
            background: rgba(255,255,255,0.08);
            backdrop-filter: blur(16px);
            border: 1px solid rgba(255,255,255,0.15);
            border-radius: var(--radius-2xl);
            padding: 2rem;
            animation: fadeInUp 1s 0.4s both;
        }
        .band-preview-title {
            font-size: 0.8rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.08em;
            color: rgba(255,255,255,0.6);
            margin-bottom: 1.25rem;
        }
        .band-main-score {
            text-align: center;
            margin-bottom: 1.5rem;
        }
        .band-main-score .number {
            font-family: var(--font-display);
            font-size: 4.5rem;
            font-weight: 900;
            color: #fff;
            line-height: 1;
        }
        .band-main-score .label {
            font-size: 0.85rem;
            color: rgba(255,255,255,0.55);
            font-weight: 600;
        }
        .band-breakdown {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 0.6rem;
        }
        .band-item {
            background: rgba(255,255,255,0.08);
            border-radius: var(--radius-md);
            padding: 0.65rem 0.75rem;
            display: flex;
            align-items: center;
            gap: 0.55rem;
        }
        .band-item-icon {
            width: 32px;
            height: 32px;
            border-radius: 8px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 0.85rem;
        }
        .band-item-name {
            font-size: 0.72rem;
            color: rgba(255,255,255,0.55);
            font-weight: 500;
        }
        .band-item-score {
            font-family: var(--font-display);
            font-size: 1.1rem;
            font-weight: 800;
            color: #fff;
        }

        /* ===== SECTIONS OVERVIEW ===== */
        .section-overview {
            padding: 5rem 0;
            background: var(--bg-body);
        }
        .section-tag {
            display: inline-flex;
            align-items: center;
            gap: 0.35rem;
            font-size: 0.78rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.08em;
            color: var(--ielts-primary);
            margin-bottom: 0.75rem;
        }
        .section-heading {
            font-family: var(--font-display);
            font-size: 2rem;
            font-weight: 800;
            color: var(--gray-900);
            margin-bottom: 0.5rem;
        }
        .section-desc {
            color: var(--gray-500);
            max-width: 520px;
            font-size: 1rem;
        }
        .test-section-card {
            background: #fff;
            border: 1px solid var(--border-color);
            border-radius: var(--radius-xl);
            padding: 1.75rem;
            height: 100%;
            transition: all 0.35s var(--ease-out);
            position: relative;
            overflow: hidden;
        }
        .test-section-card::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            height: 3px;
            opacity: 0;
            transition: opacity 0.3s;
        }
        .test-section-card:hover {
            transform: translateY(-4px);
            box-shadow: var(--shadow-lg);
        }
        .test-section-card:hover::before { opacity: 1; }
        .test-section-card.listening::before { background: var(--section-listening); }
        .test-section-card.reading::before { background: var(--section-reading); }
        .test-section-card.writing::before { background: var(--section-writing); }
        .test-section-card.speaking::before { background: var(--section-speaking); }
        .section-icon-box {
            width: 48px;
            height: 48px;
            border-radius: var(--radius-md);
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.25rem;
            margin-bottom: 1rem;
        }
        .test-section-card h4 {
            font-size: 1.15rem;
            font-weight: 700;
            margin-bottom: 0.4rem;
        }
        .test-section-card .meta {
            display: flex;
            gap: 1rem;
            margin-bottom: 0.75rem;
            font-size: 0.82rem;
            color: var(--gray-500);
        }
        .test-section-card .meta span {
            display: flex;
            align-items: center;
            gap: 0.3rem;
        }
        .test-section-card .description {
            font-size: 0.88rem;
            color: var(--gray-500);
            margin-bottom: 1rem;
            line-height: 1.6;
        }
        .question-types {
            display: flex;
            flex-wrap: wrap;
            gap: 0.35rem;
        }
        .question-types span {
            background: var(--gray-50);
            border: 1px solid var(--gray-200);
            border-radius: var(--radius-pill);
            padding: 0.2rem 0.55rem;
            font-size: 0.7rem;
            font-weight: 500;
            color: var(--gray-600);
        }

        /* ===== FEATURES ===== */
        .features-section {
            padding: 5rem 0;
            background: #fff;
        }
        .feature-card {
            text-align: center;
            padding: 2rem 1.5rem;
            border-radius: var(--radius-xl);
            transition: all 0.3s;
        }
        .feature-card:hover {
            background: var(--gray-50);
        }
        .feature-icon {
            width: 64px;
            height: 64px;
            border-radius: var(--radius-lg);
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.5rem;
            margin: 0 auto 1.25rem;
        }
        .feature-card h5 {
            font-weight: 700;
            font-size: 1.05rem;
            margin-bottom: 0.5rem;
        }
        .feature-card p {
            font-size: 0.88rem;
            color: var(--gray-500);
            line-height: 1.6;
        }

        /* ===== BAND SCALE ===== */
        .band-scale-section {
            padding: 5rem 0;
            background: linear-gradient(135deg, var(--ielts-navy-dark), var(--ielts-navy));
            color: #fff;
        }
        .band-scale-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(95px, 1fr));
            gap: 0.5rem;
        }
        .band-scale-item {
            text-align: center;
            padding: 1rem 0.5rem;
            border-radius: var(--radius-md);
            background: rgba(255,255,255,0.06);
            border: 1px solid rgba(255,255,255,0.08);
            transition: all 0.2s;
        }
        .band-scale-item:hover {
            background: rgba(255,255,255,0.12);
            transform: translateY(-2px);
        }
        .band-scale-item .score {
            font-family: var(--font-display);
            font-size: 1.5rem;
            font-weight: 800;
        }
        .band-scale-item .level {
            font-size: 0.65rem;
            opacity: 0.65;
            font-weight: 600;
            margin-top: 0.15rem;
        }

        /* ===== FAQ ===== */
        .faq-section {
            padding: 5rem 0;
            background: var(--bg-body);
        }
        .faq-item {
            background: #fff;
            border: 1px solid var(--border-color);
            border-radius: var(--radius-lg);
            margin-bottom: 0.75rem;
            overflow: hidden;
        }
        .faq-question {
            width: 100%;
            background: none;
            border: none;
            padding: 1.15rem 1.5rem;
            text-align: left;
            font-weight: 600;
            font-size: 0.95rem;
            color: var(--gray-800);
            cursor: pointer;
            display: flex;
            justify-content: space-between;
            align-items: center;
            font-family: var(--font-primary);
        }
        .faq-question:hover { background: var(--gray-50); }
        .faq-question i {
            transition: transform 0.3s;
            color: var(--gray-400);
            font-size: 0.85rem;
        }
        .faq-item.active .faq-question i { transform: rotate(180deg); }
        .faq-answer {
            max-height: 0;
            overflow: hidden;
            transition: max-height 0.35s var(--ease-out), padding 0.35s;
            padding: 0 1.5rem;
            color: var(--gray-500);
            font-size: 0.9rem;
            line-height: 1.7;
        }
        .faq-item.active .faq-answer {
            max-height: 300px;
            padding: 0 1.5rem 1.25rem;
        }

        /* ===== CTA ===== */
        .cta-section {
            padding: 5rem 0;
            background: #fff;
        }
        .cta-box {
            background: linear-gradient(135deg, var(--ielts-navy), var(--ielts-primary));
            border-radius: var(--radius-2xl);
            padding: 3.5rem;
            text-align: center;
            position: relative;
            overflow: hidden;
        }
        .cta-box::before {
            content: '';
            position: absolute;
            top: -50px;
            right: -50px;
            width: 200px;
            height: 200px;
            background: rgba(255,255,255,0.05);
            border-radius: 50%;
        }
        .cta-box h2 { color: #fff; margin-bottom: 0.75rem; font-size: 2rem; }
        .cta-box p { color: rgba(255,255,255,0.8); font-size: 1.05rem; margin-bottom: 2rem; }

        /* ===== RESPONSIVE ===== */
        @media (max-width: 768px) {
            .hero-title { font-size: 2rem; }
            .hero-subtitle { font-size: 1rem; }
            .hero-stats { gap: 1.5rem; }
            .hero-stat-value { font-size: 1.4rem; }
            .hero-visual { display: none; }
            .cta-box { padding: 2.5rem 1.5rem; }
            .band-scale-grid { grid-template-columns: repeat(3, 1fr); }
        }
    </style>
</head>
<body>
    <!-- ===== NAVBAR ===== -->
    <nav class="ielts-navbar" id="mainNavbar">
        <div class="container">
            <a href="index.php" class="ielts-brand">
                <?php 
                $logo = getWebsiteLogo(); 
                if (!empty($logo) && file_exists($logo)): ?>
                    <img src="<?php echo htmlspecialchars($logo); ?>" alt="Logo">
                <?php endif; ?>
                <span>IELTS<span class="brand-accent"> Practice</span></span>
            </a>

            <button class="ielts-menu-toggle" onclick="document.getElementById('navLinks').classList.toggle('mobile-open')" aria-label="Toggle menu">
                <i class="fas fa-bars"></i>
            </button>

            <ul class="ielts-nav-links" id="navLinks">
                <li><a href="#test-format" class="active"><i class="fas fa-list-check me-1"></i>Test Format</a></li>
                <li><a href="#features"><i class="fas fa-star me-1"></i>Features</a></li>
                <li><a href="#band-scores"><i class="fas fa-chart-simple me-1"></i>Band Scores</a></li>
                <li><a href="#faq"><i class="fas fa-circle-question me-1"></i>FAQ</a></li>
                <li class="divider"></li>
                <?php if ($is_logged_in): ?>
                    <li><a href="<?php echo $user_role === 'admin' ? 'admin/' : 'user/'; ?>" class="btn-ielts-primary"><i class="fas fa-gauge-high"></i> Dashboard</a></li>
                <?php else: ?>
                    <li><a href="login.php" class="btn-ielts-ghost">Sign In</a></li>
                    <li><a href="register.php" class="btn-ielts-primary"><i class="fas fa-rocket"></i> Get Started</a></li>
                <?php endif; ?>
            </ul>
        </div>
    </nav>

    <!-- ===== HERO ===== -->
    <section class="hero-section">
        <div class="container">
            <div class="row align-items-center g-5">
                <div class="col-lg-7" style="position:relative;z-index:1;">
                    <div class="hero-badge">
                        <i class="fas fa-award"></i>
                        IELTS Academic Test Preparation
                    </div>
                    <h1 class="hero-title">
                        Achieve Your<br>
                        Target <span class="accent">Band Score</span>
                    </h1>
                    <p class="hero-subtitle">
                        Practice with realistic IELTS simulations covering all four test sections.
                        Track your progress, identify weaknesses, and improve your band score with detailed analytics.
                    </p>
                    <div class="hero-cta">
                        <?php if ($is_logged_in): ?>
                            <a href="<?php echo $user_role === 'admin' ? 'admin/' : 'user/'; ?>" class="btn-ielts-primary" style="padding: 0.75rem 2rem; font-size: 1rem;">
                                <i class="fas fa-play"></i> Continue Practice
                            </a>
                        <?php else: ?>
                            <a href="register.php" class="btn-ielts-primary" style="padding: 0.75rem 2rem; font-size: 1rem;">
                                <i class="fas fa-rocket"></i> Start Free Practice
                            </a>
                            <a href="login.php" class="btn-ielts-ghost" style="padding: 0.75rem 2rem; border-color: rgba(255,255,255,0.3); color: rgba(255,255,255,0.85) !important;">
                                <i class="fas fa-right-to-bracket"></i> Sign In
                            </a>
                        <?php endif; ?>
                    </div>
                    <div class="hero-stats">
                        <div>
                            <div class="hero-stat-value">4</div>
                            <div class="hero-stat-label">Test Sections</div>
                        </div>
                        <div>
                            <div class="hero-stat-value">80</div>
                            <div class="hero-stat-label">Questions</div>
                        </div>
                        <div>
                            <div class="hero-stat-value">2h 45m</div>
                            <div class="hero-stat-label">Full Test</div>
                        </div>
                        <div>
                            <div class="hero-stat-value">0–9</div>
                            <div class="hero-stat-label">Band Scale</div>
                        </div>
                    </div>
                </div>
                <div class="col-lg-5 hero-visual">
                    <div class="band-preview-card">
                        <div class="band-preview-title">Sample Score Report</div>
                        <div class="band-main-score">
                            <div class="number">7.0</div>
                            <div class="label">Overall Band Score</div>
                        </div>
                        <div class="band-breakdown">
                            <div class="band-item">
                                <div class="section-icon-box" style="background:rgba(59,130,246,0.2);color:#60A5FA;width:32px;height:32px;font-size:0.75rem;">
                                    <i class="fas fa-headphones"></i>
                                </div>
                                <div>
                                    <div class="band-item-name">Listening</div>
                                    <div class="band-item-score">7.5</div>
                                </div>
                            </div>
                            <div class="band-item">
                                <div class="section-icon-box" style="background:rgba(16,185,129,0.2);color:#34D399;width:32px;height:32px;font-size:0.75rem;">
                                    <i class="fas fa-book-open"></i>
                                </div>
                                <div>
                                    <div class="band-item-name">Reading</div>
                                    <div class="band-item-score">7.0</div>
                                </div>
                            </div>
                            <div class="band-item">
                                <div class="section-icon-box" style="background:rgba(139,92,246,0.2);color:#A78BFA;width:32px;height:32px;font-size:0.75rem;">
                                    <i class="fas fa-pen-nib"></i>
                                </div>
                                <div>
                                    <div class="band-item-name">Writing</div>
                                    <div class="band-item-score">6.5</div>
                                </div>
                            </div>
                            <div class="band-item">
                                <div class="section-icon-box" style="background:rgba(245,158,11,0.2);color:#FBBF24;width:32px;height:32px;font-size:0.75rem;">
                                    <i class="fas fa-microphone"></i>
                                </div>
                                <div>
                                    <div class="band-item-name">Speaking</div>
                                    <div class="band-item-score">7.0</div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- ===== TEST FORMAT ===== -->
    <section class="section-overview" id="test-format">
        <div class="container" style="max-width: var(--max-w);">
            <div class="text-center mb-5">
                <span class="section-tag"><i class="fas fa-clipboard-list"></i> IELTS Academic Test</span>
                <h2 class="section-heading">Four Sections. One Test.</h2>
                <p class="section-desc mx-auto">The IELTS Academic test evaluates your English proficiency across four essential skills — each designed to measure real-world communication ability.</p>
            </div>
            <div class="row g-4">
                <!-- Listening -->
                <div class="col-lg-6">
                    <div class="test-section-card listening">
                        <div class="section-icon-box" style="background: var(--section-listening-bg); color: var(--section-listening);">
                            <i class="fas fa-headphones"></i>
                        </div>
                        <h4>Listening</h4>
                        <div class="meta">
                            <span><i class="far fa-clock"></i> 30 minutes</span>
                            <span><i class="far fa-circle-question"></i> 40 questions</span>
                            <span><i class="fas fa-layer-group"></i> 4 parts</span>
                        </div>
                        <p class="description">Listen to four recordings of native English speakers and answer questions. Recordings include everyday conversations, monologues, educational discussions, and academic lectures.</p>
                        <div class="question-types">
                            <span>Multiple Choice</span>
                            <span>Matching</span>
                            <span>Form Completion</span>
                            <span>Note Completion</span>
                            <span>Map/Diagram Labelling</span>
                        </div>
                    </div>
                </div>
                <!-- Reading -->
                <div class="col-lg-6">
                    <div class="test-section-card reading">
                        <div class="section-icon-box" style="background: var(--section-reading-bg); color: var(--section-reading);">
                            <i class="fas fa-book-open"></i>
                        </div>
                        <h4>Reading</h4>
                        <div class="meta">
                            <span><i class="far fa-clock"></i> 60 minutes</span>
                            <span><i class="far fa-circle-question"></i> 40 questions</span>
                            <span><i class="fas fa-layer-group"></i> 3 passages</span>
                        </div>
                        <p class="description">Read three long texts from books, journals, and newspapers. Texts range from descriptive and factual to discursive and analytical — suitable for university-level comprehension.</p>
                        <div class="question-types">
                            <span>True/False/Not Given</span>
                            <span>Matching Headings</span>
                            <span>Sentence Completion</span>
                            <span>Summary Completion</span>
                            <span>Short Answer</span>
                        </div>
                    </div>
                </div>
                <!-- Writing -->
                <div class="col-lg-6">
                    <div class="test-section-card writing">
                        <div class="section-icon-box" style="background: var(--section-writing-bg); color: var(--section-writing);">
                            <i class="fas fa-pen-nib"></i>
                        </div>
                        <h4>Writing</h4>
                        <div class="meta">
                            <span><i class="far fa-clock"></i> 60 minutes</span>
                            <span><i class="fas fa-file-lines"></i> 2 tasks</span>
                        </div>
                        <p class="description">Task 1: Describe a graph, table, chart, or diagram in at least 150 words. Task 2: Write an argumentative essay of at least 250 words in response to a given point of view or problem.</p>
                        <div class="question-types">
                            <span>Task 1: Data Description</span>
                            <span>Task 2: Essay Writing</span>
                            <span>150+ / 250+ words</span>
                        </div>
                    </div>
                </div>
                <!-- Speaking -->
                <div class="col-lg-6">
                    <div class="test-section-card speaking">
                        <div class="section-icon-box" style="background: var(--section-speaking-bg); color: var(--section-speaking);">
                            <i class="fas fa-microphone"></i>
                        </div>
                        <h4>Speaking</h4>
                        <div class="meta">
                            <span><i class="far fa-clock"></i> 11–14 minutes</span>
                            <span><i class="fas fa-layer-group"></i> 3 parts</span>
                        </div>
                        <p class="description">Part 1: Introduction and familiar topics. Part 2: Individual long turn with a cue card (1-2 minutes). Part 3: Two-way discussion exploring abstract ideas related to Part 2 topic.</p>
                        <div class="question-types">
                            <span>Part 1: Interview</span>
                            <span>Part 2: Cue Card</span>
                            <span>Part 3: Discussion</span>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- ===== FEATURES ===== -->
    <section class="features-section" id="features">
        <div class="container" style="max-width: var(--max-w);">
            <div class="text-center mb-5">
                <span class="section-tag"><i class="fas fa-sparkles"></i> Why Practice Here</span>
                <h2 class="section-heading">Everything You Need to Succeed</h2>
                <p class="section-desc mx-auto">Built for serious IELTS candidates who want realistic practice, actionable insights, and measurable progress.</p>
            </div>
            <div class="row g-4">
                <div class="col-md-4">
                    <div class="feature-card">
                        <div class="feature-icon" style="background: var(--ielts-primary-subtle); color: var(--ielts-primary);">
                            <i class="fas fa-stopwatch"></i>
                        </div>
                        <h5>Timed Simulations</h5>
                        <p>Practice under real exam conditions with section-specific timers that mirror the actual IELTS test pressure.</p>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="feature-card">
                        <div class="feature-icon" style="background: #EFF6FF; color: #3B82F6;">
                            <i class="fas fa-chart-line"></i>
                        </div>
                        <h5>Band Score Tracking</h5>
                        <p>See your estimated band score for each section and track improvement over time with detailed analytics.</p>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="feature-card">
                        <div class="feature-icon" style="background: #ECFDF5; color: #10B981;">
                            <i class="fas fa-magnifying-glass-chart"></i>
                        </div>
                        <h5>Detailed Analysis</h5>
                        <p>Review every answer with clear explanations. Understand why each answer is correct and learn from mistakes.</p>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="feature-card">
                        <div class="feature-icon" style="background: #F5F3FF; color: #8B5CF6;">
                            <i class="fas fa-brain"></i>
                        </div>
                        <h5>Smart Practice</h5>
                        <p>Our spaced repetition system identifies your weak areas and prioritizes questions you need to practice most.</p>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="feature-card">
                        <div class="feature-icon" style="background: #FFFBEB; color: #F59E0B;">
                            <i class="fas fa-pen-fancy"></i>
                        </div>
                        <h5>Writing Feedback</h5>
                        <p>Get AI-powered feedback on your writing tasks with band score estimates and improvement suggestions.</p>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="feature-card">
                        <div class="feature-icon" style="background: #FEF2F2; color: #EF4444;">
                            <i class="fas fa-mobile-screen-button"></i>
                        </div>
                        <h5>Practice Anywhere</h5>
                        <p>Fully responsive design works perfectly on desktop, tablet, and mobile — practice whenever you have time.</p>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- ===== BAND SCORE SCALE ===== -->
    <section class="band-scale-section" id="band-scores">
        <div class="container" style="max-width: var(--max-w);">
            <div class="text-center mb-5">
                <span class="section-tag" style="color: var(--ielts-gold-light);"><i class="fas fa-ruler-combined"></i> IELTS Band Descriptors</span>
                <h2 class="section-heading" style="color: #fff;">Understanding Band Scores</h2>
                <p class="section-desc mx-auto" style="color: rgba(255,255,255,0.65);">IELTS scores are reported as band scores on a scale from 0 (non-user) to 9 (expert user). Each band corresponds to a descriptive statement giving a summary of English competence.</p>
            </div>
            <div class="band-scale-grid">
                <div class="band-scale-item">
                    <div class="score" style="color: #16A34A;">9</div>
                    <div class="level">Expert User</div>
                </div>
                <div class="band-scale-item">
                    <div class="score" style="color: #22C55E;">8</div>
                    <div class="level">Very Good</div>
                </div>
                <div class="band-scale-item">
                    <div class="score" style="color: #2563EB;">7</div>
                    <div class="level">Good User</div>
                </div>
                <div class="band-scale-item">
                    <div class="score" style="color: #3B82F6;">6</div>
                    <div class="level">Competent</div>
                </div>
                <div class="band-scale-item">
                    <div class="score" style="color: #D97706;">5</div>
                    <div class="level">Modest User</div>
                </div>
                <div class="band-scale-item">
                    <div class="score" style="color: #F59E0B;">4</div>
                    <div class="level">Limited User</div>
                </div>
                <div class="band-scale-item">
                    <div class="score" style="color: #EF4444;">3</div>
                    <div class="level">Extremely Limited</div>
                </div>
                <div class="band-scale-item">
                    <div class="score" style="color: #DC2626;">2</div>
                    <div class="level">Intermittent</div>
                </div>
                <div class="band-scale-item">
                    <div class="score" style="color: #991B1B;">1</div>
                    <div class="level">Non User</div>
                </div>
            </div>
            <div class="text-center mt-4">
                <p style="color: rgba(255,255,255,0.5); font-size: 0.82rem;">Most universities require Band 6.0–7.0 for admission • Immigration typically requires Band 5.5–7.0</p>
            </div>
        </div>
    </section>

    <!-- ===== FAQ ===== -->
    <section class="faq-section" id="faq">
        <div class="container" style="max-width: 720px;">
            <div class="text-center mb-5">
                <span class="section-tag"><i class="fas fa-circle-question"></i> FAQ</span>
                <h2 class="section-heading">Frequently Asked Questions</h2>
            </div>
            <div class="faq-list">
                <div class="faq-item active">
                    <button class="faq-question" onclick="toggleFaq(this)">
                        What is the IELTS Academic test?
                        <i class="fas fa-chevron-down"></i>
                    </button>
                    <div class="faq-answer">
                        The IELTS Academic test measures English language proficiency for people who want to study at university or join professional organizations in English-speaking environments. It assesses four skills: Listening, Reading, Writing, and Speaking.
                    </div>
                </div>
                <div class="faq-item">
                    <button class="faq-question" onclick="toggleFaq(this)">
                        How is the IELTS scored?
                        <i class="fas fa-chevron-down"></i>
                    </button>
                    <div class="faq-answer">
                        Each section is scored on a scale from 0 to 9 in half-band increments (e.g., 6.0, 6.5, 7.0). The Overall Band Score is the average of the four section scores, also rounded to the nearest half band.
                    </div>
                </div>
                <div class="faq-item">
                    <button class="faq-question" onclick="toggleFaq(this)">
                        How long is the IELTS test?
                        <i class="fas fa-chevron-down"></i>
                    </button>
                    <div class="faq-answer">
                        The total test time is approximately 2 hours and 45 minutes: Listening (30 min), Reading (60 min), Writing (60 min), and Speaking (11–14 min). The Speaking test may be taken on the same day or scheduled separately.
                    </div>
                </div>
                <div class="faq-item">
                    <button class="faq-question" onclick="toggleFaq(this)">
                        What band score do I need for university?
                        <i class="fas fa-chevron-down"></i>
                    </button>
                    <div class="faq-answer">
                        Most universities require an overall band score of 6.0 to 7.0, with no section below 5.5 or 6.0. Top-tier universities like Oxford, Cambridge, and MIT may require 7.0–7.5 or higher. Always check your target institution's specific requirements.
                    </div>
                </div>
                <div class="faq-item">
                    <button class="faq-question" onclick="toggleFaq(this)">
                        Can I practice specific sections only?
                        <i class="fas fa-chevron-down"></i>
                    </button>
                    <div class="faq-answer">
                        Yes! You can choose to practice individual sections (Listening, Reading, Writing, or Speaking) or take a full mock test that simulates the complete exam experience with proper timing.
                    </div>
                </div>
                <div class="faq-item">
                    <button class="faq-question" onclick="toggleFaq(this)">
                        How does the writing assessment work?
                        <i class="fas fa-chevron-down"></i>
                    </button>
                    <div class="faq-answer">
                        Your writing responses are assessed using AI-powered analysis based on the official IELTS Writing assessment criteria: Task Achievement/Response, Coherence and Cohesion, Lexical Resource, and Grammatical Range and Accuracy. You'll receive a band score estimate and detailed feedback for improvement.
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- ===== CTA ===== -->
    <section class="cta-section">
        <div class="container" style="max-width: var(--max-w);">
            <div class="cta-box">
                <h2>Ready to Start Your IELTS Journey?</h2>
                <p>Join thousands of test-takers who have improved their band scores with our practice platform.</p>
                <?php if ($is_logged_in): ?>
                    <a href="user/" class="btn-ielts-primary" style="background: #fff; color: var(--ielts-primary) !important; padding: 0.85rem 2.5rem; font-size: 1rem; box-shadow: 0 4px 12px rgba(0,0,0,0.2);">
                        <i class="fas fa-play"></i> Go to Dashboard
                    </a>
                <?php else: ?>
                    <a href="register.php" class="btn-ielts-primary" style="background: #fff; color: var(--ielts-primary) !important; padding: 0.85rem 2.5rem; font-size: 1rem; box-shadow: 0 4px 12px rgba(0,0,0,0.2);">
                        <i class="fas fa-rocket"></i> Create Free Account
                    </a>
                <?php endif; ?>
            </div>
        </div>
    </section>

    <!-- ===== FOOTER ===== -->
    <footer class="ielts-footer">
        <div class="ielts-footer-grid">
            <div class="ielts-footer-col">
                <h6>Practice</h6>
                <a href="user/">Full Mock Test</a>
                <a href="user/">Listening Practice</a>
                <a href="user/">Reading Practice</a>
                <a href="user/">Writing Practice</a>
                <a href="user/">Speaking Practice</a>
            </div>
            <div class="ielts-footer-col">
                <h6>Resources</h6>
                <a href="#">Band Score Guide</a>
                <a href="#">Test Tips</a>
                <a href="#">Vocabulary Lists</a>
                <a href="#">Sample Answers</a>
            </div>
            <div class="ielts-footer-col">
                <h6>Account</h6>
                <a href="login.php">Sign In</a>
                <a href="register.php">Create Account</a>
                <a href="user/profile.php">My Profile</a>
                <a href="user/">My Results</a>
            </div>
            <div class="ielts-footer-col">
                <h6>Legal</h6>
                <a href="privacy.php">Privacy Policy</a>
                <a href="terms.php">Terms of Service</a>
                <a href="contact.php">Contact Us</a>
            </div>
        </div>
        <div class="ielts-footer-disclaimer">
            IELTS is jointly owned by British Council, IDP: IELTS Australia and Cambridge University Press & Assessment. This website is an independent practice platform and is not affiliated with, endorsed, or approved by any of the IELTS partners. All practice materials are created for educational purposes only.
        </div>
        <div class="ielts-footer-copyright">
            <span>&copy; <?php echo date('Y'); ?> <?php echo htmlspecialchars($website_title); ?>. All rights reserved.</span>
            <span>Built for IELTS test-takers worldwide 🌏</span>
        </div>
    </footer>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Navbar scroll effect
        const navbar = document.getElementById('mainNavbar');
        window.addEventListener('scroll', () => {
            navbar.classList.toggle('scrolled', window.scrollY > 30);
        });

        // FAQ toggle
        function toggleFaq(btn) {
            const item = btn.closest('.faq-item');
            const wasActive = item.classList.contains('active');
            // Close all
            document.querySelectorAll('.faq-item').forEach(i => i.classList.remove('active'));
            // Toggle clicked
            if (!wasActive) item.classList.add('active');
        }

        // Scroll animation
        const observer = new IntersectionObserver((entries) => {
            entries.forEach(entry => {
                if (entry.isIntersecting) {
                    entry.target.classList.add('visible');
                }
            });
        }, { threshold: 0.1, rootMargin: '0px 0px -40px 0px' });

        document.querySelectorAll('.ielts-animate').forEach(el => observer.observe(el));

        // Smooth scroll for anchor links
        document.querySelectorAll('a[href^="#"]').forEach(anchor => {
            anchor.addEventListener('click', function(e) {
                e.preventDefault();
                const target = document.querySelector(this.getAttribute('href'));
                if (target) {
                    target.scrollIntoView({ behavior: 'smooth', block: 'start' });
                    // Close mobile menu
                    document.getElementById('navLinks')?.classList.remove('mobile-open');
                }
            });
        });
    </script>
</body>
</html>
