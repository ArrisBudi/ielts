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
 *   $active_page   - sidebar highlight key: 'dashboard','packages','lessons','history','wallet','profile','referral'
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

    <!-- IOT Navbar -->
    <nav class="iot-navbar">
        <div class="container">
            <a href="../index.php" class="iot-navbar-brand">
                <div class="iot-logo-icon"><i class="fas fa-graduation-cap"></i></div>
                IELTS <span style="color: var(--iot-teal); font-weight: 400;">Practice</span>
            </a>
            <ul class="iot-navbar-links">
                <li><a href="../index.php"><i class="fas fa-book-open me-1"></i>IELTS Exam Library</a></li>
                <li><a href="practice.php"><i class="fas fa-lightbulb me-1"></i>IELTS Tips</a></li>
                <li><a href="practice.php"><i class="fas fa-tasks me-1"></i>IELTS Prep</a></li>
                <li><a href="learn.php"><i class="fas fa-video me-1"></i>Live Lessons</a></li>
                <li><a href="packages.php"><i class="fas fa-certificate me-1"></i>IELTS Courses</a></li>
            </ul>
            <div class="iot-navbar-right">
                <button class="iot-notif-btn" title="Notifications"><i class="fas fa-bell"></i></button>
                <a href="profile.php" title="Profile">
                    <div class="iot-user-avatar"><?php echo strtoupper(substr($full_name, 0, 1)); ?></div>
                </a>
                <a href="profile.php" style="color: rgba(255,255,255,0.85); text-decoration:none; font-size:0.85rem; font-weight:500;">
                    <?php echo htmlspecialchars($full_name); ?> <i class="fas fa-chevron-down" style="font-size:0.65rem; margin-left:0.2rem; opacity:0.6;"></i>
                </a>
            </div>
        </div>
    </nav>

    <?php if (!$hide_sidebar): ?>
    <!-- Page Layout: Sidebar + Main -->
    <div class="iot-page-layout">
        <!-- Sidebar -->
        <aside class="iot-sidebar">
            <ul class="iot-sidebar-nav">
                <li><a href="index.php" class="<?php echo $active_page === 'dashboard' ? 'active' : ''; ?>"><i class="fas fa-th-large"></i> My Dashboard</a></li>
                <li><a href="packages.php" class="<?php echo $active_page === 'packages' ? 'active' : ''; ?>"><i class="fas fa-box-open"></i> My IELTS Prep Services</a></li>
                <li><a href="learn.php" class="<?php echo $active_page === 'lessons' ? 'active' : ''; ?>"><i class="fas fa-chalkboard-teacher"></i> My Live Lessons</a></li>
                <li><a href="history.php" class="<?php echo $active_page === 'history' ? 'active' : ''; ?>"><i class="fas fa-history"></i> Practice Test History</a></li>
                <li><a href="transactions.php" class="<?php echo $active_page === 'wallet' ? 'active' : ''; ?>"><i class="fas fa-wallet"></i> My Wallet</a></li>
                <li><a href="profile.php" class="<?php echo $active_page === 'profile' ? 'active' : ''; ?>"><i class="fas fa-user"></i> My Profile</a></li>
                <li><a href="#" class="<?php echo $active_page === 'referral' ? 'active' : ''; ?>"><i class="fas fa-gift"></i> Referral</a></li>
            </ul>
        </aside>

        <!-- Main Content -->
        <main class="iot-main-content">
    <?php else: ?>
    <div style="max-width: var(--max-w); margin: 0 auto; padding: 1.5rem; margin-top: 60px;">
    <?php endif; ?>
