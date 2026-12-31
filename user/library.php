<?php
/**
 * Learning Library — browse supplementary IELTS learning content.
 * Read-only view over supp_* tables. No DB writes.
 */
session_start();
require_once '../includes/config.php';
require_once '../includes/settings.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: ../login.php");
    exit();
}

$user_id = $_SESSION['user_id'];
$full_name = $_SESSION['full_name'] ?? 'Student';
$website_title = getWebsiteTitle();

/* ---------------- Helpers ---------------- */

if (!function_exists('lib_esc')) {
    function lib_esc($v)
    {
        return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
    }
}

if (!function_exists('lib_table_exists')) {
    function lib_table_exists($conn, $table)
    {
        static $cache = [];
        if (isset($cache[$table])) return $cache[$table];
        $exists = false;
        try {
            $stmt = $conn->prepare("SELECT COUNT(*) AS c FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?");
            if ($stmt) {
                $stmt->bind_param('s', $table);
                $stmt->execute();
                $row = $stmt->get_result()->fetch_assoc();
                $exists = ((int)($row['c'] ?? 0)) > 0;
                $stmt->close();
            }
        } catch (Throwable $e) {
            $exists = false;
        }
        $cache[$table] = $exists;
        return $exists;
    }
}

if (!function_exists('lib_query')) {
    function lib_query($conn, $sql, $types = '', $params = [])
    {
        try {
            $stmt = $conn->prepare($sql);
            if (!$stmt) return null;
            if ($types !== '') {
                $bind = [$types];
                foreach ($params as $k => $v) {
                    $bind[] = &$params[$k];
                }
                call_user_func_array([$stmt, 'bind_param'], $bind);
            }
            if (!$stmt->execute()) {
                $stmt->close();
                return null;
            }
            $res = $stmt->get_result();
            $stmt->close();
            return $res;
        } catch (Throwable $e) {
            return null;
        }
    }
}

if (!function_exists('lib_decode_json')) {
    function lib_decode_json($raw)
    {
        if ($raw === null) return null;
        $t = trim((string) $raw);
        if ($t === '') return null;
        $first = $t[0];
        if ($first === '[' || $first === '{') {
            $d = json_decode($t, true);
            if (json_last_error() === JSON_ERROR_NONE && is_array($d)) return $d;
        }
        return null;
    }
}

if (!function_exists('lib_is_list')) {
    function lib_is_list($a)
    {
        if (!is_array($a) || $a === []) return false;
        return array_keys($a) === range(0, count($a) - 1);
    }
}

if (!function_exists('lib_flat_scalar')) {
    function lib_flat_scalar($v)
    {
        if (is_array($v)) {
            $parts = [];
            foreach ($v as $item) {
                $s = lib_flat_scalar($item);
                if ($s !== '') $parts[] = $s;
            }
            return implode(', ', $parts);
        }
        if ($v === null) return '';
        return (string) $v;
    }
}

if (!function_exists('lib_render_array')) {
    function lib_render_array($arr, $depth = 0)
    {
        if (!is_array($arr) || $arr === []) return '';
        if ($depth > 3) return lib_esc(lib_flat_scalar($arr));
        $html = '';
        if (lib_is_list($arr)) {
            $html .= '<ul class="lib-list">';
            foreach ($arr as $item) {
                $html .= '<li>';
                if (is_array($item)) {
                    if (lib_is_list($item)) {
                        $html .= lib_esc(lib_flat_scalar($item));
                    } else {
                        $pairs = [];
                        foreach ($item as $k => $v) {
                            $val = is_array($v) ? lib_flat_scalar($v) : (string) $v;
                            $val = trim($val);
                            if ($val === '') continue;
                            $label = is_string($k) ? ucwords(str_replace(['_', '-'], ' ', $k)) : '';
                            $pairs[] = ($label !== '' ? '<strong>' . lib_esc($label) . ':</strong> ' : '') . lib_esc($val);
                        }
                        $html .= implode('<br>', $pairs);
                    }
                } else {
                    $html .= lib_esc((string) $item);
                }
                $html .= '</li>';
            }
            $html .= '</ul>';
        } else {
            $html .= '<ul class="lib-list">';
            foreach ($arr as $k => $v) {
                $val = is_array($v) ? lib_flat_scalar($v) : (string) $v;
                $val = trim($val);
                if ($val === '') continue;
                $label = is_string($k) ? ucwords(str_replace(['_', '-'], ' ', $k)) : '';
                $html .= '<li>' . ($label !== '' ? '<strong>' . lib_esc($label) . ':</strong> ' : '') . lib_esc($val) . '</li>';
            }
            $html .= '</ul>';
        }
        return $html;
    }
}

if (!function_exists('lib_rich')) {
    function lib_rich($raw)
    {
        if ($raw === null) return '';
        if (is_array($raw)) return lib_render_array($raw);
        $s = trim((string) $raw);
        if ($s === '') return '';
        $dec = lib_decode_json($s);
        if ($dec !== null) return lib_render_array($dec);
        return nl2br(lib_esc($s));
    }
}

if (!function_exists('lib_field')) {
    function lib_field($label, $html)
    {
        if ($html === null || trim((string) $html) === '') return '';
        return '<div class="lib-field"><div class="lib-label">' . lib_esc($label) . '</div><div class="lib-text">' . $html . '</div></div>';
    }
}

if (!function_exists('lib_badges')) {
    function lib_badges($items)
    {
        $out = '';
        foreach ($items as $item) {
            $text = trim((string) $item);
            if ($text === '') continue;
            $out .= '<span class="lib-badge">' . lib_esc($text) . '</span>';
        }
        return $out !== '' ? '<div class="lib-badges">' . $out . '</div>' : '';
    }
}

if (!function_exists('lib_duration')) {
    function lib_duration($seconds)
    {
        $s = (int) $seconds;
        if ($s <= 0) return '';
        $m = intdiv($s, 60);
        $r = $s % 60;
        return $m . ':' . str_pad((string) $r, 2, '0', STR_PAD_LEFT);
    }
}

