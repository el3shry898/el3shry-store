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
    $thr = (float)($_POST['free_ship_threshold'] ?? 500);
    if ($thr < 0) $thr = 0;
    set_setting('free_ship_threshold', (string)$thr);
    $msg = 'تم حفظ الإعدادات.';
  }
  if ($action === 'pause') {
    $paused = (string)($_POST['store_paused'] ?? '0') === '1' ? '1' : '0';
    set_setting('store_paused', $paused);
    set_setting('pause_note', trim((string)($_POST['pause_note'] ?? '')));
    $msg = $paused === '1' ? 'المتجر اتوقف مؤقتًا — الزوار هيشوفوا صفحة التحديث.' : 'المتجر رجع شغال للزوار.';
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
    <label>رقم واتساب (بكود الدولة)<input name="whatsapp" value="<?= esc(setting('whatsapp')) ?>" placeholder="201556864001"></label>
    <label>رقم فودافون كاش<input name="vodafone" value="<?= esc(setting('vodafone')) ?>"></label>
    <label>ملاحظة الشحن<input name="shipping_note" value="<?= esc(setting('shipping_note')) ?>"></label>
    <label>الشحن المجاني للطلبات فوق (ج.م)<input type="number" min="0" step="1" name="free_ship_threshold" value="<?= (int)free_ship_threshold() ?>"></label>
    <div style="display:flex;align-items:end"><button class="btn primary">حفظ</button></div>
  </form>
</div>

<?php $pausedNow = setting('store_paused', '0') === '1'; ?>
<div class="panel" id="pause">
  <h2>إيقاف المتجر مؤقتًا</h2>
  <p class="muted small" style="margin:-6px 0 12px">وقت ما بتعدّل أو تحدّث منتجات، أوقف المتجر: الزوار بيشوفوا صفحة «بنحدّث المتجر» بدل الصفحات. <b>لوحة الإدارة بتفضل شغالة عادي</b>، والطلبات المسجلة مش بتتأثر، والحالة بتفضل محفوظة بعد قفل المتصفح.</p>
  <p style="margin:0 0 12px">
    <?php if ($pausedNow): ?>
      <span class="badge" style="background:#fdecec;color:#a11d1d;border:1px solid #f3c9c9">المتجر موقوف دلوقتي — الزوار مش شايفين المنتجات</span>
    <?php else: ?>
      <span class="badge" style="background:#eef8ee;color:#1d6b1d;border:1px solid #cfe8cf">المتجر شغال دلوقتي</span>
    <?php endif; ?>
  </p>
  <form method="post" class="form-grid">
    <input type="hidden" name="csrf" value="<?= csrf() ?>">
    <input type="hidden" name="action" value="pause">
    <label>حالة المتجر
      <select name="store_paused">
        <option value="0" <?= $pausedNow ? '' : 'selected' ?>>شغال</option>
        <option value="1" <?= $pausedNow ? 'selected' : '' ?>>موقوف مؤقتًا</option>
      </select>
    </label>
    <label>الرسالة اللي بتظهر للزوار
      <input name="pause_note" maxlength="200" value="<?= esc(setting('pause_note')) ?>" placeholder="بنحدّث المتجر — راجعين بعد شوية.">
    </label>
    <div style="display:flex;align-items:end"><button class="btn primary">حفظ حالة المتجر</button></div>
  </form>
</div>

<div class="panel">
  <h2>تغيير كلمة مرور الإدارة</h2>
  <form method="post" class="form-grid">
    <input type="hidden" name="csrf" value="<?= csrf() ?>">
    <input type="hidden" name="action" value="password">
    <label>كلمة المرور الحالية<span class="pw"><input type="password" name="current" required autocomplete="current-password"><button type="button" class="pw-toggle" aria-label="إظهار كلمة المرور" aria-pressed="false"><svg class="i-on" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7-10-7-10-7z"/><circle cx="12" cy="12" r="3"/></svg><svg class="i-off" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 3l18 18"/><path d="M10.6 5.2A10.9 10.9 0 0 1 12 5c6.4 0 10 7 10 7a17.6 17.6 0 0 1-3.4 4.3"/><path d="M6.5 6.7A17.3 17.3 0 0 0 2 12s3.6 7 10 7a10.8 10.8 0 0 0 4.4-.9"/><path d="M9.9 9.9a3 3 0 0 0 4.2 4.2"/></svg></button></span></label>
    <label>كلمة المرور الجديدة<span class="pw"><input type="password" name="new" required autocomplete="new-password"><button type="button" class="pw-toggle" aria-label="إظهار كلمة المرور" aria-pressed="false"><svg class="i-on" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7-10-7-10-7z"/><circle cx="12" cy="12" r="3"/></svg><svg class="i-off" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 3l18 18"/><path d="M10.6 5.2A10.9 10.9 0 0 1 12 5c6.4 0 10 7 10 7a17.6 17.6 0 0 1-3.4 4.3"/><path d="M6.5 6.7A17.3 17.3 0 0 0 2 12s3.6 7 10 7a10.8 10.8 0 0 0 4.4-.9"/><path d="M9.9 9.9a3 3 0 0 0 4.2 4.2"/></svg></button></span></label>
    <div style="display:flex;align-items:end"><button class="btn primary">تغيير</button></div>
  </form>
  <p class="muted small">الحساب الحالي: <?= esc($a['email']) ?></p>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
