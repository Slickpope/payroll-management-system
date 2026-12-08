<?php
require 'config.php';
require_login();
$pdo = db();

$id = (int) ($_GET['id'] ?? 0);
$p = $pdo->prepare('SELECT * FROM payroll_periods WHERE id = ?');
$p->execute([$id]);
$period = $p->fetch() ?: redirect('payroll.php');

$rows = $pdo->prepare("SELECT e.employee_no, e.last_name, e.first_name, e.position, pe.daily_rate, pe.days_worked, pe.overtime_hours,
    pe.basic_pay, pe.overtime_pay, pe.allowance, pe.gross_pay, pe.total_deductions, pe.net_pay
    FROM payroll_entries pe JOIN employees e ON e.id = pe.employee_id WHERE pe.period_id = ? ORDER BY e.last_name, e.first_name");
$rows->execute([$id]);

$filename = 'payroll-' . preg_replace('/[^a-z0-9]+/i', '-', strtolower($period['title'])) . '.csv';
header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="' . trim($filename, '-') . '"');
$out = fopen('php://output', 'w');
fputcsv($out, ['Employee No', 'Last Name', 'First Name', 'Position', 'Daily Rate', 'Days', 'OT Hours', 'Basic Pay', 'OT Pay', 'Allowance', 'Gross Pay', 'Deductions', 'Net Pay']);
foreach ($rows as $r) {
    // prevent spreadsheet formula injection (=, +, -, @ at the start of a cell)
    $r = array_map(fn($v) => is_string($v) && preg_match('/^[=+\-@]/', $v) ? "'" . $v : $v, $r);
    fputcsv($out, array_values($r));
}
fclose($out);
