<?php
/**
 * Backfill IELTS results: for every completed test_session that has no
 * test_results row, compute listening/reading scores from jawaban_user and save.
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

$sql = "SELECT ts.test_session, ts.user_id, ts.package_id, ts.test_type, ts.current_section, ts.updated_at,
               u.full_name, u.username
        FROM test_sessions ts
        JOIN users u ON u.id_user = ts.user_id
        LEFT JOIN test_results tr ON BINARY tr.test_session = BINARY ts.test_session
        WHERE ts.status = 'completed' AND tr.id IS NULL
        ORDER BY ts.updated_at DESC";
$res = $conn->query($sql);
$sessions = [];
if ($res) {
    while ($r = $res->fetch_assoc()) {
        $r['l'] = calculateIeltsSectionCorrect($r['test_session'], 'listening');
        $r['r'] = calculateIeltsSectionCorrect($r['test_session'], 'reading');
        $sessions[] = $r;
    }
}

echo "=== COMPLETED SESSIONS WITHOUT RESULT (" . count($sessions) . ") ===\n";
foreach ($sessions as $s) {
    echo "- {$s['test_session']} | user={$s['user_id']} {$s['full_name']} (@{$s['username']}) | pkg=" . ($s['package_id'] ?? '-') . " | type={$s['test_type']} | L={$s['l']['correct']}/{$s['l']['total']} R={$s['r']['correct']}/{$s['r']['total']} | {$s['updated_at']}\n";
}

$done = false;
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['confirm'])) {
    $finalized = 0;
    $errors = [];
    foreach ($sessions as $s) {
        try {
            $trial_section = ($s['test_type'] === 'trial') ? $s['current_section'] : null;
            $row = finalizeIeltsTestResult($s['user_id'], $s['test_session'], $s['test_type'], $trial_section);
            if ($row) {
                $finalized++;
            } else {
                $errors[] = "{$s['test_session']}: finalize returned null";
            }
        } catch (Throwable $e) {
            $errors[] = "{$s['test_session']}: " . $e->getMessage();
        }
    }
    $done = true;
    echo "\n=== DONE ===\n";
    echo "Hasil dibuat: {$finalized}\n";
    foreach ($errors as $e) echo "ERROR: {$e}\n";
}

if (!$done) {
    echo "\n<form method='POST'><button type='submit' name='confirm' value='1'>Hitung & simpan hasil untuk sesi selesai yang belum ada nilainya</button></form>\n";
}
echo "</pre>";
