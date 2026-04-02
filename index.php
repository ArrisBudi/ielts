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
    <title><?php echo htmlspecialchars($website_title); ?> — Free IELTS Practice Tests</title>
    <meta name="description"
        content="Free online IELTS practice tests. Prepare for IELTS Academic with realistic mock tests covering Listening, Reading, Writing & Speaking. Get instant band scores.">
    <?php if (function_exists('getFaviconHTML'))
        echo getFaviconHTML(); ?>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <link href="includes/ielts-theme.css" rel="stylesheet">
    <?php include 'includes/theme_loader.php'; ?>
    <style>
        /* ===== HERO CAROUSEL ===== */
        .hero-carousel {
            position: relative;
            /* min-height: 88vh; */
            overflow: hidden;
        }

        .hero-slide {
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            display: flex;
            align-items: center;
            justify-content: center;
            opacity: 0;
            transition: opacity 0.9s ease, transform 0.9s ease;
            transform: scale(1.02);
            pointer-events: none;
        }

        .hero-slide.active {
            opacity: 1;
            transform: scale(1);
            pointer-events: auto;
            position: relative;
        }

        .hero-slide-1 {
            background: linear-gradient(135deg, #0a1628 0%, #132848 35%, #1B4D7A 70%, #2980b9 100%);
        }

        .hero-slide-2 {
            background: linear-gradient(135deg, var(--ielts-navy-dark) 0%, var(--ielts-navy) 45%, var(--ielts-primary) 100%);
        }

        .hero-slide-3 {
            background: linear-gradient(135deg, #0F1D33 0%, #1a3a5c 40%, #1B365D 80%);
        }

        .hero-slide::before {
            content: '';
            position: absolute;
            top: -100px;
            right: -80px;
            width: 500px;
            height: 500px;
            background: radial-gradient(circle, rgba(255, 255, 255, 0.06) 0%, transparent 70%);
            border-radius: 50%;
        }

        .hero-slide::after {
            content: '';
            position: absolute;
            bottom: -120px;
            left: -60px;
            width: 400px;
            height: 400px;
            background: radial-gradient(circle, rgba(212, 168, 67, 0.08) 0%, transparent 70%);
            border-radius: 50%;
        }

        .hero-content {
            text-align: center;
            position: relative;
            z-index: 2;
            max-width: 800px;
            padding: 100px 2rem 60px;
        }

        .hero-content .overline {
            display: inline-flex;
            align-items: center;
            gap: 0.4rem;
            background: rgba(255, 255, 255, 0.1);
            backdrop-filter: blur(8px);
            border: 1px solid rgba(255, 255, 255, 0.15);
            border-radius: 999px;
            padding: 0.4rem 1.2rem;
            font-size: 0.78rem;
            font-weight: 600;
            color: var(--ielts-gold-light);
            margin-bottom: 1.5rem;
            letter-spacing: 0.04em;
        }

        .hero-content h1 {
            font-family: var(--font-display);
            font-size: 3.2rem;
            font-weight: 900;
            color: #fff;
            line-height: 1.12;
            letter-spacing: -0.03em;
            margin-bottom: 1.25rem;
            text-transform: uppercase;
        }

        .hero-content h1 .accent {
            color: var(--ielts-gold-light);
        }

        .hero-content h1 .accent-red {
            color: var(--ielts-primary-light);
        }

        .hero-content p {
            font-size: 1.1rem;
            color: rgba(255, 255, 255, 0.75);
            max-width: 580px;
            margin: 0 auto 2rem;
            line-height: 1.7;
        }

        .hero-cta {
            display: flex;
            gap: 0.85rem;
            justify-content: center;
            flex-wrap: wrap;
        }

        .btn-hero-primary {
            background: var(--ielts-primary);
            color: #fff !important;
            border-radius: var(--radius-pill);
            padding: 0.85rem 2.5rem;
            font-weight: 700;
            font-size: 1rem;
            border: none;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            cursor: pointer;
            transition: all 0.25s var(--ease-out);
            box-shadow: 0 4px 20px rgba(var(--ielts-primary-rgb), 0.4);
            text-transform: uppercase;
            letter-spacing: 0.04em;
        }

        .btn-hero-primary:hover {
            background: var(--ielts-primary-hover);
            color: #fff !important;
            transform: translateY(-2px);
            box-shadow: 0 8px 30px rgba(var(--ielts-primary-rgb), 0.5);
        }

        .btn-hero-outline {
            background: transparent;
            color: #fff !important;
            border: 2px solid rgba(255, 255, 255, 0.35);
            border-radius: var(--radius-pill);
            padding: 0.8rem 2rem;
            font-weight: 600;
            font-size: 1rem;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            cursor: pointer;
            transition: all 0.25s;
        }

        .btn-hero-outline:hover {
            background: rgba(255, 255, 255, 0.08);
            border-color: rgba(255, 255, 255, 0.6);
            color: #fff !important;
            transform: translateY(-2px);
        }

        /* Carousel dots */
        .hero-dots {
            position: absolute;
            bottom: 2rem;
            left: 50%;
            transform: translateX(-50%);
            display: flex;
            gap: 0.5rem;
            z-index: 10;
        }

        .hero-dot {
            width: 10px;
            height: 10px;
            border-radius: 50%;
            background: rgba(255, 255, 255, 0.3);
            border: none;
            cursor: pointer;
            transition: all 0.3s;
            padding: 0;
        }

        .hero-dot.active {
            background: #fff;
            width: 28px;
            border-radius: 5px;
        }

        /* ===== STATS BAR ===== */
        .stats-bar {
            background: #fff;
            border-bottom: 1px solid var(--border-color);
            padding: 1.5rem 0;
        }

        .stats-bar-inner {
            max-width: var(--max-w);
            margin: 0 auto;
            padding: 0 1.5rem;
            display: flex;
            justify-content: center;
            gap: 3rem;
            flex-wrap: wrap;
        }

        .stat-item {
            text-align: center;
        }

        .stat-item .number {
            font-family: var(--font-display);
            font-size: 1.6rem;
            font-weight: 800;
            color: var(--ielts-navy);
        }

        .stat-item .label {
            font-size: 0.78rem;
            color: var(--gray-500);
            font-weight: 500;
        }

        /* ===== EXAM LIBRARY ===== */
        .exam-library {
            padding: 5rem 0;
            background: var(--bg-body);
        }

        .section-header-row {
            display: flex;
            justify-content: space-between;
            align-items: flex-end;
            margin-bottom: 2.5rem;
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
            margin-bottom: 0.5rem;
        }

        .section-heading {
            font-family: var(--font-display);
            font-size: 2rem;
            font-weight: 800;
            color: var(--gray-900);
            margin-bottom: 0.35rem;
        }

        .section-desc {
            color: var(--gray-500);
            max-width: 520px;
            font-size: 0.95rem;
        }

        .skill-cards-grid {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 1.25rem;
        }

        .skill-card {
            background: #fff;
            border: 1px solid var(--border-color);
            border-radius: var(--radius-xl);
            padding: 2rem 1.5rem;
            text-align: center;
            transition: all 0.35s var(--ease-out);
            position: relative;
            overflow: hidden;
            text-decoration: none;
            color: inherit;
            display: block;
        }

        .skill-card::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            height: 4px;
            transition: height 0.3s;
        }

        .skill-card:hover {
            transform: translateY(-6px);
            box-shadow: var(--shadow-lg);
            color: inherit;
        }

        .skill-card:hover::before {
            height: 5px;
        }

        .skill-card.listening::before {
            background: var(--section-listening);
        }

        .skill-card.reading::before {
            background: var(--section-reading);
        }

        .skill-card.writing::before {
            background: var(--section-writing);
        }

        .skill-card.speaking::before {
            background: var(--section-speaking);
        }

        .skill-icon {
            width: 64px;
            height: 64px;
            border-radius: var(--radius-lg);
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.5rem;
            margin: 0 auto 1.25rem;
        }

        .skill-card h4 {
            font-size: 1.1rem;
            font-weight: 700;
            margin-bottom: 0.3rem;
        }

        .skill-card .meta {
            font-size: 0.82rem;
            color: var(--gray-500);
            margin-bottom: 1rem;
        }

        .skill-card .take-test-btn {
            display: inline-flex;
            align-items: center;
            gap: 0.35rem;
            padding: 0.5rem 1.25rem;
            border-radius: var(--radius-pill);
            font-size: 0.85rem;
            font-weight: 600;
            border: none;
            cursor: pointer;
            transition: all 0.2s;
            text-decoration: none;
        }

        .skill-card.listening .take-test-btn {
            background: var(--section-listening-bg);
            color: var(--section-listening);
        }

        .skill-card.reading .take-test-btn {
            background: var(--section-reading-bg);
            color: var(--section-reading);
        }

        .skill-card.writing .take-test-btn {
            background: var(--section-writing-bg);
            color: var(--section-writing);
        }

        .skill-card.speaking .take-test-btn {
            background: var(--section-speaking-bg);
            color: var(--section-speaking);
        }

        .skill-card:hover .take-test-btn {
            transform: translateY(-1px);
        }

        /* ===== FEATURES SECTION ===== */
        .features-section {
            padding: 5rem 0;
            background: #fff;
        }

        .features-grid {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 1.5rem;
        }

        .feature-card {
            background: var(--bg-body);
            border: 1px solid var(--border-color);
            border-radius: var(--radius-xl);
            padding: 2rem;
            transition: all 0.3s var(--ease-out);
        }

        .feature-card:hover {
            transform: translateY(-4px);
            box-shadow: var(--shadow-lg);
            border-color: transparent;
        }

        .feature-icon {
            width: 52px;
            height: 52px;
            border-radius: var(--radius-md);
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.25rem;
            margin-bottom: 1rem;
        }

        .feature-card h5 {
            font-weight: 700;
            font-size: 1.05rem;
            margin-bottom: 0.4rem;
        }

        .feature-card p {
            font-size: 0.88rem;
            color: var(--gray-500);
            line-height: 1.65;
            margin: 0;
        }

        /* ===== BENEFITS STRIP ===== */
        .benefits-strip {
            padding: 4rem 0;
            background: linear-gradient(135deg, var(--ielts-navy-dark), var(--ielts-navy));
            color: #fff;
        }

        .benefits-heading {
            text-align: center;
            margin-bottom: 2.5rem;
        }

        .benefits-heading h2 {
            color: #fff;
            font-size: 1.8rem;
            font-weight: 800;
        }

        .benefits-heading h2 span {
            color: var(--ielts-gold-light);
        }

        .benefits-grid {
            display: grid;
            grid-template-columns: repeat(5, 1fr);
            gap: 1rem;
            max-width: var(--max-w);
            margin: 0 auto;
            padding: 0 1.5rem;
        }

        .benefit-item {
            text-align: center;
            padding: 1.5rem 1rem;
            border-radius: var(--radius-lg);
            background: rgba(255, 255, 255, 0.05);
            border: 1px solid rgba(255, 255, 255, 0.08);
            transition: all 0.3s;
        }

        .benefit-item:hover {
            background: rgba(255, 255, 255, 0.1);
            transform: translateY(-3px);
        }

        .benefit-item i {
            font-size: 1.5rem;
            margin-bottom: 0.75rem;
            color: var(--ielts-gold-light);
            display: block;
        }

        .benefit-item h6 {
            color: #fff;
            font-size: 0.85rem;
            font-weight: 600;
            margin: 0;
            line-height: 1.4;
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

        .faq-question:hover {
            background: var(--gray-50);
        }

        .faq-question i {
            transition: transform 0.3s;
            color: var(--gray-400);
            font-size: 0.85rem;
        }

        .faq-item.active .faq-question i {
            transform: rotate(180deg);
        }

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
            background: rgba(255, 255, 255, 0.05);
            border-radius: 50%;
        }

        .cta-box h2 {
            color: #fff;
            margin-bottom: 0.75rem;
            font-size: 2rem;
        }

        .cta-box p {
            color: rgba(255, 255, 255, 0.8);
            font-size: 1.05rem;
            margin-bottom: 2rem;
        }

        /* ===== RESPONSIVE ===== */
        @media (max-width: 992px) {
            .skill-cards-grid {
                grid-template-columns: repeat(2, 1fr);
            }

            .benefits-grid {
                grid-template-columns: repeat(3, 1fr);
            }
        }

        @media (max-width: 768px) {
            .hero-content h1 {
                font-size: 2rem;
            }

            .hero-content p {
                font-size: 0.95rem;
            }

            .hero-content {
                padding: 90px 1.5rem 50px;
            }

            .skill-cards-grid {
                grid-template-columns: 1fr 1fr;
            }

            .features-grid {
                grid-template-columns: 1fr;
            }

            .benefits-grid {
                grid-template-columns: 1fr 1fr;
            }

            .stats-bar-inner {
                gap: 1.5rem;
            }

            .section-header-row {
                flex-direction: column;
                align-items: flex-start;
                gap: 1rem;
            }

            .cta-box {
                padding: 2.5rem 1.5rem;
            }
        }

        @media (max-width: 480px) {
            .hero-content h1 {
                font-size: 1.6rem;
            }

            .hero-cta {
                flex-direction: column;
                align-items: center;
            }

            .skill-cards-grid {
                grid-template-columns: 1fr;
            }

            .benefits-grid {
                grid-template-columns: 1fr;
            }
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

            <button class="ielts-menu-toggle"
                onclick="document.getElementById('navLinks').classList.toggle('mobile-open')" aria-label="Toggle menu">
                <i class="fas fa-bars"></i>
            </button>

            <ul class="ielts-nav-links" id="navLinks">
                <li><a href="#exam-library"><i class="fas fa-book-open me-1"></i>Exam Library</a></li>
                <li><a href="#features"><i class="fas fa-star me-1"></i>Features</a></li>
                <li><a href="#faq"><i class="fas fa-circle-question me-1"></i>FAQ</a></li>
                <li><a href="contact.php"><i class="fas fa-envelope me-1"></i>Contact</a></li>
                <li class="divider"></li>
                <?php if ($is_logged_in): ?>
                    <li><a href="<?php echo $user_role === 'admin' ? 'admin/' : 'user/'; ?>" class="btn-ielts-primary"><i
                                class="fas fa-gauge-high"></i> Dashboard</a></li>
                <?php else: ?>
                    <li><a href="login.php" class="btn-ielts-ghost">Log In</a></li>
                    <li><a href="register.php" class="btn-ielts-primary"><i class="fas fa-user-plus"></i> Sign Up</a></li>
                <?php endif; ?>
            </ul>
        </div>
    </nav>

    <!-- ===== HERO CAROUSEL ===== -->
    <section class="hero-carousel" id="heroCarousel">
        <!-- Slide 1: Platform intro -->
        <div class="hero-slide hero-slide-1 active" data-slide="0">
            <div class="hero-content">
                <div class="overline"><i class="fas fa-award"></i> The #1 IELTS Study Platform</div>
                <h1>Achieve Your<br>Target <span class="accent">Band Score</span></h1>
                <p>Practice with realistic IELTS mock tests covering all four sections. Track your progress and get
                    instant band score results.</p>
                <div class="hero-cta">
                    <?php if ($is_logged_in): ?>
                        <a href="<?php echo $user_role === 'admin' ? 'admin/' : 'user/'; ?>" class="btn-hero-primary">
                            <i class="fas fa-play"></i> Continue Practice
                        </a>
                    <?php else: ?>
                        <a href="register.php" class="btn-hero-primary">
                            <i class="fas fa-rocket"></i> Start Now
                        </a>
                        <a href="login.php" class="btn-hero-outline">
                            <i class="fas fa-right-to-bracket"></i> Log In
                        </a>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- Slide 2: Mock test focus -->
        <div class="hero-slide hero-slide-2" data-slide="1">
            <div class="hero-content">
                <div class="overline"><i class="fas fa-clipboard-check"></i> Free Mock Tests</div>
                <h1>Explore Our Collection of<br><span class="accent-red">IELTS Mock Tests</span></h1>
                <p>Realistic test simulations with instant scoring, detailed explanations, and AI-powered writing &
                    speaking feedback.</p>
                <div class="hero-cta">
                    <a href="<?php echo $is_logged_in ? 'user/packages.php' : 'register.php'; ?>"
                        class="btn-hero-primary">
                        <i class="fas fa-list-check"></i> Get Free Mock Test
                    </a>
                </div>
            </div>
        </div>

        <!-- Slide 3: Band score -->
        <div class="hero-slide hero-slide-3" data-slide="2">
            <div class="hero-content">
                <div class="overline"><i class="fas fa-chart-line"></i> Track Your Progress</div>
                <h1>Breakthrough Your<br><span class="accent">Band Score</span> Today</h1>
                <p>Our platform provides detailed analytics, per-section band scores, and personalized study
                    recommendations to accelerate your improvement.</p>
                <div class="hero-cta">
                    <a href="register.php" class="btn-hero-primary">
                        <i class="fas fa-bolt"></i> Start Now
                    </a>
                    <a href="#exam-library" class="btn-hero-outline">
                        <i class="fas fa-book"></i> Explore Tests
                    </a>
                </div>
            </div>
        </div>

        <!-- Carousel dots -->
        <div class="hero-dots">
            <button class="hero-dot active" data-target="0" aria-label="Slide 1"></button>
            <button class="hero-dot" data-target="1" aria-label="Slide 2"></button>
            <button class="hero-dot" data-target="2" aria-label="Slide 3"></button>
        </div>
    </section>

    <!-- ===== STATS BAR ===== -->
    <section class="stats-bar">
        <div class="stats-bar-inner">
            <div class="stat-item">
                <div class="number">4</div>
                <div class="label">Test Sections</div>
            </div>
            <div class="stat-item">
                <div class="number">120+</div>
                <div class="label">Practice Questions</div>
            </div>
            <div class="stat-item">
                <div class="number">2h 45m</div>
                <div class="label">Full Test Duration</div>
            </div>
            <div class="stat-item">
                <div class="number">0–9</div>
                <div class="label">Band Scale</div>
            </div>
            <div class="stat-item">
                <div class="number">AI</div>
                <div class="label">Writing Feedback</div>
            </div>
        </div>
    </section>

    <!-- ===== EXAM LIBRARY ===== -->
    <section class="exam-library" id="exam-library">
        <div class="container" style="max-width: var(--max-w);">
            <div class="section-header-row">
                <div>
                    <span class="section-tag"><i class="fas fa-book-open"></i> IELTS Exam Library</span>
                    <h2 class="section-heading">Explore Our Collection of<br>IELTS Mock Tests</h2>
                    <p class="section-desc">Choose a skill to practice. Each section follows the official IELTS Academic
                        format with realistic questions and proper timing.</p>
                </div>
                <?php if ($is_logged_in): ?>
                    <a href="user/packages.php" class="btn-ielts-navy" style="flex-shrink:0;">
                        <i class="fas fa-th-large"></i> View All Tests
                    </a>
                <?php else: ?>
                    <a href="register.php" class="btn-ielts-primary" style="flex-shrink:0;">
                        <i class="fas fa-rocket"></i> Get Free Access
                    </a>
                <?php endif; ?>
            </div>

            <div class="skill-cards-grid">
                <!-- Listening -->
                <a href="<?php echo $is_logged_in ? 'user/test.php?type=trial&section=listening&start=1' : 'register.php'; ?>"
                    class="skill-card listening">
                    <div class="skill-icon"
                        style="background: var(--section-listening-bg); color: var(--section-listening);">
                        <i class="fas fa-headphones"></i>
                    </div>
                    <h4>Listening</h4>
                    <div class="meta">30 min · 40 questions · 4 parts</div>
                    <p style="font-size:0.85rem;color:var(--gray-500);margin-bottom:1.25rem;line-height:1.55;">Listen to
                        recordings and answer questions on everyday conversations to academic lectures.</p>
                    <span class="take-test-btn"><i class="fas fa-play"></i> Take Test</span>
                </a>

                <!-- Reading -->
                <a href="<?php echo $is_logged_in ? 'user/test.php?type=trial&section=reading&start=1' : 'register.php'; ?>"
                    class="skill-card reading">
                    <div class="skill-icon"
                        style="background: var(--section-reading-bg); color: var(--section-reading);">
                        <i class="fas fa-book-open"></i>
                    </div>
                    <h4>Reading</h4>
                    <div class="meta">60 min · 40 questions · 3 passages</div>
                    <p style="font-size:0.85rem;color:var(--gray-500);margin-bottom:1.25rem;line-height:1.55;">Read
                        academic texts and answer questions including TFNG, matching, and completion types.</p>
                    <span class="take-test-btn"><i class="fas fa-play"></i> Take Test</span>
                </a>

                <!-- Writing -->
                <a href="<?php echo $is_logged_in ? 'user/test.php?type=trial&section=writing&start=1' : 'register.php'; ?>"
                    class="skill-card writing">
                    <div class="skill-icon"
                        style="background: var(--section-writing-bg); color: var(--section-writing);">
                        <i class="fas fa-pen-nib"></i>
                    </div>
                    <h4>Writing</h4>
                    <div class="meta">60 min · 2 tasks</div>
                    <p style="font-size:0.85rem;color:var(--gray-500);margin-bottom:1.25rem;line-height:1.55;">Task 1:
                        Describe visual data (150+ words). Task 2: Write an argumentative essay (250+ words).</p>
                    <span class="take-test-btn"><i class="fas fa-play"></i> Take Test</span>
                </a>

                <!-- Speaking -->
                <a href="<?php echo $is_logged_in ? 'user/test.php?type=trial&section=speaking&start=1' : 'register.php'; ?>"
                    class="skill-card speaking">
                    <div class="skill-icon"
                        style="background: var(--section-speaking-bg); color: var(--section-speaking);">
                        <i class="fas fa-microphone"></i>
                    </div>
                    <h4>Speaking</h4>
                    <div class="meta">11–14 min · 3 parts</div>
                    <p style="font-size:0.85rem;color:var(--gray-500);margin-bottom:1.25rem;line-height:1.55;">Part 1:
                        Interview. Part 2: Cue card long turn. Part 3: Two-way abstract discussion.</p>
                    <span class="take-test-btn"><i class="fas fa-play"></i> Take Test</span>
                </a>
            </div>

            <!-- Full Test CTA -->
            <div style="text-align:center;margin-top:2.5rem;">
                <a href="<?php echo $is_logged_in ? 'user/test.php?type=exam&start=1' : 'register.php'; ?>"
                    class="btn-ielts-primary" style="padding: 0.85rem 2.5rem; font-size: 0.95rem;">
                    <i class="fas fa-play-circle"></i> Take Full Mock Test (All 4 Sections)
                </a>
            </div>
        </div>
    </section>

    <!-- ===== FEATURES ===== -->
    <section class="features-section" id="features">
        <div class="container" style="max-width: var(--max-w);">
            <div class="text-center mb-5">
                <span class="section-tag"><i class="fas fa-sparkles"></i> Why Practice Here</span>
                <h2 class="section-heading">Everything You Need to Succeed</h2>
                <p class="section-desc mx-auto">Built for serious IELTS candidates who want realistic practice,
                    actionable insights, and measurable progress.</p>
            </div>
            <div class="features-grid">
                <div class="feature-card">
                    <div class="feature-icon"
                        style="background: var(--ielts-primary-subtle); color: var(--ielts-primary);">
                        <i class="fas fa-clipboard-check"></i>
                    </div>
                    <h5>Free IELTS Mock Tests</h5>
                    <p>Access a growing collection of practice tests updated to meet the latest IELTS standards. Assess
                        your abilities under real exam pressure.</p>
                </div>
                <div class="feature-card">
                    <div class="feature-icon" style="background: #EFF6FF; color: #3B82F6;">
                        <i class="fas fa-robot"></i>
                    </div>
                    <h5>AI-Powered Scoring</h5>
                    <p>Get instant band score estimates with AI feedback on Writing and Speaking. Detailed evaluation on
                        grammar, vocabulary, coherence and more.</p>
                </div>
                <div class="feature-card">
                    <div class="feature-icon" style="background: #ECFDF5; color: #10B981;">
                        <i class="fas fa-chart-line"></i>
                    </div>
                    <h5>Band Score Tracking</h5>
                    <p>Track your progress over time with per-section analytics. Identify weak areas and focus your
                        study on what matters most.</p>
                </div>
                <div class="feature-card">
                    <div class="feature-icon" style="background: #F5F3FF; color: #8B5CF6;">
                        <i class="fas fa-stopwatch"></i>
                    </div>
                    <h5>Timed Simulations</h5>
                    <p>Practice under real exam conditions with section-specific timers. Build confidence by managing
                        time pressure effectively.</p>
                </div>
                <div class="feature-card">
                    <div class="feature-icon" style="background: #FFFBEB; color: #F59E0B;">
                        <i class="fas fa-magnifying-glass-chart"></i>
                    </div>
                    <h5>Detailed Explanations</h5>
                    <p>Review every answer with clear explanations. Understand why each answer is correct and learn from
                        your mistakes.</p>
                </div>
                <div class="feature-card">
                    <div class="feature-icon" style="background: #FEF2F2; color: #EF4444;">
                        <i class="fas fa-mobile-screen-button"></i>
                    </div>
                    <h5>Practice Anywhere</h5>
                    <p>Fully responsive design works perfectly on desktop, tablet, and mobile — practice whenever and
                        wherever you have time.</p>
                </div>
            </div>
        </div>
    </section>

    <!-- ===== BENEFITS STRIP ===== -->
    <section class="benefits-strip">
        <div class="benefits-heading">
            <h2>Take an IELTS Free Online Test,<br>Ensure You <span>Score Your Best!</span></h2>
        </div>
        <div class="benefits-grid">
            <div class="benefit-item">
                <i class="fas fa-display"></i>
                <h6>Authentic Exam Interface</h6>
            </div>
            <div class="benefit-item">
                <i class="fas fa-bolt"></i>
                <h6>Get Instant Results</h6>
            </div>
            <div class="benefit-item">
                <i class="fas fa-book-open-reader"></i>
                <h6>Detailed Explanations</h6>
            </div>
            <div class="benefit-item">
                <i class="fas fa-brain"></i>
                <h6>AI Examiner Scoring</h6>
            </div>
            <div class="benefit-item">
                <i class="fas fa-chart-column"></i>
                <h6>Track Study Progress</h6>
            </div>
        </div>
        <div style="text-align:center;margin-top:2rem;">
            <a href="<?php echo $is_logged_in ? 'user/packages.php' : 'register.php'; ?>" class="btn-hero-primary"
                style="background:#fff;color:var(--ielts-navy)!important;box-shadow:0 4px 12px rgba(0,0,0,0.2);">
                <i class="fas fa-play-circle"></i> Get Free IELTS Mock Test
            </a>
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
                        The IELTS Academic test measures English language proficiency for people who want to study at
                        university or join professional organizations in English-speaking environments. It assesses four
                        skills: Listening, Reading, Writing, and Speaking.
                    </div>
                </div>
                <div class="faq-item">
                    <button class="faq-question" onclick="toggleFaq(this)">
                        Are all the tests free?
                        <i class="fas fa-chevron-down"></i>
                    </button>
                    <div class="faq-answer">
                        Our online IELTS practice tests are available for free. We also offer premium test packages with
                        additional content, detailed analytics, and AI-powered feedback for a deeper preparation
                        experience.
                    </div>
                </div>
                <div class="faq-item">
                    <button class="faq-question" onclick="toggleFaq(this)">
                        How is the IELTS scored?
                        <i class="fas fa-chevron-down"></i>
                    </button>
                    <div class="faq-answer">
                        Each section is scored on a scale from 0 to 9 in half-band increments (e.g., 6.0, 6.5, 7.0). The
                        Overall Band Score is the average of the four section scores, also rounded to the nearest half
                        band.
                    </div>
                </div>
                <div class="faq-item">
                    <button class="faq-question" onclick="toggleFaq(this)">
                        How long is the IELTS test?
                        <i class="fas fa-chevron-down"></i>
                    </button>
                    <div class="faq-answer">
                        The total test time is approximately 2 hours and 45 minutes: Listening (30 min), Reading (60
                        min), Writing (60 min), and Speaking (11–14 min). The Speaking test may be taken on the same day
                        or scheduled separately.
                    </div>
                </div>
                <div class="faq-item">
                    <button class="faq-question" onclick="toggleFaq(this)">
                        What band score do I need for university?
                        <i class="fas fa-chevron-down"></i>
                    </button>
                    <div class="faq-answer">
                        Most universities require an overall band score of 6.0 to 7.0, with no section below 5.5 or 6.0.
                        Top-tier universities may require 7.0–7.5 or higher. Always check your target institution's
                        specific requirements.
                    </div>
                </div>
                <div class="faq-item">
                    <button class="faq-question" onclick="toggleFaq(this)">
                        Can the mock test scores represent actual IELTS scores?
                        <i class="fas fa-chevron-down"></i>
                    </button>
                    <div class="faq-answer">
                        The mock test is a simulated assessment that aids in self-evaluation. However, the actual IELTS
                        exam has stricter grading standards. The results should be used as a reference for preparation,
                        not as an exact representation of your official score.
                    </div>
                </div>
                <div class="faq-item">
                    <button class="faq-question" onclick="toggleFaq(this)">
                        How does the writing assessment work?
                        <i class="fas fa-chevron-down"></i>
                    </button>
                    <div class="faq-answer">
                        Your writing responses are assessed using AI-powered analysis based on the official IELTS
                        assessment criteria: Task Achievement/Response, Coherence and Cohesion, Lexical Resource, and
                        Grammatical Range and Accuracy. You'll receive a band score estimate and detailed feedback.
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
                <p>Join test-takers who have improved their band scores with our practice platform.</p>
                <?php if ($is_logged_in): ?>
                    <a href="user/" class="btn-ielts-primary"
                        style="background: #fff; color: var(--ielts-primary) !important; padding: 0.85rem 2.5rem; font-size: 1rem; box-shadow: 0 4px 12px rgba(0,0,0,0.2);">
                        <i class="fas fa-play"></i> Go to Dashboard
                    </a>
                <?php else: ?>
                    <a href="register.php" class="btn-ielts-primary"
                        style="background: #fff; color: var(--ielts-primary) !important; padding: 0.85rem 2.5rem; font-size: 1rem; box-shadow: 0 4px 12px rgba(0,0,0,0.2);">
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
                <h6>IELTS Test Library</h6>
                <a
                    href="<?php echo $is_logged_in ? 'user/test.php?type=trial&section=listening&start=1' : 'register.php'; ?>">Listening
                    Tests</a>
                <a
                    href="<?php echo $is_logged_in ? 'user/test.php?type=trial&section=reading&start=1' : 'register.php'; ?>">Reading
                    Tests</a>
                <a
                    href="<?php echo $is_logged_in ? 'user/test.php?type=trial&section=writing&start=1' : 'register.php'; ?>">Writing
                    Tests</a>
                <a
                    href="<?php echo $is_logged_in ? 'user/test.php?type=trial&section=speaking&start=1' : 'register.php'; ?>">Speaking
                    Tests</a>
                <a href="<?php echo $is_logged_in ? 'user/packages.php' : 'register.php'; ?>">Test Collections</a>
            </div>
            <div class="ielts-footer-col">
                <h6>Resources</h6>
                <a href="#">Band Score Guide</a>
                <a href="#">Listening Tips</a>
                <a href="#">Reading Tips</a>
                <a href="#">Writing Tips</a>
                <a href="#">Speaking Tips</a>
            </div>
            <div class="ielts-footer-col">
                <h6>Account</h6>
                <a href="login.php">Sign In</a>
                <a href="register.php">Create Account</a>
                <a href="user/profile.php">My Profile</a>
                <a href="user/">My Results</a>
            </div>
            <div class="ielts-footer-col">
                <h6>Support</h6>
                <a href="contact.php">Contact Us</a>
                <a href="privacy.php">Privacy Policy</a>
                <a href="terms.php">Terms & Conditions</a>
                <a href="#faq">FAQ</a>
            </div>
        </div>

        <div class="ielts-footer-bottom">
            <div class="ielts-footer-brand">
                IELTS<span style="color:var(--ielts-gold-light);margin-left:4px;">Practice</span>
            </div>
            <div style="display:flex;gap:0.75rem;">
                <a href="#" style="color:var(--gray-400);font-size:1rem;transition:color 0.2s;" title="Facebook"><i
                        class="fab fa-facebook"></i></a>
                <a href="#" style="color:var(--gray-400);font-size:1rem;transition:color 0.2s;" title="YouTube"><i
                        class="fab fa-youtube"></i></a>
                <a href="#" style="color:var(--gray-400);font-size:1rem;transition:color 0.2s;" title="TikTok"><i
                        class="fab fa-tiktok"></i></a>
            </div>
        </div>

        <div class="ielts-footer-disclaimer">
            IELTS is jointly owned by British Council, IDP: IELTS Australia and Cambridge University Press & Assessment.
            This website is an independent practice platform and is not affiliated with, endorsed, or approved by any of
            the IELTS partners. All practice materials are created for educational purposes only and do not represent
            actual IELTS test content.
        </div>
        <div class="ielts-footer-copyright">
            <span>&copy; <?php echo date('Y'); ?> <?php echo htmlspecialchars($website_title); ?>. All rights
                reserved.</span>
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

        // Hero carousel
        const slides = document.querySelectorAll('.hero-slide');
        const dots = document.querySelectorAll('.hero-dot');
        let currentSlide = 0;
        let autoplayInterval;

        function goToSlide(index) {
            slides.forEach(s => s.classList.remove('active'));
            dots.forEach(d => d.classList.remove('active'));
            slides[index].classList.add('active');
            dots[index].classList.add('active');
            currentSlide = index;
        }

        function nextSlide() {
            goToSlide((currentSlide + 1) % slides.length);
        }

        function startAutoplay() {
            autoplayInterval = setInterval(nextSlide, 5000);
        }

        dots.forEach(dot => {
            dot.addEventListener('click', () => {
                clearInterval(autoplayInterval);
                goToSlide(parseInt(dot.dataset.target));
                startAutoplay();
            });
        });

        startAutoplay();

        // FAQ toggle
        function toggleFaq(btn) {
            const item = btn.closest('.faq-item');
            const wasActive = item.classList.contains('active');
            document.querySelectorAll('.faq-item').forEach(i => i.classList.remove('active'));
            if (!wasActive) item.classList.add('active');
        }

        // Smooth scroll for anchor links
        document.querySelectorAll('a[href^="#"]').forEach(anchor => {
            anchor.addEventListener('click', function (e) {
                e.preventDefault();
                const target = document.querySelector(this.getAttribute('href'));
                if (target) {
                    target.scrollIntoView({ behavior: 'smooth', block: 'start' });
                    document.getElementById('navLinks')?.classList.remove('mobile-open');
                }
            });
        });
    </script>
</body>

</html>