-- =============================================
-- Enterprise HRMS Database Schema
-- MySQL 8.0+ Compatible
-- =============================================

-- Enable strict mode and better character set
SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;
SET sql_mode = 'STRICT_TRANS_TABLES,NO_ZERO_DATE,NO_ZERO_IN_DATE,ERROR_FOR_DIVISION_BY_ZERO';

-- =============================================
-- CORE SYSTEM TABLES
-- =============================================

-- Users table for authentication
CREATE TABLE users (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    employee_id BIGINT UNSIGNED UNIQUE,
    email VARCHAR(255) NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    role ENUM('super_admin', 'hr_director', 'department_manager', 'finance_manager', 'hr_specialist', 'recruitment_officer', 'employee') NOT NULL,
    is_active BOOLEAN DEFAULT TRUE,
    email_verified BOOLEAN DEFAULT FALSE,
    last_login_at TIMESTAMP NULL,
    password_changed_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    failed_login_attempts INT DEFAULT 0,
    locked_until TIMESTAMP NULL,
    two_factor_secret VARCHAR(255) NULL,
    two_factor_enabled BOOLEAN DEFAULT FALSE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    deleted_at TIMESTAMP NULL,
    
    INDEX idx_email (email),
    INDEX idx_employee_id (employee_id),
    INDEX idx_role (role),
    INDEX idx_active (is_active),
    INDEX idx_created_at (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- User sessions for JWT refresh tokens
CREATE TABLE user_sessions (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id BIGINT UNSIGNED NOT NULL,
    refresh_token VARCHAR(512) NOT NULL UNIQUE,
    device_info JSON NULL,
    ip_address VARCHAR(45) NULL,
    user_agent TEXT NULL,
    expires_at TIMESTAMP NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    last_used_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    INDEX idx_user_id (user_id),
    INDEX idx_refresh_token (refresh_token),
    INDEX idx_expires_at (expires_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =============================================
-- ORGANIZATION STRUCTURE
-- =============================================

-- Company information
CREATE TABLE companies (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(255) NOT NULL,
    code VARCHAR(50) NOT NULL UNIQUE,
    tax_id VARCHAR(100) NULL,
    registration_number VARCHAR(100) NULL,
    address TEXT NULL,
    phone VARCHAR(50) NULL,
    email VARCHAR(255) NULL,
    website VARCHAR(255) NULL,
    logo_url VARCHAR(500) NULL,
    settings JSON NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    deleted_at TIMESTAMP NULL,
    
    INDEX idx_code (code),
    INDEX idx_name (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Departments
CREATE TABLE departments (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    company_id BIGINT UNSIGNED NOT NULL,
    name VARCHAR(255) NOT NULL,
    code VARCHAR(50) NOT NULL,
    parent_id BIGINT UNSIGNED NULL,
    manager_id BIGINT UNSIGNED NULL,
    description TEXT NULL,
    budget DECIMAL(15,2) DEFAULT 0.00,
    is_active BOOLEAN DEFAULT TRUE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    deleted_at TIMESTAMP NULL,
    
    FOREIGN KEY (company_id) REFERENCES companies(id) ON DELETE CASCADE,
    FOREIGN KEY (parent_id) REFERENCES departments(id) ON DELETE SET NULL,
    FOREIGN KEY (manager_id) REFERENCES employees(id) ON DELETE SET NULL,
    UNIQUE KEY unique_dept_code (company_id, code),
    INDEX idx_company_id (company_id),
    INDEX idx_parent_id (parent_id),
    INDEX idx_manager_id (manager_id),
    INDEX idx_active (is_active)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Positions/Jobs
CREATE TABLE positions (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    company_id BIGINT UNSIGNED NOT NULL,
    department_id BIGINT UNSIGNED NOT NULL,
    title VARCHAR(255) NOT NULL,
    code VARCHAR(50) NOT NULL,
    description TEXT NULL,
    requirements TEXT NULL,
    responsibilities TEXT NULL,
    job_level ENUM('entry', 'junior', 'mid', 'senior', 'lead', 'manager', 'director', 'executive') NOT NULL,
    employment_type ENUM('full_time', 'part_time', 'contract', 'intern', 'temporary') NOT NULL,
    min_salary DECIMAL(12,2) NULL,
    max_salary DECIMAL(12,2) NULL,
    currency VARCHAR(3) DEFAULT 'USD',
    is_active BOOLEAN DEFAULT TRUE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    deleted_at TIMESTAMP NULL,
    
    FOREIGN KEY (company_id) REFERENCES companies(id) ON DELETE CASCADE,
    FOREIGN KEY (department_id) REFERENCES departments(id) ON DELETE CASCADE,
    UNIQUE KEY unique_position_code (company_id, code),
    INDEX idx_company_id (company_id),
    INDEX idx_department_id (department_id),
    INDEX idx_title (title),
    INDEX idx_level (job_level),
    INDEX idx_active (is_active)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =============================================
-- EMPLOYEE MANAGEMENT
-- =============================================

-- Employees master table
CREATE TABLE employees (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    company_id BIGINT UNSIGNED NOT NULL,
    department_id BIGINT UNSIGNED NOT NULL,
    position_id BIGINT UNSIGNED NOT NULL,
    employee_number VARCHAR(50) NOT NULL UNIQUE,
    first_name VARCHAR(100) NOT NULL,
    last_name VARCHAR(100) NOT NULL,
    middle_name VARCHAR(100) NULL,
    full_name VARCHAR(255) GENERATED ALWAYS AS (CONCAT(first_name, ' ', IFNULL(middle_name, ''), ' ', last_name)) STORED,
    email VARCHAR(255) NOT NULL UNIQUE,
    phone VARCHAR(50) NULL,
    date_of_birth DATE NULL,
    gender ENUM('male', 'female', 'other') NULL,
    marital_status ENUM('single', 'married', 'divorced', 'widowed') NULL,
    nationality VARCHAR(100) NULL,
    national_id VARCHAR(100) NULL,
    passport_number VARCHAR(100) NULL,
    address TEXT NULL,
    emergency_contact_name VARCHAR(255) NULL,
    emergency_contact_phone VARCHAR(50) NULL,
    emergency_contact_relationship VARCHAR(100) NULL,
    hire_date DATE NOT NULL,
    confirmation_date DATE NULL,
    employment_status ENUM('active', 'probation', 'terminated', 'resigned', 'retired', 'suspended') DEFAULT 'active',
    termination_date DATE NULL,
    termination_reason TEXT NULL,
    manager_id BIGINT UNSIGNED NULL,
    work_schedule_id BIGINT UNSIGNED NULL,
    salary DECIMAL(12,2) NULL,
    currency VARCHAR(3) DEFAULT 'USD',
    bank_name VARCHAR(255) NULL,
    bank_account_number VARCHAR(100) NULL,
    bank_routing_number VARCHAR(100) NULL,
    tax_id VARCHAR(100) NULL,
    social_security_number VARCHAR(100) NULL,
    profile_picture_url VARCHAR(500) NULL,
    skills JSON NULL,
    certifications JSON NULL,
    education JSON NULL,
    experience JSON NULL,
    is_active BOOLEAN DEFAULT TRUE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    deleted_at TIMESTAMP NULL,
    
    FOREIGN KEY (company_id) REFERENCES companies(id) ON DELETE CASCADE,
    FOREIGN KEY (department_id) REFERENCES departments(id) ON DELETE RESTRICT,
    FOREIGN KEY (position_id) REFERENCES positions(id) ON DELETE RESTRICT,
    FOREIGN KEY (manager_id) REFERENCES employees(id) ON DELETE SET NULL,
    FOREIGN KEY (work_schedule_id) REFERENCES work_schedules(id) ON DELETE SET NULL,
    INDEX idx_company_id (company_id),
    INDEX idx_department_id (department_id),
    INDEX idx_position_id (position_id),
    INDEX idx_employee_number (employee_number),
    INDEX idx_email (email),
    INDEX idx_name (first_name, last_name),
    INDEX idx_manager_id (manager_id),
    INDEX idx_status (employment_status),
    INDEX idx_hire_date (hire_date),
    INDEX idx_active (is_active)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Work schedules
CREATE TABLE work_schedules (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    company_id BIGINT UNSIGNED NOT NULL,
    name VARCHAR(255) NOT NULL,
    description TEXT NULL,
    monday_in TIME NULL,
    monday_out TIME NULL,
    tuesday_in TIME NULL,
    tuesday_out TIME NULL,
    wednesday_in TIME NULL,
    wednesday_out TIME NULL,
    thursday_in TIME NULL,
    thursday_out TIME NULL,
    friday_in TIME NULL,
    friday_out TIME NULL,
    saturday_in TIME NULL,
    saturday_out TIME NULL,
    sunday_in TIME NULL,
    sunday_out TIME NULL,
    total_hours_per_week DECIMAL(4,2) DEFAULT 40.00,
    break_duration INT DEFAULT 60, -- minutes
    timezone VARCHAR(50) DEFAULT 'UTC',
    is_active BOOLEAN DEFAULT TRUE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    deleted_at TIMESTAMP NULL,
    
    FOREIGN KEY (company_id) REFERENCES companies(id) ON DELETE CASCADE,
    INDEX idx_company_id (company_id),
    INDEX idx_active (is_active)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =============================================
-- ATTENDANCE & TIME TRACKING
-- =============================================

-- Attendance records
CREATE TABLE attendance (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    employee_id BIGINT UNSIGNED NOT NULL,
    date DATE NOT NULL,
    clock_in_time TIMESTAMP NULL,
    clock_out_time TIMESTAMP NULL,
    break_start_time TIMESTAMP NULL,
    break_end_time TIMESTAMP NULL,
    total_work_hours DECIMAL(5,2) NULL,
    overtime_hours DECIMAL(5,2) DEFAULT 0.00,
    late_minutes INT DEFAULT 0,
    early_departure_minutes INT DEFAULT 0,
    status ENUM('present', 'absent', 'late', 'early_departure', 'half_day', 'holiday', 'leave') DEFAULT 'present',
    notes TEXT NULL,
    location_in JSON NULL, -- GPS coordinates for clock in
    location_out JSON NULL, -- GPS coordinates for clock out
    device_info JSON NULL,
    approved_by BIGINT UNSIGNED NULL,
    approved_at TIMESTAMP NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    
    FOREIGN KEY (employee_id) REFERENCES employees(id) ON DELETE CASCADE,
    FOREIGN KEY (approved_by) REFERENCES employees(id) ON DELETE SET NULL,
    UNIQUE KEY unique_employee_date (employee_id, date),
    INDEX idx_employee_id (employee_id),
    INDEX idx_date (date),
    INDEX idx_status (status),
    INDEX idx_clock_in (clock_in_time),
    INDEX idx_clock_out (clock_out_time)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Attendance adjustments
CREATE TABLE attendance_adjustments (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    attendance_id BIGINT UNSIGNED NOT NULL,
    employee_id BIGINT UNSIGNED NOT NULL,
    requested_by BIGINT UNSIGNED NOT NULL,
    approved_by BIGINT UNSIGNED NULL,
    original_clock_in TIMESTAMP NULL,
    original_clock_out TIMESTAMP NULL,
    new_clock_in TIMESTAMP NULL,
    new_clock_out TIMESTAMP NULL,
    reason TEXT NOT NULL,
    status ENUM('pending', 'approved', 'rejected') DEFAULT 'pending',
    approved_at TIMESTAMP NULL,
    rejection_reason TEXT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    
    FOREIGN KEY (attendance_id) REFERENCES attendance(id) ON DELETE CASCADE,
    FOREIGN KEY (employee_id) REFERENCES employees(id) ON DELETE CASCADE,
    FOREIGN KEY (requested_by) REFERENCES employees(id) ON DELETE CASCADE,
    FOREIGN KEY (approved_by) REFERENCES employees(id) ON DELETE SET NULL,
    INDEX idx_attendance_id (attendance_id),
    INDEX idx_employee_id (employee_id),
    INDEX idx_requested_by (requested_by),
    INDEX idx_status (status),
    INDEX idx_created_at (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =============================================
-- LEAVE MANAGEMENT
-- =============================================

-- Leave types
CREATE TABLE leave_types (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    company_id BIGINT UNSIGNED NOT NULL,
    name VARCHAR(255) NOT NULL,
    code VARCHAR(50) NOT NULL,
    description TEXT NULL,
    days_per_year INT DEFAULT 0,
    is_paid BOOLEAN DEFAULT TRUE,
    requires_approval BOOLEAN DEFAULT TRUE,
    requires_document BOOLEAN DEFAULT FALSE,
    max_consecutive_days INT NULL,
    prorate_on_joining BOOLEAN DEFAULT TRUE,
    encashment_allowed BOOLEAN DEFAULT FALSE,
    carry_forward_allowed BOOLEAN DEFAULT TRUE,
    max_carry_forward_days INT DEFAULT 0,
    is_active BOOLEAN DEFAULT TRUE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    deleted_at TIMESTAMP NULL,
    
    FOREIGN KEY (company_id) REFERENCES companies(id) ON DELETE CASCADE,
    UNIQUE KEY unique_leave_type_code (company_id, code),
    INDEX idx_company_id (company_id),
    INDEX idx_active (is_active)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Leave balances
CREATE TABLE leave_balances (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    employee_id BIGINT UNSIGNED NOT NULL,
    leave_type_id BIGINT UNSIGNED NOT NULL,
    year INT NOT NULL,
    total_days DECIMAL(5,2) DEFAULT 0.00,
    used_days DECIMAL(5,2) DEFAULT 0.00,
    pending_days DECIMAL(5,2) DEFAULT 0.00,
    carried_forward_days DECIMAL(5,2) DEFAULT 0.00,
    encashed_days DECIMAL(5,2) DEFAULT 0.00,
    adjusted_days DECIMAL(5,2) DEFAULT 0.00,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    
    FOREIGN KEY (employee_id) REFERENCES employees(id) ON DELETE CASCADE,
    FOREIGN KEY (leave_type_id) REFERENCES leave_types(id) ON DELETE CASCADE,
    UNIQUE KEY unique_employee_leave_year (employee_id, leave_type_id, year),
    INDEX idx_employee_id (employee_id),
    INDEX idx_leave_type_id (leave_type_id),
    INDEX idx_year (year)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Leave requests
CREATE TABLE leave_requests (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    employee_id BIGINT UNSIGNED NOT NULL,
    leave_type_id BIGINT UNSIGNED NOT NULL,
    start_date DATE NOT NULL,
    end_date DATE NOT NULL,
    total_days DECIMAL(5,2) NOT NULL,
    reason TEXT NULL,
    attachment_url VARCHAR(500) NULL,
    emergency_contact VARCHAR(255) NULL,
    status ENUM('draft', 'pending', 'approved', 'rejected', 'cancelled') DEFAULT 'pending',
    approved_by BIGINT UNSIGNED NULL,
    approved_at TIMESTAMP NULL,
    rejection_reason TEXT NULL,
    approver_notes TEXT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    
    FOREIGN KEY (employee_id) REFERENCES employees(id) ON DELETE CASCADE,
    FOREIGN KEY (leave_type_id) REFERENCES leave_types(id) ON DELETE RESTRICT,
    FOREIGN KEY (approved_by) REFERENCES employees(id) ON DELETE SET NULL,
    INDEX idx_employee_id (employee_id),
    INDEX idx_leave_type_id (leave_type_id),
    INDEX idx_dates (start_date, end_date),
    INDEX idx_status (status),
    INDEX idx_approved_by (approved_by),
    INDEX idx_created_at (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Leave approvers (workflow)
CREATE TABLE leave_approvers (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    employee_id BIGINT UNSIGNED NOT NULL,
    approver_id BIGINT UNSIGNED NOT NULL,
    level INT NOT NULL DEFAULT 1,
    is_active BOOLEAN DEFAULT TRUE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    
    FOREIGN KEY (employee_id) REFERENCES employees(id) ON DELETE CASCADE,
    FOREIGN KEY (approver_id) REFERENCES employees(id) ON DELETE CASCADE,
    UNIQUE KEY unique_employee_approver_level (employee_id, approver_id, level),
    INDEX idx_employee_id (employee_id),
    INDEX idx_approver_id (approver_id),
    INDEX idx_level (level)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =============================================
-- PAYROLL SYSTEM
-- =============================================

-- Payroll periods
CREATE TABLE payroll_periods (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    company_id BIGINT UNSIGNED NOT NULL,
    name VARCHAR(255) NOT NULL,
    start_date DATE NOT NULL,
    end_date DATE NOT NULL,
    payment_date DATE NOT NULL,
    status ENUM('draft', 'processing', 'processed', 'paid') DEFAULT 'draft',
    total_employees INT DEFAULT 0,
    total_gross_pay DECIMAL(15,2) DEFAULT 0.00,
    total_net_pay DECIMAL(15,2) DEFAULT 0.00,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    
    FOREIGN KEY (company_id) REFERENCES companies(id) ON DELETE CASCADE,
    INDEX idx_company_id (company_id),
    INDEX idx_dates (start_date, end_date),
    INDEX idx_status (status),
    INDEX idx_payment_date (payment_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Salary components
CREATE TABLE salary_components (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    company_id BIGINT UNSIGNED NOT NULL,
    name VARCHAR(255) NOT NULL,
    code VARCHAR(50) NOT NULL,
    description TEXT NULL,
    component_type ENUM('allowance', 'deduction', 'tax', 'contribution') NOT NULL,
    calculation_type ENUM('fixed', 'percentage', 'formula') NOT NULL,
    value DECIMAL(12,2) NULL,
    percentage_value DECIMAL(5,2) NULL,
    formula TEXT NULL,
    is_taxable BOOLEAN DEFAULT TRUE,
    is_active BOOLEAN DEFAULT TRUE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    deleted_at TIMESTAMP NULL,
    
    FOREIGN KEY (company_id) REFERENCES companies(id) ON DELETE CASCADE,
    UNIQUE KEY unique_component_code (company_id, code),
    INDEX idx_company_id (company_id),
    INDEX idx_type (component_type),
    INDEX idx_active (is_active)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Employee salary structure
CREATE TABLE employee_salary_structures (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    employee_id BIGINT UNSIGNED NOT NULL,
    company_id BIGINT UNSIGNED NOT NULL,
    effective_date DATE NOT NULL,
    basic_salary DECIMAL(12,2) NOT NULL,
    currency VARCHAR(3) DEFAULT 'USD',
    payment_method ENUM('bank_transfer', 'cash', 'check') DEFAULT 'bank_transfer',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    
    FOREIGN KEY (employee_id) REFERENCES employees(id) ON DELETE CASCADE,
    FOREIGN KEY (company_id) REFERENCES companies(id) ON DELETE CASCADE,
    INDEX idx_employee_id (employee_id),
    INDEX idx_company_id (company_id),
    INDEX idx_effective_date (effective_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Employee salary components
CREATE TABLE employee_salary_components (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    employee_id BIGINT UNSIGNED NOT NULL,
    salary_structure_id BIGINT UNSIGNED NOT NULL,
    component_id BIGINT UNSIGNED NOT NULL,
    value DECIMAL(12,2) NULL,
    percentage_value DECIMAL(5,2) NULL,
    is_active BOOLEAN DEFAULT TRUE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    
    FOREIGN KEY (employee_id) REFERENCES employees(id) ON DELETE CASCADE,
    FOREIGN KEY (salary_structure_id) REFERENCES employee_salary_structures(id) ON DELETE CASCADE,
    FOREIGN KEY (component_id) REFERENCES salary_components(id) ON DELETE CASCADE,
    INDEX idx_employee_id (employee_id),
    INDEX idx_salary_structure_id (salary_structure_id),
    INDEX idx_component_id (component_id),
    INDEX idx_active (is_active)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Payroll records
CREATE TABLE payroll_records (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    payroll_period_id BIGINT UNSIGNED NOT NULL,
    employee_id BIGINT UNSIGNED NOT NULL,
    basic_salary DECIMAL(12,2) NOT NULL,
    gross_pay DECIMAL(12,2) NOT NULL,
    total_deductions DECIMAL(12,2) DEFAULT 0.00,
    net_pay DECIMAL(12,2) NOT NULL,
    overtime_pay DECIMAL(12,2) DEFAULT 0.00,
    bonus DECIMAL(12,2) DEFAULT 0.00,
    commissions DECIMAL(12,2) DEFAULT 0.00,
    income_tax DECIMAL(12,2) DEFAULT 0.00,
    social_security DECIMAL(12,2) DEFAULT 0.00,
    other_deductions DECIMAL(12,2) DEFAULT 0.00,
    work_days INT DEFAULT 0,
    present_days INT DEFAULT 0,
    leave_days INT DEFAULT 0,
    absent_days INT DEFAULT 0,
    overtime_hours DECIMAL(5,2) DEFAULT 0.00,
    currency VARCHAR(3) DEFAULT 'USD',
    payslip_url VARCHAR(500) NULL,
    status ENUM('draft', 'calculated', 'approved', 'paid') DEFAULT 'draft',
    approved_by BIGINT UNSIGNED NULL,
    approved_at TIMESTAMP NULL,
    paid_at TIMESTAMP NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    
    FOREIGN KEY (payroll_period_id) REFERENCES payroll_periods(id) ON DELETE CASCADE,
    FOREIGN KEY (employee_id) REFERENCES employees(id) ON DELETE CASCADE,
    FOREIGN KEY (approved_by) REFERENCES employees(id) ON DELETE SET NULL,
    UNIQUE KEY unique_payroll_employee (payroll_period_id, employee_id),
    INDEX idx_payroll_period_id (payroll_period_id),
    INDEX idx_employee_id (employee_id),
    INDEX idx_status (status),
    INDEX idx_approved_by (approved_by)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Payroll component details
CREATE TABLE payroll_component_details (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    payroll_record_id BIGINT UNSIGNED NOT NULL,
    component_id BIGINT UNSIGNED NOT NULL,
    component_name VARCHAR(255) NOT NULL,
    component_type ENUM('allowance', 'deduction', 'tax', 'contribution') NOT NULL,
    amount DECIMAL(12,2) NOT NULL,
    calculation_basis TEXT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    
    FOREIGN KEY (payroll_record_id) REFERENCES payroll_records(id) ON DELETE CASCADE,
    FOREIGN KEY (component_id) REFERENCES salary_components(id) ON DELETE RESTRICT,
    INDEX idx_payroll_record_id (payroll_record_id),
    INDEX idx_component_id (component_id),
    INDEX idx_type (component_type)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =============================================
-- RECRUITMENT & APPLICANT TRACKING
-- =============================================

-- Job postings
CREATE TABLE job_postings (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    company_id BIGINT UNSIGNED NOT NULL,
    department_id BIGINT UNSIGNED NOT NULL,
    position_id BIGINT UNSIGNED NOT NULL,
    title VARCHAR(255) NOT NULL,
    description TEXT NOT NULL,
    requirements TEXT NULL,
    responsibilities TEXT NULL,
    benefits TEXT NULL,
    employment_type ENUM('full_time', 'part_time', 'contract', 'intern', 'temporary') NOT NULL,
    job_level ENUM('entry', 'junior', 'mid', 'senior', 'lead', 'manager', 'director', 'executive') NOT NULL,
    location VARCHAR(255) NULL,
    remote_option ENUM('on_site', 'hybrid', 'remote', 'flexible') DEFAULT 'on_site',
    min_experience_years INT DEFAULT 0,
    max_experience_years INT NULL,
    min_salary DECIMAL(12,2) NULL,
    max_salary DECIMAL(12,2) NULL,
    currency VARCHAR(3) DEFAULT 'USD',
    application_deadline DATE NULL,
    posted_by BIGINT UNSIGNED NOT NULL,
    status ENUM('draft', 'published', 'closed', 'filled') DEFAULT 'draft',
    posted_at TIMESTAMP NULL,
    closed_at TIMESTAMP NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    
    FOREIGN KEY (company_id) REFERENCES companies(id) ON DELETE CASCADE,
    FOREIGN KEY (department_id) REFERENCES departments(id) ON DELETE RESTRICT,
    FOREIGN KEY (position_id) REFERENCES positions(id) ON DELETE RESTRICT,
    FOREIGN KEY (posted_by) REFERENCES employees(id) ON DELETE RESTRICT,
    INDEX idx_company_id (company_id),
    INDEX idx_department_id (department_id),
    INDEX idx_position_id (position_id),
    INDEX idx_status (status),
    INDEX idx_posted_by (posted_by),
    INDEX idx_deadline (application_deadline)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Applicants
CREATE TABLE applicants (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    first_name VARCHAR(100) NOT NULL,
    last_name VARCHAR(100) NOT NULL,
    email VARCHAR(255) NOT NULL UNIQUE,
    phone VARCHAR(50) NULL,
    date_of_birth DATE NULL,
    gender ENUM('male', 'female', 'other') NULL,
    address TEXT NULL,
    current_company VARCHAR(255) NULL,
    current_position VARCHAR(255) NULL,
    experience_years DECIMAL(4,2) DEFAULT 0.00,
    expected_salary DECIMAL(12,2) NULL,
    notice_period_days INT NULL,
    linkedin_url VARCHAR(500) NULL,
    portfolio_url VARCHAR(500) NULL,
    resume_url VARCHAR(500) NULL,
    cover_letter TEXT NULL,
    skills JSON NULL,
    education JSON NULL,
    experience JSON NULL,
    source ENUM('website', 'linkedin', 'referral', 'job_board', 'campus', 'other') NULL,
    source_details VARCHAR(255) NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    
    INDEX idx_email (email),
    INDEX idx_name (first_name, last_name),
    INDEX idx_created_at (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Job applications
CREATE TABLE job_applications (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    job_posting_id BIGINT UNSIGNED NOT NULL,
    applicant_id BIGINT UNSIGNED NOT NULL,
    applied_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    status ENUM('applied', 'screening', 'shortlisted', 'interview_scheduled', 'interviewed', 'technical_test', 'background_check', 'offer_extended', 'offer_accepted', 'offer_declined', 'rejected', 'hired') DEFAULT 'applied',
    rejection_reason TEXT NULL,
    notes TEXT NULL,
    assigned_to BIGINT UNSIGNED NULL, -- Recruitment officer
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    
    FOREIGN KEY (job_posting_id) REFERENCES job_postings(id) ON DELETE CASCADE,
    FOREIGN KEY (applicant_id) REFERENCES applicants(id) ON DELETE CASCADE,
    FOREIGN KEY (assigned_to) REFERENCES employees(id) ON DELETE SET NULL,
    UNIQUE KEY unique_job_applicant (job_posting_id, applicant_id),
    INDEX idx_job_posting_id (job_posting_id),
    INDEX idx_applicant_id (applicant_id),
    INDEX idx_status (status),
    INDEX idx_assigned_to (assigned_to),
    INDEX idx_applied_at (applied_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Interview schedules
CREATE TABLE interview_schedules (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    job_application_id BIGINT UNSIGNED NOT NULL,
    interview_type ENUM('phone', 'video', 'onsite', 'technical', 'behavioral', 'panel') NOT NULL,
    interview_round INT NOT NULL DEFAULT 1,
    scheduled_date TIMESTAMP NOT NULL,
    duration_minutes INT DEFAULT 60,
    location VARCHAR(255) NULL,
    meeting_url VARCHAR(500) NULL,
    interviewers JSON NULL, -- Array of employee IDs
    status ENUM('scheduled', 'completed', 'cancelled', 'rescheduled') DEFAULT 'scheduled',
    feedback TEXT NULL,
    rating DECIMAL(3,2) NULL, -- 1-5 scale
    next_steps TEXT NULL,
    scheduled_by BIGINT UNSIGNED NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    
    FOREIGN KEY (job_application_id) REFERENCES job_applications(id) ON DELETE CASCADE,
    FOREIGN KEY (scheduled_by) REFERENCES employees(id) ON DELETE RESTRICT,
    INDEX idx_job_application_id (job_application_id),
    INDEX idx_scheduled_date (scheduled_date),
    INDEX idx_status (status),
    INDEX idx_scheduled_by (scheduled_by)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =============================================
-- PERFORMANCE MANAGEMENT
-- =============================================

-- Performance review cycles
CREATE TABLE performance_cycles (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    company_id BIGINT UNSIGNED NOT NULL,
    name VARCHAR(255) NOT NULL,
    description TEXT NULL,
    start_date DATE NOT NULL,
    end_date DATE NOT NULL,
    review_period_start DATE NOT NULL,
    review_period_end DATE NOT NULL,
    status ENUM('draft', 'active', 'completed', 'archived') DEFAULT 'draft',
    created_by BIGINT UNSIGNED NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    
    FOREIGN KEY (company_id) REFERENCES companies(id) ON DELETE CASCADE,
    FOREIGN KEY (created_by) REFERENCES employees(id) ON DELETE RESTRICT,
    INDEX idx_company_id (company_id),
    INDEX idx_dates (start_date, end_date),
    INDEX idx_status (status),
    INDEX idx_created_by (created_by)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Performance reviews
CREATE TABLE performance_reviews (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    cycle_id BIGINT UNSIGNED NOT NULL,
    employee_id BIGINT UNSIGNED NOT NULL,
    reviewer_id BIGINT UNSIGNED NOT NULL,
    review_type ENUM('self', 'manager', 'peer', 'subordinate', '360') NOT NULL,
    status ENUM('pending', 'in_progress', 'submitted', 'reviewed', 'completed') DEFAULT 'pending',
    overall_rating DECIMAL(3,2) NULL, -- 1-5 scale
    strengths TEXT NULL,
    areas_for_improvement TEXT NULL,
    goals TEXT NULL,
    comments TEXT NULL,
    submitted_at TIMESTAMP NULL,
    reviewed_at TIMESTAMP NULL,
    reviewed_by BIGINT UNSIGNED NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    
    FOREIGN KEY (cycle_id) REFERENCES performance_cycles(id) ON DELETE CASCADE,
    FOREIGN KEY (employee_id) REFERENCES employees(id) ON DELETE CASCADE,
    FOREIGN KEY (reviewer_id) REFERENCES employees(id) ON DELETE CASCADE,
    FOREIGN KEY (reviewed_by) REFERENCES employees(id) ON DELETE SET NULL,
    UNIQUE KEY unique_cycle_employee_reviewer (cycle_id, employee_id, reviewer_id, review_type),
    INDEX idx_cycle_id (cycle_id),
    INDEX idx_employee_id (employee_id),
    INDEX idx_reviewer_id (reviewer_id),
    INDEX idx_status (status),
    INDEX idx_reviewed_by (reviewed_by)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Performance criteria
CREATE TABLE performance_criteria (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    company_id BIGINT UNSIGNED NOT NULL,
    name VARCHAR(255) NOT NULL,
    description TEXT NULL,
    category VARCHAR(100) NULL,
    weight DECIMAL(5,2) DEFAULT 1.00,
    is_active BOOLEAN DEFAULT TRUE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    
    FOREIGN KEY (company_id) REFERENCES companies(id) ON DELETE CASCADE,
    INDEX idx_company_id (company_id),
    INDEX idx_active (is_active)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Performance ratings
CREATE TABLE performance_ratings (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    review_id BIGINT UNSIGNED NOT NULL,
    criteria_id BIGINT UNSIGNED NOT NULL,
    rating DECIMAL(3,2) NOT NULL, -- 1-5 scale
    comments TEXT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    
    FOREIGN KEY (review_id) REFERENCES performance_reviews(id) ON DELETE CASCADE,
    FOREIGN KEY (criteria_id) REFERENCES performance_criteria(id) ON DELETE RESTRICT,
    UNIQUE KEY unique_review_criteria (review_id, criteria_id),
    INDEX idx_review_id (review_id),
    INDEX idx_criteria_id (criteria_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =============================================
-- TRAINING & DEVELOPMENT
-- =============================================

-- Training programs
CREATE TABLE training_programs (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    company_id BIGINT UNSIGNED NOT NULL,
    name VARCHAR(255) NOT NULL,
    description TEXT NULL,
    category VARCHAR(100) NULL,
    type ENUM('online', 'classroom', 'workshop', 'seminar', 'conference', 'certification') NOT NULL,
    duration_hours DECIMAL(5,2) NULL,
    cost DECIMAL(10,2) DEFAULT 0.00,
    currency VARCHAR(3) DEFAULT 'USD',
    provider VARCHAR(255) NULL,
    location VARCHAR(255) NULL,
    max_participants INT NULL,
    prerequisites TEXT NULL,
    objectives TEXT NULL,
    materials_url VARCHAR(500) NULL,
    status ENUM('draft', 'active', 'completed', 'cancelled') DEFAULT 'draft',
    created_by BIGINT UNSIGNED NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    
    FOREIGN KEY (company_id) REFERENCES companies(id) ON DELETE CASCADE,
    FOREIGN KEY (created_by) REFERENCES employees(id) ON DELETE RESTRICT,
    INDEX idx_company_id (company_id),
    INDEX idx_type (type),
    INDEX idx_status (status),
    INDEX idx_created_by (created_by)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Training schedules
CREATE TABLE training_schedules (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    training_program_id BIGINT UNSIGNED NOT NULL,
    start_date DATE NOT NULL,
    end_date DATE NOT NULL,
    start_time TIME NULL,
    end_time TIME NULL,
    timezone VARCHAR(50) DEFAULT 'UTC',
    instructor VARCHAR(255) NULL,
    location VARCHAR(255) NULL,
    meeting_url VARCHAR(500) NULL,
    status ENUM('scheduled', 'in_progress', 'completed', 'cancelled') DEFAULT 'scheduled',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    
    FOREIGN KEY (training_program_id) REFERENCES training_programs(id) ON DELETE CASCADE,
    INDEX idx_training_program_id (training_program_id),
    INDEX idx_dates (start_date, end_date),
    INDEX idx_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Training enrollments
CREATE TABLE training_enrollments (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    training_program_id BIGINT UNSIGNED NOT NULL,
    employee_id BIGINT UNSIGNED NOT NULL,
    enrolled_by BIGINT UNSIGNED NOT NULL,
    status ENUM('enrolled', 'in_progress', 'completed', 'dropped', 'failed') DEFAULT 'enrolled',
    enrollment_date DATE NOT NULL,
    completion_date DATE NULL,
    score DECIMAL(5,2) NULL,
    certificate_url VARCHAR(500) NULL,
    feedback TEXT NULL,
    rating DECIMAL(3,2) NULL, -- 1-5 scale
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    
    FOREIGN KEY (training_program_id) REFERENCES training_programs(id) ON DELETE CASCADE,
    FOREIGN KEY (employee_id) REFERENCES employees(id) ON DELETE CASCADE,
    FOREIGN KEY (enrolled_by) REFERENCES employees(id) ON DELETE RESTRICT,
    UNIQUE KEY unique_program_employee (training_program_id, employee_id),
    INDEX idx_training_program_id (training_program_id),
    INDEX idx_employee_id (employee_id),
    INDEX idx_enrolled_by (enrolled_by),
    INDEX idx_status (status),
    INDEX idx_enrollment_date (enrollment_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =============================================
-- DOCUMENT MANAGEMENT
-- =============================================

-- Document categories
CREATE TABLE document_categories (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    company_id BIGINT UNSIGNED NOT NULL,
    name VARCHAR(255) NOT NULL,
    description TEXT NULL,
    is_active BOOLEAN DEFAULT TRUE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    
    FOREIGN KEY (company_id) REFERENCES companies(id) ON DELETE CASCADE,
    INDEX idx_company_id (company_id),
    INDEX idx_active (is_active)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Documents
CREATE TABLE documents (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    company_id BIGINT UNSIGNED NOT NULL,
    employee_id BIGINT UNSIGNED NULL,
    category_id BIGINT UNSIGNED NULL,
    name VARCHAR(255) NOT NULL,
    description TEXT NULL,
    file_name VARCHAR(255) NOT NULL,
    file_path VARCHAR(500) NOT NULL,
    file_size BIGINT NOT NULL,
    file_type VARCHAR(100) NOT NULL,
    mime_type VARCHAR(100) NOT NULL,
    document_type ENUM('contract', 'id_proof', 'address_proof', 'education', 'experience', 'certification', 'performance', 'training', 'policy', 'other') NOT NULL,
    is_confidential BOOLEAN DEFAULT FALSE,
    is_required BOOLEAN DEFAULT FALSE,
    expiry_date DATE NULL,
    uploaded_by BIGINT UNSIGNED NOT NULL,
    status ENUM('draft', 'active', 'expired', 'archived') DEFAULT 'active',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    
    FOREIGN KEY (company_id) REFERENCES companies(id) ON DELETE CASCADE,
    FOREIGN KEY (employee_id) REFERENCES employees(id) ON DELETE CASCADE,
    FOREIGN KEY (category_id) REFERENCES document_categories(id) ON DELETE SET NULL,
    FOREIGN KEY (uploaded_by) REFERENCES employees(id) ON DELETE RESTRICT,
    INDEX idx_company_id (company_id),
    INDEX idx_employee_id (employee_id),
    INDEX idx_category_id (category_id),
    INDEX idx_document_type (document_type),
    INDEX idx_uploaded_by (uploaded_by),
    INDEX idx_status (status),
    INDEX idx_expiry_date (expiry_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Document access permissions
CREATE TABLE document_permissions (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    document_id BIGINT UNSIGNED NOT NULL,
    role ENUM('super_admin', 'hr_director', 'department_manager', 'finance_manager', 'hr_specialist', 'recruitment_officer', 'employee') NOT NULL,
    permission_level ENUM('read', 'write', 'delete', 'share') NOT NULL,
    granted_by BIGINT UNSIGNED NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    
    FOREIGN KEY (document_id) REFERENCES documents(id) ON DELETE CASCADE,
    FOREIGN KEY (granted_by) REFERENCES employees(id) ON DELETE RESTRICT,
    UNIQUE KEY unique_document_role (document_id, role),
    INDEX idx_document_id (document_id),
    INDEX idx_role (role),
    INDEX idx_granted_by (granted_by)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =============================================
-- NOTIFICATIONS SYSTEM
-- =============================================

-- Notifications
CREATE TABLE notifications (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id BIGINT UNSIGNED NOT NULL,
    title VARCHAR(255) NOT NULL,
    message TEXT NOT NULL,
    type ENUM('info', 'success', 'warning', 'error', 'leave_request', 'payroll', 'attendance', 'performance', 'reminder') NOT NULL,
    category VARCHAR(100) NULL,
    action_url VARCHAR(500) NULL,
    is_read BOOLEAN DEFAULT FALSE,
    read_at TIMESTAMP NULL,
    priority ENUM('low', 'medium', 'high', 'urgent') DEFAULT 'medium',
    expires_at TIMESTAMP NULL,
    metadata JSON NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    INDEX idx_user_id (user_id),
    INDEX idx_type (type),
    INDEX idx_is_read (is_read),
    INDEX idx_priority (priority),
    INDEX idx_created_at (created_at),
    INDEX idx_expires_at (expires_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Email queue
CREATE TABLE email_queue (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    to_email VARCHAR(255) NOT NULL,
    cc_email VARCHAR(255) NULL,
    bcc_email VARCHAR(255) NULL,
    subject VARCHAR(255) NOT NULL,
    body_text TEXT NULL,
    body_html TEXT NOT NULL,
    attachments JSON NULL,
    status ENUM('pending', 'sent', 'failed', 'cancelled') DEFAULT 'pending',
    attempts INT DEFAULT 0,
    max_attempts INT DEFAULT 3,
    last_attempt_at TIMESTAMP NULL,
    sent_at TIMESTAMP NULL,
    error_message TEXT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    
    INDEX idx_to_email (to_email),
    INDEX idx_status (status),
    INDEX idx_created_at (created_at),
    INDEX idx_last_attempt (last_attempt_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =============================================
-- AUDIT & LOGGING
-- =============================================

-- Audit logs
CREATE TABLE audit_logs (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id BIGINT UNSIGNED NULL,
    employee_id BIGINT UNSIGNED NULL,
    action VARCHAR(100) NOT NULL,
    table_name VARCHAR(100) NULL,
    record_id BIGINT UNSIGNED NULL,
    old_values JSON NULL,
    new_values JSON NULL,
    ip_address VARCHAR(45) NULL,
    user_agent TEXT NULL,
    session_id VARCHAR(255) NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL,
    FOREIGN KEY (employee_id) REFERENCES employees(id) ON DELETE SET NULL,
    INDEX idx_user_id (user_id),
    INDEX idx_employee_id (employee_id),
    INDEX idx_action (action),
    INDEX idx_table_name (table_name),
    INDEX idx_record_id (record_id),
    INDEX idx_created_at (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- System logs
CREATE TABLE system_logs (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    level ENUM('DEBUG', 'INFO', 'WARNING', 'ERROR', 'CRITICAL') NOT NULL,
    message TEXT NOT NULL,
    context JSON NULL,
    file VARCHAR(255) NULL,
    line INT NULL,
    function_name VARCHAR(255) NULL,
    class_name VARCHAR(255) NULL,
    request_id VARCHAR(255) NULL,
    user_id BIGINT UNSIGNED NULL,
    ip_address VARCHAR(45) NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL,
    INDEX idx_level (level),
    INDEX idx_created_at (created_at),
    INDEX idx_user_id (user_id),
    INDEX idx_request_id (request_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =============================================
-- SYSTEM CONFIGURATION
-- =============================================

-- System settings
CREATE TABLE system_settings (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    key_name VARCHAR(255) NOT NULL UNIQUE,
    value TEXT NULL,
    description TEXT NULL,
    data_type ENUM('string', 'number', 'boolean', 'json') DEFAULT 'string',
    is_public BOOLEAN DEFAULT FALSE,
    category VARCHAR(100) NULL,
    updated_by BIGINT UNSIGNED NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    
    FOREIGN KEY (updated_by) REFERENCES users(id) ON DELETE SET NULL,
    INDEX idx_key_name (key_name),
    INDEX idx_category (category),
    INDEX idx_is_public (is_public)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- User preferences
CREATE TABLE user_preferences (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id BIGINT UNSIGNED NOT NULL,
    theme ENUM('light', 'dark', 'auto') DEFAULT 'light',
    language VARCHAR(10) DEFAULT 'en',
    timezone VARCHAR(50) DEFAULT 'UTC',
    date_format VARCHAR(20) DEFAULT 'Y-m-d',
    time_format VARCHAR(10) DEFAULT 'H:i',
    currency VARCHAR(3) DEFAULT 'USD',
    notifications_email BOOLEAN DEFAULT TRUE,
    notifications_push BOOLEAN DEFAULT TRUE,
    notifications_sms BOOLEAN DEFAULT FALSE,
    dashboard_layout JSON NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    UNIQUE KEY unique_user_preferences (user_id),
    INDEX idx_user_id (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =============================================
-- VIEWS FOR COMMON QUERIES
-- =============================================

-- Employee with department and position info
CREATE VIEW employee_details AS
SELECT 
    e.id,
    e.employee_number,
    e.first_name,
    e.last_name,
    e.full_name,
    e.email,
    e.phone,
    e.hire_date,
    e.employment_status,
    e.salary,
    e.currency,
    e.is_active,
    d.name as department_name,
    d.code as department_code,
    p.title as position_title,
    p.code as position_code,
    p.job_level,
    p.employment_type,
    c.name as company_name,
    m.first_name as manager_first_name,
    m.last_name as manager_last_name,
    m.full_name as manager_full_name,
    u.email as user_email,
    u.role as user_role
FROM employees e
LEFT JOIN departments d ON e.department_id = d.id
LEFT JOIN positions p ON e.position_id = p.id
LEFT JOIN companies c ON e.company_id = c.id
LEFT JOIN employees m ON e.manager_id = m.id
LEFT JOIN users u ON e.id = u.employee_id
WHERE e.deleted_at IS NULL;

-- Attendance summary view
CREATE VIEW attendance_summary AS
SELECT 
    e.id as employee_id,
    e.full_name,
    d.name as department_name,
    COUNT(a.id) as total_days,
    SUM(CASE WHEN a.status = 'present' THEN 1 ELSE 0 END) as present_days,
    SUM(CASE WHEN a.status = 'absent' THEN 1 ELSE 0 END) as absent_days,
    SUM(CASE WHEN a.status = 'late' THEN 1 ELSE 0 END) as late_days,
    SUM(a.total_work_hours) as total_work_hours,
    SUM(a.overtime_hours) as total_overtime_hours,
    SUM(a.late_minutes) as total_late_minutes,
    DATE_FORMAT(a.date, '%Y-%m') as month
FROM employees e
LEFT JOIN departments d ON e.department_id = d.id
LEFT JOIN attendance a ON e.id = a.employee_id
WHERE e.deleted_at IS NULL AND a.date >= DATE_SUB(CURRENT_DATE, INTERVAL 1 YEAR)
GROUP BY e.id, e.full_name, d.name, DATE_FORMAT(a.date, '%Y-%m');

-- Leave balance summary
CREATE VIEW leave_balance_summary AS
SELECT 
    e.id as employee_id,
    e.full_name,
    d.name as department_name,
    lt.name as leave_type_name,
    lb.year,
    lb.total_days,
    lb.used_days,
    lb.pending_days,
    (lb.total_days - lb.used_days - lb.pending_days) as available_days,
    lb.carried_forward_days
FROM employees e
LEFT JOIN departments d ON e.department_id = d.id
LEFT JOIN leave_balances lb ON e.id = lb.employee_id
LEFT JOIN leave_types lt ON lb.leave_type_id = lt.id
WHERE e.deleted_at IS NULL AND lb.deleted_at IS NULL;

SET FOREIGN_KEY_CHECKS = 1;

-- =============================================
-- INDEX OPTIMIZATION FOR PERFORMANCE
-- =============================================

-- Composite indexes for common queries
CREATE INDEX idx_attendance_employee_date ON attendance(employee_id, date);
CREATE INDEX idx_leave_requests_employee_status ON leave_requests(employee_id, status);
CREATE INDEX idx_payroll_records_period_employee ON payroll_records(payroll_period_id, employee_id);
CREATE INDEX idx_audit_logs_user_created ON audit_logs(user_id, created_at);
CREATE INDEX idx_notifications_user_read ON notifications(user_id, is_read);
CREATE INDEX idx_job_applications_status_date ON job_applications(status, applied_at);
CREATE INDEX idx_performance_reviews_cycle_employee ON performance_reviews(cycle_id, employee_id);

-- Full-text indexes for search functionality
CREATE FULLTEXT INDEX idx_employees_search ON employees(first_name, last_name, email);
CREATE FULLTEXT INDEX idx_job_postings_search ON job_postings(title, description, requirements);
CREATE FULLTEXT INDEX idx_applicants_search ON applicants(first_name, last_name, email);

-- =============================================
-- TRIGGERS FOR AUDIT LOGGING
-- =============================================

DELIMITER //

-- Trigger for employees table
CREATE TRIGGER employees_after_insert
AFTER INSERT ON employees
FOR EACH ROW
BEGIN
    INSERT INTO audit_logs (employee_id, action, table_name, record_id, new_values)
    VALUES (NEW.id, 'INSERT', 'employees', NEW.id, JSON_OBJECT(
        'employee_number', NEW.employee_number,
        'first_name', NEW.first_name,
        'last_name', NEW.last_name,
        'email', NEW.email,
        'hire_date', NEW.hire_date,
        'department_id', NEW.department_id,
        'position_id', NEW.position_id
    ));
END//

CREATE TRIGGER employees_after_update
AFTER UPDATE ON employees
FOR EACH ROW
BEGIN
    INSERT INTO audit_logs (employee_id, action, table_name, record_id, old_values, new_values)
    VALUES (NEW.id, 'UPDATE', 'employees', NEW.id, 
        JSON_OBJECT(
            'first_name', OLD.first_name,
            'last_name', OLD.last_name,
            'email', OLD.email,
            'salary', OLD.salary,
            'employment_status', OLD.employment_status
        ),
        JSON_OBJECT(
            'first_name', NEW.first_name,
            'last_name', NEW.last_name,
            'email', NEW.email,
            'salary', NEW.salary,
            'employment_status', NEW.employment_status
        )
    );
END//

-- Trigger for leave_requests table
CREATE TRIGGER leave_requests_after_insert
AFTER INSERT ON leave_requests
FOR EACH ROW
BEGIN
    INSERT INTO audit_logs (employee_id, action, table_name, record_id, new_values)
    VALUES (NEW.employee_id, 'INSERT', 'leave_requests', NEW.id, JSON_OBJECT(
        'leave_type_id', NEW.leave_type_id,
        'start_date', NEW.start_date,
        'end_date', NEW.end_date,
        'total_days', NEW.total_days,
        'status', NEW.status
    ));
END//

CREATE TRIGGER leave_requests_after_update
AFTER UPDATE ON leave_requests
FOR EACH ROW
BEGIN
    IF OLD.status != NEW.status THEN
        INSERT INTO audit_logs (employee_id, action, table_name, record_id, old_values, new_values)
        VALUES (NEW.employee_id, 'UPDATE', 'leave_requests', NEW.id, 
            JSON_OBJECT('status', OLD.status),
            JSON_OBJECT('status', NEW.status)
        );
    END IF;
END//

DELIMITER ;

-- =============================================
-- STORED PROCEDURES FOR COMMON OPERATIONS
-- =============================================

DELIMITER //

-- Procedure to calculate payroll for an employee
CREATE PROCEDURE CalculateEmployeePayroll(
    IN p_employee_id BIGINT,
    IN p_payroll_period_id BIGINT,
    IN p_basic_salary DECIMAL(12,2),
    IN p_work_days INT,
    IN p_present_days INT,
    IN p_overtime_hours DECIMAL(5,2)
)
BEGIN
    DECLARE v_gross_pay DECIMAL(12,2);
    DECLARE v_overtime_pay DECIMAL(12,2);
    DECLARE v_total_deductions DECIMAL(12,2);
    DECLARE v_net_pay DECIMAL(12,2);
    DECLARE v_income_tax DECIMAL(12,2);
    DECLARE v_social_security DECIMAL(12,2);
    
    -- Calculate gross pay
    SET v_gross_pay = p_basic_salary * (p_present_days / p_work_days);
    
    -- Calculate overtime pay (1.5x hourly rate)
    SET v_overtime_pay = (p_basic_salary / (p_work_days * 8)) * p_overtime_hours * 1.5;
    SET v_gross_pay = v_gross_pay + v_overtime_pay;
    
    -- Calculate tax (simplified calculation)
    SET v_income_tax = v_gross_pay * 0.15; -- 15% tax rate
    SET v_social_security = v_gross_pay * 0.07; -- 7% social security
    SET v_total_deductions = v_income_tax + v_social_security;
    
    -- Calculate net pay
    SET v_net_pay = v_gross_pay - v_total_deductions;
    
    -- Insert or update payroll record
    INSERT INTO payroll_records (
        payroll_period_id, employee_id, basic_salary, gross_pay, 
        total_deductions, net_pay, overtime_pay, income_tax, 
        social_security, work_days, present_days, overtime_hours, status
    ) VALUES (
        p_payroll_period_id, p_employee_id, p_basic_salary, v_gross_pay,
        v_total_deductions, v_net_pay, v_overtime_pay, v_income_tax,
        v_social_security, p_work_days, p_present_days, p_overtime_hours, 'calculated'
    )
    ON DUPLICATE KEY UPDATE
        basic_salary = p_basic_salary,
        gross_pay = v_gross_pay,
        total_deductions = v_total_deductions,
        net_pay = v_net_pay,
        overtime_pay = v_overtime_pay,
        income_tax = v_income_tax,
        social_security = v_social_security,
        work_days = p_work_days,
        present_days = p_present_days,
        overtime_hours = p_overtime_hours,
        status = 'calculated',
        updated_at = CURRENT_TIMESTAMP;
    
END//

-- Procedure to update leave balance
CREATE PROCEDURE UpdateLeaveBalance(
    IN p_employee_id BIGINT,
    IN p_leave_type_id BIGINT,
    IN p_year INT,
    IN p_days_used DECIMAL(5,2)
)
BEGIN
    DECLARE v_total_days DECIMAL(5,2);
    DECLARE v_used_days DECIMAL(5,2);
    DECLARE v_available_days DECIMAL(5,2);
    
    -- Get current balance
    SELECT total_days, used_days INTO v_total_days, v_used_days
    FROM leave_balances
    WHERE employee_id = p_employee_id AND leave_type_id = p_leave_type_id AND year = p_year;
    
    -- Calculate new used days
    SET v_used_days = v_used_days + p_days_used;
    SET v_available_days = v_total_days - v_used_days;
    
    -- Update balance
    UPDATE leave_balances
    SET used_days = v_used_days
    WHERE employee_id = p_employee_id AND leave_type_id = p_leave_type_id AND year = p_year;
    
END//

DELIMITER ;

-- =============================================
-- INITIAL DATA SETUP
-- =============================================

-- Insert default system settings
INSERT INTO system_settings (key_name, value, description, data_type, is_public, category) VALUES
('company_name', 'HRMS Company', 'Company name displayed in the application', 'string', true, 'general'),
('default_timezone', 'UTC', 'Default timezone for the application', 'string', true, 'general'),
('default_currency', 'USD', 'Default currency for financial calculations', 'string', true, 'general'),
('max_file_size', '10485760', 'Maximum file upload size in bytes', 'number', false, 'security'),
('session_timeout', '7200', 'Session timeout in seconds', 'number', false, 'security'),
('password_min_length', '8', 'Minimum password length', 'number', false, 'security'),
('enable_2fa', 'false', 'Enable two-factor authentication', 'boolean', false, 'security'),
('email_from_address', 'hrms@company.com', 'From email address for system emails', 'string', false, 'email'),
('email_from_name', 'HRMS System', 'From name for system emails', 'string', false, 'email'),
('backup_retention_days', '30', 'Number of days to retain backups', 'number', false, 'backup');

-- Insert default company
INSERT INTO companies (name, code, email, phone) VALUES
('HRMS Demo Company', 'HRMS001', 'info@hrms-demo.com', '+1-555-0123');

-- Get company ID for subsequent inserts
SET @company_id = LAST_INSERT_ID();

-- Insert default departments
INSERT INTO departments (company_id, name, code) VALUES
(@company_id, 'Human Resources', 'HR'),
(@company_id, 'Information Technology', 'IT'),
(@company_id, 'Finance', 'FIN'),
(@company_id, 'Sales', 'SALES'),
(@company_id, 'Marketing', 'MKT');

-- Insert default leave types
INSERT INTO leave_types (company_id, name, code, days_per_year, is_paid) VALUES
(@company_id, 'Annual Leave', 'AL', 21, true),
(@company_id, 'Sick Leave', 'SL', 10, true),
(@company_id, 'Maternity Leave', 'ML', 90, true),
(@company_id, 'Paternity Leave', 'PL', 7, true),
(@company_id, 'Unpaid Leave', 'UL', 0, false);

-- Insert default work schedule
INSERT INTO work_schedules (company_id, name, monday_in, monday_out, tuesday_in, tuesday_out, 
                          wednesday_in, wednesday_out, thursday_in, thursday_out, 
                          friday_in, friday_out) VALUES
(@company_id, 'Standard 9-5', '09:00:00', '17:00:00', '09:00:00', '17:00:00',
 '09:00:00', '17:00:00', '09:00:00', '17:00:00', '09:00:00', '17:00:00');

-- Insert default performance criteria
INSERT INTO performance_criteria (company_id, name, description, category, weight) VALUES
(@company_id, 'Job Knowledge', 'Understanding of job responsibilities and skills', 'Core Competencies', 1.5),
(@company_id, 'Communication Skills', 'Ability to communicate effectively', 'Core Competencies', 1.5),
(@company_id, 'Teamwork', 'Ability to work well with others', 'Core Competencies', 1.5),
(@company_id, 'Problem Solving', 'Ability to identify and solve problems', 'Core Competencies', 1.5),
(@company_id, 'Quality of Work', 'Accuracy and thoroughness of work', 'Performance', 2.0),
(@company_id, 'Productivity', 'Efficiency and output', 'Performance', 2.0);

-- Insert default document categories
INSERT INTO document_categories (company_id, name, description) VALUES
(@company_id, 'Employee Documents', 'Personal employee documents'),
(@company_id, 'Company Policies', 'Company policy documents'),
(@company_id, 'Training Materials', 'Training and development materials'),
(@company_id, 'Legal Documents', 'Legal and compliance documents'),
(@company_id, 'Financial Documents', 'Financial and payroll documents');

COMMIT;
