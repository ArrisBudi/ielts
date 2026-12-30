<?php
if (php_sapi_name() !== 'cli') { http_response_code(403); exit('Forbidden'); }
// Enable error reporting for debugging
error_reporting(E_ALL);
ini_set('display_errors', 1);

echo "Starting debug...<br>";

try {
    session_start();
    echo "Session started<br>";
    
    require_once '../includes/config.php';
    echo "Config loaded<br>";
    
    require_once '../includes/settings.php';
    echo "Settings loaded<br>";
    
    // Check if user is logged in and is student
    if (!isset($_SESSION['user_id']) || !isset($_SESSION['role']) || $_SESSION['role'] !== 'student') {
        echo "User not logged in or not student<br>";
        header("Location: ../login.php");
        exit();
    }
    
    echo "User check passed<br>";
    
    // Test website settings
    $website_title = getWebsiteTitle();
    $website_logo = getWebsiteLogo();
    echo "Website settings loaded: " . $website_title . "<br>";
    
    // Simple test data
    $test_type = $_GET['type'] ?? 'exam';
    $listening_band = 7.5;
    $reading_band = 7.0;
    $writing_band = 6.5;
    $speaking_band = 7.0;
    
    echo "Test data set<br>";
    
    // Simple score calculation
    $total_score = round(($listening_band + $reading_band + $writing_band + $speaking_band) / 4 * 2) / 2;
    
    echo "Scores calculated: L=$listening_band, R=$reading_band, W=$writing_band, S=$speaking_band, Total=$total_score<br>";
    
    function getScoreLevel($score) {
        if ($score >= 8.5) return ['Expert', 'success', 'C2 level proficiency'];
        if ($score >= 7.0) return ['Very Good', 'primary', 'C1 proficiency'];
        if ($score >= 5.5) return ['Competent', 'warning', 'B2 proficiency'];
        if ($score >= 4.0) return ['Limited', 'info', 'B1 proficiency'];
        return ['Extremely Limited', 'danger', 'A2 proficiency'];
    }
    
    $level = getScoreLevel($total_score);
    echo "Level calculated: " . $level[0] . "<br>";
    
    echo "All calculations successful!<br>";
    
} catch (Exception $e) {
    echo "Error: " . $e->getMessage() . "<br>";
    echo "File: " . $e->getFile() . "<br>";
    echo "Line: " . $e->getLine() . "<br>";
}

echo "Debug completed.";
?>