<?php
require 'config.php';
require_login();
$pdo = db();

/** Count Monday-Friday dates between two dates (inclusive). */
function weekdays(string $from, string $to): int
{
    $count = 0;
    $period = new DatePeriod(new DateTime($from), new DateInterval('P1D'), (new DateTime($to))->modify('+1 day'));
    foreach ($period as $day) {
        if ($day->format('N') <= 5) $count++;
    }
    return $count;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    if (isset($_POST['delete_id'])) {
        $stmt = $pdo->prepare("DELETE FROM payroll_periods WHERE id = ? AND status = 'Draft'");
        $stmt->execute([(int) $_POST['delete_id']]);
        flash($stmt->rowCount() ? 'Draft payroll deleted.' : 'Only draft payrolls can be deleted.', $stmt->rowCount() ? 'success' : 'error');
        redirect('payroll.php');
    }

    $title = trim($_POST['title'] ?? '');
    $from = $_POST['date_from'] ?? '';
    $to = $_POST['date_to'] ?? '';
    $valid = DateTime::createFromFormat('Y-m-d', $from) && DateTime::createFromFormat('Y-m-d', $to);
    if ($title === '' || !$valid || $from > $to) {
        flash('Enter a title and a valid date range (From must be on or before To).', 'error');
        redirect('payroll.php');
    }
    $overlap = $pdo->prepare('SELECT COUNT(*) FROM payroll_periods WHERE date_from <= ? AND date_to >= ?');
    $overlap->execute([$to, $from]);
    if ($overlap->fetchColumn() > 0) {
        flash('This date range overlaps an existing payroll period.', 'error');
        redirect('payroll.php');
    }

    $pdo->prepare('INSERT INTO payroll_periods (title, date_from, date_to) VALUES (?, ?, ?)')->execute([$title, $from, $to]);
    $periodId = (int) $pdo->lastInsertId();
    $days = min(weekdays($from, $to), 31);

    // Add every active employee, copying today's rate and allowance
    $employees = $pdo->query("SELECT id, daily_rate, allowance FROM employees WHERE status = 'Active'")->fetchAll();
    $ins = $pdo->prepare('INSERT INTO payroll_entries (period_id, employee_id, daily_rate) VALUES (?, ?, ?)');
    foreach ($employees as $emp) {
        $ins->execute([$periodId, $emp['id'], $emp['daily_rate']]);
        save_entry((int) $pdo->lastInsertId(), $days, 0, (float) $emp['allowance'], 0);
    }
    flash('Payroll created for ' . count($employees) . " active employees with $days working days. Adjust days, overtime and deductions, then save.");
    redirect('payroll_view.php?id=' . $periodId);
}

$periods = $pdo->query('SELECT p.*, COUNT(e.id) cnt, COALESCE(SUM(e.gross_pay),0) gross, COALESCE(SUM(e.total_deductions),0) ded,
    COALESCE(SUM(e.net_pay),0) net FROM payroll_periods p LEFT JOIN payroll_entries e ON e.period_id = p.id
    GROUP BY p.id ORDER BY p.date_from DESC')->fetchAll();
page_header('Payroll');
?>
<h1>Payroll Periods</h1>
<form method="post" class="inline-form panel">
  <?= csrf_field() ?>
  <input name="title" placeholder="e.g. November 1-15, 2026" required>
  <label>From <input type="date" name="date_from" required></label>
  <label>To <input type="date" name="date_to" required></label>
  <button class="btn primary">+ Create Payroll</button>
</form>
<table>
  <tr><th>Title</th><th>Coverage</th><th>Employees</th><th class="num">Gross Pay</th><th class="num">Deductions</th><th class="num">Net Pay</th><th>Status</th><th></th></tr>
  <?php foreach ($periods as $p): ?>
  <tr>
    <td><a href="payroll_view.php?id=<?= $p['id'] ?>"><?= e($p['title']) ?></a></td>
    <td><?= date('M j', strtotime($p['date_from'])) ?> - <?= date('M j, Y', strtotime($p['date_to'])) ?></td>
    <td><?= $p['cnt'] ?></td>
    <td class="num"><?= money($p['gross']) ?></td>
    <td class="num"><?= money($p['ded']) ?></td>
    <td class="num"><strong><?= money($p['net']) ?></strong></td>
    <td><span class="badge <?= strtolower($p['status']) ?>"><?= $p['status'] ?></span></td>
    <td class="actions">
      <a class="btn small" href="payroll_view.php?id=<?= $p['id'] ?>">Open</a>
      <?php if ($p['status'] === 'Draft'): ?>
      <form method="post" onsubmit="return confirm('Delete this draft payroll?')">
        <?= csrf_field() ?><input type="hidden" name="delete_id" value="<?= $p['id'] ?>">
        <button class="btn small danger">Delete</button>
      </form>
      <?php endif; ?>
    </td>
  </tr>
  <?php endforeach; ?>
  <?php if (!$periods): ?><tr><td colspan="8">No payroll periods yet.</td></tr><?php endif; ?>
</table>
<?php page_footer();
