<?php
/**
 * IELTS Migration Script: Listening Part Types
 * 
 * Converts TOEFL ITP-style Part labels (A, B, C) to 
 * IELTS Academic Section numbers (1, 2, 3, 4) in the audio_listening table.
 *
 * IELTS Listening Sections:
 *   Section 1 — Social/Survival Conversation (two speakers)
 *   Section 2 — Social Monologue (one speaker)
 *   Section 3 — Academic Discussion (up to four speakers)
 *   Section 4 — Academic Monologue (lecture/talk)
 *
 * Run this script ONCE to migrate existing data.
 * Access: Admin only (via browser or CLI)
 */
session_start();
require_once '../includes/config.php';

// CLI or Admin-only access
$is_cli = php_sapi_name() === 'cli';
if (!$is_cli) {
    if (!isset($_SESSION['user_id']) || !isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
        header("Location: login.php");
        exit();
    }
}

$results = [];
$errors = [];

// Migration mapping: TOEFL → IELTS
$mapping = [
    'A' => '1',  // Part A (Short Dialogues) → Section 1 (Social/Survival)
    'B' => '2',  // Part B (Long Conversations) → Section 2 (Social Monologue)
    'C' => '3',  // Part C (Talks/Lectures) → Section 3 (Academic Discussion)
];

$html_header = '<!DOCTYPE html><html><head><title>Migration</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
<link href="../includes/ielts-theme.css" rel="stylesheet">
</head><body style="background:#f1f5f9;padding:2rem;font-family:Inter,sans-serif;">
<div style="max-width:650px;margin:0 auto;background:white;border-radius:16px;padding:2rem;box-shadow:0 1px 3px rgba(0,0,0,0.05);border-top:4px solid #2FB9C3;">
<h2 style="font-weight:700;margin-bottom:0.5rem;"><i class="fas fa-exchange-alt me-2" style="color:#2FB9C3;"></i>IELTS Listening Migration</h2>
<p style="color:#64748b;font-size:0.9rem;">Converting TOEFL Part A/B/C → IELTS Section 1/2/3/4</p><hr>';

echo $is_cli ? "=== IELTS Listening Part Migration ===\n\n" : $html_header;

// Step 1: Check current column type
$col_check = $conn->query("SHOW COLUMNS FROM audio_listening WHERE Field = 'tipe_part'");
$col_info = $col_check ? $col_check->fetch_assoc() : null;
$col_type = $col_info ? $col_info['Type'] : 'unknown';

$msg = "Current column type: <code>$col_type</code>";
echo $is_cli ? "Column type: $col_type\n" : "<p style='font-size:0.88rem;color:#475569;'><i class='fas fa-database me-1'></i>$msg</p>";

