<?php
/**
 * One-click: switch listening exam questions to the legacy bank that actually
 * has audio (audio_listening + soal_listening, SoundCloud recordings).
 *
 * - Copies legacy audio_listening -> ielts_audio (audio_url = file_path)
 * - Copies legacy soal_listening  -> ielts_listening_questions
 * - Replaces the listening questions of every package with the copied ones
 *
 * Admin only. Idempotent (re-running reuses copied rows).
 */
session_start();
require_once '../includes/config.php';
require_once '../includes/settings.php';
require_once '../includes/test_helper.php';
require_once 'includes/admin_config.php';

if (!isset($_SESSION['user_id']) || !isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
    header("Location: ../login.php");
    exit();
}

header('Content-Type: text/html; charset=utf-8');
echo "<pre style='font-size:12px; line-height:1.4;'>";

// ---------- PREVIEW ----------
$la = $conn->query("SELECT * FROM audio_listening WHERE file_path IS NOT NULL AND TRIM(file_path) <> '' ORDER BY CAST(tipe_part AS UNSIGNED), id_audio");
$legacyAudioCount = $la ? $la->num_rows : 0;
$legacyQCount = 0;
$legacyMcqCount = 0;
if ($la) {
    while ($a = $la->fetch_assoc()) {
        $qs = $conn->prepare("SELECT opsi_a, opsi_b, opsi_c, opsi_d FROM soal_listening WHERE id_audio = ?");
        $qs->bind_param("i", $a['id_audio']);
        $qs->execute();
        $r = $qs->get_result();
        while ($q = $r->fetch_assoc()) {
            $legacyQCount++;
            if (trim((string)$q['opsi_a']) !== '' && trim((string)$q['opsi_b']) !== '' && trim((string)$q['opsi_c']) !== '' && trim((string)$q['opsi_d']) !== '') {
                $legacyMcqCount++;
            }
        }
        $qs->close();
    }
}

echo "=== PREVIEW ===\n";
echo "Legacy audio_listening (ada file_path): {$legacyAudioCount}\n";
echo "Legacy soal_listening (total): {$legacyQCount}, MCQ lengkap: {$legacyMcqCount}\n";

$pkgs = $conn->query("SELECT DISTINCT package_id FROM test_package_questions WHERE section = 'listening'");
$pkgIds = [];
if ($pkgs) while ($p = $pkgs->fetch_assoc()) $pkgIds[] = $p['package_id'];
echo "Package dengan section listening: " . implode(', ', $pkgIds) . "\n";

