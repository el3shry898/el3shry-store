<?php
$active = 'backup'; $title = 'نسخة احتياطية';
require __DIR__ . '/includes/auth.php';
$a = require_admin();
require_once __DIR__ . '/../includes/backup.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'run') {
  csrf_check();
  $r = backup_run();
  header('Location: backup.php?done=' . urlencode($r['file']) . ($r['ok'] ? '' : '&fail=1')); exit;
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'del') {
  csrf_check();
  $f = basename((string)($_POST['file'] ?? ''));
  if ($f !== '' && is_file(backup_dir() . '/' . $f)) @unlink(backup_dir() . '/' . $f);
  header('Location: backup.php'); exit;
}
$done = trim($_GET['done'] ?? '');
$fail = !empty($_GET['fail']);
$list = backup_list();
$canExport = admin_perm('settings') === 'edit';
$key = setting('backup_key', '');
if ($key === '') {
  $key = bin2hex(random_bytes(12));
  set_setting('backup_key', $key);
}
require __DIR__ . '/includes/header.php';
?>
<?php if ($done): ?>
  <div class="note-box" style="<?= $fail ? 'background:#fdf3f3' : 'background:#eef7f0' ?>">
    <b><?= $fail ? 'النسخة اتعملت بس مش اتكتبت صح' : 'تم عمل نسخة احتياطية' ?></b>
    <p style="margin:6px 0 0"><?= esc($done) ?></p>
  </div>
<?php endif; ?>
<div class="panel">
  <h2>نسخة احتياطية الآن</h2>
  <p class="muted small">بتحفظ كل الطلبات والمنتجات والإعدادات وطلبات الاستبدال في ملف JSON واحد، وبنحتفظ بآخر 14 نسخة.</p>
  <form method="post"><input type="hidden" name="csrf" value="<?= csrf() ?>"><input type="hidden" name="action" value="run"><button class="btn primary">اعمل نسخة احتياطية</button></form>
</div>
<div class="panel">
  <h2>رجوع النسخة</h2>
  <p class="muted small">لو احتجت ترجع بيانات المتجر لنسخة قديمة، من صفحة «رجوع النسخة» — بمعاينة قبل التنفيذ، ونسخة أوتوماتيك من الوضع الحالي قبل أي تغيير.</p>
  <?php if (!empty($a['is_owner'])): ?><a class="btn sm" href="restore.php">رجوع النسخة</a><?php endif; ?>
</div>
<div class="panel">
  <h2>النسخ الموجودة</h2>
  <?php if (!$list): ?>
    <p class="muted">لسه مفيش نسخ.</p>
  <?php else: ?>
    <table class="table cards">
      <thead><tr><th>الملف</th><th>التاريخ</th><th>الحجم</th><th></th></tr></thead>
      <tbody>
      <?php foreach ($list as $b): ?>
        <tr>
          <td data-label="الملف"><?= esc($b['name']) ?></td>
          <td data-label="التاريخ"><?= esc($b['time']) ?></td>
          <td data-label="الحجم"><?= number_format($b['size'] / 1024, 0) ?> ك.ب</td>
          <td data-label="تحميل">
            <?php if ($canExport): ?>
            <a class="btn sm" href="backup-file.php?f=<?= esc(urlencode($b['name'])) ?>">تحميل</a>
            <form method="post" class="inline" onsubmit="return confirm('تحذف النسخة دي؟')"><input type="hidden" name="csrf" value="<?= csrf() ?>"><input type="hidden" name="action" value="del"><input type="hidden" name="file" value="<?= esc($b['name']) ?>"><button class="btn sm danger">حذف</button></form>
            <?php else: ?>
            <span class="muted small">التحميل متاح للتعديل الكامل بس</span>
            <?php endif; ?>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  <?php endif; ?>
</div>
<div class="panel">
  <h2>نسخة تلقائية</h2>
  <p class="muted small">لو عايز النسخة تتاخد لوحدها كل يوم، استخدم الرابط ده من أي خدمة جدولة (cron) خارجية. الرابط بيعمل نسخة واحدة كل ما يتفتح:</p>
  <?php if ($canExport): ?>
  <p><code style="word-break:break-all"><?= esc(base_url() . 'backup-cron.php?key=' . $key) ?></code></p>
  <?php else: ?>
  <p class="muted small">الرابط السري للنسخة التلقائية بيظهر لصاحب المتجر وللحسابات اللي عندها «تعديل كامل» على الإعدادات بس.</p>
  <?php endif; ?>
  <p class="muted small">الملفات محفوظة في مجلد مقفول (مش متاح من المتصفح)، والتحميل بيتم من هنا للأدمن بس.</p>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