// Step 2: Check current data state
$check = $conn->query("SELECT tipe_part, COUNT(*) as cnt FROM audio_listening GROUP BY tipe_part ORDER BY tipe_part");
if ($check) {
    $current_state = [];
    while ($row = $check->fetch_assoc()) {
        $current_state[$row['tipe_part']] = $row['cnt'];
    }
    
    echo $is_cli ? "" : "<div style='background:#f8fafc;border:1px solid #e2e8f0;border-radius:10px;padding:0.75rem 1rem;margin-bottom:1rem;'><strong style='font-size:0.82rem;color:#64748b;'>Current Data:</strong><br/>";
    foreach ($current_state as $part => $count) {
        $msg = "  Type '$part': $count records";
        echo $is_cli ? "$msg\n" : "<span style='font-size:0.85rem;margin-right:1rem;'>Part <strong>'$part'</strong>: $count records</span>";
    }
    echo $is_cli ? "\n" : "</div>";
    
    // Check if migration needed
    $has_letters = false;
    foreach ($current_state as $part => $count) {
        if (in_array($part, ['A', 'B', 'C'])) {
            $has_letters = true;
            break;
        }
    }
    
    if (!$has_letters) {
        $msg = "✅ No migration needed — data already uses numeric section values.";
        echo $is_cli ? "$msg\n" : "<div class='alert alert-success' style='font-size:0.88rem;'>$msg</div>";
    } else {
        // Step 3: ALTER the column from ENUM to VARCHAR first
        $is_enum = (stripos($col_type, 'enum') !== false);
        if ($is_enum) {
            $msg = "Altering column from ENUM('A','B','C') to VARCHAR(2)...";
            echo $is_cli ? "$msg\n" : "<p style='font-size:0.85rem;color:#64748b;'><i class='fas fa-wrench me-1'></i>$msg</p>";
            
            $alter_result = $conn->query("ALTER TABLE audio_listening MODIFY COLUMN tipe_part VARCHAR(2) NOT NULL");
            if ($alter_result) {
                $msg = "✅ Column type altered to VARCHAR(2) successfully.";
                echo $is_cli ? "$msg\n\n" : "<div class='alert alert-info' style='font-size:0.88rem;'><i class='fas fa-check me-1'></i>$msg</div>";
            } else {
                $msg = "❌ Failed to alter column: " . $conn->error;
                $errors[] = $msg;
                echo $is_cli ? "$msg\n" : "<div class='alert alert-danger' style='font-size:0.88rem;'>$msg</div>";
            }
        }
        
        // Step 4: Perform the data migration
        echo $is_cli ? "--- Migrating Data ---\n" : "<h5 style='font-weight:700;font-size:0.95rem;margin-top:1rem;'><i class='fas fa-sync-alt me-1' style='color:#2FB9C3;'></i>Migrating Data</h5>";
        
        foreach ($mapping as $old => $new) {
            if (isset($current_state[$old]) && $current_state[$old] > 0) {
                $stmt = $conn->prepare("UPDATE audio_listening SET tipe_part = ? WHERE tipe_part = ?");
                $stmt->bind_param("ss", $new, $old);
                
                if ($stmt->execute()) {
                    $affected = $stmt->affected_rows;
                    $msg = "Part '$old' → Section '$new': $affected records updated";
                    $results[] = $msg;
                    echo $is_cli ? "✅ $msg\n" : "<div class='alert alert-success' style='font-size:0.88rem;padding:0.6rem 1rem;'><i class='fas fa-check-circle me-1'></i>$msg</div>";
                } else {
                    $msg = "Failed to migrate Part '$old': " . $conn->error;
                    $errors[] = $msg;
                    echo $is_cli ? "❌ $msg\n" : "<div class='alert alert-danger' style='font-size:0.88rem;'><i class='fas fa-times-circle me-1'></i>$msg</div>";
                }
                $stmt->close();
            } else {
                $msg = "Part '$old' — no records to migrate";
                echo $is_cli ? "⏭️ $msg\n" : "<p style='font-size:0.85rem;color:#94a3b8;'><i class='fas fa-forward me-1'></i>$msg</p>";
            }
        }
        
        // Step 5: Verify
        echo $is_cli ? "\n--- Verification ---\n" : "<hr><h5 style='font-weight:700;font-size:0.95rem;'><i class='fas fa-clipboard-check me-1' style='color:#059669;'></i>Verification</h5>";
        $verify = $conn->query("SELECT tipe_part, COUNT(*) as cnt FROM audio_listening GROUP BY tipe_part ORDER BY tipe_part");
        if ($verify) {
            $section_names = [
                '1' => 'Social/Survival Conversation',
                '2' => 'Social Monologue',
                '3' => 'Academic Discussion',
                '4' => 'Academic Monologue',
            ];
            $section_colors = [
                '1' => '#2563eb',
                '2' => '#d97706',
                '3' => '#059669',
                '4' => '#7c3aed',
            ];
            echo $is_cli ? "" : "<div style='display:flex;gap:0.5rem;flex-wrap:wrap;'>";
            while ($row = $verify->fetch_assoc()) {
                $name = $section_names[$row['tipe_part']] ?? 'Unknown';
                $color = $section_colors[$row['tipe_part']] ?? '#94a3b8';
                $msg = "Section {$row['tipe_part']} ($name): {$row['cnt']} records";
                echo $is_cli ? "$msg\n" : "<div style='background:#f8fafc;border:1px solid #e2e8f0;border-radius:10px;padding:0.6rem 1rem;flex:1;min-width:200px;'><div style='font-weight:700;color:$color;font-size:0.88rem;'>Section {$row['tipe_part']}</div><div style='font-size:0.78rem;color:#64748b;'>$name</div><div style='font-size:1.1rem;font-weight:800;color:#1e293b;'>{$row['cnt']} records</div></div>";
            }
            echo $is_cli ? "" : "</div>";
        }
    }
} else {
    $msg = "❌ Could not query audio_listening table: " . $conn->error;
    echo $is_cli ? "$msg\n" : "<div class='alert alert-danger'>$msg</div>";
}

$summary = empty($errors) ? "Migration completed successfully!" : "Migration completed with " . count($errors) . " error(s).";
echo $is_cli ? "\n$summary\n" : "<hr><p style='font-weight:700;font-size:1rem;color:" . (empty($errors) ? '#059669' : '#dc2626') . ";'><i class='fas fa-" . (empty($errors) ? 'check-circle' : 'exclamation-circle') . " me-2'></i>$summary</p>
<a href='manage_listening.php' class='btn btn-primary rounded-pill px-4 mt-2'><i class='fas fa-arrow-left me-2'></i>Back to Listening</a>
</div></body></html>";
?>