$done = false;
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['confirm'])) {
    $conn->begin_transaction();
    try {
        // 1) legacy audio -> ielts_audio
        $audioMap = [];
        $insertedAudio = 0;
        $reusedAudio = 0;
        $la2 = $conn->query("SELECT * FROM audio_listening WHERE file_path IS NOT NULL AND TRIM(file_path) <> '' ORDER BY CAST(tipe_part AS UNSIGNED), id_audio");
        while ($a = $la2->fetch_assoc()) {
            $url = trim($a['file_path']);
            $title = $a['judul'];
            $part = (int)$a['tipe_part'];
            if ($part < 1 || $part > 4) $part = 1;

            $stmt = $conn->prepare("SELECT id FROM ielts_audio WHERE audio_url = ? LIMIT 1");
            $stmt->bind_param("s", $url);
            $stmt->execute();
            $found = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            if ($found) {
                $audioMap[(int)$a['id_audio']] = (int)$found['id'];
                $reusedAudio++;
            } else {
                $stmt = $conn->prepare("INSERT INTO ielts_audio (part_number, title, audio_url, transcript, status) VALUES (?, ?, ?, ?, 'active')");
                $stmt->bind_param("isss", $part, $title, $url, $a['transcript']);
                $stmt->execute();
                $audioMap[(int)$a['id_audio']] = (int)$conn->insert_id;
                $stmt->close();
                $insertedAudio++;
            }
        }

        // 2) legacy questions -> ielts_listening_questions
        $newQuestionIds = [];
        $insertedQ = 0;
        $reusedQ = 0;
        $skippedQ = 0;
        $qnum = 1;
        foreach ($audioMap as $oldAudioId => $newAudioId) {
            $qs = $conn->prepare("SELECT * FROM soal_listening WHERE id_audio = ? ORDER BY id_soal");
            $qs->bind_param("i", $oldAudioId);
            $qs->execute();
            $r = $qs->get_result();
            while ($q = $r->fetch_assoc()) {
                $text = trim((string)$q['pertanyaan']);
                $optA = trim((string)($q['opsi_a'] ?? ''));
                $optB = trim((string)($q['opsi_b'] ?? ''));
                $optC = trim((string)($q['opsi_c'] ?? ''));
                $optD = trim((string)($q['opsi_d'] ?? ''));
                $hasOptions = ($optA !== '' && $optB !== '' && $optC !== '' && $optD !== '');
                if ($text === '' || !$hasOptions) {
                    $skippedQ++;
                    continue;
                }
                $correct = trim((string)($q['jawaban_benar'] ?? ''));

                $stmt = $conn->prepare("SELECT id FROM ielts_listening_questions WHERE audio_id = ? AND question_text = ? LIMIT 1");
                $stmt->bind_param("is", $newAudioId, $text);
                $stmt->execute();
                $found = $stmt->get_result()->fetch_assoc();
                $stmt->close();

                if ($found) {
                    $newQuestionIds[] = (int)$found['id'];
                    $reusedQ++;
                } else {
                    $stmt = $conn->prepare("INSERT INTO ielts_listening_questions (audio_id, question_type, question_number, question_text, option_a, option_b, option_c, option_d, correct_answer, status) VALUES (?, 'multiple_choice', ?, ?, ?, ?, ?, ?, ?, 'active')");
                    $stmt->bind_param("iissssss", $newAudioId, $qnum, $text, $optA, $optB, $optC, $optD, $correct);
                    $stmt->execute();
                    $newQuestionIds[] = (int)$conn->insert_id;
                    $stmt->close();
                    $insertedQ++;
                }
                $qnum++;
            }
            $qs->close();
        }

        // 3) replace listening questions of each package
        $targetPkgs = $pkgIds;
        if (empty($targetPkgs)) $targetPkgs = ['sim-1'];
        $updatedPkgs = [];
        foreach ($targetPkgs as $pid) {
            $del = $conn->prepare("DELETE FROM test_package_questions WHERE package_id = ? AND section = 'listening'");
            $del->bind_param("s", $pid);
            $del->execute();
            $del->close();

            $seq = 1;
            $ins = $conn->prepare("INSERT INTO test_package_questions (package_id, section, question_id, sequence_num) VALUES (?, 'listening', ?, ?)");
            foreach ($newQuestionIds as $qid) {
                if ($seq > 40) break;
                $ins->bind_param("sii", $pid, $qid, $seq);
                $ins->execute();
                $seq++;
            }
            $ins->close();
            $updatedPkgs[$pid] = $seq - 1;
        }

        $conn->commit();
        $done = true;
        echo "\n=== DONE ===\n";
        echo "ielts_audio baru: {$insertedAudio}, reused: {$reusedAudio}\n";
        echo "ielts_listening_questions baru: {$insertedQ}, reused: {$reusedQ}, skipped (non-MCQ/kosong): {$skippedQ}\n";
        echo "Package listening diganti:\n";
        foreach ($updatedPkgs as $pid => $n) echo " - {$pid}: {$n} pertanyaan\n";
    } catch (Throwable $e) {
        $conn->rollback();
        echo "\nERROR: " . $e->getMessage() . "\n";
    }
}

if (!$done) {
    echo "\n<form method='POST'><button type='submit' name='confirm' value='1'>Jalankan sinkronisasi listening (legacy audio -> IELTS)</button></form>\n";
}
echo "</pre>";
