<?php
// IELTS Settings helper functions

// Load all site settings once per request (memoized)
function getSiteSettings() {
    static $settings = null;
    if ($settings !== null) {
        return $settings;
    }

    global $conn;
    if (!isset($conn)) {
        require_once __DIR__ . '/config.php';
    }

    $settings = [];
    try {
        $result = $conn->query("SELECT setting_key, setting_value FROM site_settings");
        if ($result) {
            while ($row = $result->fetch_assoc()) {
                $settings[$row['setting_key']] = $row['setting_value'];
            }
        }
    } catch (Exception $e) {
        $settings = [];
    }

    return $settings;
}

// Function to get setting value
function getSiteSetting($key, $default = '') {
    $settings = getSiteSettings();
    if (array_key_exists($key, $settings)) {
        return $settings[$key];
    }
    return $default;
}

// Function to get website title
function getWebsiteTitle() {
    return getSiteSetting('website_title', 'IELTS Academic Practice');
}

// Function to get website logo
function getWebsiteLogo() {
    return getSiteSetting('website_logo', '');
}

// Function to get website favicon
function getWebsiteFavicon() {
    return getSiteSetting('website_favicon', '');
}

// Function to get logo HTML
function getLogoHTML($class = '', $alt = 'Logo') {
    $logo = getWebsiteLogo();
    if (!empty($logo) && file_exists(__DIR__ . '/../' . $logo)) {
        return '<img src="' . htmlspecialchars($logo) . '" alt="' . htmlspecialchars($alt) . '" class="' . htmlspecialchars($class) . '">';
    }
    return '';
}

// Function to get favicon HTML
function getFaviconHTML() {
    $favicon = getWebsiteFavicon();
    if (!empty($favicon) && file_exists(__DIR__ . '/../' . $favicon)) {
        $ext = pathinfo($favicon, PATHINFO_EXTENSION);
        $type = 'image/x-icon';
        
        if ($ext == 'png') $type = 'image/png';
        elseif ($ext == 'jpg' || $ext == 'jpeg') $type = 'image/jpeg';
        elseif ($ext == 'gif') $type = 'image/gif';
        
        return '<link rel="icon" type="' . $type . '" href="' . htmlspecialchars($favicon) . '">';
    }
    return '';
}

function getComplianceDisclaimerHTML() {
    $disclaimer = 'IELTS is jointly owned by British Council, IDP: IELTS Australia and Cambridge University Press & Assessment. This website is an independent practice platform and is not endorsed or approved by any of the IELTS partners. All practice materials are created for educational purposes only and do not represent actual IELTS test content.';
    return '<div class="text-center small" style="opacity:0.8">' . htmlspecialchars($disclaimer) . '</div>';
}

function getCurrentLanguage() {
    $hl = $_GET['hl'] ?? '';
    $hl = strtolower($hl);
    if ($hl !== 'id' && $hl !== 'en') {
        $hl = 'en';
    }
    return $hl;
}

function buildUrlWithLang($lang) {
    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $host = $_SERVER['HTTP_HOST'] ?? '';
    $uri = $_SERVER['REQUEST_URI'] ?? '/';
    $parts = parse_url($uri);
    $path = $parts['path'] ?? '/';
    $query = [];
    if (!empty($parts['query'])) {
        parse_str($parts['query'], $query);
    }
    $query['hl'] = $lang;
    $qs = http_build_query($query);
    return $scheme . '://' . $host . $path . (!empty($qs) ? ('?' . $qs) : '');
}

function getHreflangTags() {
    $current = getCurrentLanguage();
    $enUrl = buildUrlWithLang('en');
    $idUrl = buildUrlWithLang('id');
    $out = [];
    $out[] = '<link rel="alternate" hreflang="en" href="' . htmlspecialchars($enUrl) . '">';
    $out[] = '<link rel="alternate" hreflang="id" href="' . htmlspecialchars($idUrl) . '">';
    $out[] = '<link rel="alternate" hreflang="x-default" href="' . htmlspecialchars($current === 'en' ? $enUrl : $idUrl) . '">';
    return implode("\n", $out);
}

