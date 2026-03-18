<?php

namespace App\Services;

use App\Helpers\Database;
use App\Helpers\Logger;
use Exception;

class NotificationService
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /**
     * Send welcome notification to new employee
     */
    public function sendWelcomeNotification(int $employeeId): bool
    {
        try {
            $employeeSql = "
                SELECT e.first_name, e.last_name, e.email, u.email as user_email
                FROM employees e
                LEFT JOIN users u ON e.id = u.employee_id
                WHERE e.id = ?
            ";
            
            $employee = $this->db->query($employeeSql, [$employeeId]);
            if (!$employee) {
                return false;
            }

            $emp = $employee[0];
            $message = "Welcome to the company, {$emp['first_name']} {$emp['last_name']}! Your account has been created successfully.";

            // Create notification
            $sql = "
                INSERT INTO notifications (
                    employee_id, type, title, message, is_read, created_at
                ) VALUES (?, 'info', 'Welcome!', ?, 0, NOW())
            ";

            $this->db->query($sql, [$employeeId, $message]);

            // Send email notification (would integrate with email service)
            $this->sendEmailNotification($emp['user_email'] ?? $emp['email'], 'Welcome to HRMS', $message);

            Logger::info("Welcome notification sent to employee: {$employeeId}");
            return true;
        } catch (Exception $e) {
            Logger::error("Failed to send welcome notification: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Send leave request notification to manager
     */
    public function sendLeaveRequestNotification(int $leaveId): bool
    {
        try {
            $leaveSql = "
                SELECT 
                    l.employee_id, l.days_requested, l.reason, l.start_date, l.end_date,
                    e.first_name, e.last_name, e.manager_id,
                    m.email as manager_email,
                    lt.name as leave_type
                FROM leaves l
                LEFT JOIN employees e ON l.employee_id = e.id
                LEFT JOIN employees m ON e.manager_id = m.id
                LEFT JOIN leave_types lt ON l.leave_type_id = lt.id
                WHERE l.id = ?
            ";
            
            $leave = $this->db->query($leaveSql, [$leaveId]);
            if (!$leave || !$leave[0]['manager_id']) {
                return false;
            }

            $leaveData = $leave[0];
            $message = "Leave request from {$leaveData['first_name']} {$leaveData['last_name']} for {$leaveData['days_requested']} days ({$leaveData['leave_type']}) from {$leaveData['start_date']} to {$leaveData['end_date']}.";

            // Create notification for manager
            $sql = "
                INSERT INTO notifications (
                    employee_id, type, title, message, action_url, is_read, created_at
                ) VALUES (?, 'leave_request', 'Leave Request Pending', ?, '/leaves?status=pending', 0, NOW())
            ";

            $this->db->query($sql, [$leaveData['manager_id'], $message]);

            // Send email notification
            $this->sendEmailNotification($leaveData['manager_email'], 'Leave Request Pending', $message);

            Logger::info("Leave request notification sent to manager: {$leaveData['manager_id']}");
            return true;
        } catch (Exception $e) {
            Logger::error("Failed to send leave request notification: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Send leave approval/rejection notification to employee
     */
    public function sendLeaveApprovalNotification(int $leaveId, string $status): bool
    {
        try {
            $leaveSql = "
                SELECT 
                    l.employee_id, l.status, l.rejection_reason,
                    e.first_name, e.last_name, e.email,
                    lt.name as leave_type
                FROM leaves l
                LEFT JOIN employees e ON l.employee_id = e.id
                LEFT JOIN leave_types lt ON l.leave_type_id = lt.id
                WHERE l.id = ?
            ";
            
            $leave = $this->db->query($leaveSql, [$leaveId]);
            if (!$leave) {
                return false;
            }

            $leaveData = $leave[0];
            
            if ($status === 'approved') {
                $title = 'Leave Request Approved';
                $message = "Your leave request for {$leaveData['leave_type']} has been approved.";
            } else {
                $title = 'Leave Request Rejected';
                $message = "Your leave request for {$leaveData['leave_type']} has been rejected. Reason: {$leaveData['rejection_reason']}";
            }

            // Create notification for employee
            $sql = "
                INSERT INTO notifications (
                    employee_id, type, title, message, action_url, is_read, created_at
                ) VALUES (?, 'leave_{$status}', ?, ?, '/leaves/my-requests', 0, NOW())
            ";

            $this->db->query($sql, [$leaveData['employee_id'], $title, $message]);

            // Send email notification
            $this->sendEmailNotification($leaveData['email'], $title, $message);

            Logger::info("Leave {$status} notification sent to employee: {$leaveData['employee_id']}");
            return true;
        } catch (Exception $e) {
            Logger::error("Failed to send leave {$status} notification: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Send leave cancellation notification
     */
    public function sendLeaveCancellationNotification(int $leaveId): bool
    {
        try {
            $leaveSql = "
                SELECT 
                    l.employee_id, l.start_date, l.end_date,
                    e.first_name, e.last_name, e.email, e.manager_id,
                    m.email as manager_email,
                    lt.name as leave_type
                FROM leaves l
                LEFT JOIN employees e ON l.employee_id = e.id
                LEFT JOIN employees m ON e.manager_id = m.id
                LEFT JOIN leave_types lt ON l.leave_type_id = lt.id
                WHERE l.id = ?
            ";
            
            $leave = $this->db->query($leaveSql, [$leaveId]);
            if (!$leave) {
                return false;
            }

            $leaveData = $leave[0];
            $message = "Leave request for {$leaveData['leave_type']} from {$leaveData['start_date']} to {$leaveData['end_date']} has been cancelled by {$leaveData['first_name']} {$leaveData['last_name']}.";

            // Create notification for manager if exists
            if ($leaveData['manager_id']) {
                $sql = "
                    INSERT INTO notifications (
                        employee_id, type, title, message, action_url, is_read, created_at
                    ) VALUES (?, 'leave_cancelled', 'Leave Cancelled', ?, '/leaves?status=cancelled', 0, NOW())
                ";

                $this->db->query($sql, [$leaveData['manager_id'], $message]);
                $this->sendEmailNotification($leaveData['manager_email'], 'Leave Cancelled', $message);
            }

            Logger::info("Leave cancellation notification sent: {$leaveId}");
            return true;
        } catch (Exception $e) {
            Logger::error("Failed to send leave cancellation notification: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Send payroll notification
     */
    public function sendPayrollNotification(int $payrollId): bool
    {
        try {
            $payrollSql = "
                SELECT 
                    p.employee_id, p.net_salary, p.pay_date, p.pay_period_id,
                    e.first_name, e.last_name, e.email,
                    pp.name as period_name
                FROM payroll p
                LEFT JOIN employees e ON p.employee_id = e.id
                LEFT JOIN payroll_periods pp ON p.payroll_period_id = pp.id
                WHERE p.id = ?
            ";
            
            $payroll = $this->db->query($payrollSql, [$payrollId]);
            if (!$payroll) {
                return false;
            }

            $payrollData = $payroll[0];
            $message = "Your payslip for {$payrollData['period_name']} is now available. Net salary: {$payrollData['net_salary']}";

            // Create notification
            $sql = "
                INSERT INTO notifications (
                    employee_id, type, title, message, action_url, is_read, created_at
                ) VALUES (?, 'payroll', 'Payslip Available', ?, '/payroll/my-payslips', 0, NOW())
            ";

            $this->db->query($sql, [$payrollData['employee_id'], $message]);

            // Send email notification
            $this->sendEmailNotification($payrollData['email'], 'Payslip Available', $message);

            Logger::info("Payroll notification sent to employee: {$payrollData['employee_id']}");
            return true;
        } catch (Exception $e) {
            Logger::error("Failed to send payroll notification: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Send performance review notification
     */
    public function sendPerformanceReviewNotification(int $reviewId): bool
    {
        try {
            $reviewSql = "
                SELECT 
                    pr.employee_id, pr.review_date, pr.review_type,
                    e.first_name, e.last_name, e.email,
                    r.first_name as reviewer_first_name, r.last_name as reviewer_last_name
                FROM performance_reviews pr
                LEFT JOIN employees e ON pr.employee_id = e.id
                LEFT JOIN employees r ON pr.reviewer_id = r.id
                WHERE pr.id = ?
            ";
            
            $review = $this->db->query($reviewSql, [$reviewId]);
            if (!$review) {
                return false;
            }

            $reviewData = $review[0];
            $message = "You have a new performance review scheduled for {$reviewData['review_date']} by {$reviewData['reviewer_first_name']} {$reviewData['reviewer_last_name']}.";

            // Create notification
            $sql = "
                INSERT INTO notifications (
                    employee_id, type, title, message, action_url, is_read, created_at
                ) VALUES (?, 'performance', 'Performance Review Scheduled', ?, '/performance/my-reviews', 0, NOW())
            ";

            $this->db->query($sql, [$reviewData['employee_id'], $message]);

            // Send email notification
            $this->sendEmailNotification($reviewData['email'], 'Performance Review Scheduled', $message);

            Logger::info("Performance review notification sent to employee: {$reviewData['employee_id']}");
            return true;
        } catch (Exception $e) {
            Logger::error("Failed to send performance review notification: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Send training enrollment notification
     */
    public function sendTrainingEnrollmentNotification(int $enrollmentId): bool
    {
        try {
            $enrollmentSql = "
                SELECT 
                    te.employee_id, te.enrollment_date,
                    e.first_name, e.last_name, e.email,
                    t.title as training_title, t.start_date, t.end_date
                FROM training_enrollments te
                LEFT JOIN employees e ON te.employee_id = e.id
                LEFT JOIN trainings t ON te.training_id = t.id
                WHERE te.id = ?
            ";
            
            $enrollment = $this->db->query($enrollmentSql, [$enrollmentId]);
            if (!$enrollment) {
                return false;
            }

            $enrollmentData = $enrollment[0];
            $message = "You have been enrolled in '{$enrollmentData['training_title']}' from {$enrollmentData['start_date']} to {$enrollmentData['end_date']}.";

            // Create notification
            $sql = "
                INSERT INTO notifications (
                    employee_id, type, title, message, action_url, is_read, created_at
                ) VALUES (?, 'training', 'Training Enrollment', ?, '/training/my-courses', 0, NOW())
            ";

            $this->db->query($sql, [$enrollmentData['employee_id'], $message]);

            // Send email notification
            $this->sendEmailNotification($enrollmentData['email'], 'Training Enrollment', $message);

            Logger::info("Training enrollment notification sent to employee: {$enrollmentData['employee_id']}");
            return true;
        } catch (Exception $e) {
            Logger::error("Failed to send training enrollment notification: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Send document upload notification
     */
    public function sendDocumentUploadNotification(int $documentId): bool
    {
        try {
            $documentSql = "
                SELECT 
                    d.employee_id, d.title, d.document_type,
                    e.first_name, e.last_name, e.email
                FROM documents d
                LEFT JOIN employees e ON d.employee_id = e.id
                WHERE d.id = ?
            ";
            
            $document = $this->db->query($documentSql, [$documentId]);
            if (!$document) {
                return false;
            }

            $documentData = $document[0];
            $message = "A new document '{$documentData['title']}' ({$documentData['document_type']}) has been uploaded to your profile.";

            // Create notification
            $sql = "
                INSERT INTO notifications (
                    employee_id, type, title, message, action_url, is_read, created_at
                ) VALUES (?, 'document', 'New Document', ?, '/documents', 0, NOW())
            ";

            $this->db->query($sql, [$documentData['employee_id'], $message]);

            // Send email notification
            $this->sendEmailNotification($documentData['email'], 'New Document Uploaded', $message);

            Logger::info("Document upload notification sent to employee: {$documentData['employee_id']}");
            return true;
        } catch (Exception $e) {
            Logger::error("Failed to send document upload notification: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Send system announcement notification
     */
    public function sendSystemAnnouncement(array $data): bool
    {
        try {
            $sql = "
                INSERT INTO notifications (
                    employee_id, type, title, message, action_url, is_read, created_at
                ) VALUES (?, 'announcement', ?, ?, ?, 0, NOW())
            ";

            $employees = $this->getEmployeesForAnnouncement($data['target_audience'] ?? 'all');
            $success = true;

            foreach ($employees as $employee) {
                try {
                    $this->db->query($sql, [
                        $employee['id'],
                        $data['title'],
                        $data['message'],
                        $data['action_url'] ?? ''
                    ]);

                    // Send email notification
                    $this->sendEmailNotification($employee['email'], $data['title'], $data['message']);
                } catch (Exception $e) {
                    Logger::error("Failed to send announcement to employee {$employee['id']}: " . $e->getMessage());
                    $success = false;
                }
            }

            if ($success) {
                Logger::info("System announcement sent to " . count($employees) . " employees");
            }

            return $success;
        } catch (Exception $e) {
            Logger::error("Failed to send system announcement: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Send birthday notification
     */
    public function sendBirthdayNotifications(): int
    {
        $sentCount = 0;

        try {
            $sql = "
                SELECT id, first_name, last_name, email
                FROM employees
                WHERE DATE(date_of_birth) = DATE(NOW())
                AND status = 'active'
            ";

            $employees = $this->db->query($sql);

            foreach ($employees as $employee) {
                $message = "Happy Birthday, {$employee['first_name']} {$employee['last_name']}! 🎉";
                
                // Create notification
                $notifSql = "
                    INSERT INTO notifications (
                        employee_id, type, title, message, is_read, created_at
                    ) VALUES (?, 'birthday', 'Happy Birthday!', ?, 0, NOW())
                ";

                $this->db->query($notifSql, [$employee['id'], $message]);

                // Send email notification
                $this->sendEmailNotification($employee['email'], 'Happy Birthday!', $message);

                $sentCount++;
            }

            if ($sentCount > 0) {
                Logger::info("Birthday notifications sent to {$sentCount} employees");
            }

            return $sentCount;
        } catch (Exception $e) {
            Logger::error("Failed to send birthday notifications: " . $e->getMessage());
            return 0;
        }
    }

    /**
     * Send work anniversary notification
     */
    public function sendAnniversaryNotifications(): int
    {
        $sentCount = 0;

        try {
            $sql = "
                SELECT 
                    id, first_name, last_name, email,
                    TIMESTAMPDIFF(YEAR, hire_date, CURDATE()) as years_of_service
                FROM employees
                WHERE DATE(hire_date) = DATE(NOW())
                AND status = 'active'
            ";

            $employees = $this->db->query($sql);

            foreach ($employees as $employee) {
                $years = $employee['years_of_service'];
                $message = "Congratulations on your {$years} year work anniversary, {$employee['first_name']} {$employee['last_name']}! 🎊";
                
                // Create notification
                $notifSql = "
                    INSERT INTO notifications (
                        employee_id, type, title, message, is_read, created_at
                    ) VALUES (?, 'anniversary', 'Work Anniversary', ?, 0, NOW())
                ";

                $this->db->query($notifSql, [$employee['id'], $message]);

                // Send email notification
                $this->sendEmailNotification($employee['email'], 'Work Anniversary', $message);

                $sentCount++;
            }

            if ($sentCount > 0) {
                Logger::info("Anniversary notifications sent to {$sentCount} employees");
            }

            return $sentCount;
        } catch (Exception $e) {
            Logger::error("Failed to send anniversary notifications: " . $e->getMessage());
            return 0;
        }
    }

    /**
     * Get notifications for employee
     */
    public function getEmployeeNotifications(int $employeeId, int $limit = 50): array
    {
        $sql = "
            SELECT 
                id, type, title, message, action_url, is_read, created_at
            FROM notifications
            WHERE employee_id = ?
            ORDER BY created_at DESC
            LIMIT ?
        ";

        return $this->db->query($sql, [$employeeId, $limit]);
    }

    /**
     * Mark notification as read
     */
    public function markAsRead(int $notificationId, int $employeeId): bool
    {
        $sql = "
            UPDATE notifications 
            SET is_read = 1, read_at = NOW()
            WHERE id = ? AND employee_id = ?
        ";

        $result = $this->db->query($sql, [$notificationId, $employeeId]);
        
        if ($result) {
            Logger::info("Notification marked as read: {$notificationId}");
        }

        return $result;
    }

    /**
     * Mark all notifications as read for employee
     */
    public function markAllAsRead(int $employeeId): int
    {
        $sql = "
            UPDATE notifications 
            SET is_read = 1, read_at = NOW()
            WHERE employee_id = ? AND is_read = 0
        ";

        $result = $this->db->query($sql, [$employeeId]);
        
        if ($result) {
            Logger::info("All notifications marked as read for employee: {$employeeId}");
        }

        return $result;
    }

    /**
     * Delete notification
     */
    public function deleteNotification(int $notificationId, int $employeeId): bool
    {
        $sql = "DELETE FROM notifications WHERE id = ? AND employee_id = ?";
        $result = $this->db->query($sql, [$notificationId, $employeeId]);
        
        if ($result) {
            Logger::info("Notification deleted: {$notificationId}");
        }

        return $result;
    }

    /**
     * Get unread notification count for employee
     */
    public function getUnreadCount(int $employeeId): int
    {
        $sql = "
            SELECT COUNT(*) as count
            FROM notifications
            WHERE employee_id = ? AND is_read = 0
        ";

        $result = $this->db->query($sql, [$employeeId]);
        return $result ? $result[0]['count'] : 0;
    }

    /**
     * Get notification statistics
     */
    public function getNotificationStatistics(): array
    {
        $sql = "
            SELECT 
                COUNT(*) as total_notifications,
                COUNT(CASE WHEN is_read = 0 THEN 1 END) as unread_notifications,
                COUNT(CASE WHEN is_read = 1 THEN 1 END) as read_notifications,
                COUNT(CASE WHEN type = 'info' THEN 1 END) as info_notifications,
                COUNT(CASE WHEN type = 'success' THEN 1 END) as success_notifications,
                COUNT(CASE WHEN type = 'warning' THEN 1 END) as warning_notifications,
                COUNT(CASE WHEN type = 'error' THEN 1 END) as error_notifications,
                COUNT(CASE WHEN created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY) THEN 1 END) as last_7_days,
                COUNT(CASE WHEN created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY) THEN 1 END) as last_30_days
            FROM notifications
        ";

        $result = $this->db->query($sql);
        return $result ? $result[0] : [];
    }

    // Private helper methods

    private function sendEmailNotification(string $email, string $subject, string $message): bool
    {
        // This would integrate with an email service like PHPMailer, SendGrid, etc.
        // For now, we'll just log the email
        Logger::info("Email notification sent to: {$email}, Subject: {$subject}");
        
        // In production, you would implement actual email sending:
        /*
        $mail = new PHPMailer(true);
        $mail->setFrom('noreply@yourcompany.com', 'HRMS');
        $mail->addAddress($email);
        $mail->Subject = $subject);
        $mail->Body = $message;
        $mail->send();
        */
        
        return true;
    }

    private function getEmployeesForAnnouncement(string $targetAudience): array
    {
        switch ($targetAudience) {
            case 'all':
                $whereClause = "WHERE status = 'active'";
                break;
            case 'hr':
                $whereClause = "WHERE status = 'active' AND department_id IN (SELECT id FROM departments WHERE name LIKE '%HR%')";
                break;
            case 'managers':
                $whereClause = "WHERE status = 'active' AND id IN (SELECT DISTINCT manager_id FROM employees WHERE manager_id IS NOT NULL)";
                break;
            case 'employees':
                $whereClause = "WHERE status = 'active' AND position_title NOT LIKE '%Manager%' AND position_title NOT LIKE '%Director%'";
                break;
            default:
                $whereClause = "WHERE status = 'active'";
        }

        $sql = "SELECT id, first_name, last_name, email FROM employees {$whereClause}";
        return $this->db->query($sql);
    }
}
