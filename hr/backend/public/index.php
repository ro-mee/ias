<?php
/**
 * HRMS Backend - Entry Point
 * Enterprise Human Resource Management System
 */

// Set error reporting for development
error_reporting(E_ALL);
ini_set('display_errors', 1);

// Set headers for security and CORS
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('X-XSS-Protection: 1; mode=block');
header('Referrer-Policy: strict-origin-when-cross-origin');

// CORS headers
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization, X-Requested-With');

// Handle preflight requests
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

// Define constants
define('ROOT_PATH', dirname(__DIR__));
define('APP_PATH', ROOT_PATH . '/app');
define('CONFIG_PATH', ROOT_PATH . '/config');
define('PUBLIC_PATH', __DIR__);

// Autoloader
spl_autoload_register(function ($class) {
    // Convert namespace to file path
    $file = ROOT_PATH . '/' . str_replace('\\', '/', $class) . '.php';
    if (file_exists($file)) {
        require_once $file;
    }
});

// Load configuration
require_once CONFIG_PATH . '/app.php';
require_once CONFIG_PATH . '/database.php';
require_once CONFIG_PATH . '/security.php';

// Start session
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Initialize application
try {
    // Initialize database connection
    $database = new App\Helpers\Database();
    $db = $database->getConnection();
    
    // Initialize request handler
    $request = new App\Helpers\Request();
    $response = new App\Helpers\Response();
    
    // Initialize router
    $router = new App\Router($request, $response);
    
    // Load routes
    require_once APP_PATH . '/routes/api.php';
    
    // Dispatch request
    $router->dispatch();
    
} catch (Exception $e) {
    // Log error
    error_log("HRMS Error: " . $e->getMessage());
    
    // Send error response
    http_response_code(500);
    header('Content-Type: application/json');
    echo json_encode([
        'success' => false,
        'message' => 'Internal server error',
        'error' => (APP_DEBUG) ? $e->getMessage() : 'An error occurred'
    ]);
}
