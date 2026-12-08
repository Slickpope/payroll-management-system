<?php
// ---- Database settings (edit for your XAMPP / hosting account) ----
define('DB_HOST', 'localhost');
define('DB_NAME', 'payroll_db');
define('DB_USER', 'root');
define('DB_PASS', '');
define('COMPANY_NAME', 'Payroll Management System');
define('OVERTIME_RATE', 1.25);   // overtime pay = hourly rate x 1.25
define('HOURS_PER_DAY', 8);
define('SSNIT_EMPLOYEE_RATE', 0.055);

require __DIR__ . '/includes/functions.php';
