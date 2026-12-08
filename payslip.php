<?php
require 'config.php';
require_login();
$pdo = db();

$stmt = $pdo->prepare("SELECT pe.*, p.title, p.date_from, p.date_to, p.status, e.employee_no, e.first_name, e.last_name, e.position,
    d.name department FROM payroll_entries pe JOIN payroll_periods p ON p.id = pe.period_id JOIN employees e ON e.id = pe.employee_id
    LEFT JOIN departments d ON d.id = e.department_id WHERE pe.id = ?");
$stmt->execute([(int) ($_GET['id'] ?? 0)]);
$r = $stmt->fetch() ?: redirect('payroll.php');
$ded = $pdo->prepare('SELECT name, amount FROM payroll_deductions WHERE entry_id = ? ORDER BY id');
$ded->execute([$r['id']]);
$ded = $ded->fetchAll();
?>
<!DOCTYPE html>
<html lang="en">
<head><meta charset="utf-8"><title>Payslip - <?= e($r['first_name'] . ' ' . $r['last_name']) ?></title><link rel="stylesheet" href="assets/style.css"><script src="assets/interactions.js" defer></script><script>try{document.documentElement.setAttribute("data-theme",localStorage.getItem("payroll-theme")||"light");}catch(e){}</script></head>
<body class="payslip-page">
<div class="no-print payslip-tools">
  <a class="btn" href="payroll_view.php?id=<?= $r['period_id'] ?>">&larr; Back to Payroll</a>
  <button class="btn primary" onclick="window.print()">Print Payslip</button>
</div>
<div class="payslip">
  <div class="payslip-head">
    <div><h2><?= e(COMPANY_NAME) ?></h2><p>EMPLOYEE PAYSLIP</p></div>
    <div class="right"><strong><?= e($r['title']) ?></strong><br><?= date('M j', strtotime($r['date_from'])) ?> - <?= date('M j, Y', strtotime($r['date_to'])) ?>
      <?php if ($r['status'] === 'Draft'): ?><br><span class="badge draft">DRAFT</span><?php endif; ?></div>
  </div>
  <table class="info">
    <tr><th>Employee</th><td><?= e($r['last_name'] . ', ' . $r['first_name']) ?></td><th>Employee No.</th><td><?= e($r['employee_no']) ?></td></tr>
    <tr><th>Position</th><td><?= e($r['position']) ?></td><th>Department</th><td><?= e($r['department'] ?? '-') ?></td></tr>
  </table>
  <div class="grid2">
    <table>
      <tr><th colspan="2">EARNINGS</th></tr>
      <tr><td>Basic Pay (<?= +$r['days_worked'] ?> days &times; <?= money($r['daily_rate']) ?>)</td><td class="num"><?= money($r['basic_pay']) ?></td></tr>
      <tr><td>Overtime (<?= +$r['overtime_hours'] ?> hrs &times; <?= OVERTIME_RATE * 100 ?>%)</td><td class="num"><?= money($r['overtime_pay']) ?></td></tr>
      <tr><td>Allowance</td><td class="num"><?= money($r['allowance']) ?></td></tr>
      <tr class="total"><td>Gross Pay</td><td class="num"><?= money($r['gross_pay']) ?></td></tr>
    </table>
    <table>
      <tr><th colspan="2">DEDUCTIONS</th></tr>
      <?php foreach ($ded as $d): ?><tr><td><?= e($d['name']) ?></td><td class="num"><?= money($d['amount']) ?></td></tr><?php endforeach; ?>
      <?php if (!$ded): ?><tr><td colspan="2">No deductions</td></tr><?php endif; ?>
      <tr class="total"><td>Total Deductions</td><td class="num"><?= money($r['total_deductions']) ?></td></tr>
    </table>
  </div>
  <div class="netpay">NET PAY: <?= money($r['net_pay']) ?></div>
  <div class="signs"><div>Prepared by</div><div>Received by</div></div>
</div>
</body>
</html>
