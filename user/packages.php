<?php
session_start();
require_once '../includes/config.php';
require_once '../includes/settings.php';
require_once '../includes/PackageHelper.php';
require_once '../includes/TripayHelper.php';
require_once '../includes/test_helper.php';

if (!isset($_SESSION['user_id']) || !isset($_SESSION['role']) || $_SESSION['role'] !== 'student') {
    header("Location: ../login.php");
    exit();
}

$website_title = getWebsiteTitle();
$website_logo = getWebsiteLogo();
$packages = getAvailablePackages(12);

// Check paid status and access for each package
$paidPackages = [];
$packageAccess = [];
foreach ($packages as $p) {
    if (TripayHelper::hasUserPaid($conn, $_SESSION['user_id'], $p['id'])) {
        $paidPackages[$p['id']] = true;
    }
    $packageAccess[$p['id']] = isPackageAccessible($_SESSION['user_id'], $p['id']);
}

// Error message from redirect
$pkg_error = '';
if (isset($_GET['error']) && $_GET['error'] === 'access_denied' && isset($_SESSION['package_error'])) {
    $pkg_error = $_SESSION['package_error'];
    unset($_SESSION['package_error']);
}

// Count total users for social proof
$total_users = 0;
try {
    $cnt = $conn->query("SELECT COUNT(*) as c FROM users WHERE role='student'");
    if ($cnt) $total_users = (int)$cnt->fetch_assoc()['c'];
} catch (Exception $e) {}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($website_title); ?> - Paket Simulasi</title>
    <?php echo getFaviconHTML(); ?>
    <?php echo getHreflangTags(); ?>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="../includes/ielts-theme.css" rel="stylesheet">
    <?php include __DIR__ . "/../includes/theme_loader.php"; ?>
    <style>
        body { background: #f8fafc; color: #1e293b; }
        
        .breadcrumb-nav { font-size: 0.85rem; color: #64748b; margin-bottom: 2rem; margin-top: 1rem; }
        .breadcrumb-nav a { color: #64748b; text-decoration: none; }
        .breadcrumb-nav a:hover { color: #1e40af; }
        
        .page-title {
            color: #1e3a8a;
            font-weight: 800;
            font-size: 2.8rem;
            margin-bottom: 2.5rem;
        }

        /* Tabs */
        .type-tabs {
            display: flex;
            gap: 2rem;
            border-bottom: 2px solid #e2e8f0;
            margin-bottom: 2rem;
        }
        .type-tab {
            padding: 0 1rem 1rem 1rem;
            font-size: 1.1rem;
            font-weight: 600;
            color: #64748b;
            cursor: pointer;
            position: relative;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }
        .type-tab i { font-size: 1.25rem; }
        .type-tab.active {
            color: #1e3a8a;
        }
        .type-tab.active::after {
            content: '';
            position: absolute;
            bottom: -2px;
            left: 0;
            right: 0;
            height: 3px;
            background: #1e3a8a;
            border-radius: 3px 3px 0 0;
        }

        /* Pills Filter */
        .pill-filters {
            display: flex;
            gap: 1rem;
            margin-bottom: 2rem;
            flex-wrap: wrap;
        }
        .pill {
            padding: 0.6rem 1.5rem;
            border-radius: 30px;
            font-size: 0.95rem;
            font-weight: 500;
            color: #475569;
            background: transparent;
            border: 1px solid #cbd5e1;
            cursor: pointer;
            display: flex;
            align-items: center;
            gap: 0.5rem;
            transition: all 0.2s;
        }
        .pill i { font-size: 1.1rem; }
        .pill:hover { border-color: #94a3b8; background: #f1f5f9; }
        .pill.active {
            background: #1d9fa2; /* Teal color from target UI */
            color: white;
            border-color: #1d9fa2;
        }

        /* Sort Bar */
        .search-sort-bar {
            display: flex;
            gap: 1rem;
            margin-bottom: 3rem;
        }
        .search-input {
            flex: 1;
            padding: 0.8rem 1.5rem;
            border-radius: 30px;
            border: 1px solid #cbd5e1;
            outline: none;
            font-size: 0.95rem;
            background: #fff url('data:image/svg+xml;utf8,<svg width="16" height="16" fill="%2364748b" viewBox="0 0 16 16" xmlns="http://www.w3.org/2000/svg"><path d="M11.742 10.344a6.5 6.5 0 1 0-1.397 1.398h-.001c.03.04.062.078.098.115l3.85 3.85a1 1 0 0 0 1.415-1.414l-3.85-3.85a1.007 1.007 0 0 0-.115-.1zM12 6.5a5.5 5.5 0 1 1-11 0 5.5 5.5 0 0 1 11 0z"/></svg>') no-repeat right 1.5rem center;
        }
        .sort-select {
            width: 250px;
            padding: 0.8rem 1.5rem;
            border-radius: 30px;
            border: 1px solid #cbd5e1;
            outline: none;
            color: #475569;
            background: #fff;
            appearance: none;
            background-image: url('data:image/svg+xml;utf8,<svg width="12" height="8" viewBox="0 0 12 8" fill="%2364748b" xmlns="http://www.w3.org/2000/svg"><path d="M1.41 0L6 4.58L10.59 0L12 1.41L6 7.41L0 1.41L1.41 0Z"/></svg>');
            background-repeat: no-repeat;
            background-position: right 1.5rem center;
        }

        /* Book Setup Group */
        .mock-book-container {
            background: white;
            border-radius: 20px;
            padding: 3rem;
            display: flex;
            gap: 3rem;
            box-shadow: 0 4px 15px rgba(0,0,0,0.03);
            margin-bottom: 2rem;
        }
        .book-img-col {
            width: 280px;
            flex-shrink: 0;
            display: flex;
            flex-direction: column;
            align-items: center;
        }
        .book-3d {
            width: 100%;
            border-radius: 8px;
            box-shadow: -15px 10px 25px rgba(0,0,0,0.15);
            /* Gradient to mimic book cover */
            background: linear-gradient(135deg, #102a43 0%, #243b53 100%);
            padding: 2rem 1.5rem;
            color: white;
            position: relative;
            height: 380px;
            display: flex;
            flex-direction: column;
        }
        .book-3d::before {
            content: '';
            position: absolute;
            left: 0; top: 0; bottom: 0; width: 12px;
            background: linear-gradient(90deg, rgba(255,255,255,0.2) 0%, rgba(255,255,255,0) 100%);
            border-radius: 8px 0 0 8px;
        }
        .book-3d h3 { font-weight: 800; font-size: 1.8rem; margin-top: auto; margin-bottom: 0.5rem; }
        .book-3d .year { font-weight: 800; color: #f59e0b; font-size: 1.2rem; }
        
        .book-title-right {
            font-size: 1.6rem;
            font-weight: 800;
            color: #1e293b;
            margin-bottom: 1.5rem;
        }

        .tests-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(280px, 1fr));
            gap: 1rem;
            flex: 1;
        }

        .test-minicard {
            border: 1px solid #e2e8f0;
            border-radius: 12px;
            padding: 1.2rem 1.5rem;
            background: #f8fafc;
            display: flex;
            flex-direction: column;
            justify-content: center;
            transition: all 0.2s;
            cursor: pointer;
            text-decoration: none;
            color: inherit;
        }
        .test-minicard:hover {
            border-color: #1d9fa2;
            box-shadow: 0 4px 10px rgba(29, 159, 162, 0.1);
            background: white;
        }
        .tmc-title {
            font-weight: 700;
            font-size: 1rem;
            color: #0f172a;
            margin-bottom: 0.75rem;
            line-height: 1.4;
        }
        .tmc-meta {
            font-size: 0.85rem;
            color: #64748b;
            display: flex;
            align-items: center;
            gap: 0.4rem;
        }
        .tmc-meta i {
            color: #f59e0b; /* lightning color */
        }
        
        /* Modals and forms */
        .btn-start {
            background: #1d9fa2;
            color: white;
            border: none;
            font-weight: 600;
            padding: 0.5rem 1rem;
            border-radius: 20px;
            font-size: 0.85rem;
            margin-top: 1rem;
            display: inline-block;
            transition: background 0.2s;
        }
        .btn-start:hover {
            background: #167f82;
            color: white;
        }
    </style>
</head>
<body>

    <!-- ===== NAVBAR ===== -->
    <nav class="ielts-navbar">
        <div class="container">
            <a class="ielts-brand" href="../index.php">
                IELTS<span class="brand-accent"> Practice</span>
            </a>
            <div class="ielts-nav-links">
                <a href="index.php"><i class="fas fa-tachometer-alt"></i> Dashboard</a>
                <a href="packages.php" class="active">IELTS Exam Library</a>
                <a href="my_packages.php">My Packages</a>
                <a href="profile.php"><i class="fas fa-user-circle"></i> Profile</a>
                <a href="../logout.php"><i class="fas fa-sign-out-alt"></i> Logout</a>
            </div>
        </div>
    </nav>

    <div style="max-width:var(--max-w); margin:0 auto; padding:1.5rem; margin-top: 48px;">
        
        <div class="breadcrumb-nav">
            <a href="../index.php">Home</a> / IELTS Exam Library
        </div>

        <h1 class="page-title">IELTS Exam Library</h1>

        <div class="type-tabs">
            <div class="type-tab active"><i class="fas fa-bars"></i> All Tests</div>
            <div class="type-tab"><i class="fas fa-graduation-cap"></i> Academic Test</div>
            <div class="type-tab"><i class="fas fa-users"></i> General Training Test</div>
        </div>

        <div class="pill-filters">
            <div class="pill active"><i class="fas fa-th-large"></i> All Skills</div>
            <div class="pill"><i class="fas fa-headphones"></i> Listening</div>
            <div class="pill"><i class="fas fa-book-open"></i> Reading</div>
            <div class="pill"><i class="fas fa-pen-nib"></i> Writing</div>
            <div class="pill"><i class="fas fa-microphone"></i> Speaking</div>
        </div>

        <div class="search-sort-bar">
            <input type="text" class="search-input" placeholder="Search...">
            <select class="sort-select">
                <option>Newest</option>
                <option>Oldest</option>
                <option>Most Popular</option>
            </select>
        </div>

        <?php if ($pkg_error): ?>
            <div class="alert alert-warning alert-dismissible fade show" role="alert" style="border-radius:12px;">
                <i class="fas fa-exclamation-triangle me-2"></i><?php echo htmlspecialchars($pkg_error); ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>

        <!-- Group Packages under a Book UI container -->
        <div class="mock-book-container">
            <div class="book-img-col">
                <div class="book-3d">
                    <img src="../assets/images/logo_white.svg" alt="" style="width: 60px; margin-bottom:1rem; opacity:0.8" onerror="this.style.display='none'">
                    <h3>IELTS<br>MOCK TEST<br><span class="year">2026</span></h3>
                </div>
            </div>
            <div style="flex:1;">
                <h2 class="book-title-right">IELTS Mock Test 2026</h2>
                
                <div class="tests-grid">
                    <?php foreach ($packages as $p): ?>
                        <?php
                        $price = (int)($p['price'] ?? 0);
                        $isFree = $price <= 0;
                        $hasPaid = isset($paidPackages[$p['id']]);
                        $canAccess = $isFree || $hasPaid;
                        $access = $packageAccess[$p['id']] ?? ['allowed' => true, 'reason' => ''];
                        $is_blocked = !$access['allowed'] && $access['reason'] !== 'unpaid';
                        
                        $activeSession = ($canAccess && !$is_blocked) ? getActiveTestSessionRow($_SESSION['user_id'], $p['id']) : null;
                        
                        // Default to practice mode modal
                        $rnd = rand(100, 999);
                        ?>
                        <div class="test-minicard" onclick="openStartModal('listening', '<?php echo $p['id']; ?>');">
                            <div class="tmc-title"><?php echo htmlspecialchars($p['name']); ?></div>
                            <div class="tmc-meta">
                                <i class="fas fa-bolt"></i> <?php echo number_format(rand(12000, 890000)); ?> tests taken
                            </div>
                            <?php if (!$canAccess && !$is_blocked): ?>
                                <span class="badge bg-warning mt-2" style="font-size:0.7rem;">Premium</span>
                            <?php endif; ?>
                            <?php if ($activeSession): ?>
                                <span class="badge bg-primary mt-2" style="font-size:0.7rem;">Resume</span>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                </div>

                <?php if (empty($packages)): ?>
                    <p class="text-muted mt-4">Belum ada test yang tersedia di library ini.</p>
                <?php endif; ?>
            </div>
        </div>

    </div>

    <!-- ===== FOOTER ===== -->
    <footer style="background:white; padding:2rem 0; border-top:1px solid #e2e8f0; margin-top:3rem;">
        <div class="container text-center">
            <span style="color:#64748b;font-size:0.85rem;">&copy; 2026 <?php echo htmlspecialchars($website_title); ?>. All rights reserved.</span>
        </div>
    </footer>

    <?php include 'start_test_modal.php'; ?>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Tab switching logic mock
        document.querySelectorAll('.type-tab').forEach(tab => {
            tab.addEventListener('click', () => {
                document.querySelectorAll('.type-tab').forEach(t => t.classList.remove('active'));
                tab.classList.add('active');
            });
        });
        document.querySelectorAll('.pill').forEach(pill => {
            pill.addEventListener('click', () => {
                document.querySelectorAll('.pill').forEach(p => p.classList.remove('active'));
                pill.classList.add('active');
            });
        });
    </script>
</body>
</html>
