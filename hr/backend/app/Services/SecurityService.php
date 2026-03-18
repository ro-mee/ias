<?php

namespace App\Services;

use App\Helpers\Database;
use App\Helpers\Logger;
use Exception;

class SecurityService
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /**
     * Encrypt sensitive data
     */
    public function encrypt(string $data, string $key = null): string
    {
        $key = $key ?? $this->getEncryptionKey();
        $iv = openssl_random_pseudo_bytes(openssl_cipher_iv_length('aes-256-cbc'));
        $encrypted = openssl_encrypt($data, 'aes-256-cbc', $key, 0, $iv);
        
        return base64_encode($iv . $encrypted);
    }

    /**
     * Decrypt sensitive data
     */
    public function decrypt(string $encryptedData, string $key = null): string
    {
        $key = $key ?? $this->getEncryptionKey();
        $data = base64_decode($encryptedData);
        $ivLength = openssl_cipher_iv_length('aes-256-cbc');
        $iv = substr($data, 0, $ivLength);
        $encrypted = substr($data, $ivLength);
        
        return openssl_decrypt($encrypted, 'aes-256-cbc', $key, 0, $iv);
    }

    /**
     * Hash password securely
     */
    public function hashPassword(string $password): string
    {
        return password_hash($password, PASSWORD_ARGON2ID, [
            'memory_cost' => 65536,
            'time_cost' => 4,
            'threads' => 3
        ]);
    }

    /**
     * Verify password
     */
    public function verifyPassword(string $password, string $hash): bool
    {
        return password_verify($password, $hash);
    }

    /**
     * Generate secure random token
     */
    public function generateToken(int $length = 32): string
    {
        return bin2hex(random_bytes($length));
    }

    /**
     * Generate CSRF token
     */
    public function generateCSRFToken(): string
    {
        $token = $this->generateToken(32);
        $_SESSION['csrf_token'] = $token;
        $_SESSION['csrf_token_expiry'] = time() + 3600; // 1 hour expiry
        
        return $token;
    }

    /**
     * Validate CSRF token
     */
    public function validateCSRFToken(string $token): bool
    {
        if (!isset($_SESSION['csrf_token']) || !isset($_SESSION['csrf_token_expiry'])) {
            return false;
        }

        if (time() > $_SESSION['csrf_token_expiry']) {
            unset($_SESSION['csrf_token']);
            unset($_SESSION['csrf_token_expiry']);
            return false;
        }

        return hash_equals($_SESSION['csrf_token'], $token);
    }

    /**
     * Sanitize input data
     */
    public function sanitizeInput($data)
    {
        if (is_array($data)) {
            return array_map([$this, 'sanitizeInput'], $data);
        } else {
            return htmlspecialchars(strip_tags(trim($data)), ENT_QUOTES, 'UTF-8');
        }
    }

    /**
     * Validate email format
     */
    public function validateEmail(string $email): bool
    {
        return filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
    }

    /**
     * Validate password strength
     */
    public function validatePasswordStrength(string $password): array
    {
        $errors = [];
        
        if (strlen($password) < 8) {
            $errors[] = 'Password must be at least 8 characters long';
        }
        
        if (!preg_match('/[A-Z]/', $password)) {
            $errors[] = 'Password must contain at least one uppercase letter';
        }
        
        if (!preg_match('/[a-z]/', $password)) {
            $errors[] = 'Password must contain at least one lowercase letter';
        }
        
        if (!preg_match('/[0-9]/', $password)) {
            $errors[] = 'Password must contain at least one number';
        }
        
        if (!preg_match('/[!@#$%^&*(),.?":{}|<>]/', $password)) {
            $errors[] = 'Password must contain at least one special character';
        }
        
        return [
            'valid' => empty($errors),
            'errors' => $errors,
            'strength' => $this->calculatePasswordStrength($password)
        ];
    }

    /**
     * Check for SQL injection patterns
     */
    public function detectSQLInjection(string $input): bool
    {
        $patterns = [
            '/(\b(SELECT|INSERT|UPDATE|DELETE|DROP|CREATE|ALTER|EXEC|UNION|SCRIPT)\b)/i',
            '/(--|\/\*|\*\/|;|\'|")/',
            '/(\bOR\b.*=.*\bOR\b)/i',
            '/(\bAND\b.*=.*\bAND\b)/i'
        ];

        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $input)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Check for XSS patterns
     */
    public function detectXSS(string $input): bool
    {
        $patterns = [
            '/<script\b[^<]*(?:(?!<\/script>)<[^<]*)*<\/script>/mi',
            '/<iframe\b[^<]*(?:(?!<\/iframe>)<[^<]*)*<\/iframe>/mi',
            '/<object\b[^<]*(?:(?!<\/object>)<[^<]*)*<\/object>/mi',
            '/<embed\b[^<]*(?:(?!<\/embed>)<[^<]*)*<\/embed>/mi',
            '/javascript:/i',
            '/on\w+\s*=/i'
        ];

        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $input)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Log security event
     */
    public function logSecurityEvent(string $event, array $context = []): void
    {
        $sql = "
            INSERT INTO security_logs (
                event_type, user_id, ip_address, user_agent,
                session_id, context, created_at
            ) VALUES (?, ?, ?, ?, ?, ?, NOW())
        ";

        $this->db->query($sql, [
            $event,
            $_SESSION['user_id'] ?? null,
            $_SERVER['REMOTE_ADDR'] ?? '',
            $_SERVER['HTTP_USER_AGENT'] ?? '',
            session_id(),
            json_encode($context)
        ]);

        Logger::warning("Security event: {$event}", $context);
    }

    /**
     * Check rate limiting
     */
    public function checkRateLimit(string $identifier, int $maxAttempts = 5, int $windowMinutes = 15): bool
    {
        $sql = "
            SELECT COUNT(*) as attempts
            FROM rate_limits
            WHERE identifier = ?
            AND created_at > DATE_SUB(NOW(), INTERVAL ? MINUTE)
        ";

        $result = $this->db->query($sql, [$identifier, $windowMinutes]);
        $attempts = $result ? $result[0]['attempts'] : 0;

        return $attempts < $maxAttempts;
    }

    /**
     * Record rate limit attempt
     */
    public function recordRateLimit(string $identifier): void
    {
        $sql = "
            INSERT INTO rate_limits (identifier, created_at)
            VALUES (?, NOW())
        ";

        $this->db->query($sql, [$identifier]);
    }

    /**
     * Clean expired rate limits
     */
    public function cleanExpiredRateLimits(): int
    {
        $sql = "
            DELETE FROM rate_limits
            WHERE created_at < DATE_SUB(NOW(), INTERVAL 1 HOUR)
        ";

        return $this->db->query($sql);
    }

    /**
     * Validate file upload security
     */
    public function validateFileUpload(array $file): array
    {
        $errors = [];
        
        // Check file size (max 10MB)
        $maxSize = 10 * 1024 * 1024;
        if ($file['size'] > $maxSize) {
            $errors[] = 'File size exceeds maximum allowed size (10MB)';
        }

        // Check file extension
        $allowedExtensions = ['pdf', 'doc', 'docx', 'xls', 'xlsx', 'jpg', 'jpeg', 'png', 'gif', 'txt'];
        $extension = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
        
        if (!in_array($extension, $allowedExtensions)) {
            $errors[] = 'File type not allowed';
        }

        // Check MIME type
        $allowedMimeTypes = [
            'application/pdf',
            'application/msword',
            'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'application/vnd.ms-excel',
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'image/jpeg',
            'image/png',
            'image/gif',
            'text/plain'
        ];

        if (!in_array($file['type'], $allowedMimeTypes)) {
            $errors[] = 'MIME type not allowed';
        }

        // Scan for malicious content
        if ($this->scanFileForMalware($file['tmp_name'])) {
            $errors[] = 'File contains potentially malicious content';
        }

        return [
            'valid' => empty($errors),
            'errors' => $errors
        ];
    }

    /**
     * Create audit log entry
     */
    public function createAuditLog(string $action, string $entityType, int $entityId, array $oldData = [], array $newData = []): void
    {
        $sql = "
            INSERT INTO audit_logs (
                user_id, action, entity_type, entity_id,
                old_data, new_data, ip_address, user_agent, created_at
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW())
        ";

        $this->db->query($sql, [
            $_SESSION['user_id'] ?? null,
            $action,
            $entityType,
            $entityId,
            json_encode($oldData),
            json_encode($newData),
            $_SERVER['REMOTE_ADDR'] ?? '',
            $_SERVER['HTTP_USER_AGENT'] ?? ''
        ]);
    }

    /**
     * Get audit logs
     */
    public function getAuditLogs(array $filters = []): array
    {
        $whereConditions = [];
        $params = [];

        if (!empty($filters['user_id'])) {
            $whereConditions[] = "user_id = ?";
            $params[] = $filters['user_id'];
        }

        if (!empty($filters['entity_type'])) {
            $whereConditions[] = "entity_type = ?";
            $params[] = $filters['entity_type'];
        }

        if (!empty($filters['action'])) {
            $whereConditions[] = "action = ?";
            $params[] = $filters['action'];
        }

        if (!empty($filters['start_date'])) {
            $whereConditions[] = "created_at >= ?";
            $params[] = $filters['start_date'];
        }

        if (!empty($filters['end_date'])) {
            $whereConditions[] = "created_at <= ?";
            $params[] = $filters['end_date'];
        }

        $whereClause = !empty($whereConditions) ? 'WHERE ' . implode(' AND ', $whereConditions) : '';

        $sql = "
            SELECT 
                al.*,
                e.first_name as user_first_name,
                e.last_name as user_last_name
            FROM audit_logs al
            LEFT JOIN employees e ON al.user_id = e.id
            {$whereClause}
            ORDER BY al.created_at DESC
            LIMIT 100
        ";

        return $this->db->query($sql, $params);
    }

    /**
     * Get security statistics
     */
    public function getSecurityStatistics(): array
    {
        $sql = "
            SELECT 
                COUNT(*) as total_security_events,
                COUNT(CASE WHEN event_type = 'login_attempt' THEN 1 END) as login_attempts,
                COUNT(CASE WHEN event_type = 'failed_login' THEN 1 END) as failed_logins,
                COUNT(CASE WHEN event_type = 'password_change' THEN 1 END) as password_changes,
                COUNT(CASE WHEN event_type = 'suspicious_activity' THEN 1 END) as suspicious_activities,
                COUNT(CASE WHEN created_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR) THEN 1 END) as last_24_hours,
                COUNT(CASE WHEN created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY) THEN 1 END) as last_7_days,
                COUNT(CASE WHEN created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY) THEN 1 END) as last_30_days
            FROM security_logs
        ";

        $result = $this->db->query($sql);
        $stats = $result ? $result[0] : [];

        // Get audit log statistics
        $auditSql = "
            SELECT 
                COUNT(*) as total_audit_logs,
                COUNT(CASE WHEN action = 'create' THEN 1 END) as create_actions,
                COUNT(CASE WHEN action = 'update' THEN 1 END) as update_actions,
                COUNT(CASE WHEN action = 'delete' THEN 1 END) as delete_actions,
                COUNT(CASE WHEN created_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR) THEN 1 END) as audit_last_24_hours
            FROM audit_logs
        ";

        $auditResult = $this->db->query($auditSql);
        
        if ($auditResult) {
            $stats = array_merge($stats, $auditResult[0]);
        }

        return $stats;
    }

    /**
     * Backup sensitive data
     */
    public function backupSensitiveData(): string
    {
        $backupData = [];
        
        // Backup employees table (encrypt sensitive fields)
        $sql = "SELECT * FROM employees";
        $employees = $this->db->query($sql);
        
        foreach ($employees as $employee) {
            $sensitiveFields = ['email', 'phone', 'address', 'national_id', 'emergency_contact_phone'];
            foreach ($sensitiveFields as $field) {
                if (!empty($employee[$field])) {
                    $employee[$field] = $this->encrypt($employee[$field]);
                }
            }
            $backupData['employees'][] = $employee;
        }

        // Backup users table
        $sql = "SELECT * FROM users";
        $users = $this->db->query($sql);
        
        foreach ($users as $user) {
            $user['password_hash'] = $this->encrypt($user['password_hash']);
            $backupData['users'][] = $user;
        }

        $backupFile = 'backup_' . date('Y-m-d_H-i-s') . '.json';
        $backupPath = $_SERVER['DOCUMENT_ROOT'] . '/backups/' . $backupFile;
        
        if (!is_dir(dirname($backupPath))) {
            mkdir(dirname($backupPath), 0755, true);
        }

        file_put_contents($backupPath, json_encode($backupData, JSON_PRETTY_PRINT));
        
        $this->logSecurityEvent('data_backup', ['backup_file' => $backupFile]);
        
        return $backupPath;
    }

    // Private helper methods

    private function getEncryptionKey(): string
    {
        // In production, this should be stored securely (e.g., in environment variables or key management service)
        return $_ENV['ENCRYPTION_KEY'] ?? 'default-encryption-key-32-chars-long';
    }

    private function calculatePasswordStrength(string $password): string
    {
        $score = 0;
        
        // Length bonus
        if (strlen($password) >= 8) $score++;
        if (strlen($password) >= 12) $score++;
        
        // Character variety bonus
        if (preg_match('/[a-z]/', $password)) $score++;
        if (preg_match('/[A-Z]/', $password)) $score++;
        if (preg_match('/[0-9]/', $password)) $score++;
        if (preg_match('/[!@#$%^&*(),.?":{}|<>]/', $password)) $score++;
        
        if ($score <= 2) return 'weak';
        if ($score <= 4) return 'medium';
        return 'strong';
    }

    private function scanFileForMalware(string $filePath): bool
    {
        // Basic malware scanning - in production, integrate with antivirus software
        $content = file_get_contents($filePath);
        
        // Check for common malicious patterns
        $maliciousPatterns = [
            '/<\?php/i',
            '/<script/i',
            '/javascript:/i',
            '/eval\s*\(/i',
            '/exec\s*\(/i',
            '/system\s*\(/i'
        ];

        foreach ($maliciousPatterns as $pattern) {
            if (preg_match($pattern, $content)) {
                return true;
            }
        }

        return false;
    }
}
