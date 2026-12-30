<?php
if (php_sapi_name() !== 'cli') { http_response_code(403); exit('Forbidden'); }
require_once "/Applications/XAMPP/xamppfiles/htdocs/2026/ielts/includes/config.php";
require_once "/Applications/XAMPP/xamppfiles/htdocs/2026/ielts/includes/settings.php";
echo getSiteSetting("active_ai_api", "NULL") . "\n";
echo getSiteSetting(getSiteSetting("active_ai_api", ""), "NULL") . "\n";
