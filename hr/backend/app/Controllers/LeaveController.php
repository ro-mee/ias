<?php

namespace App\Controllers;

use App\Services\LeaveService;
use App\Services\NotificationService;
use App\Middleware\AuthMiddleware;
use App\Middleware\RBACMiddleware;
use App\Helpers\Request;
use App\Helpers\Response;
use Exception;

class LeaveController
{
    private LeaveService $leaveService;
    private NotificationService $notificationService;

    public function __construct()
    {
        $this->leaveService = new LeaveService();
        $this->notificationService = new NotificationService();
    }

    /**
     * Get leave requests with pagination and filtering
     * GET /api/leaves
     */
    public function index(): void
    {
        AuthMiddleware::handle();
        
        $page = (int) ($_GET['page'] ?? 1);
        $limit = (int) ($_GET['limit'] ?? 20);
        $search = $_GET['search'] ?? '';
        $status = $_GET['status'] ?? '';
        $type = $_GET['type'] ?? '';
        $department = $_GET['department'] ?? '';
        $startDate = $_GET['start_date'] ?? '';
        $endDate = $_GET['end_date'] ?? '';

        try {
            $result = $this->leaveService->getLeaveRequests(
                $page,
                $limit,
                $search,
                $status,
                $type,
                $department,
                $startDate,
                $endDate
            );

            Response::success('Leave requests retrieved successfully', $result);
        } catch (Exception $e) {
            Response::error('Failed to retrieve leave requests: ' . $e->getMessage(), 500);
        }
    }

    /**
     * Get leave request by ID
     * GET /api/leaves/{id}
     */
    public function show(int $id): void
    {
        AuthMiddleware::handle();

        try {
            $leave = $this->leaveService->getLeaveById($id);
            
            if (!$leave) {
                Response::error('Leave request not found', 404);
                return;
            }

            // Check permissions
            $currentUser = Request::user();
            if (!RBACMiddleware::canAccessEmployee($currentUser, $leave['employee_id'])) {
                Response::error('Access denied', 403);
                return;
            }

            Response::success('Leave request retrieved successfully', $leave);
        } catch (Exception $e) {
            Response::error('Failed to retrieve leave request: ' . $e->getMessage(), 500);
        }
    }

    /**
     * Create leave request
     * POST /api/leaves
     */
    public function store(): void
    {
        AuthMiddleware::handle();

        $data = Request::getBody();
        
        // Validate required fields
        $required = ['employee_id', 'leave_type_id', 'start_date', 'end_date'];
        foreach ($required as $field) {
            if (empty($data[$field])) {
                Response::error("Field '{$field}' is required", 400);
                return;
            }
        }

        // Check permissions
        $currentUser = Request::user();
        if (!RBACMiddleware::canAccessEmployee($currentUser, $data['employee_id'])) {
            Response::error('Access denied', 403);
            return;
        }

        try {
            $leave = $this->leaveService->createLeaveRequest($data);
            
            // Send notification to manager
            $this->notificationService->sendLeaveRequestNotification($leave['id']);
            
            Response::success('Leave request created successfully', $leave, 201);
        } catch (Exception $e) {
            Response::error('Failed to create leave request: ' . $e->getMessage(), 500);
        }
    }

    /**
     * Update leave request
     * PUT /api/leaves/{id}
     */
    public function update(int $id): void
    {
        AuthMiddleware::handle();

        $data = Request::getBody();

        try {
            $leave = $this->leaveService->getLeaveById($id);
            
            if (!$leave) {
                Response::error('Leave request not found', 404);
                return;
            }

            // Check permissions
            $currentUser = Request::user();
            if (!RBACMiddleware::canAccessEmployee($currentUser, $leave['employee_id'])) {
                Response::error('Access denied', 403);
                return;
            }

            $updatedLeave = $this->leaveService->updateLeaveRequest($id, $data);
            Response::success('Leave request updated successfully', $updatedLeave);
        } catch (Exception $e) {
            Response::error('Failed to update leave request: ' . $e->getMessage(), 500);
        }
    }

