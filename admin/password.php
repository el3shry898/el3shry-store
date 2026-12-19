<?php
$active = 'password'; $title = 'تغيير كلمة السر';
require __DIR__ . '/includes/auth.php';
$a = require_admin();
$ok = ''; $err = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  csrf_check();
  $cur = (string)($_POST['current'] ?? '');
  $new = (string)($_POST['new'] ?? '');
  $rep = (string)($_POST['repeat'] ?? '');
  $st = db()->prepare('SELECT * FROM admins WHERE id=?'); $st->execute([(int)$a['id']]);
  $row = $st->fetch();
  if (!$row || !password_verify($cur, $row['password_hash'])) $err = 'كلمة السر الحالية مش صح.';
  elseif (strlen($new) < 8) $err = 'كلمة السر الجديدة لازم تكون 8 حروف أو أرقام على الأقل.';
  elseif ($new !== $rep) $err = 'كلمتين السر الجداد مش زي بعض.';
  else {
    db()->prepare('UPDATE admins SET password_hash=? WHERE id=?')->execute([password_hash($new, PASSWORD_DEFAULT), (int)$a['id']]);
    session_regenerate_id(true);
    $ok = 'تم تغيير كلمة السر.';
  }
}
require __DIR__ . '/includes/header.php';
?>
<?php if ($ok): ?><div class="note-box" style="background:#eef7f0"><b><?= esc($ok) ?></b></div><?php endif; ?>
<?php if ($err): ?><div class="alert"><?= esc($err) ?></div><?php endif; ?>
<div class="panel">
  <h2>تغيير كلمة السر</h2>
  <p class="muted small">كلمة السر بتحمي كل الطلبات وبيانات العملاء، خليها طويلة ومش مستخدمة في مكان تاني.</p>
  <form method="post">
    <input type="hidden" name="csrf" value="<?= csrf() ?>">
    <label>كلمة السر الحالية<input type="password" name="current" required autocomplete="current-password"></label>
    <label>كلمة السر الجديدة (8 حروف على الأقل)<input type="password" name="new" required minlength="8" autocomplete="new-password"></label>
    <label>تأكيد كلمة السر الجديدة<input type="password" name="repeat" required minlength="8" autocomplete="new-password"></label>
    <button class="btn primary">حفظ كلمة السر</button>
  </form>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
