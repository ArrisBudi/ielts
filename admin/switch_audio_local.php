<?php
session_start();
require_once '../includes/config.php';
require_once 'includes/admin_config.php';
require_once '../includes/security.php';

if (!isset($_SESSION['user_id']) || !isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
    header('Location: ../login.php');
    exit;
}

function audioLocalBasename($url)
{
    $path = parse_url((string)$url, PHP_URL_PATH);
    $path = is_string($path) && $path !== '' ? $path : (string)$url;
    return basename($path);
}

function buildAudioLocalPlan($conn)
{
    $audioDir = __DIR__ . '/../uploads/audio/ielts';
    $plan = ['rows' => [], 'skipped' => [], 'total' => 0];
    $res = $conn->query("SELECT id, title, audio_url FROM ielts_audio WHERE status = 'active' AND audio_url IS NOT NULL AND (audio_url LIKE '%workers.dev%' OR audio_url LIKE '%/IELTS/%') ORDER BY id ASC");
    if (!$res) {
        return $plan;
    }
    while ($row = $res->fetch_assoc()) {
        $plan['total']++;
        $base = audioLocalBasename($row['audio_url']);
        $safe = preg_match('/^[A-Za-z0-9_.-]+\.mp3$/i', $base) && strpos($base, '..') === false;
        if ($safe && is_file($audioDir . '/' . $base)) {
            $row['basename'] = $base;
            $row['new_url'] = 'ielts/' . $base;
            $plan['rows'][] = $row;
        } else {
            $row['basename'] = $base;
            $plan['skipped'][] = $row;
        }
    }
    return $plan;
}

$message = '';
$messageType = 'info';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_verify()) {
        $message = 'Invalid security token. Please refresh the page and try again.';
        $messageType = 'danger';
    } else {
        $plan = buildAudioLocalPlan($conn);
        $conn->begin_transaction();
        $updated = 0;
        try {
            $stmt = $conn->prepare("UPDATE ielts_audio SET audio_url = ? WHERE id = ? AND audio_url = ? AND status = 'active'");
            foreach ($plan['rows'] as $row) {
                $newUrl = $row['new_url'];
                $id = (int)$row['id'];
                $oldUrl = $row['audio_url'];
                $stmt->bind_param('sis', $newUrl, $id, $oldUrl);
                $stmt->execute();
                $updated += $stmt->affected_rows > 0 ? $stmt->affected_rows : 0;
            }
            $stmt->close();
            $conn->commit();
            $message = "Switched {$updated} audio row(s) to local storage.";
            $messageType = 'success';
        } catch (Throwable $e) {
            $conn->rollback();
            $message = 'Update failed. No rows were changed.';
            $messageType = 'danger';
        }
    }
}

$plan = buildAudioLocalPlan($conn);
$esc = function ($v) {
    return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
};
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Switch IELTS Audio to Local</title>
<style>
body { font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Arial, sans-serif; margin: 24px; color: #1f2937; }
h1 { font-size: 20px; margin: 0 0 12px; }
h2 { font-size: 16px; margin: 20px 0 8px; }
.alert { padding: 10px 14px; border-radius: 6px; margin-bottom: 14px; }
.alert-success { background: #dcfce7; color: #166534; }
.alert-danger { background: #fee2e2; color: #991b1b; }
.alert-info { background: #e0f2fe; color: #075985; }
table { border-collapse: collapse; width: 100%; max-width: 1100px; font-size: 13px; }
th, td { border: 1px solid #e5e7eb; padding: 6px 8px; text-align: left; vertical-align: top; word-break: break-all; }
th { background: #f3f4f6; }
.stats { margin: 12px 0; font-size: 14px; }
button { padding: 8px 16px; border: 0; border-radius: 6px; background: #2563eb; color: #fff; font-size: 14px; cursor: pointer; }
button:disabled { background: #9ca3af; cursor: not-allowed; }
.muted { color: #6b7280; font-size: 13px; }
</style>
</head>
<body>
<h1>Switch IELTS Audio to Local</h1>

<?php if ($message !== ''): ?>
<div class="alert alert-<?php echo $esc($messageType); ?>"><?php echo $esc($message); ?></div>
<?php endif; ?>

<div class="alert alert-info">
After this, audio is served via <code>user/stream_audio.php</code> instead of the remote URL.
</div>

<div class="stats">
Active remote audio rows: <strong><?php echo (int)$plan['total']; ?></strong> &middot;
Ready to update: <strong><?php echo count($plan['rows']); ?></strong> &middot;
Skipped (no local file): <strong><?php echo count($plan['skipped']); ?></strong>
</div>

<h2>Ready to update (<?php echo count($plan['rows']); ?>)</h2>
<?php if (count($plan['rows']) === 0): ?>
<p class="muted">Nothing to update.</p>
<?php else: ?>
<table>
<thead><tr><th>ID</th><th>Title</th><th>Current URL</th><th>New audio_url</th></tr></thead>
<tbody>
<?php foreach ($plan['rows'] as $row): ?>
<tr>
<td><?php echo (int)$row['id']; ?></td>
<td><?php echo $esc($row['title']); ?></td>
<td><?php echo $esc($row['audio_url']); ?></td>
<td><?php echo $esc($row['new_url']); ?></td>
</tr>
<?php endforeach; ?>
</tbody>
</table>

<form method="post" style="margin-top: 16px;">
<?php echo csrf_field(); ?>
<button type="submit">Confirm switch to local</button>
</form>
<?php endif; ?>

<h2>Skipped rows without local file (<?php echo count($plan['skipped']); ?>)</h2>
<?php if (count($plan['skipped']) === 0): ?>
<p class="muted">None.</p>
<?php else: ?>
<table>
<thead><tr><th>ID</th><th>Title</th><th>Current URL</th><th>Expected basename</th></tr></thead>
<tbody>
<?php foreach ($plan['skipped'] as $row): ?>
<tr>
<td><?php echo (int)$row['id']; ?></td>
<td><?php echo $esc($row['title']); ?></td>
<td><?php echo $esc($row['audio_url']); ?></td>
<td><?php echo $esc($row['basename']); ?></td>
</tr>
<?php endforeach; ?>
</tbody>
</table>
<?php endif; ?>
</body>
</html>
