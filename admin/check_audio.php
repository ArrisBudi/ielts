<?php
/**
 * Diagnostic: inspect ielts_audio schema / rows / file availability.
 * Admin-only temporary troubleshooting page.
 */
session_start();
require_once '../includes/config.php';
require_once '../includes/test_helper.php';
require_once 'includes/admin_config.php';

if (!isset($_SESSION['user_id']) || !isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
    header("Location: ../login.php");
    exit();
}

header('Content-Type: text/html; charset=utf-8');
echo "<pre style='font-size:12px; line-height:1.4;'>";
echo "=== ielts_audio columns ===\n";
$cols = $conn->query("SHOW COLUMNS FROM ielts_audio");
$colNames = [];
if ($cols) {
    while ($c = $cols->fetch_assoc()) {
        $colNames[] = $c['Field'];
        echo "- {$c['Field']} ({$c['Type']})\n";
    }
}

echo "\n=== ielts_audio rows (top 5, transcript truncated) ===\n";
$rows = $conn->query("SELECT * FROM ielts_audio ORDER BY id ASC LIMIT 5");
if ($rows) {
    while ($r = $rows->fetch_assoc()) {
        foreach ($r as $k => $v) {
            if ($k === 'transcript' && is_string($v) && strlen($v) > 80) {
                $r[$k] = substr($v, 0, 80) . '...';
            }
        }
        echo "---\n";
        echo "id=" . ($r['id'] ?? '?') . " title=" . ($r['title'] ?? '?') . "\n";
        echo "resolved_source=" . var_export(resolveAudioSource($r), true) . "\n";
        echo "row=" . json_encode($r, JSON_UNESCAPED_UNICODE) . "\n";
    }
}

echo "\n=== resolved path checks ===\n";
$rows2 = $conn->query("SELECT * FROM ielts_audio ORDER BY id ASC LIMIT 5");
if ($rows2) {
    while ($r = $rows2->fetch_assoc()) {
        $src = resolveAudioSource($r);
        $rel = $src !== '' ? buildAudioPath($src) : '';
        $fs = $src !== '' && !preg_match('#^(https?:)?//#i', $src) ? '../uploads/audio/' . ltrim($src, '/') : '';
        echo "id=" . ($r['id'] ?? '?') . " src=" . var_export($src, true)
            . " path=" . var_export($rel, true)
            . " exists=" . ($fs !== '' ? (file_exists($fs) ? 'YES' : 'NO') : '-')
            . " readable=" . ($fs !== '' && file_exists($fs) ? (is_readable($fs) ? 'YES' : 'NO') : '-')
            . " perms=" . ($fs !== '' && file_exists($fs) ? decoct(fileperms($fs) & 0777) : '-')
            . "\n";
    }
}

echo "\n=== uploads/audio files ===\n";
$files = glob('../uploads/audio/*');
if ($files) {
    foreach ($files as $f) {
        echo basename($f) . " | size=" . filesize($f) . " | readable=" . (is_readable($f) ? 'YES' : 'NO') . " | perms=" . decoct(fileperms($f) & 0777) . "\n";
    }
}
echo "\n=== dir perms ===\n";
echo "uploads/audio perms=" . decoct(fileperms('../uploads/audio') & 0777) . "\n";
echo "uploads perms=" . decoct(fileperms('../uploads') & 0777) . "\n";
echo "</pre>";
