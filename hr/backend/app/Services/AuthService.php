<?php

namespace App\Services;

use App\Helpers\Database;
use App\Helpers\Request;
use App\Helpers\Response;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use Exception;

class AuthService
{
    private $db;
    private $request;
    private $response;
    
    public function __construct()
    {
        $this->db = Database::getInstance();
        $this->request = new Request();
        $this->response = new Response();
    }
    
    /**
     * User login
     */
    public function login($email, $password, $rememberMe = false)
    {
        try {
            // Validate input
            if (empty($email) || empty($password)) {
                return ['success' => false, 'message' => 'Email and password are required'];
            }
            
            // Get user by email
            $user = $this->getUserByEmail($email);
            
            if (!$user) {
                $this->recordFailedLogin($email);
                return ['success' => false, 'message' => 'Invalid credentials'];
            }
            
            // Check if account is locked
            if ($user['locked_until'] && strtotime($user['locked_until']) > time()) {
                return ['success' => false, 'message' => 'Account is temporarily locked'];
            }
            
            // Check if user is active
            if (!$user['is_active']) {
                return ['success' => false, 'message' => 'Account is inactive'];
            }
            
            // Verify password
            if (!password_verify($password, $user['password_hash'])) {
                $this->recordFailedLogin($email, $user['id']);
                return ['success' => false, 'message' => 'Invalid credentials'];
            }
            
            // Check if password needs rehash
            if (password_needs_rehash($user['password_hash'], PASSWORD_ARGON2ID)) {
                $this->updatePasswordHash($user['id'], $password);
            }
            
            // Reset failed login attempts
            $this->resetFailedAttempts($user['id']);
            
            // Update last login
            $this->updateLastLogin($user['id']);
            
            // Generate tokens
            $accessToken = $this->generateAccessToken($user);
            $refreshToken = $this->generateRefreshToken($user['id'], $rememberMe);
            
            // Get employee data
            $employee = $this->getEmployeeByUserId($user['id']);
            
            return [
                'success' => true,
                'message' => 'Login successful',
                'data' => [
                    'access_token' => $accessToken,
                    'refresh_token' => $refreshToken,
                    'token_type' => 'Bearer',
                    'expires_in' => JWT_EXPIRE_TIME,
                    'user' => [
                        'id' => $user['id'],
                        'email' => $user['email'],
                        'role' => $user['role'],
                        'two_factor_enabled' => $user['two_factor_enabled'],
                        'employee' => $employee
                    ]
                ]
            ];
            
        } catch (Exception $e) {
            error_log("Login error: " . $e->getMessage());
            return ['success' => false, 'message' => 'Login failed'];
        }
    }
    
