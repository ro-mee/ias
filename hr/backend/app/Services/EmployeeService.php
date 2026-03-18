<?php

namespace App\Services;

use App\Helpers\Database;
use App\Helpers\Logger;
use Exception;

class EmployeeService
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /**
     * Get employees with pagination and filtering
     */
    public function getEmployees(
        int $page = 1,
        int $limit = 20,
        string $search = '',
        string $department = '',
        string $status = '',
        string $sortBy = 'last_name',
        string $sortOrder = 'asc'
    ): array {
        $offset = ($page - 1) * $limit;
        
        $whereConditions = [];
        $params = [];

        // Build WHERE clause
        if (!empty($search)) {
            $whereConditions[] = "(e.first_name LIKE ? OR e.last_name LIKE ? OR e.email LIKE ? OR e.employee_code LIKE ?)";
            $searchParam = "%{$search}%";
            $params = array_merge($params, [$searchParam, $searchParam, $searchParam, $searchParam]);
        }

        if (!empty($department)) {
            $whereConditions[] = "d.name = ?";
            $params[] = $department;
        }

        if (!empty($status)) {
            $whereConditions[] = "e.status = ?";
            $params[] = $status;
        }

        $whereClause = !empty($whereConditions) ? 'WHERE ' . implode(' AND ', $whereConditions) : '';

        // Validate sort column
        $allowedSortColumns = ['first_name', 'last_name', 'email', 'employee_code', 'department', 'status', 'hire_date'];
        $sortBy = in_array($sortBy, $allowedSortColumns) ? $sortBy : 'last_name';
        $sortOrder = in_array(strtolower($sortOrder), ['asc', 'desc']) ? strtoupper($sortOrder) : 'ASC';

        // Get total count
        $countSql = "
            SELECT COUNT(*) as total
            FROM employees e
            LEFT JOIN departments d ON e.department_id = d.id
            {$whereClause}
        ";
        $totalResult = $this->db->query($countSql, $params);
        $total = $totalResult[0]['total'];

        // Get employees
        $sql = "
            SELECT 
                e.id,
                e.employee_code,
                e.first_name,
                e.last_name,
                e.email,
                e.phone,
                e.position_title,
                e.department_id,
                d.name as department_name,
                e.status,
                e.hire_date,
                e.termination_date,
                e.salary,
                e.work_location,
                e.manager_id,
                m.first_name as manager_first_name,
                m.last_name as manager_last_name,
                e.created_at,
                e.updated_at
            FROM employees e
            LEFT JOIN departments d ON e.department_id = d.id
            LEFT JOIN employees m ON e.manager_id = m.id
            {$whereClause}
            ORDER BY {$sortBy} {$sortOrder}
            LIMIT ? OFFSET ?
        ";
        $params[] = $limit;
        $params[] = $offset;

        $employees = $this->db->query($sql, $params);

        return [
            'data' => $employees,
            'pagination' => [
                'current_page' => $page,
                'per_page' => $limit,
                'total' => $total,
                'total_pages' => ceil($total / $limit)
            ]
        ];
    }

    /**
     * Get employee by ID
     */
    public function getEmployeeById(int $id): ?array
    {
        $sql = "
            SELECT 
                e.*,
                d.name as department_name,
                m.first_name as manager_first_name,
                m.last_name as manager_last_name,
                p.title as position_title,
                p.level as position_level
            FROM employees e
            LEFT JOIN departments d ON e.department_id = d.id
            LEFT JOIN employees m ON e.manager_id = m.id
            LEFT JOIN positions p ON e.position_id = p.id
            WHERE e.id = ?
        ";

        $result = $this->db->query($sql, [$id]);
        return $result ? $result[0] : null;
    }

    /**
     * Create new employee
     */
    public function createEmployee(array $data): array
    {
        $this->db->beginTransaction();

        try {
            // Generate employee code if not provided
            if (empty($data['employee_code'])) {
                $data['employee_code'] = $this->generateEmployeeCode();
            }

            // Check if email already exists
            if ($this->isEmailExists($data['email'])) {
                throw new Exception('Email already exists');
            }

            // Insert employee
            $sql = "
                INSERT INTO employees (
                    employee_code, first_name, last_name, email, phone, 
                    address, city, state, postal_code, country,
                    date_of_birth, gender, marital_status, national_id,
                    department_id, position_id, manager_id, status,
                    hire_date, salary, work_location, emergency_contact_name,
                    emergency_contact_phone, emergency_contact_relationship,
                    created_at, updated_at
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), NOW())
            ";

            $params = [
                $data['employee_code'],
                $data['first_name'],
                $data['last_name'],
                $data['email'],
                $data['phone'] ?? null,
                $data['address'] ?? null,
                $data['city'] ?? null,
                $data['state'] ?? null,
                $data['postal_code'] ?? null,
                $data['country'] ?? null,
                $data['date_of_birth'] ?? null,
                $data['gender'] ?? null,
                $data['marital_status'] ?? null,
                $data['national_id'] ?? null,
                $data['department_id'],
                $data['position_id'],
                $data['manager_id'] ?? null,
                $data['status'] ?? 'active',
                $data['hire_date'],
                $data['salary'] ?? null,
                $data['work_location'] ?? null,
                $data['emergency_contact_name'] ?? null,
                $data['emergency_contact_phone'] ?? null,
                $data['emergency_contact_relationship'] ?? null
            ];

            $this->db->query($sql, $params);
            $employeeId = $this->db->lastInsertId();

            // Create user account if email is provided
            if (!empty($data['email'])) {
                $this->createUserAccount($employeeId, $data);
            }

            // Initialize onboarding checklist
            $this->initializeOnboardingChecklist($employeeId);

            $this->db->commit();

            // Log activity
            Logger::info("Employee created: ID {$employeeId}, Name: {$data['first_name']} {$data['last_name']}");

            return $this->getEmployeeById($employeeId);
        } catch (Exception $e) {
            $this->db->rollback();
            throw $e;
        }
    }

    /**
     * Update employee
     */
    public function updateEmployee(int $id, array $data): ?array
    {
        $this->db->beginTransaction();

        try {
            // Build update query
            $updateFields = [];
            $params = [];

            $allowedFields = [
                'first_name', 'last_name', 'email', 'phone', 'address',
                'city', 'state', 'postal_code', 'country', 'date_of_birth',
                'gender', 'marital_status', 'department_id', 'position_id',
                'manager_id', 'status', 'salary', 'work_location',
                'emergency_contact_name', 'emergency_contact_phone',
                'emergency_contact_relationship'
            ];

            foreach ($allowedFields as $field) {
                if (isset($data[$field])) {
                    $updateFields[] = "{$field} = ?";
                    $params[] = $data[$field];
                }
            }

            if (empty($updateFields)) {
                throw new Exception('No valid fields to update');
            }

            $updateFields[] = 'updated_at = NOW()';
            $params[] = $id;

            $sql = "UPDATE employees SET " . implode(', ', $updateFields) . " WHERE id = ?";
            
            $this->db->query($sql, $params);

            // Update user account if email changed
            if (isset($data['email'])) {
                $this->updateUserAccount($id, $data['email']);
            }

            $this->db->commit();

            // Log activity
            Logger::info("Employee updated: ID {$id}");

            return $this->getEmployeeById($id);
        } catch (Exception $e) {
            $this->db->rollback();
            throw $e;
        }
    }

    /**
     * Delete employee
     */
    public function deleteEmployee(int $id): bool
    {
        $this->db->beginTransaction();

        try {
            // Check if employee exists
            $employee = $this->getEmployeeById($id);
            if (!$employee) {
                return false;
            }

            // Soft delete - mark as terminated
            $sql = "UPDATE employees SET status = 'terminated', termination_date = NOW(), updated_at = NOW() WHERE id = ?";
            $this->db->query($sql, [$id]);

            // Deactivate user account
            $this->deactivateUserAccount($id);

            $this->db->commit();

            // Log activity
            Logger::info("Employee deleted: ID {$id}, Name: {$employee['first_name']} {$employee['last_name']}");

            return true;
        } catch (Exception $e) {
            $this->db->rollback();
            throw $e;
        }
    }

    /**
     * Get employee profile
     */
    public function getEmployeeProfile(int $id): array
    {
        $sql = "
            SELECT 
                e.*,
                d.name as department_name,
                m.first_name as manager_first_name,
                m.last_name as manager_last_name,
                p.title as position_title,
                p.level as position_level
            FROM employees e
            LEFT JOIN departments d ON e.department_id = d.id
            LEFT JOIN employees m ON e.manager_id = m.id
            LEFT JOIN positions p ON e.position_id = p.id
            WHERE e.id = ?
        ";

        $result = $this->db->query($sql, [$id]);
        if (!$result) {
            throw new Exception('Employee not found');
        }

        return $result[0];
    }

    /**
     * Update employee profile
     */
    public function updateEmployeeProfile(int $id, array $data): array
    {
        $updateFields = [];
        $params = [];

        foreach ($data as $field => $value) {
            $updateFields[] = "{$field} = ?";
            $params[] = $value;
        }

        $updateFields[] = 'updated_at = NOW()';
        $params[] = $id;

        $sql = "UPDATE employees SET " . implode(', ', $updateFields) . " WHERE id = ?";
        $this->db->query($sql, $params);

        return $this->getEmployeeProfile($id);
    }

    /**
     * Get employee attendance
     */
    public function getEmployeeAttendance(int $id, string $startDate, string $endDate): array
    {
        $sql = "
            SELECT 
                a.id,
                a.date,
                a.check_in_time,
                a.check_out_time,
                a.break_duration,
                a.working_hours,
                a.status,
                a.notes,
                a.created_at
            FROM attendance a
            WHERE a.employee_id = ? AND a.date BETWEEN ? AND ?
            ORDER BY a.date DESC
        ";

        return $this->db->query($sql, [$id, $startDate, $endDate]);
    }

    /**
     * Get employee leave history
     */
    public function getEmployeeLeaves(int $id, string $status = '', int $year = null): array
    {
        $year = $year ?? date('Y');
        $whereConditions = ["employee_id = ?", "YEAR(start_date) = ?"];
        $params = [$id, $year];

        if (!empty($status)) {
            $whereConditions[] = "status = ?";
            $params[] = $status;
        }

        $whereClause = 'WHERE ' . implode(' AND ', $whereConditions);

        $sql = "
            SELECT 
                l.*,
                lt.name as leave_type_name,
                lt.color as leave_type_color
            FROM leaves l
            LEFT JOIN leave_types lt ON l.leave_type_id = lt.id
            {$whereClause}
            ORDER BY l.start_date DESC
        ";

        return $this->db->query($sql, $params);
    }

    /**
     * Get employee payroll history
     */
    public function getEmployeePayroll(int $id, int $year = null): array
    {
        $year = $year ?? date('Y');

        $sql = "
            SELECT 
                p.*,
                pr.name as period_name,
                pr.start_date as period_start,
                pr.end_date as period_end
            FROM payroll p
            LEFT JOIN payroll_periods pr ON p.payroll_period_id = pr.id
            WHERE p.employee_id = ? AND YEAR(pay_date) = ?
            ORDER BY p.pay_date DESC
        ";

        return $this->db->query($sql, [$id, $year]);
    }

    /**
     * Get employee performance reviews
     */
    public function getEmployeePerformance(int $id): array
    {
        $sql = "
            SELECT 
                pr.*,
                r.first_name as reviewer_first_name,
                r.last_name as reviewer_last_name,
                r.position_title as reviewer_position
            FROM performance_reviews pr
            LEFT JOIN employees r ON pr.reviewer_id = r.id
            WHERE pr.employee_id = ?
            ORDER BY pr.review_date DESC
        ";

        return $this->db->query($sql, [$id]);
    }

    /**
     * Get employee training records
     */
    public function getEmployeeTraining(int $id): array
    {
        $sql = "
            SELECT 
                te.*,
                t.title as training_title,
                t.description as training_description,
                t.duration as training_duration,
                t.type as training_type,
                i.first_name as instructor_first_name,
                i.last_name as instructor_last_name
            FROM training_enrollments te
            LEFT JOIN trainings t ON te.training_id = t.id
            LEFT JOIN employees i ON t.instructor_id = i.id
            WHERE te.employee_id = ?
            ORDER BY te.enrollment_date DESC
        ";

        return $this->db->query($sql, [$id]);
    }

    /**
     * Activate employee
     */
    public function activateEmployee(int $id): bool
    {
        $sql = "UPDATE employees SET status = 'active', updated_at = NOW() WHERE id = ?";
        $result = $this->db->query($sql, [$id]);
        
        if ($result) {
            $this->activateUserAccount($id);
            Logger::info("Employee activated: ID {$id}");
        }

        return $result;
    }

    /**
     * Deactivate employee
     */
    public function deactivateEmployee(int $id): bool
    {
        $sql = "UPDATE employees SET status = 'inactive', updated_at = NOW() WHERE id = ?";
        $result = $this->db->query($sql, [$id]);
        
        if ($result) {
            $this->deactivateUserAccount($id);
            Logger::info("Employee deactivated: ID {$id}");
        }

        return $result;
    }

    /**
     * Get employee statistics
     */
    public function getEmployeeStatistics(): array
    {
        $sql = "
            SELECT 
                COUNT(*) as total_employees,
                COUNT(CASE WHEN status = 'active' THEN 1 END) as active_employees,
                COUNT(CASE WHEN status = 'inactive' THEN 1 END) as inactive_employees,
                COUNT(CASE WHEN status = 'terminated' THEN 1 END) as terminated_employees,
                COUNT(CASE WHEN DATE(hire_date) = CURDATE() THEN 1 END) as new_hires_today,
                COUNT(CASE WHEN DATE(hire_date) = DATE_SUB(CURDATE(), INTERVAL 1 DAY) THEN 1 END) as new_hires_yesterday,
                COUNT(CASE WHEN DATE(hire_date) >= DATE_SUB(CURDATE(), INTERVAL 30 DAY) THEN 1 END) as new_hires_this_month,
                AVG(salary) as average_salary,
                MAX(salary) as max_salary,
                MIN(salary) as min_salary
            FROM employees
        ";

        $result = $this->db->query($sql);
        $stats = $result[0];

        // Get department breakdown
        $deptSql = "
            SELECT 
                d.name as department,
                COUNT(e.id) as employee_count,
                AVG(e.salary) as avg_salary
            FROM employees e
            LEFT JOIN departments d ON e.department_id = d.id
            WHERE e.status = 'active'
            GROUP BY d.id, d.name
            ORDER BY employee_count DESC
        ";

        $stats['department_breakdown'] = $this->db->query($deptSql);

        return $stats;
    }

    /**
     * Search employees
     */
    public function searchEmployees(string $query, int $limit = 10): array
    {
        $searchParam = "%{$query}%";
        
        $sql = "
            SELECT 
                id, employee_code, first_name, last_name, email,
                position_title, department_id, status
            FROM employees
            WHERE (first_name LIKE ? OR last_name LIKE ? OR email LIKE ? OR employee_code LIKE ?)
            AND status = 'active'
            ORDER BY last_name, first_name
            LIMIT ?
        ";

        return $this->db->query($sql, [$searchParam, $searchParam, $searchParam, $searchParam, $limit]);
    }

    /**
     * Get employee team members
     */
    public function getEmployeeTeam(int $id): array
    {
        $sql = "
            SELECT 
                e.id,
                e.employee_code,
                e.first_name,
                e.last_name,
                e.email,
                e.position_title,
                e.status,
                d.name as department_name
            FROM employees e
            LEFT JOIN departments d ON e.department_id = d.id
            WHERE e.manager_id = ? AND e.status = 'active'
            ORDER BY e.last_name, e.first_name
        ";

        return $this->db->query($sql, [$id]);
    }

    /**
     * Export employees
     */
    public function exportEmployees(string $format = 'csv', string $department = '', string $status = ''): string
    {
        $whereConditions = [];
        $params = [];

        if (!empty($department)) {
            $whereConditions[] = "d.name = ?";
            $params[] = $department;
        }

        if (!empty($status)) {
            $whereConditions[] = "e.status = ?";
            $params[] = $status;
        }

        $whereClause = !empty($whereConditions) ? 'WHERE ' . implode(' AND ', $whereConditions) : '';

        $sql = "
            SELECT 
                e.employee_code,
                e.first_name,
                e.last_name,
                e.email,
                e.phone,
                d.name as department,
                e.position_title,
                e.status,
                e.hire_date,
                e.salary,
                e.work_location
            FROM employees e
            LEFT JOIN departments d ON e.department_id = d.id
            {$whereClause}
            ORDER BY e.last_name, e.first_name
        ";

        $employees = $this->db->query($sql, $params);

        if ($format === 'csv') {
            return $this->arrayToCsv($employees);
        } else {
            return $this->arrayToExcel($employees);
        }
    }

    /**
     * Bulk update employees
     */
    public function bulkUpdateEmployees(array $employeeIds, array $updates): int
    {
        $this->db->beginTransaction();

        try {
            $updateFields = [];
            $params = [];

            foreach ($updates as $field => $value) {
                $updateFields[] = "{$field} = ?";
                $params[] = $value;
            }

            $updateFields[] = 'updated_at = NOW()';

            $placeholders = str_repeat('?,', count($employeeIds) - 1) . '?';
            $params = array_merge($params, $employeeIds);

            $sql = "
                UPDATE employees 
                SET " . implode(', ', $updateFields) . "
                WHERE id IN ({$placeholders})
            ";

            $result = $this->db->query($sql, $params);
            
            $this->db->commit();

            Logger::info("Bulk update: " . count($employeeIds) . " employees updated");

            return $result;
        } catch (Exception $e) {
            $this->db->rollback();
            throw $e;
        }
    }

    /**
     * Get employee onboarding checklist
     */
    public function getEmployeeOnboardingChecklist(int $id): array
    {
        $sql = "
            SELECT 
                oc.*,
                ocp.title as task_title,
                ocp.description as task_description,
                ocp.category
            FROM onboarding_checklist oc
            LEFT JOIN onboarding_checklist_template ocp ON oc.task_id = ocp.id
            WHERE oc.employee_id = ?
            ORDER BY ocp.category, ocp.order_number
        ";

        return $this->db->query($sql, [$id]);
    }

    /**
     * Update employee onboarding checklist
     */
    public function updateEmployeeOnboardingChecklist(int $id, array $data): array
    {
        $this->db->beginTransaction();

        try {
            foreach ($data['tasks'] as $taskId => $completed) {
                $sql = "
                    UPDATE onboarding_checklist 
                    SET completed = ?, completed_date = ?, completed_by = ?, updated_at = NOW()
                    WHERE employee_id = ? AND task_id = ?
                ";
                
                $this->db->query($sql, [
                    $completed,
                    $completed ? date('Y-m-d H:i:s') : null,
                    $completed ? $_SESSION['user_id'] : null,
                    $id,
                    $taskId
                ]);
            }

            $this->db->commit();

            return $this->getEmployeeOnboardingChecklist($id);
        } catch (Exception $e) {
            $this->db->rollback();
            throw $e;
        }
    }

    // Private helper methods

    private function generateEmployeeCode(): string
    {
        $prefix = 'EMP';
        $year = date('Y');
        $sequence = $this->getNextEmployeeSequence();
        
        return $prefix . $year . str_pad($sequence, 4, '0', STR_PAD_LEFT);
    }

    private function getNextEmployeeSequence(): int
    {
        $sql = "
            SELECT COUNT(*) as count 
            FROM employees 
            WHERE YEAR(hire_date) = YEAR(CURDATE())
        ";
        
        $result = $this->db->query($sql);
        return $result[0]['count'] + 1;
    }

    private function isEmailExists(string $email): bool
    {
        $sql = "SELECT COUNT(*) as count FROM employees WHERE email = ?";
        $result = $this->db->query($sql, [$email]);
        return $result[0]['count'] > 0;
    }

    private function createUserAccount(int $employeeId, array $data): void
    {
        $sql = "
            INSERT INTO users (
                employee_id, email, password, role, status, created_at, updated_at
            ) VALUES (?, ?, ?, ?, 'active', NOW(), NOW())
        ";

        $this->db->query($sql, [
            $employeeId,
            $data['email'],
            password_hash('temp123456', PASSWORD_DEFAULT), // Temporary password
            'employee'
        ]);
    }

    private function updateUserAccount(int $employeeId, string $email): void
    {
        $sql = "UPDATE users SET email = ?, updated_at = NOW() WHERE employee_id = ?";
        $this->db->query($sql, [$email, $employeeId]);
    }

    private function activateUserAccount(int $employeeId): void
    {
        $sql = "UPDATE users SET status = 'active', updated_at = NOW() WHERE employee_id = ?";
        $this->db->query($sql, [$employeeId]);
    }

    private function deactivateUserAccount(int $employeeId): void
    {
        $sql = "UPDATE users SET status = 'inactive', updated_at = NOW() WHERE employee_id = ?";
        $this->db->query($sql, [$employeeId]);
    }

    private function initializeOnboardingChecklist(int $employeeId): void
    {
        // Get all template items
        $sql = "SELECT * FROM onboarding_checklist_template ORDER BY category, order_number";
        $templates = $this->db->query($sql);

        foreach ($templates as $template) {
            $insertSql = "
                INSERT INTO onboarding_checklist (
                    employee_id, task_id, completed, created_at, updated_at
                ) VALUES (?, ?, 0, NOW(), NOW())
            ";
            
            $this->db->query($insertSql, [$employeeId, $template['id']]);
        }
    }

    private function arrayToCsv(array $data): string
    {
        if (empty($data)) {
            return '';
        }

        $headers = array_keys($data[0]);
        $csv = implode(',', $headers) . "\n";

        foreach ($data as $row) {
            $csvRow = [];
            foreach ($headers as $header) {
                $value = $row[$header] ?? '';
                $csvRow[] = '"' . str_replace('"', '""', $value) . '"';
            }
            $csv .= implode(',', $csvRow) . "\n";
        }

        return $csv;
    }

    private function arrayToExcel(array $data): string
    {
        // For simplicity, return CSV format
        // In production, you would use a library like PHPSpreadsheet
        return $this->arrayToCsv($data);
    }
}
