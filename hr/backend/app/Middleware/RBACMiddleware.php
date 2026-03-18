<?php

namespace App\Middleware;

use App\Helpers\Request;
use App\Helpers\Response;
use App\Helpers\Database;

class RBACMiddleware
{
    private $db;
    
    public function __construct()
    {
        $this->db = Database::getInstance();
    }
    
    /**
     * Handle role-based access control
     */
    public function handle(Request $request, Response $response, $next, $requiredPermissions = [])
    {
        // Check if user is authenticated
        if (!isset($request->user)) {
            $response->unauthorized('Authentication required');
            return;
        }
        
        $userRole = $request->user['role'];
        $userId = $request->user['sub'];
        
        // Check if user has required permissions
        if (!$this->hasPermission($userRole, $requiredPermissions)) {
            $response->forbidden('Insufficient permissions');
            return;
        }
        
        // Add role permissions to request
        $request->user['permissions'] = $this->getRolePermissions($userRole);
        
        // Continue to next middleware/handler
        $next();
    }
    
    /**
     * Check department-level access
     */
    public function departmentAccess(Request $request, Response $response, $next)
    {
        if (!isset($request->user)) {
            $response->unauthorized('Authentication required');
            return;
        }
        
        $userRole = $request->user['role'];
        $userId = $request->user['sub'];
        
        // Super admins and HR directors can access all departments
        if (in_array($userRole, ['super_admin', 'hr_director'])) {
            $next();
            return;
        }
        
        // Get user's department
        $userDepartment = $this->getUserDepartment($userId);
        
        if (!$userDepartment) {
            $response->forbidden('User department not found');
            return;
        }
        
        // Add department filter to request
        $request->user['department_id'] = $userDepartment;
        
        $next();
    }
    
    /**
     * Check self-access (users can only access their own data)
     */
    public function selfAccess(Request $request, Response $response, $next)
    {
        if (!isset($request->user)) {
            $response->unauthorized('Authentication required');
            return;
        }
        
        $userRole = $request->user['role'];
        $userId = $request->user['sub'];
        
        // Super admins and HR roles can access all data
        if (in_array($userRole, ['super_admin', 'hr_director', 'hr_specialist'])) {
            $next();
            return;
        }
        
        // Get target employee ID from request
        $targetEmployeeId = $request->getParam('id') ?? $request->getParam('employee_id');
        
        if ($targetEmployeeId && $targetEmployeeId != $userId) {
            $response->forbidden('You can only access your own data');
            return;
        }
        
        $next();
    }
    
    /**
     * Check if user has specific permission
     */
    private function hasPermission($role, $requiredPermissions)
    {
        if (empty($requiredPermissions)) {
            return true;
        }
        
        $rolePermissions = $this->getRolePermissions($role);
        
        foreach ($requiredPermissions as $permission) {
            if (!$this->checkPermission($rolePermissions, $permission)) {
                return false;
            }
        }
        
        return true;
    }
    
    /**
     * Check specific permission against role permissions
     */
    private function checkPermission($rolePermissions, $requiredPermission)
    {
        // Parse required permission (e.g., "employees:create" or "employees:read:department")
        $parts = explode(':', $requiredPermission);
        $module = $parts[0];
        $action = $parts[1] ?? 'read';
        $scope = $parts[2] ?? 'all';
        
        // Check if module exists in role permissions
        if (!isset($rolePermissions[$module])) {
            return false;
        }
        
        $modulePermissions = $rolePermissions[$module];
        
        // Check for specific action
        foreach ($modulePermissions as $permission) {
            $permissionParts = explode(':', $permission);
            $permissionAction = $permissionParts[0];
            $permissionScope = $permissionParts[1] ?? 'all';
            
            if ($permissionAction === $action || $permissionAction === '*') {
                // Check scope if specified
                if ($scope === 'all' || $permissionScope === 'all' || $permissionScope === $scope) {
                    return true;
                }
            }
        }
        
        return false;
    }
    
    /**
     * Get permissions for a role
     */
    private function getRolePermissions($role)
    {
        if (!defined('ROLE_PERMISSIONS')) {
            return [];
        }
        
        return ROLE_PERMISSIONS[$role] ?? [];
    }
    
