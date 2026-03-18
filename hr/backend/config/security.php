<?php
/**
 * Security Configuration
 */

// Encryption settings
define('ENCRYPTION_METHOD', 'AES-256-CBC');
define('ENCRYPTION_KEY', 'your-32-character-encryption-key-here'); // Must be 32 chars for AES-256

// CSRF settings
define('CSRF_TOKEN_NAME', 'csrf_token');
define('CSRF_TOKEN_EXPIRE', 3600); // 1 hour

// Input validation
define('MAX_INPUT_VARS', 3000);
define('MAX_POST_SIZE', '25M');

// Session security
define('SESSION_NAME', 'HRMS_SESSION');
define('SESSION_LIFETIME', 7200); // 2 hours
define('SESSION_REGENERATE_ID', true);

// Password policies
define('PASSWORD_REQUIRE_UPPERCASE', true);
define('PASSWORD_REQUIRE_LOWERCASE', true);
define('PASSWORD_REQUIRE_NUMBERS', true);
define('PASSWORD_REQUIRE_SYMBOLS', true);
define('PASSWORD_HISTORY_COUNT', 5); // Remember last 5 passwords
define('PASSWORD_EXPIRY_DAYS', 90); // Force password change every 90 days

// Account lockout settings
define('MAX_LOGIN_ATTEMPTS', 5);
define('ACCOUNT_LOCKOUT_DURATION', 1800); // 30 minutes

// Two-factor authentication
define('TFA_ISSUER', APP_NAME);
define('TFA_DIGITS', 6);
define('TFA_WINDOW', 1); // Allow 1 time step window for clock drift

// API security
define('API_RATE_LIMIT', true);
define('API_RATE_LIMIT_REQUESTS', 100);
define('API_RATE_LIMIT_WINDOW', 60); // seconds
define('API_KEY_LENGTH', 32);

// File upload security
define('SCAN_UPLOADS', true);
define('QUARANTINE_PATH', ROOT_PATH . '/quarantine');

// SSL/TLS settings
define('FORCE_HTTPS', APP_ENV === 'production');
define('HSTS_MAX_AGE', 31536000); // 1 year
define('HSTS_INCLUDE_SUBDOMAINS', true);
define('HSTS_PRELOAD', false);

// Content Security Policy
define('CSP_ENABLED', true);
define('CSP_DIRECTIVES', [
    "default-src 'self'",
    "script-src 'self' 'unsafe-inline' 'unsafe-eval'",
    "style-src 'self' 'unsafe-inline'",
    "img-src 'self' data: https:",
    "font-src 'self'",
    "connect-src 'self'",
    "frame-ancestors 'none'",
    "base-uri 'self'",
    "form-action 'self'"
]);

// Audit logging
define('AUDIT_LOG_ENABLED', true);
define('AUDIT_LOG_RETENTION_DAYS', 365);
define('AUDIT_LOG_SENSITIVE_DATA', false); // Don't log sensitive data

// Data masking
define('MASK_SENSITIVE_DATA', true);
define('SENSITIVE_FIELDS', [
    'password',
    'social_security_number',
    'bank_account_number',
    'credit_card_number',
    'salary',
    'national_id',
    'passport_number'
]);

// IP Whitelist/Blacklist
define('IP_WHITELIST_ENABLED', false);
define('IP_WHITELIST', []);
define('IP_BLACKLIST_ENABLED', false);
define('IP_BLACKLIST', []);

// Bot detection
define('BOT_DETECTION_ENABLED', true);
define('BOT_USER_AGENTS', [
    'bot',
    'crawler',
    'spider',
    'scraper'
]);

// Rate limiting by endpoint
define('ENDPOINT_RATE_LIMITS', [
    '/api/auth/login' => ['requests' => 5, 'window' => 300], // 5 requests per 5 minutes
    '/api/auth/register' => ['requests' => 3, 'window' => 300], // 3 requests per 5 minutes
    '/api/auth/forgot-password' => ['requests' => 3, 'window' => 900], // 3 requests per 15 minutes
    '/api/employees' => ['requests' => 50, 'window' => 60], // 50 requests per minute
    '/api/reports' => ['requests' => 20, 'window' => 60] // 20 requests per minute
]);

// Security headers
function setSecurityHeaders() {
    // Prevent clickjacking
    header('X-Frame-Options: DENY');
    
    // Prevent MIME type sniffing
    header('X-Content-Type-Options: nosniff');
    
    // Enable XSS protection
    header('X-XSS-Protection: 1; mode=block');
    
    // Referrer policy
    header('Referrer-Policy: strict-origin-when-cross-origin');
    
    // Content Security Policy
    if (CSP_ENABLED) {
        header('Content-Security-Policy: ' . implode('; ', CSP_DIRECTIVES));
    }
    
    // HSTS (only on HTTPS)
    if (FORCE_HTTPS && isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on') {
        $hsts = 'max-age=' . HSTS_MAX_AGE;
        if (HSTS_INCLUDE_SUBDOMAINS) {
            $hsts .= '; includeSubDomains';
        }
        if (HSTS_PRELOAD) {
            $hsts .= '; preload';
        }
        header('Strict-Transport-Security: ' . $hsts);
    }
    
    // Remove server signature
    header('Server: HRMS');
    
    // Force HTTPS in production
    if (FORCE_HTTPS && (!isset($_SERVER['HTTPS']) || $_SERVER['HTTPS'] !== 'on')) {
        $https_url = 'https://' . $_SERVER['HTTP_HOST'] . $_SERVER['REQUEST_URI'];
        header('Location: ' . $https_url);
        exit;
    }
}
