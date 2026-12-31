<?php
/**
 * Shared IOT-style Header for all student pages.
 * 
 * Usage: Set $active_page before including this file.
 * Example: $active_page = 'history'; include '../includes/user_header.php';
 * 
 * Required variables (set before include):
 *   $website_title - from getWebsiteTitle()
 *   $full_name     - from $_SESSION['full_name']
 *   $page_title    - browser tab title (e.g. "Test History")
 *   $active_page   - sidebar highlight key: 'dashboard','packages','lessons','library','history','wallet','profile','referral'
 * 
 * Optional:
 *   $page_css      - extra <style> block content
 *   $hide_sidebar   - set true for full-width pages
 */

$full_name = $full_name ?? $_SESSION['full_name'] ?? 'Student';
$page_title = $page_title ?? 'IELTS Practice';
$website_title = $website_title ?? 'IELTS Academic Practice';
$active_page = $active_page ?? '';
$hide_sidebar = $hide_sidebar ?? false;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($page_title); ?> — <?php echo htmlspecialchars($website_title); ?></title>
    <?php if (function_exists('getFaviconHTML')) echo getFaviconHTML(); ?>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <link href="../includes/ielts-theme.css" rel="stylesheet">
    <?php include __DIR__ . '/theme_loader.php'; ?>
    <?php if (!empty($page_css)): ?>
    <style><?php echo $page_css; ?></style>
    <?php endif; ?>
