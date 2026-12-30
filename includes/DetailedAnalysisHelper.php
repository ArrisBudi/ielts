<?php
// includes/DetailedAnalysisHelper.php
// Comprehensive analysis functions for admin-only detailed reports (IELTS)

/**
 * Resolve an IELTS band from band column with safe legacy fallback.
 */
function daResolveBand($row, $bandKey, $scoreKey = null, $isOverall = false)
{
    if (isset($row[$bandKey]) && $row[$bandKey] !== null && $row[$bandKey] !== '' && is_numeric($row[$bandKey])) {
        return (float)$row[$bandKey];
    }
    if ($scoreKey && isset($row[$scoreKey]) && is_numeric($row[$scoreKey])) {
        $v = (float)$row[$scoreKey];
        if ($v <= 9) {
            return $v;
        }
        if ($isOverall) {
            return $v > 90 ? round($v / 100, 1) : round($v / 10, 1);
        }
        return $v <= 68 ? round($v / 10, 1) : round($v / 100, 1);
    }
    return 0.0;
}

/**
 * Get comprehensive detailed analysis for admin download.
 */
function getDetailedAnalysis($user_id, $test_session)
{
    global $conn;

    $analysis = [
        'student_info' => [],
        'overall_performance' => [],
        'section_breakdown' => [],
        'detailed_weaknesses' => [],
        'strength_areas' => [],
        'recommendations' => [],
        'study_syllabus' => []
    ];

    $stmt = $conn->prepare("
        SELECT u.full_name, u.username, tr.*
        FROM test_results tr
        JOIN users u ON tr.id_user = u.id_user
        WHERE tr.test_session = ? AND tr.id_user = ?
    ");
    $stmt->bind_param("si", $test_session, $user_id);
    $stmt->execute();
    $result = $stmt->get_result()->fetch_assoc();

    if (!$result) {
        return null;
    }

    $overall_band = daResolveBand($result, 'overall_band', 'total_score', true);
    $listening_band = daResolveBand($result, 'listening_band', 'listening_score');
    $reading_band = daResolveBand($result, 'reading_band', 'reading_score');
    $writing_band = daResolveBand($result, 'writing_band', 'writing_score');
    $speaking_band = daResolveBand($result, 'speaking_band', 'speaking_score');

    $listening_correct = (int)($result['listening_correct'] ?? 0);
    $reading_correct = (int)($result['reading_correct'] ?? 0);

    $analysis['student_info'] = [
        'name' => $result['full_name'],
        'username' => $result['username'],
        'email' => $result['email'] ?? 'N/A',
        'test_date' => !empty($result['completed_at']) ? date('F j, Y g:i A', strtotime($result['completed_at'])) : '-',
        'duration' => gmdate('H:i:s', (int)($result['duration_seconds'] ?? 0))
    ];

    $analysis['overall_performance'] = [
        'overall_band' => $overall_band,
        'listening_band' => $listening_band,
        'reading_band' => $reading_band,
        'writing_band' => $writing_band,
        'speaking_band' => $speaking_band,
        'listening_score' => $listening_band,
        'reading_score' => $reading_band,
        'writing_score' => $writing_band,
        'speaking_score' => $speaking_band,
        'total_score' => $overall_band,
        'listening_correct' => $listening_correct,
        'reading_correct' => $reading_correct,
        'listening_total' => 40,
        'reading_total' => 40,
        'listening_percentage' => round(min(100, max(0, ($listening_correct / 40) * 100)), 1),
        'reading_percentage' => round(min(100, max(0, ($reading_correct / 40) * 100)), 1),
        'level' => function_exists('getScoreLevel') ? getScoreLevel($overall_band) : ['Intermediate', 'B1']
    ];

    // Section breakdown for IELTS sections
    $analysis['section_breakdown']['listening'] = getDetailedSectionAnalysis($user_id, $test_session, 'listening');
    $analysis['section_breakdown']['reading'] = getDetailedSectionAnalysis($user_id, $test_session, 'reading');
    $analysis['section_breakdown']['writing'] = ['section_name' => 'Writing', 'total_questions' => 0, 'type_breakdown' => []];
    $analysis['section_breakdown']['speaking'] = ['section_name' => 'Speaking', 'total_questions' => 0, 'type_breakdown' => []];

    // Detailed weaknesses (all types with at least 1 error)
    $all_weaknesses = [];
    foreach ($analysis['section_breakdown'] as $section => $data) {
        foreach (($data['type_breakdown'] ?? []) as $type_data) {
            if ($type_data['incorrect'] > 0) {
                $all_weaknesses[] = [
                    'section' => ucfirst($section),
                    'type' => $type_data['type'],
                    'incorrect' => $type_data['incorrect'],
                    'total' => $type_data['total'],
                    'percentage_wrong' => $type_data['percentage_wrong'],
                    'severity' => getSeverityLevel($type_data['percentage_wrong'])
                ];
            }
        }
    }

    usort($all_weaknesses, function ($a, $b) {
        return $b['percentage_wrong'] <=> $a['percentage_wrong'];
    });

    $analysis['detailed_weaknesses'] = $all_weaknesses;

    // Strength areas (types with 80%+ accuracy)
    $strengths = [];
    foreach ($analysis['section_breakdown'] as $section => $data) {
        foreach (($data['type_breakdown'] ?? []) as $type_data) {
            if ($type_data['percentage_correct'] >= 80) {
                $strengths[] = [
                    'section' => ucfirst($section),
                    'type' => $type_data['type'],
                    'correct' => $type_data['correct'],
                    'total' => $type_data['total'],
                    'percentage_correct' => $type_data['percentage_correct']
                ];
            }
        }
    }
    $analysis['strength_areas'] = $strengths;

    // Quick Wins (Top 1 weakness per section)
    $quick_wins = [];
    $section_order = ['listening', 'reading', 'writing', 'speaking'];

    foreach ($section_order as $sec) {
        $sec_weaknesses = $analysis['section_breakdown'][$sec]['type_breakdown'] ?? [];

        $sec_weaknesses = array_filter($sec_weaknesses, function ($w) {
            return $w['incorrect'] > 0;
        });

        if (!empty($sec_weaknesses)) {
            usort($sec_weaknesses, function ($a, $b) {
                return $b['incorrect'] <=> $a['incorrect'];
            });

            $top = $sec_weaknesses[0];
            $quick_wins[] = [
                'section' => ucfirst($sec),
                'focus' => $top['type'],
                'impact' => "Fixing this improves accuracy by approx. " . round(($top['incorrect'] / max(1, $top['total'])) * 100) . "%",
                'severity' => getSeverityLevel($top['percentage_wrong'])
            ];
        }
    }
    $analysis['quick_wins'] = $quick_wins;

    $analysis['recommendations'] = generateComprehensiveRecommendations($all_weaknesses);
    $analysis['study_syllabus'] = generateDetailedSyllabus($all_weaknesses, $analysis['overall_performance']);

    return $analysis;
}

/**
 * Get detailed analysis for one IELTS section (listening/reading) using IELTS tables.
 */
function getDetailedSectionAnalysis($user_id, $test_session, $section)
{
    global $conn;

    $data = [
        'section_name' => ucfirst($section),
        'total_questions' => in_array($section, ['listening', 'reading'], true) ? 40 : 0,
        'type_breakdown' => []
    ];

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
        ORDER BY incorrect DESC
    ";

    try {
        $stmt = $conn->prepare($sql);
        if (!$stmt) {
            return $data;
        }
        $stmt->bind_param("iss", $user_id, $test_session, $section);
        $stmt->execute();
        $result = $stmt->get_result();

        while ($row = $result->fetch_assoc()) {
            $type = $row['type'];
            if (empty($type)) {
                continue;
            }
            $type = ucwords(str_replace('_', ' ', $type));
            $percentage_correct = ($row['total'] > 0) ? round(($row['correct'] / $row['total']) * 100, 1) : 0;
            $percentage_wrong = ($row['total'] > 0) ? round(($row['incorrect'] / $row['total']) * 100, 1) : 0;

            $data['type_breakdown'][] = [
                'type' => $type,
                'total' => (int)$row['total'],
                'correct' => (int)$row['correct'],
                'incorrect' => (int)$row['incorrect'],
                'percentage_correct' => $percentage_correct,
                'percentage_wrong' => $percentage_wrong
            ];
        }
    } catch (Exception $e) {
        // Return empty breakdown on error
    }

    return $data;
}

function safe_get($array, $key, $default = null)
{
    return isset($array[$key]) ? $array[$key] : $default;
}

function getSeverityLevel($percentage_wrong)
{
    if ($percentage_wrong >= 70)
        return 'Critical';
    if ($percentage_wrong >= 50)
        return 'High';
    if ($percentage_wrong >= 30)
        return 'Moderate';
    return 'Low';
}

/**
 * Generate comprehensive recommendations based on weaknesses
 */
function generateComprehensiveRecommendations($weaknesses)
{
    $recommendations = [];

    $rec_library = [
        'Listening' => [
            'Multiple Choice' => [
                'focus' => 'Listen for paraphrases of the question and options',
                'strategy' => 'Read the questions before the audio starts and underline keywords',
                'practice' => 'Practice with IELTS Listening Part 1-4 recordings and check transcripts',
                'tip' => 'The correct answer is usually a paraphrase, not the exact words you hear'
            ],
            'Form Completion' => [
                'focus' => 'Pay attention to names, numbers, dates and spelling',
                'strategy' => 'Predict the type of answer needed before listening',
                'practice' => 'Listen to everyday conversations and note down key details',
                'tip' => 'Answers must fit the word limit stated in the instructions'
            ]
        ],
        'Reading' => [
            'True False Not Given' => [
                'focus' => 'Distinguish between false information and information not stated',
                'strategy' => 'Find the exact part of the passage that relates to the statement',
                'practice' => 'Complete timed True/False/Not Given sets and justify each answer with text evidence',
                'tip' => 'Do not use outside knowledge; judge only against the passage'
            ],
            'Matching Headings' => [
                'focus' => 'Identify the main idea of each paragraph',
                'strategy' => 'Read the first and last sentences of each paragraph first',
                'practice' => 'Skim academic articles and summarise each paragraph in a few words',
                'tip' => 'Headings describe the whole paragraph, not a single detail'
            ],
            'Multiple Choice' => [
                'focus' => 'Scan for keywords and eliminate clearly wrong options',
                'strategy' => 'Locate the relevant section, then compare each option carefully',
                'practice' => 'Practice scanning with timed reading passages',
                'tip' => 'Beware of options that are true but do not answer the question'
            ]
        ]
    ];

    foreach ($weaknesses as $weakness) {
        $section = $weakness['section'];
        $type = $weakness['type'];

        $rec = null;
        if (isset($rec_library[$section])) {
            foreach ($rec_library[$section] as $key => $value) {
                if (stripos($type, $key) !== false) {
                    $rec = $value;
                    break;
                }
            }
        }

        if (!$rec) {
            $rec = [
                'focus' => "Review the fundamentals of $type questions",
                'strategy' => "Practice regularly with authentic IELTS materials",
                'practice' => "Complete 20-30 practice questions daily",
                'tip' => "Analyze your mistakes to identify patterns"
            ];
        }

        $recommendations[] = [
            'section' => $section,
            'type' => $type,
            'severity' => $weakness['severity'],
            'details' => $rec
        ];
    }

    return $recommendations;
}

/**
 * Generate detailed 8-12 week study syllabus based on weaknesses
 */
function generateDetailedSyllabus($weaknesses, $performance_data)
{
    $total_band = (float)($performance_data['overall_band'] ?? 0);
    $scores = [
        'Listening' => (float)($performance_data['listening_band'] ?? 0),
        'Reading' => (float)($performance_data['reading_band'] ?? 0),
        'Writing' => (float)($performance_data['writing_band'] ?? 0),
        'Speaking' => (float)($performance_data['speaking_band'] ?? 0)
    ];

    $min_score = min($scores);
    $weakest_skills = array_keys($scores, $min_score);
    $primary_weakness_area = $weakest_skills[0];

    $weeks = 8;
    if ($total_band < 5.5)
        $weeks = 12;
    elseif ($total_band < 6.5)
        $weeks = 10;

    $syllabus = [];

    $grouped = [
        'Listening' => [],
        'Reading' => [],
        'Writing' => [],
        'Speaking' => []
    ];

    foreach ($weaknesses as $w) {
        if (isset($grouped[$w['section']])) {
            $grouped[$w['section']][] = $w;
        }
    }

    $all_sections = ['Listening', 'Reading', 'Writing', 'Speaking'];

    for ($week = 1; $week <= $weeks; $week++) {
        $week_plan = [
            'week_number' => $week,
            'theme' => '',
            'daily_activities' => [],
            'practice_tests' => [],
            'goals' => []
        ];

        if ($week <= 2) {
            $week_plan['theme'] = "Emergency Focus: $primary_weakness_area Foundation";

            $w_type = !empty($grouped[$primary_weakness_area]) ? $grouped[$primary_weakness_area][0]['type'] : 'General';
            $focused_acts = generateWeeklyActivities($primary_weakness_area, $w_type);

            $week_plan['daily_activities'] = [
                'Day 1' => "Diagnostic: exact identification of $primary_weakness_area issues.",
                'Day 2' => $focused_acts['Day 1'] ?? "Focus on $primary_weakness_area basics.",
                'Day 3' => $focused_acts['Day 2'] ?? "Practice $primary_weakness_area questions.",
                'Day 4' => $focused_acts['Day 3'] ?? "Intensive $primary_weakness_area drills.",
                'Day 5' => "Cross-training: Light practice on the other sections (20 mins).",
                'Day 6' => "Review errors from Day 2-4. Create personal error log.",
                'Day 7' => "Rest and motivation."
            ];

            $week_plan['goals'] = [
                "Stop the bleeding in $primary_weakness_area",
                "Understand fundamental rules of $primary_weakness_area",
                "Complete at least 50 practice questions"
            ];
        } elseif ($week <= 4) {
            $remaining = array_values(array_diff($all_sections, [$primary_weakness_area]));
            $secondary = $remaining[($week % 2) % count($remaining)];

            $week_plan['theme'] = "Skill Building: $secondary and Integration";
            $week_plan['daily_activities'] = generateWeeklyActivities($secondary, 'General');
            $week_plan['daily_activities']['Day 5'] = "Maintenance: 30 mins of $primary_weakness_area practice.";
            $week_plan['goals'] = ["Improve competence in $secondary", "Maintain gains in $primary_weakness_area"];
        } else {
            $focus_section = $all_sections[($week - 5) % count($all_sections)];
            $week_plan['theme'] = "Advanced Module: $focus_section";

            $w_type = !empty($grouped[$focus_section]) ? $grouped[$focus_section][0]['type'] : 'General';
            $week_plan['daily_activities'] = generateWeeklyActivities($focus_section, $w_type);
            $week_plan['goals'] = ["Master advanced $focus_section questions", "time management optimization"];
        }

        if ($week % 2 == 0) {
            $week_plan['practice_tests'][] = 'Complete one section practice test (30-60 min)';
        }
        if ($week == 4 || $week == 8 || $week == 12) {
            $week_plan['practice_tests'][] = 'Complete Full-Length IELTS Academic Practice Exam';
        }

        $syllabus[] = $week_plan;
    }

    return $syllabus;
}

/**
 * Generate daily activities for a specific section and weakness type
 */
function generateWeeklyActivities($section, $weakness_type)
{
    $activities = [];

    if ($section == 'Listening') {
        $activities = [
            'Day 1' => "Study $weakness_type question types. Learn identification strategies (30 min).",
            'Day 2' => "Practice 15-20 $weakness_type questions. Take detailed notes.",
            'Day 3' => "Listen to academic lectures (TED, Coursera) and identify $weakness_type (45 min).",
            'Day 4' => "Dictation practice: Listen and write down 3-5 short conversations.",
            'Day 5' => "Speed practice: 25 listening questions in 20 minutes. Review errors.",
            'Day 6' => "Mixed listening practice: 30 questions all types. Focus on $weakness_type.",
            'Day 7' => "Review the week. Listen to 2 podcasts for general comprehension."
        ];
    } elseif ($section == 'Reading') {
        $activities = [
            'Day 1' => "Learn strategies for $weakness_type questions. Practice with 2-3 passages.",
            'Day 2' => "Vocabulary building: Learn 50 new academic words. Use in sentences.",
            'Day 3' => "Read 3-4 academic passages. Practice $weakness_type questions (20-25 Qs).",
            'Day 4' => "Skimming and scanning drills: 5 passages, find key information in 2 min each.",
            'Day 5' => "Timed practice: 2 full passages (13-14 questions each) in 25 minutes.",
            'Day 6' => "Mixed reading practice: 3 passages, all question types, focus on $weakness_type.",
            'Day 7' => "Read one long academic article (non-IELTS). Summarize main ideas."
        ];
    } elseif ($section == 'Writing') {
        $activities = [
            'Day 1' => "Analyze band descriptors for $weakness_type. Review model answers (30 min).",
            'Day 2' => "Practice Task 1 data description in 20 minutes. Check word count.",
            'Day 3' => "Practice Task 2 essay planning and introduction writing (45 min).",
            'Day 4' => "Rewrite one essay focusing on coherence and paragraph topics.",
            'Day 5' => "Timed writing: one Task 1 + one Task 2. Review against criteria.",
            'Day 6' => "Grammar and vocabulary upgrade: paraphrase 15 sentences.",
            'Day 7' => "Review the week. Read one band 8/9 sample answer."
        ];
    } else { // Speaking
        $activities = [
            'Day 1' => "Study $weakness_type strategies for IELTS Speaking Parts 1-3 (30 min).",
            'Day 2' => "Record Part 1 answers and review fluency and pronunciation.",
            'Day 3' => "Practice Part 2 cue cards with 1 minute preparation and 2 minute talk.",
            'Day 4' => "Practice Part 3 discussion questions and extend answers with examples.",
            'Day 5' => "Timed mock speaking session. Review feedback.",
            'Day 6' => "Shadow a native speaker recording for intonation and rhythm.",
            'Day 7' => "Review the week. Record one full speaking test."
        ];
    }

    return $activities;
}
?>
