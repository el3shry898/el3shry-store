<?php
// رجوع النسخة الاحتياطية — لصاحب المتجر بس
$active = 'backup'; $title = 'رجوع النسخة';
require __DIR__ . '/includes/auth.php';
require_owner();
require_once __DIR__ . '/../includes/backup.php';

$dir = backup_dir();

// أسماء الجداول بالعربي للعرض
$labels = [
  'orders' => 'الطلبات', 'order_items' => 'أصناف الطلبات', 'order_events' => 'سجل متابعة الطلبات',
  'products' => 'المنتجات', 'product_images' => 'صور المنتجات', 'product_categories' => 'ربط المنتجات بالأقسام',
  'product_drafts' => 'مسودات المنتجات', 'product_reviews' => 'تقييمات العملاء', 'sales' => 'مبيعات المحل',
  'categories' => 'الأقسام', 'settings' => 'الإعدادات', 'shipping_fees' => 'مصاريف الشحن',
  'return_requests' => 'طلبات الاستبدال', 'return_events' => 'سجل الاستبدال', 'admins' => 'حسابات المدراء',
  'acc_prices' => 'أسعار الإكسسوارات', 'perfume_mixes' => 'تركيب البرفانات', 'shop_cash' => 'حركة الكاش',
  'shop_expenses' => 'المصروفات', 'shop_recharges' => 'شحن المحفظة',
];
function rl(string $t): string { global $labels; return $labels[$t] ?? $t; }

function restore_read(string $path): ?array {
  if (!is_file($path)) return null;
  $raw = @file_get_contents($path);
  if ($raw === false || $raw === '') return null;
  $d = json_decode($raw, true);
  if (!is_array($d) || !isset($d['tables']) || !is_array($d['tables'])) return null;
  return $d;
}
function restore_tables(array $d): array {
  $out = [];
  foreach (backup_tables() as $t) if (isset($d['tables'][$t]) && is_array($d['tables'][$t])) $out[$t] = $d['tables'][$t];
  return $out;
}
function restore_cols(string $t): array {
  try { $rows = db()->query("SHOW COLUMNS FROM `$t`")->fetchAll(); }
  catch (Throwable $e) { return []; }
  return array_map(function ($r) { return (string)$r['Field']; }, $rows);
}
function restore_preview_from(array $p): ?array {
  if (empty($p['path']) || !is_file($p['path'])) return null;
  $d = restore_read($p['path']);
  if (!$d) return null;
  return ['name' => (string)$p['name'], 'created' => (string)($p['created'] ?? ''), 'size' => (int)filesize($p['path']), 'plan' => restore_plan(restore_tables($d))];
}

function restore_count(string $t): int {
  try { return (int)db()->query("SELECT COUNT(*) c FROM `$t`")->fetch()['c']; }
  catch (Throwable $e) { return -1; }
}
// ملخص اللي هيحصل لكل جدول
function restore_plan(array $tables): array {
  $plan = [];
  foreach ($tables as $t => $info) {
    $backupRows = isset($info['rows']) && is_array($info['rows']) ? $info['rows'] : [];
    $cols = restore_cols($t);
    if (!$cols) { $plan[$t] = ['current' => -1, 'backup' => count($backupRows), 'diff' => 0, 'note' => 'الجدول مش موجود على الموقع — هيتخطى']; continue; }
    $cur = restore_count($t);
    $backup = count($backupRows);
    $plan[$t] = ['current' => $cur, 'backup' => $backup, 'diff' => $backup - $cur, 'note' => ''];
  }
  return $plan;
}

$msg = ''; $err = ''; $preview = null; $pending = $_SESSION['restore_pending'] ?? null;

// ١) معاينة: من ملف مرفوع أو من نسخة موجودة على السيرفر
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'preview') {
  csrf_check();
  $path = '';
  $name = '';
  if (!empty($_FILES['file']['tmp_name']) && is_uploaded_file($_FILES['file']['tmp_name'])) {
    $name = 'restore-upload-' . bin2hex(random_bytes(6)) . '.json';
    $path = $dir . '/' . $name;
    if (!@move_uploaded_file($_FILES['file']['tmp_name'], $path)) { $err = 'مش قدرنا نستقبل الملف، جرب تاني.'; $path = ''; }
  } elseif (!empty($_POST['file'])) {
    $f = basename((string)$_POST['file']);
    if (preg_match('/^[A-Za-z0-9._-]+\.json$/', $f) && is_file($dir . '/' . $f)) { $path = $dir . '/' . $f; $name = $f; }
  }
  if ($err === '' && $path !== '') {
    $d = restore_read($path);
    if (!$d) { $err = 'الملف ده مش نسخة احتياطية صالحة (مفيش بيانات جواه).'; }
    else {
      $tables = restore_tables($d);
      if (!$tables) { $err = 'الملف مفيهوش أي جدول من جداول المتجر.'; }
      else {
        $_SESSION['restore_pending'] = ['path' => $path, 'name' => $name, 'created' => (string)($d['created_at'] ?? ''), 'sha' => hash_file('sha256', $path)];
        $pending = $_SESSION['restore_pending'];
        $preview = ['name' => $name, 'created' => (string)($d['created_at'] ?? ''), 'size' => filesize($path), 'plan' => restore_plan($tables)];
      }
    }
  }
}

