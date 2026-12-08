<?php
require 'config.php';
require_login();
$pdo = db();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_id'])) {
    verify_csrf();
    $id = (int) $_POST['delete_id'];
    $used = $pdo->prepare('SELECT COUNT(*) FROM payroll_entries WHERE employee_id = ?');
    $used->execute([$id]);
    if ($used->fetchColumn() > 0) {
        // Keep payroll history: deactivate instead of deleting
        $pdo->prepare("UPDATE employees SET status = 'Inactive' WHERE id = ?")->execute([$id]);
        flash('Employee has payroll records, so it was set to Inactive instead of deleted.', 'warning');
    } else {
        $pdo->prepare('DELETE FROM employees WHERE id = ?')->execute([$id]);
        flash('Employee deleted.');
    }
    redirect('employees.php');
}

$q = trim($_GET['q'] ?? '');
$sql = "SELECT e.*, d.name department FROM employees e LEFT JOIN departments d ON d.id = e.department_id";
$params = [];
if ($q !== '') {
    $sql .= " WHERE CONCAT(e.first_name, ' ', e.last_name) LIKE ? OR e.employee_no LIKE ? OR e.position LIKE ? OR d.name LIKE ?";
    $params = array_fill(0, 4, "%$q%");
}
$sql .= ' ORDER BY e.status, e.last_name, e.first_name';
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$employees = $stmt->fetchAll();

page_header('Employees');
?>
<div class="title-row">
  <h1>Employees</h1>
  <a class="btn primary" href="employee_form.php">+ Add Employee</a>
</div>
<form class="search" method="get">
  <input type="text" name="q" value="<?= e($q) ?>" placeholder="Search name, employee no., position or department">
  <button class="btn">Search</button>
</form>
<table>
  <tr><th>Emp. No.</th><th>Name</th><th>Department</th><th>Position</th><th class="num">Daily Rate</th><th class="num">Allowance</th><th>Status</th><th></th></tr>
  <?php foreach ($employees as $emp): ?>
  <tr>
    <td><?= e($emp['employee_no']) ?></td>
    <td><?= e($emp['last_name'] . ', ' . $emp['first_name']) ?></td>
    <td><?= e($emp['department'] ?? '-') ?></td>
    <td><?= e($emp['position']) ?></td>
    <td class="num"><?= money($emp['daily_rate']) ?></td>
    <td class="num"><?= money($emp['allowance']) ?></td>
    <td><span class="badge <?= strtolower($emp['status']) ?>"><?= $emp['status'] ?></span></td>
    <td class="actions">
      <a class="btn small" href="employee_form.php?id=<?= $emp['id'] ?>">Edit</a>
      <form method="post" onsubmit="return confirm('Delete this employee?')">
        <?= csrf_field() ?><input type="hidden" name="delete_id" value="<?= $emp['id'] ?>">
        <button class="btn small danger">Delete</button>
      </form>
    </td>
  </tr>
  <?php endforeach; ?>
  <?php if (!$employees): ?><tr><td colspan="8">No employees found.</td></tr><?php endif; ?>
</table>
<?php page_footer();
