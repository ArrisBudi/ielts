<?php
require_once __DIR__ . '/config.php';

function packagesTableExists() {
    static $exists = null;
    if ($exists !== null) {
        return $exists;
    }
    global $conn;
    try {
        $res = $conn->query("SHOW TABLES LIKE 'test_packages'");
        $exists = $res && $res->num_rows > 0;
        return $exists;
    } catch (Exception $e) {
        $exists = false;
        return $exists;
    }
}

function packageQuestionsTableExists() {
    static $exists = null;
    if ($exists !== null) {
        return $exists;
    }
    global $conn;
    try {
        $res = $conn->query("SHOW TABLES LIKE 'test_package_questions'");
        $exists = $res && $res->num_rows > 0;
        return $exists;
    } catch (Exception $e) {
        $exists = false;
        return $exists;
    }
}

function getAvailablePackages($limit = 12) {
    global $conn;
    if (packagesTableExists()) {
        try {
            $stmt = $conn->prepare("SELECT id, name, description, difficulty, tags, COALESCE(price, 0) as price FROM test_packages WHERE status = 'active' ORDER BY priority DESC, id DESC LIMIT ?");
            $stmt->bind_param("i", $limit);
            $stmt->execute();
            $res = $stmt->get_result();
            $rows = [];
            while ($row = $res->fetch_assoc()) $rows[] = $row;
            if (!empty($rows)) return $rows;
        } catch (Exception $e) {
        }
    }
    return [
        ['id' => 'sim-1', 'name' => 'Full Mock Test', 'description' => 'Full IELTS Academic simulation — 4 sections (Listening 40 Qs, Reading 40 Qs, Writing 2 Tasks, Speaking 3 Parts) with section timers and band score prediction.', 'difficulty' => 'standard', 'tags' => 'full,simulation,ielts', 'price' => 200000],
        ['id' => 'focus-listening', 'name' => 'Focus Listening', 'description' => 'Intensive Listening practice — 40 questions across 4 parts covering conversations, monologues, and academic discussions.', 'difficulty' => 'standard', 'tags' => 'listening,practice,focus', 'price' => 175000],
        ['id' => 'focus-reading', 'name' => 'Focus Reading', 'description' => 'Intensive Reading practice — 40 questions across 3 academic passages covering multiple choice, True/False/Not Given, matching, and completion tasks.', 'difficulty' => 'standard', 'tags' => 'reading,practice,focus', 'price' => 150000],
        ['id' => 'focus-writing', 'name' => 'Focus Writing', 'description' => 'Writing practice — Task 1 (data description, 150+ words) and Task 2 (essay, 250+ words) with model answers.', 'difficulty' => 'standard', 'tags' => 'writing,practice,focus', 'price' => 150000]
    ];
}

function contentSetTablesExist() {
    static $exists = null;
    if ($exists !== null) {
        return $exists;
    }
    global $conn;
    try {
        foreach (['content_sets', 'content_set_questions', 'package_content_schedule'] as $table) {
            $res = $conn->query("SHOW TABLES LIKE '" . $conn->real_escape_string($table) . "'");
            if (!$res || $res->num_rows === 0) {
                $exists = false;
                return $exists;
            }
        }
        $exists = true;
        return $exists;
    } catch (Exception $e) {
        $exists = false;
        return $exists;
    }
}

function testSessionsSetColumnExists() {
    static $exists = null;
    if ($exists !== null) {
        return $exists;
    }
    global $conn;
    try {
        $res = $conn->query("SHOW COLUMNS FROM test_sessions LIKE 'set_id'");
        $exists = $res && $res->num_rows > 0;
        return $exists;
    } catch (Exception $e) {
        $exists = false;
        return $exists;
    }
}

