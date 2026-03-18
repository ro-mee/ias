<?php

namespace App\Services;

use App\Helpers\Database;
use App\Helpers\Logger;
use Exception;

class LeaveService
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /**
     * Get leave requests with pagination and filtering
     */
    public function getLeaveRequests(
        int $page = 1,
        int $limit = 20,
        string $search = '',
        string $status = '',
        string $type = '',
        string $department = '',
        string $startDate = '',
        string $endDate = ''
    ): array {
        $offset = ($page - 1) * $limit;
        
        $whereConditions = [];
        $params = [];

        // Build WHERE clause
        if (!empty($search)) {
            $whereConditions[] = "(e.first_name LIKE ? OR e.last_name LIKE ? OR e.employee_code LIKE ?)";
            $searchParam = "%{$search}%";
            $params = array_merge($params, [$searchParam, $searchParam, $searchParam]);
        }

        if (!empty($status)) {
            $whereConditions[] = "l.status = ?";
            $params[] = $status;
        }

        if (!empty($type)) {
            $whereConditions[] = "lt.name = ?";
            $params[] = $type;
        }

        if (!empty($department)) {
            $whereConditions[] = "d.name = ?";
            $params[] = $department;
        }

        if (!empty($startDate)) {
            $whereConditions[] = "l.start_date >= ?";
            $params[] = $startDate;
        }

        if (!empty($endDate)) {
            $whereConditions[] = "l.end_date <= ?";
            $params[] = $endDate;
        }

        $whereClause = !empty($whereConditions) ? 'WHERE ' . implode(' AND ', $whereConditions) : '';

        // Get total count
        $countSql = "
            SELECT COUNT(*) as total
            FROM leaves l
            LEFT JOIN employees e ON l.employee_id = e.id
            LEFT JOIN departments d ON e.department_id = d.id
            LEFT JOIN leave_types lt ON l.leave_type_id = lt.id
            {$whereClause}
        ";
        $totalResult = $this->db->query($countSql, $params);
        $total = $totalResult[0]['total'];

        // Get leave requests
        $sql = "
            SELECT 
                l.id,
                l.employee_id,
                l.leave_type_id,
                l.start_date,
                l.end_date,
                l.days_requested,
                l.days_approved,
                l.status,
                l.reason,
                l.approved_by,
                l.approved_at,
                l.rejected_by,
                l.rejected_at,
                l.rejection_reason,
                l.created_at,
                l.updated_at,
                e.employee_code,
                e.first_name,
                e.last_name,
                e.email,
                d.name as department_name,
                e.position_title,
                lt.name as leave_type_name,
                lt.color as leave_type_color,
                approver.first_name as approver_first_name,
                approver.last_name as approver_last_name,
                rejecter.first_name as rejecter_first_name,
                rejecter.last_name as rejecter_last_name
            FROM leaves l
            LEFT JOIN employees e ON l.employee_id = e.id
            LEFT JOIN departments d ON e.department_id = d.id
            LEFT JOIN leave_types lt ON l.leave_type_id = lt.id
            LEFT JOIN employees approver ON l.approved_by = approver.id
            LEFT JOIN employees rejecter ON l.rejected_by = rejecter.id
            {$whereClause}
            ORDER BY l.created_at DESC
            LIMIT ? OFFSET ?
        ";
        $params[] = $limit;
        $params[] = $offset;

        $leaves = $this->db->query($sql, $params);

        return [
            'data' => $leaves,
            'pagination' => [
                'current_page' => $page,
                'per_page' => $limit,
                'total' => $total,
                'total_pages' => ceil($total / $limit)
            ]
        ];
    }

    /**
     * Get leave request by ID
     */
    public function getLeaveById(int $id): ?array
    {
        $sql = "
            SELECT 
                l.*,
                e.employee_code,
                e.first_name,
                e.last_name,
                e.email,
                d.name as department_name,
                e.position_title,
                lt.name as leave_type_name,
                lt.color as leave_type_color,
                approver.first_name as approver_first_name,
                approver.last_name as approver_last_name,
                rejecter.first_name as rejecter_first_name,
                rejecter.last_name as rejecter_last_name
            FROM leaves l
            LEFT JOIN employees e ON l.employee_id = e.id
            LEFT JOIN departments d ON e.department_id = d.id
            LEFT JOIN leave_types lt ON l.leave_type_id = lt.id
            LEFT JOIN employees approver ON l.approved_by = approver.id
            LEFT JOIN employees rejecter ON l.rejected_by = rejecter.id
            WHERE l.id = ?
        ";

        $result = $this->db->query($sql, [$id]);
        return $result ? $result[0] : null;
    }

    /**
     * Create leave request
     */
    public function createLeaveRequest(array $data): array
    {
        $this->db->beginTransaction();

        try {
            // Calculate days requested
            $daysRequested = $this->calculateLeaveDays($data['start_date'], $data['end_date']);

            // Check leave balance
            $balance = $this->getLeaveBalanceByType($data['employee_id'], $data['leave_type_id']);
            if ($balance['available_days'] < $daysRequested) {
                throw new Exception('Insufficient leave balance');
            }

            // Check for overlapping leaves
            if ($this->hasOverlappingLeave($data['employee_id'], $data['start_date'], $data['end_date'])) {
                throw new Exception('Leave dates overlap with existing leave request');
            }

            $sql = "
                INSERT INTO leaves (
                    employee_id, leave_type_id, start_date, end_date,
                    days_requested, days_approved, status, reason,
                    created_at, updated_at
                ) VALUES (?, ?, ?, ?, ?, ?, 'pending', ?, NOW(), NOW())
            ";

            $params = [
                $data['employee_id'],
                $data['leave_type_id'],
                $data['start_date'],
                $data['end_date'],
                $daysRequested,
                $daysRequested, // Initially set to requested days
                $data['reason'] ?? ''
            ];

            $this->db->query($sql, $params);
            $leaveId = $this->db->lastInsertId();

            $this->db->commit();

            Logger::info("Leave request created: ID {$leaveId}, Employee: {$data['employee_id']}");

            return $this->getLeaveById($leaveId);
        } catch (Exception $e) {
            $this->db->rollback();
            throw $e;
        }
    }

    /**
     * Update leave request
     */
    public function updateLeaveRequest(int $id, array $data): ?array
    {
        $this->db->beginTransaction();

        try {
            $leave = $this->getLeaveById($id);
            if (!$leave) {
                throw new Exception('Leave request not found');
            }

            // Can only update pending requests
            if ($leave['status'] !== 'pending') {
                throw new Exception('Cannot update leave request in current status');
            }

            $updateFields = [];
            $params = [];

            $allowedFields = [
                'leave_type_id', 'start_date', 'end_date', 'reason'
            ];

            foreach ($allowedFields as $field) {
                if (isset($data[$field])) {
                    $updateFields[] = "{$field} = ?";
                    $params[] = $data[$field];
                }
            }

            // Recalculate days if dates changed
            if (isset($data['start_date']) || isset($data['end_date'])) {
                $startDate = $data['start_date'] ?? $leave['start_date'];
                $endDate = $data['end_date'] ?? $leave['end_date'];
                $daysRequested = $this->calculateLeaveDays($startDate, $endDate);
                
                $updateFields[] = 'days_requested = ?';
                $updateFields[] = 'days_approved = ?';
                $params[] = $daysRequested;
                $params[] = $daysRequested;
            }

            if (empty($updateFields)) {
                throw new Exception('No valid fields to update');
            }

            $updateFields[] = 'updated_at = NOW()';
            $params[] = $id;

            $sql = "UPDATE leaves SET " . implode(', ', $updateFields) . " WHERE id = ?";
            $this->db->query($sql, $params);

            $this->db->commit();

            Logger::info("Leave request updated: ID {$id}");

            return $this->getLeaveById($id);
        } catch (Exception $e) {
            $this->db->rollback();
            throw $e;
        }
    }

    /**
     * Delete leave request
     */
    public function deleteLeaveRequest(int $id): bool
    {
        $leave = $this->getLeaveById($id);
        if (!$leave) {
            return false;
        }

        // Can only delete pending requests
        if ($leave['status'] !== 'pending') {
            throw new Exception('Cannot delete leave request in current status');
        }

        $sql = "DELETE FROM leaves WHERE id = ?";
        $result = $this->db->query($sql, [$id]);
        
        if ($result) {
            Logger::info("Leave request deleted: ID {$id}");
        }

        return $result;
    }

    /**
     * Approve leave request
     */
    public function approveLeaveRequest(int $id, string $comments, int $approvedBy): ?array
    {
        $this->db->beginTransaction();

        try {
            $leave = $this->getLeaveById($id);
            if (!$leave) {
                throw new Exception('Leave request not found');
            }

            if ($leave['status'] !== 'pending') {
                throw new Exception('Leave request is not pending');
            }

            // Update leave request
            $sql = "
                UPDATE leaves 
                SET status = 'approved', approved_by = ?, approved_at = NOW(), 
                    comments = ?, updated_at = NOW()
                WHERE id = ?
            ";

            $this->db->query($sql, [$approvedBy, $comments, $id]);

            $this->db->commit();

            Logger::info("Leave request approved: ID {$id}, By: {$approvedBy}");

            return $this->getLeaveById($id);
        } catch (Exception $e) {
            $this->db->rollback();
            throw $e;
        }
    }

    /**
     * Reject leave request
     */
    public function rejectLeaveRequest(int $id, string $comments, int $rejectedBy): ?array
    {
        $this->db->beginTransaction();

        try {
            $leave = $this->getLeaveById($id);
            if (!$leave) {
                throw new Exception('Leave request not found');
            }

            if ($leave['status'] !== 'pending') {
                throw new Exception('Leave request is not pending');
            }

            // Update leave request
            $sql = "
                UPDATE leaves 
                SET status = 'rejected', rejected_by = ?, rejected_at = NOW(), 
                    rejection_reason = ?, updated_at = NOW()
                WHERE id = ?
            ";

            $this->db->query($sql, [$rejectedBy, $comments, $id]);

            $this->db->commit();

            Logger::info("Leave request rejected: ID {$id}, By: {$rejectedBy}");

            return $this->getLeaveById($id);
        } catch (Exception $e) {
            $this->db->rollback();
            throw $e;
        }
    }

    /**
     * Get employee leaves
     */
    public function getEmployeeLeaves(int $employeeId, string $status = '', int $year = null): array
    {
        $year = $year ?? date('Y');
        $whereConditions = ["employee_id = ?", "YEAR(start_date) = ?"];
        $params = [$employeeId, $year];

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
     * Get team leaves
     */
    public function getTeamLeaves(int $managerId, string $status = '', string $startDate = '', string $endDate = ''): array
    {
        $whereConditions = ["e.manager_id = ?"];
        $params = [$managerId];

        if (!empty($status)) {
            $whereConditions[] = "l.status = ?";
            $params[] = $status;
        }

        if (!empty($startDate)) {
            $whereConditions[] = "l.start_date >= ?";
            $params[] = $startDate;
        }

        if (!empty($endDate)) {
            $whereConditions[] = "l.end_date <= ?";
            $params[] = $endDate;
        }

        $whereClause = 'WHERE ' . implode(' AND ', $whereConditions);

        $sql = "
            SELECT 
                l.*,
                e.employee_code,
                e.first_name,
                e.last_name,
                d.name as department_name,
                lt.name as leave_type_name,
                lt.color as leave_type_color
            FROM leaves l
            LEFT JOIN employees e ON l.employee_id = e.id
            LEFT JOIN departments d ON e.department_id = d.id
            LEFT JOIN leave_types lt ON l.leave_type_id = lt.id
            {$whereClause}
            ORDER BY l.start_date DESC, e.last_name, e.first_name
        ";

        return $this->db->query($sql, $params);
    }

    /**
     * Get leave balance
     */
    public function getLeaveBalance(int $employeeId): array
    {
        $sql = "
            SELECT 
                lt.id,
                lt.name,
                lt.color,
                COALESCE(lb.allocated_days, 0) as allocated_days,
                COALESCE(lb.used_days, 0) as used_days,
                COALESCE(lb.allocated_days, 0) - COALESCE(lb.used_days, 0) as available_days
            FROM leave_types lt
            LEFT JOIN leave_balances lb ON lt.id = lb.leave_type_id AND lb.employee_id = ?
            WHERE lt.is_active = 1
            ORDER BY lt.name
        ";

        return $this->db->query($sql, [$employeeId]);
    }

    /**
     * Get leave types
     */
    public function getLeaveTypes(): array
    {
        $sql = "
            SELECT * FROM leave_types 
            WHERE is_active = 1 
            ORDER BY name
        ";

        return $this->db->query($sql);
    }

    /**
     * Get leave statistics
     */
    public function getLeaveStatistics(int $year, string $department = ''): array
    {
        $whereConditions = ["YEAR(l.start_date) = ?"];
        $params = [$year];

        if (!empty($department)) {
            $whereConditions[] = "d.name = ?";
            $params[] = $department;
        }

        $whereClause = 'WHERE ' . implode(' AND ', $whereConditions);

        $sql = "
            SELECT 
                COUNT(*) as total_requests,
                COUNT(CASE WHEN l.status = 'pending' THEN 1 END) as pending_requests,
                COUNT(CASE WHEN l.status = 'approved' THEN 1 END) as approved_requests,
                COUNT(CASE WHEN l.status = 'rejected' THEN 1 END) as rejected_requests,
                COUNT(CASE WHEN l.status = 'cancelled' THEN 1 END) as cancelled_requests,
                SUM(l.days_requested) as total_days_requested,
                SUM(l.days_approved) as total_days_approved,
                COUNT(DISTINCT l.employee_id) as unique_employees
            FROM leaves l
            LEFT JOIN employees e ON l.employee_id = e.id
            LEFT JOIN departments d ON e.department_id = d.id
            {$whereClause}
        ";

        $result = $this->db->query($sql, $params);
        $stats = $result[0];

        // Get monthly breakdown
        $monthlySql = "
            SELECT 
                MONTH(l.start_date) as month,
                COUNT(*) as total_requests,
                COUNT(CASE WHEN l.status = 'approved' THEN 1 END) as approved_requests,
                SUM(l.days_approved) as total_days
            FROM leaves l
            LEFT JOIN employees e ON l.employee_id = e.id
            LEFT JOIN departments d ON e.department_id = d.id
            {$whereClause}
            GROUP BY MONTH(l.start_date)
            ORDER BY month
        ";

        $stats['monthly_breakdown'] = $this->db->query($monthlySql, $params);

        // Get leave type breakdown
        $typeSql = "
            SELECT 
                lt.name as leave_type,
                COUNT(*) as total_requests,
                COUNT(CASE WHEN l.status = 'approved' THEN 1 END) as approved_requests,
                SUM(l.days_approved) as total_days
            FROM leaves l
            LEFT JOIN employees e ON l.employee_id = e.id
            LEFT JOIN departments d ON e.department_id = d.id
            LEFT JOIN leave_types lt ON l.leave_type_id = lt.id
            {$whereClause}
            GROUP BY lt.id, lt.name
            ORDER BY total_requests DESC
        ";

        $stats['type_breakdown'] = $this->db->query($typeSql, $params);

        return $stats;
    }

    /**
     * Get leave calendar
     */
    public function getLeaveCalendar(int $month, int $year, string $department = ''): array
    {
        $startDate = date('Y-m-01', mktime(0, 0, 0, $month, 1, $year));
        $endDate = date('Y-m-t', mktime(0, 0, 0, $month, 1, $year));

        $whereConditions = ["l.status = 'approved'", "l.start_date <= ?", "l.end_date >= ?"];
        $params = [$endDate, $startDate];

        if (!empty($department)) {
            $whereConditions[] = "d.name = ?";
            $params[] = $department;
        }

        $whereClause = 'WHERE ' . implode(' AND ', $whereConditions);

        $sql = "
            SELECT 
                l.id,
                l.employee_id,
                l.start_date,
                l.end_date,
                l.days_approved,
                e.first_name,
                e.last_name,
                d.name as department,
                lt.name as leave_type,
                lt.color as leave_type_color
            FROM leaves l
            LEFT JOIN employees e ON l.employee_id = e.id
            LEFT JOIN departments d ON e.department_id = d.id
            LEFT JOIN leave_types lt ON l.leave_type_id = lt.id
            {$whereClause}
            ORDER BY l.start_date, e.last_name, e.first_name
        ";

        return $this->db->query($sql, $params);
    }

    /**
     * Check leave availability
     */
    public function checkLeaveAvailability(int $employeeId, string $startDate, string $endDate, int $leaveTypeId): array
    {
        $daysRequested = $this->calculateLeaveDays($startDate, $endDate);
        
        // Check balance
        $balance = $this->getLeaveBalanceByType($employeeId, $leaveTypeId);
        
        // Check overlapping leaves
        $overlapping = $this->hasOverlappingLeave($employeeId, $startDate, $endDate);
        
        // Check team availability
        $teamOnLeave = $this->getTeamOnLeave($employeeId, $startDate, $endDate);

        return [
            'available' => $balance['available_days'] >= $daysRequested && !$overlapping,
            'balance_available' => $balance['available_days'],
            'days_requested' => $daysRequested,
            'overlapping_leaves' => $overlapping,
            'team_on_leave' => $teamOnLeave,
            'recommendations' => $this->getLeaveRecommendations($balance, $daysRequested, $overlapping, $teamOnLeave)
        ];
    }

    /**
     * Cancel leave request
     */
    public function cancelLeaveRequest(int $id, int $cancelledBy): ?array
    {
        $this->db->beginTransaction();

        try {
            $leave = $this->getLeaveById($id);
            if (!$leave) {
                throw new Exception('Leave request not found');
            }

            if (!in_array($leave['status'], ['pending', 'approved'])) {
                throw new Exception('Cannot cancel leave request in current status');
            }

            $sql = "
                UPDATE leaves 
                SET status = 'cancelled', cancelled_by = ?, cancelled_at = NOW(), updated_at = NOW()
                WHERE id = ?
            ";

            $this->db->query($sql, [$cancelledBy, $id]);

            $this->db->commit();

            Logger::info("Leave request cancelled: ID {$id}, By: {$cancelledBy}");

            return $this->getLeaveById($id);
        } catch (Exception $e) {
            $this->db->rollback();
            throw $e;
        }
    }

    /**
     * Export leaves
     */
    public function exportLeaves(
        string $format = 'csv',
        string $startDate = '',
        string $endDate = '',
        string $department = '',
        string $status = ''
    ): string {
        $whereConditions = ["l.start_date BETWEEN ? AND ?"];
        $params = [$startDate, $endDate];

        if (!empty($department)) {
            $whereConditions[] = "d.name = ?";
            $params[] = $department;
        }

        if (!empty($status)) {
            $whereConditions[] = "l.status = ?";
            $params[] = $status;
        }

        $whereClause = 'WHERE ' . implode(' AND ', $whereConditions);

        $sql = "
            SELECT 
                e.employee_code,
                e.first_name,
                e.last_name,
                d.name as department,
                e.position_title,
                lt.name as leave_type,
                l.start_date,
                l.end_date,
                l.days_requested,
                l.days_approved,
                l.status,
                l.reason,
                l.approved_at,
                l.rejected_at,
                l.created_at
            FROM leaves l
            LEFT JOIN employees e ON l.employee_id = e.id
            LEFT JOIN departments d ON e.department_id = d.id
            LEFT JOIN leave_types lt ON l.leave_type_id = lt.id
            {$whereClause}
            ORDER BY l.start_date DESC, e.last_name, e.first_name
        ";

        $leaves = $this->db->query($sql, $params);

        if ($format === 'csv') {
            return $this->arrayToCsv($leaves);
        } else {
            return $this->arrayToExcel($leaves);
        }
    }

    /**
     * Get leave policies
     */
    public function getLeavePolicies(): array
    {
        $sql = "
            SELECT * FROM leave_policies 
            WHERE is_active = 1 
            ORDER BY created_at DESC
        ";

        $result = $this->db->query($sql);
        return $result ? $result[0] : [];
    }

    /**
     * Update leave policies
     */
    public function updateLeavePolicies(array $data): array
    {
        $this->db->beginTransaction();

        try {
            // Deactivate existing policies
            $this->db->query("UPDATE leave_policies SET is_active = 0");

            // Insert new policy
            $sql = "
                INSERT INTO leave_policies (
                    annual_leave_days, sick_leave_days, maternity_leave_days,
                    paternity_leave_days, unpaid_leave_allowed, advance_notice_days,
                    max_consecutive_days, carry_forward_days, carry_forward_expiry,
                    is_active, created_at, updated_at
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1, NOW(), NOW())
            ";

            $this->db->query($sql, [
                $data['annual_leave_days'] ?? 21,
                $data['sick_leave_days'] ?? 10,
                $data['maternity_leave_days'] ?? 90,
                $data['paternity_leave_days'] ?? 14,
                $data['unpaid_leave_allowed'] ?? true,
                $data['advance_notice_days'] ?? 7,
                $data['max_consecutive_days'] ?? 30,
                $data['carry_forward_days'] ?? 10,
                $data['carry_forward_expiry'] ?? 90
            ]);

            $this->db->commit();

            Logger::info("Leave policies updated");

            return $this->getLeavePolicies();
        } catch (Exception $e) {
            $this->db->rollback();
            throw $e;
        }
    }

    /**
     * Bulk approve leaves
     */
    public function bulkApproveLeaves(array $leaveIds, string $comments, int $approvedBy): array
    {
        $this->db->beginTransaction();

        try {
            $approved = [];
            $failed = [];

            foreach ($leaveIds as $leaveId) {
                try {
                    $this->approveLeaveRequest($leaveId, $comments, $approvedBy);
                    $approved[] = $leaveId;
                } catch (Exception $e) {
                    $failed[] = [
                        'leave_id' => $leaveId,
                        'error' => $e->getMessage()
                    ];
                }
            }

            $this->db->commit();

            Logger::info("Bulk leave approval: " . count($approved) . " successful, " . count($failed) . " failed");

            return [
                'approved' => $approved,
                'failed' => $failed
            ];
        } catch (Exception $e) {
            $this->db->rollback();
            throw $e;
        }
    }

    /**
     * Bulk reject leaves
     */
    public function bulkRejectLeaves(array $leaveIds, string $comments, int $rejectedBy): array
    {
        $this->db->beginTransaction();

        try {
            $rejected = [];
            $failed = [];

            foreach ($leaveIds as $leaveId) {
                try {
                    $this->rejectLeaveRequest($leaveId, $comments, $rejectedBy);
                    $rejected[] = $leaveId;
                } catch (Exception $e) {
                    $failed[] = [
                        'leave_id' => $leaveId,
                        'error' => $e->getMessage()
                    ];
                }
            }

            $this->db->commit();

            Logger::info("Bulk leave rejection: " . count($rejected) . " successful, " . count($failed) . " failed");

            return [
                'rejected' => $rejected,
                'failed' => $failed
            ];
        } catch (Exception $e) {
            $this->db->rollback();
            throw $e;
        }
    }

    /**
     * Get leave report
     */
    public function getLeaveReport(string $reportType, string $startDate, string $endDate, string $department = ''): array
    {
        $whereConditions = ["l.start_date BETWEEN ? AND ?"];
        $params = [$startDate, $endDate];

        if (!empty($department)) {
            $whereConditions[] = "d.name = ?";
            $params[] = $department;
        }

        $whereClause = 'WHERE ' . implode(' AND ', $whereConditions);

        switch ($reportType) {
            case 'daily':
                $groupBy = 'DATE(l.start_date)';
                break;
            case 'weekly':
                $groupBy = 'YEARWEEK(l.start_date, 1)';
                break;
            case 'monthly':
                $groupBy = 'DATE_FORMAT(l.start_date, "%Y-%m")';
                break;
            case 'yearly':
                $groupBy = 'YEAR(l.start_date)';
                break;
            default:
                $groupBy = 'DATE(l.start_date)';
        }

        $sql = "
            SELECT 
                {$groupBy} as period,
                COUNT(*) as total_requests,
                COUNT(CASE WHEN l.status = 'pending' THEN 1 END) as pending_requests,
                COUNT(CASE WHEN l.status = 'approved' THEN 1 END) as approved_requests,
                COUNT(CASE WHEN l.status = 'rejected' THEN 1 END) as rejected_requests,
                COUNT(CASE WHEN l.status = 'cancelled' THEN 1 END) as cancelled_requests,
                SUM(l.days_requested) as total_days_requested,
                SUM(l.days_approved) as total_days_approved,
                COUNT(DISTINCT l.employee_id) as unique_employees
            FROM leaves l
            LEFT JOIN employees e ON l.employee_id = e.id
            LEFT JOIN departments d ON e.department_id = d.id
            {$whereClause}
            GROUP BY {$groupBy}
            ORDER BY period DESC
        ";

        return $this->db->query($sql, $params);
    }

    // Private helper methods

    private function calculateLeaveDays(string $startDate, string $endDate): float
    {
        $start = new \DateTime($startDate);
        $end = new \DateTime($endDate);
        
        // Include both start and end dates
        $interval = $start->diff($end);
        $days = $interval->days + 1;
        
        // Exclude weekends
        $period = new \DatePeriod($start, new \DateInterval('P1D'), $end->modify('+1 day'));
        $workingDays = 0;
        
        foreach ($period as $day) {
            if ($day->format('N') < 6) { // Monday to Friday
                $workingDays++;
            }
        }
        
        return $workingDays;
    }

    private function hasOverlappingLeave(int $employeeId, string $startDate, string $endDate): bool
    {
        $sql = "
            SELECT COUNT(*) as count
            FROM leaves
            WHERE employee_id = ? 
            AND status IN ('pending', 'approved')
            AND (
                (start_date <= ? AND end_date >= ?)
            )
        ";

        $result = $this->db->query($sql, [$employeeId, $startDate, $endDate]);
        return $result[0]['count'] > 0;
    }

    private function getLeaveBalanceByType(int $employeeId, int $leaveTypeId): array
    {
        $sql = "
            SELECT 
                COALESCE(lb.allocated_days, 0) as allocated_days,
                COALESCE(lb.used_days, 0) as used_days,
                COALESCE(lb.allocated_days, 0) - COALESCE(lb.used_days, 0) as available_days
            FROM leave_balances lb
            WHERE lb.employee_id = ? AND lb.leave_type_id = ?
        ";

        $result = $this->db->query($sql, [$employeeId, $leaveTypeId]);
        
        if ($result) {
            return $result[0];
        }

        // Get default allocation from leave type
        $typeSql = "SELECT default_days FROM leave_types WHERE id = ?";
        $typeResult = $this->db->query($typeSql, [$leaveTypeId]);
        
        if ($typeResult) {
            return [
                'allocated_days' => $typeResult[0]['default_days'],
                'used_days' => 0,
                'available_days' => $typeResult[0]['default_days']
            ];
        }

        return ['allocated_days' => 0, 'used_days' => 0, 'available_days' => 0];
    }

    private function getTeamOnLeave(int $employeeId, string $startDate, string $endDate): array
    {
        $sql = "
            SELECT 
                e.first_name,
                e.last_name,
                d.name as department,
                lt.name as leave_type
            FROM leaves l
            LEFT JOIN employees e ON l.employee_id = e.id
            LEFT JOIN departments d ON e.department_id = d.id
            LEFT JOIN leave_types lt ON l.leave_type_id = lt.id
            WHERE e.manager_id = ? 
            AND l.status = 'approved'
            AND (
                (l.start_date <= ? AND l.end_date >= ?)
            )
            ORDER BY l.start_date
        ";

        return $this->db->query($sql, [$employeeId, $endDate, $startDate]);
    }

    private function getLeaveRecommendations(array $balance, float $daysRequested, bool $overlapping, array $teamOnLeave): array
    {
        $recommendations = [];

        if ($balance['available_days'] < $daysRequested) {
            $recommendations[] = "Insufficient balance. You have {$balance['available_days']} days available but requested {$daysRequested} days.";
        }

        if ($overlapping) {
            $recommendations[] = "Leave dates overlap with existing leave request.";
        }

        if (!empty($teamOnLeave)) {
            $teamCount = count($teamOnLeave);
            $recommendations[] = "{$teamCount} team member(s) will be on leave during this period.";
        }

        return $recommendations;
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
        return $this->arrayToCsv($data);
    }
}
