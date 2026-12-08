<?php
require 'config.php';
require_login();
$pdo = db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $id = (int) ($_POST['id'] ?? 0);
    $name = trim($_POST['name'] ?? '');
    $type = $_POST['type'] ?? '';
    $max = $type === 'percent' ? 100 : 100000; 
    $amount = num($_POST['amount'] ?? '', 0, $max);
    $active = isset($_POST['active']) ? 1 : 0;
    $reservedNames = ['sss contribution', 'philhealth', 'pag-ibig fund', 'withholding tax', 'ssnit contribution', 'paye'];

    if (isset($_POST['delete_id'])) {
        $pdo->prepare('DELETE FROM deduction_types WHERE id = ?')->execute([(int) $_POST['delete_id']]);
        flash('Deduction removed. Existing payslips keep their saved amounts.');
    } elseif ($name === '' || in_array(mb_strtolower($name), $reservedNames, true)
        || !in_array($type, ['fixed', 'percent'], true) || $amount === null) {
        flash('Enter a unique custom deduction name and a valid type and amount (percent must be 0-100). Statutory Ghana deductions are calculated automatically.', 'error');
    } elseif ($id) {
        $pdo->prepare('UPDATE deduction_types SET name=?, type=?, amount=?, active=? WHERE id=?')->execute([$name, $type, $amount, $active, $id]);
        flash('Deduction updated. Recompute draft payrolls to apply the change.');
    } else {
        $pdo->prepare('INSERT INTO deduction_types (name, type, amount, active) VALUES (?, ?, ?, ?)')->execute([$name, $type, $amount, $active]);
        flash('Deduction added.');
    }
    redirect('deductions.php');
}

$rows = $pdo->query("SELECT * FROM deduction_types
    WHERE LOWER(name) NOT IN ('sss contribution', 'philhealth', 'pag-ibig fund', 'withholding tax', 'ssnit contribution', 'paye')
    ORDER BY id")->fetchAll();
page_header('Deductions');
?>
<h1>Other Deduction Settings</h1>
<p class="muted">Ghana SSNIT employee contributions and PAYE are calculated automatically. Use this page only for optional deductions such as loans.
<strong>Fixed</strong> is a Ghana cedi amount per payroll; <strong>Percent</strong> is a percentage of gross pay.</p>
<table>
  <tr><th>Name</th><th>Type</th><th class="num">Amount</th><th>Active</th><th></th><th></th></tr>
  <?php foreach ($rows as $d): ?>
  <tr>
    <td><input form="d<?= $d['id'] ?>" name="name" value="<?= e($d['name']) ?>" required></td>
    <td><select form="d<?= $d['id'] ?>" name="type">
      <option value="fixed" <?= $d['type'] === 'fixed' ? 'selected' : '' ?>>Fixed (GH&#8373;)</option>
      <option value="percent" <?= $d['type'] === 'percent' ? 'selected' : '' ?>>Percent of gross (%)</option>
    </select></td>
    <td class="num"><input form="d<?= $d['id'] ?>" name="amount" type="number" step="0.01" min="0" value="<?= e($d['amount']) ?>" class="short"></td>
    <td><input form="d<?= $d['id'] ?>" type="checkbox" name="active" <?= $d['active'] ? 'checked' : '' ?>></td>
    <td>
      <form method="post" id="d<?= $d['id'] ?>">
        <?= csrf_field() ?><input type="hidden" name="id" value="<?= $d['id'] ?>">
        <button class="btn small">Save</button>
      </form>
    </td>
    <td>
      <form method="post" onsubmit="return confirm('Remove this deduction?')">
        <?= csrf_field() ?><input type="hidden" name="delete_id" value="<?= $d['id'] ?>">
        <button class="btn small danger">Delete</button>
      </form>
    </td>
  </tr>
  <?php endforeach; ?>
</table>

<h2>Add Deduction</h2>
<form method="post" class="inline-form panel">
  <?= csrf_field() ?>
  <input name="name" placeholder="e.g. Company Loan" required>
  <select name="type"><option value="fixed">Fixed (GH&#8373;)</option><option value="percent">Percent of gross (%)</option></select>
  <input name="amount" type="number" step="0.01" min="0" placeholder="Amount" required class="short">
  <label class="check"><input type="checkbox" name="active" checked> Active</label>
  <button class="btn primary">+ Add</button>
</form>
<?php page_footer();