    /**
     * Delete leave request
     * DELETE /api/leaves/{id}
     */
    public function destroy(int $id): void
    {
        AuthMiddleware::handle();

        try {
            $leave = $this->leaveService->getLeaveById($id);
            
            if (!$leave) {
                Response::error('Leave request not found', 404);
                return;
            }

            // Check permissions - only employee or HR can delete
            $currentUser = Request::user();
            if ($leave['employee_id'] !== $currentUser['employee_id'] && 
                !in_array($currentUser['role'], ['hr_specialist', 'hr_director', 'super_admin'])) {
                Response::error('Access denied', 403);
                return;
            }

            $result = $this->leaveService->deleteLeaveRequest($id);
            
            if (!$result) {
                Response::error('Failed to delete leave request', 500);
                return;
            }

            Response::success('Leave request deleted successfully');
        } catch (Exception $e) {
            Response::error('Failed to delete leave request: ' . $e->getMessage(), 500);
        }
    }

    /**
     * Approve leave request
     * POST /api/leaves/{id}/approve
     */
    public function approve(int $id): void
    {
        AuthMiddleware::handle();
        RBACMiddleware::departmentAccess();

        $data = Request::getBody();
        $comments = $data['comments'] ?? '';

        try {
            $leave = $this->leaveService->approveLeaveRequest($id, $comments, Request::user()['employee_id']);
            
            if (!$leave) {
                Response::error('Leave request not found', 404);
                return;
            }

            // Send approval notification
            $this->notificationService->sendLeaveApprovalNotification($id, 'approved');
            
            Response::success('Leave request approved successfully', $leave);
        } catch (Exception $e) {
            Response::error('Failed to approve leave request: ' . $e->getMessage(), 500);
        }
    }

    /**
     * Reject leave request
     * POST /api/leaves/{id}/reject
     */
    public function reject(int $id): void
    {
        AuthMiddleware::handle();
        RBACMiddleware::departmentAccess();

        $data = Request::getBody();
        $comments = $data['comments'] ?? '';

        if (empty($comments)) {
            Response::error('Comments are required for rejection', 400);
            return;
        }

        try {
            $leave = $this->leaveService->rejectLeaveRequest($id, $comments, Request::user()['employee_id']);
            
            if (!$leave) {
                Response::error('Leave request not found', 404);
                return;
            }

            // Send rejection notification
            $this->notificationService->sendLeaveApprovalNotification($id, 'rejected');
            
            Response::success('Leave request rejected successfully', $leave);
        } catch (Exception $e) {
            Response::error('Failed to reject leave request: ' . $e->getMessage(), 500);
        }
    }

    /**
     * Get my leave requests (current user)
     * GET /api/leaves/my-requests
     */
    public function myRequests(): void
    {
        AuthMiddleware::handle();
        
        $currentUser = Request::user();
        $status = $_GET['status'] ?? '';
        $year = $_GET['year'] ?? date('Y');

        try {
            $leaves = $this->leaveService->getEmployeeLeaves($currentUser['employee_id'], $status, $year);
            Response::success('Leave requests retrieved successfully', $leaves);
        } catch (Exception $e) {
            Response::error('Failed to retrieve leave requests: ' . $e->getMessage(), 500);
        }
    }

    /**
     * Get team leave requests (for managers)
     * GET /api/leaves/team
     */
    public function teamRequests(): void
    {
        AuthMiddleware::handle();
        RBACMiddleware::departmentAccess();

        $currentUser = Request::user();
        $status = $_GET['status'] ?? '';
        $startDate = $_GET['start_date'] ?? date('Y-m-01');
        $endDate = $_GET['end_date'] ?? date('Y-m-t');

        try {
            $leaves = $this->leaveService->getTeamLeaves(
                $currentUser['employee_id'],
                $status,
                $startDate,
                $endDate
            );

            Response::success('Team leave requests retrieved successfully', $leaves);
        } catch (Exception $e) {
            Response::error('Failed to retrieve team leave requests: ' . $e->getMessage(), 500);
        }
    }

    /**
     * Get leave balance
     * GET /api/leaves/balance/{employee_id}
     */
    public function balance(int $employeeId): void
    {
        AuthMiddleware::handle();

        $currentUser = Request::user();
        if (!RBACMiddleware::canAccessEmployee($currentUser, $employeeId)) {
            Response::error('Access denied', 403);
            return;
        }

        try {
            $balance = $this->leaveService->getLeaveBalance($employeeId);
            Response::success('Leave balance retrieved successfully', $balance);
        } catch (Exception $e) {
            Response::error('Failed to retrieve leave balance: ' . $e->getMessage(), 500);
        }
    }

