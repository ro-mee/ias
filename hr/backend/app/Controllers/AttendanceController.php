<?php

namespace App\Controllers;

use App\Services\AttendanceService;
use App\Services\NotificationService;
use App\Middleware\AuthMiddleware;
use App\Middleware\RBACMiddleware;
use App\Helpers\Request;
use App\Helpers\Response;
use Exception;

class AttendanceController
{
    private AttendanceService $attendanceService;
    private NotificationService $notificationService;

    public function __construct()
    {
        $this->attendanceService = new AttendanceService();
        $this->notificationService = new NotificationService();
    }

    /**
     * Get attendance records with pagination and filtering
     * GET /api/attendance
     */
    public function index(): void
    {
        AuthMiddleware::handle();
        RBACMiddleware::hrAccess();

        $page = (int) ($_GET['page'] ?? 1);
        $limit = (int) ($_GET['limit'] ?? 20);
        $search = $_GET['search'] ?? '';
        $department = $_GET['department'] ?? '';
        $status = $_GET['status'] ?? '';
        $startDate = $_GET['start_date'] ?? date('Y-m-01');
        $endDate = $_GET['end_date'] ?? date('Y-m-t');

        try {
            $result = $this->attendanceService->getAttendanceRecords(
                $page,
                $limit,
                $search,
                $department,
                $status,
                $startDate,
                $endDate
            );

            Response::success('Attendance records retrieved successfully', $result);
        } catch (Exception $e) {
            Response::error('Failed to retrieve attendance records: ' . $e->getMessage(), 500);
        }
    }

    /**
     * Get attendance record by ID
     * GET /api/attendance/{id}
     */
    public function show(int $id): void
    {
        AuthMiddleware::handle();

        try {
            $attendance = $this->attendanceService->getAttendanceById($id);
            
            if (!$attendance) {
                Response::error('Attendance record not found', 404);
                return;
            }

            // Check permissions
            $currentUser = Request::user();
            if (!RBACMiddleware::canAccessEmployee($currentUser, $attendance['employee_id'])) {
                Response::error('Access denied', 403);
                return;
            }

            Response::success('Attendance record retrieved successfully', $attendance);
        } catch (Exception $e) {
            Response::error('Failed to retrieve attendance record: ' . $e->getMessage(), 500);
        }
    }

    /**
     * Create attendance record
     * POST /api/attendance
     */
    public function store(): void
    {
        AuthMiddleware::handle();
        RBACMiddleware::hrAccess();

        $data = Request::getBody();
        
        // Validate required fields
        $required = ['employee_id', 'date'];
        foreach ($required as $field) {
            if (empty($data[$field])) {
                Response::error("Field '{$field}' is required", 400);
                return;
            }
        }

        try {
            $attendance = $this->attendanceService->createAttendanceRecord($data);
            Response::success('Attendance record created successfully', $attendance, 201);
        } catch (Exception $e) {
            Response::error('Failed to create attendance record: ' . $e->getMessage(), 500);
        }
    }

    /**
     * Update attendance record
     * PUT /api/attendance/{id}
     */
    public function update(int $id): void
    {
        AuthMiddleware::handle();
        RBACMiddleware::hrAccess();

        $data = Request::getBody();

        try {
            $attendance = $this->attendanceService->updateAttendanceRecord($id, $data);
            
            if (!$attendance) {
                Response::error('Attendance record not found', 404);
                return;
            }

            Response::success('Attendance record updated successfully', $attendance);
        } catch (Exception $e) {
            Response::error('Failed to update attendance record: ' . $e->getMessage(), 500);
        }
    }

    /**
     * Delete attendance record
     * DELETE /api/attendance/{id}
     */
    public function destroy(int $id): void
    {
        AuthMiddleware::handle();
        RBACMiddleware::adminAccess();

        try {
            $result = $this->attendanceService->deleteAttendanceRecord($id);
            
            if (!$result) {
                Response::error('Attendance record not found', 404);
                return;
            }

            Response::success('Attendance record deleted successfully');
        } catch (Exception $e) {
            Response::error('Failed to delete attendance record: ' . $e->getMessage(), 500);
        }
    }

    /**
     * Check in employee
     * POST /api/attendance/check-in
     */
    public function checkIn(): void
    {
        AuthMiddleware::handle();

        $data = Request::getBody();
        $employeeId = $data['employee_id'] ?? Request::user()['employee_id'];
        $checkInTime = $data['check_in_time'] ?? date('Y-m-d H:i:s');
        $location = $data['location'] ?? '';
        $notes = $data['notes'] ?? '';

        try {
            $attendance = $this->attendanceService->checkIn(
                $employeeId,
                $checkInTime,
                $location,
                $notes
            );

            Response::success('Check-in successful', $attendance);
        } catch (Exception $e) {
            Response::error('Check-in failed: ' . $e->getMessage(), 500);
        }
    }

