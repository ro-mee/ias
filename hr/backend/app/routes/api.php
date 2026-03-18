<?php

/**
 * API Routes
 * Enterprise HRMS API Endpoints
 */

// Get router instance
$router = $GLOBALS['router'];

// =============================================
// AUTHENTICATION ROUTES
// =============================================
$router->post('/api/auth/login', 'AuthController@login');
$router->post('/api/auth/register', 'AuthController@register');
$router->post('/api/auth/refresh', 'AuthController@refresh');
$router->post('/api/auth/logout', 'AuthController@logout');
$router->post('/api/auth/forgot-password', 'AuthController@forgotPassword');
$router->post('/api/auth/reset-password', 'AuthController@resetPassword');

// Protected auth routes
$router->get('/api/auth/profile', 'AuthController@profile', ['AuthMiddleware']);
$router->put('/api/auth/profile', 'AuthController@updateProfile', ['AuthMiddleware']);
$router->post('/api/auth/change-password', 'AuthController@changePassword', ['AuthMiddleware']);

// =============================================
// EMPLOYEE MANAGEMENT ROUTES
// =============================================

// Public routes (with optional auth)
$router->get('/api/employees/search', 'EmployeeController@search', ['AuthMiddleware:optional']);

// Protected routes
$router->get('/api/employees', 'EmployeeController@index', ['AuthMiddleware', 'RBACMiddleware:departmentAccess']);
$router->post('/api/employees', 'EmployeeController@store', ['AuthMiddleware', 'RBACMiddleware:hrAccess']);
$router->get('/api/employees/{id}', 'EmployeeController@show', ['AuthMiddleware', 'RBACMiddleware:selfAccess']);
$router->put('/api/employees/{id}', 'EmployeeController@update', ['AuthMiddleware', 'RBACMiddleware:selfAccess']);
$router->delete('/api/employees/{id}', 'EmployeeController@destroy', ['AuthMiddleware', 'RBACMiddleware:hrAccess']);

// Employee specific routes
$router->get('/api/employees/{id}/profile', 'EmployeeController@profile', ['AuthMiddleware', 'RBACMiddleware:selfAccess']);
$router->put('/api/employees/{id}/profile', 'EmployeeController@updateProfile', ['AuthMiddleware', 'RBACMiddleware:selfAccess']);
$router->get('/api/employees/{id}/salary', 'EmployeeController@getSalary', ['AuthMiddleware', 'RBACMiddleware:financialAccess']);
$router->put('/api/employees/{id}/salary', 'EmployeeController@updateSalary', ['AuthMiddleware', 'RBACMiddleware:financialAccess']);

// =============================================
// ATTENDANCE ROUTES
// =============================================
$router->get('/api/attendance', 'AttendanceController@index', ['AuthMiddleware', 'RBACMiddleware:departmentAccess']);
$router->post('/api/attendance/clock-in', 'AttendanceController@clockIn', ['AuthMiddleware']);
$router->post('/api/attendance/clock-out', 'AttendanceController@clockOut', ['AuthMiddleware']);
$router->get('/api/attendance/my-records', 'AttendanceController@myRecords', ['AuthMiddleware']);
$router->put('/api/attendance/{id}', 'AttendanceController@update', ['AuthMiddleware', 'RBACMiddleware:departmentAccess']);
$router->post('/api/attendance/{id}/adjust', 'AttendanceController@requestAdjustment', ['AuthMiddleware']);
$router->put('/api/attendance/{id}/approve', 'AttendanceController@approveAdjustment', ['AuthMiddleware', 'RBACMiddleware:departmentAccess']);

// Attendance reports
$router->get('/api/attendance/reports/summary', 'AttendanceController@summaryReport', ['AuthMiddleware', 'RBACMiddleware:departmentAccess']);
$router->get('/api/attendance/reports/monthly', 'AttendanceController@monthlyReport', ['AuthMiddleware', 'RBACMiddleware:departmentAccess']);