if (!function_exists('lib_url')) {
    function lib_url(array $params)
    {
        $clean = [];
        foreach ($params as $k => $v) {
            if ($v === null || $v === '') continue;
            $clean[$k] = $v;
        }
        $qs = http_build_query($clean);
        return 'library.php' . ($qs !== '' ? '?' . $qs : '');
    }
}

/* ---------------- Tab configuration ---------------- */

$lib_tabs = [
    'vocabulary' => [
        'label' => 'Vocabulary',
        'icon' => 'fa-book',
        'table' => 'supp_vocabulary',
        'order' => 'id ASC',
        'search' => ['word', 'ipa', 'definition', 'indonesian', 'example', 'topic', 'word_family', 'collocations'],
        'filters' => ['cefr_level', 'topic', 'pos'],
    ],
    'grammar' => [
        'label' => 'Grammar',
        'icon' => 'fa-spell-check',
        'table' => 'supp_grammar_topics',
        'order' => 'order_index ASC, id ASC',
        'search' => ['name', 'description', 'rule', 'examples', 'common_mistakes', 'category', 'subcategory', 'topic_key'],
        'filters' => ['cefr_level', 'category', 'subcategory'],
    ],
    'pronunciation' => [
        'label' => 'Pronunciation',
        'icon' => 'fa-microphone-lines',
        'table' => 'supp_pronunciation',
        'order' => 'id ASC',
        'search' => ['word', 'ipa', 'category', 'subcategory', 'example_sentence', 'common_mistake', 'tip'],
        'filters' => ['difficulty', 'category', 'test_type'],
    ],
    'speaking' => [
        'label' => 'Speaking Drills',
        'icon' => 'fa-comments',
        'table' => 'supp_speaking_drills',
        'order' => 'id ASC',
        'search' => ['phrase', 'ipa', 'category', 'target_rhythm', 'common_mistake', 'tip'],
        'filters' => ['difficulty', 'category', 'test_type', 'cefr_level'],
    ],
    'lessons' => [
        'label' => 'Lesson Topics',
        'icon' => 'fa-lightbulb',
        'table' => 'supp_lesson_topics',
        'order' => 'order_index ASC, id ASC',
        'search' => ['name', 'description', 'theory', 'key_strategies', 'common_mistakes', 'example_prompt', 'topic_key', 'subcategory'],
        'filters' => ['cefr_level', 'test_type', 'section'],
    ],
    'writing' => [
        'label' => 'Writing Templates',
        'icon' => 'fa-pen-nib',
        'table' => 'supp_writing_templates',
        'order' => 'id ASC',
        'search' => ['title', 'description', 'structure', 'example', 'key_phrases', 'common_mistakes'],
        'filters' => ['cefr_level', 'test_type', 'task_type'],
    ],
    'strategies' => [
        'label' => 'Test Strategies',
        'icon' => 'fa-chess-knight',
        'table' => 'supp_test_strategies',
        'order' => 'order_index ASC, id ASC',
        'search' => ['name', 'description', 'framework', 'key_actions', 'examples', 'strategy_key', 'category'],
        'filters' => ['cefr_level', 'test_type', 'category'],
    ],
    'videos' => [
        'label' => 'Video Lessons',
        'icon' => 'fa-circle-play',
        'table' => 'supp_video_lessons',
        'order' => 'id ASC',
        'search' => ['title', 'description', 'topic', 'channel', 'key_vocabulary', 'category'],
        'filters' => ['cefr_level', 'test_type', 'category', 'difficulty'],
    ],
    'listening' => [
        'label' => 'Listening Passages',
        'icon' => 'fa-headphones',
        'table' => 'supp_listening_passages',
        'order' => 'id ASC',
        'search' => ['title', 'passage', 'category', 'source', 'voice'],
        'filters' => ['cefr_level', 'test_type', 'category', 'difficulty'],
    ],
    'diagnostic' => [
        'label' => 'Diagnostic',
        'icon' => 'fa-clipboard-question',
        'table' => 'supp_diagnostic_questions',
        'order' => 'id ASC',
        'search' => ['question', 'explanation', 'topic', 'options', 'source', 'audio_text'],
        'filters' => ['test_type', 'section', 'difficulty', 'is_active'],
    ],
];

$filter_labels = [
    'cefr_level' => 'CEFR',
    'topic' => 'Topic',
    'pos' => 'Part of speech',
    'category' => 'Category',
    'subcategory' => 'Subcategory',
    'test_type' => 'Test type',
    'section' => 'Section',
    'difficulty' => 'Difficulty',
    'task_type' => 'Task type',
    'is_active' => 'Status',
];

$tab_keys = array_keys($lib_tabs);
$tab = isset($_GET['tab']) && in_array($_GET['tab'], $tab_keys, true) ? $_GET['tab'] : 'vocabulary';
$cfg = $lib_tabs[$tab];

$q = isset($_GET['q']) ? trim((string) $_GET['q']) : '';
if (function_exists('mb_substr')) {
    $q = mb_substr($q, 0, 100, 'UTF-8');
} else {
    $q = substr($q, 0, 100);
}

$filters = [];
foreach ($cfg['filters'] as $col) {
    $val = isset($_GET[$col]) ? trim((string) $_GET[$col]) : '';
    if ($val !== '') {
        if ($col === 'is_active' && $val !== '0' && $val !== '1') continue;
        $filters[$col] = $val;
    }
}

$page = max(1, (int) ($_GET['page'] ?? 1));
$per_page = 50;

$table = $cfg['table'];
$table_ok = lib_table_exists($conn, $table);

$rows = [];
$total = 0;
$total_pages = 1;
$offset = 0;
$load_error = false;
$filter_options = [];

