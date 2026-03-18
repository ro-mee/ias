<?php

namespace App\Controllers;

use App\Helpers\Request;
use App\Helpers\Response;
use App\Services\AuthService;
use App\Middleware\RateLimitMiddleware;

class AuthController
{
    private $authService;
    
    public function __construct()
    {
        $this->authService = new AuthService();
    }
    
    /**
     * User login
     */
    public function login(Request $request, Response $response, $params = [])
    {
        // Apply rate limiting
        $rateLimit = new RateLimitMiddleware();
        $rateLimit->handle($request, $response, function() use ($request, $response) {
            
            // Get input data
            $email = $request->getParam('email');
            $password = $request->getParam('password');
            $rememberMe = $request->getParam('remember_me', false);
            
            // Validate input
            $errors = $request->validate([
                'email' => 'required|email',
                'password' => 'required|min:6'
            ]);
            
            if (!empty($errors)) {
                $response->validationError($errors);
                return;
            }
            
            // Attempt login
            $result = $this->authService->login($email, $password, $rememberMe);
            
            if ($result['success']) {
                $response->success($result['data'], $result['message']);
            } else {
                $response->error($result['message'], 401);
            }
        }, 'login');
    }
    
    /**
     * User registration
     */
    public function register(Request $request, Response $response, $params = [])
    {
        // Apply rate limiting
        $rateLimit = new RateLimitMiddleware();
        $rateLimit->handle($request, $response, function() use ($request, $response) {
            
            // Get input data
            $userData = [
                'first_name' => $request->getParam('first_name'),
                'last_name' => $request->getParam('last_name'),
                'email' => $request->getParam('email'),
                'password' => $request->getParam('password'),
                'role' => $request->getParam('role', 'employee'),
                'department_id' => $request->getParam('department_id'),
                'position_id' => $request->getParam('position_id')
            ];
            
            // Validate input
            $errors = $request->validate([
                'first_name' => 'required|max:100',
                'last_name' => 'required|max:100',
                'email' => 'required|email',
                'password' => 'required|min:8'
            ]);
            
            if (!empty($errors)) {
                $response->validationError($errors);
                return;
            }
            
            // Attempt registration
            $result = $this->authService->register($userData);
            
            if ($result['success']) {
                $response->success($result['data'], $result['message'], 201);
            } else {
                $response->error($result['message'], 400);
            }
        }, 'register');
    }
    
    /**
     * Refresh access token
     */
    public function refresh(Request $request, Response $response, $params = [])
    {
        $refreshToken = $request->getParam('refresh_token');
        
        if (empty($refreshToken)) {
            $response->error('Refresh token is required', 400);
            return;
        }
        
        $result = $this->authService->refreshToken($refreshToken);
        
        if ($result['success']) {
            $response->success($result['data'], $result['message']);
        } else {
            $response->error($result['message'], 401);
        }
    }
    
    /**
     * User logout
     */
    public function logout(Request $request, Response $response, $params = [])
    {
        $refreshToken = $request->getParam('refresh_token');
        
        $result = $this->authService->logout($refreshToken);
        
        if ($result['success']) {
            $response->success(null, $result['message']);
        } else {
            $response->error($result['message'], 400);
        }
    }
    
    /**
     * Get current user profile
     */
    public function profile(Request $request, Response $response, $params = [])
    {
        $userId = $request->user['sub'];
        
        try {
            $db = \App\Helpers\Database::getInstance();
            
            // Get user data
            $sql = "SELECT u.id, u.email, u.role, u.email_verified, u.two_factor_enabled, 
                    u.last_login_at, u.created_at,
                    e.id as employee_id, e.first_name, e.last_name, e.full_name, 
                    e.phone, e.date_of_birth, e.hire_date, e.employment_status,
                    d.name as department_name, p.title as position_title
                    FROM users u
                    LEFT JOIN employees e ON u.employee_id = e.id
                    LEFT JOIN departments d ON e.department_id = d.id
                    LEFT JOIN positions p ON e.position_id = p.id
                    WHERE u.id = :user_id AND u.deleted_at IS NULL";
            
            $db->query($sql, ['user_id' => $userId]);
            $user = $db->fetch();
            
            if (!$user) {
                $response->notFound('User not found');
                return;
            }
            
            // Get user permissions
            $user['permissions'] = $this->getUserPermissions($user['role']);
            
            // Remove sensitive data
            unset($user['password_hash']);
            
            $response->success($user, 'Profile retrieved successfully');
            
        } catch (Exception $e) {
            error_log("Profile error: " . $e->getMessage());
            $response->serverError('Failed to retrieve profile');
        }
    }
    