function getActiveScheduledSetId($package_id) {
    global $conn;
    if (!contentSetTablesExist()) return null;
    try {
        $stmt = $conn->prepare("SELECT pcs.set_id FROM package_content_schedule pcs JOIN content_sets cs ON cs.id = pcs.set_id WHERE pcs.package_id = ? AND cs.status = 'active' AND CURDATE() BETWEEN pcs.period_start AND pcs.period_end ORDER BY pcs.priority DESC, pcs.id DESC LIMIT 1");
        $stmt->bind_param("s", $package_id);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        return $row ? (int)$row['set_id'] : null;
    } catch (Exception $e) {
        return null;
    }
}

function getContentSetQuestions($set_id) {
    global $conn;
    if (!contentSetTablesExist()) return null;
    try {
        $stmt = $conn->prepare("SELECT section, question_id FROM content_set_questions WHERE set_id = ? ORDER BY sequence_num ASC, id ASC");
        $stmt->bind_param("i", $set_id);
        $stmt->execute();
        $res = $stmt->get_result();
        $bySection = ['listening' => [], 'reading' => [], 'writing' => [], 'speaking' => []];
        while ($row = $res->fetch_assoc()) {
            $sec = $row['section'];
            if (!isset($bySection[$sec])) $bySection[$sec] = [];
            $bySection[$sec][] = (int)$row['question_id'];
        }
        return $bySection;
    } catch (Exception $e) {
        return null;
    }
}

function applyContentSetIdToSession($test_session, $set_id) {
    global $conn;
    if (!testSessionsSetColumnExists()) return false;
    try {
        $setId = $set_id !== null ? (int)$set_id : null;
        if ($setId !== null && $setId > 0) {
            $stmt = $conn->prepare("UPDATE test_sessions SET set_id = ? WHERE test_session = ?");
            $stmt->bind_param("is", $setId, $test_session);
        } else {
            $stmt = $conn->prepare("UPDATE test_sessions SET set_id = NULL WHERE test_session = ?");
            $stmt->bind_param("s", $test_session);
        }
        return $stmt->execute();
    } catch (Exception $e) {
        return false;
    }
}

function getPackageQuestions($package_id) {
    global $conn;
    if (!packageQuestionsTableExists()) return null;
    try {
        $stmt = $conn->prepare("SELECT section, question_id FROM test_package_questions WHERE package_id = ? ORDER BY section, sequence_num ASC");
        $stmt->bind_param("s", $package_id);
        $stmt->execute();
        $res = $stmt->get_result();
        $bySection = ['listening' => [], 'reading' => [], 'writing' => [], 'speaking' => []];
        while ($row = $res->fetch_assoc()) {
            $sec = $row['section'];
            if (!isset($bySection[$sec])) $bySection[$sec] = [];
            $bySection[$sec][] = (int)$row['question_id'];
        }
        return $bySection;
    } catch (Exception $e) {
        return null;
    }
}

