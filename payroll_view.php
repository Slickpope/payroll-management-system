<?php
require 'config.php';
require_login();
$pdo = db();

$id = (int) ($_GET['id'] ?? 0);
$stmt = $pdo->prepare('SELECT * FROM payroll_periods WHERE id = ?');
$stmt->execute([$id]);
$period = $stmt->fetch() ?: redirect('payroll.php');
$locked = $period['status'] !== 'Draft';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    if (isset($_POST['mark_paid'])) {
        if ($period['status'] !== 'Finalized') {
            flash('Only finalized payrolls can be marked as paid.', 'error');
        } else {
            $paid = $pdo->prepare("UPDATE payroll_periods SET status = 'Paid', paid_at = NOW()
                WHERE id = ? AND status = 'Finalized'");
            $paid->execute([$id]);
            if ($paid->rowCount()) {
                flash('Payroll marked as paid.');
            } else {
                flash('This payroll has already been processed.', 'error');
            }
        }
        redirect("payroll_view.php?id=$id");
    }
    if ($locked) {
        flash('This payroll is finalized and can no longer be changed.', 'error');
        redirect("payroll_view.php?id=$id");
    }
    $errors = 0;
    foreach ($_POST['entries'] ?? [] as $entryId => $v) {
        $days = num($v['days'] ?? '', 0, 31);
        $ot = num($v['ot'] ?? '', 0, 200);
        $allow = num($v['allowance'] ?? '', 0, 100000);
        $other = num($v['other'] ?? '', 0, 100000);
        if ($days === null || $ot === null || $allow === null || $other === null) { $errors++; continue; }
        // make sure the entry belongs to this period
        $chk = $pdo->prepare('SELECT COUNT(*) FROM payroll_entries WHERE id = ? AND period_id = ?');
        $chk->execute([(int) $entryId, $id]);
        if ($chk->fetchColumn()) save_entry((int) $entryId, $days, $ot, $allow, $other);
    }
    if (isset($_POST['finalize']) && !$errors) {
        $pdo->prepare("UPDATE payroll_periods SET status = 'Finalized' WHERE id = ?")->execute([$id]);
        flash('Payroll finalized. Payslips are ready to print.');
    } else {
        flash($errors ? "$errors row(s) had invalid numbers and were not saved (days 0-31, overtime 0-200 hours)." : 'Payroll saved and recomputed.', $errors ? 'error' : 'success');
    }
    redirect("payroll_view.php?id=$id");
}

$entries = $pdo->prepare("SELECT pe.*, e.employee_no, CONCAT(e.last_name, ', ', e.first_name) name, e.position
    FROM payroll_entries pe JOIN employees e ON e.id = pe.employee_id WHERE pe.period_id = ? ORDER BY e.last_name, e.first_name");
$entries->execute([$id]);
$entries = $entries->fetchAll();
$tot = ['basic_pay' => 0, 'overtime_pay' => 0, 'allowance' => 0, 'gross_pay' => 0, 'total_deductions' => 0, 'net_pay' => 0];
foreach ($entries as $r) foreach ($tot as $k => $_) $tot[$k] += $r[$k];

page_header($period['title']);
?>
<div class="title-row">
  <div>
    <h1><?= e($period['title']) ?> <span class="badge <?= strtolower($period['status']) ?>"><?= $period['status'] ?></span></h1>
    <p class="muted">Coverage: <?= date('F j', strtotime($period['date_from'])) ?> - <?= date('F j, Y', strtotime($period['date_to'])) ?> &middot; <?= count($entries) ?> employees</p>
  </div>
  <div class="no-print">
    <a class="btn" href="export.php?id=<?= $id ?>">Export CSV</a>
    <button class="btn" onclick="window.print()">Print Summary</button>
  </div>
</div>

<form method="post">
<?= csrf_field() ?>
<table class="payroll">
  <tr>
    <th>Employee</th><th class="num">Daily Rate</th><th>Days</th><th>OT Hrs</th><th>Allowance</th><th>Other Ded.</th>
    <th class="num">Basic</th><th class="num">OT Pay</th><th class="num">Gross</th><th class="num">Deductions</th><th class="num">Net Pay</th><th class="no-print"></th>
  </tr>
  <?php foreach ($entries as $r): $n = 'entries[' . $r['id'] . ']'; ?>
  <tr>
    <td><strong><?= e($r['name']) ?></strong><br><small class="muted"><?= e($r['employee_no']) ?> &middot; <?= e($r['position']) ?></small></td>
    <td class="num"><?= money($r['daily_rate']) ?></td>
    <?php if ($locked): ?>
      <td><?= +$r['days_worked'] ?></td><td><?= +$r['overtime_hours'] ?></td><td class="num"><?= money($r['allowance']) ?></td><td class="num"><?= money($r['other_deduction']) ?></td>
    <?php else: ?>
      <td><input class="tiny" type="number" step="0.5" min="0" max="31" name="<?= $n ?>[days]" value="<?= +$r['days_worked'] ?>"></td>
      <td><input class="tiny" type="number" step="0.5" min="0" max="200" name="<?= $n ?>[ot]" value="<?= +$r['overtime_hours'] ?>"></td>
      <td><input class="short" type="number" step="0.01" min="0" name="<?= $n ?>[allowance]" value="<?= $r['allowance'] ?>"></td>
      <td><input class="short" type="number" step="0.01" min="0" name="<?= $n ?>[other]" value="<?= $r['other_deduction'] ?>"></td>
    <?php endif; ?>
    <td class="num"><?= money($r['basic_pay']) ?></td>
    <td class="num"><?= money($r['overtime_pay']) ?></td>
    <td class="num"><?= money($r['gross_pay']) ?></td>
    <td class="num red"><?= money($r['total_deductions']) ?></td>
    <td class="num"><strong><?= money($r['net_pay']) ?></strong></td>
    <td class="no-print">
      <a class="btn small" href="payslip.php?id=<?= $r['id'] ?>">Payslip</a>
    </td>
  </tr>
  <?php endforeach; ?>
  <tr class="total">
    <td colspan="6">TOTAL</td>
    <td class="num"><?= money($tot['basic_pay']) ?></td>
    <td class="num"><?= money($tot['overtime_pay']) ?></td>
    <td class="num"><?= money($tot['gross_pay']) ?></td>
    <td class="num"><?= money($tot['total_deductions']) ?></td>
    <td class="num"><?= money($tot['net_pay']) ?></td>
    <td class="no-print"></td>
  </tr>
</table>
<?php if (!$locked): ?>
<div class="no-print buttons">
  <button class="btn primary" name="save">Save &amp; Recompute</button>
  <button class="btn success" name="finalize" onclick="return confirm('Finalize this payroll? It can no longer be edited.')">Save &amp; Finalize</button>
</div>
<?php elseif ($period['status'] === 'Finalized'): ?>
<div class="no-print buttons">
  <button class="btn success" name="mark_paid" onclick="return confirm('Confirm that this payroll has been paid.')">Mark as Paid</button>
</div>
<p class="muted no-print">Use this only after payment has been sent to employees.</p>
<?php endif; ?>
</form>
<?php page_footer();