// ٢) تنفيذ
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'exec') {
  csrf_check();
  $word = trim((string)($_POST['word'] ?? ''));
  if (!$pending || !is_file($pending['path'])) { $err = 'مفيش نسخة محددة. ارفع الملف أو اختار نسخة الأول.'; }
  elseif (hash_file('sha256', $pending['path']) !== $pending['sha']) { $err = 'الملف اتغير بعد المعاينة. اعمل معاينة تاني.'; }
  elseif ($word !== 'رجوع') { $err = 'لازم تكتب كلمة «رجوع» بالظبط في خانة التأكيد.'; if ($pending) $preview = restore_preview_from($pending); }
  else {
    $d = restore_read($pending['path']);
    $tables = $d ? restore_tables($d) : [];
    if (!$tables) { $err = 'الملف بقى مش صالح. ارفعه تاني.'; }
    else {
      // نسخة أوتوماتيك من الوضع الحالي قبل أي تغيير
      $snap = backup_run();
      $pdo = db();
      $done = [];
      try {
        $pdo->exec('SET FOREIGN_KEY_CHECKS=0');
        $pdo->beginTransaction();
        foreach ($tables as $t => $info) {
          $cols = restore_cols($t);
          if (!$cols) { $done[$t] = 'اتخطى'; continue; }
          $rows = isset($info['rows']) && is_array($info['rows']) ? $info['rows'] : [];
          $pdo->exec("DELETE FROM `$t`");
          $n = 0;
          if ($rows) {
            // الأعمدة اللي في الملف والموجودة فعلاً في الجدول
            $use = [];
            foreach ($rows as $r) foreach ($r as $k => $v) if (in_array($k, $cols, true) && !in_array($k, $use, true)) $use[] = $k;
            if ($use) {
              $sql = "INSERT INTO `$t` (`" . implode('`,`', $use) . "`) VALUES (" . implode(',', array_fill(0, count($use), '?')) . ")";
              $st = $pdo->prepare($sql);
              foreach ($rows as $r) {
                $vals = [];
                foreach ($use as $c) $vals[] = array_key_exists($c, $r) ? $r[$c] : null;
                $st->execute($vals); $n++;
              }
            }
          }
          $done[$t] = $n;
        }
        $pdo->commit();
        $pdo->exec('SET FOREIGN_KEY_CHECKS=1');
        $msg = 'تم الرجوع للنسخة «' . $pending['name'] . '».';
        $_SESSION['restore_last'] = ['snap' => $snap['file'], 'from' => $pending['name'], 'done' => $done, 'at' => date('Y-m-d H:i:s')];
        unset($_SESSION['restore_pending']);
        if (strpos($pending['name'], 'restore-upload-') === 0) @unlink($pending['path']);
        $pending = null;
      } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        try { $pdo->exec('SET FOREIGN_KEY_CHECKS=1'); } catch (Throwable $e2) {}
        $err = 'حصل خطأ في النص، ومفيش أي حاجة اتغيرت. النسخة الأوتوماتيك اتعملت: ' . $snap['file'] . ' — التفاصيل: ' . $e->getMessage();
      }
      if ($err !== '' && $pending) $preview = restore_preview_from($pending);
    }
  }
}

$list = backup_list();
$last = $_SESSION['restore_last'] ?? null;
if (!empty($_GET['forget'])) { unset($_SESSION['restore_last']); $last = null; }
require __DIR__ . '/includes/header.php';
?>
<?php if ($msg): ?><div class="note-box" style="background:#eef7f0"><b><?= esc($msg) ?></b></div><?php endif; ?>
<?php if ($err): ?><div class="note-box" style="background:#fdf3f3"><b><?= esc($err) ?></b></div><?php endif; ?>

