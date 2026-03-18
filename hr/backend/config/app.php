<?php
/**
 * Application Configuration
 */

// Application settings
define('APP_NAME', 'HRMS');
define('APP_VERSION', '1.0.0');
define('APP_DEBUG', true);
define('APP_ENV', 'development'); // development, staging, production

// Timezone
date_default_timezone_set('UTC');

// Security settings
define('JWT_SECRET_KEY', 'your-super-secret-jwt-key-change-in-production');
define('JWT_ALGORITHM', 'HS256');
define('JWT_EXPIRE_TIME', 3600); // 1 hour
define('JWT_REFRESH_EXPIRE_TIME', 604800); // 7 days

// Password settings
define('PASSWORD_MIN_LENGTH', 8);
define('PASSWORD_MAX_LENGTH', 128);
define('HASH_ALGORITHM', PASSWORD_ARGON2ID);

// Rate limiting
define('RATE_LIMIT_REQUESTS', 100); // requests per minute
define('RATE_LIMIT_WINDOW', 60); // seconds

// File upload settings
define('MAX_FILE_SIZE', 10485760); // 10MB
define('ALLOWED_FILE_TYPES', ['jpg', 'jpeg', 'png', 'gif', 'pdf', 'doc', 'docx', 'xls', 'xlsx']);
define('UPLOAD_PATH', ROOT_PATH . '/uploads');

// Email settings
define('EMAIL_FROM_NAME', APP_NAME);
define('EMAIL_FROM_ADDRESS', 'noreply@hrms.com');
define('SMTP_HOST', 'localhost');
define('SMTP_PORT', 587);
define('SMTP_USERNAME', '');
define('SMTP_PASSWORD', '');
define('SMTP_ENCRYPTION', 'tls');

// Pagination
define('DEFAULT_PAGE_SIZE', 20);
define('MAX_PAGE_SIZE', 100);

// Cache settings
define('CACHE_ENABLED', false);
define('CACHE_TTL', 3600); // 1 hour

// Session settings
ini_set('session.cookie_httponly', 1);
ini_set('session.cookie_secure', APP_ENV === 'production');
ini_set('session.cookie_samesite', 'Strict');
ini_set('session.use_strict_mode', 1);

// Error handling
if (APP_DEBUG) {
    error_reporting(E_ALL);
    ini_set('display_errors', 1);
} else {
    error_reporting(0);
    ini_set('display_errors', 0);
}

// Performance settings
ini_set('memory_limit', '256M');
ini_set('max_execution_time', 300);

// API settings
define('API_VERSION', 'v1');
define('API_PREFIX', '/api/' . API_VERSION);

// Role hierarchy for RBAC
define('ROLE_HIERARCHY', [
    'employee' => 1,
    'recruitment_officer' => 2,
    'hr_specialist' => 3,
    'finance_manager' => 4,
    'department_manager' => 5,
    'hr_director' => 6,
    'super_admin' => 7
]);

// Module permissions
define('MODULE_PERMISSIONS', [
    'employees' => ['read', 'create', 'update', 'delete'],
    'attendance' => ['read', 'create', 'update', 'approve'],
    'leaves' => ['read', 'create', 'update', 'approve', 'reject'],
    'payroll' => ['read', 'create', 'update', 'approve', 'process'],
    'recruitment' => ['read', 'create', 'update', 'delete'],
    'performance' => ['read', 'create', 'update', 'review'],
    'training' => ['read', 'create', 'update', 'enroll'],
    'documents' => ['read', 'create', 'update', 'delete', 'share'],
    'reports' => ['read', 'create', 'export'],
    'admin' => ['read', 'create', 'update', 'delete', 'configure']
]);

// Permission matrix by role
define('ROLE_PERMISSIONS', [
    'employee' => [
        'employees' => ['read:self'],
        'attendance' => ['read:self', 'create:self'],
        'leaves' => ['read:self', 'create:self'],
        'payroll' => ['read:self'],
        'performance' => ['read:self'],
        'training' => ['read', 'enroll:self'],
        'documents' => ['read:self', 'create:self']
    ],
    'recruitment_officer' => [
        'recruitment' => ['read', 'create', 'update', 'delete'],
        'employees' => ['read'],
        'documents' => ['read', 'create', 'update']
    ],
    'hr_specialist' => [
        'employees' => ['read', 'create', 'update'],
        'attendance' => ['read', 'create', 'update'],
        'leaves' => ['read', 'create', 'update'],
        'documents' => ['read', 'create', 'update', 'delete'],
        'reports' => ['read', 'create']
    ],
    'finance_manager' => [
        'payroll' => ['read', 'create', 'update', 'approve', 'process'],
        'employees' => ['read'],
        'reports' => ['read', 'create', 'export']
    ],
    'department_manager' => [
        'employees' => ['read:department', 'update:department'],
        'attendance' => ['read:department', 'approve:department'],
        'leaves' => ['read:department', 'approve:department'],
        'performance' => ['read:department', 'review:department'],
        'reports' => ['read:department']
    ],
    'hr_director' => [
        'employees' => ['read', 'create', 'update', 'delete'],
        'attendance' => ['read', 'approve'],
        'leaves' => ['read', 'approve', 'reject'],
        'payroll' => ['read', 'approve'],
        'performance' => ['read', 'review'],
        'recruitment' => ['read', 'approve'],
        'training' => ['read', 'create', 'update'],
        'documents' => ['read', 'create', 'update', 'delete'],
        'reports' => ['read', 'create', 'export'],
        'admin' => ['read']
    ],
    'super_admin' => [
        'employees' => ['read', 'create', 'update', 'delete'],
        'attendance' => ['read', 'create', 'update', 'approve', 'delete'],
        'leaves' => ['read', 'create', 'update', 'approve', 'reject', 'delete'],
        'payroll' => ['read', 'create', 'update', 'approve', 'process', 'delete'],
        'recruitment' => ['read', 'create', 'update', 'delete'],
        'performance' => ['read', 'create', 'update', 'review', 'delete'],
        'training' => ['read', 'create', 'update', 'enroll', 'delete'],
        'documents' => ['read', 'create', 'update', 'delete', 'share'],
        'reports' => ['read', 'create', 'export', 'delete'],
        'admin' => ['read', 'create', 'update', 'delete', 'configure']
    ]
]);
