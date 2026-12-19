<?php
require_once __DIR__ . '/includes/auth.php';
if (admin_user()) { header('Location: index.php'); exit; }
$err = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  csrf_check();
  $email = strtolower(trim($_POST['email'] ?? ''));
  $pass = $_POST['password'] ?? '';
  $st = db()->prepare('SELECT * FROM admins WHERE email=?'); $st->execute([$email]);
  $row = $st->fetch();
  if ($row && password_verify($pass, $row['password_hash'])) {
    session_regenerate_id(true);
    $_SESSION['admin'] = ['id' => (int)$row['id'], 'name' => $row['name'], 'email' => $row['email']];
    header('Location: index.php'); exit;
  }
  $err = 'البريد الإلكتروني أو كلمة المرور غير صحيحة.';
}
?>
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>دخول الإدارة | El3shry Store</title>
<link href="https://fonts.googleapis.com/css2?family=Cairo:wght@400;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="../css/style.css">
</head>
<body>
<div class="login-box">
  <h1>لوحة تحكم المتجر</h1>
  <?php if ($err): ?><div class="alert"><?= esc($err) ?></div><?php endif; ?>
  <form method="post">
    <input type="hidden" name="csrf" value="<?= csrf() ?>">
    <label>البريد الإلكتروني<input type="email" name="email" required autocomplete="username"></label>
    <label>كلمة المرور<input type="password" name="password" required autocomplete="current-password"></label>
    <button class="btn primary">دخول</button>
  </form>
  <p class="muted small"><a class="ulink" href="../index.php">← رجوع للمتجر</a></p>
</div>
</body>
</html>
