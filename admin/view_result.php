<?php
// Debugging: Enable error reporting (move to top)
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

session_start();
require_once '../includes/config.php';
require_once '../includes/settings.php';

// Get website settings
$website_title = getWebsiteTitle();

// Check if user is logged in and is admin
if (!isset($_SESSION['user_id']) || !isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
    header("Location: login.php");
    exit();
}

$result_id = isset($_GET['id']) ? (int) $_GET['id'] : 0;

if (!$result_id) {
    header("Location: test_results.php");
    exit();
}

// Get test result details
$result_query = $conn->prepare("
    SELECT tr.*, u.full_name, u.username 
    FROM test_results tr 
    JOIN users u ON tr.id_user = u.id_user 
    WHERE tr.id = ?
");
$result_query->bind_param("i", $result_id);
$result_query->execute();
$result = $result_query->get_result()->fetch_assoc();

if (!$result) {
    header("Location: test_results.php");
    exit();
}

// Check if syllabus exists (with auto-create table)
try {
    $syllabus_check = $conn->prepare("SELECT id FROM user_syllabus WHERE test_session = ?");
    $syllabus_check->bind_param("s", $result['test_session']);
    $syllabus_check->execute();
    $syllabus_exists = $syllabus_check->get_result()->fetch_assoc();
} catch (Exception $e) {
    // Check for "Table doesn't exist" error (1146)
    if ($conn->errno == 1146 || strpos($e->getMessage(), "doesn't exist") !== false) {
        // Auto-create table
        $conn->query("
            CREATE TABLE IF NOT EXISTS user_syllabus (
                id INT AUTO_INCREMENT PRIMARY KEY,
                user_id INT NULL,
                id_user INT NULL,
                test_session VARCHAR(100) NOT NULL,
                syllabus_content LONGTEXT,
                syllabus_data LONGTEXT,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                KEY idx_user_session (user_id, test_session),
                KEY idx_id_user_session (id_user, test_session)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
        ");

        // Retry query
        $syllabus_check = $conn->prepare("SELECT id FROM user_syllabus WHERE test_session = ?");
        $syllabus_check->bind_param("s", $result['test_session']);
        $syllabus_check->execute();
        $syllabus_exists = $syllabus_check->get_result()->fetch_assoc();
    } else {
        throw $e;
    }
}

// Debugging: Enable error reporting
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

function safeQuery($conn, $sql)
{
    $result = $conn->query($sql);
    if (!$result) {
        die("SQL Error: " . $conn->error . "<br>Query: " . $sql);
    }
    return $result;
}

// Resolve IELTS bands (with legacy fallback)
function viewResolveBand($row, $bandKey, $scoreKey = null, $isOverall = false)
{
    if (isset($row[$bandKey]) && $row[$bandKey] !== null && $row[$bandKey] !== '' && is_numeric($row[$bandKey])) {
        return (float)$row[$bandKey];
    }
    if ($scoreKey && isset($row[$scoreKey]) && is_numeric($row[$scoreKey])) {
        $v = (float)$row[$scoreKey];
        if ($v <= 9) {
            return $v;
        }
        if ($isOverall) {
            return $v > 90 ? round($v / 100, 1) : round($v / 10, 1);
        }
        return $v <= 68 ? round($v / 10, 1) : round($v / 100, 1);
    }
    return 0.0;
}

function viewBandLevel($band)
{
    if ($band >= 8.0)
        return ['Excellent', 'success'];
    if ($band >= 7.0)
        return ['Good', 'primary'];
    if ($band >= 6.0)
        return ['Fair', 'warning'];
    if ($band >= 5.0)
        return ['Limited', 'info'];
    return ['Weak', 'danger'];
}

function viewFetchRows($conn, $sql)
{
    try {
        $res = $conn->query($sql);
        if (!$res) {
            return [];
        }
        $rows = [];
        while ($row = $res->fetch_assoc()) {
            $rows[] = $row;
        }
        return $rows;
    } catch (Throwable $e) {
        return [];
    }
}

function viewCountCorrect($rows)
{
    $correct = 0;
    foreach ($rows as $row) {
        $userAnswer = trim((string)($row['jawaban'] ?? ''));
        $correctAnswer = trim((string)($row['jawaban_benar'] ?? ''));
        if ($userAnswer !== '' && strtoupper($userAnswer) === strtoupper($correctAnswer)) {
            $correct++;
        }
    }
    return $correct;
}

$overall_band = viewResolveBand($result, 'overall_band', 'total_score', true);
$listening_band = viewResolveBand($result, 'listening_band', 'listening_score');
$reading_band = viewResolveBand($result, 'reading_band', 'reading_score');
$writing_band = viewResolveBand($result, 'writing_band', 'writing_score');
$speaking_band = viewResolveBand($result, 'speaking_band', 'speaking_score');

$session_esc = $conn->real_escape_string($result['test_session']);

// Get detailed answers for each IELTS section using the IELTS tables
$listening_rows = viewFetchRows($conn, "
    SELECT tq.question_order, ju.jawaban, ju.answered_at,
           q.question_text AS pertanyaan, q.option_a AS opsi_a, q.option_b AS opsi_b,
           q.option_c AS opsi_c, q.option_d AS opsi_d, q.correct_answer AS jawaban_benar,
           q.id AS id_soal, COALESCE(a.title, 'Unknown Audio') AS audio_title
    FROM test_questions tq
    JOIN ielts_listening_questions q ON tq.question_id = q.id
    LEFT JOIN ielts_audio a ON q.audio_id = a.id
    LEFT JOIN jawaban_user ju ON ju.id_soal = tq.question_id
        AND ju.test_session COLLATE utf8mb4_unicode_ci = tq.test_session COLLATE utf8mb4_unicode_ci
        AND ju.section COLLATE utf8mb4_unicode_ci = tq.section COLLATE utf8mb4_unicode_ci
    WHERE tq.test_session = '{$session_esc}' AND tq.section = 'listening'
    ORDER BY tq.question_order ASC
");

$reading_rows = viewFetchRows($conn, "
    SELECT tq.question_order, ju.jawaban, ju.answered_at,
           q.question_text AS pertanyaan, q.option_a AS opsi_a, q.option_b AS opsi_b,
           q.option_c AS opsi_c, q.option_d AS opsi_d, q.correct_answer AS jawaban_benar,
           q.id AS id_soal, COALESCE(p.title, 'Unknown Passage') AS passage_title
    FROM test_questions tq
    JOIN ielts_reading_questions q ON tq.question_id = q.id
    LEFT JOIN ielts_passages p ON q.passage_id = p.id
    LEFT JOIN jawaban_user ju ON ju.id_soal = tq.question_id
        AND ju.test_session COLLATE utf8mb4_unicode_ci = tq.test_session COLLATE utf8mb4_unicode_ci
        AND ju.section COLLATE utf8mb4_unicode_ci = tq.section COLLATE utf8mb4_unicode_ci
    WHERE tq.test_session = '{$session_esc}' AND tq.section = 'reading'
    ORDER BY tq.question_order ASC
");

$listening_correct_count = viewCountCorrect($listening_rows);
$reading_correct_count = viewCountCorrect($reading_rows);
$listening_total_count = count($listening_rows);
$reading_total_count = count($reading_rows);

$level = viewBandLevel($overall_band);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Result Details - <?php echo htmlspecialchars($website_title); ?></title>
    <?php echo getFaviconHTML(); ?>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="../includes/tg-theme.css" rel="stylesheet">
    <?php include __DIR__ . "/../includes/theme_loader.php"; ?>
    <style>
        body {
            background-color: #f1f5f9;
            font-family: 'Inter', sans-serif;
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

        /* Content Card */
        .content-card {
            background: white;
            border-radius: 16px;
            border: 1px solid #e2e8f0;
            padding: 2rem;
            margin-bottom: 1.5rem;
            box-shadow: 0 1px 3px rgba(0,0,0,0.05);
        }

        .section-title {
            font-size: 1rem;
            font-weight: 700;
            color: #1e293b;
            margin-bottom: 1.5rem;
            padding-bottom: 1rem;
            border-bottom: 1px solid #e2e8f0;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }

        /* Score Hero Card */
        .score-hero {
            background: linear-gradient(135deg, #0f172a 0%, #1e293b 100%);
            color: white;
            border-radius: 16px;
            padding: 2rem;
            text-align: center;
            border: 1px solid #334155;
            height: 100%;
            display: flex;
            flex-direction: column;
            justify-content: center;
        }
        .score-hero .score-number {
            font-size: 3.5rem;
            font-weight: 800;
            line-height: 1;
            margin-bottom: 0.25rem;
        }
        .score-hero .score-label {
            font-size: 0.85rem;
            color: #94a3b8;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.05em;
        }
        .score-hero .score-range {
            font-size: 0.75rem;
            color: #64748b;
            margin-top: 0.25rem;
        }
        .score-hero .btn-action {
            background: rgba(255,255,255,0.1);
            color: #e2e8f0;
            border: 1px solid rgba(255,255,255,0.15);
            border-radius: 999px;
            padding: 0.4rem 1rem;
            font-size: 0.78rem;
            font-weight: 600;
            transition: all 0.2s;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 0.4rem;
        }
        .score-hero .btn-action:hover {
            background: rgba(255,255,255,0.2);
            color: white;
        }

        /* Student Info */
        .info-row {
            display: flex;
            align-items: center;
            padding: 0.6rem 0;
            border-bottom: 1px solid #f1f5f9;
        }
        .info-row:last-child { border-bottom: none; }
        .info-row .info-label {
            font-size: 0.78rem;
            font-weight: 600;
            color: #94a3b8;
            text-transform: uppercase;
            letter-spacing: 0.04em;
            min-width: 110px;
        }
        .info-row .info-value {
            font-size: 0.88rem;
            color: #1e293b;
            font-weight: 500;
        }

        /* Section Score Cards */
        .section-score-card {
            background: white;
            border-radius: 14px;
            border: 1px solid #e2e8f0;
            padding: 1.25rem;
            box-shadow: 0 1px 3px rgba(0,0,0,0.05);
            transition: all 0.2s;
        }
        .section-score-card:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(0,0,0,0.08);
        }
        .section-score-card .section-icon {
            width: 40px;
            height: 40px;
            border-radius: 10px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 1rem;
            margin-bottom: 0.75rem;
        }
        .section-score-card .section-name {
            font-size: 0.82rem;
            font-weight: 700;
            color: #475569;
            text-transform: uppercase;
            letter-spacing: 0.04em;
        }
        .section-score-card .score-val {
            font-size: 1.5rem;
            font-weight: 800;
            color: #0f172a;
        }
        .section-score-card .correct-val {
            font-size: 0.78rem;
            color: #94a3b8;
            font-weight: 500;
        }
        .progress-thin {
            height: 6px;
            border-radius: 999px;
            background: #f1f5f9;
            overflow: hidden;
            margin-top: 0.75rem;
        }
        .progress-thin .bar {
            height: 100%;
            border-radius: 999px;
            transition: width 0.6s ease;
        }

        /* Answer Tables */
        .table-custom {
            width: 100%;
            border-collapse: separate;
            border-spacing: 0;
        }
        .table-custom th {
            background: #f8fafc;
            color: #64748b;
            font-weight: 600;
            font-size: 0.7rem;
            text-transform: uppercase;
            letter-spacing: 0.05em;
            padding: 0.75rem 0.85rem;
            border-bottom: 1px solid #e2e8f0;
            white-space: nowrap;
        }
        .table-custom td {
            padding: 0.65rem 0.85rem;
            border-bottom: 1px solid #f1f5f9;
            vertical-align: middle;
            color: #334155;
            font-size: 0.82rem;
        }
        .table-custom tr:last-child td { border-bottom: none; }

        .row-correct {
            background: #f0fdf4 !important;
            border-left: 3px solid #22c55e;
        }
        .row-incorrect {
            background: #fef2f2 !important;
            border-left: 3px solid #ef4444;
        }
        .row-unanswered {
            background: #fefce8 !important;
            border-left: 3px solid #eab308;
        }

        .result-icon {
            width: 24px;
            height: 24px;
            border-radius: 6px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 0.7rem;
        }
        .result-icon.correct { background: #dcfce7; color: #16a34a; }
        .result-icon.incorrect { background: #fee2e2; color: #dc2626; }
        .result-icon.unanswered { background: #fef3c7; color: #d97706; }

        .part-badge {
            font-size: 0.7rem;
            font-weight: 700;
            padding: 0.2rem 0.55rem;
            border-radius: 6px;
            background: #0f172a;
            color: #e2e8f0;
        }

        /* Section tabs for answers */
        .answer-section-header {
            display: flex;
            align-items: center;
            gap: 0.5rem;
            padding: 1rem 1.25rem;
            border-bottom: 1px solid #e2e8f0;
            font-weight: 700;
            font-size: 0.9rem;
            color: #1e293b;
        }
        .answer-section-header i { color: #64748b; }
    </style>
</head>
<body>
    <div class="container-fluid p-0">
        <div class="row g-0">
            <!-- Sidebar -->
            <?php include 'sidebar.php'; ?>

            <!-- Main Content -->
            <div class="col-md-10 offset-md-2 main-content">

                <!-- Header -->
                <div class="d-flex justify-content-between align-items-center mb-4">
                    <div>
                        <h1 class="fw-bold mb-1" style="color: #0f172a; font-size: 1.6rem;">Test Result Details</h1>
                        <p class="text-muted mb-0" style="font-size: 0.9rem;">
                            <span class="fw-semibold text-dark"><?php echo htmlspecialchars($result['full_name']); ?></span> — <?php echo date('M j, Y', strtotime($result['completed_at'])); ?>
                        </p>
                    </div>
                    <a href="test_results.php" class="btn btn-outline-secondary rounded-pill px-3">
                        <i class="fas fa-arrow-left me-2"></i>Back to Results
                    </a>
                </div>

                <!-- Student Info + Score Hero -->
                <div class="row g-3 mb-4">
                    <div class="col-lg-8">
                        <div class="content-card h-100 mb-0">
                            <div class="section-title">
                                <i class="fas fa-user text-primary"></i>
                                Student Information
                            </div>
                            <div class="row">
                                <div class="col-md-6">
                                    <div class="info-row">
                                        <span class="info-label">Name</span>
                                        <span class="info-value"><?php echo htmlspecialchars($result['full_name']); ?></span>
                                    </div>
                                    <div class="info-row">
                                        <span class="info-label">Username</span>
                                        <span class="info-value">@<?php echo htmlspecialchars($result['username']); ?></span>
                                    </div>
                                    <div class="info-row">
                                        <span class="info-label">Test Date</span>
                                        <span class="info-value"><?php echo date('F j, Y g:i A', strtotime($result['completed_at'])); ?></span>
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <div class="info-row">
                                        <span class="info-label">Session ID</span>
                                        <span class="info-value">
                                            <code style="font-size: 0.78rem; background: #f1f5f9; padding: 0.2rem 0.5rem; border-radius: 4px; color: #475569;"><?php echo $result['test_session']; ?></code>
                                        </span>
                                    </div>
                                    <div class="info-row">
                                        <span class="info-label">Duration</span>
                                        <span class="info-value"><?php echo gmdate('H:i:s', (int)($result['duration_seconds'] ?? 0)); ?></span>
                                    </div>
                                    <div class="info-row">
                                        <span class="info-label">Level</span>
                                        <span class="info-value">
                                            <span class="badge bg-<?php echo $level[1]; ?> bg-opacity-10 text-<?php echo $level[1]; ?>" style="font-size: 0.75rem; font-weight: 700; padding: 0.25rem 0.7rem; border-radius: 6px;"><?php echo $level[0]; ?></span>
                                        </span>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="col-lg-4">
                        <div class="score-hero">
                            <div class="score-number"><?php echo number_format($overall_band, 1); ?></div>
                            <div class="score-label">Overall Band</div>
                            <div class="score-range">IELTS Band Scale: 0.0 – 9.0</div>
                            <div class="mt-3 d-flex flex-column gap-2">
                                <a href="../user/export_pdf.php?session=<?php echo $result['test_session']; ?>"
                                    target="_blank" class="btn-action">
                                    <i class="fas fa-print"></i>Print Certificate
                                </a>
                                <a href="download_detailed_analysis.php?session=<?php echo $result['test_session']; ?>"
                                    target="_blank" class="btn-action">
                                    <i class="fas fa-file-download"></i>Download Analysis
                                </a>
                                <?php if ($syllabus_exists): ?>
                                    <a href="view_syllabus.php?id=<?php echo $syllabus_exists['id']; ?>"
                                        class="btn-action">
                                        <i class="fas fa-book-reader"></i>View Study Plan
                                    </a>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Section Scores -->
                <div class="row g-3 mb-4">
                    <div class="col-md-6 col-lg-3">
                        <div class="section-score-card">
                            <div class="section-icon" style="background: #dbeafe; color: #2563eb;">
                                <i class="fas fa-headphones"></i>
                            </div>
                            <div class="section-name">Listening</div>
                            <div class="d-flex justify-content-between align-items-end mt-1">
                                <span class="score-val"><?php echo number_format($listening_band, 1); ?></span>
                                <span class="correct-val"><?php echo $listening_correct_count; ?>/<?php echo $listening_total_count; ?> correct</span>
                            </div>
                            <div class="progress-thin">
                                <div class="bar" style="width: <?php echo round(min(1, max(0, $listening_band / 9)) * 100); ?>%; background: #3b82f6;"></div>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-6 col-lg-3">
                        <div class="section-score-card">
                            <div class="section-icon" style="background: #fef3c7; color: #d97706;">
                                <i class="fas fa-book-open"></i>
                            </div>
                            <div class="section-name">Reading</div>
                            <div class="d-flex justify-content-between align-items-end mt-1">
                                <span class="score-val"><?php echo number_format($reading_band, 1); ?></span>
                                <span class="correct-val"><?php echo $reading_correct_count; ?>/<?php echo $reading_total_count; ?> correct</span>
                            </div>
                            <div class="progress-thin">
                                <div class="bar" style="width: <?php echo round(min(1, max(0, $reading_band / 9)) * 100); ?>%; background: #f59e0b;"></div>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-6 col-lg-3">
                        <div class="section-score-card">
                            <div class="section-icon" style="background: #ede9fe; color: #7c3aed;">
                                <i class="fas fa-pen-nib"></i>
                            </div>
                            <div class="section-name">Writing</div>
                            <div class="d-flex justify-content-between align-items-end mt-1">
                                <span class="score-val"><?php echo number_format($writing_band, 1); ?></span>
                                <span class="correct-val">Band score</span>
                            </div>
                            <div class="progress-thin">
                                <div class="bar" style="width: <?php echo round(min(1, max(0, $writing_band / 9)) * 100); ?>%; background: #8b5cf6;"></div>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-6 col-lg-3">
                        <div class="section-score-card">
                            <div class="section-icon" style="background: #dcfce7; color: #16a34a;">
                                <i class="fas fa-microphone"></i>
                            </div>
                            <div class="section-name">Speaking</div>
                            <div class="d-flex justify-content-between align-items-end mt-1">
                                <span class="score-val"><?php echo number_format($speaking_band, 1); ?></span>
                                <span class="correct-val">Band score</span>
                            </div>
                            <div class="progress-thin">
                                <div class="bar" style="width: <?php echo round(min(1, max(0, $speaking_band / 9)) * 100); ?>%; background: #22c55e;"></div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Detailed Answers -->

                <!-- Listening Answers -->
                <div class="content-card p-0 overflow-hidden">
                    <div class="answer-section-header">
                        <i class="fas fa-headphones"></i>
                        Listening Comprehension
                        <span class="ms-auto text-muted" style="font-size: 0.78rem; font-weight: 500;"><?php echo count($listening_rows); ?> questions</span>
                    </div>
                    <div class="table-responsive">
                        <table class="table-custom">
                            <thead>
                                <tr>
                                    <th style="width: 45px;">Q#</th>
                                    <th>Audio</th>
                                    <th>Question</th>
                                    <th style="width: 80px;">Answer</th>
                                    <th style="width: 80px;">Correct</th>
                                    <th style="width: 55px;">Result</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php
                                $i = 1;
                                foreach ($listening_rows as $answer):
                                    $is_answered = !empty($answer['jawaban']);
                                    $is_correct = $is_answered && strtoupper(trim((string)$answer['jawaban'])) === strtoupper(trim((string)($answer['jawaban_benar'] ?? '')));
                                    $row_class = $is_answered ? ($is_correct ? 'row-correct' : 'row-incorrect') : 'row-unanswered';
                                    ?>
                                    <tr class="<?php echo $row_class; ?>">
                                        <td class="fw-bold text-muted"><?php echo $i++; ?></td>
                                        <td><span class="text-muted" style="font-size: 0.78rem;"><?php echo htmlspecialchars($answer['audio_title'] ?? ''); ?></span></td>
                                        <td style="font-size: 0.8rem;"><?php echo htmlspecialchars($answer['pertanyaan'] ?? ''); ?></td>
                                        <td>
                                            <?php if ($is_answered): ?>
                                                <strong><?php echo htmlspecialchars($answer['jawaban']); ?></strong>
                                            <?php else: ?>
                                                <span class="text-muted" style="font-size: 0.75rem;">—</span>
                                            <?php endif; ?>
                                        </td>
                                        <td><strong class="text-success"><?php echo htmlspecialchars($answer['jawaban_benar'] ?? ''); ?></strong></td>
                                        <td>
                                            <?php if (!$is_answered): ?>
                                                <span class="result-icon unanswered"><i class="fas fa-minus"></i></span>
                                            <?php elseif ($is_correct): ?>
                                                <span class="result-icon correct"><i class="fas fa-check"></i></span>
                                            <?php else: ?>
                                                <span class="result-icon incorrect"><i class="fas fa-times"></i></span>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>

                <!-- Reading Answers -->
                <div class="content-card p-0 overflow-hidden">
                    <div class="answer-section-header">
                        <i class="fas fa-book-open"></i>
                        Reading Comprehension
                        <span class="ms-auto text-muted" style="font-size: 0.78rem; font-weight: 500;"><?php echo count($reading_rows); ?> questions</span>
                    </div>
                    <div class="table-responsive">
                        <table class="table-custom">
                            <thead>
                                <tr>
                                    <th style="width: 45px;">Q#</th>
                                    <th>Passage</th>
                                    <th>Question</th>
                                    <th style="width: 80px;">Answer</th>
                                    <th style="width: 80px;">Correct</th>
                                    <th style="width: 55px;">Result</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php
                                $i = 1;
                                foreach ($reading_rows as $answer):
                                    $is_answered = !empty($answer['jawaban']);
                                    $is_correct = $is_answered && strtoupper(trim((string)$answer['jawaban'])) === strtoupper(trim((string)($answer['jawaban_benar'] ?? '')));
                                    $row_class = $is_answered ? ($is_correct ? 'row-correct' : 'row-incorrect') : 'row-unanswered';
                                    ?>
                                    <tr class="<?php echo $row_class; ?>">
                                        <td class="fw-bold text-muted"><?php echo $i++; ?></td>
                                        <td><span class="text-muted" style="font-size: 0.78rem;"><?php echo htmlspecialchars($answer['passage_title'] ?? ''); ?></span></td>
                                        <td style="font-size: 0.8rem;"><?php echo htmlspecialchars($answer['pertanyaan'] ?? ''); ?></td>
                                        <td>
                                            <?php if ($is_answered): ?>
                                                <strong><?php echo htmlspecialchars($answer['jawaban']); ?></strong>
                                            <?php else: ?>
                                                <span class="text-muted" style="font-size: 0.75rem;">—</span>
                                            <?php endif; ?>
                                        </td>
                                        <td><strong class="text-success"><?php echo htmlspecialchars($answer['jawaban_benar'] ?? ''); ?></strong></td>
                                        <td>
                                            <?php if (!$is_answered): ?>
                                                <span class="result-icon unanswered"><i class="fas fa-minus"></i></span>
                                            <?php elseif ($is_correct): ?>
                                                <span class="result-icon correct"><i class="fas fa-check"></i></span>
                                            <?php else: ?>
                                                <span class="result-icon incorrect"><i class="fas fa-times"></i></span>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>

            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>