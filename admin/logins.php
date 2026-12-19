<?php
$active = 'logins'; $title = 'محاولات الدخول';
require __DIR__ . '/includes/auth.php';
$a = require_admin();
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'clear') {
  csrf_check();
  set_setting('last_admin_login', date('Y-m-d H:i:s'));
  header('Location: logins.php'); exit;
}
$rows = db()->query('SELECT * FROM login_tries ORDER BY id DESC LIMIT 200')->fetchAll();
$okIps = [];
foreach (db()->query('SELECT DISTINCT ip FROM login_tries WHERE ok=1')->fetchAll() as $r) $okIps[$r['ip']] = true;
require __DIR__ . '/includes/header.php';
?>
<div class="panel">
  <p class="muted small">كل محاولة دخول للوحة التحكم، الناجحة والفاشلة. لو شفت محاولات فاشلة من IP مش بتاعك، غيّر كلمة السر فورًا من صفحة "تغيير كلمة السر".</p>
  <form method="post"><input type="hidden" name="csrf" value="<?= csrf() ?>"><input type="hidden" name="action" value="clear"><button class="btn sm">علّم الكل كمقروء</button></form>
</div>
<div class="panel">
  <?php if (!$rows): ?>
    <p class="muted">لسه مفيش محاولات مسجلة.</p>
  <?php else: ?>
  <table class="table cards">
    <thead><tr><th>الوقت</th><th>النتيجة</th><th>الإيميل</th><th>IP</th><th>IP ده دخل قبل كده؟</th></tr></thead>
    <tbody>
    <?php foreach ($rows as $r): ?>
      <tr>
        <td data-label="الوقت"><?= esc(fmt_dt($r['created_at'])) ?></td>
        <td data-label="النتيجة"><?php if ((int)$r['ok'] === 1): ?><span class="badge" style="background:#eef7f0;color:#1f7a45">دخول ناجح</span><?php else: ?><span class="badge" style="background:#fdf2f2;color:#8f1d1d">فاشلة</span><?php endif; ?></td>
        <td data-label="الإيميل"><?= esc($r['email']) ?></td>
        <td data-label="IP"><?= esc($r['ip']) ?></td>
        <td data-label="IP معروف"><?= isset($okIps[$r['ip']]) ? 'أيوه' : 'لأ' ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  <?php endif; ?>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
