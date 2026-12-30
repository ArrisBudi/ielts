<?php
session_start();

if (!file_exists('includes/config.php')) {
    die("Config file not found");
}
require_once 'includes/config.php';

if (!isset($conn) || $conn->connect_error) {
    die("Database connection failed: " . ($conn->connect_error ?? "Connection not established"));
}

if (!file_exists('includes/settings.php')) {
    die("Settings file not found");
}
require_once 'includes/settings.php';

$website_title = getWebsiteTitle();
$website_logo = getWebsiteLogo();

$is_logged_in = isset($_SESSION['user_id']);
$is_admin = isset($_SESSION['role']) && $_SESSION['role'] === 'admin';
$is_user = isset($_SESSION['role']) && $_SESSION['role'] === 'student';

// Sample IELTS Listening questions for the free preview
$sample_listening = [
    [
        'pertanyaan' => "What is the main topic of today's lecture?",
        'opsi_a' => "The struggle for independence in Indonesia",
        'opsi_b' => "The history of the Dutch colony",
        'opsi_c' => "The Indonesian national flag",
        'opsi_d' => "The importance of cultural performances",
        'jawaban_benar' => "A"
    ],
    [
        'pertanyaan' => "What is the name of the national flag of Indonesia?",
        'opsi_a' => "Sang Saka Merah Putih",
        'opsi_b' => "The Indonesian Flag",
        'opsi_c' => "The Red and White Flag",
        'opsi_d' => "The Flag of Independence",
        'jawaban_benar' => "A"
    ],
    [
        'pertanyaan' => "How do scientists believe the butterflies navigate?",
        'opsi_a' => "By following other insects.",
        'opsi_b' => "By using the sun and magnetic fields.",
        'opsi_c' => "By memorizing landmarks.",
        'opsi_d' => "By sensing temperature changes.",
        'jawaban_benar' => "B"
    ]
];

