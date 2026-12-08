<?php
require 'config.php';
require_login();
$pdo = db();

$activeEmployees = $pdo->query("SELECT COUNT(*) FROM employees WHERE status = 'Active'")->fetchColumn();
$departments = $pdo->query('SELECT COUNT(*) FROM departments')->fetchColumn();
$periodCount = $pdo->query('SELECT COUNT(*) FROM payroll_periods')->fetchColumn();
$latest = $pdo->query("SELECT p.*, COALESCE(SUM(e.gross_pay),0) gross, COALESCE(SUM(e.net_pay),0) net, COUNT(e.id) cnt
    FROM payroll_periods p LEFT JOIN payroll_entries e ON e.period_id = p.id
    GROUP BY p.id ORDER BY p.date_to DESC, p.id DESC LIMIT 5")->fetchAll();
$yearTotal = $pdo->query("SELECT COALESCE(SUM(e.net_pay),0) FROM payroll_entries e JOIN payroll_periods p ON p.id = e.period_id
    WHERE p.status = 'Paid' AND YEAR(p.date_to) = YEAR(CURDATE())")->fetchColumn();
$byDept = $pdo->query("SELECT COALESCE(d.name,'No Department') name, COUNT(*) cnt, SUM(e.daily_rate) rates
    FROM employees e LEFT JOIN departments d ON d.id = e.department_id WHERE e.status = 'Active'
    GROUP BY d.name ORDER BY cnt DESC")->fetchAll();

page_header('Dashboard');
?>
<h1>Dashboard</h1>
<div class="cards">
  <div class="card"><span>Active Employees</span><strong><?= $activeEmployees ?></strong></div>
  <div class="card"><span>Departments</span><strong><?= $departments ?></strong></div>
  <div class="card"><span>Payroll Periods</span><strong><?= $periodCount ?></strong></div>
  <div class="card green"><span>Net Pay Released (<?= date('Y') ?>)</span><strong><?= money($yearTotal) ?></strong></div>
</div>

<div class="grid2">
  <section class="panel">
    <h2>Recent Payroll Periods</h2>
    <table class="dashboard-table">
      <tr><th>Period</th><th>Employees</th><th class="num">Net Pay</th><th>Status</th></tr>
      <?php foreach ($latest as $p): ?>
      <tr>
        <td><a href="payroll_view.php?id=<?= $p['id'] ?>"><?= e($p['title']) ?></a></td>
        <td><?= $p['cnt'] ?></td>
        <td class="num"><?= money($p['net']) ?></td>
        <td><span class="badge <?= strtolower($p['status']) ?>"><?= $p['status'] ?></span></td>
      </tr>
      <?php endforeach; ?>
      <?php if (!$latest): ?><tr><td colspan="4">No payroll yet. <a href="payroll.php">Create one</a>.</td></tr><?php endif; ?>
    </table>
  </section>
  <section class="panel">
    <h2>Active Employees by Department</h2>
    <table class="dashboard-table">
      <tr><th>Department</th><th>Employees</th><th class="num">Total Daily Rate</th></tr>
      <?php foreach ($byDept as $d): ?>
      <tr><td><?= e($d['name']) ?></td><td><?= $d['cnt'] ?></td><td class="num"><?= money($d['rates']) ?></td></tr>
      <?php endforeach; ?>
    </table>
  </section>
</div>
<?php page_footer();
