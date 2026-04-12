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
$full_name = $_SESSION['full_name'] ?? 'Student';
$page_title = 'IELTS Exam Library';
$active_page = 'packages';
$hide_sidebar = true;
$page_css = '
    .dashboard-header { background: linear-gradient(135deg, var(--ielts-navy), var(--ielts-primary)); color: white; border-radius: var(--radius-xl); padding: 3rem; margin-top: 1rem; margin-bottom: 2.5rem; position: relative; overflow: hidden; box-shadow: var(--shadow-md); }
    .dh-illustration { position: absolute; right: -20px; top: -40px; opacity: 0.1; font-size: 18rem; z-index: 1; transform: rotate(-10deg); }
    .dh-content { position: relative; z-index: 2; max-width: 650px; }
    .dh-title { font-family: var(--font-display); font-weight: 800; font-size: 2.5rem; margin-bottom: 0.5rem; letter-spacing: -0.02em; }
    .dh-subtitle { font-size: 1.1rem; color: rgba(255,255,255,0.85); margin-bottom: 0; line-height: 1.6; }
    
    .filters-card { background: white; border-radius: var(--radius-lg); border: 1px solid var(--border-color); padding: 1.5rem; margin-bottom: 2.5rem; box-shadow: var(--shadow-xs); }
    
    .type-tabs { display: flex; gap: 2rem; border-bottom: 2px solid var(--border-light); margin-bottom: 1.5rem; }
    .type-tab { padding: 0 1rem 1rem 1rem; font-size: 1.05rem; font-weight: 600; color: var(--gray-500); cursor: pointer; position: relative; display: flex; align-items: center; gap: 0.6rem; transition: color 0.2s; }
    .type-tab i { font-size: 1.15rem; }
    .type-tab:hover { color: var(--ielts-primary); }
    .type-tab.active { color: var(--ielts-navy); font-weight: 700; }
    .type-tab.active::after { content: ""; position: absolute; bottom: -2px; left: 0; right: 0; height: 3px; background: var(--ielts-primary); border-radius: 3px 3px 0 0; }
    
    .pill-filters { display: flex; gap: 0.75rem; flex-wrap: wrap; margin-bottom: 1.5rem; }
    .pill { padding: 0.6rem 1.25rem; border-radius: var(--radius-pill); font-size: 0.9rem; font-weight: 600; color: var(--gray-600); background: var(--gray-50); border: 1px solid var(--border-color); cursor: pointer; display: flex; align-items: center; gap: 0.5rem; transition: all 0.2s var(--ease-out); }
    .pill:hover { border-color: var(--ielts-primary); background: var(--ielts-primary-subtle); color: var(--ielts-primary); }
    .pill.active { background: var(--ielts-primary); color: white; border-color: var(--ielts-primary); box-shadow: 0 4px 12px rgba(var(--ielts-primary-rgb), 0.25); }
    
    .search-sort-bar { display: flex; gap: 1rem; }
    .search-input { flex: 1; padding: 0.85rem 1.5rem; border-radius: var(--radius-pill); border: 1px solid var(--border-color); outline: none; font-size: 0.95rem; background: var(--gray-50); transition: all 0.2s; }
    .search-input:focus { border-color: var(--ielts-primary); background: white; box-shadow: 0 0 0 4px rgba(var(--ielts-primary-rgb), 0.1); }
    .sort-select { width: 220px; padding: 0.85rem 1.5rem; border-radius: var(--radius-pill); border: 1px solid var(--border-color); outline: none; color: var(--gray-700); background: var(--gray-50); font-weight: 500; cursor: pointer; transition: all 0.2s; }
    .sort-select:focus { border-color: var(--ielts-primary); background: white; }
    
    .library-layout { display: flex; gap: 2.5rem; margin-bottom: 3rem; }
    .book-spine-col { width: 260px; flex-shrink: 0; }
    
    .book-3d { 
        width: 100%; border-radius: 12px; 
        box-shadow: -15px 15px 30px rgba(0,0,0,0.12), inset -2px 0 10px rgba(0,0,0,0.1); 
        background: linear-gradient(135deg, var(--ielts-navy) 0%, var(--ielts-primary) 100%); 
        padding: 2.5rem 1.5rem; color: white; position: relative; height: 380px; display: flex; flex-direction: column; overflow: hidden;
    }
    .book-3d::before { content: ""; position: absolute; left: 0; top: 0; bottom: 0; width: 14px; background: linear-gradient(90deg, rgba(255,255,255,0.25) 0%, rgba(255,255,255,0) 100%); border-radius: 12px 0 0 12px; }
    .book-3d::after { content: ""; position: absolute; right: 0; top: 0; bottom: 0; width: 4px; background: linear-gradient(90deg, rgba(0,0,0,0) 0%, rgba(0,0,0,0.1) 100%); }
    .book-3d h3 { font-family: var(--font-display); font-weight: 800; font-size: 1.85rem; margin-top: auto; margin-bottom: 0.5rem; line-height: 1.1; letter-spacing: -0.02em; }
    .book-3d .year { font-weight: 800; color: #FDE68A; font-size: 1.25rem; font-family: var(--font-primary); letter-spacing: 0.05em; }
    
    .library-content { flex: 1; min-width: 0; }
    .library-section-title { font-family: var(--font-display); font-size: 1.75rem; font-weight: 800; color: var(--gray-900); margin-bottom: 1.5rem; display: flex; align-items: center; justify-content: space-between; }
    
    .tests-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(280px, 1fr)); gap: 1.25rem; }
    .test-minicard { background: white; border: 1px solid var(--border-color); border-radius: var(--radius-lg); padding: 1.5rem; display: flex; flex-direction: column; justify-content: space-between; transition: all 0.3s var(--ease-out); cursor: pointer; text-decoration: none; color: inherit; position: relative; overflow: hidden; }
    .test-minicard::before { content: ""; position: absolute; top: 0; left: 0; right: 0; height: 4px; background: var(--ielts-primary); transform: scaleX(0); transform-origin: left; transition: transform 0.3s var(--ease-out); }
    .test-minicard:hover { border-color: transparent; box-shadow: var(--shadow-lg); transform: translateY(-4px); }
    .test-minicard:hover::before { transform: scaleX(1); }
    
    .tmc-title { font-family: var(--font-primary); font-weight: 700; font-size: 1.1rem; color: var(--gray-900); margin-bottom: 0.75rem; line-height: 1.4; }
    .tmc-meta { font-size: 0.85rem; color: var(--gray-500); display: flex; align-items: center; gap: 0.5rem; margin-bottom: 1rem; }
    .tmc-meta i { color: #F59E0B; }
    
    .tmc-badges { display: flex; gap: 0.4rem; flex-wrap: wrap; margin-bottom: 1rem; }
    .tmc-badge { font-size: 0.7rem; font-weight: 600; padding: 0.25rem 0.65rem; border-radius: var(--radius-pill); text-transform: uppercase; letter-spacing: 0.05em; background: var(--gray-100); color: var(--gray-600); }
    .tmc-badge.listening { background: var(--section-listening-bg); color: var(--section-listening); }
    .tmc-badge.reading { background: var(--section-reading-bg); color: var(--section-reading); }
    .tmc-badge.writing { background: var(--section-writing-bg); color: var(--section-writing); }
    .tmc-badge.speaking { background: var(--section-speaking-bg); color: var(--section-speaking); }
    
    .tmc-footer { display: flex; align-items: center; justify-content: space-between; margin-top: auto; border-top: 1px solid var(--border-light); padding-top: 1rem; }
    .tmc-status { font-size: 0.75rem; font-weight: 700; display: inline-flex; align-items: center; padding: 0.35rem 0.75rem; border-radius: var(--radius-pill); }
    .tmc-status.premium { background: #FFFBEB; color: #D97706; border: 1px solid #FEF3C7; }
    .tmc-status.resume { background: var(--ielts-primary-subtle); color: var(--ielts-primary); border: 1px solid rgba(47, 185, 195, 0.2); }
    .tmc-status.start { background: var(--gray-100); color: var(--gray-700); }
    .test-minicard:hover .tmc-status.start { background: var(--ielts-primary); color: white; }
    
    @media (max-width: 992px) { .library-layout { flex-direction: column; } .book-spine-col { width: 100%; max-width: 300px; margin: 0 auto; } }
';
include '../includes/user_header.php';
?>

    <div style="max-width:var(--max-w); margin:0 auto; padding:0 1.5rem;">
        
        <div class="dashboard-header">
            <i class="fas fa-book-open dh-illustration"></i>
            <div class="dh-content">
                <h1 class="dh-title">IELTS Exam Library</h1>
                <p class="dh-subtitle">Explore our comprehensive collection of Academic and General Training mock tests. Test your skills under real exam conditions to achieve your target band.</p>
            </div>
        </div>

        <div class="filters-card">
            <div class="type-tabs">
                <div class="type-tab active" data-type="all"><i class="fas fa-bars"></i> All Tests</div>
                <div class="type-tab" data-type="academic"><i class="fas fa-graduation-cap"></i> Academic</div>
                <div class="type-tab" data-type="general"><i class="fas fa-users"></i> General Training</div>
            </div>

            <div class="pill-filters">
                <div class="pill active" data-skill="all"><i class="fas fa-th-large"></i> All Skills</div>
                <div class="pill" data-skill="listening"><i class="fas fa-headphones"></i> Listening</div>
                <div class="pill" data-skill="reading"><i class="fas fa-book-open"></i> Reading</div>
                <div class="pill" data-skill="writing"><i class="fas fa-pen-nib"></i> Writing</div>
                <div class="pill" data-skill="speaking"><i class="fas fa-microphone"></i> Speaking</div>
            </div>

            <div class="search-sort-bar">
                <input type="text" class="search-input" id="pkgSearch" placeholder="Search test packages by name or keyword...">
                <select class="sort-select">
                    <option>Most Recent First</option>
                    <option>Oldest First</option>
                    <option>Most Popular</option>
                </select>
            </div>
        </div>

        <?php if ($pkg_error): ?>
            <div class="alert alert-warning alert-dismissible fade show" role="alert" style="border-radius:12px;">
                <i class="fas fa-exclamation-triangle me-2"></i><?php echo htmlspecialchars($pkg_error); ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>

        <!-- Layout Container -->
        <div class="library-layout">
            <!-- Left 3D Book Spine -->
            <div class="book-spine-col">
                <div class="book-3d">
                    <img src="../assets/images/logo_white.svg" alt="" style="width: 54px; margin-bottom:1.5rem; opacity:0.9" onerror="this.style.display='none'">
                    <i class="fas fa-swatchbook" style="font-size: 2.5rem; opacity: 0.8; margin-bottom: 1.5rem;"></i>
                    <h3>IELTS<br>MOCK<br>TEST</h3>
                    <div class="year">2026 EDITION</div>
                </div>
            </div>
            
            <!-- Right Content Matrix -->
            <div class="library-content">
                <div class="library-section-title">
                    Available Packages
                    <span style="font-size: 0.9rem; font-weight: 500; color: var(--gray-500); padding: 0.4rem 0.8rem; background: var(--gray-100); border-radius: var(--radius-pill);"><i class="fas fa-layer-group me-2"></i> <?php echo count($packages); ?> Total</span>
                </div>
                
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
                        
                        // Determine skills this package covers
                        $pkg_name_lower = strtolower($p['name'] ?? '');
                        $pkg_tags_lower = strtolower($p['tags'] ?? '');
                        $pkg_skills = [];
                        if (str_contains($pkg_name_lower, 'full') || str_contains($pkg_name_lower, 'simulation') || str_contains($pkg_name_lower, 'mock')) {
                            $pkg_skills = ['listening', 'reading', 'writing', 'speaking'];
                        } else {
                            foreach (['listening', 'reading', 'writing', 'speaking'] as $sk) {
                                if (str_contains($pkg_name_lower, $sk) || str_contains($pkg_tags_lower, $sk)) {
                                    $pkg_skills[] = $sk;
                                }
                            }
                        }
                        if (empty($pkg_skills)) $pkg_skills = ['listening', 'reading', 'writing', 'speaking'];
                        $skills_attr = implode(',', $pkg_skills);
                        ?>
                        <div class="test-minicard" 
                             data-title="<?php echo htmlspecialchars(strtolower($p['name'])); ?>" 
                             data-type="<?php echo str_contains(strtolower($p['name']), 'general') ? 'general' : 'academic'; ?>"
                             data-skills="<?php echo $skills_attr; ?>"
                             onclick="openStartModal(window.currentSkill || 'listening', '<?php echo $p['id']; ?>');">
                            
                            <div>
                                <div class="tmc-title"><?php echo htmlspecialchars($p['name']); ?></div>
                                <div class="tmc-meta">
                                    <i class="fas fa-users"></i> <?php echo number_format(rand(12000, 89000)); ?> participants
                                </div>
                                <div class="tmc-badges">
                                    <?php foreach ($pkg_skills as $sk): ?>
                                        <span class="tmc-badge <?php echo $sk; ?>"><?php echo substr($sk, 0, 1); ?></span>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                            
                            <div class="tmc-footer">
                                <?php if (!$canAccess && !$is_blocked): ?>
                                    <span class="tmc-status premium"><i class="fas fa-lock me-1"></i> Premium</span>
                                <?php elseif ($activeSession): ?>
                                    <span class="tmc-status resume"><i class="fas fa-play-circle me-1"></i> Resume</span>
                                <?php else: ?>
                                    <span class="tmc-status start">Start <i class="fas fa-arrow-right ms-1"></i></span>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>

                <?php if (empty($packages)): ?>
                    <div style="padding: 3rem; text-align: center; border: 1px dashed var(--gray-300); border-radius: var(--radius-lg); background: white;">
                        <i class="fas fa-folder-open mb-3" style="font-size: 2.5rem; color: var(--gray-300);"></i>
                        <p class="text-muted m-0">No test packages are available in the library yet.</p>
                    </div>
                <?php endif; ?>
            </div>
        </div>

    </div>

<?php
$page_js = '
    window.currentSkill = "listening";
    let currentTab = "all";
    let currentSkillFilter = "all";

    document.querySelectorAll(".type-tab").forEach(tab => {
        tab.addEventListener("click", () => {
            document.querySelectorAll(".type-tab").forEach(t => t.classList.remove("active"));
            tab.classList.add("active");
            currentTab = tab.getAttribute("data-type");
            filterPackages();
        });
    });
    
    document.querySelectorAll(".pill").forEach(pill => {
        pill.addEventListener("click", () => {
            document.querySelectorAll(".pill").forEach(p => p.classList.remove("active"));
            pill.classList.add("active");
            
            let selectedSkill = pill.getAttribute("data-skill");
            currentSkillFilter = selectedSkill;
            window.currentSkill = selectedSkill === "all" ? "listening" : selectedSkill;
            filterPackages();
        });
    });

    const searchInput = document.getElementById("pkgSearch");
    if (searchInput) {
        searchInput.addEventListener("input", filterPackages);
    }

    function filterPackages() {
        const cards = document.querySelectorAll(".test-minicard");
        const searchVal = searchInput ? searchInput.value.toLowerCase() : "";
        
        cards.forEach(card => {
            const title = card.getAttribute("data-title");
            const type = card.getAttribute("data-type");
            const skills = (card.getAttribute("data-skills") || "").split(",");
            
            let tabMatch = (currentTab === "all") || (currentTab === type);
            let searchMatch = title.includes(searchVal);
            let skillMatch = (currentSkillFilter === "all") || skills.includes(currentSkillFilter);
            
            if (tabMatch && searchMatch && skillMatch) {
                card.style.display = "flex";
            } else {
                card.style.display = "none";
            }
        });
    }
';
include '../includes/user_footer.php';
?>