    /**
     * Update user profile
     */
    public function updateProfile(Request $request, Response $response, $params = [])
    {
        $userId = $request->user['sub'];
        
        // Get update data
        $updateData = [
            'first_name' => $request->getParam('first_name'),
            'last_name' => $request->getParam('last_name'),
            'phone' => $request->getParam('phone'),
            'date_of_birth' => $request->getParam('date_of_birth'),
            'address' => $request->getParam('address')
        ];
        
        // Remove null values
        $updateData = array_filter($updateData, function($value) {
            return $value !== null;
        });
        
        if (empty($updateData)) {
            $response->error('No data provided for update', 400);
            return;
        }
        
        try {
            $db = \App\Helpers\Database::getInstance();
            
            // Update employee data
            $setClause = [];
            $params = ['user_id' => $userId];
            
            foreach ($updateData as $key => $value) {
                $setClause[] = "{$key} = :{$key}";
                $params[$key] = $value;
            }
            
            $sql = "UPDATE employees e JOIN users u ON e.id = u.employee_id 
                    SET " . implode(', ', $setClause) . " WHERE u.id = :user_id";
            
            $db->query($sql, $params);
            
            $response->success(null, 'Profile updated successfully');
            
        } catch (Exception $e) {
            error_log("Profile update error: " . $e->getMessage());
            $response->serverError('Failed to update profile');
        }
    }
    
    /**
     * Change password
     */
    public function changePassword(Request $request, Response $response, $params = [])
    {
        $userId = $request->user['sub'];
        
        $currentPassword = $request->getParam('current_password');
        $newPassword = $request->getParam('new_password');
        $confirmPassword = $request->getParam('confirm_password');
        
        // Validate input
        $errors = [];
        
        if (empty($currentPassword)) {
            $errors['current_password'] = 'Current password is required';
        }
        
        if (empty($newPassword)) {
            $errors['new_password'] = 'New password is required';
        } elseif (strlen($newPassword) < PASSWORD_MIN_LENGTH) {
            $errors['new_password'] = 'Password must be at least ' . PASSWORD_MIN_LENGTH . ' characters';
        }
        
        if ($newPassword !== $confirmPassword) {
            $errors['confirm_password'] = 'Passwords do not match';
        }
        
        if (!empty($errors)) {
            $response->validationError($errors);
            return;
        }
        
        try {
            $db = \App\Helpers\Database::getInstance();
            
            // Get current password hash
            $sql = "SELECT password_hash FROM users WHERE id = :user_id";
            $db->query($sql, ['user_id' => $userId]);
            $user = $db->fetch();
            
            if (!$user || !password_verify($currentPassword, $user['password_hash'])) {
                $response->error('Current password is incorrect', 400);
                return;
            }
            
            // Update password
            $newPasswordHash = password_hash($newPassword, PASSWORD_ARGON2ID);
            
            $sql = "UPDATE users SET password_hash = :password_hash, password_changed_at = NOW() 
                    WHERE id = :user_id";
            
            $db->query($sql, [
                'password_hash' => $newPasswordHash,
                'user_id' => $userId
            ]);
            
            $response->success(null, 'Password changed successfully');
            
        } catch (Exception $e) {
            error_log("Password change error: " . $e->getMessage());
            $response->serverError('Failed to change password');
        }
    }
    
