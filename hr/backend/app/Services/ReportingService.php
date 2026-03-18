<?php

namespace App\Services;

use App\Helpers\Database;
use App\Helpers\Logger;
use Exception;

class ReportingService
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /**
     * Generate employee demographics report
     */
    public function generateEmployeeDemographicsReport(array $filters = []): array
    {
        $whereClause = $this->buildWhereClause($filters);
        $params = $this->getFilterParams($filters);

        $sql = "
            SELECT 
                COUNT(*) as total_employees,
                COUNT(CASE WHEN gender = 'male' THEN 1 END) as male_count,
                COUNT(CASE WHEN gender = 'female' THEN 1 END) as female_count,
                COUNT(CASE WHEN gender = 'other' THEN 1 END) as other_gender_count,
                COUNT(CASE WHEN marital_status = 'single' THEN 1 END) as single_count,
                COUNT(CASE WHEN marital_status = 'married' THEN 1 END) as married_count,
                COUNT(CASE WHEN marital_status = 'divorced' THEN 1 END) as divorced_count,
                COUNT(CASE WHEN marital_status = 'widowed' THEN 1 END) as widowed_count,
                AVG(DATEDIFF(CURDATE(), date_of_birth) / 365.25) as average_age,
                MIN(DATEDIFF(CURDATE(), date_of_birth) / 365.25) as min_age,
                MAX(DATEDIFF(CURDATE(), date_of_birth) / 365.25) as max_age,
                AVG(salary) as average_salary,
                MIN(salary) as min_salary,
                MAX(salary) as max_salary
            FROM employees e
            LEFT JOIN departments d ON e.department_id = d.id
            {$whereClause}
        ";

        $result = $this->db->query($sql, $params);
        $report = $result ? $result[0] : [];

        // Add department breakdown
        $deptSql = "
            SELECT 
                d.name as department,
                COUNT(*) as employee_count,
                AVG(salary) as avg_salary,
                COUNT(CASE WHEN gender = 'male' THEN 1 END) as male_count,
                COUNT(CASE WHEN gender = 'female' THEN 1 END) as female_count
            FROM employees e
            LEFT JOIN departments d ON e.department_id = d.id
            {$whereClause}
            GROUP BY d.id, d.name
            ORDER BY employee_count DESC
        ";

        $report['department_breakdown'] = $this->db->query($deptSql, $params);

        // Add age groups
        $ageSql = "
            SELECT 
                CASE 
                    WHEN age < 25 THEN '18-24'
                    WHEN age < 35 THEN '25-34'
                    WHEN age < 45 THEN '35-44'
                    WHEN age < 55 THEN '45-54'
                    ELSE '55+'
                END as age_group,
                COUNT(*) as count
            FROM (
                SELECT DATEDIFF(CURDATE(), date_of_birth) / 365.25 as age
                FROM employees e
                LEFT JOIN departments d ON e.department_id = d.id
                {$whereClause}
            ) ages
            GROUP BY age_group
            ORDER BY age_group
        ";

        $report['age_groups'] = $this->db->query($ageSql, $params);

        return $report;
    }

    /**
     * Generate attendance report
     */
    public function generateAttendanceReport(array $filters = []): array
    {
        $whereClause = $this->buildWhereClause($filters);
        $params = $this->getFilterParams($filters);

        $sql = "
            SELECT 
                COUNT(*) as total_days,
                COUNT(CASE WHEN status = 'present' THEN 1 END) as present_days,
                COUNT(CASE WHEN status = 'absent' THEN 1 END) as absent_days,
                COUNT(CASE WHEN status = 'late' THEN 1 END) as late_days,
                COUNT(CASE WHEN status = 'early' THEN 1 END) as early_days,
                COUNT(CASE WHEN check_in_time IS NOT NULL AND check_out_time IS NULL THEN 1 END) as pending_checkout,
                ROUND(COUNT(CASE WHEN status = 'present' THEN 1 END) * 100.0 / COUNT(*), 2) as attendance_rate,
                SUM(working_hours) as total_hours,
                ROUND(AVG(working_hours), 2) as average_hours,
                COUNT(DISTINCT a.employee_id) as unique_employees
            FROM attendance a
            LEFT JOIN employees e ON a.employee_id = e.id
            LEFT JOIN departments d ON e.department_id = d.id
            {$whereClause}
        ";

        $result = $this->db->query($sql, $params);
        $report = $result ? $result[0] : [];

        // Add monthly breakdown
        $monthlySql = "
            SELECT 
                DATE_FORMAT(date, '%Y-%m') as month,
                COUNT(*) as total_days,
                COUNT(CASE WHEN status = 'present' THEN 1 END) as present_days,
                COUNT(CASE WHEN status = 'absent' THEN 1 END) as absent_days,
                ROUND(COUNT(CASE WHEN status = 'present' THEN 1 END) * 100.0 / COUNT(*), 2) as attendance_rate,
                SUM(working_hours) as total_hours
            FROM attendance a
            LEFT JOIN employees e ON a.employee_id = e.id
            LEFT JOIN departments d ON e.department_id = d.id
            {$whereClause}
            GROUP BY DATE_FORMAT(date, '%Y-%m')
            ORDER BY month DESC
            LIMIT 12
        ";

        $report['monthly_breakdown'] = $this->db->query($monthlySql, $params);

        // Add department breakdown
        $deptSql = "
            SELECT 
                d.name as department,
                COUNT(*) as total_days,
                COUNT(CASE WHEN status = 'present' THEN 1 END) as present_days,
                COUNT(CASE WHEN status = 'absent' THEN 1 END) as absent_days,
                ROUND(COUNT(CASE WHEN status = 'present' THEN 1 END) * 100.0 / COUNT(*), 2) as attendance_rate,
                SUM(working_hours) as total_hours
            FROM attendance a
            LEFT JOIN employees e ON a.employee_id = e.id
            LEFT JOIN departments d ON e.department_id = d.id
            {$whereClause}
            GROUP BY d.id, d.name
            ORDER BY attendance_rate DESC
        ";

        $report['department_breakdown'] = $this->db->query($deptSql, $params);

        return $report;
    }

    /**
     * Generate leave report
     */
    public function generateLeaveReport(array $filters = []): array
    {
        $whereClause = $this->buildWhereClause($filters);
        $params = $this->getFilterParams($filters);

        $sql = "
            SELECT 
                COUNT(*) as total_requests,
                COUNT(CASE WHEN status = 'pending' THEN 1 END) as pending_requests,
                COUNT(CASE WHEN status = 'approved' THEN 1 END) as approved_requests,
                COUNT(CASE WHEN status = 'rejected' THEN 1 END) as rejected_requests,
                COUNT(CASE WHEN status = 'cancelled' THEN 1 END) as cancelled_requests,
                SUM(days_requested) as total_days_requested,
                SUM(days_approved) as total_days_approved,
                COUNT(DISTINCT l.employee_id) as unique_employees,
                ROUND(COUNT(CASE WHEN status = 'approved' THEN 1 END) * 100.0 / COUNT(*), 2) as approval_rate
            FROM leaves l
            LEFT JOIN employees e ON l.employee_id = e.id
            LEFT JOIN departments d ON e.department_id = d.id
            LEFT JOIN leave_types lt ON l.leave_type_id = lt.id
            {$whereClause}
        ";

        $result = $this->db->query($sql, $params);
        $report = $result ? $result[0] : [];

        // Add leave type breakdown
        $typeSql = "
            SELECT 
                lt.name as leave_type,
                COUNT(*) as total_requests,
                COUNT(CASE WHEN status = 'approved' THEN 1 END) as approved_requests,
                SUM(days_approved) as total_days
            FROM leaves l
            LEFT JOIN employees e ON l.employee_id = e.id
            LEFT JOIN departments d ON e.department_id = d.id
            LEFT JOIN leave_types lt ON l.leave_type_id = lt.id
            {$whereClause}
            GROUP BY lt.id, lt.name
            ORDER BY total_requests DESC
        ";

        $report['leave_type_breakdown'] = $this->db->query($typeSql, $params);

        // Add monthly breakdown
        $monthlySql = "
            SELECT 
                DATE_FORMAT(start_date, '%Y-%m') as month,
                COUNT(*) as total_requests,
                COUNT(CASE WHEN status = 'approved' THEN 1 END) as approved_requests,
                SUM(days_approved) as total_days
            FROM leaves l
            LEFT JOIN employees e ON l.employee_id = e.id
            LEFT JOIN departments d ON e.department_id = d.id
            LEFT JOIN leave_types lt ON l.leave_type_id = lt.id
            {$whereClause}
            GROUP BY DATE_FORMAT(start_date, '%Y-%m')
            ORDER BY month DESC
            LIMIT 12
        ";

        $report['monthly_breakdown'] = $this->db->query($monthlySql, $params);

        return $report;
    }

    /**
     * Generate payroll report
     */
    public function generatePayrollReport(array $filters = []): array
    {
        $whereClause = $this->buildWhereClause($filters);
        $params = $this->getFilterParams($filters);

        $sql = "
            SELECT 
                COUNT(*) as total_payslips,
                SUM(gross_salary) as total_gross_salary,
                SUM(net_salary) as total_net_salary,
                SUM(deductions) as total_deductions,
                SUM(bonuses) as total_bonuses,
                SUM(overtime_pay) as total_overtime_pay,
                ROUND(AVG(gross_salary), 2) as average_gross_salary,
                ROUND(AVG(net_salary), 2) as average_net_salary,
                ROUND(AVG(deductions), 2) as average_deductions,
                COUNT(DISTINCT p.employee_id) as unique_employees
            FROM payroll p
            LEFT JOIN employees e ON p.employee_id = e.id
            LEFT JOIN departments d ON e.department_id = d.id
            LEFT JOIN payroll_periods pp ON p.payroll_period_id = pp.id
            {$whereClause}
        ";

        $result = $this->db->query($sql, $params);
        $report = $result ? $result[0] : [];

        // Add monthly breakdown
        $monthlySql = "
            SELECT 
                DATE_FORMAT(pay_date, '%Y-%m') as month,
                COUNT(*) as total_payslips,
                SUM(gross_salary) as total_gross_salary,
                SUM(net_salary) as total_net_salary,
                SUM(deductions) as total_deductions,
                ROUND(AVG(net_salary), 2) as average_net_salary
            FROM payroll p
            LEFT JOIN employees e ON p.employee_id = e.id
            LEFT JOIN departments d ON e.department_id = d.id
            LEFT JOIN payroll_periods pp ON p.payroll_period_id = pp.id
            {$whereClause}
            GROUP BY DATE_FORMAT(pay_date, '%Y-%m')
            ORDER BY month DESC
            LIMIT 12
        ";

        $report['monthly_breakdown'] = $this->db->query($monthlySql, $params);

        // Add department breakdown
        $deptSql = "
            SELECT 
                d.name as department,
                COUNT(*) as total_payslips,
                SUM(gross_salary) as total_gross_salary,
                SUM(net_salary) as total_net_salary,
                ROUND(AVG(net_salary), 2) as average_net_salary
            FROM payroll p
            LEFT JOIN employees e ON p.employee_id = e.id
            LEFT JOIN departments d ON e.department_id = d.id
            LEFT JOIN payroll_periods pp ON p.payroll_period_id = pp.id
            {$whereClause}
            GROUP BY d.id, d.name
            ORDER BY total_net_salary DESC
        ";

        $report['department_breakdown'] = $this->db->query($deptSql, $params);

        return $report;
    }

    /**
     * Generate performance review report
     */
    public function generatePerformanceReport(array $filters = []): array
    {
        $whereClause = $this->buildWhereClause($filters);
        $params = $this->getFilterParams($filters);

        $sql = "
            SELECT 
                COUNT(*) as total_reviews,
                COUNT(CASE WHEN review_type = 'annual' THEN 1 END) as annual_reviews,
                COUNT(CASE WHEN review_type = 'quarterly' THEN 1 END) as quarterly_reviews,
                COUNT(CASE WHEN review_type = 'probation' THEN 1 END) as probation_reviews,
                ROUND(AVG(overall_rating), 2) as average_rating,
                MIN(overall_rating) as min_rating,
                MAX(overall_rating) as max_rating,
                COUNT(CASE WHEN overall_rating >= 4.5 THEN 1 END) as excellent_reviews,
                COUNT(CASE WHEN overall_rating >= 3.5 AND overall_rating < 4.5 THEN 1 END) as good_reviews,
                COUNT(CASE WHEN overall_rating >= 2.5 AND overall_rating < 3.5 THEN 1 END) as average_reviews,
                COUNT(CASE WHEN overall_rating < 2.5 THEN 1 END) as poor_reviews,
                COUNT(DISTINCT pr.employee_id) as unique_employees
            FROM performance_reviews pr
            LEFT JOIN employees e ON pr.employee_id = e.id
            LEFT JOIN departments d ON e.department_id = d.id
            LEFT JOIN employees r ON pr.reviewer_id = r.id
            {$whereClause}
        ";

        $result = $this->db->query($sql, $params);
        $report = $result ? $result[0] : [];

        // Add rating distribution
        $ratingSql = "
            SELECT 
                CASE 
                    WHEN overall_rating >= 4.5 THEN 'Excellent (4.5-5.0)'
                    WHEN overall_rating >= 3.5 THEN 'Good (3.5-4.4)'
                    WHEN overall_rating >= 2.5 THEN 'Average (2.5-3.4)'
                    ELSE 'Poor (0.0-2.4)'
                END as rating_category,
                COUNT(*) as count,
                ROUND(COUNT(*) * 100.0 / (SELECT COUNT(*) FROM performance_reviews pr LEFT JOIN employees e ON pr.employee_id = e.id LEFT JOIN departments d ON e.department_id = d.id {$whereClause}), 2) as percentage
            FROM performance_reviews pr
            LEFT JOIN employees e ON pr.employee_id = e.id
            LEFT JOIN departments d ON e.department_id = d.id
            {$whereClause}
            GROUP BY rating_category
            ORDER BY overall_rating DESC
        ";

        $report['rating_distribution'] = $this->db->query($ratingSql, $params);

        // Add department breakdown
        $deptSql = "
            SELECT 
                d.name as department,
                COUNT(*) as total_reviews,
                ROUND(AVG(overall_rating), 2) as average_rating,
                COUNT(CASE WHEN overall_rating >= 4.0 THEN 1 END) as high_performers
            FROM performance_reviews pr
            LEFT JOIN employees e ON pr.employee_id = e.id
            LEFT JOIN departments d ON e.department_id = d.id
            LEFT JOIN employees r ON pr.reviewer_id = r.id
            {$whereClause}
            GROUP BY d.id, d.name
            ORDER BY average_rating DESC
        ";

        $report['department_breakdown'] = $this->db->query($deptSql, $params);

        return $report;
    }

    /**
     * Generate recruitment report
     */
    public function generateRecruitmentReport(array $filters = []): array
    {
        $whereClause = $this->buildWhereClause($filters);
        $params = $this->getFilterParams($filters);

        $sql = "
            SELECT 
                COUNT(*) as total_applications,
                COUNT(CASE WHEN status = 'applied' THEN 1 END) as applied_count,
                COUNT(CASE WHEN status = 'screening' THEN 1 END) as screening_count,
                COUNT(CASE WHEN status = 'interview' THEN 1 END) as interview_count,
                COUNT(CASE WHEN status = 'offered' THEN 1 END) as offered_count,
                COUNT(CASE WHEN status = 'hired' THEN 1 END) as hired_count,
                COUNT(CASE WHEN status = 'rejected' THEN 1 END) as rejected_count,
                ROUND(COUNT(CASE WHEN status = 'hired' THEN 1 END) * 100.0 / COUNT(*), 2) as hire_rate,
                COUNT(DISTINCT job_id) as unique_positions
            FROM job_applications ja
            LEFT JOIN job_postings jp ON ja.job_id = jp.id
            LEFT JOIN departments d ON jp.department_id = d.id
            {$whereClause}
        ";

        $result = $this->db->query($sql, $params);
        $report = $result ? $result[0] : [];

        // Add monthly breakdown
        $monthlySql = "
            SELECT 
                DATE_FORMAT(applied_date, '%Y-%m') as month,
                COUNT(*) as total_applications,
                COUNT(CASE WHEN status = 'hired' THEN 1 END) as hired_count,
                ROUND(COUNT(CASE WHEN status = 'hired' THEN 1 END) * 100.0 / COUNT(*), 2) as hire_rate
            FROM job_applications ja
            LEFT JOIN job_postings jp ON ja.job_id = jp.id
            LEFT JOIN departments d ON jp.department_id = d.id
            {$whereClause}
            GROUP BY DATE_FORMAT(applied_date, '%Y-%m')
            ORDER BY month DESC
            LIMIT 12
        ";

        $report['monthly_breakdown'] = $this->db->query($monthlySql, $params);

        // Add source breakdown
        $sourceSql = "
            SELECT 
                source,
                COUNT(*) as application_count,
                COUNT(CASE WHEN status = 'hired' THEN 1 END) as hired_count,
                ROUND(COUNT(CASE WHEN status = 'hired' THEN 1 END) * 100.0 / COUNT(*), 2) as hire_rate
            FROM job_applications ja
            LEFT JOIN job_postings jp ON ja.job_id = jp.id
            LEFT JOIN departments d ON jp.department_id = d.id
            {$whereClause}
            GROUP BY source
            ORDER BY application_count DESC
        ";

        $report['source_breakdown'] = $this->db->query($sourceSql, $params);

        return $report;
    }

    /**
     * Generate training report
     */
    public function generateTrainingReport(array $filters = []): array
    {
        $whereClause = $this->buildWhereClause($filters);
        $params = $this->getFilterParams($filters);

        $sql = "
            SELECT 
                COUNT(*) as total_enrollments,
                COUNT(CASE WHEN status = 'completed' THEN 1 END) as completed_count,
                COUNT(CASE WHEN status = 'in_progress' THEN 1 END) as in_progress_count,
                COUNT(CASE WHEN status = 'dropped' THEN 1 END) as dropped_count,
                ROUND(COUNT(CASE WHEN status = 'completed' THEN 1 END) * 100.0 / COUNT(*), 2) as completion_rate,
                SUM(t.duration) as total_training_hours,
                ROUND(AVG(t.duration), 2) as average_duration,
                COUNT(DISTINCT te.employee_id) as unique_employees,
                COUNT(DISTINCT te.training_id) as unique_trainings
            FROM training_enrollments te
            LEFT JOIN trainings t ON te.training_id = t.id
            LEFT JOIN employees e ON te.employee_id = e.id
            LEFT JOIN departments d ON e.department_id = d.id
            {$whereClause}
        ";

        $result = $this->db->query($sql, $params);
        $report = $result ? $result[0] : [];

        // Add training type breakdown
        $typeSql = "
            SELECT 
                t.type as training_type,
                COUNT(*) as total_enrollments,
                COUNT(CASE WHEN status = 'completed' THEN 1 END) as completed_count,
                ROUND(COUNT(CASE WHEN status = 'completed' THEN 1 END) * 100.0 / COUNT(*), 2) as completion_rate,
                SUM(t.duration) as total_hours
            FROM training_enrollments te
            LEFT JOIN trainings t ON te.training_id = t.id
            LEFT JOIN employees e ON te.employee_id = e.id
            LEFT JOIN departments d ON e.department_id = d.id
            {$whereClause}
            GROUP BY t.type
            ORDER BY total_enrollments DESC
        ";

        $report['type_breakdown'] = $this->db->query($typeSql, $params);

        // Add department breakdown
        $deptSql = "
            SELECT 
                d.name as department,
                COUNT(*) as total_enrollments,
                COUNT(CASE WHEN status = 'completed' THEN 1 END) as completed_count,
                ROUND(COUNT(CASE WHEN status = 'completed' THEN 1 END) * 100.0 / COUNT(*), 2) as completion_rate,
                SUM(t.duration) as total_hours
            FROM training_enrollments te
            LEFT JOIN trainings t ON te.training_id = t.id
            LEFT JOIN employees e ON te.employee_id = e.id
            LEFT JOIN departments d ON e.department_id = d.id
            {$whereClause}
            GROUP BY d.id, d.name
            ORDER BY completion_rate DESC
        ";

        $report['department_breakdown'] = $this->db->query($deptSql, $params);

        return $report;
    }

    /**
     * Generate dashboard summary
     */
    public function generateDashboardSummary(): array
    {
        $summary = [];

        // Employee statistics
        $empSql = "
            SELECT 
                COUNT(*) as total_employees,
                COUNT(CASE WHEN status = 'active' THEN 1 END) as active_employees,
                COUNT(CASE WHEN status = 'inactive' THEN 1 END) as inactive_employees,
                COUNT(CASE WHEN DATE(hire_date) = CURDATE() THEN 1 END) as new_hires_today,
                COUNT(CASE WHEN DATE(hire_date) = DATE_SUB(CURDATE(), INTERVAL 1 DAY) THEN 1 END) as new_hires_yesterday,
                COUNT(CASE WHEN DATE(hire_date) >= DATE_SUB(CURDATE(), INTERVAL 30 DAY) THEN 1 END) as new_hires_this_month
            FROM employees
        ";

        $result = $this->db->query($empSql);
        $summary['employees'] = $result ? $result[0] : [];

        // Attendance statistics (last 30 days)
        $attSql = "
            SELECT 
                COUNT(*) as total_records,
                COUNT(CASE WHEN status = 'present' THEN 1 END) as present_count,
                COUNT(CASE WHEN status = 'absent' THEN 1 END) as absent_count,
                COUNT(CASE WHEN status = 'late' THEN 1 END) as late_count,
                ROUND(COUNT(CASE WHEN status = 'present' THEN 1 END) * 100.0 / COUNT(*), 2) as attendance_rate
            FROM attendance
            WHERE date >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)
        ";

        $result = $this->db->query($attSql);
        $summary['attendance'] = $result ? $result[0] : [];

        // Leave statistics (current month)
        $leaveSql = "
            SELECT 
                COUNT(*) as total_requests,
                COUNT(CASE WHEN status = 'pending' THEN 1 END) as pending_requests,
                COUNT(CASE WHEN status = 'approved' THEN 1 END) as approved_requests,
                SUM(days_approved) as total_days
            FROM leaves
            WHERE MONTH(start_date) = MONTH(CURDATE()) AND YEAR(start_date) = YEAR(CURDATE())
        ";

        $result = $this->db->query($leaveSql);
        $summary['leaves'] = $result ? $result[0] : [];

        // Payroll statistics (current month)
        $payrollSql = "
            SELECT 
                COUNT(*) as total_payslips,
                SUM(net_salary) as total_payroll,
                ROUND(AVG(net_salary), 2) as average_salary
            FROM payroll
            WHERE MONTH(pay_date) = MONTH(CURDATE()) AND YEAR(pay_date) = YEAR(CURDATE())
        ";

        $result = $this->db->query($payrollSql);
        $summary['payroll'] = $result ? $result[0] : [];

        // Recruitment statistics (current month)
        $recruitmentSql = "
            SELECT 
                COUNT(*) as total_applications,
                COUNT(CASE WHEN status = 'hired' THEN 1 END) as hired_count,
                ROUND(COUNT(CASE WHEN status = 'hired' THEN 1 END) * 100.0 / COUNT(*), 2) as hire_rate
            FROM job_applications
            WHERE MONTH(applied_date) = MONTH(CURDATE()) AND YEAR(applied_date) = YEAR(CURDATE())
        ";

        $result = $this->db->query($recruitmentSql);
        $summary['recruitment'] = $result ? $result[0] : [];

        return $summary;
    }

    /**
     * Export report to CSV
     */
    public function exportReport(string $reportType, array $filters = [], string $format = 'csv'): string
    {
        switch ($reportType) {
            case 'employees':
                $data = $this->generateEmployeeDemographicsReport($filters);
                break;
            case 'attendance':
                $data = $this->generateAttendanceReport($filters);
                break;
            case 'leaves':
                $data = $this->generateLeaveReport($filters);
                break;
            case 'payroll':
                $data = $this->generatePayrollReport($filters);
                break;
            case 'performance':
                $data = $this->generatePerformanceReport($filters);
                break;
            case 'recruitment':
                $data = $this->generateRecruitmentReport($filters);
                break;
            case 'training':
                $data = $this->generateTrainingReport($filters);
                break;
            default:
                throw new Exception('Invalid report type');
        }

        if ($format === 'csv') {
            return $this->arrayToCsv($data);
        } else {
            return $this->arrayToJson($data);
        }
    }

    // Private helper methods

    private function buildWhereClause(array $filters): string
    {
        $conditions = [];
        
        if (!empty($filters['department_id'])) {
            $conditions[] = "d.id = :department_id";
        }
        
        if (!empty($filters['start_date'])) {
            $conditions[] = "DATE(e.created_at) >= :start_date";
        }
        
        if (!empty($filters['end_date'])) {
            $conditions[] = "DATE(e.created_at) <= :end_date";
        }
        
        if (!empty($filters['status'])) {
            $conditions[] = "e.status = :status";
        }

        return !empty($conditions) ? 'WHERE ' . implode(' AND ', $conditions) : '';
    }

    private function getFilterParams(array $filters): array
    {
        $params = [];
        
        if (!empty($filters['department_id'])) {
            $params[':department_id'] = $filters['department_id'];
        }
        
        if (!empty($filters['start_date'])) {
            $params[':start_date'] = $filters['start_date'];
        }
        
        if (!empty($filters['end_date'])) {
            $params[':end_date'] = $filters['end_date'];
        }
        
        if (!empty($filters['status'])) {
            $params[':status'] = $filters['status'];
        }

        return $params;
    }

    private function arrayToCsv(array $data): string
    {
        $csv = '';
        
        foreach ($data as $key => $value) {
            if (is_array($value)) {
                $csv .= "{$key}\n";
                foreach ($value as $row) {
                    if (is_array($row)) {
                        $csv .= implode(',', array_map([$this, 'escapeCsv'], $row)) . "\n";
                    } else {
                        $csv .= $this->escapeCsv($row) . "\n";
                    }
                }
                $csv .= "\n";
            } else {
                $csv .= "{$key}," . $this->escapeCsv($value) . "\n";
            }
        }

        return $csv;
    }

    private function arrayToJson(array $data): string
    {
        return json_encode($data, JSON_PRETTY_PRINT);
    }

    private function escapeCsv($value): string
    {
        if (is_null($value)) {
            return '';
        }
        
        $value = str_replace('"', '""', $value);
        
        if (strpos($value, ',') !== false || strpos($value, '"') !== false || strpos($value, "\n") !== false) {
            return '"' . $value . '"';
        }
        
        return $value;
    }
}
