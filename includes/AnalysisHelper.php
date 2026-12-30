<?php
// includes/AnalysisHelper.php
require_once __DIR__ . '/skill_taxonomy.php';

/**
 * Generates a detailed weakness analysis for a given test session (IELTS).
 * Synchronized with DetailedAnalysisHelper logic for consistency.
 */
function getWeaknessAnalysis($user_id, $test_session, $total_score = 0)
{
    global $conn;

    $analysis = [
        'weaknesses' => [],
        'recommendations' => [],
        'section_status' => []
    ];

    // IELTS sections with question-level breakdown (listening and reading)
    $sections = ['listening', 'reading'];
    $all_weaknesses = [];

    foreach ($sections as $section) {
        $section_data = analyzeSectionUnified($user_id, $test_session, $section);

        $analysis['section_status'][$section] = [
            'percentage_correct' => $section_data['percentage_correct'],
            'top_weakness' => $section_data['top_weakness'] ?? null
        ];

        foreach ($section_data['weaknesses'] as $w) {
            $all_weaknesses[] = $w;
        }
    }

    usort($all_weaknesses, function ($a, $b) {
        return $b['percentage_wrong'] <=> $a['percentage_wrong'];
    });

    $analysis['weaknesses'] = array_slice($all_weaknesses, 0, 5);

    if ($total_score > 0 && !empty($analysis['weaknesses'])) {
        $ai_recs = getAIRecommendations($user_id, $test_session, $analysis['weaknesses'], $total_score);

        if ($ai_recs && !empty($ai_recs)) {
            $analysis['recommendations'] = $ai_recs;
        } else {
            foreach ($analysis['weaknesses'] as $weakness) {
                $analysis['recommendations'][] = getAdaptiveRecommendation($weakness['section'], $weakness['type'], $total_score);
            }
        }
    }

    return $analysis;
}

/**
 * Analyze one IELTS section using test_questions + IELTS question tables.
 */
