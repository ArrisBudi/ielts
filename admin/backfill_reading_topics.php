<?php
/**
 * Backfill ielts_passages.topic_category from legacy teks_bacaan.topik.
 * Admin only, idempotent, preview + confirm.
 */
session_start();
require_once '../includes/config.php';
require_once '../includes/settings.php';
require_once 'includes/admin_config.php';

if (!isset($_SESSION['user_id']) || !isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
    header("Location: login.php");
    exit();
}

header('Content-Type: text/html; charset=utf-8');
echo "<pre style='font-size:12px; line-height:1.4;'>";

function hasColumn($conn, $table, $column)
{
    $stmt = $conn->prepare("SELECT COUNT(*) c FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?");
    $stmt->bind_param("ss", $table, $column);
    $stmt->execute();
    $r = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return ((int)($r['c'] ?? 0)) > 0;
}

$hasLegacyTopic = hasColumn($conn, 'teks_bacaan', 'topik');

// Rows missing topic_category
$res = $conn->query("SELECT id, title, topic_category FROM ielts_passages WHERE status = 'active' AND (topic_category IS NULL OR TRIM(topic_category) = '') ORDER BY id");
$missing = [];
if ($res) while ($r = $res->fetch_assoc()) $missing[] = $r;

$plan = [];
$matched = 0;
$unmatched = 0;
foreach ($missing as $row) {
    $topic = '';
    if ($hasLegacyTopic) {
        $stmt = $conn->prepare("SELECT topik FROM teks_bacaan WHERE judul COLLATE utf8mb4_unicode_ci = ? COLLATE utf8mb4_unicode_ci AND topik IS NOT NULL AND TRIM(topik) <> '' LIMIT 1");
        $stmt->bind_param("s", $row['title']);
        $stmt->execute();
        $m = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if ($m) $topic = trim((string)$m['topik']);
    }
    if ($topic !== '') {
        $matched++;
    } else {
        $unmatched++;
        $topic = 'General';
    }
    $plan[] = ['id' => (int)$row['id'], 'title' => $row['title'], 'topic' => $topic];
}

echo "=== PREVIEW ===\n";
echo "Passage aktif tanpa topic_category: " . count($missing) . "\n";
echo "Bisa diisi dari teks_bacaan.topik: {$matched}\n";
echo "Fallback 'General': {$unmatched}\n";
foreach ($plan as $p) {
    echo " - #{$p['id']} {$p['title']}  =>  {$p['topic']}\n";
}

$done = false;
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['confirm'])) {
    $conn->begin_transaction();
    try {
        $upd = 0;
        $stmt = $conn->prepare("UPDATE ielts_passages SET topic_category = ? WHERE id = ? AND (topic_category IS NULL OR TRIM(topic_category) = '')");
        foreach ($plan as $p) {
            $stmt->bind_param("si", $p['topic'], $p['id']);
            $stmt->execute();
            if ($stmt->affected_rows > 0) $upd++;
        }
        $stmt->close();
        $conn->commit();
        $done = true;
        echo "\n=== DONE ===\n";
        echo "Diperbarui: {$upd} passage\n";
    } catch (Throwable $e) {
        $conn->rollback();
        echo "\nERROR: " . $e->getMessage() . "\n";
    }
}

if (!$done) {
    echo "\n<form method='POST'><button type='submit' name='confirm' value='1'>Isi topic_category dari bank lama</button></form>\n";
}
echo "</pre>";