// ============================================================
// Theme Color Configuration (IELTS Branding)
// ============================================================

function getThemeColors() {
    $defaults = [
        'theme_primary'        => '#2FB9C3',
        'theme_primary_hover'  => '#A50D24',
        'theme_primary_light'  => '#E8384F',
        'theme_primary_dark'   => '#1B365D',
        'theme_accent'         => '#D4A843',
        'theme_body_bg'        => '#F0F2F5',
        'theme_hero_start'     => '#0F1D33',
        'theme_hero_end'       => '#2FB9C3',
        'theme_navbar_bg'      => 'rgba(255,255,255,0.95)',
        'theme_footer_bg'      => '#0F1D33',
    ];

    $colors = [];
    foreach ($defaults as $key => $default) {
        $colors[$key] = getSiteSetting($key, $default);
    }
    return $colors;
}

function getThemeCSS() {
    $c = getThemeColors();

    $primaryRgb = hexToRgb($c['theme_primary']);
    $rgbStr = $primaryRgb ? "{$primaryRgb['r']},{$primaryRgb['g']},{$primaryRgb['b']}" : '200,16,46';

    $css = "<style id=\"dynamic-theme\">\n:root {\n";
    $css .= "  --ielts-primary: {$c['theme_primary']};\n";
    $css .= "  --ielts-primary-hover: {$c['theme_primary_hover']};\n";
    $css .= "  --ielts-primary-light: {$c['theme_primary_light']};\n";
    $css .= "  --ielts-navy: {$c['theme_primary_dark']};\n";
    $css .= "  --ielts-gold: {$c['theme_accent']};\n";
    $css .= "  --bg-body: {$c['theme_body_bg']};\n";
    $css .= "  --ielts-primary-rgb: {$rgbStr};\n";
    // Legacy compatibility
    $css .= "  --tg-blue: {$c['theme_primary']};\n";
    $css .= "  --primary: {$c['theme_primary']};\n";
    $css .= "  --primary-dark: {$c['theme_primary_hover']};\n";
    $css .= "}\n</style>\n";

    return $css;
}

function hexToRgb($hex) {
    $hex = ltrim($hex, '#');
    if (strlen($hex) === 3) {
        $hex = $hex[0].$hex[0].$hex[1].$hex[1].$hex[2].$hex[2];
    }
    if (strlen($hex) !== 6) return null;
    return [
        'r' => hexdec(substr($hex, 0, 2)),
        'g' => hexdec(substr($hex, 2, 2)),
        'b' => hexdec(substr($hex, 4, 2)),
    ];
}

// ============================================================
// IELTS Band Score Helpers
// ============================================================

/**
 * Get CEFR level from IELTS overall band score
 */
function getBandCEFR($band) {
    if ($band >= 8.5) return ['Expert', 'C2'];
    if ($band >= 7.0) return ['Very Good', 'C1'];
    if ($band >= 5.5) return ['Competent', 'B2'];
    if ($band >= 4.0) return ['Limited', 'B1'];
    if ($band >= 2.5) return ['Extremely Limited', 'A2'];
    return ['Non-user', 'A1'];
}

/**
 * Get CSS class for band score color
 */
function getBandColorClass($band) {
    if ($band >= 7.5) return 'band-expert';
    if ($band >= 6.0) return 'band-good';
    if ($band >= 5.0) return 'band-competent';
    return 'band-limited';
}

/**
 * Get hex color for band score
 */
function getBandColor($band) {
    if ($band >= 7.5) return '#16A34A';
    if ($band >= 6.0) return '#2563EB';
    if ($band >= 5.0) return '#D97706';
    return '#DC2626';
}
?>