function seedTestFromPackage($test_session, $user_id, $package_id) {
    global $conn;

    $usedSetId = null;
    $pkg = null;

    if (contentSetTablesExist()) {
        $scheduledSetId = getActiveScheduledSetId($package_id);
        if ($scheduledSetId) {
            $candidate = getContentSetQuestions($scheduledSetId);
            if ($candidate) {
                $total = 0;
                foreach ($candidate as $list) {
                    $total += count($list);
                }
                if ($total > 0) {
                    $pkg = $candidate;
                    $usedSetId = $scheduledSetId;
                }
            }
        }
    }

    if (!$pkg) {
        $pkg = getPackageQuestions($package_id);
    }
    if (!$pkg) return false;

    // For listening: re-sort questions by audio_id to ensure audio grouping
    $listeningList = $pkg['listening'] ?? [];
    if (!empty($listeningList)) {
        $qidPlaceholders = implode(',', array_map('intval', $listeningList));
        $audioMap = [];
        $result = $conn->query("SELECT id, audio_id FROM ielts_listening_questions WHERE id IN ($qidPlaceholders)");
        if ($result) {
            while ($row = $result->fetch_assoc()) {
                $audioMap[(int)$row['id']] = (int)$row['audio_id'];
            }
        }

        // Group questions by audio, preserving order of first appearance
        $audioGroups = [];
        $audioOrder = [];
        foreach ($listeningList as $idx => $qid) {
            $audioId = $audioMap[$qid] ?? 0;
            if (!isset($audioGroups[$audioId])) {
                $audioGroups[$audioId] = [];
                $audioOrder[$audioId] = $idx;
            }
            $audioGroups[$audioId][] = $qid;
        }

        uksort($audioGroups, function($a, $b) use ($audioOrder) {
            return $audioOrder[$a] - $audioOrder[$b];
        });

        $listeningList = [];
        foreach ($audioGroups as $groupQuestions) {
            foreach ($groupQuestions as $qid) {
                $listeningList[] = $qid;
            }
        }
    }

    $values = [];
    $types = '';
    $params = [];
    // IELTS 4-section format
    $sectionLists = [
        'listening' => ['list' => $listeningList, 'max' => 40],
        'reading'   => ['list' => $pkg['reading'] ?? [], 'max' => 40],
        'writing'   => ['list' => $pkg['writing'] ?? [], 'max' => 2],
        'speaking'  => ['list' => $pkg['speaking'] ?? [], 'max' => 3],
    ];
    foreach ($sectionLists as $sec => $info) {
        $list = $info['list'];
        $max = $info['max'];
        if (empty($list)) continue;
        $order = 1;
        foreach ($list as $qid) {
            if ($order > $max) break;
            $values[] = "(?, ?, ?, ?, ?)";
            $params[] = $test_session;
            $params[] = $user_id;
            $params[] = $qid;
            $params[] = $sec;
            $params[] = $order++;
            $types .= 'siisi';
        }
    }
    if (empty($values)) return false;
    $sql = "INSERT INTO test_questions (test_session, user_id, question_id, section, question_order) VALUES " . implode(', ', $values);
    $stmt = $conn->prepare($sql);
    $stmt->bind_param($types, ...$params);
    $ok = $stmt->execute();
    if ($ok) {
        if (session_status() === PHP_SESSION_ACTIVE) {
            $_SESSION['test_content_set_id'] = $usedSetId;
        }
        if (testSessionsSetColumnExists()) {
            applyContentSetIdToSession($test_session, $usedSetId);
        }
    }
    return $ok;
}

function getLatestUserTestSession($user_id) {
    global $conn;
    try {
        $stmt = $conn->prepare("SELECT test_session FROM test_results WHERE id_user = ? ORDER BY completed_at DESC LIMIT 1");
        $stmt->bind_param("i", $user_id);
        $stmt->execute();
        $res = $stmt->get_result()->fetch_assoc();
        return $res['test_session'] ?? null;
    } catch (Exception $e) {
        return null;
    }
}

function getRecommendedPackageForUser($user_id) {
    global $conn;
    $session = getLatestUserTestSession($user_id);
    $weak = null;
    if ($session) {
        try {
            $stmt = $conn->prepare("SELECT listening_band, reading_band, writing_band, speaking_band FROM test_results WHERE test_session = ? AND id_user = ?");
            $stmt->bind_param("si", $session, $user_id);
            $stmt->execute();
            $r = $stmt->get_result()->fetch_assoc();
            if ($r) {
                $bands = [
                    'listening' => (float)($r['listening_band'] ?? 0),
                    'reading' => (float)($r['reading_band'] ?? 0),
                    'writing' => (float)($r['writing_band'] ?? 0),
                    'speaking' => (float)($r['speaking_band'] ?? 0)
                ];
                asort($bands);
                $weak = array_key_first($bands);
            }
        } catch (Exception $e) {
        }
    }
    if (!$weak) $weak = 'listening';
    $map = [
        'listening' => ['id' => 'focus-listening', 'name' => 'Focus Listening'],
        'reading' => ['id' => 'focus-reading', 'name' => 'Focus Reading'],
        'writing' => ['id' => 'focus-writing', 'name' => 'Focus Writing'],
        'speaking' => ['id' => 'focus-listening', 'name' => 'Focus Listening'] // fallback
    ];
    return $map[$weak];
}