// Sample IELTS Reading questions from the IELTS reading bank
$sample_reading = [];
try {
    $readingQuery = $conn->query("
        SELECT q.question_text, q.option_a, q.option_b, q.option_c, q.option_d, q.correct_answer,
               p.title, p.content
        FROM ielts_reading_questions q
        JOIN ielts_passages p ON q.passage_id = p.id
        WHERE q.status = 'active'
        ORDER BY RAND()
        LIMIT 3
    ");
    if ($readingQuery) {
        while ($r = $readingQuery->fetch_assoc()) {
            $sample_reading[] = [
                'pertanyaan' => $r['question_text'],
                'opsi_a' => $r['option_a'],
                'opsi_b' => $r['option_b'],
                'opsi_c' => $r['option_c'],
                'opsi_d' => $r['option_d'],
                'jawaban_benar' => $r['correct_answer'],
                'passage' => $r['content'],
                'passage_title' => $r['title']
            ];
        }
    }
} catch (Throwable $e) {
    $sample_reading = [];
}

$trialSections = [
    'listening' => ['label' => 'Listening', 'icon' => 'fa-headphones', 'color' => '#2563eb', 'desc' => '4 parts, 40 questions. Understand conversations, monologues, and academic talks.'],
    'reading' => ['label' => 'Reading', 'icon' => 'fa-book-open', 'color' => '#16a34a', 'desc' => '3 passages, 40 questions. Practice skimming, scanning, and comprehension.'],
    'writing' => ['label' => 'Writing', 'icon' => 'fa-pen-nib', 'color' => '#7c3aed', 'desc' => 'Task 1 (150+ words) and Task 2 (250+ words) with clear structured prompts.'],
    'speaking' => ['label' => 'Speaking', 'icon' => 'fa-microphone', 'color' => '#d97706', 'desc' => 'Parts 1-3: interview, cue card long turn, and two-way discussion.']
];
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($website_title); ?> - Free IELTS Trial</title>
    <?php echo getFaviconHTML(); ?>
    <meta name="description"
        content="Try our IELTS Academic practice test for free. Experience Listening, Reading, Writing, and Speaking sections.">
    <meta name="keywords" content="IELTS trial, free practice test, IELTS sample questions, English test trial">

    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="includes/tg-theme.css" rel="stylesheet">
    <?php include "includes/theme_loader.php"; ?>

    <style>
        .trial-section-card {
            background: var(--tg-surface);
            border: 1px solid var(--tg-border);
            border-radius: var(--tg-radius);
            padding: 1.75rem;
            transition: all 0.3s;
            height: 100%;
            display: flex;
            flex-direction: column;
        }
        .trial-section-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 15px 40px rgba(30, 64, 175, 0.12);
            border-color: var(--tg-blue);
        }
        .trial-section-icon {
            width: 56px;
            height: 56px;
            border-radius: 16px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.4rem;
            color: #fff;
            margin-bottom: 1rem;
            background: linear-gradient(135deg, var(--tg-blue), var(--tg-blue-light));
        }
        .trial-feature-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 1rem;
        }
        .trial-feature-item {
            text-align: center;
            padding: 1.5rem 1rem;
            background: var(--tg-surface-alt);
            border: 1px solid var(--tg-border);
            border-radius: var(--tg-radius);
            transition: all 0.2s;
        }
        .trial-feature-item:hover {
            transform: translateY(-3px);
            box-shadow: var(--tg-shadow-md);
        }
        .trial-feature-item i {
            font-size: 2rem;
            color: var(--tg-blue);
            margin-bottom: 0.75rem;
            display: block;
        }
        .trial-feature-item h5 {
            font-size: 0.95rem;
            font-weight: 700;
            margin-bottom: 0.25rem;
            color: var(--tg-text);
        }
        .trial-feature-item p {
            font-size: 0.82rem;
            color: var(--tg-text-muted);
            margin: 0;
        }
        .trial-sections-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(240px, 1fr));
            gap: 1.25rem;
            margin-bottom: 1.5rem;
        }
        .sample-question {
            background: var(--tg-surface-alt);
            border-radius: var(--tg-radius-sm);
            padding: 1.25rem;
            margin-bottom: 0.75rem;
            border-left: 3px solid var(--tg-blue);
        }
        .sample-question h6 {
            font-size: 0.85rem;
            font-weight: 700;
            color: var(--tg-blue);
            margin-bottom: 0.5rem;
        }
        .question-options {
            list-style: none;
            padding: 0;
            margin: 0.5rem 0;
            font-size: 0.88rem;
        }
        .question-options li {
            padding: 0.3rem 0;
            color: var(--tg-text);
        }
        .cta-banner {
            background: linear-gradient(135deg, var(--tg-dark) 0%, var(--tg-blue) 100%);
            color: #fff;
            padding: 2.5rem;
            border-radius: 20px;
            text-align: center;
            margin: 2rem 0;
        }
        .cta-banner h3 { color: #fff; margin-bottom: 0.5rem; }
        .cta-banner p { opacity: 0.9; margin-bottom: 1.5rem; }

        .modal-header.tg-modal-header {
            background: linear-gradient(135deg, var(--tg-dark), var(--tg-blue));
            color: #fff;
            border-radius: 16px 16px 0 0;
        }
        .modal-content { border-radius: 16px; border: none; overflow: hidden; }
    </style>
</head>

<body class="tg-body">

    <nav class="tg-navbar" id="tgNavbar">
        <div class="container">
            <a class="tg-brand" href="index.php">
                <?php if (!empty($website_logo) && file_exists($website_logo)): ?>
                    <img src="<?php echo htmlspecialchars($website_logo); ?>" alt="Logo">
                <?php else: ?>
                    <i class="fas fa-graduation-cap"></i>
                <?php endif; ?>
                <?php echo htmlspecialchars($website_title); ?>
            </a>

            <button class="tg-menu-toggle" onclick="document.getElementById('tgNavLinks').classList.toggle('mobile-open')">
                <i class="fas fa-bars"></i>
            </button>

            <ul class="tg-nav-links" id="tgNavLinks">
                <li><a href="index.php">Home</a></li>
                <li class="divider"></li>
                <li><a href="trial.php" class="active">Free Trial</a></li>
                <li class="divider"></li>
                <?php if ($is_logged_in): ?>
                    <?php if ($is_admin): ?>
                        <li><a href="admin/index.php"><i class="fas fa-tachometer-alt" style="margin-right:4px"></i>Admin</a></li>
                    <?php elseif ($is_user): ?>
                        <li><a href="user/index.php"><i class="fas fa-user" style="margin-right:4px"></i>Dashboard</a></li>
                    <?php endif; ?>
                    <li class="divider"></li>
                    <li><a href="logout.php"><i class="fas fa-sign-out-alt" style="margin-right:4px"></i>Logout</a></li>
                <?php else: ?>
                    <li><a href="login.php" class="btn-login-nav">Login</a></li>
                    <li><a href="register.php" class="btn-purchase">Register</a></li>
                <?php endif; ?>
            </ul>
        </div>
    </nav>

    <div class="tg-hero">
        <div style="max-width:var(--tg-max-w); margin:0 auto; padding:0 1.5rem;">
            <div class="hero-icon"><i class="fas fa-flask"></i></div>
            <h1>Try IELTS Academic for Free!</h1>
            <p>Experience our IELTS Academic practice platform covering all four sections: Listening, Reading, Writing, and Speaking.</p>
            <div style="margin-top:1.5rem; display:flex; gap:0.75rem; justify-content:center; flex-wrap:wrap;">
                <a href="#trial-sections" class="btn-tg-primary btn-tg-lg" style="background:rgba(255,255,255,0.15); border:1.5px solid rgba(255,255,255,0.3);">
                    <i class="fas fa-play" style="margin-right:0.4rem"></i> Start Free Trial
                </a>
                <?php if ($is_logged_in): ?>
                    <a href="user/packages.php" class="btn-tg-primary btn-tg-lg">
                        <i class="fas fa-box-open" style="margin-right:0.4rem"></i> View Full Packages
                    </a>
                <?php else: ?>
                    <a href="register.php" class="btn-tg-primary btn-tg-lg">
                        <i class="fas fa-user-plus" style="margin-right:0.4rem"></i> Register for Full Access
                    </a>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <div class="tg-main with-hero">

        <div class="tg-section tg-animate">
            <div class="tg-text-center tg-mb-lg">
                <div class="tg-section-title" style="justify-content:center">
                    <span class="icon"><i class="fas fa-flask"></i></span>
                    What's Included in This Trial
                </div>
                <p class="tg-text-muted tg-text-sm">Get a taste of our complete IELTS Academic preparation system</p>
            </div>

            <div class="trial-feature-grid">
                <div class="trial-feature-item">
                    <i class="fas fa-headphones"></i>
                    <h5>Listening</h5>
                    <p>Conversations, monologues, and academic talks</p>
                </div>
                <div class="trial-feature-item">
                    <i class="fas fa-book-open"></i>
                    <h5>Reading</h5>
                    <p>Academic passages with varied question types</p>
                </div>
                <div class="trial-feature-item">
                    <i class="fas fa-pen-nib"></i>
                    <h5>Writing</h5>
                    <p>Task 1 and Task 2 prompts</p>
                </div>
                <div class="trial-feature-item">
                    <i class="fas fa-microphone"></i>
                    <h5>Speaking</h5>
                    <p>Parts 1-3 practice topics</p>
                </div>
            </div>
        </div>

        <div id="trial-sections" class="trial-sections-grid tg-animate">
            <!-- Listening -->
            <div class="trial-section-card">
                <div class="trial-section-icon"><i class="fas fa-headphones"></i></div>
                <h5 style="font-weight:700; margin-bottom:0.5rem;">Listening</h5>
                <p class="tg-text-muted tg-text-sm" style="margin-bottom:1rem;">Test your ability to understand spoken English across IELTS Listening parts.</p>
                <div style="margin-bottom:1rem;">
                    <small style="font-weight:700; display:block; margin-bottom:0.25rem; font-size:0.8rem;">Audio 1 (For Questions 1-2):</small>
                    <iframe width="100%" height="80" scrolling="no" frameborder="no" allow="autoplay; encrypted-media" src="https://w.soundcloud.com/player/?url=<?php echo urlencode('https://soundcloud.com/johan-194008712/686b16d9f3ea0-1'); ?>&color=%232563eb&auto_play=false&hide_related=true&show_comments=false&show_user=false&show_reposts=false&show_teaser=false&sharing=false&like=false&show_playcount=false&visual=false" style="border-radius:6px; margin-bottom: 0.5rem;"></iframe>
                    <small style="font-weight:700; display:block; margin:0.5rem 0 0.25rem; font-size:0.8rem;">Audio 2 (For Question 3):</small>
                    <iframe width="100%" height="80" scrolling="no" frameborder="no" allow="autoplay; encrypted-media" src="https://w.soundcloud.com/player/?url=<?php echo urlencode('https://soundcloud.com/johan-194008712/686b0ffde803b-2'); ?>&color=%232563eb&auto_play=false&hide_related=true&show_comments=false&show_user=false&show_reposts=false&show_teaser=false&sharing=false&like=false&show_playcount=false&visual=false" style="border-radius:6px;"></iframe>
                </div>
                <div class="tg-mt-auto d-flex flex-column gap-2">
                    <button class="btn-tg-primary tg-w-full" onclick="showSampleQuestions('listening')">
                        <i class="fas fa-eye" style="margin-right:0.4rem"></i> View Sample Questions
                    </button>
                    <a href="<?php echo $is_logged_in ? 'user/test.php?type=trial&section=listening&start=1' : 'register.php'; ?>" class="btn-tg-outline tg-w-full">
                        <i class="fas fa-play" style="margin-right:0.4rem"></i> Start Listening Trial
                    </a>
                </div>
            </div>

            <!-- Reading -->
            <div class="trial-section-card">
                <div class="trial-section-icon" style="background:linear-gradient(135deg, #16a34a, #22c55e);"><i class="fas fa-book-open"></i></div>
                <h5 style="font-weight:700; margin-bottom:0.5rem;">Reading</h5>
                <p class="tg-text-muted tg-text-sm" style="margin-bottom:1rem;">Assess your ability to understand academic written texts and question types.</p>
                <div class="tg-mt-auto d-flex flex-column gap-2">
                    <button class="btn-tg-primary tg-w-full" onclick="showSampleQuestions('reading')">
                        <i class="fas fa-eye" style="margin-right:0.4rem"></i> View Sample Questions
                    </button>
                    <a href="<?php echo $is_logged_in ? 'user/test.php?type=trial&section=reading&start=1' : 'register.php'; ?>" class="btn-tg-outline tg-w-full">
                        <i class="fas fa-play" style="margin-right:0.4rem"></i> Start Reading Trial
                    </a>
                </div>
            </div>

            <!-- Writing -->
            <div class="trial-section-card">
                <div class="trial-section-icon" style="background:linear-gradient(135deg, #7c3aed, #a78bfa);"><i class="fas fa-pen-nib"></i></div>
                <h5 style="font-weight:700; margin-bottom:0.5rem;">Writing</h5>
                <p class="tg-text-muted tg-text-sm" style="margin-bottom:1rem;">Practice Task 1 data description and Task 2 essay prompts.</p>
                <div class="tg-mt-auto d-flex flex-column gap-2">
                    <a href="<?php echo $is_logged_in ? 'user/test.php?type=trial&section=writing&start=1' : 'register.php'; ?>" class="btn-tg-primary tg-w-full">
                        <i class="fas fa-play" style="margin-right:0.4rem"></i> Start Writing Trial
                    </a>
                </div>
            </div>

            <!-- Speaking -->
            <div class="trial-section-card">
                <div class="trial-section-icon" style="background:linear-gradient(135deg, #d97706, #f59e0b);"><i class="fas fa-microphone"></i></div>
                <h5 style="font-weight:700; margin-bottom:0.5rem;">Speaking</h5>
                <p class="tg-text-muted tg-text-sm" style="margin-bottom:1rem;">Practice IELTS Speaking Parts 1-3: interview, cue card, and discussion.</p>
                <div class="tg-mt-auto d-flex flex-column gap-2">
                    <a href="<?php echo $is_logged_in ? 'user/test.php?type=trial&section=speaking&start=1' : 'register.php'; ?>" class="btn-tg-primary tg-w-full">
                        <i class="fas fa-play" style="margin-right:0.4rem"></i> Start Speaking Trial
                    </a>
                </div>
            </div>
        </div>

        <?php if (!$is_logged_in): ?>
            <div class="cta-banner tg-animate">
                <h3><i class="fas fa-rocket" style="margin-right:0.5rem"></i>Ready for the Full Experience?</h3>
                <p class="tg-text-sm">Register now to access complete IELTS practice tests, detailed band analytics, and certificates!</p>
                <a href="register.php" class="btn-tg-primary btn-tg-lg" style="background:rgba(255,255,255,0.15); border:1.5px solid rgba(255,255,255,0.3);">
                    <i class="fas fa-user-plus" style="margin-right:0.4rem"></i> Register Free Account
                </a>
            </div>
        <?php endif; ?>
    </div>

    <footer class="tg-footer">
        <div class="tg-footer-grid">
            <div class="tg-footer-col">
                <h6>Quick Links</h6>
                <a href="index.php">Home</a>
                <a href="trial.php">Free Trial</a>
                <a href="register.php">Register</a>
            </div>
            <div class="tg-footer-col">
                <h6>Sections</h6>
                <a href="#trial-sections">Listening</a>
                <a href="#trial-sections">Reading</a>
                <a href="#trial-sections">Writing</a>
                <a href="#trial-sections">Speaking</a>
            </div>
            <div class="tg-footer-col">
                <h6>Account</h6>
                <a href="login.php">Login</a>
                <a href="register.php">Register</a>
            </div>
        </div>
        <div class="tg-footer-copyright">
            <span>&copy; 2025 <?php echo htmlspecialchars($website_title); ?>. All rights reserved.</span>
            <span>Developed with <span style="color:#ef4444">❤️</span> by <a href="https://google.com" target="_blank">Osee Digital</a></span>
        </div>
    </footer>

    <!-- Interactive Sample Modal -->
    <div class="modal fade" id="sampleModal" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header tg-modal-header">
                    <h5 class="modal-title" id="sampleModalTitle" style="color:#fff;">Sample Questions</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body" id="sampleModalBody"></div>
                <div class="modal-footer" style="border-top: 1px solid var(--tg-border);">
                    <button type="button" class="btn-tg-outline" data-bs-dismiss="modal">Close</button>
                    <button type="button" class="btn-tg-primary" id="submitQuizBtn" onclick="submitQuiz()" style="display:none;">
                        <i class="fas fa-check-circle" style="margin-right:0.4rem"></i> Submit Answers
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- Results Modal -->
    <div class="modal fade" id="resultModal" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header tg-modal-header">
                    <h5 class="modal-title" style="color:#fff;"><i class="fas fa-chart-bar" style="margin-right:0.5rem"></i> Sample Result</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body" id="resultModalBody"></div>
                <div class="modal-footer" style="border-top: 1px solid var(--tg-border);">
                    <button type="button" class="btn-tg-outline" data-bs-dismiss="modal">Close</button>
                    <?php if (!$is_logged_in): ?>
                        <a href="register.php" class="btn-tg-primary"><i class="fas fa-user-plus" style="margin-right:0.4rem"></i> Register for Full Test</a>
                    <?php else: ?>
                        <a href="user/packages.php" class="btn-tg-primary"><i class="fas fa-box-open" style="margin-right:0.4rem"></i> View Full Packages</a>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        window.addEventListener('scroll', function () {
            const navbar = document.getElementById('tgNavbar');
            navbar.classList.toggle('scrolled', window.scrollY > 30);
        });

        const questions = {
            listening: <?php echo json_encode($sample_listening); ?>,
            reading: <?php echo json_encode($sample_reading); ?>
        };

        let currentSection = null;
        let userAnswers = { listening: {}, reading: {} };

        function esc(value) {
            return String(value ?? '')
                .replace(/&/g, '&amp;')
                .replace(/</g, '&lt;')
                .replace(/>/g, '&gt;')
                .replace(/"/g, '&quot;')
                .replace(/'/g, '&#39;');
        }

        function showSampleQuestions(section) {
            currentSection = section;
            const modal = new bootstrap.Modal(document.getElementById('sampleModal'));
            const modalTitle = document.getElementById('sampleModalTitle');
            const modalBody = document.getElementById('sampleModalBody');
            const submitBtn = document.getElementById('submitQuizBtn');

            const titles = {
                listening: 'Listening',
                reading: 'Reading'
            };
            const icons = { listening: 'headphones', reading: 'book-open' };
            modalTitle.innerHTML = `<i class="fas fa-${icons[section]}" style="margin-right:0.5rem"></i> ${titles[section]} — Sample Questions`;

            let html = `<p class="text-muted mb-3" style="font-size:0.9rem;">Select the best answer for each question. Click <strong>Submit Answers</strong> when done.</p>`;
            const qs = questions[section];

            if (!qs || qs.length === 0) {
                html = `<div class="tg-alert info"><i class="fas fa-info-circle" style="margin-right:0.4rem"></i> No sample questions are available right now. Please start the trial or register for full access.</div>`;
                submitBtn.style.display = 'none';
            } else {
                qs.forEach((q, i) => {
                    const existingAnswer = userAnswers[section][i] || '';
                    html += `<div class="sample-question" id="q-${section}-${i}">`;
                    html += `<h6>Question ${i + 1}</h6>`;
                    if (q.passage) {
                        html += `<div style="background:#fff; border-left:3px solid var(--tg-blue); padding:0.75rem; margin-bottom:0.75rem; border-radius:6px; font-size:0.88rem; max-height:200px; overflow-y:auto;">
                            <strong>${esc(q.passage_title || 'Reading Passage')}:</strong><br>${esc(String(q.passage).substring(0, 400))}${String(q.passage).length > 400 ? '...' : ''}
                        </div>`;
                    }
                    html += `<p><strong>${esc(q.pertanyaan)}</strong></p>`;
                    ['A', 'B', 'C', 'D'].forEach(opt => {
                        const optKey = 'opsi_' + opt.toLowerCase();
                        const checked = existingAnswer === opt ? 'checked' : '';
                        html += `<div class="form-check" style="padding:0.3rem 0; padding-left:1.5rem;">
                            <input class="form-check-input" type="radio" name="trial_q_${section}_${i}" id="q_${section}_${i}_${opt}" value="${opt}" ${checked} onchange="userAnswers['${section}'][${i}]='${opt}'">
                            <label class="form-check-label" for="q_${section}_${i}_${opt}" style="cursor:pointer;">(${opt}) ${esc(q[optKey])}</label>
                        </div>`;
                    });
                    html += `</div>`;
                });
                submitBtn.style.display = 'inline-block';
            }

            modalBody.innerHTML = html;
            modal.show();
        }

        function submitQuiz() {
            const answers = userAnswers[currentSection] || {};
            const qs = questions[currentSection] || [];
            let answered = 0;
            for (const key in answers) {
                if (answers[key]) answered++;
            }
            if (answered === 0) {
                alert('Please answer at least one question before submitting.');
                return;
            }

            let correct = 0;
            qs.forEach((q, i) => {
                if (answers[i] && answers[i] === q.jawaban_benar) correct++;
            });
            const pct = qs.length > 0 ? Math.round((correct / qs.length) * 100) : 0;

            bootstrap.Modal.getInstance(document.getElementById('sampleModal')).hide();

            const sectionLabel = currentSection === 'listening' ? 'Listening' : 'Reading';
            const resultHtml = `
                <div style="text-align:center; margin-bottom:1.5rem;">
                    <div style="width:120px; height:120px; border-radius:50%; background:linear-gradient(135deg, var(--tg-dark), var(--tg-blue)); color:#fff; display:flex; flex-direction:column; align-items:center; justify-content:center; margin:0 auto 1rem;">
                        <span style="font-size:2rem; font-weight:800; line-height:1;">${correct}/${qs.length}</span>
                        <span style="font-size:0.7rem; opacity:0.8;">correct</span>
                    </div>
                    <span class="badge rounded-pill" style="background:var(--tg-blue); color:#fff; padding:0.4rem 1rem;">${sectionLabel} sample accuracy: ${pct}%</span>
                </div>
                <div class="sample-question">
                    <h6>Sample Answer Review</h6>
                    ${qs.map((q, i) => {
                        const ua = answers[i] || '';
                        const ok = ua === q.jawaban_benar;
                        const label = !ua ? 'Not answered' : ok ? `Correct (${esc(ua)})` : `Your answer: ${esc(ua)} — Correct: ${esc(q.jawaban_benar)}`;
                        return `<div style="padding:0.4rem 0; border-bottom:1px solid var(--tg-border); font-size:0.86rem;">
                            <strong>Q${i + 1}:</strong> ${label}
                        </div>`;
                    }).join('')}
                </div>
                <div style="background:linear-gradient(135deg, var(--tg-dark), var(--tg-blue)); color:#fff; padding:1.25rem; border-radius:12px; text-align:center; margin-top:1rem;">
                    <p style="opacity:0.9; margin:0; font-size:0.88rem;">
                        This is a short sample preview, not an official IELTS band score.
                        Start the full free trial for section-timed practice and IELTS band feedback across Listening, Reading, Writing, and Speaking.
                    </p>
                </div>
            `;

            document.getElementById('resultModalBody').innerHTML = resultHtml;
            setTimeout(() => {
                new bootstrap.Modal(document.getElementById('resultModal')).show();
            }, 300);
        }

        document.querySelectorAll('a[href^="#"]').forEach(anchor => {
            anchor.addEventListener('click', function (e) {
                e.preventDefault();
                const target = document.querySelector(this.getAttribute('href'));
                if (target) {
                    const offsetTop = target.offsetTop - 80;
                    window.scrollTo({ top: offsetTop, behavior: 'smooth' });
                }
            });
        });

        const observer = new IntersectionObserver((entries) => {
            entries.forEach(entry => {
                if (entry.isIntersecting) entry.target.classList.add('visible');
            });
        }, { threshold: 0.1 });
        document.querySelectorAll('.tg-animate').forEach(el => observer.observe(el));
    </script>
</body>

</html>