    /**
     * Forgot password
     */
    public function forgotPassword(Request $request, Response $response, $params = [])
    {
        // Apply rate limiting
        $rateLimit = new RateLimitMiddleware();
        $rateLimit->handle($request, $response, function() use ($request, $response) {
            
            $email = $request->getParam('email');
            
            if (empty($email)) {
                $response->error('Email is required', 400);
                return;
            }
            
            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $response->error('Invalid email format', 400);
                return;
            }
            
            try {
                $db = \App\Helpers\Database::getInstance();
                
                // Check if user exists
                $sql = "SELECT id FROM users WHERE email = :email AND deleted_at IS NULL";
                $db->query($sql, ['email' => $email]);
                $user = $db->fetch();
                
                if (!$user) {
                    // Don't reveal if email exists or not
                    $response->success(null, 'If the email exists, a reset link has been sent');
                    return;
                }
                
                // Generate reset token
                $resetToken = bin2hex(random_bytes(32));
                $expiresAt = date('Y-m-d H:i:s', time() + 3600); // 1 hour
                
                // Store reset token (you might want to create a separate table for this)
                $sql = "UPDATE users SET password_reset_token = :token, password_reset_expires = :expires 
                        WHERE id = :user_id";
                
                $db->query($sql, [
                    'token' => $resetToken,
                    'expires' => $expiresAt,
                    'user_id' => $user['id']
                ]);
                
                // Send reset email (implement email service)
                $resetUrl = "https://yourdomain.com/reset-password?token=" . $resetToken;
                
                error_log("Password reset email sent to: " . $email . " with URL: " . $resetUrl);
                
                $response->success(null, 'If the email exists, a reset link has been sent');
                
            } catch (Exception $e) {
                error_log("Forgot password error: " . $e->getMessage());
                $response->serverError('Failed to process request');
            }
        }, 'forgot-password');
    }
    
    /**
     * Reset password
     */
    public function resetPassword(Request $request, Response $response, $params = [])
    {
        $token = $request->getParam('token');
        $newPassword = $request->getParam('new_password');
        $confirmPassword = $request->getParam('confirm_password');
        
        // Validate input
        $errors = [];
        
        if (empty($token)) {
            $errors['token'] = 'Reset token is required';
        }
        
        if (empty($newPassword)) {
            $errors['new_password'] = 'New password is required';
        } elseif (strlen($newPassword) < PASSWORD_MIN_LENGTH) {
            $errors['new_password'] = 'Password must be at least ' . PASSWORD_MIN_LENGTH . ' characters';
        }
        
        if ($newPassword !== $confirmPassword) {
            $errors['confirm_password'] = 'Passwords do not match';
        }
        
        if (!empty($errors)) {
            $response->validationError($errors);
            return;
        }
        
        try {
            $db = \App\Helpers\Database::getInstance();
            
            // Find user by reset token
            $sql = "SELECT id FROM users WHERE password_reset_token = :token 
                    AND password_reset_expires > NOW() AND deleted_at IS NULL";
            
            $db->query($sql, ['token' => $token]);
            $user = $db->fetch();
            
            if (!$user) {
                $response->error('Invalid or expired reset token', 400);
                return;
            }
            
            // Update password
            $newPasswordHash = password_hash($newPassword, PASSWORD_ARGON2ID);
            
            $sql = "UPDATE users SET password_hash = :password_hash, password_changed_at = NOW(),
                    password_reset_token = NULL, password_reset_expires = NULL 
                    WHERE id = :user_id";
            
            $db->query($sql, [
                'password_hash' => $newPasswordHash,
                'user_id' => $user['id']
            ]);
            
            $response->success(null, 'Password reset successful');
            
        } catch (Exception $e) {
            error_log("Password reset error: " . $e->getMessage());
            $response->serverError('Failed to reset password');
        }
    }
    
    /**
     * Get user permissions based on role
     */
    private function getUserPermissions($role)
    {
        if (!defined('ROLE_PERMISSIONS')) {
            return [];
        }
        
        return ROLE_PERMISSIONS[$role] ?? [];
    }
}