function analyzeSectionUnified($user_id, $test_session, $section)
{
    global $conn;

    $data = [
        'percentage_correct' => 0,
        'weaknesses' => [],
        'top_weakness' => null
    ];

    $columnMap = [
        'listening' => 'listening_correct',
        'reading' => 'reading_correct'
    ];

    // Get authoritative percentage from test_results when the column exists
    try {
        $col_name = $columnMap[$section] ?? null;
        if ($col_name) {
            $escCol = $conn->real_escape_string($col_name);
            $hasCol = $conn->query("SHOW COLUMNS FROM test_results LIKE '{$escCol}'");
            if ($hasCol && $hasCol->num_rows > 0) {
                $stmt = $conn->prepare("SELECT {$col_name} FROM test_results WHERE test_session = ? AND id_user = ?");
                $stmt->bind_param("si", $test_session, $user_id);
                $stmt->execute();
                $result = $stmt->get_result();

                if ($row = $result->fetch_assoc()) {
                    $correct_count = (int)($row[$col_name] ?? 0);
                    $data['percentage_correct'] = round(($correct_count / 40) * 100, 1);
                }
                $stmt->close();
            }
        }
    } catch (Exception $e) {
        error_log("Error fetching section percentage: " . $e->getMessage());
    }

    $tableMap = [
        'listening' => 'ielts_listening_questions',
        'reading' => 'ielts_reading_questions'
    ];
    if (!isset($tableMap[$section])) {
        return $data;
    }
    $table = $tableMap[$section];

    $sql = "
        SELECT
            q.question_type AS type,
            COUNT(*) AS total,
            SUM(CASE WHEN ju.jawaban IS NOT NULL AND TRIM(ju.jawaban) <> ''
                     AND TRIM(UPPER(ju.jawaban)) COLLATE utf8mb4_unicode_ci = TRIM(UPPER(q.correct_answer)) COLLATE utf8mb4_unicode_ci
                     THEN 1 ELSE 0 END) AS correct,
            SUM(CASE WHEN ju.jawaban IS NOT NULL AND TRIM(ju.jawaban) <> ''
                     AND TRIM(UPPER(ju.jawaban)) COLLATE utf8mb4_unicode_ci <> TRIM(UPPER(q.correct_answer)) COLLATE utf8mb4_unicode_ci
                     THEN 1 ELSE 0 END) AS incorrect
        FROM test_questions tq
        JOIN $table q ON tq.question_id = q.id
        LEFT JOIN jawaban_user ju ON ju.id_soal = tq.question_id
            AND ju.test_session COLLATE utf8mb4_unicode_ci = tq.test_session COLLATE utf8mb4_unicode_ci
            AND ju.section COLLATE utf8mb4_unicode_ci = tq.section COLLATE utf8mb4_unicode_ci
        WHERE tq.user_id = ? AND tq.test_session = ? AND tq.section = ?
        GROUP BY q.question_type
        HAVING COUNT(*) > 0 AND type IS NOT NULL
        ORDER BY incorrect DESC
    ";

    try {
        $stmt = $conn->prepare($sql);
        if (!$stmt)
            return $data;
        $stmt->bind_param("iss", $user_id, $test_session, $section);
        $stmt->execute();
        $result = $stmt->get_result();

        $total_correct_section = 0;
        $total_attempts_section = 0;

        while ($row = $result->fetch_assoc()) {
            $type = $row['type'];
            if (empty($type)) {
                $type = 'General ' . ucfirst($section);
            } elseif (function_exists('getSkillLabel')) {
                $type = getSkillLabel($section, $type);
            } else {
                $type = ucwords(str_replace('_', ' ', $type));
            }

            $percentage_wrong = ($row['total'] > 0) ? round(($row['incorrect'] / $row['total']) * 100, 1) : 0;

            if ($row['incorrect'] > 0) {
                $w = [
                    'section' => ucfirst($section),
                    'type' => ucfirst($type),
                    'incorrect_count' => (int)$row['incorrect'],
                    'total' => (int)$row['total'],
                    'percentage_wrong' => $percentage_wrong
                ];
                $data['weaknesses'][] = $w;
            }

            $total_correct_section += (int)$row['correct'];
            $total_attempts_section += (int)$row['total'];
        }
        $stmt->close();

        if ($data['percentage_correct'] == 0 && $total_attempts_section > 0) {
            $data['percentage_correct'] = round(($total_correct_section / $total_attempts_section) * 100, 1);
        }

        if (!empty($data['weaknesses'])) {
            usort($data['weaknesses'], function ($a, $b) {
                return $b['incorrect_count'] <=> $a['incorrect_count'];
            });
            $data['top_weakness'] = $data['weaknesses'][0]['type'];
        }
    } catch (Exception $e) {
        // fail silently
    }

    return $data;
}

/**
 * Returns adaptive study tips based on IELTS band score
 */
function getAdaptiveRecommendation($section, $type, $total_score)
{
    if ($total_score > 0 && $total_score < 5.0) {
        return getFundamentalRecommendation($section);
    }

    $tips = [
        'Listening' => [
            'Multiple Choice' => 'Read the options before listening and underline keywords. Watch for paraphrases.',
            'Form Completion' => 'Predict the type of answer needed and check spelling and word limits.',
            'Matching' => 'Listen for the order of information and cross off options as they are used.',
            'Short Answer' => 'Keep answers concise and stay within the word limit.'
        ],
        'Reading' => [
            'True False Not Given' => 'Compare each statement with the exact part of the passage; do not use outside knowledge.',
            'Matching' => 'Underline keywords in headings and scan for synonyms in each paragraph.',
            'Multiple Choice' => 'Locate the relevant section first, then eliminate clearly wrong options.',
            'Completion' => 'Predict the word type and copy words exactly from the passage.'
        ]
    ];

    if (isset($tips[$section])) {
        foreach ($tips[$section] as $key => $tip) {
            if (stripos($type, $key) !== false) {
                return [
                    'type' => "$section: $type",
                    'tip' => $tip
                ];
            }
        }
    }

    return [
        'type' => "$section: $type",
        'tip' => 'Review general strategies for this section with authentic IELTS practice materials.'
    ];
}