    /**
     * Get leave types
     * GET /api/leaves/types
     */
    public function types(): void
    {
        AuthMiddleware::handle();

        try {
            $types = $this->leaveService->getLeaveTypes();
            Response::success('Leave types retrieved successfully', $types);
        } catch (Exception $e) {
            Response::error('Failed to retrieve leave types: ' . $e->getMessage(), 500);
        }
    }

    /**
     * Get leave statistics
     * GET /api/leaves/statistics
     */
    public function statistics(): void
    {
        AuthMiddleware::handle();
        RBACMiddleware::hrAccess();

        $year = $_GET['year'] ?? date('Y');
        $department = $_GET['department'] ?? '';

        try {
            $stats = $this->leaveService->getLeaveStatistics($year, $department);
            Response::success('Leave statistics retrieved successfully', $stats);
        } catch (Exception $e) {
            Response::error('Failed to retrieve leave statistics: ' . $e->getMessage(), 500);
        }
    }

    /**
     * Get leave calendar
     * GET /api/leaves/calendar
     */
    public function calendar(): void
    {
        AuthMiddleware::handle();
        RBACMiddleware::hrAccess();

        $month = (int) ($_GET['month'] ?? date('m'));
        $year = (int) ($_GET['year'] ?? date('Y'));
        $department = $_GET['department'] ?? '';

        try {
            $calendar = $this->leaveService->getLeaveCalendar($month, $year, $department);
            Response::success('Leave calendar retrieved successfully', $calendar);
        } catch (Exception $e) {
            Response::error('Failed to retrieve leave calendar: ' . $e->getMessage(), 500);
        }
    }

    /**
     * Check leave availability
     * POST /api/leaves/check-availability
     */
    public function checkAvailability(): void
    {
        AuthMiddleware::handle();

        $data = Request::getBody();
        
        $required = ['employee_id', 'start_date', 'end_date', 'leave_type_id'];
        foreach ($required as $field) {
            if (empty($data[$field])) {
                Response::error("Field '{$field}' is required", 400);
                return;
            }
        }

        try {
            $availability = $this->leaveService->checkLeaveAvailability(
                $data['employee_id'],
                $data['start_date'],
                $data['end_date'],
                $data['leave_type_id']
            );

            Response::success('Leave availability checked successfully', $availability);
        } catch (Exception $e) {
            Response::error('Failed to check leave availability: ' . $e->getMessage(), 500);
        }
    }

    /**
     * Cancel leave request
     * POST /api/leaves/{id}/cancel
     */
    public function cancel(int $id): void
    {
        AuthMiddleware::handle();

        try {
            $leave = $this->leaveService->getLeaveById($id);
            
            if (!$leave) {
                Response::error('Leave request not found', 404);
                return;
            }

            // Check permissions
            $currentUser = Request::user();
            if ($leave['employee_id'] !== $currentUser['employee_id'] && 
                !in_array($currentUser['role'], ['hr_specialist', 'hr_director', 'super_admin'])) {
                Response::error('Access denied', 403);
                return;
            }

            // Can only cancel pending or approved requests
            if (!in_array($leave['status'], ['pending', 'approved'])) {
                Response::error('Cannot cancel leave request in current status', 400);
                return;
            }

            $cancelledLeave = $this->leaveService->cancelLeaveRequest($id, Request::user()['employee_id']);
            
            // Send cancellation notification
            $this->notificationService->sendLeaveCancellationNotification($id);
            
            Response::success('Leave request cancelled successfully', $cancelledLeave);
        } catch (Exception $e) {
            Response::error('Failed to cancel leave request: ' . $e->getMessage(), 500);
        }
    }

