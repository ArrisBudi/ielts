<?php
session_start();
require_once '../includes/config.php';
require_once '../includes/settings.php';
require_once '../includes/test_helper.php';

// Check if user is logged in and is admin
if (!isset($_SESSION['user_id']) || !isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
    header("Location: login.php");
    exit();
}

$website_title = getWebsiteTitle();

// Get statistics
$stats = [];

// IELTS Listening questions
$result = $conn->query("SELECT COUNT(*) as total FROM ielts_listening_questions WHERE status = 'active'");
$stats['listening'] = $result ? $result->fetch_assoc()['total'] : 0;

// IELTS Reading questions
$result = $conn->query("SELECT COUNT(*) as total FROM ielts_reading_questions WHERE status = 'active'");
$stats['reading'] = $result ? $result->fetch_assoc()['total'] : 0;

// IELTS Writing prompts
$result = $conn->query("SELECT COUNT(*) as total FROM ielts_writing_prompts WHERE status = 'active'");
$stats['writing'] = $result ? $result->fetch_assoc()['total'] : 0;

// IELTS Speaking prompts
$result = $conn->query("SELECT COUNT(*) as total FROM ielts_speaking_prompts WHERE status = 'active'");
$stats['speaking'] = $result ? $result->fetch_assoc()['total'] : 0;

// Total users
$result = $conn->query("SELECT COUNT(*) as total FROM users WHERE role = 'student'");
$stats['users'] = $result ? $result->fetch_assoc()['total'] : 0;

// Total tests taken
$result = $conn->query("SELECT COUNT(*) as total FROM test_results");
$stats['tests'] = $result ? $result->fetch_assoc()['total'] : 0;

