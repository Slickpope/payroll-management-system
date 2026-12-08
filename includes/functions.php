<?php
session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax']);
session_start();

function db(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        $pdo = new PDO('mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4', DB_USER, DB_PASS, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
    }
    return $pdo;
}

function e($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function money($amount): string
{
    return 'GH&#8373;' . number_format((float) $amount, 2);
}

function redirect(string $url): void
{
    header('Location: ' . $url);
    exit;
}

function flash(?string $message = null, string $type = 'success')
{
    if ($message !== null) {
        $_SESSION['flash'] = ['msg' => $message, 'type' => $type];
        return null;
    }
    $f = $_SESSION['flash'] ?? null;
    unset($_SESSION['flash']);
    return $f;
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(16));
    }
    return $_SESSION['csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf" value="' . csrf_token() . '">';
}

function verify_csrf(): void
{
    if (!hash_equals($_SESSION['csrf'] ?? '', $_POST['csrf'] ?? '')) {
        http_response_code(400);
        exit('Invalid form token. Please go back and try again.');
    }
}

function require_login(): void
{
    if (empty($_SESSION['user_id'])) {
        redirect('login.php');
    }
}

function num($value, float $min = 0, float $max = 1000000): ?float
{
    if (!is_numeric($value)) return null;
    $n = round((float) $value, 2);
    return ($n < $min || $n > $max) ? null : $n;
}

/** Calculate monthly resident PAYE using the GRA bands effective on the payroll date. */
function ghana_paye(float $chargeableIncome, string $taxDate): float
{
    $bands = $taxDate >= '2026-09-01'
        ? [[588, 0], [80, 0.05], [100, 0.10], [2900, 0.175], [16000, 0.25], [30332, 0.30], [null, 0.35]]
        : [[490, 0], [110, 0.05], [130, 0.10], [3166, 0.175], [16000, 0.25], [30520, 0.30], [null, 0.35]];

    $remaining = max(0, $chargeableIncome);
    $tax = 0.0;
    foreach ($bands as [$band, $rate]) {
        $taxable = $band === null ? $remaining : min($remaining, $band);
        $tax += $taxable * $rate;
        $remaining -= $taxable;
        if ($remaining <= 0) break;
    }

    return round($tax, 2);
}

/**
 * Compute pay for one payroll entry.
 * $deductionTypes: active optional deductions, excluding statutory Ghana deductions.
 * Returns basic, overtime, gross, a list of deductions, total deductions and net pay.
 */
function compute_pay(
    float $dailyRate,
    float $days,
    float $otHours,
    float $allowance,
    float $otherDeduction,
    array $deductionTypes,
    float $previousChargeableIncome = 0,
    float $previousPaye = 0,
    string $taxDate = '2026-09-01'
): array
{
    $basic = round($dailyRate * $days, 2);
    $hourly = $dailyRate / HOURS_PER_DAY;
    $overtime = round($otHours * $hourly * OVERTIME_RATE, 2);
    $gross = round($basic + $overtime + $allowance, 2);

    $ssnit = round($basic * SSNIT_EMPLOYEE_RATE, 2);
    $chargeableIncome = max(0, $gross - $ssnit);
    $paye = round(max(0, ghana_paye($previousChargeableIncome + $chargeableIncome, $taxDate) - $previousPaye), 2);
    $items = [
        ['name' => 'SSNIT Contribution (Employee 5.5%)', 'amount' => $ssnit],
        ['name' => 'PAYE', 'amount' => $paye],
    ];
    foreach ($deductionTypes as $d) {
        $amount = $d['type'] === 'percent' ? $gross * $d['amount'] / 100 : (float) $d['amount'];
        $items[] = ['name' => $d['name'], 'amount' => round($amount, 2)];
    }
    if ($otherDeduction > 0) {
        $items[] = ['name' => 'Other Deductions (Cash Advance / Loans)', 'amount' => round($otherDeduction, 2)];
    }
    // Deductions can never be more than gross pay
    $total = round(min(array_sum(array_column($items, 'amount')), $gross), 2);

    return [
        'basic' => $basic,
        'overtime' => $overtime,
        'gross' => $gross,
        'items' => $items,
        'total_deductions' => $total,
        'net' => round($gross - $total, 2),
    ];
}

