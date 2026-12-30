<?php
/**
 * One-click cleanup: replace dummy IELTS content with real content.
 *
 * - Reading: copy legacy teks_bacaan + soal_reading -> ielts_passages + ielts_reading_questions,
 *            then re-point every package's reading section to 40 copied questions.
 * - Archive dummy IELTS rows (listening with no audio, dummy reading, dummy/mock writing, mock speaking).
 * - Writing: add real Task 1 + Task 2 prompts and re-point package writing sections.
 * - Speaking: re-point package speaking sections to real (non-mock) prompts.
 *
 * Admin only. Idempotent.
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

function scalar($conn, $sql)
{
    $r = $conn->query($sql);
    if (!$r) return 0;
    $row = $r->fetch_row();
    return $row ? (int)$row[0] : 0;
}

function packageIdsForSection($conn, $section)
{
    $ids = [];
    $stmt = $conn->prepare("SELECT DISTINCT package_id FROM test_package_questions WHERE section = ? ORDER BY package_id");
    $stmt->bind_param("s", $section);
    $stmt->execute();
    $res = $stmt->get_result();
    while ($r = $res->fetch_assoc()) $ids[] = $r['package_id'];
    $stmt->close();
    return $ids;
}

function replacePackageSection($conn, $section, $questionIds)
{
    $pkgs = packageIdsForSection($conn, $section);
    $out = [];
    foreach ($pkgs as $pid) {
        $del = $conn->prepare("DELETE FROM test_package_questions WHERE package_id = ? AND section = ?");
        $del->bind_param("ss", $pid, $section);
        $del->execute();
        $del->close();

        $seq = 1;
        $ins = $conn->prepare("INSERT INTO test_package_questions (package_id, section, question_id, sequence_num) VALUES (?, ?, ?, ?)");
        foreach ($questionIds as $qid) {
            $ins->bind_param("ssii", $pid, $section, $qid, $seq);
            $ins->execute();
            $seq++;
        }
        $ins->close();
        $out[$pid] = $seq - 1;
    }
    return $out;
}

// ---------- PREVIEW ----------
echo "=== PREVIEW ===\n";
echo "Legacy teks_bacaan: " . scalar($conn, "SELECT COUNT(*) FROM teks_bacaan") . "\n";
echo "Legacy soal_reading: " . scalar($conn, "SELECT COUNT(*) FROM soal_reading") . "\n";
echo "ielts_passages: " . scalar($conn, "SELECT COUNT(*) FROM ielts_passages") . " (dummy: " . scalar($conn, "SELECT COUNT(*) FROM ielts_passages WHERE LOWER(title) LIKE '%dummy%' OR LOWER(content) LIKE '%dummy%'") . ")\n";
echo "ielts_reading_questions: " . scalar($conn, "SELECT COUNT(*) FROM ielts_reading_questions") . "\n";
echo "ielts_audio (audio_url null/empty): " . scalar($conn, "SELECT COUNT(*) FROM ielts_audio WHERE audio_url IS NULL OR TRIM(audio_url) = ''") . "\n";
echo "ielts_listening_questions active: " . scalar($conn, "SELECT COUNT(*) FROM ielts_listening_questions WHERE status = 'active'") . "\n";
foreach (['listening', 'reading', 'writing', 'speaking'] as $sec) {
    echo "Packages [$sec]: " . implode(', ', packageIdsForSection($conn, $sec)) . "\n";
}
echo "\nCurrent writing prompts:\n";
$wr = $conn->query("SELECT id, task_number, status, LEFT(prompt_text, 70) AS p FROM ielts_writing_prompts ORDER BY id");
while ($r = $wr->fetch_assoc()) echo " - #{$r['id']} task{$r['task_number']} [{$r['status']}] {$r['p']}\n";
echo "Current speaking prompts:\n";
$sr = $conn->query("SELECT id, part_number, status, topic, LEFT(prompt_text, 50) AS p FROM ielts_speaking_prompts ORDER BY id");
while ($r = $sr->fetch_assoc()) echo " - #{$r['id']} part{$r['part_number']} [{$r['status']}] {$r['topic']} | {$r['p']}\n";

$done = false;
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['confirm'])) {
    $conn->begin_transaction();
    try {
        // ---------- A) Reading: copy legacy ----------
        $passageMap = [];
        $pnum = 1;
        $tbRes = $conn->query("SELECT * FROM teks_bacaan ORDER BY id_teks");
        while ($t = $tbRes->fetch_assoc()) {
            $title = trim((string)$t['judul']);
            $content = (string)$t['isi_teks'];
            $stmt = $conn->prepare("SELECT id FROM ielts_passages WHERE title = ? LIMIT 1");
            $stmt->bind_param("s", $title);
            $stmt->execute();
            $found = $stmt->get_result()->fetch_assoc();
            $stmt->close();
            if ($found) {
                $passageMap[(int)$t['id_teks']] = (int)$found['id'];
            } else {
                $wc = str_word_count(strip_tags($content));
                $difficulty = $t['difficulty'] ?? 'medium';
                $diff = in_array($difficulty, ['easy', 'medium', 'hard'], true) ? $difficulty : 'medium';
                $pn = (($pnum - 1) % 3) + 1;
                $stmt = $conn->prepare("INSERT INTO ielts_passages (passage_number, title, content, word_count, difficulty, test_type, status) VALUES (?, ?, ?, ?, ?, 'academic', 'active')");
                $stmt->bind_param("issis", $pn, $title, $content, $wc, $diff);
                $stmt->execute();
                $passageMap[(int)$t['id_teks']] = (int)$conn->insert_id;
                $stmt->close();
                $pnum++;
            }
        }

        $readingIds = [];
        $qnumByPassage = [];
        $copiedPassages = count($passageMap);
        $sRes = $conn->query("SELECT * FROM soal_reading ORDER BY id_teks, id_soal");
        while ($q = $sRes->fetch_assoc()) {
            $oldPid = (int)$q['id_teks'];
            if (!isset($passageMap[$oldPid])) continue;
            $newPid = $passageMap[$oldPid];
            $text = trim((string)$q['pertanyaan']);
            $oa = trim((string)($q['opsi_a'] ?? ''));
            $ob = trim((string)($q['opsi_b'] ?? ''));
            $oc = trim((string)($q['opsi_c'] ?? ''));
            $od = trim((string)($q['opsi_d'] ?? ''));
            if ($text === '' || $oa === '' || $ob === '' || $oc === '' || $od === '') continue;
            $correct = strtoupper(trim((string)$q['jawaban_benar']));
            if (!in_array($correct, ['A', 'B', 'C', 'D'], true)) continue;

            $stmt = $conn->prepare("SELECT id FROM ielts_reading_questions WHERE passage_id = ? AND question_text = ? LIMIT 1");
            $stmt->bind_param("is", $newPid, $text);
            $stmt->execute();
            $found = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            if ($found) {
                $qid = (int)$found['id'];
            } else {
                if (!isset($qnumByPassage[$newPid])) {
                    $qnumByPassage[$newPid] = scalar($conn, "SELECT COALESCE(MAX(question_number),0) FROM ielts_reading_questions WHERE passage_id = " . $newPid);
                }
                $qnumByPassage[$newPid]++;
                $qnum = $qnumByPassage[$newPid];
                $stmt = $conn->prepare("INSERT INTO ielts_reading_questions (passage_id, question_type, question_number, question_text, option_a, option_b, option_c, option_d, correct_answer, difficulty, status) VALUES (?, 'multiple_choice', ?, ?, ?, ?, ?, ?, ?, 'medium', 'active')");
                $stmt->bind_param("iissssss", $newPid, $qnum, $text, $oa, $ob, $oc, $od, $correct);
                $stmt->execute();
                $qid = (int)$conn->insert_id;
                $stmt->close();
            }
            if (count($readingIds) < 40 && !in_array($qid, $readingIds, true)) {
                $readingIds[] = $qid;
            }
        }
        $readPkg = replacePackageSection($conn, 'reading', $readingIds);

        // ---------- B) Archive dummy content ----------
        $conn->query("UPDATE ielts_passages SET status='archived' WHERE LOWER(title) LIKE '%dummy%' OR LOWER(content) LIKE '%dummy%' OR LOWER(title) LIKE '%lorem%' OR LOWER(content) LIKE '%lorem%'");
        $conn->query("UPDATE ielts_reading_questions SET status='archived' WHERE passage_id IN (SELECT id FROM ielts_passages WHERE status='archived')");
        $conn->query("UPDATE ielts_audio SET status='archived' WHERE audio_url IS NULL OR TRIM(audio_url)=''");
        $conn->query("UPDATE ielts_listening_questions SET status='archived' WHERE audio_id IN (SELECT id FROM ielts_audio WHERE status='archived')");
        $conn->query("UPDATE ielts_writing_prompts SET status='archived' WHERE LOWER(prompt_text) LIKE '%dummy%' OR LOWER(prompt_text) LIKE '%mock%'");
        $conn->query("UPDATE ielts_speaking_prompts SET status='archived' WHERE LOWER(topic) LIKE '%mock%' OR LOWER(prompt_text) LIKE '%mock%' OR LOWER(topic) LIKE '%dummy%' OR LOWER(prompt_text) LIKE '%dummy%'");

        // ---------- C) Real writing prompts ----------
        $writingPrompts = [
            [1, "The table below shows the percentage of households in four countries with internet access in 2005 and 2020.\n\nCountry         2005    2020\nAustralia       62%     91%\nCanada          68%     94%\nUnited Kingdom  70%     96%\nUnited States   67%     93%\n\nSummarise the information by selecting and reporting the main features, and make comparisons where relevant.\n\nWrite at least 150 words.", 'Technology', 150],
            [2, "Some people believe that universities should focus mainly on academic subjects, while others think they should also teach practical skills that help students find employment.\n\nDiscuss both views and give your own opinion.\n\nGive reasons for your answer and include any relevant examples from your own knowledge or experience.\n\nWrite at least 250 words.", 'Education', 250],
        ];
        $writingIds = [];
        foreach ($writingPrompts as $wp) {
            [$task, $text, $cat, $minWords] = $wp;
            $stmt = $conn->prepare("SELECT id FROM ielts_writing_prompts WHERE prompt_text = ? LIMIT 1");
            $stmt->bind_param("s", $text);
            $stmt->execute();
            $found = $stmt->get_result()->fetch_assoc();
            $stmt->close();
            if ($found) {
                $wid = (int)$found['id'];
                $conn->query("UPDATE ielts_writing_prompts SET status='active', task_number=" . (int)$task . " WHERE id = " . $wid);
            } else {
                $stmt = $conn->prepare("INSERT INTO ielts_writing_prompts (task_number, prompt_text, topic_category, min_words, difficulty, status) VALUES (?, ?, ?, ?, 'medium', 'active')");
                $stmt->bind_param("issi", $task, $text, $cat, $minWords);
                $stmt->execute();
                $wid = (int)$conn->insert_id;
                $stmt->close();
            }
            $writingIds[] = $wid;
        }
        $writePkg = replacePackageSection($conn, 'writing', $writingIds);

        // ---------- D) Real speaking prompts (per part) ----------
        $speakingIds = [];
        for ($part = 1; $part <= 3; $part++) {
            $s = $conn->query("SELECT id FROM ielts_speaking_prompts WHERE part_number = $part AND status='active' ORDER BY id LIMIT 1");
            $row = $s ? $s->fetch_assoc() : null;
            if ($row) {
                $speakingIds[] = (int)$row['id'];
            }
        }
        $speakPkg = replacePackageSection($conn, 'speaking', $speakingIds);

        $conn->commit();
        $done = true;
        echo "\n=== DONE ===\n";
        echo "Reading: {$copiedPassages} passage legacy + " . count($readingIds) . " soal dipasang\n";
        echo "Reading packages: " . json_encode($readPkg) . "\n";
        echo "Writing: prompts " . implode(',', $writingIds) . " -> packages " . json_encode($writePkg) . "\n";
        echo "Speaking: prompts " . implode(',', $speakingIds) . " -> packages " . json_encode($speakPkg) . "\n";
    } catch (Throwable $e) {
        $conn->rollback();
        echo "\nERROR: " . $e->getMessage() . "\n";
    }
}

if (!$done) {
    echo "\n<form method='POST'><button type='submit' name='confirm' value='1'>Jalankan pembersihan & ganti konten dummy</button></form>\n";
}
echo "</pre>";
