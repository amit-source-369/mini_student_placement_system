<?php
/**
 * CampusHire — College Student Placement Management System
 * Global Configuration & Session Initialization
 */

// 1. Timezone & Locale
date_default_timezone_set('Asia/Kolkata');

// 2. Secure Session Initialization
if (session_status() === PHP_SESSION_NONE) {
    if (!headers_sent()) {
        ini_set('session.cookie_httponly', '1');
        ini_set('session.use_only_cookies', '1');
        ini_set('session.cookie_samesite', 'Lax');
        
        if (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') {
            ini_set('session.cookie_secure', '1');
        }
    }

    session_start();
}

// 3. Application Metadata
define('APP_NAME', 'CampusHire');
define('APP_TAGLINE', 'College Student Placement Management System');
define('APP_VERSION', '1.0.0');

// 4. Base URL Resolution
if (!defined('BASE_URL')) {
    if (isset($_SERVER['HTTP_HOST'])) {
        $protocol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https://' : 'http://';
        $host = $_SERVER['HTTP_HOST'];
        // Detect script path relative to document root
        $scriptDir = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME']));
        // Find /student-placement-system or subfolder
        if (strpos($scriptDir, '/student-placement-system') !== false) {
            $basePath = substr($scriptDir, 0, strpos($scriptDir, '/student-placement-system') + strlen('/student-placement-system'));
        } else {
            $basePath = '/student-placement-system';
        }
        define('BASE_URL', rtrim($protocol . $host . $basePath, '/'));
    } else {
        // CLI or Fallback
        define('BASE_URL', 'http://localhost/student-placement-system');
    }
}

// 5. Database Configuration
define('DB_HOST', '127.0.0.1');
define('DB_PORT', '3306');
define('DB_NAME', 'campushire_db');
define('DB_USER', 'root');
define('DB_PASS', '');
define('DB_CHARSET', 'utf8mb4');

// 6. Upload Paths & Constraints
define('ROOT_DIR', realpath(__DIR__ . '/..'));
define('UPLOAD_DIR', ROOT_DIR . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR);
define('RESUME_UPLOAD_DIR', UPLOAD_DIR . 'resumes' . DIRECTORY_SEPARATOR);
define('LOGO_UPLOAD_DIR', UPLOAD_DIR . 'logos' . DIRECTORY_SEPARATOR);
define('AVATAR_UPLOAD_DIR', UPLOAD_DIR . 'avatars' . DIRECTORY_SEPARATOR);

define('MAX_UPLOAD_SIZE_BYTES', 5 * 1024 * 1024); // 5 MB
define('ALLOWED_RESUME_MIME_TYPES', ['application/pdf']);
define('ALLOWED_IMAGE_MIME_TYPES', ['image/jpeg', 'image/png', 'image/webp']);

// 7. Ensure Upload Directories Exist with Secure Permissions
$uploadDirectories = [UPLOAD_DIR, RESUME_UPLOAD_DIR, LOGO_UPLOAD_DIR, AVATAR_UPLOAD_DIR];
foreach ($uploadDirectories as $dir) {
    if (!is_dir($dir)) {
        mkdir($dir, 0755, true);
    }
}
