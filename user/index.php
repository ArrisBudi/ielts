<?php
session_start();
require_once '../includes/config.php';
require_once '../includes/settings.php';
require_once '../includes/test_helper.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: ../login.php");
    exit();
}

$user_id = $_SESSION['user_id'];
$full_name = $_SESSION['full_name'] ?? 'Student';

$stats = getUserQuickStats($user_id);

// Recent test results
$recent_stmt = $conn->prepare("
    SELECT test_session, test_type, listening_score, reading_score, 
           listening_band, reading_band, writing_band, speaking_band, overall_band,
           total_score, completed_at 
    FROM test_results WHERE id_user = ? ORDER BY completed_at DESC LIMIT 5
");
$recent_stmt->bind_param("i", $user_id);
$recent_stmt->execute();
$recent_tests = $recent_stmt->get_result();

$website_title = getWebsiteTitle();

// Compute average time (safe)
$avg_minutes = 0;
$avg_time_stmt = $conn->prepare("SELECT AVG(TIMESTAMPDIFF(MINUTE, ts.test_started_at, tr.completed_at)) as avg_minutes
    FROM test_results tr JOIN test_sessions ts ON BINARY ts.test_session = BINARY tr.test_session WHERE tr.id_user = ?");
if ($avg_time_stmt) {
    $avg_time_stmt->bind_param("i", $user_id);
    $avg_time_stmt->execute();
    $avg_time_row = $avg_time_stmt->get_result()->fetch_assoc();
    $avg_minutes = round($avg_time_row['avg_minutes'] ?? 0);
    $avg_time_stmt->close();
}

// Compute accuracy (safe): prefer raw correct counts, fall back to average L+R band
$accuracy = 0;
$accuracy_label = 'Accuracy Rate';
$accuracy_display = '0%';
if (($stats['total_tests'] ?? 0) > 0) {
    $computed = false;
    try {
        $acc_stmt = $conn->prepare("SELECT
                SUM(CASE WHEN listening_correct IS NOT NULL THEN COALESCE(listening_correct, 0) ELSE 0 END) AS lc,
                SUM(CASE WHEN reading_correct IS NOT NULL THEN COALESCE(reading_correct, 0) ELSE 0 END) AS rc,
                SUM(CASE WHEN listening_correct IS NOT NULL THEN 1 ELSE 0 END) AS lcnt,
                SUM(CASE WHEN reading_correct IS NOT NULL THEN 1 ELSE 0 END) AS rcnt
            FROM test_results WHERE id_user = ?");
        if ($acc_stmt) {
            $acc_stmt->bind_param("i", $user_id);
            $acc_stmt->execute();
            $acc_row = $acc_stmt->get_result()->fetch_assoc();
            $possible = ((int)($acc_row['lcnt'] ?? 0) * 40) + ((int)($acc_row['rcnt'] ?? 0) * 40);
            if ($possible > 0) {
                $correct = (int)($acc_row['lc'] ?? 0) + (int)($acc_row['rc'] ?? 0);
                $accuracy = (int)round(($correct / $possible) * 100);
                $accuracy_display = $accuracy . '%';
                $computed = true;
            }
            $acc_stmt->close();
        }
    } catch (Exception $e) {}

    if (!$computed) {
        try {
            $band_stmt = $conn->prepare("SELECT AVG((COALESCE(listening_band, 0) + COALESCE(reading_band, 0)) / 2) AS avg_lr
                FROM test_results WHERE id_user = ? AND (listening_band IS NOT NULL OR reading_band IS NOT NULL)");
            if ($band_stmt) {
                $band_stmt->bind_param("i", $user_id);
                $band_stmt->execute();
                $band_row = $band_stmt->get_result()->fetch_assoc();
                if (isset($band_row['avg_lr']) && $band_row['avg_lr'] !== null) {
                    $accuracy_label = 'Avg Band (L+R)';
                    $accuracy_display = number_format((float)$band_row['avg_lr'], 1);
                }
                $band_stmt->close();
            }
        } catch (Exception $e) {}
    }
}

// Weak areas / analytical review (guarded: table and optional question_tag column)
$weak_area_rows = [];
$weak_total_errors = 0;
$weak_area_available = false;
try {
    $tbl_check = $conn->query("SHOW TABLES LIKE 'user_weak_questions'");
    if ($tbl_check && $tbl_check->num_rows > 0) {
        $weak_area_available = true;
        $section_tables = [
            'listening' => 'ielts_listening_questions',
            'reading' => 'ielts_reading_questions',
        ];
        foreach ($section_tables as $section => $qtable) {
            try {
                $has_tag = false;
                $qtable_safe = $conn->real_escape_string($qtable);
                $qt_check = $conn->query("SHOW TABLES LIKE '$qtable_safe'");
                if ($qt_check && $qt_check->num_rows > 0) {
                    $col_check = $conn->query("SHOW COLUMNS FROM $qtable LIKE 'question_tag'");
                    if ($col_check && $col_check->num_rows > 0) {
                        $has_tag = true;
                    }
                }
                if ($has_tag) {
                    $wq = $conn->prepare("
                        SELECT COALESCE(NULLIF(TRIM(q.question_tag), ''), 'general') AS tag,
                               COUNT(*) AS weak_count,
                               COALESCE(SUM(w.times_wrong), 0) AS errors
                        FROM user_weak_questions w
                        LEFT JOIN $qtable q ON q.id = w.question_id
                        WHERE w.user_id = ? AND w.section = ? AND w.mastery_level < 3
                        GROUP BY tag
                        ORDER BY errors DESC, weak_count DESC
                    ");
                } else {
                    $wq = $conn->prepare("
                        SELECT 'general' AS tag,
                               COUNT(*) AS weak_count,
                               COALESCE(SUM(w.times_wrong), 0) AS errors
                        FROM user_weak_questions w
                        WHERE w.user_id = ? AND w.section = ? AND w.mastery_level < 3
                    ");
                }
                if ($wq) {
                    $wq->bind_param("is", $user_id, $section);
                    $wq->execute();
                    $res = $wq->get_result();
                    while ($r = $res->fetch_assoc()) {
                        $weak_area_rows[] = [
                            'section' => $section,
                            'tag' => $r['tag'] ?? 'general',
                            'weak_count' => (int)($r['weak_count'] ?? 0),
                            'errors' => (int)($r['errors'] ?? 0),
                        ];
                    }
                    $wq->close();
                }
            } catch (Throwable $e) {}
        }
        usort($weak_area_rows, function ($a, $b) {
            if ($a['errors'] === $b['errors']) {
                return $b['weak_count'] <=> $a['weak_count'];
            }
            return $b['errors'] <=> $a['errors'];
        });
        foreach ($weak_area_rows as $r) {
            $weak_total_errors += $r['errors'];
        }
    }
} catch (Throwable $e) {
    $weak_area_available = false;
}
$weak_top = $weak_area_rows[0] ?? null;
$weak_focus_label = '';
$weak_focus_href = 'practice.php#weak-areas';
if ($weak_top) {
    $sec_label = ucfirst($weak_top['section']);
    $tag_label = ($weak_top['tag'] !== 'general' && $weak_top['tag'] !== '')
        ? ucwords(str_replace('_', ' ', $weak_top['tag']))
        : '';
    $weak_focus_label = $tag_label !== '' ? ($sec_label . ' — ' . $tag_label) : $sec_label;
    $weak_focus_href = 'learn.php?section=' . urlencode($weak_top['section']);
    if ($tag_label !== '') {
        $weak_focus_href .= '&skill=' . urlencode($weak_top['tag']);
    }
    $weak_focus_href .= '&start=1&mode=weak';
}

// Header
$page_title = 'Dashboard';
$active_page = 'dashboard';
$page_css = '
    .dashboard-header { background: linear-gradient(135deg, var(--ielts-navy), var(--ielts-primary)); color: white; border-radius: var(--radius-xl); padding: 2.5rem; margin-bottom: 2rem; position: relative; overflow: hidden; box-shadow: var(--shadow-md); }
    .dh-content { position: relative; z-index: 2; max-width: 600px; }
    .dh-title { font-family: var(--font-display); font-weight: 800; font-size: 2.2rem; margin-bottom: 0.5rem; letter-spacing: -0.02em; }
    .dh-subtitle { font-size: 1.05rem; color: rgba(255,255,255,0.85); margin-bottom: 1.5rem; line-height: 1.6; }
    .dh-illustration { position: absolute; right: -20px; top: -40px; opacity: 0.1; font-size: 18rem; z-index: 1; transform: rotate(-10deg); }
    
    .dash-grid { display: grid; grid-template-columns: 2fr 1fr; gap: 2rem; align-items: start; }
    
    .stat-cards-grid { display: grid; grid-template-columns: repeat(2, 1fr); gap: 1.25rem; margin-bottom: 2rem; }
    .stat-card-premium { background: white; border: 1px solid var(--border-color); border-radius: var(--radius-lg); padding: 1.5rem; display: flex; align-items: center; gap: 1.25rem; transition: all 0.3s var(--ease-out); }
    .stat-card-premium:hover { transform: translateY(-4px); box-shadow: var(--shadow-sm); border-color: var(--ielts-primary); }
    .scp-icon { width: 56px; height: 56px; border-radius: var(--radius-md); display: flex; align-items: center; justify-content: center; font-size: 1.5rem; flex-shrink: 0; }
    .scp-info { flex: 1; }
    .scp-val { font-family: var(--font-display); font-weight: 800; font-size: 1.75rem; color: var(--gray-900); line-height: 1.2; margin-bottom: 0.1rem; }
    .scp-lbl { font-size: 0.8rem; color: var(--gray-500); font-weight: 600; text-transform: uppercase; letter-spacing: 0.05em; }
    
    .section-title { font-family: var(--font-display); font-weight: 800; font-size: 1.35rem; color: var(--gray-900); margin-bottom: 1.25rem; }
    
    .recent-test-item { display: flex; align-items: center; justify-content: space-between; padding: 1.25rem; border: 1px solid var(--border-light); border-radius: var(--radius-md); margin-bottom: 0.85rem; transition: all 0.2s; background: white; }
    .recent-test-item:hover { border-color: var(--gray-300); background: var(--gray-50); box-shadow: var(--shadow-xs); }
    .rti-left { display: flex; align-items: center; gap: 1.25rem; }
    .rti-icon { width: 44px; height: 44px; background: var(--ielts-primary-subtle); color: var(--ielts-primary); border-radius: 50%; display: flex; align-items: center; justify-content: center; font-size: 1.1rem; }
    .rti-title { font-weight: 700; font-size: 1rem; color: var(--gray-800); margin-bottom: 0.2rem; }
    .rti-date { font-size: 0.8rem; color: var(--gray-500); }
    .rti-band { font-family: var(--font-display); font-weight: 800; font-size: 1.35rem; padding: 0.35rem 0.85rem; border-radius: var(--radius-sm); }
    
    /* Right column specific */
    .widget-card { background: white; border: 1px solid var(--border-color); border-radius: var(--radius-lg); padding: 1.75rem; margin-bottom: 1.5rem; box-shadow: 0 4px 12px rgba(0,0,0,0.02); }
    
    /* Quick Action */
    .quick-action-btn { display: flex; align-items: center; justify-content: space-between; padding: 1.15rem 1.25rem; background: var(--gray-50); border: 1px solid var(--border-color); border-radius: var(--radius-md); color: var(--gray-800); font-weight: 600; font-size: 0.95rem; text-decoration: none; margin-bottom: 0.85rem; transition: all 0.2s; }
    .quick-action-btn:hover { background: var(--ielts-primary-subtle); border-color: var(--ielts-primary); color: var(--ielts-primary); transform: translateX(4px); }
    .quick-action-btn i.fa-chevron-right { font-size: 0.8rem; color: var(--gray-400); transition: color 0.2s; }
    .quick-action-btn:hover i.fa-chevron-right { color: var(--ielts-primary); }
    
    .weak-areas-card { background: white; border: 1px solid var(--border-color); border-radius: var(--radius-lg); padding: 1.5rem; margin-top: 1.5rem; }
    .weak-areas-head { display: flex; justify-content: space-between; align-items: center; gap: 0.75rem; flex-wrap: wrap; margin-bottom: 1rem; }
    .weak-rec { background: var(--ielts-primary-subtle); border: 1px solid var(--border-color); border-radius: var(--radius-md); padding: 0.85rem 1rem; font-size: 0.88rem; color: var(--gray-800); margin-bottom: 1rem; display: flex; align-items: center; justify-content: space-between; gap: 0.75rem; flex-wrap: wrap; }
    .weak-rec strong { color: var(--ielts-primary); }
    .weak-row { margin-bottom: 0.85rem; }
    .weak-row:last-child { margin-bottom: 0; }
    .weak-row-top { display: flex; justify-content: space-between; align-items: center; gap: 0.75rem; margin-bottom: 0.35rem; font-size: 0.85rem; }
    .weak-row-label { font-weight: 600; color: var(--gray-800); }
    .weak-row-meta { font-size: 0.78rem; color: var(--gray-500); white-space: nowrap; }
    .weak-bar-track { height: 8px; background: var(--gray-100); border-radius: 999px; overflow: hidden; }
    .weak-bar-fill { height: 100%; border-radius: 999px; background: linear-gradient(90deg, #F59E0B, #EF4444); }
    .weak-bar-fill.is-reading { background: linear-gradient(90deg, #3B82F6, #6366F1); }
    .weak-empty { font-size: 0.88rem; color: var(--gray-500); margin: 0; }
    @media (max-width: 992px) { .dash-grid { grid-template-columns: 1fr; } .stat-cards-grid { grid-template-columns: 1fr; } }
';
include '../includes/user_header.php';
?>

<!-- Premium Header -->
<div class="dashboard-header">
    <i class="fas fa-graduation-cap dh-illustration"></i>
    <div class="dh-content">
        <div class="dh-title">Welcome back, <?php echo htmlspecialchars(explode(' ', trim($full_name))[0]); ?>! 👋</div>
        <div class="dh-subtitle">Stay consistent with your IELTS preparation. You are making excellent progress toward your target band score.</div>
        <a href="#" onclick="openStartModal('listening')" class="btn-ielts-ghost" style="background: rgba(255,255,255,0.1); border-color: rgba(255,255,255,0.4);"><i class="fas fa-play me-2"></i> Start Mock Test</a>
    </div>
</div>

<div class="dash-grid">
    <!-- Left Column: Stats & Recent Tests -->
    <div>
        <h3 class="section-title">Performance Overview</h3>
        <div class="stat-cards-grid">
            <div class="stat-card-premium">
                <div class="scp-icon" style="background: var(--ielts-primary-subtle); color: var(--ielts-primary);"><i class="fas fa-bullseye"></i></div>
                <div class="scp-info">
                    <div class="scp-val"><?php echo ($stats['best_score'] ?? 0) > 9 ? '0' : number_format($stats['best_score'] ?? 0, 1); ?></div>
                    <div class="scp-lbl">Best Band</div>
                </div>
            </div>
            <div class="stat-card-premium">
                <div class="scp-icon" style="background: #EFF6FF; color: #3B82F6;"><i class="fas fa-chart-bar"></i></div>
                <div class="scp-info">
                    <div class="scp-val"><?php echo ($stats['avg_score'] ?? 0) > 9 ? '0' : number_format($stats['avg_score'] ?? 0, 1); ?></div>
                    <div class="scp-lbl">Average Band</div>
                </div>
            </div>
            <div class="stat-card-premium">
                <div class="scp-icon" style="background: #F5F3FF; color: #8B5CF6;"><i class="fas fa-tasks"></i></div>
                <div class="scp-info">
                    <div class="scp-val"><?php echo $stats['total_tests'] ?? 0; ?></div>
                    <div class="scp-lbl">Tests Taken</div>
                </div>
            </div>
            <div class="stat-card-premium">
                <div class="scp-icon" style="background: #ECFDF5; color: #10B981;"><i class="fas fa-check-double"></i></div>
                <div class="scp-info">
                    <div class="scp-val"><?php echo htmlspecialchars($accuracy_display); ?></div>
                    <div class="scp-lbl"><?php echo htmlspecialchars($accuracy_label); ?></div>
                </div>
            </div>
        </div>

        <div class="d-flex justify-content-between align-items-center mb-3 mt-5">
            <h3 class="section-title mb-0">Recent Test Results</h3>
            <a href="history.php" style="font-size: 0.9rem; font-weight: 700; color: var(--ielts-primary); text-decoration: none;">View All <i class="fas fa-arrow-right ms-1" style="font-size:0.8rem;"></i></a>
        </div>
        
        <?php if ($recent_tests->num_rows > 0): ?>
            <div style="background: white; border-radius: var(--radius-lg); border: 1px solid var(--border-color); padding: 0.5rem;">
                <?php while ($test = $recent_tests->fetch_assoc()): ?>
                    <?php 
                    $lb = $test['listening_band'] ?? null;
                    if ($lb === null) {
                        $ls = (float)($test['listening_score'] ?? 0);
                        $lb = ($ls >= 0 && $ls <= 9) ? $ls : calculateListeningBand($ls);
                    }
                    $rb = $test['reading_band'] ?? null;
                    if ($rb === null) {
                        $rs = (float)($test['reading_score'] ?? 0);
                        $rb = ($rs >= 0 && $rs <= 9) ? $rs : calculateReadingBand($rs);
                    }
                    $band = $test['overall_band'] ?? roundToHalfBand(($lb + $rb) / 2);
                    $bandColor = getBandColor($band);
                    ?>
                    <div class="recent-test-item">
                        <div class="rti-left">
                            <div class="rti-icon"><i class="fas fa-file-alt"></i></div>
                            <div>
                                <div class="rti-title"><?php echo ucfirst($test['test_type'] ?? 'Practice'); ?> Test Simulation</div>
                                <div class="rti-date"><i class="far fa-clock me-1"></i> <?php echo date('M j, Y · H:i', strtotime($test['completed_at'])); ?></div>
                            </div>
                        </div>
                        <span class="rti-band" style="background: <?php echo $bandColor; ?>15; color: <?php echo $bandColor; ?>;">
                            <?php echo number_format($band, 1); ?>
                        </span>
                    </div>
                <?php endwhile; ?>
            </div>
        <?php else: ?>
            <div class="iot-empty-state" style="background: white; border: 1px dashed var(--gray-300);">
                <i class="fas fa-folder-open mb-3" style="font-size: 2.5rem; color: var(--gray-300);"></i>
                <p>You haven't taken any tests yet.</p>
                <div class="sub">Start your IELTS journey today and track your progress here.</div>
                <a href="#" onclick="openStartModal('listening')" class="btn-ielts-primary" style="padding: 0.75rem 1.5rem; font-size: 0.95rem;">Take a Free Mock Test</a>
            </div>
        <?php endif; ?>

        <div class="weak-areas-card" id="weak-areas">
            <div class="weak-areas-head">
                <h3 class="section-title mb-0">Weak Areas / Analytical Review</h3>
                <a href="history.php" style="font-size: 0.85rem; font-weight: 700; color: var(--ielts-primary); text-decoration: none;">Review Analytics <i class="fas fa-arrow-right ms-1" style="font-size:0.75rem;"></i></a>
            </div>
            <?php if (!$weak_area_available): ?>
                <p class="weak-empty">Weak-area tracking is not available yet. Keep practicing to build your analytics.</p>
            <?php elseif (empty($weak_area_rows)): ?>
                <p class="weak-empty">No weak areas recorded yet. Take a mock test or practice session and we'll highlight the skills to focus on.</p>
                <div class="mt-3">
                    <a href="practice.php" class="quick-btn primary" style="display:inline-flex; align-items:center; gap:0.4rem; padding:0.5rem 1rem; border-radius:8px; text-decoration:none; font-weight:600;">Start Practicing</a>
                </div>
            <?php else: ?>
                <div class="weak-rec">
                    <span><i class="fas fa-bullseye me-2" style="color:var(--ielts-primary);"></i>Focus on: <strong><?php echo htmlspecialchars($weak_focus_label); ?></strong></span>
                    <a href="<?php echo htmlspecialchars($weak_focus_href); ?>" class="quick-btn primary" style="display:inline-flex; align-items:center; gap:0.4rem; padding:0.45rem 0.9rem; border-radius:8px; text-decoration:none; font-weight:600;">Practice Now</a>
                </div>
                <?php foreach (array_slice($weak_area_rows, 0, 5) as $wa):
                    $sec_label = ucfirst($wa['section']);
                    $tag_label = ($wa['tag'] !== 'general' && $wa['tag'] !== '')
                        ? ucwords(str_replace('_', ' ', $wa['tag']))
                        : 'General';
                    $pct = $weak_total_errors > 0 ? (int)round(($wa['errors'] / $weak_total_errors) * 100) : 0;
                ?>
                    <div class="weak-row">
                        <div class="weak-row-top">
                            <span class="weak-row-label"><?php echo htmlspecialchars($sec_label . ' · ' . $tag_label); ?></span>
                            <span class="weak-row-meta"><?php echo (int)$wa['errors']; ?> errors · <?php echo (int)$wa['weak_count']; ?> questions · <?php echo $pct; ?>%</span>
                        </div>
                        <div class="weak-bar-track">
                            <div class="weak-bar-fill <?php echo $wa['section'] === 'reading' ? 'is-reading' : ''; ?>" style="width: <?php echo max(4, min(100, $pct)); ?>%;"></div>
                        </div>
                    </div>
                <?php endforeach; ?>
                <div class="mt-3">
                    <a href="practice.php" style="font-size: 0.85rem; font-weight: 700; color: var(--ielts-primary); text-decoration: none;">Go to Practice Center <i class="fas fa-arrow-right ms-1" style="font-size:0.75rem;"></i></a>
                </div>
            <?php endif; ?>
        </div>
    </div>
    
    <!-- Right Column: Quick Links & Widgets -->
    <div>
        <div class="widget-card">
            <h3 class="section-title">Quick Actions</h3>
            <a href="library.php" class="quick-action-btn">
                <span><i class="fas fa-book-open me-2" style="color:var(--ielts-primary);"></i> Learning Library</span>
                <i class="fas fa-chevron-right"></i>
            </a>
            <a href="packages.php" class="quick-action-btn">
                <span><i class="fas fa-box-open me-2" style="color:var(--ielts-primary);"></i> My Practice Packages</span>
                <i class="fas fa-chevron-right"></i>
            </a>
            <a href="#weak-areas" class="quick-action-btn">
                <span><i class="fas fa-bullseye me-2" style="color:#F59E0B;"></i> Review Analytics</span>
                <i class="fas fa-chevron-right"></i>
            </a>
            <a href="history.php" class="quick-action-btn">
                <span><i class="fas fa-chart-line me-2" style="color:#8B5CF6;"></i> View History</span>
                <i class="fas fa-chevron-right"></i>
            </a>
            <a href="transactions.php" class="quick-action-btn mb-0">
                <span><i class="fas fa-wallet me-2" style="color:#10B981;"></i> My Wallet</span>
                <i class="fas fa-chevron-right"></i>
            </a>
        </div>
        
        <div class="widget-card" style="background: var(--section-speaking-bg); border-color: #FDE68A;">
            <div class="d-flex align-items-center gap-3 mb-3">
                <div style="width:40px; height:40px; background: var(--section-speaking); color:white; border-radius:50%; display:flex; align-items:center; justify-content:center; font-size:1.2rem;">
                    <i class="fas fa-lightbulb"></i>
                </div>
                <h3 class="section-title mb-0" style="color: #B45309;">Daily Tip</h3>
            </div>
            <p style="font-size: 0.95rem; color: #92400E; line-height: 1.6; margin-bottom: 0;">Try to spend at least 15 minutes a day listening to English podcasts or reading academic articles to casually improve your vocabulary and familiarity with different accents.</p>
        </div>
        
        <div class="widget-card" style="position: relative; overflow: hidden; border: none; background: url('https://images.unsplash.com/photo-1456513080510-7bf3a84b82f8?auto=format&fit=crop&q=80') center/cover;">
            <div style="position: absolute; inset: 0; background: linear-gradient(135deg, rgba(27, 54, 93, 0.95), rgba(47, 185, 195, 0.85));"></div>
            <div style="position: relative; z-index: 2; color: white;">
                <h3 class="mb-2" style="font-family: var(--font-display); font-weight: 800; font-size: 1.35rem;">Live Lessons</h3>
                <p style="font-size: 0.9rem; opacity: 0.9; margin-bottom: 1.5rem; line-height: 1.5;">Join interactive sessions with expert tutors to boost your speaking and writing skills.</p>
                <a href="learn.php" class="btn-ielts-ghost" style="background: rgba(255,255,255,0.15); border: none; font-size: 0.85rem; padding: 0.5rem 1rem;">View Schedule <i class="fas fa-arrow-right ms-1"></i></a>
            </div>
        </div>
    </div>
</div>

<?php include '../includes/user_footer.php'; ?>