// =============================================
// LEAVE MANAGEMENT ROUTES
// =============================================
$router->get('/api/leaves/types', 'LeaveController@getTypes', ['AuthMiddleware']);
$router->get('/api/leaves/balance', 'LeaveController@getBalance', ['AuthMiddleware']);
$router->get('/api/leaves', 'LeaveController@index', ['AuthMiddleware', 'RBACMiddleware:departmentAccess']);
$router->post('/api/leaves', 'LeaveController@store', ['AuthMiddleware']);
$router->get('/api/leaves/{id}', 'LeaveController@show', ['AuthMiddleware']);
$router->put('/api/leaves/{id}', 'LeaveController@update', ['AuthMiddleware']);
$router->delete('/api/leaves/{id}', 'LeaveController@destroy', ['AuthMiddleware']);
$router->put('/api/leaves/{id}/approve', 'LeaveController@approve', ['AuthMiddleware', 'RBACMiddleware:departmentAccess']);
$router->put('/api/leaves/{id}/reject', 'LeaveController@reject', ['AuthMiddleware', 'RBACMiddleware:departmentAccess']);

// Leave reports
$router->get('/api/leaves/reports/summary', 'LeaveController@summaryReport', ['AuthMiddleware', 'RBACMiddleware:departmentAccess']);
$router->get('/api/leaves/reports/balance', 'LeaveController@balanceReport', ['AuthMiddleware', 'RBACMiddleware:departmentAccess']);

// =============================================
// PAYROLL ROUTES
// =============================================
$router->get('/api/payroll/periods', 'PayrollController@getPeriods', ['AuthMiddleware']);
$router->get('/api/payroll/periods/{id}', 'PayrollController@getPeriod', ['AuthMiddleware']);
$router->post('/api/payroll/periods', 'PayrollController@createPeriod', ['AuthMiddleware', 'RBACMiddleware:financialAccess']);
$router->get('/api/payroll', 'PayrollController@index', ['AuthMiddleware', 'RBACMiddleware:financialAccess']);
$router->post('/api/payroll/generate', 'PayrollController@generate', ['AuthMiddleware', 'RBACMiddleware:financialAccess']);
$router->get('/api/payroll/{id}', 'PayrollController@show', ['AuthMiddleware']);
$router->put('/api/payroll/{id}/approve', 'PayrollController@approve', ['AuthMiddleware', 'RBACMiddleware:financialAccess']);
$router->get('/api/payroll/{id}/payslip', 'PayrollController@getPayslip', ['AuthMiddleware']);

// Salary structure
$router->get('/api/payroll/salary-structure', 'PayrollController@getSalaryStructure', ['AuthMiddleware', 'RBACMiddleware:financialAccess']);
$router->post('/api/payroll/salary-structure', 'PayrollController@createSalaryStructure', ['AuthMiddleware', 'RBACMiddleware:financialAccess']);
$router->put('/api/payroll/salary-structure/{id}', 'PayrollController@updateSalaryStructure', ['AuthMiddleware', 'RBACMiddleware:financialAccess']);

// =============================================
// RECRUITMENT ROUTES
// =============================================
$router->get('/api/recruitment/jobs', 'RecruitmentController@getJobs', ['AuthMiddleware', 'RBACMiddleware:recruitmentAccess']);
$router->post('/api/recruitment/jobs', 'RecruitmentController@createJob', ['AuthMiddleware', 'RBACMiddleware:recruitmentAccess']);
$router->get('/api/recruitment/jobs/{id}', 'RecruitmentController@getJob', ['AuthMiddleware', 'RBACMiddleware:recruitmentAccess']);
$router->put('/api/recruitment/jobs/{id}', 'RecruitmentController@updateJob', ['AuthMiddleware', 'RBACMiddleware:recruitmentAccess']);
$router->delete('/api/recruitment/jobs/{id}', 'RecruitmentController@deleteJob', ['AuthMiddleware', 'RBACMiddleware:recruitmentAccess']);

// Applicants
$router->get('/api/recruitment/applicants', 'RecruitmentController@getApplicants', ['AuthMiddleware', 'RBACMiddleware:recruitmentAccess']);
$router->post('/api/recruitment/applicants', 'RecruitmentController@createApplicant', ['AuthMiddleware', 'RBACMiddleware:recruitmentAccess']);
$router->get('/api/recruitment/applicants/{id}', 'RecruitmentController@getApplicant', ['AuthMiddleware', 'RBACMiddleware:recruitmentAccess']);
$router->put('/api/recruitment/applicants/{id}', 'RecruitmentController@updateApplicant', ['AuthMiddleware', 'RBACMiddleware:recruitmentAccess']);

