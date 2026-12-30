<?php
/**
 * Database Configuration for Railway Deployment
 * Automatically detects Railway environment variables
 */

// Global Error Reporting: log everything, never display to clients
error_reporting(E_ALL);
ini_set('display_errors', '0');
ini_set('display_startup_errors', '0');
ini_set('log_errors', '1');

// Baseline security headers (no strict CSP: the app relies on inline scripts)
if (!headers_sent()) {
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: SAMEORIGIN');
    header('Referrer-Policy: strict-origin-when-cross-origin');
}

// Set timezone to Jakarta (WIB/GMT+7)
date_default_timezone_set('Asia/Jakarta');

// Railway MySQL environment variables
if (getenv('MYSQLHOST')) {
    // Railway environment
    $db_host = getenv('MYSQLHOST');
    $db_port = getenv('MYSQLPORT') ?: '3306';
    $db_user = getenv('MYSQLUSER');
    $db_pass = getenv('MYSQLPASSWORD');
    $db_name = getenv('MYSQLDATABASE');
} elseif (getenv('RAILWAY_ENVIRONMENT')) {
    // Railway detected but env vars missing - use hardcoded (TEMPORARY)
    $db_host = 'mysql.railway.internal';
    $db_port = '3306';
    $db_user = 'root';
    $db_pass = 'FnQmNJprfeToXqeOjRSpZxngfpPfHdDb';
    $db_name = 'railway';
} elseif (getenv('DB_HOST')) {
    // Docker Environment
    $db_host = getenv('DB_HOST');
    $db_user = getenv('DB_USERNAME');
    $db_pass = getenv('DB_PASSWORD');
    $db_name = getenv('DB_NAME');
    $db_port = '3306'; // Default MySQL port
} else {
    // branch production (osee/develop)
    $db_host = 'localhost';
    $db_port = '3306';
    $db_user = 'oseecoid_ielts';
    $db_pass = 'Jc3?n@;8d]`i^%StKW';
    $db_name = 'oseecoid_ielts';

    // $db_host = 'localhost';
    // $db_port = '3306';
    // $db_user = 'root';
    // $db_pass = '';
    // $db_name = 'ielts';
}

// Create connection with explicit parameters
try {
    // Force TCP connection (not Unix socket)
    $conn = mysqli_init();
    if (!$conn) {
        error_log('Database error: mysqli_init failed');
        http_response_code(500);
        die("Database connection failed. Please try again later.");
    }

    // Set connection timeout
    $conn->options(MYSQLI_OPT_CONNECT_TIMEOUT, 10);

    // Connect with explicit port
    @$conn->real_connect($db_host, $db_user, $db_pass, $db_name, (int) $db_port);

    if ($conn->connect_error) {
        $env = getenv('MYSQLHOST') ? 'Railway' : 'Local';
        error_log("Database connection failed ($env): " . $conn->connect_error . " | Host: $db_host:$db_port");
        http_response_code(500);
        die("Database connection failed. Please try again later.");
    }

    // Validate database selection
    if (empty($db_name)) {
        // Try fallback to 'railway' (common default)
        if ($conn->select_db('railway')) {
            $db_name = 'railway';
        } else {
            error_log('Database error: no database selected and MYSQLDATABASE env var is empty');
            http_response_code(500);
            die("Database connection failed. Please try again later.");
        }
    }

    $conn->set_charset("utf8mb4");
} catch (Exception $e) {
    error_log('Database connection error: ' . $e->getMessage());
    http_response_code(500);
    die("Database connection failed. Please try again later.");
}

// Note: Website configuration functions (getWebsiteTitle, getWebsiteLogo, etc.) 
// are defined in settings.php to avoid redeclaration errors