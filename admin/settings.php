<?php
$active = 'settings'; $title = 'الإعدادات';
require __DIR__ . '/includes/auth.php';
$a = require_admin();
$msg = ''; $err = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  csrf_check();
  $action = $_POST['action'] ?? '';
  if ($action === 'store') {
    set_setting('store_name', trim($_POST['store_name'] ?? 'El3shry Store'));
    set_setting('whatsapp', preg_replace('/\D/', '', $_POST['whatsapp'] ?? ''));
    set_setting('vodafone', trim($_POST['vodafone'] ?? ''));
    set_setting('shipping_note', trim($_POST['shipping_note'] ?? ''));
    $msg = 'تم حفظ الإعدادات.';
  }
  if ($action === 'password') {
    $cur = $_POST['current'] ?? ''; $new = $_POST['new'] ?? '';
    $st = db()->prepare('SELECT * FROM admins WHERE id=?'); $st->execute([$a['id']]); $row = $st->fetch();
    if (!$row || !password_verify($cur, $row['password_hash'])) $err = 'كلمة المرور الحالية غير صحيحة.';
    elseif (mb_strlen($new) < 8) $err = 'كلمة المرور الجديدة لازم تكون 8 أحرف على الأقل.';
    else { db()->prepare('UPDATE admins SET password_hash=? WHERE id=?')->execute([password_hash($new, PASSWORD_DEFAULT), $a['id']]); $msg = 'تم تغيير كلمة المرور.'; }
  }
}
require __DIR__ . '/includes/header.php';
?>
<?php if ($msg): ?><div class="alert" style="background:#ecfdf5;border-color:#a7f3d0;color:#065f46"><?= esc($msg) ?></div><?php endif; ?>
<?php if ($err): ?><div class="alert"><?= esc($err) ?></div><?php endif; ?>

<div class="panel">
  <h2>بيانات المتجر</h2>
  <form method="post" class="form-grid">
    <input type="hidden" name="csrf" value="<?= csrf() ?>">
    <input type="hidden" name="action" value="store">
    <label>اسم المتجر<input name="store_name" value="<?= esc(setting('store_name')) ?>"></label>
    <label>رقم واتساب (بكود الدولة)<input name="whatsapp" value="<?= esc(setting('whatsapp')) ?>" placeholder="201016324674"></label>
    <label>رقم فودافون كاش<input name="vodafone" value="<?= esc(setting('vodafone')) ?>"></label>
    <label>ملاحظة الشحن<input name="shipping_note" value="<?= esc(setting('shipping_note')) ?>"></label>
    <div style="display:flex;align-items:end"><button class="btn primary">حفظ</button></div>
  </form>
</div>

<div class="panel">
  <h2>تغيير كلمة مرور الإدارة</h2>
  <form method="post" class="form-grid">
    <input type="hidden" name="csrf" value="<?= csrf() ?>">
    <input type="hidden" name="action" value="password">
    <label>كلمة المرور الحالية<input type="password" name="current" required></label>
    <label>كلمة المرور الجديدة<input type="password" name="new" required></label>
    <div style="display:flex;align-items:end"><button class="btn primary">تغيير</button></div>
  </form>
  <p class="muted small">الحساب الحالي: <?= esc($a['email']) ?></p>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
