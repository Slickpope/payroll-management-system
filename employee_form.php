<?php
require 'config.php';
require_login();
$pdo = db();

$id = (int) ($_GET['id'] ?? 0);
$emp = ['employee_no' => '', 'first_name' => '', 'last_name' => '', 'department_id' => '', 'position' => '',
        'daily_rate' => '', 'allowance' => '0.00', 'date_hired' => date('Y-m-d'), 'status' => 'Active'];
if ($id) {
    $stmt = $pdo->prepare('SELECT * FROM employees WHERE id = ?');
    $stmt->execute([$id]);
    $emp = $stmt->fetch() ?: redirect('employees.php');
}
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    foreach (array_keys($emp) as $k) {
        if (isset($_POST[$k])) $emp[$k] = trim($_POST[$k]);
    }
    if (!preg_match('/^[A-Z0-9-]{3,20}$/i', $emp['employee_no'])) $errors[] = 'Employee number must be 3-20 letters, numbers or dashes.';
    if ($emp['first_name'] === '' || $emp['last_name'] === '') $errors[] = 'First and last name are required.';
    if ($emp['position'] === '') $errors[] = 'Position is required.';
    if (num($emp['daily_rate'], 1, 100000) === null) $errors[] = 'Daily rate must be a number from 1 to 100,000.';
    if (num($emp['allowance'], 0, 100000) === null) $errors[] = 'Allowance must be a number from 0 to 100,000.';
    if (!DateTime::createFromFormat('Y-m-d', $emp['date_hired'])) $errors[] = 'Date hired is invalid.';
    if (!in_array($emp['status'], ['Active', 'Inactive'], true)) $errors[] = 'Invalid status.';

    $dup = $pdo->prepare('SELECT COUNT(*) FROM employees WHERE employee_no = ? AND id <> ?');
    $dup->execute([$emp['employee_no'], $id]);
    if ($dup->fetchColumn() > 0) $errors[] = 'Employee number already exists.';

    if (!$errors) {
        $data = [$emp['employee_no'], $emp['first_name'], $emp['last_name'], $emp['department_id'] ?: null, $emp['position'],
                 num($emp['daily_rate'], 1, 100000), num($emp['allowance']), $emp['date_hired'], $emp['status']];
        if ($id) {
            $data[] = $id;
            $pdo->prepare('UPDATE employees SET employee_no=?, first_name=?, last_name=?, department_id=?, position=?,
                daily_rate=?, allowance=?, date_hired=?, status=? WHERE id=?')->execute($data);
            flash('Employee updated.');
        } else {
            $pdo->prepare('INSERT INTO employees (employee_no, first_name, last_name, department_id, position, daily_rate, allowance, date_hired, status)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)')->execute($data);
            flash('Employee added.');
        }
        redirect('employees.php');
    }
}
$departments = $pdo->query('SELECT * FROM departments ORDER BY name')->fetchAll();
page_header($id ? 'Edit Employee' : 'Add Employee');
?>
<h1><?= $id ? 'Edit Employee' : 'Add Employee' ?></h1>
<?php if ($errors): ?><div class="alert error"><?= implode('<br>', array_map('e', $errors)) ?></div><?php endif; ?>
<form method="post" class="form panel">
  <?= csrf_field() ?>
  <div class="row">
    <label>Employee No. <input name="employee_no" value="<?= e($emp['employee_no']) ?>" required></label>
    <label>Status
      <select name="status">
        <?php foreach (['Active', 'Inactive'] as $s): ?><option <?= $emp['status'] === $s ? 'selected' : '' ?>><?= $s ?></option><?php endforeach; ?>
      </select>
    </label>
  </div>
  <div class="row">
    <label>First Name <input name="first_name" value="<?= e($emp['first_name']) ?>" required></label>
    <label>Last Name <input name="last_name" value="<?= e($emp['last_name']) ?>" required></label>
  </div>
  <div class="row">
    <label>Department
      <select name="department_id">
        <option value="">-- None --</option>
        <?php foreach ($departments as $d): ?>
        <option value="<?= $d['id'] ?>" <?= (string) $emp['department_id'] === (string) $d['id'] ? 'selected' : '' ?>><?= e($d['name']) ?></option>
        <?php endforeach; ?>
      </select>
    </label>
    <label>Position <input name="position" value="<?= e($emp['position']) ?>" required></label>
  </div>
  <div class="row">
    <label>Daily Rate (GH&#8373;) <input name="daily_rate" type="number" step="0.01" min="1" value="<?= e($emp['daily_rate']) ?>" required></label>
    <label>Allowance per Payroll (GH&#8373;) <input name="allowance" type="number" step="0.01" min="0" value="<?= e($emp['allowance']) ?>"></label>
    <label>Date Hired <input name="date_hired" type="date" value="<?= e($emp['date_hired']) ?>" required></label>
  </div>
  <button class="btn primary">Save Employee</button>
  <a class="btn" href="employees.php">Cancel</a>
</form>
<?php page_footer();
