<?php
/**
 * Database Configuration
 */

// Database settings
define('DB_HOST', 'localhost');
define('DB_NAME', 'hrms_db');
define('DB_USER', 'hrms_user');
define('DB_PASSWORD', 'hrms_password');
define('DB_CHARSET', 'utf8mb4');
define('DB_COLLATE', 'utf8mb4_unicode_ci');

// Database options
define('DB_OPTIONS', [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES => false,
    PDO::MYSQL_ATTR_INIT_COMMAND => "SET NAMES " . DB_CHARSET,
    PDO::MYSQL_ATTR_MULTI_STATEMENTS => false
]);

// Connection settings
define('DB_PERSISTENT', false);
define('DB_TIMEOUT', 30);

// Query settings
define('DB_QUERY_TIMEOUT', 30);
define('DB_MAX_CONNECTIONS', 100);

// Backup settings
define('DB_BACKUP_PATH', ROOT_PATH . '/backups');
define('DB_BACKUP_RETENTION_DAYS', 30);

// Encryption key for sensitive data
define('DB_ENCRYPTION_KEY', 'your-32-character-encryption-key-here');