// Applications
$router->get('/api/recruitment/applications', 'RecruitmentController@getApplications', ['AuthMiddleware', 'RBACMiddleware:recruitmentAccess']);
$router->post('/api/recruitment/applications', 'RecruitmentController@createApplication', ['AuthMiddleware', 'RBACMiddleware:recruitmentAccess']);
$router->get('/api/recruitment/applications/{id}', 'RecruitmentController@getApplication', ['AuthMiddleware', 'RBACMiddleware:recruitmentAccess']);
$router->put('/api/recruitment/applications/{id}/status', 'RecruitmentController@updateApplicationStatus', ['AuthMiddleware', 'RBACMiddleware:recruitmentAccess']);

// Interviews
$router->get('/api/recruitment/interviews', 'RecruitmentController@getInterviews', ['AuthMiddleware', 'RBACMiddleware:recruitmentAccess']);
$router->post('/api/recruitment/interviews', 'RecruitmentController@createInterview', ['AuthMiddleware', 'RBACMiddleware:recruitmentAccess']);
$router->put('/api/recruitment/interviews/{id}', 'RecruitmentController@updateInterview', ['AuthMiddleware', 'RBACMiddleware:recruitmentAccess']);

// =============================================
// PERFORMANCE MANAGEMENT ROUTES
// =============================================
$router->get('/api/performance/cycles', 'PerformanceController@getCycles', ['AuthMiddleware']);
$router->post('/api/performance/cycles', 'PerformanceController@createCycle', ['AuthMiddleware', 'RBACMiddleware:hrAccess']);
$router->get('/api/performance/cycles/{id}', 'PerformanceController@getCycle', ['AuthMiddleware']);
$router->put('/api/performance/cycles/{id}', 'PerformanceController@updateCycle', ['AuthMiddleware', 'RBACMiddleware:hrAccess']);

// Reviews
$router->get('/api/performance/reviews', 'PerformanceController@getReviews', ['AuthMiddleware', 'RBACMiddleware:departmentAccess']);
$router->post('/api/performance/reviews', 'PerformanceController@createReview', ['AuthMiddleware']);
$router->get('/api/performance/reviews/{id}', 'PerformanceController@getReview', ['AuthMiddleware']);
$router->put('/api/performance/reviews/{id}', 'PerformanceController@updateReview', ['AuthMiddleware']);
$router->put('/api/performance/reviews/{id}/submit', 'PerformanceController@submitReview', ['AuthMiddleware']);
$router->put('/api/performance/reviews/{id}/approve', 'PerformanceController@approveReview', ['AuthMiddleware', 'RBACMiddleware:departmentAccess']);

// =============================================
// TRAINING ROUTES
// =============================================
$router->get('/api/training/programs', 'TrainingController@getPrograms', ['AuthMiddleware']);
$router->post('/api/training/programs', 'TrainingController@createProgram', ['AuthMiddleware', 'RBACMiddleware:hrAccess']);
$router->get('/api/training/programs/{id}', 'TrainingController@getProgram', ['AuthMiddleware']);
$router->put('/api/training/programs/{id}', 'TrainingController@updateProgram', ['AuthMiddleware', 'RBACMiddleware:hrAccess']);

// Training enrollments
$router->get('/api/training/enrollments', 'TrainingController@getEnrollments', ['AuthMiddleware']);
$router->post('/api/training/enroll', 'TrainingController@enroll', ['AuthMiddleware']);
$router->put('/api/training/enrollments/{id}', 'TrainingController@updateEnrollment', ['AuthMiddleware']);

// =============================================
// DOCUMENT MANAGEMENT ROUTES
// =============================================
$router->get('/api/documents/categories', 'DocumentController@getCategories', ['AuthMiddleware']);
$router->get('/api/documents', 'DocumentController@index', ['AuthMiddleware']);
$router->post('/api/documents', 'DocumentController@store', ['AuthMiddleware']);
$router->get('/api/documents/{id}', 'DocumentController@show', ['AuthMiddleware']);
$router->put('/api/documents/{id}', 'DocumentController@update', ['AuthMiddleware']);
$router->delete('/api/documents/{id}', 'DocumentController@destroy', ['AuthMiddleware']);
$router->get('/api/documents/{id}/download', 'DocumentController@download', ['AuthMiddleware']);