if ($table_ok) {
    $where = [];
    $types = '';
    $params = [];

    if ($q !== '') {
        $like = '%' . addcslashes($q, '%_\\') . '%';
        $or = [];
        foreach ($cfg['search'] as $scol) {
            $or[] = "`$scol` LIKE ?";
            $types .= 's';
            $params[] = $like;
        }
        if ($or) $where[] = '(' . implode(' OR ', $or) . ')';
    }

    foreach ($filters as $col => $val) {
        $where[] = "`$col` = ?";
        $types .= 's';
        $params[] = $val;
    }

    $where_sql = $where ? ' WHERE ' . implode(' AND ', $where) : '';

    $count_res = lib_query($conn, "SELECT COUNT(*) AS cnt FROM `$table`$where_sql", $types, $params);
    if ($count_res === null) {
        $load_error = true;
    } else {
        $crow = $count_res->fetch_assoc();
        $total = (int) ($crow['cnt'] ?? 0);
        $total_pages = max(1, (int) ceil($total / $per_page));
        if ($page > $total_pages) {
            $page = $total_pages;
        }
        $offset = ($page - 1) * $per_page;

        $data_sql = "SELECT * FROM `$table`$where_sql ORDER BY {$cfg['order']} LIMIT ? OFFSET ?";
        $data_types = $types . 'ii';
        $data_params = $params;
        $data_params[] = $per_page;
        $data_params[] = $offset;
        $data_res = lib_query($conn, $data_sql, $data_types, $data_params);
        if ($data_res === null) {
            $load_error = true;
        } else {
            while ($r = $data_res->fetch_assoc()) {
                $rows[] = $r;
            }
        }
    }

    // Distinct filter options (only when table loaded)
    if (!$load_error) {
        foreach ($cfg['filters'] as $col) {
            if (isset($filter_options[$col])) continue;
            $opts = [];
            try {
                $stmt = $conn->prepare("SELECT DISTINCT `$col` AS v FROM `$table` WHERE `$col` IS NOT NULL AND `$col` <> '' ORDER BY v ASC LIMIT 80");
                if ($stmt) {
                    $stmt->execute();
                    $res = $stmt->get_result();
                    while ($r = $res->fetch_assoc()) {
                        $opts[] = (string) $r['v'];
                    }
                    $stmt->close();
                }
            } catch (Throwable $e) {
                $opts = [];
            }
            if (isset($filters[$col]) && !in_array($filters[$col], $opts, true)) {
                $opts[] = $filters[$col];
                sort($opts);
            }
            $filter_options[$col] = $opts;
        }
    }
}

$has_filter_form = ($q !== '' || !empty($filters));
$filter_label = function ($col, $val) {
    if ($col === 'is_active') {
        return $val === '1' ? 'Active' : 'Inactive';
    }
    return $val;
};

/* ---------------- Layout ---------------- */

$page_title = 'Library';
$active_page = 'library';

