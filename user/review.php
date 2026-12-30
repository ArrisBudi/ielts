<?php
/**
 * Review Mode - Review answers after test completion
 * Shows correct/wrong answers, explanations, audio replay, passage display
 * Updated for IELTS table structure
 */
session_start();
require_once '../includes/config.php';
require_once '../includes/settings.php';
if (file_exists(__DIR__ . '/../includes/security.php')) {
    require_once __DIR__ . '/../includes/security.php';
}
require_once '../includes/test_helper.php';

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'student') {
    header("Location: ../login.php");
    exit();
}

$website_title = getWebsiteTitle();
$website_logo = getWebsiteLogo();

$test_session = $_GET['session'] ?? null;
$section = $_GET['section'] ?? 'listening';
$question_num = max(1, (int)($_GET['q'] ?? 1));

if (!$test_session) {
    header("Location: index.php");
    exit();
}

// Verify this test belongs to user
$session_row = getTestSessionRow($test_session, $_SESSION['user_id']);
$has_result_row = false;
if (!$session_row) {
    // Also check test_results
    $stmt = $conn->prepare("SELECT id_user FROM test_results WHERE test_session = ? AND id_user = ?");
    $stmt->bind_param("si", $test_session, $_SESSION['user_id']);
    $stmt->execute();
    $has_result_row = $stmt->get_result()->num_rows > 0;
    if (!$has_result_row) {
        header("Location: index.php");
        exit();
    }
}

// Review is only available after the session is completed (or result exists)
$review_allowed = ($session_row && ($session_row['status'] ?? '') === 'completed') || $has_result_row;
if (!$review_allowed) {
    header("Location: result.php?session=" . urlencode($test_session));
    exit();
}

// Get all review data for the section
$review_data = getReviewData($_SESSION['user_id'], $test_session, $section);
$total_questions = count($review_data);

if ($total_questions === 0) {
    header("Location: result.php?session=" . urlencode($test_session));
    exit();
}

// Clamp question number
$question_num = min($question_num, $total_questions);
$current = $review_data[$question_num - 1];

// For writing/speaking, answers are free-text so comparison is different
$speaking_audio_path = null;
if ($section === 'speaking') {
    $speaking_audio_path = getSpeakingResponseAudioPath($_SESSION['user_id'], $test_session, $current['id'] ?? 0);
    if (!empty($speaking_audio_path) && strpos($speaking_audio_path, 'http') !== 0 && strpos($speaking_audio_path, 'uploads/') === 0) {
        $speaking_audio_path = '../' . $speaking_audio_path;
    }
}
$is_free_text = in_array($section, ['writing', 'speaking']);
$user_answer = trim($current['user_answer'] ?? '');
$correct_answer = trim($current['correct_answer'] ?? '');

if ($is_free_text) {
    $is_correct = false; // Free text is always manually graded
    $is_unanswered = ($user_answer === '');
} else {
    $is_correct = areIeltsAnswersEquivalent($user_answer, $correct_answer);
    $is_unanswered = ($user_answer === '');
}

// Count correct/wrong
$total_correct = 0;
$total_wrong = 0;
$total_unanswered = 0;
foreach ($review_data as $rd) {
    $ua = trim((string)($rd['user_answer'] ?? ''));
    if ($ua === '') $total_unanswered++;
    elseif ($is_free_text) $total_correct++; // For free text, count as "answered"
    elseif (areIeltsAnswersEquivalent($ua, $rd['correct_answer'] ?? '')) $total_correct++;
    else $total_wrong++;
}

// Fetch audio for listening (using IELTS table: ielts_audio)
$audio = null;
if ($section === 'listening' && isset($current['audio_id'])) {
    $stmt = $conn->prepare("SELECT * FROM ielts_audio WHERE id = ?");
    $stmt->bind_param("i", $current['audio_id']);
    $stmt->execute();
    $audio = $stmt->get_result()->fetch_assoc();
}

// Fetch passage for reading (using IELTS table: ielts_passages)
$passage = null;
if ($section === 'reading' && isset($current['passage_id'])) {
    $stmt = $conn->prepare("SELECT * FROM ielts_passages WHERE id = ?");
    $stmt->bind_param("i", $current['passage_id']);
    $stmt->execute();
    $passage = $stmt->get_result()->fetch_assoc();
}

$section_titles = [
    'listening' => 'Listening',
    'reading' => 'Reading',
    'writing' => 'Writing',
    'speaking' => 'Speaking'
];

// Available sections for this test
$available_sections = [];
foreach (['listening', 'reading', 'writing', 'speaking'] as $sec) {
    $cnt = count(getReviewData($_SESSION['user_id'], $test_session, $sec));
    if ($cnt > 0) $available_sections[$sec] = $cnt;
}