// =============================================
// REPORTS ROUTES
// =============================================
$router->get('/api/reports/employees', 'ReportController@employeeReports', ['AuthMiddleware', 'RBACMiddleware:departmentAccess']);
$router->get('/api/reports/attendance', 'ReportController@attendanceReports', ['AuthMiddleware', 'RBACMiddleware:departmentAccess']);
$router->get('/api/reports/payroll', 'ReportController@payrollReports', ['AuthMiddleware', 'RBACMiddleware:financialAccess']);
$router->get('/api/reports/leaves', 'ReportController@leaveReports', ['AuthMiddleware', 'RBACMiddleware:departmentAccess']);
$router->get('/api/reports/recruitment', 'ReportController@recruitmentReports', ['AuthMiddleware', 'RBACMiddleware:recruitmentAccess']);
$router->get('/api/reports/performance', 'ReportController@performanceReports', ['AuthMiddleware', 'RBACMiddleware:departmentAccess']);
$router->get('/api/reports/dashboard', 'ReportController@dashboardData', ['AuthMiddleware']);

// =============================================
// NOTIFICATIONS ROUTES
// =============================================
$router->get('/api/notifications', 'NotificationController@index', ['AuthMiddleware']);
$router->put('/api/notifications/{id}/read', 'NotificationController@markAsRead', ['AuthMiddleware']);
$router->put('/api/notifications/read-all', 'NotificationController@markAllAsRead', ['AuthMiddleware']);
$router->delete('/api/notifications/{id}', 'NotificationController@delete', ['AuthMiddleware']);

// =============================================
// ADMIN ROUTES
// =============================================
$router->get('/api/admin/system-info', 'AdminController@getSystemInfo', ['AuthMiddleware', 'RBACMiddleware:adminAccess']);
$router->get('/api/admin/users', 'AdminController@getUsers', ['AuthMiddleware', 'RBACMiddleware:adminAccess']);
$router->post('/api/admin/users', 'AdminController@createUser', ['AuthMiddleware', 'RBACMiddleware:adminAccess']);
$router->put('/api/admin/users/{id}', 'AdminController@updateUser', ['AuthMiddleware', 'RBACMiddleware:adminAccess']);
$router->delete('/api/admin/users/{id}', 'AdminController@deleteUser', ['AuthMiddleware', 'RBACMiddleware:adminAccess']);
$router->put('/api/admin/users/{id}/activate', 'AdminController@activateUser', ['AuthMiddleware', 'RBACMiddleware:adminAccess']);
$router->put('/api/admin/users/{id}/deactivate', 'AdminController@deactivateUser', ['AuthMiddleware', 'RBACMiddleware:adminAccess']);

// System settings
$router->get('/api/admin/settings', 'AdminController@getSettings', ['AuthMiddleware', 'RBACMiddleware:adminAccess']);
$router->put('/api/admin/settings', 'AdminController@updateSettings', ['AuthMiddleware', 'RBACMiddleware:adminAccess']);

// Audit logs
$router->get('/api/admin/audit-logs', 'AdminController@getAuditLogs', ['AuthMiddleware', 'RBACMiddleware:adminAccess']);

// Backup and restore
$router->post('/api/admin/backup', 'AdminController@createBackup', ['AuthMiddleware', 'RBACMiddleware:adminAccess']);
$router->post('/api/admin/restore', 'AdminController@restoreBackup', ['AuthMiddleware', 'RBACMiddleware:adminAccess']);

// =============================================
// UTILITY ROUTES
// =============================================
$router->get('/api/utils/timezones', 'UtilityController@getTimezones', ['AuthMiddleware']);
$router->get('/api/utils/currencies', 'UtilityController@getCurrencies', ['AuthMiddleware']);
$router->get('/api/utils/countries', 'UtilityController@getCountries', ['AuthMiddleware']);
$router->get('/api/utils/departments', 'UtilityController@getDepartments', ['AuthMiddleware']);
$router->get('/api/utils/positions', 'UtilityController@getPositions', ['AuthMiddleware']);

// Health check
$router->get('/api/health', function($request, $response) {
    $response->success([
        'status' => 'healthy',
        'timestamp' => date('Y-m-d H:i:s'),
        'version' => APP_VERSION
    ]);
});

// =============================================
// ERROR HANDLING FOR 404
// =============================================
$router->set404Handler(function($request, $response) {
    $response->notFound('API endpoint not found');
});
