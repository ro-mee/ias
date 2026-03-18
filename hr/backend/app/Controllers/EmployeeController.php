<?php

namespace App\Controllers;

use App\Services\EmployeeService;
use App\Services\DocumentService;
use App\Services\NotificationService;
use App\Middleware\AuthMiddleware;
use App\Middleware\RBACMiddleware;
use App\Helpers\Request;
use App\Helpers\Response;
use Exception;

class EmployeeController
{
    private EmployeeService $employeeService;
    private DocumentService $documentService;
    private NotificationService $notificationService;

    public function __construct()
    {
        $this->employeeService = new EmployeeService();
        $this->documentService = new DocumentService();
        $this->notificationService = new NotificationService();
    }

    /**
     * Get all employees with pagination and filtering
     * GET /api/employees
     */
    public function index(): void
    {
        AuthMiddleware::handle();
        
        $page = (int) ($_GET['page'] ?? 1);
        $limit = (int) ($_GET['limit'] ?? 20);
        $search = $_GET['search'] ?? '';
        $department = $_GET['department'] ?? '';
        $status = $_GET['status'] ?? '';
        $sortBy = $_GET['sort_by'] ?? 'last_name';
        $sortOrder = $_GET['sort_order'] ?? 'asc';

        try {
            $result = $this->employeeService->getEmployees(
                $page,
                $limit,
                $search,
                $department,
                $status,
                $sortBy,
                $sortOrder
            );

            Response::success('Employees retrieved successfully', $result);
        } catch (Exception $e) {
            Response::error('Failed to retrieve employees: ' . $e->getMessage(), 500);
        }
    }

    /**
     * Get employee by ID
     * GET /api/employees/{id}
     */
    public function show(int $id): void
    {
        AuthMiddleware::handle();
        
        // Check if user has permission to view this employee
        $currentUser = Request::user();
        if (!RBACMiddleware::canAccessEmployee($currentUser, $id)) {
            Response::error('Access denied', 403);
            return;
        }

        try {
            $employee = $this->employeeService->getEmployeeById($id);
            
            if (!$employee) {
                Response::error('Employee not found', 404);
                return;
            }

            Response::success('Employee retrieved successfully', $employee);
        } catch (Exception $e) {
            Response::error('Failed to retrieve employee: ' . $e->getMessage(), 500);
        }
    }

    /**
     * Create new employee
     * POST /api/employees
     */
    public function store(): void
    {
        AuthMiddleware::handle();
        RBACMiddleware::hrAccess();

        $data = Request::getBody();
        
        // Validate required fields
        $required = ['first_name', 'last_name', 'email', 'department_id', 'position_id'];
        foreach ($required as $field) {
            if (empty($data[$field])) {
                Response::error("Field '{$field}' is required", 400);
                return;
            }
        }

        try {
            $employee = $this->employeeService->createEmployee($data);
            
            // Send welcome notification
            $this->notificationService->sendWelcomeNotification($employee['id']);
            
            Response::success('Employee created successfully', $employee, 201);
        } catch (Exception $e) {
            Response::error('Failed to create employee: ' . $e->getMessage(), 500);
        }
    }

    /**
     * Update employee
     * PUT /api/employees/{id}
     */
    public function update(int $id): void
    {
        AuthMiddleware::handle();
        
        $currentUser = Request::user();
        if (!RBACMiddleware::canAccessEmployee($currentUser, $id)) {
            Response::error('Access denied', 403);
            return;
        }

        $data = Request::getBody();

        try {
            $employee = $this->employeeService->updateEmployee($id, $data);
            
            if (!$employee) {
                Response::error('Employee not found', 404);
                return;
            }

            Response::success('Employee updated successfully', $employee);
        } catch (Exception $e) {
            Response::error('Failed to update employee: ' . $e->getMessage(), 500);
        }
    }

