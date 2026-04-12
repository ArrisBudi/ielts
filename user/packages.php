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
    .breadcrumb-nav { font-size: 0.85rem; color: var(--gray-500); margin-bottom: 2rem; margin-top: 1rem; }
    .breadcrumb-nav a { color: var(--gray-500); text-decoration: none; }
    .breadcrumb-nav a:hover { color: var(--iot-teal); }
    .page-title { color: var(--gray-900); font-weight: 800; font-size: 2.8rem; margin-bottom: 2.5rem; }
    .type-tabs { display: flex; gap: 2rem; border-bottom: 2px solid var(--border-color); margin-bottom: 2rem; }
    .type-tab { padding: 0 1rem 1rem 1rem; font-size: 1.1rem; font-weight: 600; color: var(--gray-500); cursor: pointer; position: relative; display: flex; align-items: center; gap: 0.5rem; }
    .type-tab i { font-size: 1.25rem; }
    .type-tab.active { color: var(--iot-navy); }
    .type-tab.active::after { content: ""; position: absolute; bottom: -2px; left: 0; right: 0; height: 3px; background: var(--iot-teal); border-radius: 3px 3px 0 0; }
    .pill-filters { display: flex; gap: 1rem; margin-bottom: 2rem; flex-wrap: wrap; }
    .pill { padding: 0.6rem 1.5rem; border-radius: 30px; font-size: 0.95rem; font-weight: 500; color: var(--gray-600); background: transparent; border: 1px solid var(--gray-300); cursor: pointer; display: flex; align-items: center; gap: 0.5rem; transition: all 0.2s; }
    .pill i { font-size: 1.1rem; }
    .pill:hover { border-color: var(--gray-400); background: var(--gray-50); }
    .pill.active { background: var(--iot-teal); color: white; border-color: var(--iot-teal); }
    .search-sort-bar { display: flex; gap: 1rem; margin-bottom: 3rem; }
    .search-input { flex: 1; padding: 0.8rem 1.5rem; border-radius: 30px; border: 1px solid var(--gray-300); outline: none; font-size: 0.95rem; font-family: var(--font-primary); background: #fff; }
    .search-input:focus { border-color: var(--iot-teal); box-shadow: 0 0 0 3px rgba(var(--iot-teal-rgb), 0.1); }
    .sort-select { width: 250px; padding: 0.8rem 1.5rem; border-radius: 30px; border: 1px solid var(--gray-300); outline: none; color: var(--gray-600); background: #fff; font-family: var(--font-primary); }
    .mock-book-container { background: var(--bg-card); border-radius: var(--radius-xl); border: 1px solid var(--border-color); padding: 3rem; display: flex; gap: 3rem; margin-bottom: 2rem; }
    .book-img-col { width: 280px; flex-shrink: 0; display: flex; flex-direction: column; align-items: center; }
    .book-3d { width: 100%; border-radius: 8px; box-shadow: -15px 10px 25px rgba(0,0,0,0.15); background: linear-gradient(135deg, var(--iot-navy-darker, #102a43) 0%, var(--iot-navy, #243b53) 100%); padding: 2rem 1.5rem; color: white; position: relative; height: 380px; display: flex; flex-direction: column; }
    .book-3d::before { content: ""; position: absolute; left: 0; top: 0; bottom: 0; width: 12px; background: linear-gradient(90deg, rgba(255,255,255,0.2) 0%, rgba(255,255,255,0) 100%); border-radius: 8px 0 0 8px; }
    .book-3d h3 { font-weight: 800; font-size: 1.8rem; margin-top: auto; margin-bottom: 0.5rem; }
    .book-3d .year { font-weight: 800; color: var(--ielts-gold); font-size: 1.2rem; }
    .book-title-right { font-size: 1.6rem; font-weight: 800; color: var(--gray-900); margin-bottom: 1.5rem; }
    .tests-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(280px, 1fr)); gap: 1rem; flex: 1; }
    .test-minicard { border: 1px solid var(--border-color); border-radius: var(--radius-md); padding: 1.2rem 1.5rem; background: var(--gray-50); display: flex; flex-direction: column; justify-content: center; transition: all 0.2s; cursor: pointer; text-decoration: none; color: inherit; }
    .test-minicard:hover { border-color: var(--iot-teal); box-shadow: 0 4px 10px rgba(var(--iot-teal-rgb), 0.1); background: var(--bg-card); }
    .tmc-title { font-weight: 700; font-size: 1rem; color: var(--gray-900); margin-bottom: 0.75rem; line-height: 1.4; }
    .tmc-meta { font-size: 0.85rem; color: var(--gray-500); display: flex; align-items: center; gap: 0.4rem; }
    .tmc-meta i { color: var(--ielts-gold); }
    .btn-start { background: var(--iot-teal); color: white; border: none; font-weight: 600; padding: 0.5rem 1rem; border-radius: 20px; font-size: 0.85rem; margin-top: 1rem; display: inline-block; transition: background 0.2s; }
    .btn-start:hover { background: var(--iot-teal-hover); color: white; }
';
include '../includes/user_header.php';
?>

    <div style="max-width:var(--max-w); margin:0 auto; padding:0 1.5rem;">
        
        <div class="breadcrumb-nav">
            <a href="../index.php">Home</a> / IELTS Exam Library
        </div>

        <h1 class="page-title">IELTS Exam Library</h1>

        <div class="type-tabs">
            <div class="type-tab active" data-type="all"><i class="fas fa-bars"></i> All Tests</div>
            <div class="type-tab" data-type="academic"><i class="fas fa-graduation-cap"></i> Academic Test</div>
            <div class="type-tab" data-type="general"><i class="fas fa-users"></i> General Training Test</div>
        </div>

        <div class="pill-filters">
            <div class="pill active" data-skill="all"><i class="fas fa-th-large"></i> All Skills</div>
            <div class="pill" data-skill="listening"><i class="fas fa-headphones"></i> Listening</div>
            <div class="pill" data-skill="reading"><i class="fas fa-book-open"></i> Reading</div>
            <div class="pill" data-skill="writing"><i class="fas fa-pen-nib"></i> Writing</div>
            <div class="pill" data-skill="speaking"><i class="fas fa-microphone"></i> Speaking</div>
        </div>

        <div class="search-sort-bar">
            <input type="text" class="search-input" id="pkgSearch" placeholder="Search by name...">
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
                        if (empty($pkg_skills)) $pkg_skills = ['listening', 'reading', 'writing', 'speaking']; // default: all
                        $skills_attr = implode(',', $pkg_skills);
                        ?>
                        <div class="test-minicard" 
                             data-title="<?php echo htmlspecialchars(strtolower($p['name'])); ?>" 
                             data-type="<?php echo str_contains(strtolower($p['name']), 'general') ? 'general' : 'academic'; ?>"
                             data-skills="<?php echo $skills_attr; ?>"
                             onclick="openStartModal(window.currentSkill || 'listening', '<?php echo $p['id']; ?>');">
                            <div class="tmc-title"><?php echo htmlspecialchars($p['name']); ?></div>
                            <div class="tmc-meta">
                                <i class="fas fa-bolt"></i> <?php echo number_format(rand(12000, 890000)); ?> tests taken
                            </div>
                            <?php if (!empty($pkg_skills) && count($pkg_skills) < 4): ?>
                                <div style="display:flex; gap:0.3rem; margin-top:0.5rem; flex-wrap:wrap;">
                                    <?php foreach ($pkg_skills as $sk): ?>
                                        <span class="badge" style="font-size:0.65rem; background:#f0fdfa; color:#0f766e; border:1px solid #ccfbf1;"><?php echo ucfirst($sk); ?></span>
                                    <?php endforeach; ?>
                                </div>
                            <?php endif; ?>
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
