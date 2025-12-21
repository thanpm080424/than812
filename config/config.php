<?php
/**
 * Configuration File - ENHANCED VERSION
 * MonkeyGym Management System
 * Updated: 09/12/2025 - Security fixes applied
 */

// ============================================================================
// DATABASE CONFIGURATION
// ============================================================================

define('DB_HOST', 'localhost');
define('DB_USER', 'root');
define('DB_PASS', '');
define('DB_NAME', 'gym_db');
define('DB_CHARSET', 'utf8mb4');

// ============================================================================
// SITE SETTINGS
// ============================================================================

define('SITE_URL', 'http://localhost/MonkeyGym_Full');
define('SITE_NAME', 'Monkey Gym');

// ============================================================================
// ENVIRONMENT CONFIGURATION
// ============================================================================

// IMPORTANT: Change to 'production' when deploying to live server
define('ENVIRONMENT', 'development');

// ============================================================================
// SESSION SECURITY SETTINGS
// ============================================================================

// Session security configurations
ini_set('session.cookie_httponly', 1);
ini_set('session.use_strict_mode', 1);
ini_set('session.gc_maxlifetime', 3600); // 1 hour
ini_set('session.cookie_lifetime', 3600);

// Enable secure cookies if using HTTPS
if (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on') {
    ini_set('session.cookie_secure', 1);
}

// Set session cookie parameters
session_set_cookie_params([
    'lifetime' => 3600,
    'path' => '/',
    'domain' => '',
    'secure' => isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on',
    'httponly' => true,
    'samesite' => 'Strict'
]);

// ============================================================================
// ERROR REPORTING
// ============================================================================

if (ENVIRONMENT === 'production') {
    // Production: Hide errors, log to file
    error_reporting(0);
    ini_set('display_errors', 0);
    ini_set('log_errors', 1);
    ini_set('error_log', __DIR__ . '/logs/php_errors.log');
} else {
    // Development: Show all errors
    error_reporting(E_ALL);
    ini_set('display_errors', 1);
}

// ============================================================================
// TIMEZONE
// ============================================================================

date_default_timezone_set('Asia/Ho_Chi_Minh');

// ============================================================================
// UPLOAD SETTINGS
// ============================================================================

define('UPLOAD_PATH', __DIR__ . '/public/uploads/');
define('QR_PATH', UPLOAD_PATH . 'qr/');
define('MAX_FILE_SIZE', 5 * 1024 * 1024); // 5MB

// ============================================================================
// SECURITY CONSTANTS
// ============================================================================

define('USERNAME_MAX_LENGTH', 15);
define('USERNAME_GENERATION_MAX_ATTEMPTS', 10);
define('PASSWORD_MIN_LENGTH', 8);
define('PASSWORD_MAX_LENGTH', 50);

// Rate limiting defaults
define('RATE_LIMIT_DEFAULT', 10);
define('RATE_LIMIT_WINDOW', 300); // 5 minutes

// ============================================================================
// PAGINATION
// ============================================================================

define('PAGE_SIZE_MEMBERS', 12);
define('PAGE_SIZE_PACKAGES', 10);
define('PAGE_SIZE_PAYMENTS', 20);

// ============================================================================
// CREATE REQUIRED DIRECTORIES
// ============================================================================

$directories = [
    __DIR__ . '/logs',
    __DIR__ . '/public/uploads',
    QR_PATH
];

foreach ($directories as $dir) {
    if (!file_exists($dir)) {
        mkdir($dir, 0755, true);
    }
}

// ============================================================================
// CUSTOM ERROR HANDLER (Optional - for production)
// ============================================================================

if (ENVIRONMENT === 'production') {
    set_error_handler(function($errno, $errstr, $errfile, $errline) {
        $message = "Error [$errno]: $errstr in $errfile on line $errline";
        error_log($message);
        
        // Don't show detailed error to user
        if ($errno === E_ERROR || $errno === E_USER_ERROR) {
            die("Đã xảy ra lỗi hệ thống. Vui lòng liên hệ quản trị viên.");
        }
        
        return true;
    });
    
    set_exception_handler(function($exception) {
        error_log("Uncaught exception: " . $exception->getMessage());
        die("Đã xảy ra lỗi hệ thống. Vui lòng liên hệ quản trị viên.");
    });
}

// ============================================================================
// AUTO-CLEANUP OLD SESSIONS (Optional)
// ============================================================================

// Clean up old rate limit data every 100 requests
if (random_int(1, 100) === 1) {
    session_start();
    if (isset($_SESSION['rate_limit'])) {
        $now = time();
        foreach ($_SESSION['rate_limit'] as $key => $data) {
            if ($now - $data['start_time'] > RATE_LIMIT_WINDOW) {
                unset($_SESSION['rate_limit'][$key]);
            }
        }
    }
}

?>
