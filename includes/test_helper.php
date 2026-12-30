<?php
// Helper functions for test management

if (!function_exists('generateTestSession')) {
    function generateTestSession()
    {
        return 'test_' . date('Ymd_His') . '_' . bin2hex(random_bytes(8));
    }
}

if (!function_exists('getQuestionsForCurrentAudio')) {
    function getQuestionsForCurrentAudio($test_session, $section, $question_num)
    {
        global $conn;

        if ($section !== 'listening')
            return [];

        // OPTIMIZED: Single query using subquery - combines 2 queries into 1
        $stmt = $conn->prepare("
            SELECT sl.*, tq.question_id, tq.question_order
            FROM test_questions tq 
            JOIN ielts_listening_questions sl ON tq.question_id = sl.id 
            WHERE tq.test_session = ? 
              AND tq.section = 'listening' 
              AND sl.audio_id = (
                  SELECT sl2.audio_id 
                  FROM test_questions tq2 
                  JOIN ielts_listening_questions sl2 ON tq2.question_id = sl2.id 
                  WHERE tq2.test_session = ? AND tq2.section = 'listening' AND tq2.question_order = ?
              )
            ORDER BY tq.question_order
        ");
        $stmt->bind_param("ssi", $test_session, $test_session, $question_num);
        $stmt->execute();
        return $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    }
}

if (!function_exists('getSectionProgress')) {
    function getSectionProgress($test_session, $section)
    {
        global $conn;

        // Get all answered questions for this section
        // Added COLLATE utf8mb4_unicode_ci to fix Illegal mix of collations error
        $stmt = $conn->prepare("
            SELECT tq.question_order, ju.jawaban 
            FROM test_questions tq
            LEFT JOIN jawaban_user ju ON tq.question_id = ju.id_soal 
                AND ju.test_session COLLATE utf8mb4_unicode_ci = tq.test_session COLLATE utf8mb4_unicode_ci
                AND ju.section = tq.section
            WHERE tq.test_session = ? AND tq.section = ?
            ORDER BY tq.question_order ASC
        ");
        $stmt->bind_param("ss", $test_session, $section);
        $stmt->execute();
        $result = $stmt->get_result();

        $progress = [];
        while ($row = $result->fetch_assoc()) {
            $progress[$row['question_order']] = !empty($row['jawaban']);
        }

        return $progress;
    }
}

if (!function_exists('getTimerSettings')) {
    function getTimerSettings()
    {
        return [
            'listening' => 30 * 60,  // 30 min for 40 questions (IELTS standard)
            'reading' => 60 * 60,    // 60 min for 40 questions
            'writing' => 60 * 60,    // 60 min for 2 tasks
            'speaking' => 15 * 60    // ~14 min for 3 parts
        ];
    }
}

if (!function_exists('getActiveTestSessionRow')) {
    function getActiveTestSessionRow($user_id, $package_id = null)
    {
        global $conn;
        if ($package_id === null || $package_id === '') {
            $stmt = $conn->prepare("SELECT * FROM test_sessions WHERE user_id = ? AND status = 'active' AND package_id IS NULL ORDER BY updated_at DESC LIMIT 1");
            if (!$stmt) {
                return null;
            }
            $stmt->bind_param("i", $user_id);
        } else {
            $stmt = $conn->prepare("SELECT * FROM test_sessions WHERE user_id = ? AND status = 'active' AND package_id = ? ORDER BY updated_at DESC LIMIT 1");
            if (!$stmt) {
                return null;
            }
            $stmt->bind_param("is", $user_id, $package_id);
        }
        $stmt->execute();
        return $stmt->get_result()->fetch_assoc();
    }
}

if (!function_exists('getLatestActiveTestSessionRow')) {
    function getLatestActiveTestSessionRow($user_id)
    {
        global $conn;
        $stmt = $conn->prepare("SELECT * FROM test_sessions WHERE user_id = ? AND status = 'active' ORDER BY updated_at DESC LIMIT 1");
        if (!$stmt) {
            return null;
        }
        $stmt->bind_param("i", $user_id);
        $stmt->execute();
        return $stmt->get_result()->fetch_assoc();
    }
}

if (!function_exists('getAllActiveSessions')) {
    function getAllActiveSessions($user_id, $limit = 5)
    {
        global $conn;
        $stmt = $conn->prepare("SELECT * FROM test_sessions WHERE user_id = ? AND status = 'active' ORDER BY updated_at DESC LIMIT ?");
        if (!$stmt) return [];
        $stmt->bind_param("ii", $user_id, $limit);
        $stmt->execute();
        $result = $stmt->get_result();
        $rows = [];
        while ($row = $result->fetch_assoc()) $rows[] = $row;
        return $rows;
    }
}

if (!function_exists('getTestSessionRow')) {
    function getTestSessionRow($test_session, $user_id)
    {
        global $conn;
        $stmt = $conn->prepare("SELECT * FROM test_sessions WHERE test_session = ? AND user_id = ? LIMIT 1");
        if (!$stmt) {
            return null;
        }
        $stmt->bind_param("si", $test_session, $user_id);
        $stmt->execute();
        return $stmt->get_result()->fetch_assoc();
    }
}

if (!function_exists('upsertTestSession')) {
    function upsertTestSession($test_session, $user_id, $test_type, $section, $question_num, $test_started_at, $section_started_at, $package_id = null)
    {
        global $conn;
        $stmt = $conn->prepare("
            INSERT INTO test_sessions 
            (test_session, user_id, package_id, test_type, status, current_section, current_question, test_started_at, section_started_at, last_activity_at) 
            VALUES (?, ?, ?, ?, 'active', ?, ?, FROM_UNIXTIME(?), FROM_UNIXTIME(?), NOW())
            ON DUPLICATE KEY UPDATE 
                package_id = VALUES(package_id),
                test_type = VALUES(test_type),
                status = 'active',
                current_section = VALUES(current_section),
                current_question = VALUES(current_question),
                test_started_at = COALESCE(test_started_at, VALUES(test_started_at)),
                section_started_at = VALUES(section_started_at),
                last_activity_at = NOW()
        ");
        if (!$stmt) {
            return false;
        }
        $stmt->bind_param("sisssiii", $test_session, $user_id, $package_id, $test_type, $section, $question_num, $test_started_at, $section_started_at);
        return $stmt->execute();
    }
}

if (!function_exists('updateTestSessionProgress')) {
    function updateTestSessionProgress($test_session, $user_id, $section, $question_num)
    {
        global $conn;
        $stmt = $conn->prepare("UPDATE test_sessions SET current_section = ?, current_question = ?, last_activity_at = NOW() WHERE test_session = ? AND user_id = ? AND status = 'active'");
        if (!$stmt) {
            return false;
        }
        $stmt->bind_param("sisi", $section, $question_num, $test_session, $user_id);
        return $stmt->execute();
    }
}

if (!function_exists('updateSectionStart')) {
    function updateSectionStart($test_session, $user_id, $section)
    {
        global $conn;
        $stmt = $conn->prepare("UPDATE test_sessions SET current_section = ?, current_question = 1, section_started_at = NOW(), last_activity_at = NOW() WHERE test_session = ? AND user_id = ? AND status = 'active'");
        if (!$stmt) {
            return false;
        }
        $stmt->bind_param("ssi", $section, $test_session, $user_id);
        return $stmt->execute();
    }
}

if (!function_exists('markTestSessionCompleted')) {
    function markTestSessionCompleted($test_session, $user_id)
    {
        global $conn;
        $stmt = $conn->prepare("UPDATE test_sessions SET status = 'completed', last_activity_at = NOW() WHERE test_session = ? AND user_id = ?");
        if (!$stmt) {
            return false;
        }
        $stmt->bind_param("si", $test_session, $user_id);
        return $stmt->execute();
    }
}

if (!function_exists('markActiveSessionsAbandoned')) {
    function markActiveSessionsAbandoned($user_id, $package_id = null)
    {
        global $conn;
        if ($package_id === null || $package_id === '') {
            $stmt = $conn->prepare("UPDATE test_sessions SET status = 'abandoned', last_activity_at = NOW() WHERE user_id = ? AND status = 'active' AND package_id IS NULL");
            if (!$stmt) {
                return false;
            }
            $stmt->bind_param("i", $user_id);
        } else {
            $stmt = $conn->prepare("UPDATE test_sessions SET status = 'abandoned', last_activity_at = NOW() WHERE user_id = ? AND status = 'active' AND package_id = ?");
            if (!$stmt) {
                return false;
            }
            $stmt->bind_param("is", $user_id, $package_id);
        }
        return $stmt->execute();
    }
}

if (!function_exists('abandonAllActiveSessions')) {
    /**
     * Abandon ALL active test sessions for a user (across all packages).
     * Use this when starting a completely new test to prevent stale session conflicts.
     */
    function abandonAllActiveSessions($user_id)
    {
        global $conn;
        $stmt = $conn->prepare("UPDATE test_sessions SET status = 'abandoned', last_activity_at = NOW() WHERE user_id = ? AND status = 'active'");
        if (!$stmt) {
            return false;
        }
        $stmt->bind_param("i", $user_id);
        return $stmt->execute();
    }
}

if (!function_exists('clearTestSessionFromPHP')) {
    /**
     * Clear all test-related PHP session variables
     */
    function clearTestSessionFromPHP()
    {
        unset($_SESSION['test_session']);
        unset($_SESSION['test_start_time']);
        unset($_SESSION['test_type']);
        unset($_SESSION['current_section']);
        unset($_SESSION['section_start_time']);
    }
}

if (!function_exists('logTestViolation')) {
    function logTestViolation($test_session, $user_id, $type)
    {
        global $conn;
        $stmt = $conn->prepare("UPDATE test_sessions SET violation_count = violation_count + 1, last_violation_type = ?, last_violation_at = NOW(), last_activity_at = NOW() WHERE test_session = ? AND user_id = ? AND status = 'active'");
        if (!$stmt) {
            return 0;
        }
        $stmt->bind_param("ssi", $type, $test_session, $user_id);
        $stmt->execute();
        $stmt = $conn->prepare("SELECT violation_count FROM test_sessions WHERE test_session = ? AND user_id = ? LIMIT 1");
        if (!$stmt) {
            return 0;
        }
        $stmt->bind_param("si", $test_session, $user_id);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        return (int)($row['violation_count'] ?? 0);
    }
}

if (!function_exists('getRemainingTimeForSection')) {
    function getRemainingTimeForSection($test_session, $user_id, $section)
    {
        $timer_settings = getTimerSettings();
        $row = getTestSessionRow($test_session, $user_id);
        if (!$row || empty($row['section_started_at'])) {
            $section_start_time = $_SESSION['section_start_time'] ?? time();
        } else {
            $section_start_time = strtotime($row['section_started_at']);
        }
        $elapsed_time = time() - $section_start_time;
        return max(0, ($timer_settings[$section] ?? 0) - $elapsed_time);
    }
}

// --- Missing Functions Restored ---

if (!function_exists('ensureAudioGroupContiguity')) {
    /**
     * Safety net: re-order listening questions so that all questions
     * sharing the same id_audio are contiguous.
     * Preserves the first-seen order of each audio group.
     */
    function ensureAudioGroupContiguity($questions)
    {
        if (empty($questions)) return $questions;

        $groups = [];       // id_audio => [questions]
        $seenOrder = [];    // id_audio => first position seen

        foreach ($questions as $idx => $q) {
            $audioId = $q['id_audio'] ?? 0;
            if (!isset($groups[$audioId])) {
                $groups[$audioId] = [];
                $seenOrder[$audioId] = $idx;
            }
            $groups[$audioId][] = $q;
        }

        // Sort groups by their first-seen position (preserves Part A→B→C order)
        uksort($groups, function ($a, $b) use ($seenOrder) {
            return $seenOrder[$a] - $seenOrder[$b];
        });

        // Flatten back
        $result = [];
        foreach ($groups as $audioQuestions) {
            foreach ($audioQuestions as $q) {
                $result[] = $q;
            }
        }

        return $result;
    }
}

if (!function_exists('generateRandomizedQuestions')) {
    function generateRandomizedQuestions($test_session, $user_id)
    {
        global $conn;

        $listening = [];
        $reading = [];
        $writing = [];
        $speaking = [];

        // 1. LISTENING (40 questions, usually 4 parts)
        // Group by id_audio. We'll grab audios randomly until we have 40 questions.
        $stmt_audio = $conn->query("
            SELECT DISTINCT audio_id FROM ielts_listening_questions WHERE status = 'active' ORDER BY RAND()
        ");
        if ($stmt_audio) {
            $l_count = 0;
            while ($audio = $stmt_audio->fetch_assoc()) {
                if ($l_count >= 40) break;
                
                $qStmt = $conn->prepare("SELECT id, 'listening' as section FROM ielts_listening_questions WHERE audio_id = ? AND status = 'active' ORDER BY question_number");
                $qStmt->bind_param("i", $audio['audio_id']);
                $qStmt->execute();
                $qResult = $qStmt->get_result()->fetch_all(MYSQLI_ASSOC);
                
                foreach ($qResult as $q) {
                    $listening[] = $q;
                    $l_count++;
                }
            }
        }
        $listening = array_slice($listening, 0, 40); // Cap at exactly 40

        // 2. READING (40 questions, usually 3 passages)
        $stmt_passage = $conn->query("
            SELECT DISTINCT passage_id FROM ielts_reading_questions WHERE status = 'active' ORDER BY RAND()
        ");
        if ($stmt_passage) {
            $r_count = 0;
            while ($passage = $stmt_passage->fetch_assoc()) {
                if ($r_count >= 40) break;
                
                $qStmt = $conn->prepare("SELECT id, 'reading' as section FROM ielts_reading_questions WHERE passage_id = ? AND status = 'active' ORDER BY question_number");
                $qStmt->bind_param("i", $passage['passage_id']);
                $qStmt->execute();
                $qResult = $qStmt->get_result()->fetch_all(MYSQLI_ASSOC);
                
                foreach ($qResult as $q) {
                    $reading[] = $q;
                    $r_count++;
                }
            }
        }
        $reading = array_slice($reading, 0, 40); // Cap at exactly 40

        // 3. WRITING (2 tasks: Task 1 and Task 2)
        // Grab one Task 1
        $w1 = $conn->query("SELECT id, 'writing' as section FROM ielts_writing_prompts WHERE task_number = 1 AND status = 'active' ORDER BY RAND() LIMIT 1");
        if ($w1 && $row = $w1->fetch_assoc()) $writing[] = $row;
        
        // Grab one Task 2
        $w2 = $conn->query("SELECT id, 'writing' as section FROM ielts_writing_prompts WHERE task_number = 2 AND status = 'active' ORDER BY RAND() LIMIT 1");
        if ($w2 && $row = $w2->fetch_assoc()) $writing[] = $row;

        // 4. SPEAKING (3 parts)
        // Grab one Part 1
        $s1 = $conn->query("SELECT id, 'speaking' as section FROM ielts_speaking_prompts WHERE part_number = 1 AND status = 'active' ORDER BY RAND() LIMIT 1");
        if ($s1 && $row = $s1->fetch_assoc()) $speaking[] = $row;
        
        // Grab one Part 2
        $s2 = $conn->query("SELECT id, 'speaking' as section FROM ielts_speaking_prompts WHERE part_number = 2 AND status = 'active' ORDER BY RAND() LIMIT 1");
        if ($s2 && $row = $s2->fetch_assoc()) $speaking[] = $row;

        // Grab one Part 3
        $s3 = $conn->query("SELECT id, 'speaking' as section FROM ielts_speaking_prompts WHERE part_number = 3 AND status = 'active' ORDER BY RAND() LIMIT 1");
        if ($s3 && $row = $s3->fetch_assoc()) $speaking[] = $row;

        // ============================================================
        // BUILD & INSERT
        // ============================================================
        $all_questions = array_merge($listening, $reading, $writing, $speaking);

        $order_listening = 1;
        $order_reading = 1;
        $order_writing = 1;
        $order_speaking = 1;

        $values = [];
        $params = [];
        $types = '';
        
        foreach ($all_questions as $q) {
            $order = 0;
            if ($q['section'] == 'listening') $order = $order_listening++;
            elseif ($q['section'] == 'reading') $order = $order_reading++;
            elseif ($q['section'] == 'writing') $order = $order_writing++;
            elseif ($q['section'] == 'speaking') $order = $order_speaking++;

            $values[] = "(?, ?, ?, ?, ?)";
            $params[] = $test_session;
            $params[] = $user_id;
            $params[] = $q['id'];
            $params[] = $q['section'];
            $params[] = $order;
            $types .= 'siisi';
        }

        if (!empty($values)) {
            $sql = "INSERT INTO test_questions (test_session, user_id, question_id, section, question_order) VALUES " . implode(', ', $values);
            $stmt = $conn->prepare($sql);
            $stmt->bind_param($types, ...$params);
            $stmt->execute();
        }
    }
}

if (!function_exists('generateTrialQuestions')) {
    function generateTrialQuestions($test_session, $user_id, $section)
    {
        global $conn;

        $table = '';
        if ($section == 'listening')
            $table = 'ielts_listening_questions';
        elseif ($section == 'reading')
            $table = 'ielts_reading_questions';
        elseif ($section == 'writing')
            $table = 'ielts_writing_prompts';
        elseif ($section == 'speaking')
            $table = 'ielts_speaking_prompts';

        if (empty($table))
            return;

        $trialTarget = 15;
        $questions = [];

        if ($section == 'listening') {
            // For listening: select by audio group to keep audio-question sync
            $audioResult = $conn->query("
                SELECT DISTINCT audio_id FROM ielts_listening_questions WHERE status = 'active' ORDER BY RAND()
            ");
            if ($audioResult) {
                while ($audioRow = $audioResult->fetch_assoc()) {
                    if (count($questions) >= $trialTarget) break;
                    $qResult = $conn->query("
                        SELECT id as id_soal FROM ielts_listening_questions
                        WHERE audio_id = {$audioRow['audio_id']} AND status = 'active'
                        ORDER BY id
                    ");
                    if ($qResult) {
                        while ($q = $qResult->fetch_assoc()) {
                            $questions[] = $q;
                        }
                    }
                }
            }
            // Trim to target but don't cut mid-group
            if (count($questions) > $trialTarget) {
                $cutAt = $trialTarget;
                $questions = array_slice($questions, 0, max($trialTarget, $cutAt));
            }
        } elseif ($section == 'reading') {
            $stmt = $conn->prepare("SELECT id as id_soal FROM ielts_reading_questions WHERE status = 'active' ORDER BY RAND() LIMIT $trialTarget");
            $stmt->execute();
            $questions = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        } elseif ($section == 'writing') {
            // Writing: one Task 1 + one Task 2 prompt
            for ($task = 1; $task <= 2; $task++) {
                $stmt = $conn->prepare("SELECT id as id_soal FROM ielts_writing_prompts WHERE task_number = ? AND status = 'active' ORDER BY RAND() LIMIT 1");
                if (!$stmt) continue;
                $stmt->bind_param("i", $task);
                $stmt->execute();
                $row = $stmt->get_result()->fetch_assoc();
                $stmt->close();
                if ($row) $questions[] = $row;
            }
        } elseif ($section == 'speaking') {
            // Speaking: one prompt for each of Part 1, 2, 3
            for ($part = 1; $part <= 3; $part++) {
                $stmt = $conn->prepare("SELECT id as id_soal FROM ielts_speaking_prompts WHERE part_number = ? AND status = 'active' ORDER BY RAND() LIMIT 1");
                if (!$stmt) continue;
                $stmt->bind_param("i", $part);
                $stmt->execute();
                $row = $stmt->get_result()->fetch_assoc();
                $stmt->close();
                if ($row) $questions[] = $row;
            }
        }

        $order_num = 1;
        $sql = "INSERT INTO test_questions (test_session, user_id, question_id, section, question_order) VALUES (?, ?, ?, ?, ?)";
        $stmt = $conn->prepare($sql);

        foreach ($questions as $q) {
            $current_order = $order_num;
            $stmt->bind_param("siisi", $test_session, $user_id, $q['id_soal'], $section, $current_order);
            $stmt->execute();
            $order_num++;
        }
    }
}

if (!function_exists('getRandomizedQuestion')) {
    function getRandomizedQuestion($test_session, $section, $order)
    {
        global $conn;

        $table = '';
        if ($section == 'listening')
            $table = 'ielts_listening_questions';
        elseif ($section == 'reading')
            $table = 'ielts_reading_questions';
        elseif ($section == 'writing')
            $table = 'ielts_writing_prompts';
        elseif ($section == 'speaking')
            $table = 'ielts_speaking_prompts';

        if (empty($table))
            return null;

        $sql = "
            SELECT s.*, tq.question_order, tq.question_id 
            FROM test_questions tq
            JOIN $table s ON tq.question_id = s.id
            WHERE tq.test_session = ? AND tq.section = ? AND tq.question_order = ?
        ";

        $stmt = $conn->prepare($sql);
        if (!$stmt)
            return null;

        $stmt->bind_param("ssi", $test_session, $section, $order);
        $stmt->execute();
        return $stmt->get_result()->fetch_assoc();
    }
}

if (!function_exists('ieltsTableExists')) {
    function ieltsTableExists($table)
    {
        global $conn;
        static $cache = [];
        if (isset($cache[$table])) {
            return $cache[$table];
        }
        try {
            $stmt = $conn->prepare("SHOW TABLES LIKE ?");
            if (!$stmt) {
                $cache[$table] = false;
                return false;
            }
            $stmt->bind_param("s", $table);
            $stmt->execute();
            $exists = $stmt->get_result()->num_rows > 0;
            $stmt->close();
        } catch (Throwable $e) {
            error_log('ieltsTableExists failed: ' . $e->getMessage());
            $exists = false;
        }
        $cache[$table] = $exists;
        return $exists;
    }
}

if (!function_exists('saveIeltsFreeTextResponse')) {
    /**
     * Persist IELTS writing/speaking free-text responses into their dedicated tables.
     * Never throws; returns false on missing tables/prompts or DB errors.
     */
    function saveIeltsFreeTextResponse($user_id, $test_session, $section, $prompt_id, $answer)
    {
        global $conn;

        $user_id = (int)$user_id;
        $prompt_id = (int)$prompt_id;
        $answer = ($answer === null) ? '' : (string)$answer;

        if ($user_id <= 0 || $prompt_id <= 0 || empty($test_session) || trim($answer) === '') {
            return false;
        }

        $configs = [
            'writing' => [
                'table' => 'ielts_writing_responses',
                'prompt_table' => 'ielts_writing_prompts',
                'number_col' => 'task_number',
            ],
            'speaking' => [
                'table' => 'ielts_speaking_responses',
                'prompt_table' => 'ielts_speaking_prompts',
                'number_col' => 'part_number',
            ],
        ];

        if (!isset($configs[$section])) {
            return false;
        }
        $cfg = $configs[$section];

        try {
            if (!ieltsTableExists($cfg['table']) || !ieltsTableExists($cfg['prompt_table'])) {
                return false;
            }

            $number_col = $cfg['number_col'];
            $prompt_table = $cfg['prompt_table'];
            $pstmt = $conn->prepare("SELECT $number_col AS number_value FROM $prompt_table WHERE id = ?");
            if (!$pstmt) {
                return false;
            }
            $pstmt->bind_param("i", $prompt_id);
            $pstmt->execute();
            $prow = $pstmt->get_result()->fetch_assoc();
            $pstmt->close();

            if (!$prow || $prow['number_value'] === null) {
                error_log("saveIeltsFreeTextResponse: prompt $prompt_id not found in $prompt_table");
                return false;
            }
            $number_value = (int)$prow['number_value'];
            $word_count = str_word_count($answer);
            $table = $cfg['table'];

            $check = $conn->prepare("SELECT id FROM $table WHERE user_id = ? AND test_session = ? AND prompt_id = ?");
            if (!$check) {
                return false;
            }
            $check->bind_param("iss", $user_id, $test_session, $prompt_id);
            $check->execute();
            $existing = $check->get_result()->fetch_assoc();
            $check->close();

            if ($existing) {
                $upd = $conn->prepare("UPDATE $table SET response_text = ?, word_count = ?, submitted_at = NOW() WHERE id = ?");
                if (!$upd) {
                    return false;
                }
                $upd->bind_param("sii", $answer, $word_count, $existing['id']);
                $ok = $upd->execute();
                $upd->close();
                return (bool)$ok;
            }

            $ins = $conn->prepare("INSERT INTO $table (user_id, test_session, prompt_id, $number_col, response_text, word_count) VALUES (?, ?, ?, ?, ?, ?)");
            if (!$ins) {
                return false;
            }
            $ins->bind_param("isisii", $user_id, $test_session, $prompt_id, $number_value, $answer, $word_count);
            $ok = $ins->execute();
            $ins->close();
            return (bool)$ok;
        } catch (Throwable $e) {
            error_log('saveIeltsFreeTextResponse failed: ' . $e->getMessage());
            return false;
        }
    }
}

if (!function_exists('getSpeakingResponseAudioPath')) {
    function getSpeakingResponseAudioPath($user_id, $test_session, $prompt_id)
    {
        global $conn;
        try {
            if (!ieltsTableExists('ielts_speaking_responses')) {
                return null;
            }
            static $has_audio_col = null;
            if ($has_audio_col === null) {
                $col = $conn->query("SHOW COLUMNS FROM ielts_speaking_responses LIKE 'audio_path'");
                $has_audio_col = ($col && $col->num_rows > 0);
            }
            if (!$has_audio_col) {
                return null;
            }
            $stmt = $conn->prepare("SELECT audio_path FROM ielts_speaking_responses WHERE user_id = ? AND test_session = ? AND prompt_id = ? ORDER BY id DESC LIMIT 1");
            if (!$stmt) {
                return null;
            }
            $stmt->bind_param("iss", $user_id, $test_session, $prompt_id);
            $stmt->execute();
            $row = $stmt->get_result()->fetch_assoc();
            $stmt->close();
            return $row['audio_path'] ?? null;
        } catch (Throwable $e) {
            error_log('getSpeakingResponseAudioPath failed: ' . $e->getMessage());
            return null;
        }
    }
}

if (!function_exists('getIeltsFreeTextResponseRow')) {
    /**
     * Fetch the latest writing/speaking response row for a user/session/prompt.
     * Optionally select by response id (still verified against user + session).
     */
    function getIeltsFreeTextResponseRow($user_id, $test_session, $section, $prompt_id = 0, $response_id = 0)
    {
        global $conn;
        $user_id = (int)$user_id;
        $prompt_id = (int)$prompt_id;
        $response_id = (int)$response_id;
        $table_map = [
            'writing' => 'ielts_writing_responses',
            'speaking' => 'ielts_speaking_responses',
        ];
        if (!isset($table_map[$section]) || $user_id <= 0 || empty($test_session)) {
            return null;
        }
        $table = $table_map[$section];
        try {
            if (!ieltsTableExists($table)) {
                return null;
            }
            if ($response_id > 0) {
                $stmt = $conn->prepare("SELECT * FROM $table WHERE id = ? AND user_id = ? AND test_session = ? LIMIT 1");
                if (!$stmt) return null;
                $stmt->bind_param("iis", $response_id, $user_id, $test_session);
            } elseif ($prompt_id > 0) {
                $stmt = $conn->prepare("SELECT * FROM $table WHERE user_id = ? AND test_session = ? AND prompt_id = ? ORDER BY id DESC LIMIT 1");
                if (!$stmt) return null;
                $stmt->bind_param("isi", $user_id, $test_session, $prompt_id);
            } else {
                return null;
            }
            $stmt->execute();
            $row = $stmt->get_result()->fetch_assoc();
            $stmt->close();
            return $row ?: null;
        } catch (Throwable $e) {
            error_log('getIeltsFreeTextResponseRow failed: ' . $e->getMessage());
            return null;
        }
    }
}

if (!function_exists('saveIeltsAIResponseScore')) {
    /**
     * Persist AI criterion scores, band score and feedback onto a response row.
     * Only updates the row when it belongs to the given user and test session.
     * Returns true on success, false otherwise (never throws).
     */
    function saveIeltsAIResponseScore($section, $response_id, $user_id, $test_session, $scores)
    {
        global $conn;
        $response_id = (int)$response_id;
        $user_id = (int)$user_id;
        if ($response_id <= 0 || $user_id <= 0 || empty($test_session) || !is_array($scores)) {
            return false;
        }

        $configs = [
            'writing' => [
                'table' => 'ielts_writing_responses',
                'columns' => ['task_achievement', 'coherence_cohesion', 'lexical_resource', 'grammatical_range'],
            ],
            'speaking' => [
                'table' => 'ielts_speaking_responses',
                'columns' => ['fluency_coherence', 'lexical_resource', 'grammatical_range', 'pronunciation'],
            ],
        ];
        if (!isset($configs[$section])) {
            return false;
        }
        $cfg = $configs[$section];
        $band = isset($scores['band_score']) && is_numeric($scores['band_score']) ? (float)$scores['band_score'] : null;
        if ($band === null) {
            return false;
        }
        $criteria = [];
        foreach ($cfg['columns'] as $col) {
            $val = $scores[$col] ?? null;
            if (!is_numeric($val)) {
                return false;
            }
            $criteria[] = max(0.0, min(9.0, (float)$val));
        }
        $feedback = isset($scores['feedback']) && is_string($scores['feedback'])
            ? $scores['feedback']
            : (isset($scores['ai_feedback']) && is_string($scores['ai_feedback']) ? $scores['ai_feedback'] : '');

        try {
            if (!ieltsTableExists($cfg['table'])) {
                return false;
            }
            $table = $cfg['table'];
            $colList = $cfg['columns'];
            $sql = "UPDATE $table SET "
                . $colList[0] . " = ?, "
                . $colList[1] . " = ?, "
                . $colList[2] . " = ?, "
                . $colList[3] . " = ?, "
                . "band_score = ?, ai_feedback = ? "
                . "WHERE id = ? AND user_id = ? AND test_session = ?";
            $stmt = $conn->prepare($sql);
            if (!$stmt) {
                return false;
            }
            $types = "dddddsiis";
            $params = [
                $criteria[0],
                $criteria[1],
                $criteria[2],
                $criteria[3],
                max(0.0, min(9.0, $band)),
                $feedback,
                $response_id,
                $user_id,
                $test_session,
            ];
            $stmt->bind_param($types, ...$params);
            $ok = $stmt->execute();
            $stmt->close();
            return (bool)$ok;
        } catch (Throwable $e) {
            error_log('saveIeltsAIResponseScore failed: ' . $e->getMessage());
            return false;
        }
    }
}

if (!function_exists('saveUserAnswer')) {
    /**
     * Centralized function to save or update user's answer
     */
    function saveUserAnswer($user_id, $test_session, $question_id, $answer, $section = null, $test_type = null)
    {
        global $conn;

        // Normalize inputs: a missing answer must never be written as NULL
        // (jawaban column is NOT NULL on production).
        $answer = ($answer === null) ? '' : (string)$answer;
        $question_id = (int)$question_id;

        if ($question_id <= 0 || empty($test_session)) {
            return false;
        }

        // If section or test_type are not provided, try to fetch them from session or DB
        if (!$section || !$test_type) {
            $stmt = $conn->prepare("SELECT section, test_type FROM test_questions WHERE test_session = ? AND question_id = ?");
            $test_session_val = $test_session;
            $stmt->bind_param("si", $test_session_val, $question_id);
            $stmt->execute();
            $res = $stmt->get_result()->fetch_assoc();
            if (!$section) $section = $res['section'] ?? 'unknown';
            if (!$test_type) $test_type = $res['test_type'] ?? ($_SESSION['test_type'] ?? 'exam');
            $stmt->close();
        }

        // Check if answer already exists
        $check_stmt = $conn->prepare("SELECT id FROM jawaban_user WHERE test_session = ? AND id_soal = ? AND section = ?");
        $check_stmt->bind_param("sis", $test_session, $question_id, $section);
        $check_stmt->execute();
        $result = $check_stmt->get_result();
        
        if ($result->num_rows > 0) {
            // Update existing record
            $row = $result->fetch_assoc();
            $update_stmt = $conn->prepare("UPDATE jawaban_user SET jawaban = ?, answered_at = NOW() WHERE id = ?");
            $update_stmt->bind_param("si", $answer, $row['id']);
            $success = $update_stmt->execute();
            $update_stmt->close();
        } else {
            // Insert new record
            $insert_stmt = $conn->prepare("INSERT INTO jawaban_user (id_user, id_soal, jawaban, section, test_session, test_type) VALUES (?, ?, ?, ?, ?, ?)");
            $insert_stmt->bind_param("iissss", $user_id, $question_id, $answer, $section, $test_session, $test_type);
            $success = $insert_stmt->execute();
            $insert_stmt->close();
        }
        
        $check_stmt->close();

        if ($success && in_array($section, ['writing', 'speaking']) && trim($answer) !== '') {
            try {
                saveIeltsFreeTextResponse($user_id, $test_session, $section, $question_id, $answer);
            } catch (Throwable $e) {
                error_log('saveUserAnswer: free-text persistence failed: ' . $e->getMessage());
            }
        }

        return $success;
    }
}

if (!function_exists('getTotalQuestions')) {
    function getTotalQuestions($test_session, $section)
    {
        global $conn;
        // Count actual allocated questions for this session and section
        $stmt = $conn->prepare("SELECT COUNT(*) as count FROM test_questions WHERE test_session = ? AND section = ?");
        $stmt->bind_param("ss", $test_session, $section);
        $stmt->execute();
        $res = $stmt->get_result()->fetch_assoc();
        return $res['count'] ?? 0;
    }
}

if (!function_exists('checkSectionCompleted')) {
    function checkSectionCompleted($test_session, $section)
{
    global $conn;
    
    // Check if the overall test session has progressed past this section (e.g., due to timeout)
    $stmt = $conn->prepare("SELECT current_section FROM test_sessions WHERE test_session = ?");
    $stmt->bind_param("s", $test_session);
    $stmt->execute();
    $res = $stmt->get_result();
    if ($res->num_rows > 0) {
        $row = $res->fetch_assoc();
        $curr = $row['current_section'];
        
        // IELTS progression order: listening -> reading -> writing -> speaking
        $order = ['listening' => 0, 'reading' => 1, 'writing' => 2, 'speaking' => 3];
        if (isset($order[$section]) && isset($order[$curr]) && $order[$curr] > $order[$section]) return true;
    }

    $total = getTotalQuestions($test_session, $section);

    // Count answers to verify if ALL questions have been explicitly answered
    $stmt = $conn->prepare("SELECT COUNT(*) as count FROM jawaban_user WHERE test_session = ? AND section = ?");
    $stmt->bind_param("ss", $test_session, $section);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();

    return $row['count'] >= $total && $total > 0; // Ensure total > 0 to avoid false positives
    }
}

if (!function_exists('getReadingPassage')) {
    function getReadingPassage($passage_id)
    {
        global $conn;
        $stmt = $conn->prepare("SELECT * FROM ielts_passages WHERE id = ?");
        if (!$stmt)
            return null;

        $stmt->bind_param("i", $passage_id);
        $stmt->execute();
        return $stmt->get_result()->fetch_assoc();
    }
}

if (!function_exists('getAudioById')) {
    function getAudioById($audio_id)
    {
        global $conn;
        $stmt = $conn->prepare("SELECT * FROM ielts_audio WHERE id = ?");
        if (!$stmt)
            return null;
        $stmt->bind_param("i", $audio_id);
        $stmt->execute();
        return $stmt->get_result()->fetch_assoc();
    }
}

if (!function_exists('resolveAudioSource')) {
    /**
     * Resolve the audio file reference from an ielts_audio row.
     * Columns have differed across deployments (audio_url / audio_file / file_path),
     * so return the first non-empty value.
     */
    function resolveAudioSource($audio)
    {
        if (!is_array($audio)) {
            return '';
        }
        foreach ([
            'audio_url', 'audio_file', 'file_path', 'audio_path', 'path', 'url',
            'filename', 'audio_src', 'src', 'file', 'file_url', 'audio_link', 'link'
        ] as $key) {
            if (isset($audio[$key]) && is_string($audio[$key]) && trim($audio[$key]) !== '') {
                return trim($audio[$key]);
            }
        }
        return '';
    }
}

if (!function_exists('buildAudioPath')) {
    /**
     * Turn a stored audio reference into a usable URL relative to /user pages.
     */
    function buildAudioPath($src)
    {
        $src = trim((string)$src);
        if ($src === '') {
            return '';
        }
        if (preg_match('#^(https?:)?//#i', $src)) {
            return $src;
        }
        $src = ltrim($src, '/');
        if (str_starts_with($src, 'uploads/')) {
            return '../' . $src;
        }
        if (str_starts_with($src, 'audio/')) {
            return '../uploads/' . $src;
        }
        return '../uploads/audio/' . $src;
    }
}

// Ensure calculate functions needed for result.php are here if not in result.php
// ===== IELTS BAND SCORE CONVERSION =====

if (!function_exists('calculateListeningBand')) {
    /**
     * Convert raw listening score (out of 40) to IELTS Band
     * Based on official IELTS Academic conversion table
     */
    function calculateListeningBand($correct)
    {
        $correct = max(0, min(40, (int)$correct));
        if ($correct >= 39) return 9.0;
        if ($correct >= 37) return 8.5;
        if ($correct >= 35) return 8.0;
        if ($correct >= 33) return 7.5;
        if ($correct >= 30) return 7.0;
        if ($correct >= 27) return 6.5;
        if ($correct >= 23) return 6.0;
        if ($correct >= 19) return 5.5;
        if ($correct >= 15) return 5.0;
        if ($correct >= 13) return 4.5;
        if ($correct >= 10) return 4.0;
        if ($correct >= 6)  return 3.5;
        if ($correct >= 4)  return 3.0;
        if ($correct >= 2)  return 2.5;
        if ($correct >= 1)  return 2.0;
        return 0.0;
    }
}

if (!function_exists('calculateReadingBand')) {
    /**
     * Convert raw reading score (out of 40) to IELTS Academic Band
     */
    function calculateReadingBand($correct)
    {
        $correct = max(0, min(40, (int)$correct));
        if ($correct >= 39) return 9.0;
        if ($correct >= 37) return 8.5;
        if ($correct >= 35) return 8.0;
        if ($correct >= 33) return 7.5;
        if ($correct >= 30) return 7.0;
        if ($correct >= 27) return 6.5;
        if ($correct >= 23) return 6.0;
        if ($correct >= 19) return 5.5;
        if ($correct >= 15) return 5.0;
        if ($correct >= 13) return 4.5;
        if ($correct >= 10) return 4.0;
        if ($correct >= 6)  return 3.5;
        if ($correct >= 4)  return 3.0;
        if ($correct >= 2)  return 2.5;
        if ($correct >= 1)  return 2.0;
        return 0.0;
    }
}

if (!function_exists('calculateReadingBandGT')) {
    /**
     * Convert raw reading score (out of 40) to IELTS General Training Band.
     * Listening conversion is identical for Academic and General Training.
     */
    function calculateReadingBandGT($correct)
    {
        $correct = max(0, min(40, (int)$correct));
        if ($correct >= 40) return 9.0;
        if ($correct >= 39) return 8.5;
        if ($correct >= 37) return 8.0;
        if ($correct >= 35) return 7.5;
        if ($correct >= 33) return 7.0;
        if ($correct >= 30) return 6.5;
        if ($correct >= 27) return 6.0;
        if ($correct >= 23) return 5.5;
        if ($correct >= 19) return 5.0;
        if ($correct >= 15) return 4.5;
        if ($correct >= 12) return 4.0;
        if ($correct >= 9)  return 3.5;
        if ($correct >= 6)  return 3.0;
        if ($correct >= 4)  return 2.5;
        if ($correct >= 2)  return 2.0;
        if ($correct >= 1)  return 1.0;
        return 0.0;
    }
}

if (!function_exists('calculateWritingBand')) {
    /**
     * Calculate Writing band from sub-criteria
     * TA/TR, CC, LR, GRA — each 0-9, averaged and rounded to nearest 0.5
     */
    function calculateWritingBand($ta, $cc, $lr, $gra)
    {
        $avg = ($ta + $cc + $lr + $gra) / 4;
        return roundToHalfBand($avg);
    }
}

if (!function_exists('calculateSpeakingBand')) {
    /**
     * Calculate Speaking band from sub-criteria
     * FC, LR, GRA, Pronunciation — each 0-9, averaged and rounded to nearest 0.5
     */
    function calculateSpeakingBand($fc, $lr, $gra, $pronunciation)
    {
        $avg = ($fc + $lr + $gra + $pronunciation) / 4;
        return roundToHalfBand($avg);
    }
}

if (!function_exists('calculateOverallBand')) {
    /**
     * Calculate overall IELTS band score
     * Average of 4 section bands, rounded to nearest 0.5
     */
    function calculateOverallBand($listening, $reading, $writing, $speaking)
    {
        $avg = ($listening + $reading + $writing + $speaking) / 4;
        return roundToHalfBand($avg);
    }
}

if (!function_exists('roundToHalfBand')) {
    /**
     * Round a score to the nearest 0.5 band
     * IELTS rounding: .25 rounds up to .5, .75 rounds up to next whole
     */
    function roundToHalfBand($score)
    {
        return round($score * 2) / 2;
    }
}

if (!function_exists('getBandColor')) {
    /**
     * Get a hex color for a given IELTS band score
     * Used in result pages for visual feedback
     */
    function getBandColor($band)
    {
        $band = (float)$band;
        if ($band >= 8.0) return '#059669'; // Emerald - Expert
        if ($band >= 7.0) return '#0d9488'; // Teal - Very Good
        if ($band >= 6.0) return '#0284c7'; // Blue - Competent
        if ($band >= 5.0) return '#d97706'; // Amber - Modest
        if ($band >= 4.0) return '#ea580c'; // Orange - Limited
        return '#dc2626'; // Red - Extremely Limited
    }
}

// Legacy compatibility wrappers
if (!function_exists('calculateListeningScore')) {
    function calculateListeningScore($correct) {
        return calculateListeningBand($correct);
    }
}
if (!function_exists('calculateStructureScore')) {
    /**
     * @deprecated TOEFL ITP legacy function. IELTS has no Structure section.
     * Kept for backward compatibility — always returns 0.
     */
    function calculateStructureScore($correct) {
        // No Structure section in IELTS — return 0
        return 0;
    }
}
if (!function_exists('calculateReadingScore')) {
    function calculateReadingScore($correct) {
        return calculateReadingBand($correct);
    }
}
if (!function_exists('calculateTotalScore')) {
    /**
     * @deprecated TOEFL ITP legacy function. Uses old ($listening, $structure, $reading) signature.
     * For IELTS, use calculateOverallBand() instead which properly averages all 4 sections.
     * Kept for backward compatibility — ignores $structure parameter.
     */
    function calculateTotalScore($l, $s, $r)
    {
        // For backward compatibility: calculate from listening + reading bands
        // Writing and Speaking default to 0 if not provided
        $listening_band = is_numeric($l) && $l <= 9 ? $l : calculateListeningBand($l);
        $reading_band = is_numeric($r) && $r <= 9 ? $r : calculateReadingBand($r);
        return roundToHalfBand(($listening_band + $reading_band) / 2);
    }
}
if (!function_exists('getScoreLevel')) {
    function getScoreLevel($score)
    {
        // Handle both IELTS bands (0-9) and legacy IELTS scores (200-677)
        if ($score > 9) {
            // Legacy IELTS score — convert roughly
            if ($score >= 600) return ['Expert', 'C2'];
            if ($score >= 500) return ['Very Good', 'C1'];
            if ($score >= 400) return ['Competent', 'B2'];
            return ['Limited', 'B1'];
        }
        // IELTS Band Score
        if ($score >= 8.5) return ['Expert', 'C2'];
        if ($score >= 7.0) return ['Very Good', 'C1'];
        if ($score >= 5.5) return ['Competent', 'B2'];
        if ($score >= 4.0) return ['Limited', 'B1'];
        return ['Extremely Limited', 'A2'];
    }
}
if (!function_exists('getWebsiteTitle')) {
    function getWebsiteTitle()
    {
        return "IELTS Academic Practice";
    }
}
if (!function_exists('getWebsiteLogo')) {
    function getWebsiteLogo()
    {
        return "assets/img/logo.png";
    }
}
if (!function_exists('getDemoTestData')) {
    function getDemoTestData($uid, $session)
    {
        return [
            'listening_score' => 45,
            'structure_score' => 40,
            'reading_score' => 48,
            'total_score' => 443
        ];
    }
}
if (!function_exists('isNewAudio')) {
    function isNewAudio($test_session, $section, $question_num)
    {
        global $conn;
        if ($section !== 'listening')
            return false;
        if ($question_num == 1)
            return true;

        // OPTIMIZED: Single query to compare current and previous audio IDs
        $stmt = $conn->prepare("
            SELECT 
                (SELECT sl.audio_id FROM test_questions tq 
                 JOIN ielts_listening_questions sl ON tq.question_id = sl.id 
                 WHERE tq.test_session = ? AND tq.section = 'listening' AND tq.question_order = ?) as current_audio,
                (SELECT sl.audio_id FROM test_questions tq 
                 JOIN ielts_listening_questions sl ON tq.question_id = sl.id 
                 WHERE tq.test_session = ? AND tq.section = 'listening' AND tq.question_order = ?) as prev_audio
        ");
        $prev_q = $question_num - 1;
        $stmt->bind_param("sisi", $test_session, $question_num, $test_session, $prev_q);
        $stmt->execute();
        $result = $stmt->get_result()->fetch_assoc();
        
        if (!$result || $result['current_audio'] === null)
            return false;
        if ($result['prev_audio'] === null)
            return true;
            
        return $result['current_audio'] != $result['prev_audio'];
    }
}

// ===== ANSWER NORMALIZATION HELPERS =====

if (!function_exists('normalizeIeltsAnswer')) {
    /**
     * Normalize an IELTS answer for comparison.
     * - trims, uppercases, collapses whitespace
     * - canonicalizes TRUE/FALSE, YES/NO, NOT GIVEN aliases
     * - canonicalizes trivial number words (one..twenty, tens, hundred)
     */
    function normalizeIeltsAnswer($value)
    {
        $value = strtoupper(trim((string)$value));
        if ($value === '') {
            return '';
        }
        $value = preg_replace('/\s+/', ' ', $value);

        $aliases = [
            'T' => 'TRUE', 'TRUE' => 'TRUE',
            'F' => 'FALSE', 'FALSE' => 'FALSE',
            'Y' => 'YES', 'YES' => 'YES',
            'N' => 'NO', 'NO' => 'NO',
            'NG' => 'NOT GIVEN', 'NOTGIVEN' => 'NOT GIVEN', 'NOT GIVEN' => 'NOT GIVEN',
        ];
        if (isset($aliases[$value])) {
            return $aliases[$value];
        }

        $number_words = [
            'ZERO' => '0', 'ONE' => '1', 'TWO' => '2', 'THREE' => '3', 'FOUR' => '4',
            'FIVE' => '5', 'SIX' => '6', 'SEVEN' => '7', 'EIGHT' => '8', 'NINE' => '9',
            'TEN' => '10', 'ELEVEN' => '11', 'TWELVE' => '12', 'THIRTEEN' => '13',
            'FOURTEEN' => '14', 'FIFTEEN' => '15', 'SIXTEEN' => '16', 'SEVENTEEN' => '17',
            'EIGHTEEN' => '18', 'NINETEEN' => '19', 'TWENTY' => '20',
            'THIRTY' => '30', 'FORTY' => '40', 'FIFTY' => '50', 'SIXTY' => '60',
            'SEVENTY' => '70', 'EIGHTY' => '80', 'NINETY' => '90', 'HUNDRED' => '100',
        ];
        if (isset($number_words[$value])) {
            return $number_words[$value];
        }

        return $value;
    }
}

if (!function_exists('areIeltsAnswersEquivalent')) {
    /**
     * Compare a user answer and a stored correct answer using normalization.
     * Supports pipe-separated acceptable alternatives in correct_answer.
     */
    function areIeltsAnswersEquivalent($user_answer, $correct_answer)
    {
        $user_norm = normalizeIeltsAnswer($user_answer);
        if ($user_norm === '') {
            return false;
        }
        $candidates = explode('|', (string)$correct_answer);
        foreach ($candidates as $candidate) {
            $candidate_norm = normalizeIeltsAnswer($candidate);
            if ($candidate_norm !== '' && $user_norm === $candidate_norm) {
                return true;
            }
        }
        return false;
    }
}

if (!function_exists('getIeltsQuestionOptions')) {
    /**
     * Return selectable options for a question based on its data/type.
     * MCQ (options present) keep A-D; TFNG/YNNG get their fixed options.
     * matching_* / diagram_label / plan_map use A-D radios when option_a..d
     * are present, otherwise answer text input. Completion/short answer types
     * always return [] (rendered as a text input).
     */
    function getIeltsQuestionOptions($question)
    {
        if (!is_array($question)) {
            return [];
        }

        $type = strtolower(trim((string)($question['question_type'] ?? '')));

        if ($type === 'true_false_not_given') {
            return [
                ['value' => 'TRUE', 'label' => 'TRUE', 'letter' => null, 'marker' => 'T'],
                ['value' => 'FALSE', 'label' => 'FALSE', 'letter' => null, 'marker' => 'F'],
                ['value' => 'NOT GIVEN', 'label' => 'NOT GIVEN', 'letter' => null, 'marker' => 'N'],
            ];
        }
        if ($type === 'yes_no_not_given') {
            return [
                ['value' => 'YES', 'label' => 'YES', 'letter' => null, 'marker' => 'Y'],
                ['value' => 'NO', 'label' => 'NO', 'letter' => null, 'marker' => 'N'],
                ['value' => 'NOT GIVEN', 'label' => 'NOT GIVEN', 'letter' => null, 'marker' => 'N'],
            ];
        }

        $text_only_types = [
            'sentence_completion', 'summary_completion', 'note_completion',
            'table_completion', 'flow_chart_completion', 'short_answer',
        ];
        if (in_array($type, $text_only_types, true) || substr($type, -11) === '_completion') {
            return [];
        }

        $mcq = [];
        foreach (['A', 'B', 'C', 'D'] as $letter) {
            $key = 'option_' . strtolower($letter);
            if (isset($question[$key]) && trim((string)$question[$key]) !== '') {
                $mcq[] = [
                    'value' => $letter,
                    'label' => $letter . '. ' . $question[$key],
                    'letter' => $letter,
                    'marker' => $letter,
                ];
            }
        }
        if (!empty($mcq)) {
            return $mcq;
        }

        return [];
    }
}

if (!function_exists('getIeltsQuestionInstruction')) {
    /**
     * Per-question-type instruction text. Returns safe HTML (only <b> tags).
     */
    function getIeltsQuestionInstruction($question, $section = '')
    {
        $type = is_array($question) ? strtolower(trim((string)($question['question_type'] ?? ''))) : '';
        $based = ($section === 'reading') ? ' based on the text' : '';

        if ($type === 'true_false_not_given') {
            return 'Do the following statements agree with the information given in the text? Write <b>TRUE</b>, <b>FALSE</b> or <b>NOT GIVEN</b>.';
        }
        if ($type === 'yes_no_not_given') {
            return 'Do the following statements agree with the views/claims of the writer? Write <b>YES</b>, <b>NO</b> or <b>NOT GIVEN</b>.';
        }
        if ($type === 'matching_headings') {
            return 'Choose the correct heading for each question.';
        }
        if ($type === 'matching_features') {
            return 'Choose the correct feature/answer.';
        }
        if ($type === 'matching_sentence_endings') {
            return 'Choose the correct sentence ending.';
        }
        if ($type === 'matching_information' || strpos($type, 'matching_') === 0) {
            return 'Choose the correct answer.';
        }
        if ($type === 'diagram_label') {
            return 'Label the diagram.';
        }
        if ($type === 'plan_map' || $type === 'plan_map_label' || $type === 'plan_label') {
            return 'Label the plan/map.';
        }
        if ($type === 'sentence_completion') {
            return 'Complete the sentence. Write <b>ONE WORD ONLY</b> for each answer.';
        }
        if ($type === 'summary_completion') {
            return 'Complete the summary. Write <b>ONE WORD ONLY</b> for each answer.';
        }
        if ($type === 'note_completion') {
            return 'Complete the notes. Write <b>ONE WORD ONLY</b> for each answer.';
        }
        if ($type === 'table_completion') {
            return 'Complete the table. Write <b>ONE WORD ONLY</b> for each answer.';
        }
        if ($type === 'flow_chart_completion') {
            return 'Complete the flow-chart. Write <b>ONE WORD ONLY</b> for each answer.';
        }
        if ($type === 'short_answer') {
            return 'Answer the question. Write <b>ONE WORD ONLY</b> for each answer.';
        }
        return 'Choose the correct letter, <b>A</b>, <b>B</b>, <b>C</b> or <b>D</b>' . $based . '.';
    }
}

if (!function_exists('decodePromptList')) {
    /**
     * Decode a speaking prompt list that may be stored as JSON array or newline text.
     */
    function decodePromptList($raw)
    {
        if (!is_string($raw) || trim($raw) === '') {
            return [];
        }
        $decoded = json_decode($raw, true);
        if (is_array($decoded)) {
            $items = [];
            foreach ($decoded as $item) {
                if (is_scalar($item)) {
                    $s = trim((string)$item);
                    if ($s !== '') $items[] = $s;
                } elseif (is_array($item)) {
                    $parts = array_filter($item, 'is_scalar');
                    $s = trim(implode(' ', $parts));
                    if ($s !== '') $items[] = $s;
                }
            }
            return $items;
        }
        $items = [];
        foreach (preg_split('/[\r\n]+/', $raw) as $line) {
            $line = trim($line, " \t\n\r\0\x0B-•*");
            if ($line !== '') $items[] = $line;
        }
        return $items;
    }
}

// ===== SPACED REPETITION FUNCTIONS =====

if (!function_exists('recordWrongAnswers')) {
    /**
     * After test completion, scan all wrong answers and insert into user_weak_questions
     */
    function recordWrongAnswers($user_id, $test_session)
    {
        global $conn;
        $sections = [
            'listening' => 'ielts_listening_questions',
            'reading' => 'ielts_reading_questions'
        ];

        foreach ($sections as $section => $table) {
            $stmt = $conn->prepare("
                SELECT ju.id_soal, ju.jawaban AS user_answer, s.correct_answer AS correct_answer
                FROM jawaban_user ju 
                JOIN $table s ON ju.id_soal = s.id 
                WHERE ju.id_user = ? AND ju.test_session COLLATE utf8mb4_unicode_ci = ? COLLATE utf8mb4_unicode_ci
                  AND ju.section COLLATE utf8mb4_unicode_ci = ? COLLATE utf8mb4_unicode_ci
            ");
            if (!$stmt) continue;
            $stmt->bind_param("iss", $user_id, $test_session, $section);
            $stmt->execute();
            $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
            $stmt->close();

            $wrong = [];
            foreach ($rows as $row) {
                if (trim((string)($row['user_answer'] ?? '')) === '') {
                    continue;
                }
                if (areIeltsAnswersEquivalent($row['user_answer'] ?? '', $row['correct_answer'] ?? '')) {
                    continue;
                }
                $wrong[] = $row;
            }

            foreach ($wrong as $w) {
                $ins = $conn->prepare("
                    INSERT INTO user_weak_questions (user_id, question_id, section, times_wrong, last_seen_at, next_review_at)
                    VALUES (?, ?, ?, 1, NOW(), DATE_ADD(NOW(), INTERVAL 1 DAY))
                    ON DUPLICATE KEY UPDATE 
                        times_wrong = times_wrong + 1,
                        last_seen_at = NOW(),
                        next_review_at = CASE mastery_level
                            WHEN 0 THEN DATE_ADD(NOW(), INTERVAL 1 DAY)
                            WHEN 1 THEN DATE_ADD(NOW(), INTERVAL 3 DAY)
                            WHEN 2 THEN DATE_ADD(NOW(), INTERVAL 7 DAY)
                            ELSE DATE_ADD(NOW(), INTERVAL 14 DAY)
                        END,
                        mastery_level = GREATEST(0, mastery_level - 1)
                ");
                if (!$ins) continue;
                $ins->bind_param("iis", $user_id, $w['id_soal'], $section);
                $ins->execute();
                $ins->close();
            }
        }
    }
}

if (!function_exists('updateWeakQuestion')) {
    /**
     * Update mastery level for a question after user answers it in learn mode
     */
    function updateWeakQuestion($user_id, $question_id, $section, $is_correct)
    {
        global $conn;
        if ($is_correct) {
            $stmt = $conn->prepare("
                INSERT INTO user_weak_questions (user_id, question_id, section, times_correct, mastery_level, last_seen_at, next_review_at)
                VALUES (?, ?, ?, 1, 1, NOW(), DATE_ADD(NOW(), INTERVAL 3 DAY))
                ON DUPLICATE KEY UPDATE 
                    times_correct = times_correct + 1,
                    mastery_level = LEAST(3, mastery_level + 1),
                    last_seen_at = NOW(),
                    next_review_at = CASE LEAST(3, mastery_level + 1)
                        WHEN 1 THEN DATE_ADD(NOW(), INTERVAL 3 DAY)
                        WHEN 2 THEN DATE_ADD(NOW(), INTERVAL 7 DAY)
                        WHEN 3 THEN DATE_ADD(NOW(), INTERVAL 30 DAY)
                        ELSE DATE_ADD(NOW(), INTERVAL 1 DAY)
                    END
            ");
        } else {
            $stmt = $conn->prepare("
                INSERT INTO user_weak_questions (user_id, question_id, section, times_wrong, last_seen_at, next_review_at)
                VALUES (?, ?, ?, 1, NOW(), DATE_ADD(NOW(), INTERVAL 1 DAY))
                ON DUPLICATE KEY UPDATE 
                    times_wrong = times_wrong + 1,
                    mastery_level = GREATEST(0, mastery_level - 1),
                    last_seen_at = NOW(),
                    next_review_at = DATE_ADD(NOW(), INTERVAL 1 DAY)
            ");
        }
        $stmt->bind_param("iis", $user_id, $question_id, $section);
        $stmt->execute();
        $stmt->close();
    }
}

if (!function_exists('getWeakQuestions')) {
    /**
     * Get questions due for review (spaced repetition)
     */
    function getWeakQuestions($user_id, $section = null, $limit = 15)
    {
        global $conn;
        if ($section) {
            $stmt = $conn->prepare("
                SELECT * FROM user_weak_questions 
                WHERE user_id = ? AND section = ? AND mastery_level < 3 AND next_review_at <= NOW()
                ORDER BY mastery_level ASC, next_review_at ASC 
                LIMIT ?
            ");
            $stmt->bind_param("isi", $user_id, $section, $limit);
        } else {
            $stmt = $conn->prepare("
                SELECT * FROM user_weak_questions 
                WHERE user_id = ? AND mastery_level < 3 AND next_review_at <= NOW()
                ORDER BY mastery_level ASC, next_review_at ASC 
                LIMIT ?
            ");
            $stmt->bind_param("ii", $user_id, $limit);
        }
        $stmt->execute();
        return $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    }
}

if (!function_exists('getWeakQuestionCount')) {
    function getWeakQuestionCount($user_id, $section = null)
    {
        global $conn;
        if ($section) {
            $stmt = $conn->prepare("SELECT COUNT(*) as cnt FROM user_weak_questions WHERE user_id = ? AND section = ? AND mastery_level < 3 AND next_review_at <= NOW()");
            $stmt->bind_param("is", $user_id, $section);
        } else {
            $stmt = $conn->prepare("SELECT COUNT(*) as cnt FROM user_weak_questions WHERE user_id = ? AND mastery_level < 3 AND next_review_at <= NOW()");
            $stmt->bind_param("i", $user_id);
        }
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        return (int)($row['cnt'] ?? 0);
    }
}

// ===== SKILL PRACTICE FUNCTIONS =====

if (!function_exists('generateSkillPracticeQuestions')) {
    /**
     * Generate practice questions filtered by micro-skill (question_type)
     */
    function generateSkillPracticeQuestions($test_session, $user_id, $section, $skill_type = null, $limit = 15)
    {
        global $conn;
        $table_map = [
            'listening' => 'ielts_listening_questions',
            'reading' => 'ielts_reading_questions'
        ];
        $table = $table_map[$section] ?? null;
        if (!$table) return;

        $has_tag_column = false;
        $col_check = $conn->query("SHOW COLUMNS FROM $table LIKE 'question_tag'");
        if ($col_check && $col_check->num_rows > 0) {
            $has_tag_column = true;
        }

        $questions = [];
        if ($skill_type) {
            if ($has_tag_column) {
                $stmt = $conn->prepare("SELECT id FROM $table WHERE question_tag = ? AND status = 'active' ORDER BY RAND() LIMIT ?");
                if ($stmt) {
                    $stmt->bind_param("si", $skill_type, $limit);
                    $stmt->execute();
                    $questions = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
                    $stmt->close();
                }
            }
            if (empty($questions)) {
                // Fallback for deployments where question_type held skill tags
                $stmt = $conn->prepare("SELECT id FROM $table WHERE question_type = ? AND status = 'active' ORDER BY RAND() LIMIT ?");
                if ($stmt) {
                    $stmt->bind_param("si", $skill_type, $limit);
                    $stmt->execute();
                    $questions = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
                    $stmt->close();
                }
            }
        }
        if (empty($questions)) {
            $stmt = $conn->prepare("SELECT id FROM $table WHERE status = 'active' ORDER BY RAND() LIMIT ?");
            if ($stmt) {
                $stmt->bind_param("i", $limit);
                $stmt->execute();
                $questions = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
                $stmt->close();
            }
        }

        $order_num = 1;
        $ins = $conn->prepare("INSERT INTO test_questions (test_session, user_id, question_id, section, question_order) VALUES (?, ?, ?, ?, ?)");
        foreach ($questions as $q) {
            $o = $order_num;
            $ins->bind_param("siisi", $test_session, $user_id, $q['id'], $section, $o);
            $ins->execute();
            $order_num++;
        }
        $ins->close();
    }
}

if (!function_exists('generateWeakPracticeQuestions')) {
    /**
     * Generate practice from spaced repetition queue
     */
    function generateWeakPracticeQuestions($test_session, $user_id, $section = null, $limit = 15)
    {
        global $conn;
        $weak = getWeakQuestions($user_id, $section, $limit);
        if (empty($weak)) return false;

        $order_num = 1;
        $ins = $conn->prepare("INSERT INTO test_questions (test_session, user_id, question_id, section, question_order) VALUES (?, ?, ?, ?, ?)");
        foreach ($weak as $w) {
            $o = $order_num;
            $ins->bind_param("siisi", $test_session, $user_id, $w['question_id'], $w['section'], $o);
            $ins->execute();
            $order_num++;
        }
        $ins->close();
        return true;
    }
}

// ===== REVIEW & PROGRESS FUNCTIONS =====

if (!function_exists('getReviewData')) {
    /**
     * Get all questions + user answers + correct answers for review
     */
    function getReviewData($user_id, $test_session, $section)
    {
        global $conn;
        $table_map = [
            'listening' => 'ielts_listening_questions',
            'reading' => 'ielts_reading_questions',
            'writing' => 'ielts_writing_prompts',
            'speaking' => 'ielts_speaking_prompts',
        ];
        $table = $table_map[$section] ?? null;
        if (!$table) return [];

        if (in_array($section, ['writing', 'speaking'])) {
            $resp_table = $section === 'writing' ? 'ielts_writing_responses' : 'ielts_speaking_responses';
            $criteria_select = $section === 'writing'
                ? "r.task_achievement, r.coherence_cohesion, r.lexical_resource, r.grammatical_range,"
                : "r.fluency_coherence, r.lexical_resource, r.grammatical_range, r.pronunciation,";
            if (ieltsTableExists($resp_table)) {
                try {
                    $stmt = $conn->prepare("
                        SELECT tq.question_order, s.*,
                               COALESCE(NULLIF(ju.jawaban, ''), r.response_text, '') as user_answer,
                               '' as correct_answer,
                               r.id as response_id,
                               r.response_text as response_text,
                               r.band_score as ai_band_score,
                               $criteria_select
                               r.ai_feedback
                        FROM test_questions tq
                        JOIN $table s ON tq.question_id = s.id
                        LEFT JOIN jawaban_user ju ON ju.id_soal = tq.question_id
                            AND ju.test_session = tq.test_session AND ju.section = tq.section
                        LEFT JOIN $resp_table r ON r.id = (
                            SELECT MAX(r2.id) FROM $resp_table r2
                            WHERE r2.user_id = ? AND r2.test_session = ? AND r2.prompt_id = s.id
                        )
                        WHERE tq.test_session = ? AND tq.section = ? AND tq.user_id = ?
                        ORDER BY tq.question_order ASC
                    ");
                    if ($stmt) {
                        $stmt->bind_param("isssi", $user_id, $test_session, $test_session, $section, $user_id);
                        $stmt->execute();
                        return $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
                    }
                } catch (Throwable $e) {
                    error_log('getReviewData write/speak join failed: ' . $e->getMessage());
                }
            }
            $stmt = $conn->prepare("
                SELECT tq.question_order, s.*,
                       COALESCE(ju.jawaban, '') as user_answer,
                       '' as correct_answer
                FROM test_questions tq
                JOIN $table s ON tq.question_id = s.id
                LEFT JOIN jawaban_user ju ON ju.id_soal = tq.question_id
                    AND ju.test_session = tq.test_session AND ju.section = tq.section
                WHERE tq.test_session = ? AND tq.section = ? AND tq.user_id = ?
                ORDER BY tq.question_order ASC
            ");
            $stmt->bind_param("ssi", $test_session, $section, $user_id);
            $stmt->execute();
            return $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        }

        $stmt = $conn->prepare("
            SELECT tq.question_order, s.*,
                   COALESCE(ju.jawaban, '') as user_answer,
                   s.correct_answer as correct_answer
            FROM test_questions tq
            JOIN $table s ON tq.question_id = s.id
            LEFT JOIN jawaban_user ju ON ju.id_soal = tq.question_id
                AND ju.test_session = tq.test_session AND ju.section = tq.section
            WHERE tq.test_session = ? AND tq.section = ? AND tq.user_id = ?
            ORDER BY tq.question_order ASC
        ");
        $stmt->bind_param("ssi", $test_session, $section, $user_id);
        $stmt->execute();
        return $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    }
}

if (!function_exists('getUserScoreHistory')) {
    /**
     * Get score history for charts
     */
    function getUserScoreHistory($user_id, $limit = 10)
    {
        global $conn;
        $stmt = $conn->prepare("
            SELECT test_session, test_type, 
                   listening_band, reading_band, writing_band, speaking_band, overall_band,
                   completed_at
            FROM test_results 
            WHERE id_user = ? AND overall_band > 0
            ORDER BY completed_at ASC 
            LIMIT ?
        ");
        $stmt->bind_param("ii", $user_id, $limit);
        $stmt->execute();
        return $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    }
}

if (!function_exists('getUserQuickStats')) {
    /**
     * Get quick stats for dashboard
     */
    function getUserQuickStats($user_id)
    {
        global $conn;
        $stmt = $conn->prepare("
            SELECT 
                COUNT(*) as total_tests,
                COALESCE(MAX(overall_band), 0) as best_score,
                COALESCE(ROUND(AVG(overall_band), 1), 0) as avg_score,
                COALESCE((SELECT overall_band FROM test_results WHERE id_user = ? ORDER BY completed_at ASC LIMIT 1), 0) as first_score,
                COALESCE((SELECT overall_band FROM test_results WHERE id_user = ? ORDER BY completed_at DESC LIMIT 1), 0) as latest_score
            FROM test_results 
            WHERE id_user = ? AND overall_band > 0
        ");
        $stmt->bind_param("iii", $user_id, $user_id, $user_id);
        $stmt->execute();
        $stats = $stmt->get_result()->fetch_assoc();

        // Calculate improvement
        $stats['improvement'] = 0;
        if ($stats['total_tests'] >= 2 && $stats['first_score'] > 0) {
            $stats['improvement'] = $stats['latest_score'] - $stats['first_score'];
        }

        return $stats;
    }
}

if (!function_exists('getSkillQuestionCount')) {
    /**
     * Count questions available per skill type
     */
    function getSkillQuestionCount($section, $skill_type)
    {
        global $conn;
        $table_map = [
            'listening' => 'ielts_listening_questions',
            'reading' => 'ielts_reading_questions'
        ];
        $table = $table_map[$section] ?? null;
        if (!$table) return 0;

        $has_tag_column = false;
        $col_check = $conn->query("SHOW COLUMNS FROM $table LIKE 'question_tag'");
        if ($col_check && $col_check->num_rows > 0) {
            $has_tag_column = true;
        }

        if ($skill_type && $has_tag_column) {
            $stmt = $conn->prepare("SELECT COUNT(*) as cnt FROM $table WHERE question_tag = ? AND status = 'active'");
            $stmt->bind_param("s", $skill_type);
            $stmt->execute();
            $row = $stmt->get_result()->fetch_assoc();
            return (int)($row['cnt'] ?? 0);
        }

        $stmt = $conn->prepare("SELECT COUNT(*) as cnt FROM $table WHERE status = 'active'");
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        return (int)($row['cnt'] ?? 0);
    }
}

if (!function_exists('getAllQuestionsForSection')) {
    function getAllQuestionsForSection($test_session, $section) {
        global $conn;
        $table = '';
        if ($section == 'listening') $table = 'ielts_listening_questions';
        elseif ($section == 'reading') $table = 'ielts_reading_questions';
        elseif ($section == 'writing') $table = 'ielts_writing_prompts';
        elseif ($section == 'speaking') $table = 'ielts_speaking_prompts';
        
        if (empty($table)) return [];
        
        $stmt = $conn->prepare("
            SELECT s.*, tq.question_order, tq.question_id 
            FROM test_questions tq
            JOIN $table s ON tq.question_id = s.id
            WHERE tq.test_session = ? AND tq.section = ?
            ORDER BY tq.question_order ASC
        ");
        $stmt->bind_param("ss", $test_session, $section);
        $stmt->execute();
        return $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    }
}

if (!function_exists('calculateIeltsSectionCorrect')) {
    /**
     * Count total questions and correct answers for a session section.
     * Returns ['total' => int, 'correct' => int].
     */
    function calculateIeltsSectionCorrect($test_session, $section)
    {
        global $conn;
        $map = ['listening' => 'ielts_listening_questions', 'reading' => 'ielts_reading_questions'];
        if (!isset($map[$section])) {
            return ['total' => 0, 'correct' => 0];
        }
        $table = $map[$section];
        $stmt = $conn->prepare("
            SELECT ju.jawaban AS user_answer, q.correct_answer AS correct_answer
            FROM test_questions tq
            JOIN $table q ON tq.question_id = q.id
            LEFT JOIN jawaban_user ju ON ju.id_soal = tq.question_id
                AND ju.test_session COLLATE utf8mb4_unicode_ci = tq.test_session COLLATE utf8mb4_unicode_ci
                AND ju.section COLLATE utf8mb4_unicode_ci = tq.section COLLATE utf8mb4_unicode_ci
            WHERE tq.test_session = ? AND tq.section = ?
        ");
        $stmt->bind_param("ss", $test_session, $section);
        $stmt->execute();
        $result = $stmt->get_result();
        $total = 0;
        $correct = 0;
        while ($row = $result->fetch_assoc()) {
            $total++;
            if (areIeltsAnswersEquivalent($row['user_answer'] ?? '', $row['correct_answer'] ?? '')) {
                $correct++;
            }
        }
        $stmt->close();
        return [
            'total' => $total,
            'correct' => $correct,
        ];
    }
}

if (!function_exists('getIeltsSectionAIBand')) {
    /**
     * Derive a section band from stored AI-scored writing/speaking response rows.
     * Uses the average of stored band_score values; if none exist, falls back to
     * the average of per-criterion means. Returns 0.0 when nothing is scored.
     */
    function getIeltsSectionAIBand($user_id, $test_session, $section)
    {
        global $conn;
        $user_id = (int)$user_id;
        if ($user_id <= 0 || empty($test_session)) {
            return 0.0;
        }
        $configs = [
            'writing' => [
                'table' => 'ielts_writing_responses',
                'criteria' => ['task_achievement', 'coherence_cohesion', 'lexical_resource', 'grammatical_range'],
            ],
            'speaking' => [
                'table' => 'ielts_speaking_responses',
                'criteria' => ['fluency_coherence', 'lexical_resource', 'grammatical_range', 'pronunciation'],
            ],
        ];
        if (!isset($configs[$section])) {
            return 0.0;
        }
        $cfg = $configs[$section];
        try {
            if (!ieltsTableExists($cfg['table'])) {
                return 0.0;
            }
            $table = $cfg['table'];
            $cols = implode(', ', $cfg['criteria']);
            $stmt = $conn->prepare("SELECT band_score, $cols FROM $table WHERE user_id = ? AND test_session = ?");
            if (!$stmt) {
                return 0.0;
            }
            $stmt->bind_param("is", $user_id, $test_session);
            $stmt->execute();
            $res = $stmt->get_result();

            $band_values = [];
            $criterion_values = array_fill_keys($cfg['criteria'], []);
            while ($row = $res->fetch_assoc()) {
                if (isset($row['band_score']) && is_numeric($row['band_score']) && (float)$row['band_score'] > 0) {
                    $band_values[] = (float)$row['band_score'];
                }
                foreach ($cfg['criteria'] as $col) {
                    if (isset($row[$col]) && is_numeric($row[$col]) && (float)$row[$col] > 0) {
                        $criterion_values[$col][] = (float)$row[$col];
                    }
                }
            }
            $stmt->close();

            if (!empty($band_values)) {
                $avg = array_sum($band_values) / count($band_values);
                $band = roundToHalfBand(max(0.0, min(9.0, $avg)));
                return $band > 0 ? $band : 0.0;
            }

            $means = [];
            foreach ($criterion_values as $values) {
                if (!empty($values)) {
                    $means[] = array_sum($values) / count($values);
                }
            }
            if (empty($means)) {
                return 0.0;
            }
            $avg = array_sum($means) / count($means);
            $band = roundToHalfBand(max(0.0, min(9.0, $avg)));
            return $band > 0 ? $band : 0.0;
        } catch (Throwable $e) {
            error_log('getIeltsSectionAIBand failed: ' . $e->getMessage());
            return 0.0;
        }
    }
}

if (!function_exists('finalizeIeltsTestResult')) {
    /**
     * Compute and persist the IELTS result for a completed test session.
     * Idempotent: returns the existing row if a result already exists.
     */
    function finalizeIeltsTestResult($user_id, $test_session, $test_type = 'exam', $trial_section = null)
    {
        global $conn;

        $stmt = $conn->prepare("SELECT * FROM test_results WHERE test_session = ? LIMIT 1");
        $stmt->bind_param("s", $test_session);
        $stmt->execute();
        $existing = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if ($existing) {
            return $existing;
        }

        $l = calculateIeltsSectionCorrect($test_session, 'listening');
        $r = calculateIeltsSectionCorrect($test_session, 'reading');

        $scaleTo40 = function ($correct, $total) {
            if ($total <= 0) return 0;
            return (int)round($correct * 40 / $total);
        };

        $l_band = $l['total'] > 0 ? calculateListeningBand($scaleTo40($l['correct'], $l['total'])) : 0.0;
        $r_band = $r['total'] > 0 ? calculateReadingBand($scaleTo40($r['correct'], $r['total'])) : 0.0;
        $w_band = getIeltsSectionAIBand($user_id, $test_session, 'writing');
        $s_band = getIeltsSectionAIBand($user_id, $test_session, 'speaking');

        if ($w_band > 0 && $s_band > 0) {
            $overall = roundToHalfBand(($l_band + $r_band + $w_band + $s_band) / 4);
        } else {
            $bands = [];
            if ($l['total'] > 0) $bands[] = $l_band;
            if ($r['total'] > 0) $bands[] = $r_band;
            if ($w_band > 0) $bands[] = $w_band;
            if ($s_band > 0) $bands[] = $s_band;
            $overall = $bands ? roundToHalfBand(array_sum($bands) / count($bands)) : 0.0;
        }

        $session_row = getTestSessionRow($test_session, $user_id);
        $duration = 0;
        if ($session_row && !empty($session_row['test_started_at'])) {
            $duration = max(0, time() - strtotime($session_row['test_started_at']));
        }

        // Only write columns that actually exist in this deployment
        $cols = [];
        $res = $conn->query("SHOW COLUMNS FROM test_results");
        if ($res) {
            while ($c = $res->fetch_assoc()) {
                $cols[$c['Field']] = true;
            }
        }

        $values = [];
        $values['id_user'] = (int)$user_id;
        $values['test_session'] = $test_session;
        $values['test_type'] = $test_type;
        if (isset($cols['trial_section']) && $trial_section) $values['trial_section'] = $trial_section;
        if (isset($cols['listening_correct'])) $values['listening_correct'] = $l['correct'];
        if (isset($cols['structure_correct'])) $values['structure_correct'] = 0;
        if (isset($cols['reading_correct'])) $values['reading_correct'] = $r['correct'];
        if (isset($cols['listening_score'])) $values['listening_score'] = $l_band;
        if (isset($cols['structure_score'])) $values['structure_score'] = 0;
        if (isset($cols['reading_score'])) $values['reading_score'] = $r_band;
        if (isset($cols['total_score'])) $values['total_score'] = (int)round($overall * 10);
        if (isset($cols['duration_seconds'])) $values['duration_seconds'] = $duration;
        if (isset($cols['listening_band'])) $values['listening_band'] = $l_band;
        if (isset($cols['reading_band'])) $values['reading_band'] = $r_band;
        if (isset($cols['writing_band'])) $values['writing_band'] = $w_band;
        if (isset($cols['speaking_band'])) $values['speaking_band'] = $s_band;
        if (isset($cols['overall_band'])) $values['overall_band'] = $overall;
        if (isset($cols['completed_at'])) $values['completed_at'] = date('Y-m-d H:i:s');

        $fields = array_keys($values);
        $placeholders = implode(',', array_fill(0, count($fields), '?'));
        $types = '';
        $params = [];
        foreach ($values as $v) {
            if (is_int($v)) {
                $types .= 'i';
                $params[] = $v;
            } else {
                $types .= 's';
                $params[] = (string)$v;
            }
        }
        $updates = [];
        foreach ($fields as $f) {
            if ($f === 'id_user' || $f === 'test_session') continue;
            $updates[] = "$f = VALUES($f)";
        }
        $sql = "INSERT INTO test_results (" . implode(',', $fields) . ") VALUES ($placeholders)";
        if ($updates) {
            $sql .= " ON DUPLICATE KEY UPDATE " . implode(', ', $updates);
        }

        $stmt = $conn->prepare($sql);
        if (!$stmt) {
            return null;
        }
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $stmt->close();

        try {
            recordWrongAnswers((int)$user_id, $test_session);
        } catch (\Throwable $e) {
            error_log('recordWrongAnswers failed: ' . $e->getMessage());
        }

        $stmt = $conn->prepare("SELECT * FROM test_results WHERE test_session = ? LIMIT 1");
        $stmt->bind_param("s", $test_session);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        return $row;
    }
}
?>
