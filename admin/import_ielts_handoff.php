<?php
/**
 * Replace the live IELTS question bank with the curated handoff content
 * (import/ielts_handoff/ielts_content.json): Listening, Reading, Writing, Speaking.
 *
 * - Archives all currently active IELTS content
 * - Imports handoff content as active
 * - Re-points package sections to the new question ids
 * - Admin only, preview + confirm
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

$json_path = __DIR__ . '/../import/ielts_handoff/ielts_content.json';
if (!is_file($json_path)) {
    echo "ERROR: data file not found (import/ielts_handoff/ielts_content.json)\n";
    exit;
}
$data = json_decode(file_get_contents($json_path), true);
if (!is_array($data)) {
    echo "ERROR: invalid JSON\n";
    exit;
}

function dbInsert($conn, $table, $row)
{
    $cols = array_keys($row);
    $ph = implode(',', array_fill(0, count($cols), '?'));
    $types = '';
    $vals = [];
    foreach ($row as $v) {
        $types .= is_int($v) ? 'i' : 's';
        $vals[] = $v;
    }
    $sql = "INSERT INTO `$table` (`" . implode('`,`', $cols) . "`) VALUES ($ph)";
    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        throw new Exception("Prepare failed ($table): " . $conn->error);
    }
    $refs = [];
    foreach ($vals as $k => &$v) {
        $refs[$k] = &$v;
    }
    unset($v);
    call_user_func_array([$stmt, 'bind_param'], array_merge([$types], $refs));
    if (!$stmt->execute()) {
        $e = $stmt->error;
        $stmt->close();
        throw new Exception("Insert failed ($table): " . $e);
    }
    $id = (int)$conn->insert_id;
    $stmt->close();
    return $id;
}

function ensureColumn($conn, $table, $col, $definition)
{
    $t = preg_replace('/[^a-zA-Z0-9_]/', '', $table);
    $c = preg_replace('/[^a-zA-Z0-9_]/', '', $col);
    $r = $conn->query("SHOW COLUMNS FROM `$t` LIKE '$c'");
    if ($r && $r->num_rows === 0) {
        $conn->query("ALTER TABLE `$t` ADD COLUMN `$c` $definition");
    }
}

function nullableStr($v)
{
    if ($v === null) return null;
    $v = trim((string)$v);
    return $v === '' ? null : $v;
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
$nListQ = 0;
foreach ($data['listening'] as $a) $nListQ += count($a['questions']);
$nReadQ = 0;
foreach ($data['reading'] as $p) $nReadQ += count($p['questions']);

echo "=== PREVIEW ===\n";
echo "Listening: " . count($data['listening']) . " audio, $nListQ questions\n";
echo "Reading: " . count($data['reading']) . " passages, $nReadQ questions\n";
echo "Writing: " . count($data['writing']) . " prompts\n";
echo "Speaking: " . count($data['speaking']) . " prompts\n";

$cur = [];
foreach (['ielts_audio', 'ielts_listening_questions', 'ielts_passages', 'ielts_reading_questions', 'ielts_writing_prompts', 'ielts_speaking_prompts'] as $t) {
    $r = $conn->query("SELECT COUNT(*) c FROM `$t` WHERE status = 'active'");
    $cur[$t] = (int)($r ? $r->fetch_assoc()['c'] : 0);
}
echo "Active sekarang: " . json_encode($cur) . "\n";
echo "Package list: " . json_encode([
    'listening' => packageIdsForSection($conn, 'listening'),
    'reading' => packageIdsForSection($conn, 'reading'),
    'writing' => packageIdsForSection($conn, 'writing'),
    'speaking' => packageIdsForSection($conn, 'speaking'),
]) . "\n";
echo "\nAksi: arsipkan SEMUA konten IELTS aktif, import handoff, lalu re-point package.\n";

$done = false;
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['confirm'])) {
    if (!csrf_verify()) {
        echo "\nERROR: invalid CSRF token. Refresh lalu coba lagi.\n";
    } else {
        $conn->begin_transaction();
        try {
            ensureColumn($conn, 'ielts_reading_questions', 'option_e', 'VARCHAR(500) DEFAULT NULL');
            ensureColumn($conn, 'ielts_reading_questions', 'option_f', 'VARCHAR(500) DEFAULT NULL');
            ensureColumn($conn, 'ielts_writing_prompts', 'image_url', 'VARCHAR(500) DEFAULT NULL');
            ensureColumn($conn, 'ielts_writing_prompts', 'test_type', "VARCHAR(20) NOT NULL DEFAULT 'academic'");

            // Archive all currently active IELTS content
            foreach (['ielts_listening_questions', 'ielts_audio', 'ielts_reading_questions', 'ielts_passages', 'ielts_writing_prompts', 'ielts_speaking_prompts'] as $t) {
                $conn->query("UPDATE `$t` SET status = 'archived' WHERE status = 'active'");
            }

            // ---- LISTENING ----
            usort($data['listening'], function ($a, $b) {
                return [$a['part_number'], $a['source_id']] <=> [$b['part_number'], $b['source_id']];
            });
            $listQ = [];
            $nAudio = 0;
            $nLq = 0;
            foreach ($data['listening'] as $a) {
                $aid = dbInsert($conn, 'ielts_audio', [
                    'part_number' => (int)$a['part_number'],
                    'title' => (string)$a['title'],
                    'audio_url' => (string)$a['audio_url'],
                    'transcript' => (string)$a['transcript'],
                    'status' => 'active',
                ]);
                $nAudio++;
                $qn = 1;
                foreach ($a['questions'] as $q) {
                    $qid = dbInsert($conn, 'ielts_listening_questions', [
                        'audio_id' => $aid,
                        'question_type' => (string)$q['question_type'],
                        'question_number' => $qn,
                        'question_text' => (string)$q['question_text'],
                        'option_a' => nullableStr($q['option_a'] ?? null),
                        'option_b' => nullableStr($q['option_b'] ?? null),
                        'option_c' => nullableStr($q['option_c'] ?? null),
                        'option_d' => nullableStr($q['option_d'] ?? null),
                        'correct_answer' => (string)$q['correct_answer'],
                        'explanation' => (string)($q['explanation'] ?? ''),
                        'difficulty' => (string)$a['difficulty'],
                        'status' => 'active',
                    ]);
                    $listQ[] = $qid;
                    $nLq++;
                    $qn++;
                }
            }

            // ---- READING ----
            $readQ = [];
            $nPass = 0;
            $nRq = 0;
            foreach ($data['reading'] as $p) {
                $pid = dbInsert($conn, 'ielts_passages', [
                    'passage_number' => (int)$p['passage_number'],
                    'title' => (string)$p['title'],
                    'content' => (string)$p['content'],
                    'word_count' => (int)$p['word_count'],
                    'topic_category' => (string)$p['topic_category'],
                    'difficulty' => (string)$p['difficulty'],
                    'test_type' => 'academic',
                    'status' => 'active',
                ]);
                $nPass++;
                $qn = 1;
                foreach ($p['questions'] as $q) {
                    $qid = dbInsert($conn, 'ielts_reading_questions', [
                        'passage_id' => $pid,
                        'question_type' => (string)$q['question_type'],
                        'question_number' => $qn,
                        'question_text' => (string)$q['question_text'],
                        'option_a' => nullableStr($q['option_a'] ?? null),
                        'option_b' => nullableStr($q['option_b'] ?? null),
                        'option_c' => nullableStr($q['option_c'] ?? null),
                        'option_d' => nullableStr($q['option_d'] ?? null),
                        'option_e' => nullableStr($q['option_e'] ?? null),
                        'option_f' => nullableStr($q['option_f'] ?? null),
                        'correct_answer' => (string)$q['correct_answer'],
                        'explanation' => (string)($q['explanation'] ?? ''),
                        'difficulty' => (string)$p['difficulty'],
                        'status' => 'active',
                    ]);
                    $readQ[] = $qid;
                    $nRq++;
                    $qn++;
                }
            }

            // ---- WRITING ----
            $writeByTask = [1 => [], 2 => []];
            $nW = 0;
            foreach ($data['writing'] as $w) {
                $task = (int)$w['task_number'];
                $qid = dbInsert($conn, 'ielts_writing_prompts', [
                    'task_number' => $task,
                    'prompt_text' => (string)$w['prompt_text'],
                    'topic_category' => (string)$w['topic_category'],
                    'min_words' => $task === 1 ? 150 : 250,
                    'difficulty' => (string)$w['difficulty'],
                    'image_url' => nullableStr($w['image_file'] ?? null),
                    'model_answer' => nullableStr($w['model_answer'] ?? null),
                    'test_type' => 'academic',
                    'status' => 'active',
                ]);
                $writeByTask[$task][] = $qid;
                $nW++;
            }

            // ---- SPEAKING ----
            $speakByPart = [1 => [], 2 => [], 3 => []];
            $nS = 0;
            foreach ($data['speaking'] as $sp) {
                $part = (int)$sp['part_number'];
                if (!isset($speakByPart[$part])) $speakByPart[$part] = [];
                $qid = dbInsert($conn, 'ielts_speaking_prompts', [
                    'part_number' => $part,
                    'topic' => (string)$sp['topic'],
                    'prompt_text' => (string)$sp['prompt_text'],
                    'follow_up_questions' => !empty($sp['follow_up_questions']) ? json_encode(array_values($sp['follow_up_questions']), JSON_UNESCAPED_UNICODE) : null,
                    'cue_card_points' => !empty($sp['cue_card_points']) ? json_encode(array_values($sp['cue_card_points']), JSON_UNESCAPED_UNICODE) : null,
                    'difficulty' => (string)$sp['difficulty'],
                    'status' => 'active',
                ]);
                $speakByPart[$part][] = $qid;
                $nS++;
            }

            // ---- RE-POINT PACKAGES ----
            $rep = [];
            $rep['listening'] = replacePackageSection($conn, 'listening', $listQ);
            $rep['reading'] = replacePackageSection($conn, 'reading', $readQ);
            $writeSel = [];
            if (!empty($writeByTask[1])) $writeSel[] = $writeByTask[1][0];
            if (!empty($writeByTask[2])) $writeSel[] = $writeByTask[2][0];
            $rep['writing'] = replacePackageSection($conn, 'writing', $writeSel);
            $speakSel = [];
            foreach ([1, 2, 3] as $p) {
                if (!empty($speakByPart[$p])) $speakSel[] = $speakByPart[$p][0];
            }
            $rep['speaking'] = replacePackageSection($conn, 'speaking', $speakSel);

            $conn->commit();
            $done = true;
            echo "\n=== DONE ===\n";
            echo "Listening: $nAudio audio, $nLq soal\n";
            echo "Reading: $nPass passage, $nRq soal\n";
            echo "Writing: $nW prompt\n";
            echo "Speaking: $nS prompt (P1=" . count($speakByPart[1]) . ", P2=" . count($speakByPart[2]) . ", P3=" . count($speakByPart[3]) . ")\n";
            echo "Re-point package: " . json_encode($rep) . "\n";
            echo "Catatan: jalankan admin/fix_active_sessions.php agar sesi ujian aktif memakai soal baru.\n";
        } catch (Throwable $e) {
            $conn->rollback();
            echo "\nERROR: " . $e->getMessage() . "\n";
        }
    }
}

if (!$done) {
    echo "\n<form method='POST'>";
    echo csrf_field();
    echo "<button type='submit' name='confirm' value='1'>Arsipkan bank lama & import IELTS handoff</button>";
    echo "</form>\n";
}
echo "</pre>";