</head>
<body style="background: var(--bg-body); margin: 0; overflow-x: hidden;">

    <!-- IELTS Navbar (Unified with Landing Page) -->
    <nav class="ielts-navbar" id="mainNavbar" aria-label="Main navigation">
        <div class="container">
            <a href="../index.php" class="ielts-brand">
                <?php
                $logo = getWebsiteLogo();
                if (!empty($logo) && file_exists('../' . $logo)): ?>
                    <img src="../<?php echo htmlspecialchars($logo); ?>" alt="Logo">
                <?php endif; ?>
                <span>IELTS<span class="brand-accent"> Practice</span></span>
            </a>

            <div class="ielts-nav-actions">
                <?php if (!$hide_sidebar): ?>
                <button type="button" class="iot-sidebar-toggle" id="sidebarToggle" aria-label="Toggle sidebar menu" aria-controls="iotSidebar" aria-expanded="false" onclick="toggleSidebar()">
                    <i class="fas fa-bars" aria-hidden="true"></i>
                </button>
                <?php endif; ?>
                <button type="button" class="ielts-menu-toggle" id="navMenuToggle" aria-label="Toggle navigation menu" aria-controls="navLinks" aria-expanded="false">
                    <i class="fas fa-bars" aria-hidden="true"></i>
                </button>
            </div>

            <ul class="ielts-nav-links" id="navLinks">
                <li><a href="../index.php"><i class="fas fa-book-open me-1"></i>IELTS Exam Library</a></li>
                <li><a href="practice.php"><i class="fas fa-lightbulb me-1"></i>IELTS Tips</a></li>
                <li><a href="practice.php"><i class="fas fa-tasks me-1"></i>IELTS Prep</a></li>
                <li><a href="learn.php"><i class="fas fa-video me-1"></i>Live Lessons</a></li>
                <li><a href="packages.php"><i class="fas fa-certificate me-1"></i>IELTS Courses</a></li>
                <li class="divider"></li>
                <li style="display: flex; align-items: center; gap: 0.75rem;">
                    <a href="profile.php" class="btn-ielts-ghost" style="padding: 0.4rem 1rem; border-radius: var(--radius-pill); display: flex; align-items: center; gap: 0.5rem;">
                        <div style="background: var(--ielts-primary); color: #fff; width: 28px; height: 28px; border-radius: 50%; display: flex; align-items: center; justify-content: center; font-size: 0.8rem; font-weight: 700;">
                            <?php echo strtoupper(substr($full_name, 0, 1)); ?>
                        </div>
                        <?php echo htmlspecialchars(explode(' ', trim($full_name))[0]); ?>
                    </a>
                </li>
            </ul>
        </div>
    </nav>

    <script>
        function toggleSidebar(force) {
            var sidebar = document.getElementById('iotSidebar');
            var overlay = document.getElementById('sidebarOverlay');
            var toggle = document.getElementById('sidebarToggle');
            if (!sidebar) return;
            var open = (typeof force === 'boolean') ? force : !sidebar.classList.contains('open');
            sidebar.classList.toggle('open', open);
            if (overlay) overlay.classList.toggle('open', open);
            if (toggle) toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
            document.body.classList.toggle('sidebar-open', open);
        }
        document.addEventListener('keydown', function(e) {
            if (e.key === 'Escape') {
                var sb = document.getElementById('iotSidebar');
                if (sb && sb.classList.contains('open')) toggleSidebar(false);
            }
        });
        document.querySelectorAll('#iotSidebar a').forEach(function(link) {
            link.addEventListener('click', function() { toggleSidebar(false); });
        });
        (function initMobileNavMenu() {
            var toggle = document.getElementById('navMenuToggle');
            var links = document.getElementById('navLinks');
            if (!toggle || !links) return;
            function setMenu(open) {
                links.classList.toggle('mobile-open', open);
                toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
                var icon = toggle.querySelector('i');
                if (icon) icon.className = open ? 'fas fa-times' : 'fas fa-bars';
            }
            toggle.addEventListener('click', function() {
                setMenu(!links.classList.contains('mobile-open'));
            });
            links.addEventListener('click', function(e) {
                if (e.target.closest('a')) setMenu(false);
            });
            document.addEventListener('click', function(e) {
                if (links.classList.contains('mobile-open') && !links.contains(e.target) && !toggle.contains(e.target)) {
                    setMenu(false);
                }
            });
            document.addEventListener('keydown', function(e) {
                if (e.key === 'Escape' && links.classList.contains('mobile-open')) {
                    setMenu(false);
                    toggle.focus();
                }
            });
            window.addEventListener('resize', function() {
                if (window.innerWidth > 768 && links.classList.contains('mobile-open')) setMenu(false);
            });
        })();
    </script>

    <?php if (!$hide_sidebar): ?>
    <!-- Page Layout: Sidebar + Main -->
    <div class="iot-page-layout">
        <button type="button" class="iot-sidebar-overlay" id="sidebarOverlay" aria-label="Tutup menu" tabindex="-1" onclick="toggleSidebar(false)"></button>
        <!-- Sidebar -->
        <aside class="iot-sidebar" id="iotSidebar" aria-label="Dashboard navigation">
            <ul class="iot-sidebar-nav">
                <li><a href="index.php" class="<?php echo $active_page === 'dashboard' ? 'active' : ''; ?>"<?php echo $active_page === 'dashboard' ? ' aria-current="page"' : ''; ?>><i class="fas fa-th-large" aria-hidden="true"></i> My Dashboard</a></li>
                <li><a href="packages.php" class="<?php echo $active_page === 'packages' ? 'active' : ''; ?>"<?php echo $active_page === 'packages' ? ' aria-current="page"' : ''; ?>><i class="fas fa-box-open" aria-hidden="true"></i> My IELTS Prep Services</a></li>
                <li><a href="learn.php" class="<?php echo $active_page === 'lessons' ? 'active' : ''; ?>"<?php echo $active_page === 'lessons' ? ' aria-current="page"' : ''; ?>><i class="fas fa-chalkboard-teacher" aria-hidden="true"></i> My Live Lessons</a></li>
                <li><a href="library.php" class="<?php echo $active_page === 'library' ? 'active' : ''; ?>"<?php echo $active_page === 'library' ? ' aria-current="page"' : ''; ?>><i class="fas fa-book-open" aria-hidden="true"></i> Library</a></li>
                <li><a href="history.php" class="<?php echo $active_page === 'history' ? 'active' : ''; ?>"<?php echo $active_page === 'history' ? ' aria-current="page"' : ''; ?>><i class="fas fa-history" aria-hidden="true"></i> Practice Test History</a></li>
                <li><a href="transactions.php" class="<?php echo $active_page === 'wallet' ? 'active' : ''; ?>"<?php echo $active_page === 'wallet' ? ' aria-current="page"' : ''; ?>><i class="fas fa-wallet" aria-hidden="true"></i> My Wallet</a></li>
                <li><a href="profile.php" class="<?php echo $active_page === 'profile' ? 'active' : ''; ?>"<?php echo $active_page === 'profile' ? ' aria-current="page"' : ''; ?>><i class="fas fa-user" aria-hidden="true"></i> My Profile</a></li>
            </ul>
        </aside>

        <!-- Main Content -->
        <main class="iot-main-content">
    <?php else: ?>
    <div style="max-width: var(--max-w); margin: 0 auto; padding: 1.5rem; margin-top: 60px;">
    <?php endif; ?>