    /**
     * Delete employee
     * DELETE /api/employees/{id}
     */
    public function destroy(int $id): void
    {
        AuthMiddleware::handle();
        RBACMiddleware::adminAccess();

        try {
            $result = $this->employeeService->deleteEmployee($id);
            
            if (!$result) {
                Response::error('Employee not found', 404);
                return;
            }

            Response::success('Employee deleted successfully');
        } catch (Exception $e) {
            Response::error('Failed to delete employee: ' . $e->getMessage(), 500);
        }
    }

    /**
     * Get employee profile (current user)
     * GET /api/employees/profile
     */
    public function profile(): void
    {
        AuthMiddleware::handle();
        
        $currentUser = Request::user();

        try {
            $profile = $this->employeeService->getEmployeeProfile($currentUser['employee_id']);
            Response::success('Profile retrieved successfully', $profile);
        } catch (Exception $e) {
            Response::error('Failed to retrieve profile: ' . $e->getMessage(), 500);
        }
    }

    /**
     * Update employee profile (current user)
     * PUT /api/employees/profile
     */
    public function updateProfile(): void
    {
        AuthMiddleware::handle();
        
        $currentUser = Request::user();
        $data = Request::getBody();

        // Only allow certain fields to be updated by user
        $allowedFields = [
            'phone', 'address', 'city', 'state', 'postal_code', 
            'emergency_contact_name', 'emergency_contact_phone', 
            'emergency_contact_relationship'
        ];

        $updateData = array_intersect_key($data, array_flip($allowedFields));

        try {
            $profile = $this->employeeService->updateEmployeeProfile(
                $currentUser['employee_id'], 
                $updateData
            );
            
            Response::success('Profile updated successfully', $profile);
        } catch (Exception $e) {
            Response::error('Failed to update profile: ' . $e->getMessage(), 500);
        }
    }

    /**
     * Get employee documents
     * GET /api/employees/{id}/documents
     */
    public function documents(int $id): void
    {
        AuthMiddleware::handle();
        
        $currentUser = Request::user();
        if (!RBACMiddleware::canAccessEmployee($currentUser, $id)) {
            Response::error('Access denied', 403);
            return;
        }

        try {
            $documents = $this->documentService->getEmployeeDocuments($id);
            Response::success('Documents retrieved successfully', $documents);
        } catch (Exception $e) {
            Response::error('Failed to retrieve documents: ' . $e->getMessage(), 500);
        }
    }

    /**
     * Upload employee document
     * POST /api/employees/{id}/documents
     */
    public function uploadDocument(int $id): void
    {
        AuthMiddleware::handle();
        
        $currentUser = Request::user();
        if (!RBACMiddleware::canAccessEmployee($currentUser, $id)) {
            Response::error('Access denied', 403);
            return;
        }

        if (!isset($_FILES['document'])) {
            Response::error('No file uploaded', 400);
            return;
        }

        try {
            $document = $this->documentService->uploadEmployeeDocument($id, $_FILES['document']);
            Response::success('Document uploaded successfully', $document, 201);
        } catch (Exception $e) {
            Response::error('Failed to upload document: ' . $e->getMessage(), 500);
        }
    }

    /**
     * Get employee attendance records
     * GET /api/employees/{id}/attendance
     */
    public function attendance(int $id): void
    {
        AuthMiddleware::handle();
        
        $currentUser = Request::user();
        if (!RBACMiddleware::canAccessEmployee($currentUser, $id)) {
            Response::error('Access denied', 403);
            return;
        }

        $startDate = $_GET['start_date'] ?? date('Y-m-01');
        $endDate = $_GET['end_date'] ?? date('Y-m-t');

        try {
            $attendance = $this->employeeService->getEmployeeAttendance($id, $startDate, $endDate);
            Response::success('Attendance records retrieved successfully', $attendance);
        } catch (Exception $e) {
            Response::error('Failed to retrieve attendance: ' . $e->getMessage(), 500);
        }
    }

