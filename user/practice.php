<?php
/**
 * Practice Page - Choose section and micro-skill for focused practice
 */
session_start();
require_once '../includes/config.php';
require_once '../includes/settings.php';
require_once '../includes/test_helper.php';
require_once '../includes/skill_taxonomy.php';

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'student') {
    header("Location: ../login.php");
    exit();
}

$website_title = getWebsiteTitle();
$full_name = $_SESSION['full_name'] ?? 'Student';

$weak_listening = 0;
$weak_reading = 0;
try {
    $weak_listening = getWeakQuestionCount($_SESSION['user_id'], 'listening');
    $weak_reading = getWeakQuestionCount($_SESSION['user_id'], 'reading');
} catch (Exception $e) {}
$total_weak = $weak_listening + $weak_reading;

$listening_skills = getListeningSkillTaxonomy();
$reading_skills = getReadingSkillTaxonomy();

$msg = $_GET['msg'] ?? '';

$page_title = 'Practice Center';
$active_page = 'packages';
$page_css = '
    .practice-hero { background: linear-gradient(135deg, var(--iot-navy), var(--iot-teal)); color: white; padding: 2rem; border-radius: 16px; margin-bottom: 1.5rem; }
    .practice-hero h1 { font-size: 1.5rem; font-weight: 800; margin-bottom: 0.4rem; }
    .practice-hero p { opacity: 0.85; margin: 0; font-size: 0.9rem; }
    .weak-banner { background: linear-gradient(135deg, #fef3c7, #fde68a); border: 1px solid #f59e0b; border-radius: 14px; padding: 1.15rem 1.5rem; margin-bottom: 1.5rem; display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 1rem; }
    .weak-banner-text { display: flex; align-items: center; gap: 0.75rem; }
    .weak-banner-icon { width: 42px; height: 42px; background: #f59e0b; color: white; border-radius: 10px; display: flex; align-items: center; justify-content: center; font-size: 1.15rem; }
    .section-card { background: white; border-radius: 14px; border: 1px solid var(--border-color); padding: 1.5rem; margin-bottom: 1.25rem; }
    .section-header { display: flex; align-items: center; gap: 0.85rem; margin-bottom: 1rem; }
    .section-icon { width: 44px; height: 44px; border-radius: 10px; display: flex; align-items: center; justify-content: center; font-size: 1.15rem; }
    .section-title { font-size: 1.05rem; font-weight: 700; color: var(--gray-800); }
    .section-subtitle { font-size: 0.82rem; color: var(--gray-500); }
    .skill-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(190px, 1fr)); gap: 0.65rem; }
    .skill-card { background: var(--gray-50); border: 1px solid var(--border-color); border-radius: 10px; padding: 0.85rem; text-decoration: none; color: var(--gray-700); transition: all 0.2s; display: flex; flex-direction: column; gap: 0.3rem; }
    .skill-card:hover { border-color: var(--iot-teal); background: var(--ielts-primary-subtle); transform: translateY(-2px); box-shadow: 0 4px 12px rgba(47,185,195,0.15); color: var(--gray-800); }
    .skill-name { font-weight: 600; font-size: 0.85rem; color: var(--gray-800); }
    .skill-desc { font-size: 0.72rem; color: var(--gray-500); line-height: 1.4; }
    .quick-start { display: flex; gap: 0.65rem; margin-bottom: 1rem; flex-wrap: wrap; }
    .quick-btn { padding: 0.45rem 0.9rem; border-radius: 8px; border: 1px solid var(--border-color); background: white; color: var(--gray-700); font-weight: 600; font-size: 0.82rem; text-decoration: none; transition: all 0.2s; display: inline-flex; align-items: center; gap: 0.4rem; }
    .quick-btn:hover { border-color: var(--iot-teal); color: var(--iot-teal); }
    .quick-btn.primary { background: var(--iot-navy); color: white; border-color: var(--iot-navy); }
    .quick-btn.primary:hover { background: var(--iot-teal); border-color: var(--iot-teal); }
';
include '../includes/user_header.php';
?>

<?php if ($msg === 'no_questions'): ?>
    <div class="ielts-alert error" style="margin-bottom: 1rem;"><i class="fas fa-exclamation-triangle me-2"></i>No questions available for that skill. Try a different one.</div>
<?php endif; ?>

<div class="practice-hero">
    <h1><i class="fas fa-brain me-2"></i>Practice Center</h1>
    <p>Choose a section and skill to practice. Get instant feedback on every question.</p>
</div>

<?php if ($total_weak > 0): ?>
<div class="weak-banner">
    <div class="weak-banner-text">
        <div class="weak-banner-icon"><i class="fas fa-redo-alt"></i></div>
        <div>
            <div style="font-weight:700; color:#92400e;">Review Weak Areas</div>
            <div style="font-size:0.82rem; color:#a16207;">You have <strong><?php echo $total_weak; ?></strong> questions to review (L: <?php echo $weak_listening; ?> | R: <?php echo $weak_reading; ?>)</div>
        </div>
    </div>
    <div style="display:flex; gap:0.5rem; flex-wrap:wrap;">
        <?php if ($weak_listening > 0): ?><a href="learn.php?section=listening&start=1&mode=weak" class="quick-btn"><i class="fas fa-headphones"></i> Listening</a><?php endif; ?>
        <?php if ($weak_reading > 0): ?><a href="learn.php?section=reading&start=1&mode=weak" class="quick-btn"><i class="fas fa-book-open"></i> Reading</a><?php endif; ?>
    </div>
</div>
<?php endif; ?>

<!-- Listening -->
<div class="section-card">
    <div class="section-header">
        <div class="section-icon" style="background:var(--section-listening-bg); color:var(--section-listening);"><i class="fas fa-headphones"></i></div>
        <div><div class="section-title">Listening Comprehension</div><div class="section-subtitle">Practice identifying key information from audio</div></div>
    </div>
    <div class="quick-start"><a href="learn.php?section=listening&start=1&mode=practice" class="quick-btn primary"><i class="fas fa-play"></i> Random Practice</a></div>
    <div class="skill-grid">
        <?php foreach ($listening_skills as $key => $skill): ?>
            <a href="learn.php?section=listening&skill=<?php echo $key; ?>&start=1&mode=practice" class="skill-card">
                <div class="skill-name"><?php echo $skill['label']; ?></div>
                <div class="skill-desc"><?php echo $skill['description']; ?></div>
            </a>
        <?php endforeach; ?>
    </div>
</div>

<!-- Reading -->
<div class="section-card">
    <div class="section-header">
        <div class="section-icon" style="background:var(--section-reading-bg); color:var(--section-reading);"><i class="fas fa-book-open"></i></div>
        <div><div class="section-title">Reading Comprehension</div><div class="section-subtitle">Practice understanding academic passages</div></div>
    </div>
    <div class="quick-start"><a href="learn.php?section=reading&start=1&mode=practice" class="quick-btn primary"><i class="fas fa-play"></i> Random Practice</a></div>
    <div class="skill-grid">
        <?php foreach ($reading_skills as $key => $skill): ?>
            <a href="learn.php?section=reading&skill=<?php echo $key; ?>&start=1&mode=practice" class="skill-card">
                <div class="skill-name"><?php echo $skill['label']; ?></div>
                <div class="skill-desc"><?php echo $skill['description']; ?></div>
            </a>
        <?php endforeach; ?>
    </div>
</div>

<!-- Writing -->
<div class="section-card">
    <div class="section-header">
        <div class="section-icon" style="background:var(--section-writing-bg); color:var(--section-writing);"><i class="fas fa-pen-nib"></i></div>
        <div><div class="section-title">Writing Tasks</div><div class="section-subtitle">Practice essay writing and data description</div></div>
    </div>
    <div class="quick-start"><a href="#" onclick="openStartModal('writing')" class="quick-btn primary"><i class="fas fa-play"></i> Start Writing Practice</a></div>
</div>

<!-- Speaking -->
<div class="section-card">
    <div class="section-header">
        <div class="section-icon" style="background:var(--section-speaking-bg); color:var(--section-speaking);"><i class="fas fa-microphone"></i></div>
        <div><div class="section-title">Speaking Prompts</div><div class="section-subtitle">Practice face-to-face interview topics</div></div>
    </div>
    <div class="quick-start"><a href="#" onclick="openStartModal('speaking')" class="quick-btn primary"><i class="fas fa-play"></i> Start Speaking Practice</a></div>
</div>

<?php include '../includes/user_footer.php'; ?>