    /**
     * Get user's department
     */
    private function getUserDepartment($userId)
    {
        $sql = "SELECT e.department_id FROM employees e 
                JOIN users u ON e.id = u.employee_id 
                WHERE u.id = :user_id";
        
        $this->db->query($sql, ['user_id' => $userId]);
        $result = $this->db->fetch();
        
        return $result ? $result['department_id'] : null;
    }
    
    /**
     * Check if user can access specific employee data
     */
    public function canAccessEmployee(Request $request, Response $response, $next, $employeeId)
    {
        if (!isset($request->user)) {
            $response->unauthorized('Authentication required');
            return;
        }
        
        $userRole = $request->user['role'];
        $userId = $request->user['sub'];
        
        // Super admins and HR roles can access all employees
        if (in_array($userRole, ['super_admin', 'hr_director', 'hr_specialist'])) {
            $next();
            return;
        }
        
        // Department managers can access employees in their department
        if ($userRole === 'department_manager') {
            $userDepartment = $this->getUserDepartment($userId);
            $targetDepartment = $this->getEmployeeDepartment($employeeId);
            
            if ($userDepartment === $targetDepartment) {
                $next();
                return;
            }
        }
        
        // Users can access their own data
        if ($userId == $employeeId) {
            $next();
            return;
        }
        
        $response->forbidden('Access denied to this employee data');
    }
    
    /**
     * Get employee's department
     */
    private function getEmployeeDepartment($employeeId)
    {
        $sql = "SELECT department_id FROM employees WHERE id = :employee_id";
        $this->db->query($sql, ['employee_id' => $employeeId]);
        $result = $this->db->fetch();
        
        return $result ? $result['department_id'] : null;
    }
    
    /**
     * Check financial access (for payroll, salary data)
     */
    public function financialAccess(Request $request, Response $response, $next)
    {
        if (!isset($request->user)) {
            $response->unauthorized('Authentication required');
            return;
        }
        
        $userRole = $request->user['role'];
        
        // Only finance managers, HR directors, and super admins can access financial data
        if (!in_array($userRole, ['finance_manager', 'hr_director', 'super_admin'])) {
            $response->forbidden('Financial access required');
            return;
        }
        
        $next();
    }
    
    /**
     * Check admin access
     */
    public function adminAccess(Request $request, Response $response, $next)
    {
        if (!isset($request->user)) {
            $response->unauthorized('Authentication required');
            return;
        }
        
        $userRole = $request->user['role'];
        
        // Only super admins have full admin access
        if ($userRole !== 'super_admin') {
            $response->forbidden('Admin access required');
            return;
        }
        
        $next();
    }
    
    /**
     * Check HR access (HR-related modules)
     */
    public function hrAccess(Request $request, Response $response, $next)
    {
        if (!isset($request->user)) {
            $response->unauthorized('Authentication required');
            return;
        }
        
        $userRole = $request->user['role'];
        
        // HR roles and super admins can access HR modules
        if (!in_array($userRole, ['hr_director', 'hr_specialist', 'super_admin'])) {
            $response->forbidden('HR access required');
            return;
        }
        
        $next();
    }
    
    /**
     * Check recruitment access
     */
    public function recruitmentAccess(Request $request, Response $response, $next)
    {
        if (!isset($request->user)) {
            $response->unauthorized('Authentication required');
            return;
        }
        
        $userRole = $request->user['role'];
        
        // Recruitment officers, HR roles, and super admins can access recruitment
        if (!in_array($userRole, ['recruitment_officer', 'hr_director', 'hr_specialist', 'super_admin'])) {
            $response->forbidden('Recruitment access required');
            return;
        }
        
        $next();
    }
    
    /**
     * Check if user has higher or equal role hierarchy
     */
    public function roleHierarchyCheck(Request $request, Response $response, $next, $targetRole)
    {
        if (!isset($request->user)) {
            $response->unauthorized('Authentication required');
            return;
        }
        
        $userRole = $request->user['role'];
        
        if (!defined('ROLE_HIERARCHY')) {
            $response->forbidden('Role hierarchy not defined');
            return;
        }
        
        $userLevel = ROLE_HIERARCHY[$userRole] ?? 0;
        $targetLevel = ROLE_HIERARCHY[$targetRole] ?? 0;
        
        if ($userLevel < $targetLevel) {
            $response->forbidden('Insufficient role level');
            return;
        }
        
        $next();
    }
}