    /**
     * Get employee leave history
     * GET /api/employees/{id}/leaves
     */
    public function leaves(int $id): void
    {
        AuthMiddleware::handle();
        
        $currentUser = Request::user();
        if (!RBACMiddleware::canAccessEmployee($currentUser, $id)) {
            Response::error('Access denied', 403);
            return;
        }

        $status = $_GET['status'] ?? '';
        $year = $_GET['year'] ?? date('Y');

        try {
            $leaves = $this->employeeService->getEmployeeLeaves($id, $status, $year);
            Response::success('Leave history retrieved successfully', $leaves);
        } catch (Exception $e) {
            Response::error('Failed to retrieve leave history: ' . $e->getMessage(), 500);
        }
    }

    /**
     * Get employee payroll history
     * GET /api/employees/{id}/payroll
     */
    public function payroll(int $id): void
    {
        AuthMiddleware::handle();
        
        $currentUser = Request::user();
        if (!RBACMiddleware::canAccessEmployee($currentUser, $id)) {
            Response::error('Access denied', 403);
            return;
        }

        $year = $_GET['year'] ?? date('Y');

        try {
            $payroll = $this->employeeService->getEmployeePayroll($id, $year);
            Response::success('Payroll history retrieved successfully', $payroll);
        } catch (Exception $e) {
            Response::error('Failed to retrieve payroll history: ' . $e->getMessage(), 500);
        }
    }

    /**
     * Get employee performance reviews
     * GET /api/employees/{id}/performance
     */
    public function performance(int $id): void
    {
        AuthMiddleware::handle();
        
        $currentUser = Request::user();
        if (!RBACMiddleware::canAccessEmployee($currentUser, $id)) {
            Response::error('Access denied', 403);
            return;
        }

        try {
            $performance = $this->employeeService->getEmployeePerformance($id);
            Response::success('Performance reviews retrieved successfully', $performance);
        } catch (Exception $e) {
            Response::error('Failed to retrieve performance reviews: ' . $e->getMessage(), 500);
        }
    }

    /**
     * Get employee training records
     * GET /api/employees/{id}/training
     */
    public function training(int $id): void
    {
        AuthMiddleware::handle();
        
        $currentUser = Request::user();
        if (!RBACMiddleware::canAccessEmployee($currentUser, $id)) {
            Response::error('Access denied', 403);
            return;
        }

        try {
            $training = $this->employeeService->getEmployeeTraining($id);
            Response::success('Training records retrieved successfully', $training);
        } catch (Exception $e) {
            Response::error('Failed to retrieve training records: ' . $e->getMessage(), 500);
        }
    }

    /**
     * Activate employee
     * POST /api/employees/{id}/activate
     */
    public function activate(int $id): void
    {
        AuthMiddleware::handle();
        RBACMiddleware::hrAccess();

        try {
            $result = $this->employeeService->activateEmployee($id);
            
            if (!$result) {
                Response::error('Employee not found', 404);
                return;
            }

            Response::success('Employee activated successfully');
        } catch (Exception $e) {
            Response::error('Failed to activate employee: ' . $e->getMessage(), 500);
        }
    }

    /**
     * Deactivate employee
     * POST /api/employees/{id}/deactivate
     */
    public function deactivate(int $id): void
    {
        AuthMiddleware::handle();
        RBACMiddleware::hrAccess();

        try {
            $result = $this->employeeService->deactivateEmployee($id);
            
            if (!$result) {
                Response::error('Employee not found', 404);
                return;
            }

            Response::success('Employee deactivated successfully');
        } catch (Exception $e) {
            Response::error('Failed to deactivate employee: ' . $e->getMessage(), 500);
        }
    }

    /**
     * Get employee statistics
     * GET /api/employees/statistics
     */
    public function statistics(): void
    {
        AuthMiddleware::handle();
        RBACMiddleware::hrAccess();

        try {
            $stats = $this->employeeService->getEmployeeStatistics();
            Response::success('Employee statistics retrieved successfully', $stats);
        } catch (Exception $e) {
            Response::error('Failed to retrieve statistics: ' . $e->getMessage(), 500);
        }
    }

