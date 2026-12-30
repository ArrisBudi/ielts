<?php
session_start();
require_once 'includes/config.php';
require_once 'includes/settings.php';
require_once 'includes/security.php';

$website_title = getWebsiteTitle();
$website_logo = getWebsiteLogo();
$is_logged_in = isset($_SESSION['user_id']);
$is_admin = isset($_SESSION['role']) && $_SESSION['role'] === 'admin';
$is_user = isset($_SESSION['role']) && $_SESSION['role'] === 'student';

// Handle form submission
$form_submitted = false;
$form_error = false;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_verify()) {
        $form_error = 'Sesi keamanan tidak valid. Silakan muat ulang halaman dan coba lagi.';
    } else {
    $name = trim($_POST['name'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $subject = trim($_POST['subject'] ?? '');
    $message = trim($_POST['message'] ?? '');

    if (!empty($name) && !empty($email) && !empty($subject) && !empty($message)) {
        try {
            $conn->query("CREATE TABLE IF NOT EXISTS `contact_messages` (
                `id` INT AUTO_INCREMENT PRIMARY KEY,
                `name` VARCHAR(255) NOT NULL,
                `email` VARCHAR(255) NOT NULL,
                `subject` VARCHAR(255) NOT NULL,
                `message` TEXT NOT NULL,
                `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
            $stmt = $conn->prepare("INSERT INTO contact_messages (name, email, subject, message) VALUES (?, ?, ?, ?)");
            if ($stmt) {
                $stmt->bind_param("ssss", $name, $email, $subject, $message);
                if ($stmt->execute()) {
                    $form_submitted = true;
                } else {
                    $form_error = 'Gagal mengirim pesan. Silakan coba lagi.';
                }
            } else {
                $form_error = 'Gagal mengirim pesan. Silakan coba lagi.';
            }
        } catch (Exception $e) {
            $form_error = 'Gagal mengirim pesan. Silakan coba lagi.';
        }
    } else {
        $form_error = 'Harap lengkapi semua field yang diperlukan.';
    }
    }
}
$missing_fields = $form_error === 'Harap lengkapi semua field yang diperlukan.';
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Kontak Support - <?php echo htmlspecialchars($website_title); ?></title>
    <?php echo getFaviconHTML(); ?>
    <?php echo getHreflangTags(); ?>
    <meta name="description" content="Hubungi tim support <?php echo htmlspecialchars($website_title); ?> untuk bantuan, pertanyaan, atau masukan terkait platform simulasi IELTS Academic.">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="includes/tg-theme.css" rel="stylesheet">
    <?php include "includes/theme_loader.php"; ?>
    <style>
        .contact-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 1.5rem;
            margin-bottom: 1.5rem;
        }
        .contact-form-card {
            background: var(--tg-surface);
            border: 1px solid var(--tg-border);
            border-radius: 20px;
            padding: 2rem;
            box-shadow: var(--tg-shadow-sm);
        }
        .contact-form-card h3 {
            font-size: 1.15rem;
            font-weight: 700;
            margin-bottom: 0.25rem;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }
        .contact-form-card h3 .icon {
            width: 28px;
            height: 28px;
            background: var(--tg-blue);
            color: #fff;
            border-radius: 8px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 0.85rem;
        }
        .contact-form-card .subtitle {
            font-size: 0.85rem;
            color: var(--tg-text-muted);
            margin-bottom: 1.5rem;
        }
        .form-group {
            margin-bottom: 1.15rem;
        }
        .form-group label {
            display: block;
            font-weight: 600;
            font-size: 0.88rem;
            color: var(--tg-text);
            margin-bottom: 0.4rem;
        }
        .form-group label .required {
            color: #dc2626;
            margin-left: 0.15rem;
        }
        .contact-form-card .tg-form-control[aria-invalid="true"] {
            border-color: #dc2626;
        }
        .contact-form-card .tg-form-control[aria-invalid="true"]:focus {
            box-shadow: 0 0 0 3px rgba(220, 38, 38, 0.12);
        }
        .tg-body :where(a, button, input, select, textarea, [tabindex]):focus-visible {
            outline: 3px solid rgba(30, 64, 175, 0.5);
            outline-offset: 2px;
        }
        .contact-form-card .btn-tg-primary {
            min-height: 46px;
            font-weight: 700;
        }
        .form-group textarea.tg-form-control {
            min-height: 140px;
            resize: vertical;
        }
        .form-group select.tg-form-control {
            appearance: none;
            background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' fill='none' viewBox='0 0 24 24' stroke='%239ca3af'%3E%3Cpath stroke-linecap='round' stroke-linejoin='round' stroke-width='2' d='M19 9l-7 7-7-7'/%3E%3C/svg%3E");
            background-repeat: no-repeat;
            background-position: right 1rem center;
            background-size: 1.2rem;
            padding-right: 2.5rem;
        }

        /* Contact Info Cards */
        .contact-info-card {
            background: var(--tg-surface);
            border: 1px solid var(--tg-border);
            border-radius: 20px;
            padding: 2rem;
            box-shadow: var(--tg-shadow-sm);
        }
        .contact-info-card h3 {
            font-size: 1.15rem;
            font-weight: 700;
            margin-bottom: 1.5rem;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }
        .contact-info-card h3 .icon {
            width: 28px;
            height: 28px;
            background: var(--tg-blue);
            color: #fff;
            border-radius: 8px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 0.85rem;
        }
        .info-item {
            display: flex;
            align-items: flex-start;
            gap: 1rem;
            padding: 1rem 1.25rem;
            background: var(--tg-surface-alt);
            border-radius: 14px;
            margin-bottom: 0.75rem;
            transition: all 0.2s;
        }
        .info-item:hover {
            background: #f0f4ff;
            transform: translateX(4px);
        }
        .info-item .info-icon {
            width: 44px;
            height: 44px;
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.1rem;
            flex-shrink: 0;
        }
        .info-icon.blue { background: #dbeafe; color: var(--tg-blue); }
        .info-icon.green { background: #dcfce7; color: #16a34a; }
        .info-icon.purple { background: #ede9fe; color: #7c3aed; }
        .info-icon.amber { background: #fef3c7; color: #d97706; }
        .info-item h6 {
            font-weight: 600;
            margin: 0 0 0.15rem;
            font-size: 0.92rem;
            color: var(--tg-text);
        }
        .info-item p {
            margin: 0;
            font-size: 0.82rem;
            color: var(--tg-text-muted);
            line-height: 1.5;
        }
        .info-item a {
            color: var(--tg-blue);
            text-decoration: none;
            font-weight: 500;
        }
        .info-item a:hover { text-decoration: underline; }

        /* Social Links */
        .contact-social {
            display: flex;
            gap: 0.75rem;
            margin-top: 1.5rem;
            padding-top: 1.5rem;
            border-top: 1px solid var(--tg-border);
        }
        .contact-social a {
            width: 44px;
            height: 44px;
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.2rem;
            color: #fff;
            text-decoration: none;
            transition: all 0.2s;
        }
        .contact-social a:hover { transform: translateY(-3px); box-shadow: 0 6px 15px rgba(0,0,0,0.15); }
        .contact-social .fb { background: #1877f2; }
        .contact-social .yt { background: #ff0000; }
        .contact-social .ig { background: linear-gradient(135deg, #f09433, #e6683c, #dc2743, #cc2366, #bc1888); }
        .contact-social .wa { background: #25d366; }

        /* Quick links */
        .quick-links {
            margin-top: 1.5rem;
            padding-top: 1.5rem;
            border-top: 1px solid var(--tg-border);
        }
        .quick-links h6 {
            font-weight: 700;
            font-size: 0.88rem;
            margin-bottom: 0.75rem;
            color: var(--tg-text);
        }
        .quick-link-item {
            display: flex;
            align-items: center;
            gap: 0.75rem;
            padding: 0.65rem 1rem;
            background: var(--tg-surface-alt);
            border-radius: 10px;
            margin-bottom: 0.5rem;
            text-decoration: none;
            color: var(--tg-text);
            font-size: 0.85rem;
            font-weight: 500;
            transition: all 0.2s;
        }
        .quick-link-item:hover { background: #f0f4ff; color: var(--tg-blue); transform: translateX(4px); }
        .quick-link-item i { color: var(--tg-blue); width: 16px; text-align: center; }
        .quick-link-item .chevron { margin-left: auto; color: #d1d5db; font-size: 0.75rem; }

        /* Responsive */
        @media (max-width: 768px) {
            .contact-grid { grid-template-columns: 1fr; gap: 1rem; }
        }
        @media (max-width: 480px) {
            .contact-form-card, .contact-info-card { padding: 1.25rem; border-radius: 16px; }
            .contact-social { flex-wrap: wrap; }
            .info-item { padding: 0.85rem 1rem; }
            .info-item:hover, .quick-link-item:hover { transform: none; }
        }
    </style>
</head>
<body class="tg-body">

    <!-- NAVBAR -->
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
            <button type="button" class="tg-menu-toggle" id="tgMenuToggle" aria-label="Toggle navigation menu" aria-controls="tgNavLinks" aria-expanded="false">
                <i class="fas fa-bars" aria-hidden="true"></i>
            </button>
            <ul class="tg-nav-links" id="tgNavLinks">
                <li><a href="index.php">Home</a></li>
                <li class="divider"></li>
                <li><a href="index.php#features">Features</a></li>
                <li class="divider"></li>
                <li><a href="index.php#faq">FAQ</a></li>
                <li class="divider"></li>
                <li><a href="trial.php">Free Trial</a></li>
                <?php if ($is_logged_in): ?>
                    <li class="divider"></li>
                    <li><a href="user/index.php" class="btn-purchase">Go to Dashboard</a></li>
                    <li><a href="logout.php" class="btn-login-nav">Logout</a></li>
                <?php else: ?>
                    <li class="divider"></li>
                    <li><a href="register.php" class="btn-purchase">Get Started</a></li>
                    <li><a href="login.php" class="btn-login-nav">Login</a></li>
                <?php endif; ?>
            </ul>
        </div>
    </nav>

    <!-- HERO -->
    <div class="tg-hero">
        <div class="hero-icon"><i class="fas fa-headset"></i></div>
        <h1>Kontak Support</h1>
        <p>Ada pertanyaan atau butuh bantuan? Tim kami siap membantu Anda</p>
    </div>

    <!-- CONTENT -->
    <div class="tg-main with-hero">

        <div class="contact-grid">
            <!-- Contact Form -->
            <div class="contact-form-card tg-animate">
                <h3>
                    <span class="icon"><i class="fas fa-paper-plane"></i></span>
                    Kirim Pesan
                </h3>
                <p class="subtitle">Isi form di bawah dan kami akan membalas secepatnya</p>

                <?php if ($form_submitted): ?>
                    <div class="tg-alert success" role="status" style="margin-bottom:1rem;">
                        <i class="fas fa-check-circle" aria-hidden="true"></i>
                        Pesan Anda berhasil dikirim! Kami akan membalas dalam 1-2 hari kerja.
                    </div>
                <?php endif; ?>

                <?php if ($form_error): ?>
                    <div class="tg-alert error" id="contactFormError" role="alert" style="margin-bottom:1rem;">
                        <i class="fas fa-exclamation-circle" aria-hidden="true"></i>
                        <?php echo htmlspecialchars($form_error); ?>
                    </div>
                <?php endif; ?>

                <form method="POST" action="contact.php" id="contactForm">
                    <?php echo csrf_field(); ?>
                    <div class="form-group">
                        <label for="contactName">Nama Lengkap <span class="required" aria-hidden="true">*</span></label>
                        <input type="text" name="name" id="contactName" class="tg-form-control" placeholder="Masukkan nama lengkap Anda"
                               value="<?php echo $is_logged_in && isset($_SESSION['full_name']) ? htmlspecialchars($_SESSION['full_name']) : ''; ?>" autocomplete="name" required<?php echo $missing_fields ? ' aria-invalid="true" aria-describedby="contactFormError"' : ''; ?>>
                    </div>

                    <div class="form-group">
                        <label for="contactEmail">Email <span class="required" aria-hidden="true">*</span></label>
                        <input type="email" name="email" id="contactEmail" class="tg-form-control" placeholder="Masukkan alamat email Anda" autocomplete="email" required<?php echo $missing_fields ? ' aria-invalid="true" aria-describedby="contactFormError"' : ''; ?>>
                    </div>

                    <div class="form-group">
                        <label for="contactSubject">Subjek <span class="required" aria-hidden="true">*</span></label>
                        <select name="subject" id="contactSubject" class="tg-form-control" required<?php echo $missing_fields ? ' aria-invalid="true" aria-describedby="contactFormError"' : ''; ?>>
                            <option value="" disabled selected>Pilih subjek</option>
                            <option value="general">Pertanyaan Umum</option>
                            <option value="technical">Masalah Teknis</option>
                            <option value="payment">Pembayaran & Paket</option>
                            <option value="account">Akun & Login</option>
                            <option value="content">Konten & Soal</option>
                            <option value="feedback">Saran & Masukan</option>
                            <option value="other">Lainnya</option>
                        </select>
                    </div>

                    <div class="form-group">
                        <label for="contactMessage">Pesan <span class="required" aria-hidden="true">*</span></label>
                        <textarea name="message" id="contactMessage" class="tg-form-control" placeholder="Jelaskan pertanyaan atau masalah Anda secara detail..." required<?php echo $missing_fields ? ' aria-invalid="true" aria-describedby="contactFormError"' : ''; ?>></textarea>
                    </div>

                    <button type="submit" class="btn-tg-primary" style="width:100%;padding:0.75rem;">
                        <i class="fas fa-paper-plane me-2" aria-hidden="true"></i> Kirim Pesan
                    </button>
                </form>
            </div>

            <!-- Contact Info -->
            <div class="contact-info-card tg-animate">
                <h3>
                    <span class="icon"><i class="fas fa-info-circle"></i></span>
                    Informasi Kontak
                </h3>

                <div class="info-item">
                    <div class="info-icon blue"><i class="fas fa-envelope"></i></div>
                    <div>
                        <h6>Email Support</h6>
                        <p><a href="mailto:support@ielts-practice.com">support@ielts-practice.com</a></p>
                        <p>Balas dalam 1-2 hari kerja</p>
                    </div>
                </div>

                <div class="info-item">
                    <div class="info-icon green"><i class="fab fa-whatsapp"></i></div>
                    <div>
                        <h6>WhatsApp</h6>
                        <p><a href="https://wa.me/6285643597072">+62 856-4359-7072</a></p>
                        <p>Senin - Jumat, 08.00 - 17.00 WIB</p>
                    </div>
                </div>

                <div class="info-item">
                    <div class="info-icon purple"><i class="fas fa-clock"></i></div>
                    <div>
                        <h6>Jam Operasional</h6>
                        <p>Senin - Jumat: 08.00 - 17.00 WIB</p>
                        <p>Sabtu: 09.00 - 14.00 WIB</p>
                    </div>
                </div>

                <div class="info-item">
                    <div class="info-icon amber"><i class="fas fa-map-marker-alt"></i></div>
                    <div>
                        <h6>Lokasi</h6>
                        <p>Yogyakarta, Indonesia</p>
                    </div>
                </div>

                <!-- Social Links -->
                <div class="contact-social">
                    <a href="#" class="fb" title="Facebook"><i class="fab fa-facebook-f"></i></a>
                    <a href="#" class="yt" title="YouTube"><i class="fab fa-youtube"></i></a>
                    <a href="#" class="ig" title="Instagram"><i class="fab fa-instagram"></i></a>
                    <a href="https://wa.me/6285643597072" class="wa" title="WhatsApp"><i class="fab fa-whatsapp"></i></a>
                </div>

                <!-- Quick Links -->
                <div class="quick-links">
                    <h6>Tautan Cepat</h6>
                    <a href="index.php#faq" class="quick-link-item">
                        <i class="fas fa-question-circle"></i>
                        FAQ - Pertanyaan Umum
                        <i class="fas fa-chevron-right chevron"></i>
                    </a>
                    <a href="privacy.php" class="quick-link-item">
                        <i class="fas fa-shield-alt"></i>
                        Kebijakan Privasi
                        <i class="fas fa-chevron-right chevron"></i>
                    </a>
                    <a href="terms.php" class="quick-link-item">
                        <i class="fas fa-file-contract"></i>
                        Ketentuan Layanan
                        <i class="fas fa-chevron-right chevron"></i>
                    </a>
                    <a href="trial.php" class="quick-link-item">
                        <i class="fas fa-flask"></i>
                        Coba Free Trial
                        <i class="fas fa-chevron-right chevron"></i>
                    </a>
                </div>
            </div>
        </div>

    </div>

    <!-- FOOTER -->
    <footer class="tg-footer">
        <div class="tg-footer-grid">
            <div class="tg-footer-col">
                <h6>Simulation</h6>
                <a href="<?php echo $is_logged_in ? 'user/index.php' : 'login.php'; ?>">Home</a>
                <a href="<?php echo $is_logged_in ? 'user/packages.php' : 'login.php'; ?>">Packages</a>
                <a href="trial.php">Free Trial</a>
            </div>
            <div class="tg-footer-col">
                <h6>Practice</h6>
                <a href="<?php echo $is_logged_in ? 'user/test.php?section=listening' : 'login.php'; ?>">Listening</a>
                <a href="<?php echo $is_logged_in ? 'user/test.php?section=writing' : 'login.php'; ?>">Writing</a>
                <a href="<?php echo $is_logged_in ? 'user/test.php?section=reading' : 'login.php'; ?>">Reading</a>
            </div>
            <div class="tg-footer-col">
                <h6>Account</h6>
                <?php if ($is_logged_in): ?>
                    <a href="user/index.php">Dashboard</a>
                    <a href="logout.php">Logout</a>
                <?php else: ?>
                    <a href="login.php">Login</a>
                    <a href="register.php">Register</a>
                <?php endif; ?>
            </div>
            <div class="tg-footer-col">
                <h6>Support</h6>
                <a href="index.php#faq">FAQ</a>
                <a href="contact.php">Contact</a>
                <a href="privacy.php">Privacy Policy</a>
                <a href="terms.php">Terms of Service</a>
            </div>
        </div>

        <div class="tg-footer-bottom">
            <div class="tg-footer-brand">
                <i class="fas fa-graduation-cap"></i>
                <?php echo htmlspecialchars($website_title); ?>
            </div>
            <div class="tg-footer-links">
                <a href="privacy.php">Privacy</a>
                <a href="terms.php">Terms</a>
                <a href="contact.php">Contact</a>
            </div>
        </div>

        <div class="tg-footer-disclaimer">
            <?php echo strip_tags(getComplianceDisclaimerHTML()); ?>
        </div>

        <div class="tg-footer-copyright">
            <span>&copy; 2025 <?php echo htmlspecialchars($website_title); ?>. All rights reserved. | Developed with ❤️ by <a href="https://google.com" target="_blank">Osee Digital</a></span>
            <div class="tg-social-links">
                <a href="#"><i class="fab fa-facebook"></i></a>
                <a href="#"><i class="fab fa-youtube"></i></a>
                <a href="#"><i class="fab fa-instagram"></i></a>
            </div>
        </div>
    </footer>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        window.addEventListener('scroll', function() {
            document.getElementById('tgNavbar').classList.toggle('scrolled', window.scrollY > 30);
        });
        (function initContactMobileNav() {
            const toggle = document.getElementById('tgMenuToggle');
            const links = document.getElementById('tgNavLinks');
            if (!toggle || !links) return;
            function setOpen(open) {
                links.classList.toggle('mobile-open', open);
                toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
                const icon = toggle.querySelector('i');
                if (icon) icon.className = open ? 'fas fa-times' : 'fas fa-bars';
            }
            toggle.addEventListener('click', function() {
                setOpen(!links.classList.contains('mobile-open'));
            });
            links.addEventListener('click', function(e) {
                if (e.target.closest('a')) setOpen(false);
            });
            document.addEventListener('keydown', function(e) {
                if (e.key === 'Escape' && links.classList.contains('mobile-open')) {
                    setOpen(false);
                    toggle.focus();
                }
            });
        })();
        const obs = new IntersectionObserver((entries) => {
            entries.forEach(e => { if (e.isIntersecting) { e.target.classList.add('visible'); obs.unobserve(e.target); } });
        }, { threshold: 0.1, rootMargin: '0px 0px -30px 0px' });
        document.querySelectorAll('.tg-animate').forEach(el => obs.observe(el));
    </script>
</body>
</html>
