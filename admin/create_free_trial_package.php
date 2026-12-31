<?php
/**
 * Create (or update) the free trial package "free-trial" (price 0)
 * and assign a small sampler across all 4 sections from the active IELTS bank.
 * Admin only, idempotent, preview + confirm.
 */
session_start();
require_once '../includes/config.php';
require_once '../includes/settings.php';
require_once '../includes/security.php';
require_once 'includes/admin_config.php';

if (!isset($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'admin') {
    header("Location: login.php");
    exit();
}

header('Content-Type: text/html; charset=utf-8');
echo "<pre style='font-size:12px; line-height:1.4;'>";

$PKG_ID = 'free-trial';
$PKG_NAME = 'Free Trial';
$PKG_DESC = 'Coba format IELTS secara gratis: 1 audio Listening, 1 passage Reading, Writing Task 1 & 2, dan Speaking Part 1-3.';

$exists = false;
$stmt = $conn->prepare("SELECT id FROM test_packages WHERE id = ? LIMIT 1");
$stmt->bind_param("s", $PKG_ID);
$stmt->execute();
$exists = $stmt->get_result()->num_rows > 0;
$stmt->close();

// ---------- Resolve sampler ----------
$listQ = [];
$aidRes = $conn->query("SELECT id, title, part_number FROM ielts_audio WHERE status = 'active' ORDER BY part_number, id LIMIT 1");
if ($aidRes && $aid = $aidRes->fetch_assoc()) {
    $aidId = (int)$aid['id'];
    $qRes = $conn->query("SELECT id FROM ielts_listening_questions WHERE audio_id = $aidId AND status = 'active' ORDER BY question_number, id");
    if ($qRes) while ($q = $qRes->fetch_assoc()) $listQ[] = (int)$q['id'];
    $aidTitle = $aid['title'];
}

$readQ = [];
$pidRes = $conn->query("SELECT id, title FROM ielts_passages WHERE status = 'active' ORDER BY id LIMIT 1");
if ($pidRes && $p = $pidRes->fetch_assoc()) {
    $pid = (int)$p['id'];
    $qRes = $conn->query("SELECT id FROM ielts_reading_questions WHERE passage_id = $pid AND status = 'active' ORDER BY question_number, id");
    if ($qRes) while ($q = $qRes->fetch_assoc()) $readQ[] = (int)$q['id'];
    $passTitle = $p['title'];
}

$writeQ = [];
foreach ([1, 2] as $task) {
    $r = $conn->query("SELECT id FROM ielts_writing_prompts WHERE status = 'active' AND task_number = $task ORDER BY id LIMIT 1");
    if ($r && $row = $r->fetch_assoc()) $writeQ[] = (int)$row['id'];
}

$speakQ = [];
foreach ([1, 2, 3] as $part) {
    $r = $conn->query("SELECT id FROM ielts_speaking_prompts WHERE status = 'active' AND part_number = $part ORDER BY id LIMIT 1");
    if ($r && $row = $r->fetch_assoc()) $speakQ[] = (int)$row['id'];
}

echo "=== PREVIEW ===\n";
echo "Package '$PKG_ID' sudah ada: " . ($exists ? 'YA (akan di-update)' : 'TIDAK (akan dibuat)') . "\n";
echo "Sampler Listening: " . count($listQ) . " soal" . (isset($aidTitle) ? " (audio: $aidTitle)" : '') . " -> " . implode(',', $listQ) . "\n";
echo "Sampler Reading: " . count($readQ) . " soal" . (isset($passTitle) ? " (passage: $passTitle)" : '') . " -> " . implode(',', $readQ) . "\n";
echo "Sampler Writing: " . implode(',', $writeQ) . "\n";
echo "Sampler Speaking: " . implode(',', $speakQ) . "\n";

$done = false;
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['confirm'])) {
    if (!csrf_verify()) {
        echo "\nERROR: invalid CSRF token.\n";
    } else {
        $conn->begin_transaction();
        try {
            $tags = 'free,trial,listening,reading,writing,speaking';
            if ($exists) {
                $stmt = $conn->prepare("UPDATE test_packages SET name = ?, description = ?, difficulty = 'standard', tags = ?, price = 0, priority = 100, status = 'active', max_retakes = 1, expiry_days = 0 WHERE id = ?");
                $stmt->bind_param("ssss", $PKG_NAME, $PKG_DESC, $tags, $PKG_ID);
                $stmt->execute();
                $stmt->close();
            } else {
                $difficulty = 'standard';
                $tags = 'free,trial,listening,reading,writing,speaking';
                $price = 0;
                $priority = 100;
                $status = 'active';
                $max_retakes = 1;
                $expiry_days = 0;
                $stmt = $conn->prepare("INSERT INTO test_packages (id, name, description, difficulty, tags, price, priority, status, max_retakes, expiry_days) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
                $stmt->bind_param("sssssiisii", $PKG_ID, $PKG_NAME, $PKG_DESC, $difficulty, $tags, $price, $priority, $status, $max_retakes, $expiry_days);
                $stmt->execute();
                $stmt->close();
            }

            $del = $conn->prepare("DELETE FROM test_package_questions WHERE package_id = ?");
            $del->bind_param("s", $PKG_ID);
            $del->execute();
            $del->close();

            $ins = $conn->prepare("INSERT INTO test_package_questions (package_id, section, question_id, sequence_num) VALUES (?, ?, ?, ?)");
            $add = function ($section, $ids) use ($conn, $ins, $PKG_ID) {
                $seq = 1;
                foreach ($ids as $qid) {
                    $ins->bind_param("ssii", $PKG_ID, $section, $qid, $seq);
                    $ins->execute();
                    $seq++;
                }
            };
            $add('listening', $listQ);
            $add('reading', $readQ);
            $add('writing', $writeQ);
            $add('speaking', $speakQ);
            $ins->close();

            $conn->commit();
            $done = true;
            echo "\n=== DONE ===\n";
            echo "Package '$PKG_ID' (Rp 0, max_retakes=1, status=active) siap.\n";
            echo "Sampler: L=" . count($listQ) . ", R=" . count($readQ) . ", W=" . count($writeQ) . ", S=" . count($speakQ) . "\n";
        } catch (Throwable $e) {
            $conn->rollback();
            echo "\nERROR: " . $e->getMessage() . "\n";
        }
    }
}

if (!$done) {
    echo "\n<form method='POST'>";
    echo csrf_field();
    echo "<button type='submit' name='confirm' value='1'>Buat/refresh package Free Trial (Rp 0) + sampler</button>";
    echo "</form>\n";
}
echo "</pre>";
