<?php
/**
 * Repair ACTIVE test sessions that still reference archived/dummy questions.
 *
 * For each active test_session, per section: if any question in test_questions
 * points to an archived row (or listening audio missing), rebuild that section's
 * questions from the package's current selection (or the active bank fallback).
 *
 * Admin only. Safe to re-run.
 */
session_start();
require_once '../includes/config.php';
require_once '../includes/settings.php';
require_once '../includes/test_helper.php';
require_once '../includes/PackageHelper.php';
require_once 'includes/admin_config.php';

if (!isset($_SESSION['user_id']) || !isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
    header("Location: ../login.php");
    exit();
}

header('Content-Type: text/html; charset=utf-8');
echo "<pre style='font-size:12px; line-height:1.4;'>";

function staleCount($conn, $test_session, $section)
{
    if ($section === 'listening') {
        $sql = "SELECT COUNT(*) FROM test_questions tq
                LEFT JOIN ielts_listening_questions q ON tq.question_id = q.id
                LEFT JOIN ielts_audio a ON q.audio_id = a.id
                WHERE tq.test_session = ? AND tq.section = 'listening'
                  AND (q.id IS NULL OR q.status = 'archived' OR a.id IS NULL OR a.status = 'archived' OR a.audio_url IS NULL OR TRIM(a.audio_url) = '')";
    } elseif ($section === 'reading') {
        $sql = "SELECT COUNT(*) FROM test_questions tq
                LEFT JOIN ielts_reading_questions q ON tq.question_id = q.id
                LEFT JOIN ielts_passages p ON q.passage_id = p.id
                WHERE tq.test_session = ? AND tq.section = 'reading'
                  AND (q.id IS NULL OR q.status = 'archived' OR p.id IS NULL OR p.status = 'archived')";
    } elseif ($section === 'writing') {
        $sql = "SELECT COUNT(*) FROM test_questions tq
                LEFT JOIN ielts_writing_prompts p ON tq.question_id = p.id
                WHERE tq.test_session = ? AND tq.section = 'writing'
                  AND (p.id IS NULL OR p.status = 'archived')";
    } else {
        $sql = "SELECT COUNT(*) FROM test_questions tq
                LEFT JOIN ielts_speaking_prompts p ON tq.question_id = p.id
                WHERE tq.test_session = ? AND tq.section = 'speaking'
                  AND (p.id IS NULL OR p.status = 'archived')";
    }
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("s", $test_session);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_row();
    $stmt->close();
    return $row ? (int)$row[0] : 0;
}

function activeFallbackIds($conn, $section)
{
    $ids = [];
    if ($section === 'listening') {
        $r = $conn->query("SELECT q.id FROM ielts_listening_questions q JOIN ielts_audio a ON q.audio_id = a.id WHERE q.status='active' AND a.status='active' AND a.audio_url IS NOT NULL AND TRIM(a.audio_url) <> '' ORDER BY a.part_number, a.id, q.question_number, q.id LIMIT 40");
    } elseif ($section === 'reading') {
        $r = $conn->query("SELECT q.id FROM ielts_reading_questions q JOIN ielts_passages p ON q.passage_id = p.id WHERE q.status='active' AND p.status='active' ORDER BY p.id, q.question_number, q.id LIMIT 40");
    } elseif ($section === 'writing') {
        $r = $conn->query("SELECT id FROM ielts_writing_prompts WHERE status='active' ORDER BY task_number, id LIMIT 2");
    } else {
        $r = $conn->query("SELECT id FROM ielts_speaking_prompts WHERE status='active' ORDER BY part_number, id LIMIT 3");
    }
    if ($r) while ($x = $r->fetch_assoc()) $ids[] = (int)$x['id'];
    return $ids;
}

// Preview active sessions
$sessions = [];
$sRes = $conn->query("SELECT * FROM test_sessions WHERE status = 'active' ORDER BY updated_at DESC");
if ($sRes) {
    while ($s = $sRes->fetch_assoc()) {
        $s['stale'] = [
            'listening' => staleCount($conn, $s['test_session'], 'listening'),
            'reading' => staleCount($conn, $s['test_session'], 'reading'),
            'writing' => staleCount($conn, $s['test_session'], 'writing'),
            'speaking' => staleCount($conn, $s['test_session'], 'speaking'),
        ];
        $sessions[] = $s;
    }
}

echo "=== ACTIVE SESSIONS (" . count($sessions) . ") ===\n";
foreach ($sessions as $s) {
    $st = $s['stale'];
    echo "- {$s['test_session']} user={$s['user_id']} pkg=" . ($s['package_id'] ?? '-') . " type={$s['test_type']} section={$s['current_section']} q={$s['current_question']} | stale L={$st['listening']} R={$st['reading']} W={$st['writing']} S={$st['speaking']}\n";
}

$done = false;
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['confirm'])) {
    $conn->begin_transaction();
    try {
        $fixedSessions = 0;
        $fixedSections = [];
        foreach ($sessions as $s) {
            $ts = $s['test_session'];
            $uid = (int)$s['user_id'];
            $pkgId = $s['package_id'] ?? '';
            $pkg = ($pkgId !== '') ? getPackageQuestions($pkgId) : null;
            $anyFixed = false;

            foreach (['listening', 'reading', 'writing', 'speaking'] as $sec) {
                if ($s['stale'][$sec] <= 0) continue;

                $list = [];
                if ($pkg && !empty($pkg[$sec])) {
                    $list = $pkg[$sec];
                } else {
                    $list = activeFallbackIds($conn, $sec);
                }
                if (empty($list)) continue;

                // Delete old section questions for this session
                $del = $conn->prepare("DELETE FROM test_questions WHERE test_session = ? AND section = ?");
                $del->bind_param("ss", $ts, $sec);
                $del->execute();
                $del->close();

                $ins = $conn->prepare("INSERT INTO test_questions (test_session, user_id, question_id, section, question_order) VALUES (?, ?, ?, ?, ?)");
                $order = 1;
                foreach ($list as $qid) {
                    $ins->bind_param("siisi", $ts, $uid, $qid, $sec, $order);
                    $ins->execute();
                    $order++;
                }
                $ins->close();

                $fixedSections[$sec] = ($fixedSections[$sec] ?? 0) + 1;
                $anyFixed = true;

                // If the user is currently in this section, restart it from q1
                if ($s['current_section'] === $sec) {
                    $upd = $conn->prepare("UPDATE test_sessions SET current_question = 1, section_started_at = NOW(), last_activity_at = NOW() WHERE test_session = ? AND user_id = ?");
                    $upd->bind_param("si", $ts, $uid);
                    $upd->execute();
                    $upd->close();
                }
            }
            if ($anyFixed) $fixedSessions++;
        }
        $conn->commit();
        $done = true;
        echo "\n=== DONE ===\n";
        echo "Sesi diperbaiki: {$fixedSessions}\n";
        foreach ($fixedSections as $sec => $n) echo " - {$sec}: {$n} sesi\n";
    } catch (Throwable $e) {
        $conn->rollback();
        echo "\nERROR: " . $e->getMessage() . "\n";
    }
}

if (!$done) {
    echo "\n<form method='POST'><button type='submit' name='confirm' value='1'>Perbaiki sesi aktif yang masih pakai soal dummy</button></form>\n";
}
echo "</pre>";