<?php if ($last): ?>
<div class="panel">
  <h2>آخر رجوع</h2>
  <p class="small">اتعمل في <?= esc($last['at']) ?> من النسخة <b><?= esc($last['from']) ?></b>.</p>
  <p class="small">وقبل التنفيذ أخدنا نسخة أوتوماتيك من الوضع اللي كان موجود: <b><?= esc($last['snap']) ?></b> — لو الرجوع طلع غلط، ارجع للنسخة دي بنفس الطريقة من اللستة تحت.</p>
  <p class="muted small">اللي اترجع: <?php $parts = []; foreach ($last['done'] as $t => $n) $parts[] = rl($t) . ' ' . (is_int($n) ? $n : $n); echo esc(implode(' · ', $parts)); ?></p>
  <a class="btn sm" href="restore.php?forget=1">تمام</a>
</div>
<?php endif; ?>

<?php if ($preview): ?>
<div class="panel">
  <h2>معاينة قبل الرجوع</h2>
  <p class="small">الملف: <b><?= esc($preview['name']) ?></b> — اتعمل في <?= esc($preview['created'] ?: 'غير معروف') ?> — <?= number_format($preview['size'] / 1024, 0) ?> ك.ب</p>
  <p class="muted small">الجدول اللي مش موجود في الملف هيفضل زي ما هو. الجداول اللي في الملف هتتمسح وتترجع من الملف بالظبط.</p>
  <table class="table cards">
    <thead><tr><th>الجدول</th><th>على الموقع دلوقتي</th><th>في النسخة</th><th>الفرق</th></tr></thead>
    <tbody>
    <?php foreach ($preview['plan'] as $t => $p): ?>
      <tr>
        <td data-label="الجدول"><?= esc(rl($t)) ?></td>
        <td data-label="على الموقع"><?= $p['current'] < 0 ? '—' : (int)$p['current'] ?></td>
        <td data-label="في النسخة"><?= (int)$p['backup'] ?></td>
        <td data-label="الفرق">
          <?php if ($p['current'] < 0): ?><span class="muted small">هيتخطى</span>
          <?php elseif ($p['diff'] === 0): ?><span class="muted small">زي ما هي</span>
          <?php elseif ($p['diff'] > 0): ?>+<?= (int)$p['diff'] ?> هيرجع
          <?php else: ?><b style="color:#a23"><?= (int)$p['diff'] ?> هيتمسح</b><?php endif; ?>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  <form method="post" style="margin-top:14px">
    <input type="hidden" name="csrf" value="<?= csrf() ?>">
    <input type="hidden" name="action" value="exec">
    <p class="small">قبل التنفيذ هناخد نسخة أوتوماتيك من الوضع الحالي، وتقدر ترجعها من نفس الصفحة لو حصل غلط.</p>
    <p class="small">اكتب كلمة <b>رجوع</b> في الخانة دي وبعدين اضغط الزر:</p>
    <div class="form-grid">
      <label>كلمة التأكيد
        <input type="text" name="word" placeholder="رجوع" autocomplete="off" required>
      </label>
    </div>
    <button class="btn danger" style="margin-top:10px" onclick="return confirm('متأكد؟ البيانات الحالية هتتبدل بالنسخة دي.')">رجوع للنسخة دي</button>
    <a class="btn sm" href="restore.php" style="margin-inline-start:8px">إلغاء</a>
  </form>
</div>
<?php endif; ?>

<div class="panel">
  <h2>رجوع من ملف على جهازك</h2>
  <p class="muted small">ارفع ملف نسخة احتياطية (JSON) وشوف المعاينة قبل أي تنفيذ. مفيش حاجة بتتغير قبل ما توافق.</p>
  <form method="post" enctype="multipart/form-data">
    <input type="hidden" name="csrf" value="<?= csrf() ?>">
    <input type="hidden" name="action" value="preview">
    <div class="form-grid">
      <label>ملف النسخة
        <input type="file" name="file" accept=".json,application/json" required>
      </label>
    </div>
    <button class="btn primary" style="margin-top:10px">معاينة</button>
  </form>
</div>

<div class="panel">
  <h2>رجوع من نسخة على السيرفر</h2>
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
          <td data-label="رجوع">
            <form method="post" class="inline">
              <input type="hidden" name="csrf" value="<?= csrf() ?>">
              <input type="hidden" name="action" value="preview">
              <input type="hidden" name="file" value="<?= esc($b['name']) ?>">
              <button class="btn sm">معاينة</button>
            </form>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  <?php endif; ?>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
