-- Payroll Management System (PHP + MySQL)
CREATE DATABASE IF NOT EXISTS payroll_db CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE payroll_db;

DROP TABLE IF EXISTS payroll_deductions;
DROP TABLE IF EXISTS payroll_entries;
DROP TABLE IF EXISTS payroll_periods;
DROP TABLE IF EXISTS deduction_types;
DROP TABLE IF EXISTS employees;
DROP TABLE IF EXISTS departments;
DROP TABLE IF EXISTS users;

CREATE TABLE users (
  id INT AUTO_INCREMENT PRIMARY KEY,
  username VARCHAR(50) NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  full_name VARCHAR(100) NOT NULL
);

CREATE TABLE departments (
  id INT AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(100) NOT NULL UNIQUE
);

CREATE TABLE employees (
  id INT AUTO_INCREMENT PRIMARY KEY,
  employee_no VARCHAR(20) NOT NULL UNIQUE,
  first_name VARCHAR(60) NOT NULL,
  last_name VARCHAR(60) NOT NULL,
  department_id INT NULL,
  position VARCHAR(80) NOT NULL,
  daily_rate DECIMAL(10,2) NOT NULL,
  allowance DECIMAL(10,2) NOT NULL DEFAULT 0,
  date_hired DATE NOT NULL,
  status ENUM('Active','Inactive') NOT NULL DEFAULT 'Active',
  FOREIGN KEY (department_id) REFERENCES departments(id) ON DELETE SET NULL
);

-- Optional deductions applied to every employee each payroll.
-- Ghana SSNIT and PAYE are calculated automatically in includes/functions.php.
-- type 'fixed' = amount in Ghana cedis, 'percent' = % of gross pay.
CREATE TABLE deduction_types (
  id INT AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(60) NOT NULL UNIQUE,
  type ENUM('fixed','percent') NOT NULL,
  amount DECIMAL(10,2) NOT NULL,
  active TINYINT(1) NOT NULL DEFAULT 1
);

CREATE TABLE payroll_periods (
  id INT AUTO_INCREMENT PRIMARY KEY,
  title VARCHAR(100) NOT NULL,
  date_from DATE NOT NULL,
  date_to DATE NOT NULL,
  status ENUM('Draft','Finalized','Paid') NOT NULL DEFAULT 'Draft',
  paid_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE payroll_entries (
  id INT AUTO_INCREMENT PRIMARY KEY,
  period_id INT NOT NULL,
  employee_id INT NOT NULL,
  daily_rate DECIMAL(10,2) NOT NULL,
  days_worked DECIMAL(5,2) NOT NULL DEFAULT 0,
  overtime_hours DECIMAL(6,2) NOT NULL DEFAULT 0,
  allowance DECIMAL(10,2) NOT NULL DEFAULT 0,
  other_deduction DECIMAL(10,2) NOT NULL DEFAULT 0,
  basic_pay DECIMAL(12,2) NOT NULL DEFAULT 0,
  overtime_pay DECIMAL(12,2) NOT NULL DEFAULT 0,
  gross_pay DECIMAL(12,2) NOT NULL DEFAULT 0,
  total_deductions DECIMAL(12,2) NOT NULL DEFAULT 0,
  net_pay DECIMAL(12,2) NOT NULL DEFAULT 0,
  UNIQUE KEY uq_period_employee (period_id, employee_id),
  FOREIGN KEY (period_id) REFERENCES payroll_periods(id) ON DELETE CASCADE,
  FOREIGN KEY (employee_id) REFERENCES employees(id)
);

-- Snapshot of each deduction used, so old payslips never change
CREATE TABLE payroll_deductions (
  id INT AUTO_INCREMENT PRIMARY KEY,
  entry_id INT NOT NULL,
  name VARCHAR(60) NOT NULL,
  amount DECIMAL(10,2) NOT NULL,
  FOREIGN KEY (entry_id) REFERENCES payroll_entries(id) ON DELETE CASCADE
);

-- Default admin: admin / admin123 (change after first login)
INSERT INTO users (username, password_hash, full_name) VALUES
('admin', '$2y$10$t83sdOz7igfXYTh8xRkXvOTRICdQJrTQqceXDciNDexGZNaNpbhme', 'Payroll Administrator');

INSERT INTO departments (name) VALUES ('Accounting'), ('Human Resources'), ('IT Department'), ('Operations');

INSERT INTO employees (employee_no, first_name, last_name, department_id, position, daily_rate, allowance, date_hired, status) VALUES
('EMP-0001', 'Maria',    'Santos',    1, 'Accounting Clerk',       750.00, 500.00, '2022-03-01', 'Active'),
('EMP-0002', 'Jose',     'Reyes',     3, 'Junior Web Developer',   950.00, 1000.00, '2023-06-15', 'Active'),
('EMP-0003', 'Angela',   'Cruz',      2, 'HR Assistant',           700.00, 500.00, '2024-01-08', 'Active'),
('EMP-0004', 'Mark',     'Villanueva',4, 'Warehouse Supervisor',   820.00, 800.00, '2021-09-20', 'Active'),
('EMP-0005', 'Kristine', 'Dela Cruz', 3, 'IT Support Technician',  780.00, 600.00, '2025-02-03', 'Active'),
('EMP-0006', 'Paolo',    'Garcia',    4, 'Delivery Driver',        650.00, 300.00, '2020-11-11', 'Inactive');