    /**
     * Search employees
     * GET /api/employees/search
     */
    public function search(): void
    {
        AuthMiddleware::handle();
        
        $query = $_GET['q'] ?? '';
        $limit = (int) ($_GET['limit'] ?? 10);

        if (empty($query)) {
            Response::error('Search query is required', 400);
            return;
        }

        try {
            $employees = $this->employeeService->searchEmployees($query, $limit);
            Response::success('Search results retrieved successfully', $employees);
        } catch (Exception $e) {
            Response::error('Search failed: ' . $e->getMessage(), 500);
        }
    }

    /**
     * Get employee team members
     * GET /api/employees/{id}/team
     */
    public function team(int $id): void
    {
        AuthMiddleware::handle();
        
        $currentUser = Request::user();
        if (!RBACMiddleware::canAccessEmployee($currentUser, $id)) {
            Response::error('Access denied', 403);
            return;
        }

        try {
            $team = $this->employeeService->getEmployeeTeam($id);
            Response::success('Team members retrieved successfully', $team);
        } catch (Exception $e) {
            Response::error('Failed to retrieve team members: ' . $e->getMessage(), 500);
        }
    }

    /**
     * Export employee data
     * GET /api/employees/export
     */
    public function export(): void
    {
        AuthMiddleware::handle();
        RBACMiddleware::hrAccess();

        $format = $_GET['format'] ?? 'csv';
        $department = $_GET['department'] ?? '';
        $status = $_GET['status'] ?? '';

        try {
            $data = $this->employeeService->exportEmployees($format, $department, $status);
            
            $filename = 'employees_' . date('Y-m-d') . '.' . $format;
            
            header('Content-Type: ' . ($format === 'csv' ? 'text/csv' : 'application/vnd.ms-excel'));
            header('Content-Disposition: attachment; filename="' . $filename . '"');
            echo $data;
            exit;
        } catch (Exception $e) {
            Response::error('Export failed: ' . $e->getMessage(), 500);
        }
    }

    /**
     * Bulk update employees
     * POST /api/employees/bulk-update
     */
    public function bulkUpdate(): void
    {
        AuthMiddleware::handle();
        RBACMiddleware::hrAccess();

        $data = Request::getBody();
        
        if (!isset($data['employee_ids']) || !is_array($data['employee_ids'])) {
            Response::error('Employee IDs array is required', 400);
            return;
        }

        try {
            $result = $this->employeeService->bulkUpdateEmployees($data['employee_ids'], $data['updates']);
            Response::success('Employees updated successfully', $result);
        } catch (Exception $e) {
            Response::error('Bulk update failed: ' . $e->getMessage(), 500);
        }
    }

    /**
     * Get employee onboarding checklist
     * GET /api/employees/{id}/onboarding
     */
    public function onboarding(int $id): void
    {
        AuthMiddleware::handle();
        RBACMiddleware::hrAccess();

        try {
            $checklist = $this->employeeService->getEmployeeOnboardingChecklist($id);
            Response::success('Onboarding checklist retrieved successfully', $checklist);
        } catch (Exception $e) {
            Response::error('Failed to retrieve onboarding checklist: ' . $e->getMessage(), 500);
        }
    }

    /**
     * Update employee onboarding checklist
     * PUT /api/employees/{id}/onboarding
     */
    public function updateOnboarding(int $id): void
    {
        AuthMiddleware::handle();
        RBACMiddleware::hrAccess();

        $data = Request::getBody();

        try {
            $checklist = $this->employeeService->updateEmployeeOnboardingChecklist($id, $data);
            Response::success('Onboarding checklist updated successfully', $checklist);
        } catch (Exception $e) {
            Response::error('Failed to update onboarding checklist: ' . $e->getMessage(), 500);
        }
    }
}
