Payroll Management System using PHP and MySQL
=============================================
Manage employees and departments, create semi-monthly or monthly payroll
periods, enter days worked, overtime, allowances and other deductions,
compute gross and net pay automatically, finalize the payroll, print
payslips and export the payroll to CSV (Excel).

Requirements: PHP 8.0+ with PDO MySQL, MySQL 5.7+ or MariaDB 10.4+.

Setup with XAMPP
1. Copy the folder "payroll-management-system" to C:\xampp\htdocs\
2. Start Apache and MySQL in the XAMPP Control Panel.
3. Open http://localhost/phpmyadmin, click Import and choose database.sql.
4. Open http://localhost/payroll-management-system/
   (Edit config.php if your MySQL user/password is not root with no password.)

Setup with PHP's built-in server
   mysql -u root < database.sql
   php -S localhost:8000
   then open http://localhost:8000

Default login
   admin / admin123   (change it before real use)

Pay computation (see compute_pay() in includes/functions.php)
   Basic pay    = daily rate x days worked
   Overtime pay = overtime hours x (daily rate / 8) x 1.25
   Gross pay    = basic + overtime + allowance
   SSNIT        = 5.5% of basic pay (employee contribution)
   Chargeable   = gross - employee SSNIT
   PAYE         = progressive monthly resident tax bands on chargeable income
   Deductions   = SSNIT + PAYE + optional configured deductions + other deductions
   Net pay      = gross - deductions
   The overtime multiplier and hours per day are in config.php. PAYE uses the
   2026 Ghana monthly resident bands effective September 1, 2026, and the prior
   monthly bands for earlier payroll dates. For multiple finalized or paid
   periods in one month, PAYE is calculated cumulatively and only the remaining tax is
   withheld in the current period. The PAYE bands and SSNIT rate are based on
   Ghana Revenue Authority guidance:
   https://gra.gov.gh/domestic-tax/tax-types/paye/

The employee SSNIT and PAYE amounts are shown on payslips. Employer pension
contributions are not employee deductions and therefore do not reduce net pay.
The PAYE calculation assumes resident employees under the standard graduated
rates; special treatment for non-residents, bonuses, qualifying overtime,
individual tax reliefs, and benefits in kind is not modeled.

Automated tests
   With a freshly imported database and the app running:
   python3 test_app.py http://localhost:8000





