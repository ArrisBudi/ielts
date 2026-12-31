<?php
// Lightweight test runner for IELTS pure helper functions (no DB required).

$conn = null;
require_once __DIR__ . '/../includes/test_helper.php';

$passed = 0;
$failed = 0;
$failures = [];

function t_assert_true($condition, $name)
{
    global $passed, $failed, $failures;
    if ($condition) {
        $passed++;
    } else {
        $failed++;
        $failures[] = $name;
    }
}

function t_assert_same($expected, $actual, $name)
{
    t_assert_true($expected === $actual, $name . ' (expected ' . var_export($expected, true) . ', got ' . var_export($actual, true) . ')');
}

function t_assert_band($expected, $actual, $name)
{
    t_assert_true(is_numeric($actual) && abs((float)$actual - (float)$expected) < 0.0001, $name . ' (expected ' . $expected . ', got ' . var_export($actual, true) . ')');
}

// --- normalizeIeltsAnswer ---
t_assert_same('TRUE', normalizeIeltsAnswer('T'), 'normalize T -> TRUE');
t_assert_same('TRUE', normalizeIeltsAnswer(' true '), 'normalize lowercase true -> TRUE');
t_assert_same('FALSE', normalizeIeltsAnswer('F'), 'normalize F -> FALSE');
t_assert_same('YES', normalizeIeltsAnswer('Y'), 'normalize Y -> YES');
t_assert_same('NO', normalizeIeltsAnswer('N'), 'normalize N -> NO');
t_assert_same('NOT GIVEN', normalizeIeltsAnswer('NG'), 'normalize NG -> NOT GIVEN');
t_assert_same('NOT GIVEN', normalizeIeltsAnswer('notgiven'), 'normalize NOTGIVEN -> NOT GIVEN');
t_assert_same('NOT GIVEN', normalizeIeltsAnswer('not   given'), 'normalize whitespace -> NOT GIVEN');
t_assert_same('1', normalizeIeltsAnswer('one'), 'normalize ONE -> 1');
t_assert_same('20', normalizeIeltsAnswer('TwEntY'), 'normalize TWENTY -> 20');
t_assert_same('100', normalizeIeltsAnswer('hundred'), 'normalize HUNDRED -> 100');
t_assert_same('', normalizeIeltsAnswer('   '), 'normalize blank -> empty');
t_assert_same('SOME VALUE', normalizeIeltsAnswer('  some   value '), 'normalize collapses whitespace');

// --- areIeltsAnswersEquivalent ---
t_assert_true(areIeltsAnswersEquivalent('T', 'TRUE|T'), 'equivalent pipe alternatives (T)');
t_assert_true(areIeltsAnswersEquivalent('ng', 'NOT GIVEN|NG'), 'equivalent pipe alternatives (NG)');
t_assert_true(areIeltsAnswersEquivalent('one', '1'), 'equivalent number word');
t_assert_true(!areIeltsAnswersEquivalent('', 'TRUE'), 'empty user answer not equivalent');
t_assert_true(!areIeltsAnswersEquivalent('FALSE', 'TRUE'), 'different answers not equivalent');
t_assert_true(areIeltsAnswersEquivalent('cat', 'dog|cat|bird'), 'middle pipe alternative');

// --- getIeltsQuestionOptions ---
$tfng = getIeltsQuestionOptions(['question_type' => 'true_false_not_given']);
t_assert_same(3, count($tfng), 'TFNG option count');
t_assert_same('TRUE', $tfng[0]['value'], 'TFNG first value');
t_assert_same('NOT GIVEN', $tfng[2]['value'], 'TFNG last value');

$ynng = getIeltsQuestionOptions(['question_type' => 'yes_no_not_given']);
t_assert_same(3, count($ynng), 'YNNG option count');
t_assert_same('YES', $ynng[0]['value'], 'YNNG first value');
t_assert_same('NO', $ynng[1]['value'], 'YNNG second value');

$mcq = getIeltsQuestionOptions([
    'question_type' => 'multiple_choice',
    'option_a' => 'First',
    'option_b' => 'Second',
    'option_c' => 'Third',
    'option_d' => 'Fourth',
]);
t_assert_same(4, count($mcq), 'MCQ option count');
t_assert_same('A', $mcq[0]['letter'], 'MCQ first letter');
t_assert_same('D. Fourth', $mcq[3]['label'], 'MCQ last label');