    /**
     * User registration
     */
    public function register($userData)
    {
        try {
            // Validate required fields
            $required = ['first_name', 'last_name', 'email', 'password'];
            foreach ($required as $field) {
                if (empty($userData[$field])) {
                    return ['success' => false, 'message' => ucfirst($field) . ' is required'];
                }
            }
            
            // Validate email format
            if (!filter_var($userData['email'], FILTER_VALIDATE_EMAIL)) {
                return ['success' => false, 'message' => 'Invalid email format'];
            }
            
            // Check if email already exists
            if ($this->getUserByEmail($userData['email'])) {
                return ['success' => false, 'message' => 'Email already exists'];
            }
            
            // Validate password strength
            $passwordValidation = $this->validatePassword($userData['password']);
            if (!$passwordValidation['valid']) {
                return ['success' => false, 'message' => $passwordValidation['message']];
            }
            
            // Hash password
            $passwordHash = password_hash($userData['password'], PASSWORD_ARGON2ID);
            
            // Start transaction
            $this->db->beginTransaction();
            
            try {
                // Create user
                $sql = "INSERT INTO users (email, password_hash, role, is_active, email_verified) 
                        VALUES (:email, :password_hash, :role, :is_active, :email_verified)";
                
                $this->db->query($sql, [
                    'email' => $userData['email'],
                    'password_hash' => $passwordHash,
                    'role' => $userData['role'] ?? 'employee',
                    'is_active' => 1,
                    'email_verified' => 0
                ]);
                
                $userId = $this->db->lastInsertId();
                
                // Create employee record
                $sql = "INSERT INTO employees (company_id, department_id, position_id, employee_number, 
                        first_name, last_name, email, hire_date, employment_status) 
                        VALUES (:company_id, :department_id, :position_id, :employee_number, 
                        :first_name, :last_name, :email, :hire_date, :employment_status)";
                
                $this->db->query($sql, [
                    'company_id' => 1, // Default company
                    'department_id' => $userData['department_id'] ?? 1,
                    'position_id' => $userData['position_id'] ?? 1,
                    'employee_number' => $this->generateEmployeeNumber(),
                    'first_name' => $userData['first_name'],
                    'last_name' => $userData['last_name'],
                    'email' => $userData['email'],
                    'hire_date' => date('Y-m-d'),
                    'employment_status' => 'active'
                ]);
                
                $employeeId = $this->db->lastInsertId();
                
                // Update user with employee_id
                $sql = "UPDATE users SET employee_id = :employee_id WHERE id = :user_id";
                $this->db->query($sql, [
                    'employee_id' => $employeeId,
                    'user_id' => $userId
                ]);
                
                // Create default leave balances
                $this->createDefaultLeaveBalances($employeeId);
                
                $this->db->commit();
                
                // Send verification email
                $this->sendVerificationEmail($userData['email'], $userId);
                
                return [
                    'success' => true,
                    'message' => 'Registration successful. Please check your email for verification.',
                    'data' => [
                        'user_id' => $userId,
                        'employee_id' => $employeeId
                    ]
                ];
                
            } catch (Exception $e) {
                $this->db->rollback();
                throw $e;
            }
            
        } catch (Exception $e) {
            error_log("Registration error: " . $e->getMessage());
            return ['success' => false, 'message' => 'Registration failed'];
        }
    }
    
    /**
     * Refresh access token
     */
    public function refreshToken($refreshToken)
    {
        try {
            // Get session from refresh token
            $session = $this->getSessionByRefreshToken($refreshToken);
            
            if (!$session || strtotime($session['expires_at']) < time()) {
                return ['success' => false, 'message' => 'Invalid or expired refresh token'];
            }
            
            // Get user
            $user = $this->getUserById($session['user_id']);
            
            if (!$user || !$user['is_active']) {
                return ['success' => false, 'message' => 'User not found or inactive'];
            }
            
            // Generate new access token
            $accessToken = $this->generateAccessToken($user);
            
            // Update session
            $this->updateSessionLastUsed($session['id']);
            
            return [
                'success' => true,
                'message' => 'Token refreshed successfully',
                'data' => [
                    'access_token' => $accessToken,
                    'token_type' => 'Bearer',
                    'expires_in' => JWT_EXPIRE_TIME
                ]
            ];
            
        } catch (Exception $e) {
            error_log("Token refresh error: " . $e->getMessage());
            return ['success' => false, 'message' => 'Token refresh failed'];
        }
    }
    
    /**
     * Logout user
     */
    public function logout($refreshToken = null)
    {
        try {
            // Delete session if refresh token provided
            if ($refreshToken) {
                $sql = "DELETE FROM user_sessions WHERE refresh_token = :refresh_token";
                $this->db->query($sql, ['refresh_token' => $refreshToken]);
            }
            
            return ['success' => true, 'message' => 'Logout successful'];
            
        } catch (Exception $e) {
            error_log("Logout error: " . $e->getMessage());
            return ['success' => false, 'message' => 'Logout failed'];
        }
    }
    
    /**
     * Verify JWT token
     */
    public function verifyToken($token)
    {
        try {
            $payload = JWT::decode($token, new Key(JWT_SECRET_KEY, JWT_ALGORITHM));
            return (array) $payload;
        } catch (Exception $e) {
            return false;
        }
    }
    
    /**
     * Generate access token
     */
    private function generateAccessToken($user)
    {
        $payload = [
            'iss' => APP_NAME,
            'sub' => $user['id'],
            'email' => $user['email'],
            'role' => $user['role'],
            'iat' => time(),
            'exp' => time() + JWT_EXPIRE_TIME,
            'type' => 'access'
        ];
        
        return JWT::encode($payload, JWT_SECRET_KEY, JWT_ALGORITHM);
    }
    
    /**
     * Generate refresh token
     */
    private function generateRefreshToken($userId, $rememberMe = false)
    {
        $expiry = $rememberMe ? JWT_REFRESH_EXPIRE_TIME * 4 : JWT_REFRESH_EXPIRE_TIME;
        $expiresAt = date('Y-m-d H:i:s', time() + $expiry);
        
        $refreshToken = bin2hex(random_bytes(32));
        
        // Store session
        $sql = "INSERT INTO user_sessions (user_id, refresh_token, expires_at, device_info, ip_address) 
                VALUES (:user_id, :refresh_token, :expires_at, :device_info, :ip_address)";
        
        $this->db->query($sql, [
            'user_id' => $userId,
            'refresh_token' => $refreshToken,
            'expires_at' => $expiresAt,
            'device_info' => json_encode([
                'user_agent' => $this->request->getUserAgent(),
                'platform' => php_uname('s') . ' ' . php_uname('r')
            ]),
            'ip_address' => $this->request->getClientIp()
        ]);
        
        return $refreshToken;
    }
    
    /**
     * Get user by email
     */
    private function getUserByEmail($email)
    {
        $sql = "SELECT * FROM users WHERE email = :email AND deleted_at IS NULL";
        $this->db->query($sql, ['email' => $email]);
        return $this->db->fetch();
    }
    
    /**
     * Get user by ID
     */
    private function getUserById($userId)
    {
        $sql = "SELECT * FROM users WHERE id = :user_id AND deleted_at IS NULL";
        $this->db->query($sql, ['user_id' => $userId]);
        return $this->db->fetch();
    }
    
    /**
     * Get employee by user ID
     */
    private function getEmployeeByUserId($userId)
    {
        $sql = "SELECT e.*, d.name as department_name, p.title as position_title 
                FROM employees e 
                LEFT JOIN departments d ON e.department_id = d.id 
                LEFT JOIN positions p ON e.position_id = p.id 
                WHERE e.id = (SELECT employee_id FROM users WHERE id = :user_id)";
        
        $this->db->query($sql, ['user_id' => $userId]);
        return $this->db->fetch();
    }
    
    /**
     * Get session by refresh token
     */
    private function getSessionByRefreshToken($refreshToken)
    {
        $sql = "SELECT * FROM user_sessions WHERE refresh_token = :refresh_token";
        $this->db->query($sql, ['refresh_token' => $refreshToken]);
        return $this->db->fetch();
    }
    
    /**
     * Update session last used
     */
    private function updateSessionLastUsed($sessionId)
    {
        $sql = "UPDATE user_sessions SET last_used_at = NOW() WHERE id = :session_id";
        $this->db->query($sql, ['session_id' => $sessionId]);
    }
    
    /**
     * Record failed login attempt
     */
    private function recordFailedLogin($email, $userId = null)
    {
        if ($userId) {
            // Update user failed attempts
            $sql = "UPDATE users SET failed_login_attempts = failed_login_attempts + 1 
                    WHERE id = :user_id";
            $this->db->query($sql, ['user_id' => $userId]);
            
            // Check if account should be locked
            $sql = "SELECT failed_login_attempts FROM users WHERE id = :user_id";
            $this->db->query($sql, ['user_id' => $userId]);
            $result = $this->db->fetch();
            
            if ($result && $result['failed_login_attempts'] >= MAX_LOGIN_ATTEMPTS) {
                $lockedUntil = date('Y-m-d H:i:s', time() + ACCOUNT_LOCKOUT_DURATION);
                $sql = "UPDATE users SET locked_until = :locked_until WHERE id = :user_id";
                $this->db->query($sql, [
                    'locked_until' => $lockedUntil,
                    'user_id' => $userId
                ]);
            }
        }
        
        // Log failed attempt
        error_log("Failed login attempt for email: " . $email);
    }
    
    /**
     * Reset failed attempts
     */
    private function resetFailedAttempts($userId)
    {
        $sql = "UPDATE users SET failed_login_attempts = 0, locked_until = NULL WHERE id = :user_id";
        $this->db->query($sql, ['user_id' => $userId]);
    }
    
    /**
     * Update last login
     */
    private function updateLastLogin($userId)
    {
        $sql = "UPDATE users SET last_login_at = NOW() WHERE id = :user_id";
        $this->db->query($sql, ['user_id' => $userId]);
    }
    
    /**
     * Update password hash
     */
    private function updatePasswordHash($userId, $password)
    {
        $passwordHash = password_hash($password, PASSWORD_ARGON2ID);
        $sql = "UPDATE users SET password_hash = :password_hash, password_changed_at = NOW() 
                WHERE id = :user_id";
        $this->db->query($sql, [
            'password_hash' => $passwordHash,
            'user_id' => $userId
        ]);
    }
    
    /**
     * Generate employee number
     */
    private function generateEmployeeNumber()
    {
        $prefix = 'EMP';
        $year = date('Y');
        $sequence = 1;
        
        // Get last employee number
        $sql = "SELECT employee_number FROM employees 
                WHERE employee_number LIKE :prefix 
                ORDER BY employee_number DESC LIMIT 1";
        
        $this->db->query($sql, ['prefix' => $prefix . $year . '%']);
        $result = $this->db->fetch();
        
        if ($result) {
            $lastNumber = $result['employee_number'];
            $sequence = (int) substr($lastNumber, -4) + 1;
        }
        
        return $prefix . $year . str_pad($sequence, 4, '0', STR_PAD_LEFT);
    }
    
    /**
     * Create default leave balances
     */
    private function createDefaultLeaveBalances($employeeId)
    {
        $sql = "SELECT id, days_per_year FROM leave_types WHERE company_id = 1 AND is_active = 1";
        $this->db->query($sql);
        $leaveTypes = $this->db->fetchAll();
        
        foreach ($leaveTypes as $leaveType) {
            $sql = "INSERT INTO leave_balances (employee_id, leave_type_id, year, total_days) 
                    VALUES (:employee_id, :leave_type_id, :year, :total_days)";
            
            $this->db->query($sql, [
                'employee_id' => $employeeId,
                'leave_type_id' => $leaveType['id'],
                'year' => date('Y'),
                'total_days' => $leaveType['days_per_year']
            ]);
        }
    }
    
    /**
     * Send verification email
     */
    private function sendVerificationEmail($email, $userId)
    {
        // Generate verification token
        $token = bin2hex(random_bytes(32));
        
        // Store token (you might want to create a separate table for this)
        $sql = "UPDATE users SET email_verification_token = :token WHERE id = :user_id";
        $this->db->query($sql, [
            'token' => $token,
            'user_id' => $userId
        ]);
        
        // Send email (implement email service)
        // This is a placeholder - implement actual email sending
        $verificationUrl = "https://yourdomain.com/verify-email?token=" . $token;
        
        error_log("Verification email sent to: " . $email . " with URL: " . $verificationUrl);
    }
    
    /**
     * Validate password strength
     */
    private function validatePassword($password)
    {
        if (strlen($password) < PASSWORD_MIN_LENGTH) {
            return ['valid' => false, 'message' => 'Password must be at least ' . PASSWORD_MIN_LENGTH . ' characters'];
        }
        
        if (PASSWORD_REQUIRE_UPPERCASE && !preg_match('/[A-Z]/', $password)) {
            return ['valid' => false, 'message' => 'Password must contain at least one uppercase letter'];
        }
        
        if (PASSWORD_REQUIRE_LOWERCASE && !preg_match('/[a-z]/', $password)) {
            return ['valid' => false, 'message' => 'Password must contain at least one lowercase letter'];
        }
        
        if (PASSWORD_REQUIRE_NUMBERS && !preg_match('/[0-9]/', $password)) {
            return ['valid' => false, 'message' => 'Password must contain at least one number'];
        }
        
        if (PASSWORD_REQUIRE_SYMBOLS && !preg_match('/[!@#$%^&*(),.?":{}|<>]/', $password)) {
            return ['valid' => false, 'message' => 'Password must contain at least one special character'];
        }
        
        return ['valid' => true];
    }
}