    /**
     * Export leave data
     * GET /api/leaves/export
     */
    public function export(): void
    {
        AuthMiddleware::handle();
        RBACMiddleware::hrAccess();

        $format = $_GET['format'] ?? 'csv';
        $startDate = $_GET['start_date'] ?? date('Y-m-01');
        $endDate = $_GET['end_date'] ?? date('Y-m-t');
        $department = $_GET['department'] ?? '';
        $status = $_GET['status'] ?? '';

        try {
            $data = $this->leaveService->exportLeaves(
                $format,
                $startDate,
                $endDate,
                $department,
                $status
            );
            
            $filename = 'leaves_' . date('Y-m-d') . '.' . $format;
            
            header('Content-Type: ' . ($format === 'csv' ? 'text/csv' : 'application/vnd.ms-excel'));
            header('Content-Disposition: attachment; filename="' . $filename . '"');
            echo $data;
            exit;
        } catch (Exception $e) {
            Response::error('Export failed: ' . $e->getMessage(), 500);
        }
    }

    /**
     * Get leave policies
     * GET /api/leaves/policies
     */
    public function policies(): void
    {
        AuthMiddleware::handle();

        try {
            $policies = $this->leaveService->getLeavePolicies();
            Response::success('Leave policies retrieved successfully', $policies);
        } catch (Exception $e) {
            Response::error('Failed to retrieve leave policies: ' . $e->getMessage(), 500);
        }
    }

    /**
     * Update leave policies
     * PUT /api/leaves/policies
     */
    public function updatePolicies(): void
    {
        AuthMiddleware::handle();
        RBACMiddleware::adminAccess();

        $data = Request::getBody();

        try {
            $policies = $this->leaveService->updateLeavePolicies($data);
            Response::success('Leave policies updated successfully', $policies);
        } catch (Exception $e) {
            Response::error('Failed to update leave policies: ' . $e->getMessage(), 500);
        }
    }

    /**
     * Bulk approve leave requests
     * POST /api/leaves/bulk-approve
     */
    public function bulkApprove(): void
    {
        AuthMiddleware::handle();
        RBACMiddleware::departmentAccess();

        $data = Request::getBody();
        
        if (!isset($data['leave_ids']) || !is_array($data['leave_ids'])) {
            Response::error('Leave IDs array is required', 400);
            return;
        }

        try {
            $result = $this->leaveService->bulkApproveLeaves(
                $data['leave_ids'],
                $data['comments'] ?? '',
                Request::user()['employee_id']
            );

            // Send notifications
            foreach ($result['approved'] as $leaveId) {
                $this->notificationService->sendLeaveApprovalNotification($leaveId, 'approved');
            }

            Response::success('Leave requests approved successfully', $result);
        } catch (Exception $e) {
            Response::error('Failed to approve leave requests: ' . $e->getMessage(), 500);
        }
    }

    /**
     * Bulk reject leave requests
     * POST /api/leaves/bulk-reject
     */
    public function bulkReject(): void
    {
        AuthMiddleware::handle();
        RBACMiddleware::departmentAccess();

        $data = Request::getBody();
        
        if (!isset($data['leave_ids']) || !is_array($data['leave_ids'])) {
            Response::error('Leave IDs array is required', 400);
            return;
        }

        if (empty($data['comments'])) {
            Response::error('Comments are required for rejection', 400);
            return;
        }

        try {
            $result = $this->leaveService->bulkRejectLeaves(
                $data['leave_ids'],
                $data['comments'],
                Request::user()['employee_id']
            );

            // Send notifications
            foreach ($result['rejected'] as $leaveId) {
                $this->notificationService->sendLeaveApprovalNotification($leaveId, 'rejected');
            }

            Response::success('Leave requests rejected successfully', $result);
        } catch (Exception $e) {
            Response::error('Failed to reject leave requests: ' . $e->getMessage(), 500);
        }
    }

    /**
     * Get leave reports
     * GET /api/leaves/reports
     */
    public function reports(): void
    {
        AuthMiddleware::handle();
        RBACMiddleware::hrAccess();

        $reportType = $_GET['type'] ?? 'monthly'; // daily, weekly, monthly, yearly
        $startDate = $_GET['start_date'] ?? date('Y-m-01');
        $endDate = $_GET['end_date'] ?? date('Y-m-t');
        $department = $_GET['department'] ?? '';

        try {
            $report = $this->leaveService->getLeaveReport(
                $reportType,
                $startDate,
                $endDate,
                $department
            );

            Response::success('Leave report retrieved successfully', $report);
        } catch (Exception $e) {
            Response::error('Failed to retrieve leave report: ' . $e->getMessage(), 500);
        }
    }
}