    /**
     * Check out employee
     * POST /api/attendance/check-out
     */
    public function checkOut(): void
    {
        AuthMiddleware::handle();

        $data = Request::getBody();
        $employeeId = $data['employee_id'] ?? Request::user()['employee_id'];
        $checkOutTime = $data['check_out_time'] ?? date('Y-m-d H:i:s');
        $notes = $data['notes'] ?? '';

        try {
            $attendance = $this->attendanceService->checkOut(
                $employeeId,
                $checkOutTime,
                $notes
            );

            Response::success('Check-out successful', $attendance);
        } catch (Exception $e) {
            Response::error('Check-out failed: ' . $e->getMessage(), 500);
        }
    }

    /**
     * Get my attendance (current user)
     * GET /api/attendance/my-records
     */
    public function myAttendance(): void
    {
        AuthMiddleware::handle();
        
        $currentUser = Request::user();
        $startDate = $_GET['start_date'] ?? date('Y-m-01');
        $endDate = $_GET['end_date'] ?? date('Y-m-t');

        try {
            $attendance = $this->attendanceService->getEmployeeAttendance(
                $currentUser['employee_id'],
                $startDate,
                $endDate
            );

            Response::success('Attendance records retrieved successfully', $attendance);
        } catch (Exception $e) {
            Response::error('Failed to retrieve attendance records: ' . $e->getMessage(), 500);
        }
    }

    /**
     * Get team attendance (for managers)
     * GET /api/attendance/team
     */
    public function teamAttendance(): void
    {
        AuthMiddleware::handle();
        RBACMiddleware::departmentAccess();

        $currentUser = Request::user();
        $startDate = $_GET['start_date'] ?? date('Y-m-01');
        $endDate = $_GET['end_date'] ?? date('Y-m-t');

        try {
            $attendance = $this->attendanceService->getTeamAttendance(
                $currentUser['employee_id'],
                $startDate,
                $endDate
            );

            Response::success('Team attendance retrieved successfully', $attendance);
        } catch (Exception $e) {
            Response::error('Failed to retrieve team attendance: ' . $e->getMessage(), 500);
        }
    }

    /**
     * Get attendance summary
     * GET /api/attendance/summary
     */
    public function summary(): void
    {
        AuthMiddleware::handle();
        RBACMiddleware::hrAccess();

        $startDate = $_GET['start_date'] ?? date('Y-m-01');
        $endDate = $_GET['end_date'] ?? date('Y-m-t');
        $department = $_GET['department'] ?? '';

        try {
            $summary = $this->attendanceService->getAttendanceSummary(
                $startDate,
                $endDate,
                $department
            );

            Response::success('Attendance summary retrieved successfully', $summary);
        } catch (Exception $e) {
            Response::error('Failed to retrieve attendance summary: ' . $e->getMessage(), 500);
        }
    }

    /**
     * Get attendance statistics
     * GET /api/attendance/statistics
     */
    public function statistics(): void
    {
        AuthMiddleware::handle();
        RBACMiddleware::hrAccess();

        $period = $_GET['period'] ?? 'month'; // week, month, quarter, year
        $department = $_GET['department'] ?? '';

        try {
            $stats = $this->attendanceService->getAttendanceStatistics($period, $department);
            Response::success('Attendance statistics retrieved successfully', $stats);
        } catch (Exception $e) {
            Response::error('Failed to retrieve attendance statistics: ' . $e->getMessage(), 500);
        }
    }

    /**
     * Get attendance anomalies
     * GET /api/attendance/anomalies
     */
    public function anomalies(): void
    {
        AuthMiddleware::handle();
        RBACMiddleware::hrAccess();

        $startDate = $_GET['start_date'] ?? date('Y-m-01');
        $endDate = $_GET['end_date'] ?? date('Y-m-t');
        $type = $_GET['type'] ?? 'all'; // all, late, early, absent, overtime

        try {
            $anomalies = $this->attendanceService->getAttendanceAnomalies(
                $startDate,
                $endDate,
                $type
            );

            Response::success('Attendance anomalies retrieved successfully', $anomalies);
        } catch (Exception $e) {
            Response::error('Failed to retrieve attendance anomalies: ' . $e->getMessage(), 500);
        }
    }