// AI assessment state for writing/speaking review
$ai_criteria = [];
$ai_band = null;
$ai_feedback = '';
if ($is_free_text) {
    if ($section === 'writing') {
        $ai_criteria = [
            ['key' => 'task_achievement', 'label' => 'Task Achievement'],
            ['key' => 'coherence_cohesion', 'label' => 'Coherence & Cohesion'],
            ['key' => 'lexical_resource', 'label' => 'Lexical Resource'],
            ['key' => 'grammatical_range', 'label' => 'Grammatical Range'],
        ];
    } else {
        $ai_criteria = [
            ['key' => 'fluency_coherence', 'label' => 'Fluency & Coherence'],
            ['key' => 'lexical_resource', 'label' => 'Lexical Resource'],
            ['key' => 'grammatical_range', 'label' => 'Grammatical Range'],
            ['key' => 'pronunciation', 'label' => 'Pronunciation'],
        ];
    }
    foreach ($ai_criteria as &$crit) {
        $val = $current[$crit['key']] ?? null;
        $crit['value'] = (is_numeric($val) && (float)$val > 0) ? (float)$val : null;
    }
    unset($crit);
    if (isset($current['ai_band_score']) && is_numeric($current['ai_band_score']) && (float)$current['ai_band_score'] > 0) {
        $ai_band = (float)$current['ai_band_score'];
    }
    $ai_feedback = trim((string)($current['ai_feedback'] ?? ''));
}
$review_csrf_token = function_exists('csrf_token') ? csrf_token() : '';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Review Answers - <?php echo htmlspecialchars($website_title); ?></title>
    <?php echo getFaviconHTML(); ?>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="../includes/ielts-theme.css" rel="stylesheet">
    <?php include __DIR__ . "/../includes/theme_loader.php"; ?>
    <style>
        body { background: #f8fafc; height: 100vh; overflow: hidden; display: flex; }

        .sidebar {
            width: 340px; background: white; border-right: 1px solid #e2e8f0;
            display: flex; flex-direction: column; padding: 1.5rem; overflow-y: auto; flex-shrink: 0;
        }

        .main-content { flex: 1; padding: 2rem; overflow-y: auto; }

        .stats-bar {
            background: linear-gradient(135deg, var(--iot-navy), var(--iot-teal)); color: white;
            padding: 1.25rem; border-radius: 16px; margin-bottom: 1.5rem; text-align: center;
        }
        .stats-row { display: flex; justify-content: center; gap: 1.5rem; margin-top: 0.75rem; }
        .stat-item { text-align: center; }
        .stat-num { font-size: 1.5rem; font-weight: 700; }
        .stat-label { font-size: 0.7rem; text-transform: uppercase; letter-spacing: 0.5px; opacity: 0.8; }

        .section-tabs {
            display: flex; gap: 0.5rem; margin-bottom: 1.5rem;
        }
        .section-tab {
            flex: 1; padding: 0.6rem; border-radius: 10px; text-align: center; font-size: 0.8rem;
            font-weight: 600; text-decoration: none; color: #64748b; background: #f1f5f9;
            border: 1px solid #e2e8f0; transition: all 0.2s;
        }
        .section-tab.active { background: var(--iot-teal); color: white; border-color: var(--iot-teal); }
        .section-tab:hover:not(.active) { background: #e2e8f0; }

        .map-header {
            font-size: 0.8rem; color: #64748b; text-transform: uppercase; letter-spacing: 0.05em;
            font-weight: 600; margin-bottom: 0.75rem; display: flex; justify-content: space-between;
        }
        .question-grid { display: grid; grid-template-columns: repeat(5, 1fr); gap: 0.4rem; }
        .q-node {
            aspect-ratio: 1; border-radius: 8px; display: flex; align-items: center; justify-content: center;
            cursor: pointer; font-size: 0.85rem; font-weight: 500; text-decoration: none; transition: all 0.2s;
            border: 2px solid transparent;
        }
        .q-node.correct { background: #dcfce7; color: #166534; border-color: #86efac; }
        .q-node.wrong { background: #fef2f2; color: #991b1b; border-color: #fca5a5; }
        .q-node.unanswered { background: #f1f5f9; color: #94a3b8; border-color: #cbd5e1; }
        .q-node.answered { background: #dbeafe; color: #1e40af; border-color: #93c5fd; }
        .q-node.active { box-shadow: 0 0 0 3px rgba(47, 185, 195, 0.5); transform: scale(1.1); }
        .q-node:hover { transform: translateY(-2px); }

        .question-card {
            background: white; padding: 2rem; border-radius: 16px; border: 1px solid #e2e8f0;
            box-shadow: 0 4px 6px -1px rgba(0,0,0,0.05); margin-bottom: 1.5rem;
        }

        .result-banner {
            padding: 1rem 1.5rem; border-radius: 12px; margin-bottom: 1.5rem; display: flex;
            align-items: center; gap: 1rem; font-weight: 600;
        }
        .result-banner.correct { background: #dcfce7; color: #166534; border: 1px solid #86efac; }
        .result-banner.wrong { background: #fef2f2; color: #991b1b; border: 1px solid #fca5a5; }
        .result-banner.unanswered { background: #fefce8; color: #854d0e; border: 1px solid #fde047; }
        .result-banner.answered { background: #dbeafe; color: #1e40af; border: 1px solid #93c5fd; }
        .result-banner i { font-size: 1.5rem; }

        .option-item {
            display: flex; align-items: center; padding: 1rem 1.25rem; border: 2px solid #e2e8f0;
            border-radius: 12px; margin-bottom: 0.75rem; position: relative; transition: all 0.2s;
        }
        .option-item.is-correct { border-color: #22c55e; background: #f0fdf4; }
        .option-item.is-wrong { border-color: #ef4444; background: #fef2f2; }
        .option-marker {
            width: 28px; height: 28px; border-radius: 50%; border: 2px solid #cbd5e1; margin-right: 1rem;
            flex-shrink: 0; display: flex; align-items: center; justify-content: center;
            font-weight: 600; font-size: 0.85rem; color: #64748b;
        }
        .option-item.is-correct .option-marker { border-color: #22c55e; background: #22c55e; color: white; }
        .option-item.is-wrong .option-marker { border-color: #ef4444; background: #ef4444; color: white; }
        .option-tag {
            margin-left: auto; font-size: 0.75rem; font-weight: 700; padding: 0.2rem 0.6rem;
            border-radius: 6px; white-space: nowrap;
        }
        .tag-correct { background: #dcfce7; color: #166534; }
        .tag-your { background: #fef2f2; color: #991b1b; }

        .explanation-box {
            background: #f0fdfa; border: 1px solid #ccfbf1; border-radius: 12px; padding: 1.25rem;
            margin-top: 1rem;
        }
        .explanation-box h6 { color: var(--iot-navy); margin-bottom: 0.5rem; }

        .audio-player-review {
            background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 12px; padding: 1rem;
            margin-bottom: 1rem;
        }
        .speed-controls { display: flex; gap: 0.5rem; margin-top: 0.75rem; flex-wrap: wrap; }
        .speed-btn {
            padding: 0.3rem 0.75rem; border-radius: 20px; border: 1px solid #e2e8f0;
            background: white; font-size: 0.8rem; font-weight: 600; cursor: pointer; transition: all 0.2s;
        }
        .speed-btn.active { background: var(--iot-teal); color: white; border-color: var(--iot-teal); }
        .speed-btn:hover:not(.active) { background: #f1f5f9; }

        .passage-box {
            background: #fffbeb; border: 1px solid #fde68a; border-radius: 12px; padding: 1.5rem;
            margin-bottom: 1rem; max-height: 300px; overflow-y: auto; line-height: 1.8;
        }

        .writing-review-box {
            background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 12px; padding: 1.5rem;
            margin-bottom: 1rem; line-height: 1.8; white-space: pre-wrap;
        }

        .ai-score-box {
            background: #f5f3ff; border: 1px solid #ddd6fe; border-radius: 12px; padding: 1.25rem;
            margin-top: 1rem;
        }
        .ai-score-header { display: flex; align-items: center; justify-content: space-between; gap: 0.75rem; margin-bottom: 0.75rem; }
        .ai-score-title { color: #5b21b6; font-weight: 700; display: flex; align-items: center; gap: 0.5rem; }
        .ai-band-badge {
            background: #ede9fe; color: #5b21b6; font-weight: 700; font-size: 0.85rem;
            padding: 0.25rem 0.75rem; border-radius: 20px; border: 1px solid #c4b5fd; white-space: nowrap;
        }
        .ai-criteria-grid {
            display: grid; grid-template-columns: repeat(auto-fit, minmax(140px, 1fr));
            gap: 0.5rem; margin-bottom: 0.75rem;
        }
        .ai-criterion {
            background: white; border: 1px solid #e9d5ff; border-radius: 10px; padding: 0.6rem 0.75rem;
            display: flex; justify-content: space-between; align-items: center; gap: 0.5rem;
        }
        .ai-criterion-label { font-size: 0.75rem; color: #6b7280; font-weight: 600; }
        .ai-criterion-value { font-size: 0.95rem; color: #4c1d95; font-weight: 700; }
        .ai-feedback-box {
            background: white; border: 1px solid #e9d5ff; border-radius: 10px; padding: 0.85rem 1rem;
            color: #374151; line-height: 1.7; white-space: pre-wrap; margin-bottom: 0.75rem; font-size: 0.92rem;
        }
        .ai-feedback-box.is-error { color: #991b1b; background: #fef2f2; border-color: #fca5a5; }
        .ai-feedback-placeholder { color: #94a3b8; font-style: italic; }
        .ai-score-btn {
            width: 100%; justify-content: center; margin-top: 0.25rem;
        }
        .ai-score-btn:disabled { opacity: 0.65; cursor: not-allowed; }

        .model-answer-box {
            background: #f0fdf4; border: 1px solid #bbf7d0; border-radius: 12px; padding: 1.5rem;
            margin-top: 1rem; line-height: 1.8;
        }
        .model-answer-box h6 { color: #166534; margin-bottom: 0.75rem; font-weight: 700; }

        .nav-buttons { display: flex; justify-content: space-between; align-items: center; margin-top: 1.5rem; }
        .btn-nav {
            padding: 0.75rem 1.5rem; border-radius: 10px; border: 1px solid #e2e8f0;
            background: white; color: #374151; font-weight: 600; text-decoration: none;
            transition: all 0.2s; cursor: pointer; display: inline-flex; align-items: center; gap: 0.5rem;
        }
        .btn-nav:hover { background: #f1f5f9; border-color: #94a3b8; }
        .btn-nav.primary { background: var(--iot-teal); color: white; border-color: var(--iot-teal); }
        .btn-nav.primary:hover { background: var(--iot-navy); border-color: var(--iot-navy); }

        @media (max-width: 768px) {
            body { flex-direction: column; height: auto; overflow: auto; }
            .sidebar { width: 100%; max-height: 40vh; }
        }
    </style>
</head>
<body>
    <aside class="sidebar">
        <a href="result.php?session=<?php echo urlencode($test_session); ?>" style="text-decoration:none; color:var(--iot-navy); font-weight:600; margin-bottom:1rem; display:flex; align-items:center; gap:0.5rem;">
            <i class="fas fa-arrow-left"></i> Back to Results
        </a>

        <div class="stats-bar">
            <div style="font-size:0.75rem; text-transform:uppercase; letter-spacing:1px; opacity:0.9;">Review Mode</div>
            <div class="stats-row">
                <?php if ($is_free_text): ?>
                <div class="stat-item">
                    <div class="stat-num" style="color:#93c5fd;"><?php echo $total_questions - $total_unanswered; ?></div>
                    <div class="stat-label">Answered</div>
                </div>
                <div class="stat-item">
                    <div class="stat-num" style="color:#fde047;"><?php echo $total_unanswered; ?></div>
                    <div class="stat-label">Skipped</div>
                </div>
                <?php else: ?>
                <div class="stat-item">
                    <div class="stat-num" style="color:#86efac;"><?php echo $total_correct; ?></div>
                    <div class="stat-label">Correct</div>
                </div>
                <div class="stat-item">
                    <div class="stat-num" style="color:#fca5a5;"><?php echo $total_wrong; ?></div>
                    <div class="stat-label">Wrong</div>
                </div>
                <div class="stat-item">
                    <div class="stat-num" style="color:#fde047;"><?php echo $total_unanswered; ?></div>
                    <div class="stat-label">Skipped</div>
                </div>
                <?php endif; ?>
            </div>
        </div>

        <div class="section-tabs">
            <?php foreach ($available_sections as $sec => $cnt): ?>
                <a href="review.php?session=<?php echo urlencode($test_session); ?>&section=<?php echo $sec; ?>&q=1"
                   class="section-tab <?php echo $sec === $section ? 'active' : ''; ?>">
                    <?php echo ucfirst(substr($sec, 0, 4)); ?>
                </a>
            <?php endforeach; ?>
        </div>

        <div class="map-header">
            <span>Question Map</span>
            <span style="font-size:0.75rem"><?php echo $question_num; ?>/<?php echo $total_questions; ?></span>
        </div>
        <div class="question-grid">
            <?php foreach ($review_data as $i => $rd):
                $ua = trim((string)($rd['user_answer'] ?? ''));
                if ($is_free_text) {
                    $cls = ($ua === '') ? 'unanswered' : 'answered';
                } else {
                    $cls = ($ua === '') ? 'unanswered' : (areIeltsAnswersEquivalent($ua, $rd['correct_answer'] ?? '') ? 'correct' : 'wrong');
                }
                if (($i + 1) == $question_num) $cls .= ' active';
            ?>
                <a href="review.php?session=<?php echo urlencode($test_session); ?>&section=<?php echo $section; ?>&q=<?php echo $i+1; ?>"
                   class="q-node <?php echo $cls; ?>"><?php echo $i+1; ?></a>
            <?php endforeach; ?>
        </div>
    </aside>

    <main class="main-content">
        <div style="max-width:800px; margin:0 auto;">
            <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:1.5rem;">
                <h2 style="font-size:1.25rem; font-weight:700; color:#1e293b; margin:0;">
                    <?php echo $section_titles[$section] ?? ucfirst($section); ?>
                </h2>
                <span style="background:#f0fdfa; color:var(--iot-navy); padding:0.4rem 1rem; border-radius:20px; font-size:0.85rem; font-weight:600; border: 1px solid #ccfbf1;">
                    Question <?php echo $question_num; ?> of <?php echo $total_questions; ?>
                </span>
            </div>

            <!-- Result Banner -->
            <?php if ($is_free_text): ?>
                <?php if ($is_unanswered): ?>
                    <div class="result-banner unanswered">
                        <i class="fas fa-minus-circle"></i> You did not answer this question.
                    </div>
                <?php else: ?>
                    <div class="result-banner answered">
                        <i class="fas fa-pen-nib"></i> Your response is shown below. Writing/Speaking is assessed on criteria, not a single correct answer.
                    </div>
                <?php endif; ?>
            <?php elseif ($is_unanswered): ?>
                <div class="result-banner unanswered">
                    <i class="fas fa-minus-circle"></i> You did not answer this question.
                </div>
            <?php elseif ($is_correct): ?>
                <div class="result-banner correct">
                    <i class="fas fa-check-circle"></i> Correct! You answered <?php echo htmlspecialchars($user_answer, ENT_QUOTES, 'UTF-8'); ?>.
                </div>
            <?php else: ?>
                <div class="result-banner wrong">
                    <i class="fas fa-times-circle"></i> Incorrect. You answered <?php echo htmlspecialchars($user_answer, ENT_QUOTES, 'UTF-8'); ?>, correct answer is <?php echo htmlspecialchars($correct_answer, ENT_QUOTES, 'UTF-8'); ?>.
                </div>
            <?php endif; ?>

            <!-- Audio Player (Listening) -->
            <?php if ($section === 'listening' && $audio): ?>
                <div class="audio-player-review">
                    <div style="font-weight:600; margin-bottom:0.5rem;">
                        <i class="fas fa-headphones text-primary"></i>
                        <?php echo htmlspecialchars($audio['title'] ?? 'Audio'); ?>
                    </div>
                    <?php
                    $audio_src = resolveAudioSource($audio);
                    if ($audio_src !== ''):
                        if (stripos($audio_src, 'soundcloud.com') !== false):
                    ?>
                        <iframe width="100%" height="166" scrolling="no" frameborder="no" allow="autoplay; encrypted-media" style="border-radius:8px;" src="https://w.soundcloud.com/player/?url=<?php echo urlencode($audio_src); ?>&color=%232563eb&auto_play=false&hide_related=true&show_comments=false&show_user=false&show_reposts=false&show_teaser=false&sharing=false&like=false&show_playcount=false&visual=true"></iframe>
                    <?php else:
                        $audio_path = buildAudioPath($audio_src);
                    ?>
                        <audio controls preload="metadata" id="audioPlayer" style="width:100%; border-radius:8px;">
                            <source src="<?php echo htmlspecialchars($audio_path); ?>" type="audio/mpeg">
                        </audio>
                        <div class="speed-controls">
                            <span style="font-size:0.8rem; color:#64748b; font-weight:500; align-self:center;">Speed:</span>
                            <?php foreach ([0.5, 0.75, 1, 1.25, 1.5, 2] as $speed): ?>
                                <button class="speed-btn <?php echo $speed == 1 ? 'active' : ''; ?>"
                                        onclick="setSpeed(<?php echo $speed; ?>, this)"><?php echo $speed; ?>x</button>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                    <?php else: ?>
                        <p style="color:#94a3b8; font-size:0.9rem;"><i class="fas fa-info-circle"></i> No audio file available for this recording.</p>
                    <?php endif; ?>
                    <?php if (!empty($audio['transcript'])): ?>
                        <details class="audio-transcript-panel" style="margin-top:0.75rem; border:1px solid #e2e8f0; border-radius:8px; background:#f8fafc;">
                            <summary style="cursor:pointer; padding:0.5rem 0.75rem; font-weight:600; color:#334155;">
                                <i class="fas fa-file-alt me-1"></i> Audio Transcript
                            </summary>
                            <div style="padding:0 0.75rem 0.75rem; color:#475569; line-height:1.6; font-size:0.92rem;">
                                <?php echo nl2br(htmlspecialchars($audio['transcript'], ENT_QUOTES, 'UTF-8')); ?>
                            </div>
                        </details>
                    <?php endif; ?>
                </div>
            <?php endif; ?>

            <!-- Reading Passage -->
            <?php if ($section === 'reading' && $passage): ?>
                <div class="passage-box">
                    <h6 style="color:#92400e; font-weight:700; margin-bottom:0.5rem;">
                        <?php echo htmlspecialchars($passage['title'] ?? 'Reading Passage'); ?>
                    </h6>
                    <?php echo nl2br(htmlspecialchars($passage['content'] ?? '')); ?>
                </div>
            <?php endif; ?>

            <!-- Question Card -->
            <div class="question-card">
                <?php if ($section === 'writing' || $section === 'speaking'): ?>
                    <!-- Writing/Speaking: show prompt + user's response -->
                    <p style="font-size:1.15rem; font-weight:500; color:#1e293b; line-height:1.6; margin-bottom:1.5rem;">
                        <?php echo nl2br(htmlspecialchars($current['prompt_text'] ?? $current['topic'] ?? '')); ?>
                    </p>
                    <?php if ($section === 'writing' && !empty($current['image_url'])): ?>
                        <div style="margin: 0 0 1.25rem;">
                            <img src="../<?php echo htmlspecialchars(ltrim($current['image_url'], '/')); ?>" alt="Writing Task 1 image" style="max-width:100%; height:auto; border-radius:12px; border:1px solid #e2e8f0;">
                        </div>
                    <?php endif; ?>

                    <?php if ($section === 'speaking' && !empty($current['cue_card_points'])): ?>
                        <?php $cue_points = decodePromptList($current['cue_card_points']); ?>
                        <div style="background:#fef3c7; border:1px solid #fde68a; border-radius:12px; padding:1.25rem; margin-bottom:1rem;">
                            <h6 style="color:#92400e; font-weight:700; margin-bottom:0.5rem;"><i class="fas fa-clipboard-list me-1"></i> Cue Card Points</h6>
                            <ul style="margin:0; padding-left:1.25rem; color:#78350f; line-height:1.8;">
                                <?php foreach ($cue_points as $pt): ?>
                                    <li><?php echo htmlspecialchars($pt, ENT_QUOTES, 'UTF-8'); ?></li>
                                <?php endforeach; ?>
                            </ul>
                        </div>
                    <?php endif; ?>

                    <?php if ($section === 'speaking' && !empty($current['follow_up_questions'])): ?>
                        <?php $follow_up_items = decodePromptList($current['follow_up_questions']); ?>
                        <div style="background:#f0fdf4; border:1px solid #bbf7d0; border-radius:12px; padding:1.25rem; margin-bottom:1rem;">
                            <h6 style="color:#166534; font-weight:700; margin-bottom:0.5rem;"><i class="fas fa-comments me-1"></i> Follow-up Questions</h6>
                            <ul style="margin:0; padding-left:1.25rem; color:#166534; line-height:1.8;">
                                <?php foreach ($follow_up_items as $fq): ?>
                                    <li><?php echo htmlspecialchars($fq, ENT_QUOTES, 'UTF-8'); ?></li>
                                <?php endforeach; ?>
                            </ul>
                        </div>
                    <?php endif; ?>

                    <?php if (!$is_unanswered): ?>
                        <div class="writing-review-box">
                            <h6 style="color:#475569; font-weight:700; margin-bottom:0.75rem;"><i class="fas fa-user me-1"></i> Your Response</h6>
                            <?php echo nl2br(htmlspecialchars($user_answer)); ?>
                            <?php 
                            $word_count = count(array_filter(explode(' ', trim($user_answer)), function($w) { return strlen($w) > 0; }));
                            ?>
                            <div style="text-align:right; color:#94a3b8; font-size:0.8rem; margin-top:0.5rem;">Words: <?php echo $word_count; ?></div>
                        </div>
                    <?php endif; ?>

                    <?php if ($section === 'speaking' && !empty($speaking_audio_path)): ?>
                        <div class="writing-review-box" style="margin-top:0.75rem;">
                            <h6 style="color:#475569; font-weight:700; margin-bottom:0.75rem;"><i class="fas fa-microphone me-1"></i> Recorded Answer</h6>
                            <audio controls preload="metadata" style="width:100%;">
                                <source src="<?php echo htmlspecialchars($speaking_audio_path, ENT_QUOTES, 'UTF-8'); ?>">
                                Your browser does not support audio playback.
                            </audio>
                        </div>
                    <?php endif; ?>

                    <!-- AI Assessment (Writing / Speaking) -->
                    <div class="ai-score-box" id="aiScoreBox">
                        <div class="ai-score-header">
                            <div class="ai-score-title">
                                <i class="fas fa-robot"></i> AI Assessment
                            </div>
                            <span class="ai-band-badge" id="aiBandBadge">
                                <?php echo $ai_band !== null ? 'Band ' . htmlspecialchars(number_format($ai_band, 1), ENT_QUOTES, 'UTF-8') : 'Belum dinilai'; ?>
                            </span>
                        </div>
                        <div class="ai-criteria-grid" id="aiCriteriaGrid">
                            <?php foreach ($ai_criteria as $crit): ?>
                                <div class="ai-criterion" data-key="<?php echo htmlspecialchars($crit['key'], ENT_QUOTES, 'UTF-8'); ?>">
                                    <span class="ai-criterion-label"><?php echo htmlspecialchars($crit['label'], ENT_QUOTES, 'UTF-8'); ?></span>
                                    <span class="ai-criterion-value"><?php echo $crit['value'] !== null ? htmlspecialchars(number_format($crit['value'], 1), ENT_QUOTES, 'UTF-8') : '—'; ?></span>
                                </div>
                            <?php endforeach; ?>
                        </div>
                        <div class="ai-feedback-box" id="aiFeedbackBox">
                            <?php if ($ai_feedback !== ''): ?>
                                <?php echo nl2br(htmlspecialchars($ai_feedback, ENT_QUOTES, 'UTF-8')); ?>
                            <?php else: ?>
                                <span class="ai-feedback-placeholder">Klik "Nilai dengan AI" untuk mendapatkan skor dan umpan balik.</span>
                            <?php endif; ?>
                        </div>
                        <button type="button" class="btn-nav primary ai-score-btn" id="aiScoreBtn" onclick="scoreWithAI()">
                            <i class="fas fa-wand-magic-sparkles"></i> <?php echo ($ai_band !== null || $ai_feedback !== '') ? 'Nilai Ulang dengan AI' : 'Nilai dengan AI'; ?>
                        </button>
                    </div>

                    <?php if (!empty($current['model_answer'])): ?>
                        <div class="model-answer-box">
                            <h6><i class="fas fa-star me-1"></i> Model Answer</h6>
                            <?php echo nl2br(htmlspecialchars($current['model_answer'])); ?>
                        </div>
                    <?php endif; ?>

                    <?php if (!empty($current['key_vocabulary']) || !empty($current['key_phrases'])): ?>
                        <div class="explanation-box" style="margin-top:1rem;">
                            <h6><i class="fas fa-key me-2"></i>Key Vocabulary / Phrases</h6>
                            <p style="margin:0; color:#374151; line-height:1.7;"><?php echo nl2br(htmlspecialchars($current['key_vocabulary'] ?? $current['key_phrases'] ?? '')); ?></p>
                        </div>
                    <?php endif; ?>

                <?php else: ?>
                    <!-- Listening/Reading: MCQ / TFNG / YNNG / completion / short answer review -->
                    <div class="iot-q-group-instruction" style="margin-bottom:0.75rem; color:#475569; font-size:0.95rem;">
                        <?php echo getIeltsQuestionInstruction($current, $section); ?>
                    </div>
                    <div style="font-size:1.15rem; font-weight:500; color:#1e293b; line-height:1.6; margin-bottom:1.5rem;">
                        <?php echo nl2br(htmlspecialchars(html_entity_decode($current['question_text'] ?? '', ENT_QUOTES, 'UTF-8'), ENT_QUOTES, 'UTF-8')); ?>
                    </div>

                    <?php
                    $correct_norm = normalizeIeltsAnswer($correct_answer);
                    $user_norm = normalizeIeltsAnswer($user_answer);
                    $options = getIeltsQuestionOptions($current);
                    $matched_option = false;
                    ?>
                    <?php if (!empty($options)): ?>
                        <?php foreach ($options as $opt):
                            $opt_val = $opt['value'];
                            $opt_norm = normalizeIeltsAnswer($opt_val);
                            $is_opt_correct = ($opt_norm !== '' && $opt_norm === $correct_norm);
                            $is_opt_user = ($user_norm !== '' && $opt_norm === $user_norm);
                            if ($is_opt_user) $matched_option = true;
                            $opt_class = '';
                            $tag = '';
                            if ($is_opt_correct) {
                                $opt_class = 'is-correct';
                                $tag = '<span class="option-tag tag-correct"><i class="fas fa-check me-1"></i>Correct</span>';
                            }
                            if ($is_opt_user && !$is_correct) {
                                $opt_class = 'is-wrong';
                                $tag = '<span class="option-tag tag-your"><i class="fas fa-times me-1"></i>Your Answer</span>';
                            }
                            if ($is_opt_user && $is_correct) {
                                $tag = '<span class="option-tag tag-correct"><i class="fas fa-check me-1"></i>Your Answer</span>';
                            }
                        ?>
                            <div class="option-item <?php echo $opt_class; ?>">
                                <div class="option-marker"><?php echo htmlspecialchars($opt['marker'], ENT_QUOTES, 'UTF-8'); ?></div>
                                <div style="flex:1"><?php echo htmlspecialchars($opt['label'], ENT_QUOTES, 'UTF-8'); ?></div>
                                <?php echo $tag; ?>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>

                    <?php if (empty($options) || !$matched_option): ?>
                        <div style="background:#f8fafc; border:1px solid #e2e8f0; border-radius:12px; padding:1rem 1.25rem; margin-bottom:1rem;">
                            <div style="margin-bottom:0.35rem;"><strong>Your answer:</strong> <?php echo $user_answer !== '' ? htmlspecialchars($user_answer, ENT_QUOTES, 'UTF-8') : '<em>Not answered</em>'; ?></div>
                            <div><strong>Correct answer:</strong> <?php echo htmlspecialchars($correct_answer, ENT_QUOTES, 'UTF-8'); ?></div>
                        </div>
                    <?php endif; ?>
                <?php endif; ?>

                <!-- Explanation -->
                <?php if (!empty($current['explanation'])): ?>
                    <div class="explanation-box">
                        <h6><i class="fas fa-lightbulb me-2"></i>Explanation</h6>
                        <p style="margin:0; color:#374151; line-height:1.7;"><?php echo nl2br(htmlspecialchars($current['explanation'])); ?></p>
                    </div>
                <?php elseif (!$is_free_text): ?>
                    <div class="explanation-box" id="explanationBox" style="display:none;">
                        <h6><i class="fas fa-lightbulb me-2"></i>Explanation</h6>
                        <p id="explanationText" style="margin:0; color:#374151; line-height:1.7;"></p>
                    </div>
                    <button onclick="generateExplanation()" id="genExplBtn"
                            class="btn-nav" style="margin-top:1rem; width:100%; justify-content:center;">
                        <i class="fas fa-robot"></i> Generate AI Explanation
                    </button>
                <?php endif; ?>
            </div>

            <!-- Navigation -->
            <div class="nav-buttons">
                <?php if ($question_num > 1): ?>
                    <a href="review.php?session=<?php echo urlencode($test_session); ?>&section=<?php echo $section; ?>&q=<?php echo $question_num - 1; ?>"
                       class="btn-nav"><i class="fas fa-chevron-left"></i> Previous</a>
                <?php else: ?>
                    <span></span>
                <?php endif; ?>

                <?php if ($question_num < $total_questions): ?>
                    <a href="review.php?session=<?php echo urlencode($test_session); ?>&section=<?php echo $section; ?>&q=<?php echo $question_num + 1; ?>"
                       class="btn-nav primary">Next <i class="fas fa-chevron-right"></i></a>
                <?php else: ?>
                    <a href="result.php?session=<?php echo urlencode($test_session); ?>" class="btn-nav primary">
                        <i class="fas fa-flag-checkered"></i> Back to Results
                    </a>
                <?php endif; ?>
            </div>
        </div>
    </main>

    <script>
        function setSpeed(speed, btn) {
            const player = document.getElementById('audioPlayer');
            if (player) player.playbackRate = speed;
            document.querySelectorAll('.speed-btn').forEach(b => b.classList.remove('active'));
            btn.classList.add('active');
        }

        const AI_SCORE_CONFIG = {
            section: <?php echo json_encode($section); ?>,
            testSession: <?php echo json_encode($test_session); ?>,
            promptId: <?php echo (int)($current['id'] ?? 0); ?>,
            csrfToken: <?php echo json_encode($review_csrf_token); ?>,
            criteria: <?php echo json_encode($ai_criteria, JSON_UNESCAPED_UNICODE); ?>
        };

        function scoreWithAI() {
            const btn = document.getElementById('aiScoreBtn');
            const feedbackBox = document.getElementById('aiFeedbackBox');
            const bandBadge = document.getElementById('aiBandBadge');
            if (!btn || !feedbackBox) return;

            if (!AI_SCORE_CONFIG.promptId) {
                feedbackBox.textContent = 'Prompt tidak valid.';
                feedbackBox.classList.add('is-error');
                return;
            }

            btn.disabled = true;
            btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Menilai...';
            feedbackBox.classList.remove('is-error');
            feedbackBox.innerHTML = '<span class="ai-feedback-placeholder"><i class="fas fa-spinner fa-spin"></i> AI sedang menilai respons Anda...</span>';

            fetch('ajax_ai_score.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-Token': AI_SCORE_CONFIG.csrfToken || ''
                },
                body: JSON.stringify({
                    section: AI_SCORE_CONFIG.section,
                    test_session: AI_SCORE_CONFIG.testSession,
                    prompt_id: AI_SCORE_CONFIG.promptId,
                    csrf_token: AI_SCORE_CONFIG.csrfToken || ''
                })
            })
            .then(r => r.json())
            .then(data => {
                if (data && data.success) {
                    const scores = data.scores || {};
                    const grid = document.getElementById('aiCriteriaGrid');
                    if (grid) {
                        grid.querySelectorAll('.ai-criterion').forEach(el => {
                            const key = el.getAttribute('data-key');
                            const valEl = el.querySelector('.ai-criterion-value');
                            if (valEl && key && Object.prototype.hasOwnProperty.call(scores, key)) {
                                const num = Number(scores[key]);
                                valEl.textContent = isNaN(num) ? '—' : num.toFixed(1);
                            }
                        });
                    }
                    if (bandBadge) {
                        const bandNum = Number(data.band);
                        bandBadge.textContent = isNaN(bandNum) ? 'Belum dinilai' : ('Band ' + bandNum.toFixed(1));
                    }
                    const feedback = (data.feedback || '').trim();
                    feedbackBox.textContent = feedback || 'Penilaian selesai tanpa umpan balik tertulis.';
                    btn.disabled = false;
                    btn.innerHTML = '<i class="fas fa-wand-magic-sparkles"></i> Nilai Ulang dengan AI';
                } else {
                    feedbackBox.textContent = (data && data.error) ? data.error : 'Gagal menilai dengan AI.';
                    feedbackBox.classList.add('is-error');
                    btn.disabled = false;
                    btn.innerHTML = '<i class="fas fa-wand-magic-sparkles"></i> Nilai dengan AI';
                }
            })
            .catch(() => {
                feedbackBox.textContent = 'Terjadi kesalahan jaringan. Coba lagi.';
                feedbackBox.classList.add('is-error');
                btn.disabled = false;
                btn.innerHTML = '<i class="fas fa-wand-magic-sparkles"></i> Nilai dengan AI';
            });
        }

        function generateExplanation() {
            const btn = document.getElementById('genExplBtn');
            btn.disabled = true;
            btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Generating...';

            fetch('ajax_generate_explanation.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: 'question_id=<?php echo $current['id'] ?? $current['question_id'] ?? 0; ?>&section=<?php echo $section; ?>'
            })
            .then(r => r.json())
            .then(data => {
                if (data.success && data.explanation) {
                    document.getElementById('explanationText').textContent = data.explanation;
                    document.getElementById('explanationBox').style.display = 'block';
                    btn.style.display = 'none';
                } else {
                    btn.innerHTML = '<i class="fas fa-exclamation-triangle"></i> ' + (data.error || 'Failed to generate');
                    btn.disabled = false;
                }
            })
            .catch(() => {
                btn.innerHTML = '<i class="fas fa-exclamation-triangle"></i> Error, try again';
                btn.disabled = false;
            });
        }
    </script>
</body>
</html>
