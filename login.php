<?php
require 'config.php';
if (!empty($_SESSION['user_id'])) redirect('index.php');

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $stmt = db()->prepare('SELECT * FROM users WHERE username = ?');
    $stmt->execute([trim($_POST['username'] ?? '')]);
    $user = $stmt->fetch();
    if ($user && password_verify($_POST['password'] ?? '', $user['password_hash'])) {
        session_regenerate_id(true);
        $_SESSION['user_id'] = $user['id'];
        $_SESSION['full_name'] = $user['full_name'];
        redirect('index.php');
    }
    $error = 'Invalid username or password.';
}
?>
<!DOCTYPE html>
<html lang="en">
<head><meta charset="utf-8"><title>Login - Payroll System</title><link rel="stylesheet" href="assets/style.css"><script src="assets/interactions.js" defer></script><script>try{document.documentElement.setAttribute("data-theme",localStorage.getItem("payroll-theme")||"light");}catch(e){}</script></head>
<body class="login-page">
<form method="post" class="login-box">
  <h1>&#128176; Payroll System</h1>
  <p class="muted"><?= e(COMPANY_NAME) ?></p>
  <?php if ($error): ?><div class="alert error"><?= e($error) ?></div><?php endif; ?>
  <?= csrf_field() ?>
  <label>Username <input type="text" name="username" required autofocus></label>
  <label>Password <input type="password" name="password" required></label>
  <button class="btn primary full">Log In</button>
</form>
</body>
</html>