    /**
     * Process attendance adjustments
     * POST /api/attendance/adjustments
     */
    public function processAdjustments(): void
    {
        AuthMiddleware::handle();
        RBACMiddleware::hrAccess();

        $data = Request::getBody();
        
        if (!isset($data['adjustments']) || !is_array($data['adjustments'])) {
            Response::error('Adjustments array is required', 400);
            return;
        }

        try {
            $result = $this->attendanceService->processAttendanceAdjustments(
                $data['adjustments'],
                $data['reason'] ?? '',
                Request::user()['employee_id']
            );

            Response::success('Attendance adjustments processed successfully', $result);
        } catch (Exception $e) {
            Response::error('Failed to process attendance adjustments: ' . $e->getMessage(), 500);
        }
    }

    /**
     * Get attendance calendar
     * GET /api/attendance/calendar
     */
    public function calendar(): void
    {
        AuthMiddleware::handle();
        RBACMiddleware::hrAccess();

        $month = (int) ($_GET['month'] ?? date('m'));
        $year = (int) ($_GET['year'] ?? date('Y'));
        $department = $_GET['department'] ?? '';

        try {
            $calendar = $this->attendanceService->getAttendanceCalendar(
                $month,
                $year,
                $department
            );

            Response::success('Attendance calendar retrieved successfully', $calendar);
        } catch (Exception $e) {
            Response::error('Failed to retrieve attendance calendar: ' . $e->getMessage(), 500);
        }
    }

    /**
     * Export attendance data
     * GET /api/attendance/export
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
            $data = $this->attendanceService->exportAttendance(
                $format,
                $startDate,
                $endDate,
                $department,
                $status
            );
            
            $filename = 'attendance_' . date('Y-m-d') . '.' . $format;
            
            header('Content-Type: ' . ($format === 'csv' ? 'text/csv' : 'application/vnd.ms-excel'));
            header('Content-Disposition: attachment; filename="' . $filename . '"');
            echo $data;
            exit;
        } catch (Exception $e) {
            Response::error('Export failed: ' . $e->getMessage(), 500);
        }
    }

    /**
     * Get attendance reports
     * GET /api/attendance/reports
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
            $report = $this->attendanceService->getAttendanceReport(
                $reportType,
                $startDate,
                $endDate,
                $department
            );

            Response::success('Attendance report retrieved successfully', $report);
        } catch (Exception $e) {
            Response::error('Failed to retrieve attendance report: ' . $e->getMessage(), 500);
        }
    }

    /**
     * Bulk check in/out
     * POST /api/attendance/bulk
     */
    public function bulkCheckInOut(): void
    {
        AuthMiddleware::handle();
        RBACMiddleware::hrAccess();

        $data = Request::getBody();
        
        if (!isset($data['records']) || !is_array($data['records'])) {
            Response::error('Records array is required', 400);
            return;
        }

        try {
            $result = $this->attendanceService->bulkCheckInOut($data['records']);
            Response::success('Bulk check in/out processed successfully', $result);
        } catch (Exception $e) {
            Response::error('Bulk check in/out failed: ' . $e->getMessage(), 500);
        }
    }

    /**
     * Get attendance by employee
     * GET /api/attendance/employee/{id}
     */
    public function byEmployee(int $id): void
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
            $attendance = $this->attendanceService->getEmployeeAttendance(
                $id,
                $startDate,
                $endDate
            );

            Response::success('Employee attendance retrieved successfully', $attendance);
        } catch (Exception $e) {
            Response::error('Failed to retrieve employee attendance: ' . $e->getMessage(), 500);
        }
    }

    /**
     * Get attendance policies
     * GET /api/attendance/policies
     */
    public function policies(): void
    {
        AuthMiddleware::handle();

        try {
            $policies = $this->attendanceService->getAttendancePolicies();
            Response::success('Attendance policies retrieved successfully', $policies);
        } catch (Exception $e) {
            Response::error('Failed to retrieve attendance policies: ' . $e->getMessage(), 500);
        }
    }

    /**
     * Update attendance policies
     * PUT /api/attendance/policies
     */
    public function updatePolicies(): void
    {
        AuthMiddleware::handle();
        RBACMiddleware::adminAccess();

        $data = Request::getBody();

        try {
            $policies = $this->attendanceService->updateAttendancePolicies($data);
            Response::success('Attendance policies updated successfully', $policies);
        } catch (Exception $e) {
            Response::error('Failed to update attendance policies: ' . $e->getMessage(), 500);
        }
    }
}