/** Recalculate and save one entry (and its deduction snapshot). */
function save_entry(int $entryId, float $days, float $otHours, float $allowance, float $otherDeduction): void
{
    $pdo = db();
    $entry = $pdo->prepare('SELECT * FROM payroll_entries WHERE id = ?');
    $entry->execute([$entryId]);
    $row = $entry->fetch();
    if (!$row) return;

    $types = $pdo->query("SELECT name, type, amount FROM deduction_types
        WHERE active = 1 AND LOWER(name) NOT IN
        ('sss contribution', 'philhealth', 'pag-ibig fund', 'withholding tax', 'ssnit contribution', 'paye')
        ORDER BY id")->fetchAll();
    $period = $pdo->prepare('SELECT p.date_from, p.date_to FROM payroll_entries pe
        JOIN payroll_periods p ON p.id = pe.period_id WHERE pe.id = ?');
    $period->execute([$entryId]);
    $dates = $period->fetch();

    $previous = $pdo->prepare("SELECT pe.basic_pay, pe.gross_pay, pd.amount paye
        FROM payroll_entries pe
        JOIN payroll_periods p ON p.id = pe.period_id
        LEFT JOIN payroll_deductions pd ON pd.entry_id = pe.id AND pd.name = 'PAYE'
        WHERE pe.employee_id = ? AND p.status IN ('Finalized', 'Paid')
          AND p.date_to < ? AND DATE_FORMAT(p.date_to, '%Y-%m') = DATE_FORMAT(?, '%Y-%m')");
    $previous->execute([$row['employee_id'], $dates['date_from'], $dates['date_to']]);
    $previousChargeableIncome = 0.0;
    $previousPaye = 0.0;
    foreach ($previous->fetchAll() as $pastEntry) {
        $pastSsnit = round((float) $pastEntry['basic_pay'] * SSNIT_EMPLOYEE_RATE, 2);
        $previousChargeableIncome += max(0, (float) $pastEntry['gross_pay'] - $pastSsnit);
        $previousPaye += (float) ($pastEntry['paye'] ?? 0);
    }

    $pay = compute_pay(
        (float) $row['daily_rate'],
        $days,
        $otHours,
        $allowance,
        $otherDeduction,
        $types,
        $previousChargeableIncome,
        $previousPaye,
        $dates['date_to']
    );

    $pdo->beginTransaction();
    $pdo->prepare('UPDATE payroll_entries SET days_worked=?, overtime_hours=?, allowance=?, other_deduction=?,
        basic_pay=?, overtime_pay=?, gross_pay=?, total_deductions=?, net_pay=? WHERE id=?')
        ->execute([$days, $otHours, $allowance, $otherDeduction, $pay['basic'], $pay['overtime'], $pay['gross'],
            $pay['total_deductions'], $pay['net'], $entryId]);
    $pdo->prepare('DELETE FROM payroll_deductions WHERE entry_id = ?')->execute([$entryId]);
    $ins = $pdo->prepare('INSERT INTO payroll_deductions (entry_id, name, amount) VALUES (?, ?, ?)');
    foreach ($pay['items'] as $item) {
        $ins->execute([$entryId, $item['name'], $item['amount']]);
    }
    $pdo->commit();
}

function page_header(string $title): void
{
    $f = flash();
    $current = basename($_SERVER['SCRIPT_NAME']);
    $links = ['index.php' => 'Dashboard', 'employees.php' => 'Employees', 'departments.php' => 'Departments',
              'deductions.php' => 'Deductions', 'payroll.php' => 'Payroll'];
    echo '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">';
    echo '<title>' . e($title) . ' - Payroll System</title><link rel="stylesheet" href="assets/style.css"><script src="assets/interactions.js" defer></script>';
    echo '<script>try{var savedTheme=localStorage.getItem("payroll-theme")||"light";document.documentElement.setAttribute("data-theme",savedTheme);}catch(e){}</script>';
    echo '</head><body>';
    echo '<header class="topbar"><div class="brand">&#128176; Payroll System</div><nav>';
    foreach ($links as $file => $label) {
        $active = ($current === $file || ($file === 'payroll.php' && in_array($current, ['payroll_view.php', 'payslip.php']))
            || ($file === 'employees.php' && $current === 'employee_form.php')) ? ' class="active"' : '';
        echo '<a href="' . $file . '"' . $active . '>' . $label . '</a>';
    }
    echo '</nav><div class="theme-picker"><label for="theme-select">Theme</label><select id="theme-select" aria-label="Choose theme">';
    foreach (['light' => 'Light', 'dark' => 'Dark', 'ocean' => 'Ocean', 'forest' => 'Forest', 'royal' => 'Royal',
              'ink' => 'Ink & Mint', 'butter' => 'Buttercream & Plum',
              'fog' => 'Fog & Ocean Teal'] as $value => $label) {
        echo '<option value="' . $value . '">' . $label . '</option>';
    }
    echo '</select></div><div class="user">' . e($_SESSION['full_name'] ?? '') . ' &middot; <a href="logout.php">Logout</a></div></header>';
    echo '<script>(function(){var select=document.getElementById("theme-select");var theme=document.documentElement.getAttribute("data-theme")||"light";select.value=theme;select.addEventListener("change",function(){document.documentElement.setAttribute("data-theme",this.value);try{localStorage.setItem("payroll-theme",this.value);}catch(e){}});})();</script><main>';
    if ($f) echo '<div class="alert ' . e($f['type']) . '">' . e($f['msg']) . '</div>';
}

function page_footer(): void
{
    echo '</main><footer>&copy; ' . date('Y') . ' ' . e(COMPANY_NAME) . ' &middot; Payroll Management System</footer></body></html>';
}