$page_css = <<<'CSS'
    .lib-hero { display: flex; align-items: flex-start; justify-content: space-between; gap: 1rem; flex-wrap: wrap; margin-bottom: 1.25rem; }
    .lib-hero h1 { font-family: var(--font-display); font-size: 1.55rem; font-weight: 800; margin: 0; color: var(--gray-900); }
    .lib-hero p { color: var(--gray-500); font-size: 0.9rem; margin: 0.3rem 0 0; }
    .lib-tabs { display: flex; flex-wrap: wrap; gap: 0.45rem; margin-bottom: 1.15rem; }
    .lib-chip { display: inline-flex; align-items: center; gap: 0.4rem; padding: 0.45rem 0.85rem; border-radius: var(--radius-pill); border: 1px solid var(--border-color); background: #fff; color: var(--gray-600); font-size: 0.8rem; font-weight: 600; text-decoration: none; transition: all 0.15s; max-width: 100%; }
    .lib-chip:hover { border-color: var(--ielts-primary); color: var(--ielts-primary); }
    .lib-chip.active { background: var(--ielts-primary); border-color: var(--ielts-primary); color: #fff; }
    .lib-chip:focus-visible { outline: 2px solid var(--ielts-primary); outline-offset: 2px; }
    .lib-toolbar { background: #fff; border: 1px solid var(--border-color); border-radius: var(--radius-lg); padding: 0.9rem 1rem; margin-bottom: 1.15rem; }
    .lib-filters { display: flex; flex-wrap: wrap; gap: 0.55rem; align-items: flex-end; }
    .lib-filter-group { display: flex; flex-direction: column; gap: 0.2rem; min-width: 0; flex: 1 1 160px; }
    .lib-filter-group.grow { flex: 2 1 240px; }
    .lib-filter-group label { font-size: 0.68rem; font-weight: 700; text-transform: uppercase; letter-spacing: 0.04em; color: var(--gray-500); }
    .lib-input, .lib-select { width: 100%; max-width: 100%; min-width: 0; padding: 0.5rem 0.7rem; border: 1px solid var(--border-color); border-radius: var(--radius-sm); font-size: 0.85rem; background: #fff; color: var(--gray-800); }
    .lib-input:focus-visible, .lib-select:focus-visible, .lib-btn:focus-visible { outline: 2px solid var(--ielts-primary); outline-offset: 2px; }
    .lib-btn { display: inline-flex; align-items: center; gap: 0.4rem; padding: 0.5rem 0.95rem; border-radius: var(--radius-sm); border: 1px solid var(--ielts-primary); background: var(--ielts-primary); color: #fff; font-size: 0.82rem; font-weight: 700; text-decoration: none; cursor: pointer; }
    .lib-btn:hover { background: var(--ielts-primary-hover); border-color: var(--ielts-primary-hover); color: #fff; }
    .lib-btn.ghost { background: #fff; border-color: var(--border-color); color: var(--gray-600); }
    .lib-btn.ghost:hover { border-color: var(--ielts-primary); color: var(--ielts-primary); background: #fff; }
    .lib-count { font-size: 0.8rem; color: var(--gray-500); margin-bottom: 0.8rem; display: flex; flex-wrap: wrap; gap: 0.35rem 0.75rem; justify-content: space-between; align-items: center; }
    .lib-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(min(100%, 320px), 1fr)); gap: 0.9rem; }
    .lib-card { background: #fff; border: 1px solid var(--border-color); border-radius: var(--radius-lg); padding: 1.05rem 1.1rem; min-width: 0; overflow-wrap: anywhere; }
    .lib-card-head { display: flex; align-items: baseline; justify-content: space-between; gap: 0.5rem; flex-wrap: wrap; margin-bottom: 0.35rem; }
    .lib-word { font-family: var(--font-display); font-size: 1.12rem; font-weight: 800; color: var(--gray-900); margin: 0; }
    .lib-ipa { font-family: var(--font-mono, monospace); font-size: 0.82rem; color: var(--iot-teal, var(--ielts-primary)); }
    .lib-badges { display: flex; flex-wrap: wrap; gap: 0.3rem; margin-bottom: 0.55rem; }
    .lib-badge { display: inline-block; padding: 0.15rem 0.55rem; border-radius: var(--radius-pill); background: var(--gray-50); border: 1px solid var(--border-color); font-size: 0.7rem; font-weight: 600; color: var(--gray-600); }
    .lib-badge.teal { background: var(--ielts-primary-subtle); border-color: transparent; color: var(--ielts-primary); }
    .lib-field { margin-top: 0.55rem; }
    .lib-label { font-size: 0.66rem; font-weight: 700; text-transform: uppercase; letter-spacing: 0.04em; color: var(--gray-400); margin-bottom: 0.15rem; }
    .lib-text { font-size: 0.86rem; color: var(--gray-700, var(--gray-600)); line-height: 1.55; }
    .lib-list { margin: 0; padding-left: 1.05rem; font-size: 0.84rem; color: var(--gray-700, var(--gray-600)); line-height: 1.55; }
    .lib-list li { margin-bottom: 0.2rem; }
    .lib-list li:last-child { margin-bottom: 0; }
    .lib-acc { background: #fff; border: 1px solid var(--border-color); border-radius: var(--radius-lg); margin-bottom: 0.7rem; overflow: hidden; }
    .lib-acc > summary { list-style: none; cursor: pointer; padding: 0.95rem 1.05rem; display: flex; align-items: center; justify-content: space-between; gap: 0.75rem; }
    .lib-acc > summary::-webkit-details-marker { display: none; }
    .lib-acc > summary:focus-visible { outline: 2px solid var(--ielts-primary); outline-offset: -2px; }
    .lib-acc-title { font-weight: 700; font-size: 0.95rem; color: var(--gray-900); min-width: 0; overflow-wrap: anywhere; }
    .lib-acc-sub { font-size: 0.78rem; color: var(--gray-500); margin-top: 0.2rem; }
    .lib-chev { color: var(--gray-400); font-size: 0.8rem; transition: transform 0.15s; flex-shrink: 0; }
    .lib-acc[open] > summary .lib-chev { transform: rotate(180deg); }
    .lib-acc-body { padding: 0.9rem 1.05rem 1.05rem; border-top: 1px solid var(--gray-100, var(--border-color)); }
    .lib-video-frame { position: relative; width: 100%; aspect-ratio: 16 / 9; border-radius: var(--radius-md); overflow: hidden; background: #000; }
    .lib-video-frame iframe { position: absolute; inset: 0; width: 100%; height: 100%; border: 0; }
    .lib-answer { margin-top: 0.6rem; border-top: 1px dashed var(--border-color); padding-top: 0.55rem; }
    .lib-answer > summary { cursor: pointer; font-size: 0.8rem; font-weight: 700; color: var(--ielts-primary); list-style: none; display: inline-flex; align-items: center; gap: 0.35rem; }
    .lib-answer > summary::-webkit-details-marker { display: none; }
    .lib-answer > summary:focus-visible { outline: 2px solid var(--ielts-primary); outline-offset: 2px; border-radius: 4px; }
    .lib-answer-body { margin-top: 0.5rem; font-size: 0.84rem; color: var(--gray-700, var(--gray-600)); line-height: 1.55; overflow-wrap: anywhere; }
    .lib-answer-key { display: inline-block; padding: 0.15rem 0.55rem; border-radius: var(--radius-sm); background: #ECFDF5; color: #047857; font-weight: 700; font-size: 0.8rem; }
    .lib-pager { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 0.6rem; margin-top: 1.25rem; }
    .lib-pager-links { display: flex; flex-wrap: wrap; gap: 0.3rem; }
    .lib-pager-links a, .lib-pager-links span { padding: 0.4rem 0.7rem; border-radius: var(--radius-sm); font-size: 0.78rem; font-weight: 600; text-decoration: none; border: 1px solid var(--border-color); background: #fff; color: var(--gray-600); }
    .lib-pager-links a:hover { border-color: var(--ielts-primary); color: var(--ielts-primary); }
    .lib-pager-links a:focus-visible { outline: 2px solid var(--ielts-primary); outline-offset: 2px; }
    .lib-pager-links span.current { background: var(--ielts-primary); border-color: var(--ielts-primary); color: #fff; }
    .lib-pager-links span.disabled { opacity: 0.5; }
    .lib-empty { background: #fff; border: 1px dashed var(--border-color); border-radius: var(--radius-xl); padding: 2.5rem 1.25rem; text-align: center; color: var(--gray-500); }
    .lib-empty i { font-size: 1.8rem; color: var(--gray-400); margin-bottom: 0.6rem; display: block; }
    .lib-empty h2 { font-size: 1rem; font-weight: 700; color: var(--gray-700, var(--gray-800)); margin: 0 0 0.3rem; }
    .lib-empty p { font-size: 0.85rem; margin: 0; }
    .lib-meta-row { display: flex; flex-wrap: wrap; gap: 0.35rem 0.8rem; font-size: 0.74rem; color: var(--gray-400); margin-top: 0.55rem; }
    @media (max-width: 576px) {
        .lib-hero h1 { font-size: 1.3rem; }
        .lib-toolbar { padding: 0.75rem; }
        .lib-filter-group, .lib-filter-group.grow { flex: 1 1 100%; }
        .lib-card { padding: 0.9rem; }
    }
CSS;

include '../includes/user_header.php';

$base_q = $q !== '' ? $q : '';
?>

<div class="lib-hero">
    <div>
        <h1><i class="fas fa-book-open me-2" style="color: var(--ielts-primary);"></i>Library</h1>
        <p>Supplementary IELTS learning content — vocabulary, grammar, pronunciation, strategies, videos and more.</p>
    </div>
</div>

<!-- Tabs -->
<nav class="lib-tabs" aria-label="Library sections">
    <?php foreach ($lib_tabs as $key => $t):
        $is_active = ($key === $tab);
        $href = lib_url(['tab' => $key, 'q' => $base_q]);
    ?>
        <a class="lib-chip<?php echo $is_active ? ' active' : ''; ?>" href="<?php echo lib_esc($href); ?>"<?php echo $is_active ? ' aria-current="page"' : ''; ?>>
            <i class="fas <?php echo lib_esc($t['icon']); ?>" aria-hidden="true"></i> <?php echo lib_esc($t['label']); ?>
        </a>
    <?php endforeach; ?>
</nav>

<?php if (!$table_ok): ?>
    <div class="lib-empty">
        <i class="fas fa-inbox" aria-hidden="true"></i>
        <h2><?php echo lib_esc($cfg['label']); ?> is not available yet</h2>
        <p>This section has not been imported into the library database. Please check back later.</p>
    </div>
<?php elseif ($load_error): ?>
    <div class="lib-empty">
        <i class="fas fa-triangle-exclamation" aria-hidden="true"></i>
        <h2>Could not load <?php echo lib_esc($cfg['label']); ?></h2>
        <p>Please try again. If the problem persists, the library data may not be fully imported.</p>
    </div>
<?php else: ?>

    <!-- Toolbar -->
    <div class="lib-toolbar">
        <form method="get" action="library.php" class="lib-filters" role="search">
            <input type="hidden" name="tab" value="<?php echo lib_esc($tab); ?>">
            <div class="lib-filter-group grow">
                <label for="libQ">Search</label>
                <input type="search" id="libQ" name="q" class="lib-input" value="<?php echo lib_esc($q); ?>" placeholder="Search <?php echo lib_esc(strtolower($cfg['label'])); ?>…" maxlength="100">
            </div>
            <?php foreach ($cfg['filters'] as $col):
                $opts = $filter_options[$col] ?? [];
                if (empty($opts)) continue;
                $cur = $filters[$col] ?? '';
                $label = $filter_labels[$col] ?? ucwords(str_replace('_', ' ', $col));
                $fid = 'libFilter_' . $col;
            ?>
                <div class="lib-filter-group">
                    <label for="<?php echo lib_esc($fid); ?>"><?php echo lib_esc($label); ?></label>
                    <select id="<?php echo lib_esc($fid); ?>" name="<?php echo lib_esc($col); ?>" class="lib-select">
                        <option value="">All</option>
                        <?php foreach ($opts as $opt):
                            $opt_label = $filter_label($col, $opt);
                        ?>
                            <option value="<?php echo lib_esc($opt); ?>"<?php echo ($cur === $opt) ? ' selected' : ''; ?>><?php echo lib_esc($opt_label); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            <?php endforeach; ?>
            <div class="lib-filter-group" style="flex: 0 0 auto;">
                <label>&nbsp;</label>
                <div style="display:flex; gap:0.4rem; flex-wrap:wrap;">
                    <button type="submit" class="lib-btn"><i class="fas fa-search" aria-hidden="true"></i> Apply</button>
                    <?php if ($has_filter_form): ?>
                        <a href="<?php echo lib_esc(lib_url(['tab' => $tab])); ?>" class="lib-btn ghost">Clear</a>
                    <?php endif; ?>
                </div>
            </div>
        </form>
    </div>

    <!-- Result count -->
    <div class="lib-count">
        <span>
            <?php if ($total > 0): ?>
                Showing <?php echo (int) ($offset + 1); ?>–<?php echo (int) min($offset + $per_page, $total); ?> of <?php echo (int) $total; ?> <?php echo lib_esc(strtolower($cfg['label'])); ?><?php echo $total === 1 ? '' : ''; ?>
            <?php else: ?>
                No results found
            <?php endif; ?>
        </span>
        <?php if ($q !== '' || !empty($filters)): ?>
            <span><i class="fas fa-filter me-1" aria-hidden="true"></i> Filtered</span>
        <?php endif; ?>
    </div>

    <?php if (empty($rows)): ?>
        <div class="lib-empty">
            <i class="fas fa-magnifying-glass" aria-hidden="true"></i>
            <h2>No <?php echo lib_esc(strtolower($cfg['label'])); ?> found</h2>
            <p><?php echo ($q !== '' || !empty($filters)) ? 'Try a different search term or clear the filters.' : 'Content will appear here once imported.'; ?></p>
            <?php if ($has_filter_form): ?>
                <div style="margin-top: 0.9rem;">
                    <a href="<?php echo lib_esc(lib_url(['tab' => $tab])); ?>" class="lib-btn ghost">Clear filters</a>
                </div>
            <?php endif; ?>
        </div>
    <?php else: ?>

        <?php if ($tab === 'vocabulary'): ?>
            <div class="lib-grid">
                <?php foreach ($rows as $r):
                    $badges = [];
                    if (!empty($r['pos'])) $badges[] = $r['pos'];
                    if (!empty($r['cefr_level'])) $badges[] = $r['cefr_level'];
                    if (!empty($r['frequency'])) $badges[] = 'freq: ' . $r['frequency'];
                    if (!empty($r['tested_in'])) $badges[] = $r['tested_in'];
                ?>
                    <article class="lib-card">
                        <div class="lib-card-head">
                            <h2 class="lib-word"><?php echo lib_esc($r['word'] ?? ''); ?></h2>
                            <?php if (!empty($r['ipa'])): ?><span class="lib-ipa"><?php echo lib_esc($r['ipa']); ?></span><?php endif; ?>
                        </div>
                        <?php echo lib_badges($badges); ?>
                        <?php echo lib_field('Definition', lib_rich($r['definition'] ?? '')); ?>
                        <?php echo lib_field('Bahasa Indonesia', lib_rich($r['indonesian'] ?? '')); ?>
                        <?php echo lib_field('Example', lib_rich($r['example'] ?? '')); ?>
                        <?php echo lib_field('Word family', lib_rich($r['word_family'] ?? '')); ?>
                        <?php echo lib_field('Collocations', lib_rich($r['collocations'] ?? '')); ?>
                        <?php if (!empty($r['topic'])): ?>
                            <div class="lib-meta-row"><span><i class="fas fa-tag me-1" aria-hidden="true"></i><?php echo lib_esc($r['topic']); ?></span></div>
                        <?php endif; ?>
                    </article>
                <?php endforeach; ?>
            </div>

        <?php elseif ($tab === 'grammar'): ?>
            <?php foreach ($rows as $r):
                $badges = [];
                if (!empty($r['category'])) $badges[] = $r['category'];
                if (!empty($r['subcategory'])) $badges[] = $r['subcategory'];
                if (!empty($r['cefr_level'])) $badges[] = $r['cefr_level'];
                if (!empty($r['frequency'])) $badges[] = 'freq: ' . $r['frequency'];
            ?>
                <details class="lib-acc">
                    <summary>
                        <div>
                            <div class="lib-acc-title"><?php echo lib_esc($r['name'] ?? $r['topic_key'] ?? 'Grammar topic'); ?></div>
                            <?php if ($badges): ?>
                                <div class="lib-acc-sub"><?php echo lib_esc(implode(' · ', $badges)); ?></div>
                            <?php endif; ?>
                        </div>
                        <i class="fas fa-chevron-down lib-chev" aria-hidden="true"></i>
                    </summary>
                    <div class="lib-acc-body">
                        <?php echo lib_field('Description', lib_rich($r['description'] ?? '')); ?>
                        <?php echo lib_field('Rule', lib_rich($r['rule'] ?? '')); ?>
                        <?php echo lib_field('Examples', lib_rich($r['examples'] ?? '')); ?>
                        <?php echo lib_field('Common mistakes', lib_rich($r['common_mistakes'] ?? '')); ?>
                        <?php if (!empty($r['tested_in'])): ?>
                            <div class="lib-meta-row"><span><i class="fas fa-check me-1" aria-hidden="true"></i>Tested in: <?php echo lib_esc($r['tested_in']); ?></span></div>
                        <?php endif; ?>
                    </div>
                </details>
            <?php endforeach; ?>

        <?php elseif ($tab === 'pronunciation' || $tab === 'speaking'): ?>
            <div class="lib-grid">
                <?php foreach ($rows as $r):
                    $head = $tab === 'pronunciation' ? ($r['word'] ?? '') : ($r['phrase'] ?? '');
                    $badges = [];
                    if (!empty($r['category'])) $badges[] = $r['category'];
                    if (!empty($r['subcategory'])) $badges[] = $r['subcategory'];
                    if (!empty($r['difficulty'])) $badges[] = $r['difficulty'];
                    if (!empty($r['cefr_level'])) $badges[] = $r['cefr_level'];
                    if (!empty($r['test_type'])) $badges[] = $r['test_type'];
                    if (!empty($r['part_of_speech'])) $badges[] = $r['part_of_speech'];
                    if (!empty($r['audio_cached'])) $badges[] = 'Audio available';
                ?>
                    <article class="lib-card">
                        <div class="lib-card-head">
                            <h2 class="lib-word"><?php echo lib_esc($head); ?></h2>
                            <?php if (!empty($r['ipa'])): ?><span class="lib-ipa"><?php echo lib_esc($r['ipa']); ?></span><?php endif; ?>
                        </div>
                        <?php echo lib_badges($badges); ?>
                        <?php if ($tab === 'pronunciation'): ?>
                            <?php echo lib_field('Example sentence', lib_rich($r['example_sentence'] ?? '')); ?>
                        <?php else: ?>
                            <?php echo lib_field('Target rhythm', lib_rich($r['target_rhythm'] ?? '')); ?>
                        <?php endif; ?>
                        <?php echo lib_field('Common mistake', lib_rich($r['common_mistake'] ?? '')); ?>
                        <?php echo lib_field('Tip', lib_rich($r['tip'] ?? '')); ?>
                    </article>
                <?php endforeach; ?>
            </div>

        <?php elseif ($tab === 'lessons'): ?>
            <?php foreach ($rows as $r):
                $badges = [];
                if (!empty($r['test_type'])) $badges[] = $r['test_type'];
                if (!empty($r['section'])) $badges[] = $r['section'];
                if (!empty($r['subcategory'])) $badges[] = $r['subcategory'];
                if (!empty($r['cefr_level'])) $badges[] = $r['cefr_level'];
                if (!empty($r['frequency'])) $badges[] = 'freq: ' . $r['frequency'];
            ?>
                <details class="lib-acc">
                    <summary>
                        <div>
                            <div class="lib-acc-title"><?php echo lib_esc($r['name'] ?? $r['topic_key'] ?? 'Lesson topic'); ?></div>
                            <?php if ($badges): ?>
                                <div class="lib-acc-sub"><?php echo lib_esc(implode(' · ', $badges)); ?></div>
                            <?php endif; ?>
                        </div>
                        <i class="fas fa-chevron-down lib-chev" aria-hidden="true"></i>
                    </summary>
                    <div class="lib-acc-body">
                        <?php echo lib_field('Description', lib_rich($r['description'] ?? '')); ?>
                        <?php echo lib_field('Theory', lib_rich($r['theory'] ?? '')); ?>
                        <?php echo lib_field('Key strategies', lib_rich($r['key_strategies'] ?? '')); ?>
                        <?php echo lib_field('Common mistakes', lib_rich($r['common_mistakes'] ?? '')); ?>
                        <?php echo lib_field('Example prompt', lib_rich($r['example_prompt'] ?? '')); ?>
                    </div>
                </details>
            <?php endforeach; ?>

        <?php elseif ($tab === 'writing'): ?>
            <?php foreach ($rows as $r):
                $badges = [];
                if (!empty($r['test_type'])) $badges[] = $r['test_type'];
                if (!empty($r['task_type'])) $badges[] = $r['task_type'];
                if (!empty($r['cefr_level'])) $badges[] = $r['cefr_level'];
                if (!empty($r['estimated_words'])) $badges[] = $r['estimated_words'] . ' words';
            ?>
                <details class="lib-acc">
                    <summary>
                        <div>
                            <div class="lib-acc-title"><?php echo lib_esc($r['title'] ?? 'Writing template'); ?></div>
                            <?php if ($badges): ?>
                                <div class="lib-acc-sub"><?php echo lib_esc(implode(' · ', $badges)); ?></div>
                            <?php endif; ?>
                        </div>
                        <i class="fas fa-chevron-down lib-chev" aria-hidden="true"></i>
                    </summary>
                    <div class="lib-acc-body">
                        <?php echo lib_field('Description', lib_rich($r['description'] ?? '')); ?>
                        <?php echo lib_field('Structure', lib_rich($r['structure'] ?? '')); ?>
                        <?php echo lib_field('Example', lib_rich($r['example'] ?? '')); ?>
                        <?php echo lib_field('Key phrases', lib_rich($r['key_phrases'] ?? '')); ?>
                        <?php echo lib_field('Common mistakes', lib_rich($r['common_mistakes'] ?? '')); ?>
                    </div>
                </details>
            <?php endforeach; ?>

        <?php elseif ($tab === 'strategies'): ?>
            <?php foreach ($rows as $r):
                $badges = [];
                if (!empty($r['test_type'])) $badges[] = $r['test_type'];
                if (!empty($r['category'])) $badges[] = $r['category'];
                if (!empty($r['cefr_level'])) $badges[] = $r['cefr_level'];
            ?>
                <details class="lib-acc">
                    <summary>
                        <div>
                            <div class="lib-acc-title"><?php echo lib_esc($r['name'] ?? $r['strategy_key'] ?? 'Strategy'); ?></div>
                            <?php if ($badges): ?>
                                <div class="lib-acc-sub"><?php echo lib_esc(implode(' · ', $badges)); ?></div>
                            <?php endif; ?>
                        </div>
                        <i class="fas fa-chevron-down lib-chev" aria-hidden="true"></i>
                    </summary>
                    <div class="lib-acc-body">
                        <?php echo lib_field('Description', lib_rich($r['description'] ?? '')); ?>
                        <?php echo lib_field('Framework', lib_rich($r['framework'] ?? '')); ?>
                        <?php echo lib_field('Key actions', lib_rich($r['key_actions'] ?? '')); ?>
                        <?php echo lib_field('Examples', lib_rich($r['examples'] ?? '')); ?>
                    </div>
                </details>
            <?php endforeach; ?>

        <?php elseif ($tab === 'videos'): ?>
            <div class="lib-grid">
                <?php foreach ($rows as $r):
                    $badges = [];
                    if (!empty($r['category'])) $badges[] = $r['category'];
                    if (!empty($r['topic'])) $badges[] = $r['topic'];
                    if (!empty($r['test_type'])) $badges[] = $r['test_type'];
                    if (!empty($r['difficulty'])) $badges[] = $r['difficulty'];
                    if (!empty($r['cefr_level'])) $badges[] = $r['cefr_level'];
                    if (!empty($r['duration_seconds'])) $badges[] = lib_duration($r['duration_seconds']);
                    if (!empty($r['channel'])) $badges[] = $r['channel'];
                    $yt = trim((string) ($r['youtube_id'] ?? ''));
                    $valid_yt = ($yt !== '' && preg_match('/^[A-Za-z0-9_-]{6,20}$/', $yt));
                ?>
                    <article class="lib-card">
                        <?php if ($valid_yt): ?>
                            <div class="lib-video-frame">
                                <iframe src="https://www.youtube.com/embed/<?php echo lib_esc($yt); ?>" title="<?php echo lib_esc($r['title'] ?? 'Video lesson'); ?>" loading="lazy" allow="accelerometer; clipboard-write; encrypted-media; gyroscope; picture-in-picture; web-share" allowfullscreen></iframe>
                            </div>
                        <?php endif; ?>
                        <div class="lib-card-head" style="margin-top: <?php echo $valid_yt ? '0.75rem' : '0'; ?>;">
                            <h2 class="lib-word"><?php echo lib_esc($r['title'] ?? 'Video lesson'); ?></h2>
                        </div>
                        <?php echo lib_badges($badges); ?>
                        <?php echo lib_field('Description', lib_rich($r['description'] ?? '')); ?>
                        <?php echo lib_field('Key vocabulary', lib_rich($r['key_vocabulary'] ?? '')); ?>
                        <?php echo lib_field('Comprehension questions', lib_rich($r['comprehension_questions'] ?? '')); ?>
                    </article>
                <?php endforeach; ?>
            </div>

        <?php elseif ($tab === 'listening'): ?>
            <?php foreach ($rows as $r):
                $badges = [];
                if (!empty($r['category'])) $badges[] = $r['category'];
                if (!empty($r['test_type'])) $badges[] = $r['test_type'];
                if (!empty($r['difficulty'])) $badges[] = $r['difficulty'];
                if (!empty($r['cefr_level'])) $badges[] = $r['cefr_level'];
                if (!empty($r['duration_seconds'])) $badges[] = lib_duration($r['duration_seconds']);
                if (!empty($r['voice'])) $badges[] = $r['voice'];
            ?>
                <details class="lib-acc">
                    <summary>
                        <div>
                            <div class="lib-acc-title"><?php echo lib_esc($r['title'] ?? 'Listening passage'); ?></div>
                            <?php if ($badges): ?>
                                <div class="lib-acc-sub"><?php echo lib_esc(implode(' · ', $badges)); ?></div>
                            <?php endif; ?>
                        </div>
                        <i class="fas fa-chevron-down lib-chev" aria-hidden="true"></i>
                    </summary>
                    <div class="lib-acc-body">
                        <?php echo lib_field('Passage', lib_rich($r['passage'] ?? '')); ?>
                        <?php echo lib_field('Comprehension questions', lib_rich($r['comprehension_questions'] ?? '')); ?>
                        <?php if (!empty($r['source'])): ?>
                            <div class="lib-meta-row"><span><i class="fas fa-source me-1" aria-hidden="true"></i>Source: <?php echo lib_esc($r['source']); ?></span></div>
                        <?php endif; ?>
                    </div>
                </details>
            <?php endforeach; ?>

        <?php elseif ($tab === 'diagnostic'): ?>
            <?php foreach ($rows as $r):
                $badges = [];
                if (!empty($r['test_type'])) $badges[] = $r['test_type'];
                if (!empty($r['section'])) $badges[] = $r['section'];
                if (!empty($r['topic'])) $badges[] = $r['topic'];
                if (!empty($r['difficulty'])) $badges[] = $r['difficulty'];
                if (isset($r['is_active']) && (string) $r['is_active'] === '0') $badges[] = 'Inactive';
            ?>
                <article class="lib-card" style="margin-bottom: 0.7rem;">
                    <div class="lib-badges" style="margin-bottom: 0.45rem;">
                        <?php echo lib_badges($badges); ?><span class="lib-badge teal">Self-check</span>
                    </div>
                    <div class="lib-text" style="font-weight: 600; color: var(--gray-900);"><?php echo lib_rich($r['question'] ?? ''); ?></div>
                    <?php if (!empty($r['options'])): ?>
                        <?php echo lib_field('Options', lib_rich($r['options'])); ?>
                    <?php endif; ?>
                    <?php if (!empty($r['audio_text'])): ?>
                        <?php echo lib_field('Audio script', lib_rich($r['audio_text'])); ?>
                    <?php endif; ?>
                    <details class="lib-answer">
                        <summary><i class="fas fa-eye" aria-hidden="true"></i> Show answer &amp; explanation</summary>
                        <div class="lib-answer-body">
                            <?php if (isset($r['correct_answer']) && trim((string) $r['correct_answer']) !== ''): ?>
                                <div style="margin-bottom: 0.45rem;">Correct answer: <span class="lib-answer-key"><?php echo lib_esc($r['correct_answer']); ?></span></div>
                            <?php endif; ?>
                            <?php echo lib_field('Explanation', lib_rich($r['explanation'] ?? '')); ?>
                        </div>
                    </details>
                    <?php if (!empty($r['source'])): ?>
                        <div class="lib-meta-row"><span>Source: <?php echo lib_esc($r['source']); ?></span></div>
                    <?php endif; ?>
                </article>
            <?php endforeach; ?>
        <?php endif; ?>

        <!-- Pagination -->
        <?php if ($total_pages > 1):
            $base_params = ['tab' => $tab, 'q' => $q] + $filters;
            $window_start = max(1, $page - 2);
            $window_end = min($total_pages, $page + 2);
        ?>
            <nav class="lib-pager" aria-label="Pagination">
                <div style="font-size: 0.8rem; color: var(--gray-500);">Page <?php echo (int) $page; ?> of <?php echo (int) $total_pages; ?></div>
                <div class="lib-pager-links">
                    <?php if ($page > 1): ?>
                        <a href="<?php echo lib_esc(lib_url($base_params + ['page' => $page - 1])); ?>" rel="prev"><i class="fas fa-chevron-left" aria-hidden="true"></i> Prev</a>
                    <?php else: ?>
                        <span class="disabled"><i class="fas fa-chevron-left" aria-hidden="true"></i> Prev</span>
                    <?php endif; ?>

                    <?php if ($window_start > 1): ?>
                        <a href="<?php echo lib_esc(lib_url($base_params + ['page' => 1])); ?>">1</a>
                        <?php if ($window_start > 2): ?><span class="disabled">…</span><?php endif; ?>
                    <?php endif; ?>

                    <?php for ($p = $window_start; $p <= $window_end; $p++): ?>
                        <?php if ($p === $page): ?>
                            <span class="current" aria-current="page"><?php echo (int) $p; ?></span>
                        <?php else: ?>
                            <a href="<?php echo lib_esc(lib_url($base_params + ['page' => $p])); ?>"><?php echo (int) $p; ?></a>
                        <?php endif; ?>
                    <?php endfor; ?>

                    <?php if ($window_end < $total_pages): ?>
                        <?php if ($window_end < $total_pages - 1): ?><span class="disabled">…</span><?php endif; ?>
                        <a href="<?php echo lib_esc(lib_url($base_params + ['page' => $total_pages])); ?>"><?php echo (int) $total_pages; ?></a>
                    <?php endif; ?>

                    <?php if ($page < $total_pages): ?>
                        <a href="<?php echo lib_esc(lib_url($base_params + ['page' => $page + 1])); ?>" rel="next">Next <i class="fas fa-chevron-right" aria-hidden="true"></i></a>
                    <?php else: ?>
                        <span class="disabled">Next <i class="fas fa-chevron-right" aria-hidden="true"></i></span>
                    <?php endif; ?>
                </div>
            </nav>
        <?php endif; ?>

    <?php endif; ?>
<?php endif; ?>

<?php include '../includes/user_footer.php'; ?>