// Recent test results
$recent_tests = $conn->query("
    SELECT tr.*, u.full_name, u.username 
    FROM test_results tr 
    JOIN users u ON tr.id_user = u.id_user 
    ORDER BY tr.completed_at DESC 
    LIMIT 10
");
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Dashboard — <?php echo htmlspecialchars($website_title); ?></title>
    <?php if (function_exists('getFaviconHTML')) echo getFaviconHTML(); ?>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <link href="../includes/ielts-theme.css" rel="stylesheet">
    <?php include __DIR__ . "/../includes/theme_loader.php"; ?>
    <style>
        body {
            background-color: var(--bg-body);
            font-family: var(--font-primary);
        }
        .main-content {
            margin-left: 16.66667%;
            padding: 2rem;
            min-height: 100vh;
        }
        @media (max-width: 768px) {
            .main-content {
                margin-left: 0;
                padding: 1rem;
                padding-top: 5rem;
            }
        }

        /* Stats Cards */
        .stats-card {
            background: white;
            border-radius: var(--radius-xl);
            padding: 1.5rem;
            display: flex;
            align-items: center;
            box-shadow: var(--shadow-xs);
            border: 1px solid var(--border-color);
            transition: transform 0.2s, box-shadow 0.2s;
        }
        .stats-card:hover {
            transform: translateY(-2px);
            box-shadow: var(--shadow-md);
        }
        .stats-icon {
            width: 52px;
            height: 52px;
            border-radius: var(--radius-md);
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.35rem;
            margin-right: 1.25rem;
        }
        .stats-info h3 {
            font-family: var(--font-display);
            font-size: 1.8rem;
            font-weight: 800;
            margin: 0;
            color: var(--gray-900);
            line-height: 1.1;
        }
        .stats-info p {
            color: var(--gray-500);
            margin: 0;
            font-size: 0.82rem;
            font-weight: 500;
        }

        .bg-blue-soft { background: var(--section-listening-bg); color: var(--section-listening); }
        .bg-green-soft { background: var(--section-reading-bg); color: var(--section-reading); }
        .bg-purple-soft { background: var(--section-writing-bg); color: var(--section-writing); }
        .bg-amber-soft { background: var(--section-speaking-bg); color: var(--section-speaking); }
        .bg-red-soft { background: var(--ielts-primary-subtle); color: var(--ielts-primary); }

        .content-card {
            background: white;
            border-radius: var(--radius-xl);
            border: 1px solid var(--border-color);
            box-shadow: var(--shadow-xs);
            overflow: hidden;
            height: 100%;
        }
        .card-header-clean {
            padding: 1.15rem 1.5rem;
            border-bottom: 1px solid var(--border-light);
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        .card-title {
            font-weight: 700;
            color: var(--gray-900);
            margin: 0;
            font-size: 1rem;
        }

        .table-custom {
            width: 100%;
            border-collapse: separate;
            border-spacing: 0;
        }
        .table-custom th {
            background: var(--gray-50);
            color: var(--gray-500);
            font-weight: 600;
            font-size: 0.72rem;
            text-transform: uppercase;
            letter-spacing: 0.05em;
            padding: 0.7rem 1.5rem;
            border-bottom: 1px solid var(--border-color);
        }
        .table-custom td {
            padding: 0.85rem 1.5rem;
            border-bottom: 1px solid var(--border-light);
            vertical-align: middle;
            color: var(--gray-700);
            font-size: 0.88rem;
        }
        .table-custom tr:last-child td { border-bottom: none; }
        .table-custom tr:hover td { background-color: var(--gray-50); }

        .btn-action {
            display: flex;
            align-items: center;
            padding: 0.85rem 1rem;
            border-radius: var(--radius-md);
            font-weight: 600;
            font-size: 0.9rem;
            transition: all 0.2s;
            text-decoration: none;
            color: white;
            margin-bottom: 0.5rem;
        }
        .btn-action:hover {
            transform: translateY(-1px);
            opacity: 0.95;
            color: white;
        }
        .btn-listening { background: linear-gradient(135deg, #3B82F6, #2563EB); }
        .btn-reading { background: linear-gradient(135deg, #10B981, #059669); }
        .btn-writing { background: linear-gradient(135deg, #8B5CF6, #7C3AED); }
        .btn-speaking { background: linear-gradient(135deg, #F59E0B, #D97706); }
        .btn-users { background: linear-gradient(135deg, var(--ielts-primary), var(--ielts-primary-hover)); }
    </style>
</head>
<body>
    <div class="container-fluid p-0">
        <div class="row g-0">
            <?php include 'sidebar.php'; ?>

            <div class="col-md-10 offset-md-2 main-content">
                <!-- Dashboard Header -->
                <div class="d-flex justify-content-between align-items-center mb-4">
                    <div>
                        <h1 style="font-size:1.6rem;font-weight:800;color:var(--gray-900);margin-bottom:0.15rem;">Admin Dashboard</h1>
                        <p style="color:var(--gray-500);font-size:0.9rem;margin:0;">Welcome back, <strong><?php echo htmlspecialchars($_SESSION['full_name']); ?></strong></p>
                    </div>
                    <div class="bg-white px-3 py-2 rounded-pill shadow-sm border d-none d-md-flex align-items-center">
                        <i class="far fa-calendar-alt me-2" style="color:var(--ielts-primary);"></i>
                        <span style="font-weight:500;font-size:0.88rem;"><?php echo date('F j, Y'); ?></span>
                    </div>
                </div>

                <!-- Statistics -->
                <div class="row g-3 mb-4">
                    <div class="col-xl-2 col-md-4 col-6">
                        <div class="stats-card">
                            <div class="stats-icon bg-blue-soft"><i class="fas fa-headphones"></i></div>
                            <div class="stats-info">
                                <h3><?php echo number_format($stats['listening']); ?></h3>
                                <p>Listening Qs</p>
                            </div>
                        </div>
                    </div>
                    <div class="col-xl-2 col-md-4 col-6">
                        <div class="stats-card">
                            <div class="stats-icon bg-green-soft"><i class="fas fa-book-open"></i></div>
                            <div class="stats-info">
                                <h3><?php echo number_format($stats['reading']); ?></h3>
                                <p>Reading Qs</p>
                            </div>
                        </div>
                    </div>
                    <div class="col-xl-2 col-md-4 col-6">
                        <div class="stats-card">
                            <div class="stats-icon bg-purple-soft"><i class="fas fa-pen-nib"></i></div>
                            <div class="stats-info">
                                <h3><?php echo number_format($stats['writing']); ?></h3>
                                <p>Writing Prompts</p>
                            </div>
                        </div>
                    </div>
                    <div class="col-xl-2 col-md-4 col-6">
                        <div class="stats-card">
                            <div class="stats-icon bg-amber-soft"><i class="fas fa-microphone"></i></div>
                            <div class="stats-info">
                                <h3><?php echo number_format($stats['speaking']); ?></h3>
                                <p>Speaking Topics</p>
                            </div>
                        </div>
                    </div>
                    <div class="col-xl-2 col-md-4 col-6">
                        <div class="stats-card">
                            <div class="stats-icon bg-red-soft"><i class="fas fa-users"></i></div>
                            <div class="stats-info">
                                <h3><?php echo number_format($stats['users']); ?></h3>
                                <p>Students</p>
                            </div>
                        </div>
                    </div>
                    <div class="col-xl-2 col-md-4 col-6">
                        <div class="stats-card">
                            <div class="stats-icon" style="background:var(--ielts-gold-subtle);color:var(--ielts-gold);">
                                <i class="fas fa-file-lines"></i>
                            </div>
                            <div class="stats-info">
                                <h3><?php echo number_format($stats['tests']); ?></h3>
                                <p>Total Tests</p>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="row g-4">
                    <!-- Recent Tests -->
                    <div class="col-lg-8">
                        <div class="content-card">
                            <div class="card-header-clean">
                                <h5 class="card-title">Recent Test Results</h5>
                                <a href="test_results.php" class="btn btn-sm btn-outline-primary rounded-pill px-3 fw-medium" style="font-size:0.82rem;">View All</a>
                            </div>
                            <div class="table-responsive">
                                <?php if ($recent_tests && $recent_tests->num_rows > 0): ?>
                                    <table class="table-custom">
                                        <thead>
                                            <tr>
                                                <th>Student</th>
                                                <th>Band Score</th>
                                                <th>Section Bands</th>
                                                <th>Date</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php while ($test = $recent_tests->fetch_assoc()): ?>
                                                <?php 
                                                $lb = $test['listening_band'] ?? calculateListeningBand($test['listening_score'] ?? 0);
                                                $rb = $test['reading_band'] ?? calculateReadingBand($test['reading_score'] ?? 0);
                                                $wb = $test['writing_band'] ?? 0;
                                                $sb = $test['speaking_band'] ?? 0;
                                                $ob = $test['overall_band'] ?? roundToHalfBand(($lb + $rb + $wb + $sb) / max(1, ($lb > 0 ? 1 : 0) + ($rb > 0 ? 1 : 0) + ($wb > 0 ? 1 : 0) + ($sb > 0 ? 1 : 0)));
                                                $bandColor = getBandColor($ob);
                                                ?>
                                                <tr>
                                                    <td>
                                                        <div class="d-flex align-items-center">
                                                            <div class="rounded-circle d-flex align-items-center justify-content-center me-2 fw-bold"
                                                                 style="width:32px;height:32px;background:var(--section-listening-bg);color:var(--section-listening);font-size:0.72rem;">
                                                                <?php echo strtoupper(substr($test['full_name'], 0, 2)); ?>
                                                            </div>
                                                            <div>
                                                                <div class="fw-bold" style="font-size:0.88rem;"><?php echo htmlspecialchars($test['full_name']); ?></div>
                                                                <small style="color:var(--gray-400);font-size:0.72rem;"><?php echo htmlspecialchars($test['username']); ?></small>
                                                            </div>
                                                        </div>
                                                    </td>
                                                    <td>
                                                        <span class="badge rounded-pill fw-bold px-3 py-2" style="background:<?php echo $bandColor; ?>;color:#fff;">
                                                            <?php echo number_format($ob, 1); ?>
                                                        </span>
                                                    </td>
                                                    <td>
                                                        <div class="d-flex gap-2 font-monospace" style="font-size:0.82rem;">
                                                            <span style="color:var(--section-listening);font-weight:700;">L:<?php echo number_format($lb, 1); ?></span>
                                                            <span style="color:var(--section-reading);font-weight:700;">R:<?php echo number_format($rb, 1); ?></span>
                                                            <span style="color:var(--section-writing);font-weight:700;">W:<?php echo number_format($wb, 1); ?></span>
                                                            <span style="color:var(--section-speaking);font-weight:700;">S:<?php echo number_format($sb, 1); ?></span>
                                                        </div>
                                                    </td>
                                                    <td>
                                                        <span style="font-size:0.82rem;font-weight:500;"><?php echo date('M j, Y', strtotime($test['completed_at'])); ?></span>
                                                        <br><small style="color:var(--gray-400);"><?php echo date('H:i', strtotime($test['completed_at'])); ?></small>
                                                    </td>
                                                </tr>
                                            <?php endwhile; ?>
                                        </tbody>
                                    </table>
                                <?php else: ?>
                                    <div class="text-center py-5" style="color:var(--gray-400);">
                                        <i class="fas fa-clipboard-list fa-3x mb-3" style="opacity:0.25;"></i>
                                        <h6>No test results found.</h6>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>

                    <!-- Quick Actions -->
                    <div class="col-lg-4">
                        <div class="content-card p-4">
                            <h5 class="card-title mb-3">Quick Actions</h5>
                            <div class="d-grid gap-2">
                                <a href="manage_listening.php" class="btn-action btn-listening">
                                    <i class="fas fa-headphones me-3 fa-lg"></i>
                                    <span>Manage Listening</span>
                                </a>
                                <a href="manage_reading.php" class="btn-action btn-reading">
                                    <i class="fas fa-book-open me-3 fa-lg"></i>
                                    <span>Manage Reading</span>
                                </a>
                                <a href="manage_writing.php" class="btn-action btn-writing">
                                    <i class="fas fa-pen-nib me-3 fa-lg"></i>
                                    <span>Manage Writing</span>
                                </a>
                                <a href="manage_speaking.php" class="btn-action btn-speaking">
                                    <i class="fas fa-microphone me-3 fa-lg"></i>
                                    <span>Manage Speaking</span>
                                </a>
                                <a href="users.php" class="btn-action btn-users">
                                    <i class="fas fa-users-cog me-3 fa-lg"></i>
                                    <span>Manage Users</span>
                                </a>
                            </div>

                            <div class="mt-4 pt-3 border-top">
                                <h6 style="font-size:0.72rem;font-weight:700;text-transform:uppercase;color:var(--gray-400);letter-spacing:1px;margin-bottom:0.75rem;">System Status</h6>
                                <div class="d-flex justify-content-between align-items-center mb-2">
                                    <span style="color:var(--gray-500);font-size:0.85rem;">Total Tests</span>
                                    <span class="fw-bold"><?php echo number_format($stats['tests']); ?></span>
                                </div>
                                <div class="d-flex justify-content-between align-items-center mb-2">
                                    <span style="color:var(--gray-500);font-size:0.85rem;">Status</span>
                                    <span class="fw-bold" style="color:var(--band-expert);">
                                        <i class="fas fa-circle fa-xs me-1"></i>Online
                                    </span>
                                </div>
                                <div class="d-flex justify-content-between align-items-center">
                                    <span style="color:var(--gray-500);font-size:0.85rem;">PHP Version</span>
                                    <span class="badge" style="background:var(--gray-100);color:var(--gray-700);border:1px solid var(--border-color);">
                                        <?php echo PHP_VERSION; ?>
                                    </span>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>