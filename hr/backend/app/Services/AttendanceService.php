<?php

namespace App\Services;

use App\Helpers\Database;
use App\Helpers\Logger;
use Exception;

class AttendanceService
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /**
     * Get attendance records with pagination and filtering
     */
    public function getAttendanceRecords(
        int $page = 1,
        int $limit = 20,
        string $search = '',
        string $department = '',
        string $status = '',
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

        if (!empty($department)) {
            $whereConditions[] = "d.name = ?";
            $params[] = $department;
        }

        if (!empty($status)) {
            $whereConditions[] = "a.status = ?";
            $params[] = $status;
        }

        if (!empty($startDate)) {
            $whereConditions[] = "a.date >= ?";
            $params[] = $startDate;
        }

        if (!empty($endDate)) {
            $whereConditions[] = "a.date <= ?";
            $params[] = $endDate;
        }

        $whereClause = !empty($whereConditions) ? 'WHERE ' . implode(' AND ', $whereConditions) : '';

        // Get total count
        $countSql = "
            SELECT COUNT(*) as total
            FROM attendance a
            LEFT JOIN employees e ON a.employee_id = e.id
            LEFT JOIN departments d ON e.department_id = d.id
            {$whereClause}
        ";
        $totalResult = $this->db->query($countSql, $params);
        $total = $totalResult[0]['total'];

        // Get attendance records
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
                a.location,
                a.created_at,
                a.updated_at,
                e.id as employee_id,
                e.employee_code,
                e.first_name,
                e.last_name,
                e.email,
                d.name as department_name,
                e.position_title
            FROM attendance a
            LEFT JOIN employees e ON a.employee_id = e.id
            LEFT JOIN departments d ON e.department_id = d.id
            {$whereClause}
            ORDER BY a.date DESC, e.last_name, e.first_name
            LIMIT ? OFFSET ?
        ";
        $params[] = $limit;
        $params[] = $offset;

        $attendance = $this->db->query($sql, $params);

        return [
            'data' => $attendance,
            'pagination' => [
                'current_page' => $page,
                'per_page' => $limit,
                'total' => $total,
                'total_pages' => ceil($total / $limit)
            ]
        ];
    }

    /**
     * Get attendance record by ID
     */
    public function getAttendanceById(int $id): ?array
    {
        $sql = "
            SELECT 
                a.*,
                e.employee_code,
                e.first_name,
                e.last_name,
                e.email,
                d.name as department_name,
                e.position_title
            FROM attendance a
            LEFT JOIN employees e ON a.employee_id = e.id
            LEFT JOIN departments d ON e.department_id = d.id
            WHERE a.id = ?
        ";

        $result = $this->db->query($sql, [$id]);
        return $result ? $result[0] : null;
    }

    /**
     * Create attendance record
     */
    public function createAttendanceRecord(array $data): array
    {
        $this->db->beginTransaction();

        try {
            $sql = "
                INSERT INTO attendance (
                    employee_id, date, check_in_time, check_out_time,
                    break_duration, working_hours, status, notes, location,
                    created_at, updated_at
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), NOW())
            ";

            $params = [
                $data['employee_id'],
                $data['date'],
                $data['check_in_time'] ?? null,
                $data['check_out_time'] ?? null,
                $data['break_duration'] ?? 0,
                $data['working_hours'] ?? 0,
                $data['status'] ?? 'present',
                $data['notes'] ?? null,
                $data['location'] ?? null
            ];

            $this->db->query($sql, $params);
            $attendanceId = $this->db->lastInsertId();

            $this->db->commit();

            Logger::info("Attendance record created: ID {$attendanceId}, Employee: {$data['employee_id']}");

            return $this->getAttendanceById($attendanceId);
        } catch (Exception $e) {
            $this->db->rollback();
            throw $e;
        }
    }

    /**
     * Update attendance record
     */
    public function updateAttendanceRecord(int $id, array $data): ?array
    {
        $this->db->beginTransaction();

        try {
            $updateFields = [];
            $params = [];

            $allowedFields = [
                'check_in_time', 'check_out_time', 'break_duration',
                'working_hours', 'status', 'notes', 'location'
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

            $sql = "UPDATE attendance SET " . implode(', ', $updateFields) . " WHERE id = ?";
            $this->db->query($sql, $params);

            $this->db->commit();

            Logger::info("Attendance record updated: ID {$id}");

            return $this->getAttendanceById($id);
        } catch (Exception $e) {
            $this->db->rollback();
            throw $e;
        }
    }

    /**
     * Delete attendance record
     */
    public function deleteAttendanceRecord(int $id): bool
    {
        $sql = "DELETE FROM attendance WHERE id = ?";
        $result = $this->db->query($sql, [$id]);
        
        if ($result) {
            Logger::info("Attendance record deleted: ID {$id}");
        }

        return $result;
    }

    /**
     * Check in employee
     */
    public function checkIn(int $employeeId, string $checkInTime, string $location = '', string $notes = ''): array
    {
        $date = date('Y-m-d', strtotime($checkInTime));
        
        // Check if already checked in today
        $existingSql = "
            SELECT id FROM attendance 
            WHERE employee_id = ? AND date = ? 
            AND check_in_time IS NOT NULL
        ";
        $existing = $this->db->query($existingSql, [$employeeId, $date]);
        
        if ($existing) {
            throw new Exception('Employee already checked in today');
        }

        $this->db->beginTransaction();

        try {
            $sql = "
                INSERT INTO attendance (
                    employee_id, date, check_in_time, status, location, notes, created_at, updated_at
                ) VALUES (?, ?, ?, 'present', ?, ?, NOW(), NOW())
                ON DUPLICATE KEY UPDATE
                check_in_time = VALUES(check_in_time),
                location = VALUES(location),
                notes = VALUES(notes),
                status = 'present',
                updated_at = NOW()
            ";

            $this->db->query($sql, [$employeeId, $date, $checkInTime, $location, $notes]);
            $attendanceId = $this->db->lastInsertId();

            $this->db->commit();

            Logger::info("Employee checked in: ID {$employeeId}, Time: {$checkInTime}");

            return $this->getAttendanceById($attendanceId);
        } catch (Exception $e) {
            $this->db->rollback();
            throw $e;
        }
    }

    /**
     * Check out employee
     */
    public function checkOut(int $employeeId, string $checkOutTime, string $notes = ''): array
    {
        $date = date('Y-m-d', strtotime($checkOutTime));
        
        // Get today's attendance record
        $sql = "
            SELECT id, check_in_time FROM attendance 
            WHERE employee_id = ? AND date = ?
        ";
        $result = $this->db->query($sql, [$employeeId, $date]);
        
        if (!$result) {
            throw new Exception('No check-in record found for today');
        }

        $attendance = $result[0];
        $checkInTime = $attendance['check_in_time'];
        
        // Calculate working hours
        $workingHours = $this->calculateWorkingHours($checkInTime, $checkOutTime);

        $this->db->beginTransaction();

        try {
            $updateSql = "
                UPDATE attendance 
                SET check_out_time = ?, working_hours = ?, notes = ?, updated_at = NOW()
                WHERE id = ?
            ";

            $this->db->query($updateSql, [$checkOutTime, $workingHours, $notes, $attendance['id']]);
            
            $this->db->commit();

            Logger::info("Employee checked out: ID {$employeeId}, Time: {$checkOutTime}, Hours: {$workingHours}");

            return $this->getAttendanceById($attendance['id']);
        } catch (Exception $e) {
            $this->db->rollback();
            throw $e;
        }
    }

    /**
     * Get employee attendance
     */
    public function getEmployeeAttendance(int $employeeId, string $startDate, string $endDate): array
    {
        $sql = "
            SELECT 
                a.*,
                TIMESTAMPDIFF(MINUTE, a.check_in_time, a.check_out_time) as total_minutes
            FROM attendance a
            WHERE a.employee_id = ? AND a.date BETWEEN ? AND ?
            ORDER BY a.date DESC
        ";

        return $this->db->query($sql, [$employeeId, $startDate, $endDate]);
    }

    /**
     * Get team attendance
     */
    public function getTeamAttendance(int $managerId, string $startDate, string $endDate): array
    {
        $sql = "
            SELECT 
                a.*,
                e.employee_code,
                e.first_name,
                e.last_name,
                d.name as department_name
            FROM attendance a
            LEFT JOIN employees e ON a.employee_id = e.id
            LEFT JOIN departments d ON e.department_id = d.id
            WHERE e.manager_id = ? AND a.date BETWEEN ? AND ?
            ORDER BY a.date DESC, e.last_name, e.first_name
        ";

        return $this->db->query($sql, [$managerId, $startDate, $endDate]);
    }

    /**
     * Get attendance summary
     */
    public function getAttendanceSummary(string $startDate, string $endDate, string $department = ''): array
    {
        $whereConditions = ["a.date BETWEEN ? AND ?"];
        $params = [$startDate, $endDate];

        if (!empty($department)) {
            $whereConditions[] = "d.name = ?";
            $params[] = $department;
        }

        $whereClause = 'WHERE ' . implode(' AND ', $whereConditions);

        $sql = "
            SELECT 
                COUNT(*) as total_records,
                COUNT(CASE WHEN a.status = 'present' THEN 1 END) as present_count,
                COUNT(CASE WHEN a.status = 'absent' THEN 1 END) as absent_count,
                COUNT(CASE WHEN a.status = 'late' THEN 1 END) as late_count,
                COUNT(CASE WHEN a.status = 'early' THEN 1 END) as early_count,
                COUNT(CASE WHEN a.check_in_time IS NOT NULL AND a.check_out_time IS NULL THEN 1 END) as pending_checkout,
                SUM(a.working_hours) as total_hours,
                AVG(a.working_hours) as average_hours,
                COUNT(DISTINCT a.employee_id) as unique_employees
            FROM attendance a
            LEFT JOIN employees e ON a.employee_id = e.id
            LEFT JOIN departments d ON e.department_id = d.id
            {$whereClause}
        ";

        $result = $this->db->query($sql, $params);
        return $result[0];
    }

    /**
     * Get attendance statistics
     */
    public function getAttendanceStatistics(string $period = 'month', string $department = ''): array
    {
        $dateCondition = $this->getDateCondition($period);
        $whereConditions = [$dateCondition];
        $params = [];

        if (!empty($department)) {
            $whereConditions[] = "d.name = ?";
            $params[] = $department;
        }

        $whereClause = 'WHERE ' . implode(' AND ', $whereConditions);

        $sql = "
            SELECT 
                COUNT(*) as total_days,
                COUNT(CASE WHEN a.status = 'present' THEN 1 END) as present_days,
                COUNT(CASE WHEN a.status = 'absent' THEN 1 END) as absent_days,
                COUNT(CASE WHEN a.status = 'late' THEN 1 END) as late_days,
                COUNT(CASE WHEN a.status = 'early' THEN 1 END) as early_days,
                ROUND(COUNT(CASE WHEN a.status = 'present' THEN 1 END) * 100.0 / COUNT(*), 2) as attendance_rate,
                SUM(a.working_hours) as total_hours,
                ROUND(AVG(a.working_hours), 2) as average_hours
            FROM attendance a
            LEFT JOIN employees e ON a.employee_id = e.id
            LEFT JOIN departments d ON e.department_id = d.id
            {$whereClause}
        ";

        $result = $this->db->query($sql, $params);
        $stats = $result[0];

        // Get daily breakdown
        $dailySql = "
            SELECT 
                DATE(a.date) as date,
                COUNT(*) as total_employees,
                COUNT(CASE WHEN a.status = 'present' THEN 1 END) as present,
                COUNT(CASE WHEN a.status = 'absent' THEN 1 END) as absent,
                COUNT(CASE WHEN a.status = 'late' THEN 1 END) as late
            FROM attendance a
            LEFT JOIN employees e ON a.employee_id = e.id
            LEFT JOIN departments d ON e.department_id = d.id
            {$whereClause}
            GROUP BY DATE(a.date)
            ORDER BY date DESC
            LIMIT 30
        ";

        $stats['daily_breakdown'] = $this->db->query($dailySql, $params);

        return $stats;
    }

    /**
     * Get attendance anomalies
     */
    public function getAttendanceAnomalies(string $startDate, string $endDate, string $type = 'all'): array
    {
        $whereConditions = ["a.date BETWEEN ? AND ?"];
        $params = [$startDate, $endDate];

        // Build anomaly conditions based on type
        $anomalyConditions = [];
        
        if ($type === 'all' || $type === 'late') {
            $anomalyConditions[] = "a.status = 'late'";
        }
        
        if ($type === 'all' || $type === 'early') {
            $anomalyConditions[] = "a.status = 'early'";
        }
        
        if ($type === 'all' || $type === 'absent') {
            $anomalyConditions[] = "a.status = 'absent'";
        }
        
        if ($type === 'all' || $type === 'overtime') {
            $anomalyConditions[] = "a.working_hours > 8";
        }

        if (!empty($anomalyConditions)) {
            $whereConditions[] = '(' . implode(' OR ', $anomalyConditions) . ')';
        }

        $whereClause = 'WHERE ' . implode(' AND ', $whereConditions);

        $sql = "
            SELECT 
                a.*,
                e.employee_code,
                e.first_name,
                e.last_name,
                d.name as department_name,
                CASE 
                    WHEN a.status = 'late' THEN 'Late Arrival'
                    WHEN a.status = 'early' THEN 'Early Departure'
                    WHEN a.status = 'absent' THEN 'Absent'
                    WHEN a.working_hours > 8 THEN 'Overtime'
                    ELSE 'Unknown'
                END as anomaly_type
            FROM attendance a
            LEFT JOIN employees e ON a.employee_id = e.id
            LEFT JOIN departments d ON e.department_id = d.id
            {$whereClause}
            ORDER BY a.date DESC, e.last_name, e.first_name
        ";

        return $this->db->query($sql, $params);
    }

    /**
     * Process attendance adjustments
     */
    public function processAttendanceAdjustments(array $adjustments, string $reason, int $processedBy): array
    {
        $this->db->beginTransaction();

        try {
            $processed = [];
            $failed = [];

            foreach ($adjustments as $adjustment) {
                try {
                    // Update attendance record
                    $updateSql = "
                        UPDATE attendance 
                        SET check_in_time = ?, check_out_time = ?, working_hours = ?, 
                            notes = ?, status = ?, updated_at = NOW()
                        WHERE id = ?
                    ";

                    $this->db->query($updateSql, [
                        $adjustment['check_in_time'],
                        $adjustment['check_out_time'],
                        $adjustment['working_hours'],
                        $adjustment['notes'] ?? '',
                        $adjustment['status'],
                        $adjustment['attendance_id']
                    ]);

                    // Log adjustment
                    $logSql = "
                        INSERT INTO attendance_adjustments (
                            attendance_id, old_check_in, old_check_out, old_working_hours,
                            new_check_in, new_check_out, new_working_hours, reason,
                            processed_by, created_at
                        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())
                    ";

                    $this->db->query($logSql, [
                        $adjustment['attendance_id'],
                        $adjustment['old_check_in_time'],
                        $adjustment['old_check_out_time'],
                        $adjustment['old_working_hours'],
                        $adjustment['check_in_time'],
                        $adjustment['check_out_time'],
                        $adjustment['working_hours'],
                        $reason,
                        $processedBy
                    ]);

                    $processed[] = $adjustment['attendance_id'];
                } catch (Exception $e) {
                    $failed[] = [
                        'attendance_id' => $adjustment['attendance_id'],
                        'error' => $e->getMessage()
                    ];
                }
            }

            $this->db->commit();

            Logger::info("Attendance adjustments processed: " . count($processed) . " successful, " . count($failed) . " failed");

            return [
                'processed' => $processed,
                'failed' => $failed
            ];
        } catch (Exception $e) {
            $this->db->rollback();
            throw $e;
        }
    }

    /**
     * Get attendance calendar
     */
    public function getAttendanceCalendar(int $month, int $year, string $department = ''): array
    {
        $startDate = date('Y-m-01', mktime(0, 0, 0, $month, 1, $year));
        $endDate = date('Y-m-t', mktime(0, 0, 0, $month, 1, $year));

        $whereConditions = ["a.date BETWEEN ? AND ?"];
        $params = [$startDate, $endDate];

        if (!empty($department)) {
            $whereConditions[] = "d.name = ?";
            $params[] = $department;
        }

        $whereClause = 'WHERE ' . implode(' AND ', $whereConditions);

        $sql = "
            SELECT 
                a.date,
                COUNT(*) as total_employees,
                COUNT(CASE WHEN a.status = 'present' THEN 1 END) as present,
                COUNT(CASE WHEN a.status = 'absent' THEN 1 END) as absent,
                COUNT(CASE WHEN a.status = 'late' THEN 1 END) as late,
                COUNT(CASE WHEN a.status = 'early' THEN 1 END) as early
            FROM attendance a
            LEFT JOIN employees e ON a.employee_id = e.id
            LEFT JOIN departments d ON e.department_id = d.id
            {$whereClause}
            GROUP BY a.date
            ORDER BY a.date
        ";

        return $this->db->query($sql, $params);
    }

    /**
     * Export attendance data
     */
    public function exportAttendance(
        string $format = 'csv',
        string $startDate = '',
        string $endDate = '',
        string $department = '',
        string $status = ''
    ): string {
        $whereConditions = ["a.date BETWEEN ? AND ?"];
        $params = [$startDate, $endDate];

        if (!empty($department)) {
            $whereConditions[] = "d.name = ?";
            $params[] = $department;
        }

        if (!empty($status)) {
            $whereConditions[] = "a.status = ?";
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
                a.date,
                a.check_in_time,
                a.check_out_time,
                a.break_duration,
                a.working_hours,
                a.status,
                a.location,
                a.notes
            FROM attendance a
            LEFT JOIN employees e ON a.employee_id = e.id
            LEFT JOIN departments d ON e.department_id = d.id
            {$whereClause}
            ORDER BY a.date DESC, e.last_name, e.first_name
        ";

        $attendance = $this->db->query($sql, $params);

        if ($format === 'csv') {
            return $this->arrayToCsv($attendance);
        } else {
            return $this->arrayToExcel($attendance);
        }
    }

    /**
     * Get attendance report
     */
    public function getAttendanceReport(string $reportType, string $startDate, string $endDate, string $department = ''): array
    {
        $whereConditions = ["a.date BETWEEN ? AND ?"];
        $params = [$startDate, $endDate];

        if (!empty($department)) {
            $whereConditions[] = "d.name = ?";
            $params[] = $department;
        }

        $whereClause = 'WHERE ' . implode(' AND ', $whereConditions);

        switch ($reportType) {
            case 'daily':
                $groupBy = 'DATE(a.date)';
                break;
            case 'weekly':
                $groupBy = 'YEARWEEK(a.date, 1)';
                break;
            case 'monthly':
                $groupBy = 'DATE_FORMAT(a.date, "%Y-%m")';
                break;
            case 'yearly':
                $groupBy = 'YEAR(a.date)';
                break;
            default:
                $groupBy = 'DATE(a.date)';
        }

        $sql = "
            SELECT 
                {$groupBy} as period,
                COUNT(*) as total_records,
                COUNT(CASE WHEN a.status = 'present' THEN 1 END) as present_count,
                COUNT(CASE WHEN a.status = 'absent' THEN 1 END) as absent_count,
                COUNT(CASE WHEN a.status = 'late' THEN 1 END) as late_count,
                COUNT(CASE WHEN a.status = 'early' THEN 1 END) as early_count,
                ROUND(COUNT(CASE WHEN a.status = 'present' THEN 1 END) * 100.0 / COUNT(*), 2) as attendance_rate,
                SUM(a.working_hours) as total_hours,
                ROUND(AVG(a.working_hours), 2) as average_hours,
                COUNT(DISTINCT a.employee_id) as unique_employees
            FROM attendance a
            LEFT JOIN employees e ON a.employee_id = e.id
            LEFT JOIN departments d ON e.department_id = d.id
            {$whereClause}
            GROUP BY {$groupBy}
            ORDER BY period DESC
        ";

        return $this->db->query($sql, $params);
    }

    /**
     * Bulk check in/out
     */
    public function bulkCheckInOut(array $records): array
    {
        $this->db->beginTransaction();

        try {
            $processed = [];
            $failed = [];

            foreach ($records as $record) {
                try {
                    if ($record['action'] === 'check_in') {
                        $attendance = $this->checkIn(
                            $record['employee_id'],
                            $record['time'],
                            $record['location'] ?? '',
                            $record['notes'] ?? ''
                        );
                    } elseif ($record['action'] === 'check_out') {
                        $attendance = $this->checkOut(
                            $record['employee_id'],
                            $record['time'],
                            $record['notes'] ?? ''
                        );
                    } else {
                        throw new Exception('Invalid action: ' . $record['action']);
                    }

                    $processed[] = [
                        'employee_id' => $record['employee_id'],
                        'action' => $record['action'],
                        'attendance_id' => $attendance['id']
                    ];
                } catch (Exception $e) {
                    $failed[] = [
                        'employee_id' => $record['employee_id'],
                        'action' => $record['action'],
                        'error' => $e->getMessage()
                    ];
                }
            }

            $this->db->commit();

            Logger::info("Bulk check in/out processed: " . count($processed) . " successful, " . count($failed) . " failed");

            return [
                'processed' => $processed,
                'failed' => $failed
            ];
        } catch (Exception $e) {
            $this->db->rollback();
            throw $e;
        }
    }

    /**
     * Get attendance policies
     */
    public function getAttendancePolicies(): array
    {
        $sql = "
            SELECT * FROM attendance_policies 
            WHERE is_active = 1 
            ORDER BY created_at DESC
        ";

        $result = $this->db->query($sql);
        return $result ? $result[0] : [];
    }

    /**
     * Update attendance policies
     */
    public function updateAttendancePolicies(array $data): array
    {
        $this->db->beginTransaction();

        try {
            // Deactivate existing policies
            $this->db->query("UPDATE attendance_policies SET is_active = 0");

            // Insert new policy
            $sql = "
                INSERT INTO attendance_policies (
                    start_time, end_time, late_threshold, early_threshold,
                    break_duration, overtime_start, max_working_hours,
                    is_active, created_at, updated_at
                ) VALUES (?, ?, ?, ?, ?, ?, ?, 1, NOW(), NOW())
            ";

            $this->db->query($sql, [
                $data['start_time'],
                $data['end_time'],
                $data['late_threshold'] ?? 15,
                $data['early_threshold'] ?? 15,
                $data['break_duration'] ?? 60,
                $data['overtime_start'] ?? 8,
                $data['max_working_hours'] ?? 12
            ]);

            $this->db->commit();

            Logger::info("Attendance policies updated");

            return $this->getAttendancePolicies();
        } catch (Exception $e) {
            $this->db->rollback();
            throw $e;
        }
    }

    // Private helper methods

    private function calculateWorkingHours(string $checkInTime, string $checkOutTime): float
    {
        $checkIn = new \DateTime($checkInTime);
        $checkOut = new \DateTime($checkOutTime);
        
        $diff = $checkIn->diff($checkOut);
        $hours = $diff->h + ($diff->i / 60) + ($diff->s / 3600);
        
        return round($hours, 2);
    }

    private function getDateCondition(string $period): string
    {
        switch ($period) {
            case 'week':
                return "a.date >= DATE_SUB(CURDATE(), INTERVAL 7 DAY)";
            case 'month':
                return "a.date >= DATE_SUB(CURDATE(), INTERVAL 1 MONTH)";
            case 'quarter':
                return "a.date >= DATE_SUB(CURDATE(), INTERVAL 3 MONTH)";
            case 'year':
                return "a.date >= DATE_SUB(CURDATE(), INTERVAL 1 YEAR)";
            default:
                return "a.date >= DATE_SUB(CURDATE(), INTERVAL 1 MONTH)";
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
        return $this->arrayToCsv($data);
    }
}
