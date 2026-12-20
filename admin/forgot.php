<?php
require_once __DIR__ . '/includes/auth.php';
if (admin_user()) { header('Location: index.php'); exit; }
$err = ''; $ok = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  csrf_check();
  $email = strtolower(trim((string)($_POST['email'] ?? '')));
  $code = strtoupper(trim((string)($_POST['code'] ?? '')));
  $code = preg_replace('/[^A-Z0-9]/', '', $code);
  $new = (string)($_POST['new'] ?? '');
  $rep = (string)($_POST['repeat'] ?? '');
  $ip = substr((string)($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45);
  $hash = setting('recovery_hash');
  $st = db()->prepare('SELECT * FROM admins WHERE email=?'); $st->execute([$email]);
  $row = $st->fetch();
  if ($hash === '') $err = 'مفيش كود استرجاع شغال. اطلب من صاحب المتجر يعمل كود جديد من لوحة التحكم.';
  elseif (!$row) $err = 'البريد أو الكود مش صح.';
  elseif (!password_verify($code, $hash)) $err = 'البريد أو الكود مش صح.';
  elseif (strlen($new) < 8) $err = 'كلمة السر الجديدة لازم تكون 8 حروف أو أرقام على الأقل.';
  elseif ($new !== $rep) $err = 'كلمتين السر الجداد مش زي بعض.';
  if ($err === '') {
    db()->prepare('UPDATE admins SET password_hash=? WHERE id=?')->execute([password_hash($new, PASSWORD_DEFAULT), (int)$row['id']]);
    set_setting('recovery_hash', '');
    set_setting('recovery_used_at', date('Y-m-d H:i:s'));
    db()->prepare('INSERT INTO login_tries (ip,email,ok) VALUES (?,?,1)')->execute([$ip, $email]);
    $ok = 'تم تغيير كلمة السر. تقدر تدخل بيها دلوقتي من صفحة الدخول.';
  } else {
    db()->prepare('INSERT INTO login_tries (ip,email,ok) VALUES (?,?,0)')->execute([$ip, $email]);
    sleep(1);
  }
}
?>
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>استرجاع كلمة السر | El3shry Store</title>
<link href="https://fonts.googleapis.com/css2?family=Cairo:wght@400;600;700;800&display=swap" rel="stylesheet">
<link rel="icon" type="image/png" href="../img/icon.png">
<link rel="stylesheet" href="../css/style.css?v=20261219gb">
</head>
<body>
<div class="login-box">
  <img class="login-mark" src="../img/lockup-black.png" alt="El3shry Store">
  <h1 style="font-size:26px;line-height:1.45">استرجاع كلمة السر</h1>
  <?php if ($ok): ?><div class="note-box" style="background:#eef7f0"><b><?= esc($ok) ?></b></div>
  <p class="muted small"><a class="ulink" href="login.php">← صفحة الدخول</a></p>
  <?php else: ?>
  <?php if ($err): ?><div class="alert"><?= esc($err) ?></div><?php endif; ?>
  <p class="muted small" style="margin:0 0 10px">اكتب بريدك وكود الاسترجاع اللي حفظته، واختار كلمة سر جديدة. الكود بيشتغل مرة واحدة بس.</p>
  <form method="post">
    <input type="hidden" name="csrf" value="<?= csrf() ?>">
    <label>البريد الإلكتروني<input type="email" name="email" required autocomplete="username"></label>
    <label>كود الاسترجاع<input type="text" name="code" required dir="ltr" placeholder="XXXX-XXXX-XXXX-XXXX" autocomplete="off"></label>
    <label>كلمة السر الجديدة (8 حروف على الأقل)<input type="password" name="new" required minlength="8" autocomplete="new-password"></label>
    <label>تأكيد كلمة السر<input type="password" name="repeat" required minlength="8" autocomplete="new-password"></label>
    <button class="btn primary">غيّر كلمة السر</button>
  </form>
  <?php endif; ?>
  <p class="muted small"><a class="ulink" href="../index.php">← رجوع للمتجر</a></p>
</div>
<script src="../js/app.js?v=20261220a" defer></script>
</body>
</html>