function getPackageById($package_id) {
    global $conn;
    if (!packagesTableExists()) return null;
    try {
        $stmt = $conn->prepare("SELECT * FROM test_packages WHERE id = ?");
        $stmt->bind_param("s", $package_id);
        $stmt->execute();
        return $stmt->get_result()->fetch_assoc();
    } catch (Exception $e) {
        return null;
    }
}

function getUserRetakeCount($user_id, $package_id) {
    global $conn;
    try {
        $stmt = $conn->prepare("SELECT COUNT(*) as cnt FROM test_sessions WHERE user_id = ? AND package_id = ? AND status = 'completed'");
        $stmt->bind_param("is", $user_id, $package_id);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        return (int)($row['cnt'] ?? 0);
    } catch (Exception $e) {
        return 0;
    }
}

/**
 * Check if user can access a package (payment + retake limit + expiry)
 * Returns ['allowed' => bool, 'reason' => string]
 */
function isPackageAccessible($user_id, $package_id) {
    global $conn;
    
    $pkg = getPackageById($package_id);
    if (!$pkg) {
        return ['allowed' => false, 'reason' => 'not_found'];
    }
    
    $price = (int)($pkg['price'] ?? 0);
    $max_retakes = (int)($pkg['max_retakes'] ?? 0);
    $expiry_days = (int)($pkg['expiry_days'] ?? 0);
    
    // Free package — skip payment check
    if ($price <= 0) {
        // Still check retakes for free packages
        if ($max_retakes > 0) {
            $count = getUserRetakeCount($user_id, $package_id);
            if ($count >= $max_retakes) {
                return ['allowed' => false, 'reason' => "Anda sudah mencapai batas maksimal $max_retakes kali percobaan untuk paket ini."];
            }
        }
        return ['allowed' => true, 'reason' => '', 'retakes_used' => getUserRetakeCount($user_id, $package_id), 'max_retakes' => $max_retakes];
    }
    
    // Paid package — check payment
    require_once __DIR__ . '/TripayHelper.php';
    if (!TripayHelper::hasUserPaid($conn, $user_id, $package_id)) {
        return ['allowed' => false, 'reason' => 'unpaid'];
    }
    
    // Check expiry
    if ($expiry_days > 0) {
        try {
            $stmt = $conn->prepare("SELECT paid_at FROM payments WHERE user_id = ? AND package_id = ? AND status = 'PAID' ORDER BY paid_at DESC LIMIT 1");
            $stmt->bind_param("is", $user_id, $package_id);
            $stmt->execute();
            $payment = $stmt->get_result()->fetch_assoc();
            
            if ($payment && !empty($payment['paid_at'])) {
                $paid_date = strtotime($payment['paid_at']);
                $expiry_date = $paid_date + ($expiry_days * 86400);
                if (time() > $expiry_date) {
                    $expiry_formatted = date('d M Y', $expiry_date);
                    return ['allowed' => false, 'reason' => "Akses paket ini sudah kadaluarsa sejak $expiry_formatted."];
                }
            }
        } catch (Exception $e) {
            // If payments table doesn't exist, skip expiry check
        }
    }
    
    // Check retake limit
    if ($max_retakes > 0) {
        $count = getUserRetakeCount($user_id, $package_id);
        if ($count >= $max_retakes) {
            return ['allowed' => false, 'reason' => "Anda sudah mencapai batas maksimal $max_retakes kali percobaan untuk paket ini."];
        }
        return ['allowed' => true, 'reason' => '', 'retakes_used' => $count, 'max_retakes' => $max_retakes];
    }
    
    return ['allowed' => true, 'reason' => '', 'retakes_used' => getUserRetakeCount($user_id, $package_id), 'max_retakes' => $max_retakes];
}