/**
 * Generate AI-powered personalized recommendations (Indonesian)
 * Falls back to static tips if AI fails
 */
function getAIRecommendations($user_id, $test_session, $weaknesses, $total_score)
{
    require_once __DIR__ . '/ai_helper.php';

    try {
        $config = getActiveAIProvider();
        if (!$config) {
            error_log("AI Provider not configured, using static tips");
            return null;
        }

        $weakness_list = "";
        foreach ($weaknesses as $w) {
            $weakness_list .= "- {$w['section']}: {$w['type']} ({$w['incorrect_count']} kesalahan)\n";
        }

        $level = function_exists('getScoreLevel') ? getScoreLevel($total_score) : ['Intermediate', 'B1'];
        $level_name = $level[0] ?? 'Intermediate';

        $prompt = <<<PROMPT
Anda adalah tutor IELTS Academic yang berpengalaman. Siswa baru saja menyelesaikan tes dengan hasil berikut:

**Overall Band**: {$total_score}/9.0 (Level: {$level_name})

**Area Kelemahan**:
{$weakness_list}

Tugas Anda:
1. Berikan 3-5 saran belajar yang SPESIFIK dan ACTIONABLE dalam Bahasa Indonesia
2. Fokus pada area kelemahan yang disebutkan di atas
3. Gunakan bahasa yang mendukung tapi jujur
4. Setiap saran harus bisa dilakukan HARI INI oleh siswa
5. Berikan tips praktis, bukan teori umum

Format output:
Kembalikan dalam format JSON array seperti ini:
[
  {
    "type": "Listening: Multiple Choice",
    "tip": "Dengarkan podcast bahasa Inggris 15 menit setiap hari. Fokus pada percakapan pendek antara 2 orang."
  }
]

PENTING: Kembalikan HANYA JSON array, tanpa penjelasan tambahan.
PROMPT;

        $response = callAI($prompt, $config, 1500);

        $json_start = strpos($response, '[');
        $json_end = strrpos($response, ']');

        if ($json_start === false || $json_end === false) {
            error_log("AI response doesn't contain JSON array");
            return null;
        }

        $json_str = substr($response, $json_start, $json_end - $json_start + 1);
        $parsed = json_decode($json_str, true);

        if (!$parsed || !is_array($parsed)) {
            error_log("Failed to parse AI recommendations");
            return null;
        }

        $validated = [];
        foreach ($parsed as $rec) {
            if (isset($rec['type']) && isset($rec['tip'])) {
                $validated[] = $rec;
            }
        }

        if (empty($validated)) {
            return null;
        }

        return $validated;

    } catch (Exception $e) {
        error_log("AI Recommendation Error: " . $e->getMessage());
        return null;
    }
}

/**
 * Fundamental recommendations for low band scores
 */
function getFundamentalRecommendation($section)
{
    $fund_tips = [
        'Listening' => [
            'type' => 'Listening: Basic Skills',
            'tip' => 'Don\'t panic if you miss a word. Focus on catching just the main verb (action) and the noun (person/thing).'
        ],
        'Reading' => [
            'type' => 'Reading: Vocabulary',
            'tip' => 'Focus on building your vocabulary. Try to learn the 100 most common academic words.'
        ],
        'Writing' => [
            'type' => 'Writing: Basics',
            'tip' => 'Make sure every paragraph has a clear topic sentence and a clear main idea.'
        ],
        'Speaking' => [
            'type' => 'Speaking: Basics',
            'tip' => 'Practice answering simple questions in full sentences and record yourself.'
        ]
    ];
    return $fund_tips[$section] ?? ['type' => $section, 'tip' => 'Practice the basics.'];
}
?>
