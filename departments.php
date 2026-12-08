<?php
require 'config.php';
require_login();
$pdo = db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $name = trim($_POST['name'] ?? '');
    $id = (int) ($_POST['id'] ?? 0);
    if (isset($_POST['delete_id'])) {
        $pdo->prepare('DELETE FROM departments WHERE id = ?')->execute([(int) $_POST['delete_id']]);
        flash('Department deleted. Its employees now have no department.');
    } elseif ($name === '' || mb_strlen($name) > 100) {
        flash('Department name is required (max 100 characters).', 'error');
    } else {
        $dup = $pdo->prepare('SELECT COUNT(*) FROM departments WHERE name = ? AND id <> ?');
        $dup->execute([$name, $id]);
        if ($dup->fetchColumn()) {
            flash('That department already exists.', 'error');
        } elseif ($id) {
            $pdo->prepare('UPDATE departments SET name = ? WHERE id = ?')->execute([$name, $id]);
            flash('Department renamed.');
        } else {
            $pdo->prepare('INSERT INTO departments (name) VALUES (?)')->execute([$name]);
            flash('Department added.');
        }
    }
    redirect('departments.php');
}

$rows = $pdo->query("SELECT d.*, COUNT(e.id) employees FROM departments d
    LEFT JOIN employees e ON e.department_id = d.id AND e.status = 'Active' GROUP BY d.id ORDER BY d.name")->fetchAll();
page_header('Departments');
?>
<h1>Departments</h1>
<form method="post" class="inline-form panel">
  <?= csrf_field() ?>
  <input name="name" placeholder="New department name" required>
  <button class="btn primary">+ Add Department</button>
</form>
<table>
  <tr><th>Department</th><th>Active Employees</th><th>Rename</th><th></th></tr>
  <?php foreach ($rows as $d): ?>
  <tr>
    <td><?= e($d['name']) ?></td>
    <td><?= $d['employees'] ?></td>
    <td>
      <form method="post" class="inline-form">
        <?= csrf_field() ?><input type="hidden" name="id" value="<?= $d['id'] ?>">
        <input name="name" value="<?= e($d['name']) ?>" required><button class="btn small">Save</button>
      </form>
    </td>
    <td>
      <form method="post" onsubmit="return confirm('Delete this department?')">
        <?= csrf_field() ?><input type="hidden" name="delete_id" value="<?= $d['id'] ?>">
        <button class="btn small danger">Delete</button>
      </form>
    </td>
  </tr>
  <?php endforeach; ?>
</table>
<?php page_footer();