t_assert_same([], getIeltsQuestionOptions(['question_type' => 'sentence_completion']), 'completion has no options');
t_assert_same([], getIeltsQuestionOptions(['question_type' => 'short_answer']), 'short answer has no options');
t_assert_same([], getIeltsQuestionOptions(['question_type' => 'multiple_choice']), 'MCQ without options returns empty');
t_assert_same([], getIeltsQuestionOptions('not-an-array'), 'non-array returns empty');

// --- calculateListeningBand boundaries ---
$listeningBoundaries = [
    [0, 2.0], [3, 2.0], [4, 2.5], [5, 2.5], [6, 3.0], [7, 3.0], [8, 3.5], [10, 3.5],
    [11, 4.0], [12, 4.0], [13, 4.5], [15, 4.5], [16, 5.0], [17, 5.0], [18, 5.5], [22, 5.5],
    [23, 6.0], [25, 6.0], [26, 6.5], [29, 6.5], [30, 7.0], [31, 7.0], [32, 7.5], [34, 7.5],
    [35, 8.0], [36, 8.0], [37, 8.5], [38, 8.5], [39, 9.0], [40, 9.0], [50, 9.0],
];
foreach ($listeningBoundaries as [$correct, $expected]) {
    t_assert_band($expected, calculateListeningBand($correct), "listening band {$correct}");
}

// --- calculateReadingBand boundaries ---
$readingBoundaries = [
    [0, 2.0], [3, 2.0], [4, 2.5], [5, 2.5], [6, 3.0], [7, 3.0], [8, 3.5], [9, 3.5],
    [10, 4.0], [12, 4.0], [13, 4.5], [14, 4.5], [15, 5.0], [18, 5.0], [19, 5.5], [22, 5.5],
    [23, 6.0], [26, 6.0], [27, 6.5], [29, 6.5], [30, 7.0], [32, 7.0], [33, 7.5], [34, 7.5],
    [35, 8.0], [36, 8.0], [37, 8.5], [38, 8.5], [39, 9.0], [40, 9.0],
];
foreach ($readingBoundaries as [$correct, $expected]) {
    t_assert_band($expected, calculateReadingBand($correct), "reading band {$correct}");
}

// --- calculateReadingBandGT exists and boundaries ---
t_assert_true(function_exists('calculateReadingBandGT'), 'calculateReadingBandGT exists');
$gtBoundaries = [
    [0, 0.0], [1, 1.0], [2, 2.0], [4, 2.5], [6, 3.0], [9, 3.5], [12, 4.0],
    [15, 4.5], [19, 5.0], [23, 5.5], [27, 6.0], [30, 6.5], [33, 7.0],
    [35, 7.5], [37, 8.0], [39, 8.5], [40, 9.0],
];
foreach ($gtBoundaries as [$correct, $expected]) {
    t_assert_band($expected, calculateReadingBandGT($correct), "reading GT band {$correct}");
}

// --- roundToHalfBand ---
t_assert_band(6.0, roundToHalfBand(6.0), 'round 6.0');
t_assert_band(6.0, roundToHalfBand(6.24), 'round 6.24 -> 6.0');
t_assert_band(6.5, roundToHalfBand(6.25), 'round 6.25 -> 6.5');
t_assert_band(6.5, roundToHalfBand(6.5), 'round 6.5');
t_assert_band(6.5, roundToHalfBand(6.74), 'round 6.74 -> 6.5');
t_assert_band(7.0, roundToHalfBand(6.75), 'round 6.75 -> 7.0');
t_assert_band(7.0, roundToHalfBand(7.0), 'round 7.0');

// --- presence checks ---
foreach (['normalizeIeltsAnswer', 'areIeltsAnswersEquivalent', 'getIeltsQuestionOptions', 'calculateListeningBand', 'calculateReadingBand', 'roundToHalfBand'] as $fn) {
    t_assert_true(function_exists($fn), "function exists: {$fn}");
}

$total = $passed + $failed;
echo "Tests run: {$total}, passed: {$passed}, failed: {$failed}\n";
if ($failed > 0) {
    echo "Failures:\n";
    foreach ($failures as $f) {
        echo " - {$f}\n";
    }
    exit(1);
}
echo "All tests passed.\n";
exit(0);
