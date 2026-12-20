<?php
$active = 'mixes'; $title = 'برفانات تركيب';
require __DIR__ . '/includes/auth.php';
$a = require_admin();
$errors = [];
$self = basename((string)($_SERVER['SCRIPT_NAME'] ?? 'mixes.php'));

try {
  db()->exec("CREATE TABLE IF NOT EXISTS perfume_mixes (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(120) NOT NULL,
    notes VARCHAR(300) NULL,
    image VARCHAR(150) NULL,
    p16 DECIMAL(10,2) NULL, p30 DECIMAL(10,2) NULL, p50 DECIMAL(10,2) NULL, p70 DECIMAL(10,2) NULL, p100 DECIMAL(10,2) NULL,
    t5 DECIMAL(10,2) NULL, t10 DECIMAL(10,2) NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    sort INT NOT NULL DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
} catch (Throwable $e) {}

$SIZES = ['p16' => '16 مل', 'p30' => '30 مل', 'p50' => '50 مل', 'p70' => '70 مل', 'p100' => '100 مل'];
$TESTERS = ['t5' => 'تيستر 5 مل', 't10' => 'تيستر 10 مل'];

function mix_upload(array $f, array &$errors): ?string {
  if (($f['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) return null;
  if ($f['error'] !== UPLOAD_ERR_OK) { $errors[] = 'فشل رفع الصورة.'; return null; }
  if ($f['size'] > 4 * 1024 * 1024) { $errors[] = 'حجم الصورة أكبر من 4 ميجا.'; return null; }
  $ext = strtolower(pathinfo($f['name'], PATHINFO_EXTENSION));
  if (!in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true)) { $errors[] = 'الصورة لازم تكون jpg أو png أو webp.'; return null; }
  $name = 'mx' . bin2hex(random_bytes(12)) . '.' . $ext;
  $dir = __DIR__ . '/../uploads';
  if (!is_dir($dir)) @mkdir($dir, 0755, true);
  if (!@move_uploaded_file($f['tmp_name'], $dir . '/' . $name)) { $errors[] = 'فشل حفظ الصورة.'; return null; }
  return $name;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  csrf_check();
  $action = (string)($_POST['action'] ?? '');
  if ($action === 'save') {
    $id = (int)($_POST['id'] ?? 0);
    $name = trim((string)($_POST['name'] ?? ''));
    $notes = trim((string)($_POST['notes'] ?? ''));
    $sort = (int)($_POST['sort'] ?? 0);
    $active = !empty($_POST['is_active']) ? 1 : 0;
    $prices = [];
    foreach (array_merge(array_keys($SIZES), array_keys($TESTERS)) as $k) {
      $raw = trim((string)($_POST[$k] ?? ''));
      $prices[$k] = ($raw !== '' && (float)$raw > 0) ? (float)$raw : null;
    }
    if (mb_strlen($name) < 2) $errors[] = 'اكتب اسم الخلطة.';
    if (!array_filter($prices, function ($v) { return $v !== null; })) $errors[] = 'حط سعر واحد على الأقل (حجم أو تيستر).';
    $img = mix_upload($_FILES['image'] ?? [], $errors);
    if (!$errors) {
      $cols = 'name, notes, sort, is_active, ' . implode(', ', array_keys($prices));
      $vals = [$name, ($notes !== '' ? $notes : null), $sort, $active];
      foreach ($prices as $v) $vals[] = $v;
      if ($img !== null) { $cols .= ', image'; $vals[] = $img; }
      if ($id) {
        $set = 'name=?, notes=?, sort=?, is_active=?';
        foreach (array_keys($prices) as $k) $set .= ', ' . $k . '=?';
        if ($img !== null) $set .= ', image=?';
        $sql = 'UPDATE perfume_mixes SET ' . $set . ' WHERE id=?';
        $vals[] = $id;
        db()->prepare($sql)->execute($vals);
        if ($img !== null) {
          $old = db()->prepare('SELECT image FROM perfume_mixes WHERE id=?'); $old->execute([$id]);
          $o = (string)($old->fetch()['image'] ?? '');
          if ($o !== '' && $o !== $img && is_file(__DIR__ . '/../uploads/' . $o)) @unlink(__DIR__ . '/../uploads/' . $o);
        }
      } else {
        $ph = implode(',', array_fill(0, count($vals), '?'));
        db()->prepare('INSERT INTO perfume_mixes (' . $cols . ') VALUES (' . $ph . ')')->execute($vals);
      }
      header('Location: ' . $self . '?saved=1'); exit;
    }
  }
  if ($action === 'del') {
    $id = (int)($_POST['id'] ?? 0);
    $st = db()->prepare('SELECT image FROM perfume_mixes WHERE id=?'); $st->execute([$id]);
    $o = (string)($st->fetch()['image'] ?? '');
    db()->prepare('DELETE FROM perfume_mixes WHERE id=?')->execute([$id]);
    if ($o !== '' && is_file(__DIR__ . '/../uploads/' . $o)) @unlink(__DIR__ . '/../uploads/' . $o);
    header('Location: ' . $self . '?deleted=1'); exit;
  }
  if ($action === 'toggle') {
    db()->prepare('UPDATE perfume_mixes SET is_active = 1 - is_active WHERE id=?')->execute([(int)($_POST['id'] ?? 0)]);
    header('Location: ' . $self); exit;
  }
}

$edit = null;
$editId = (int)($_GET['edit'] ?? 0);
if ($editId) {
  $st = db()->prepare('SELECT * FROM perfume_mixes WHERE id=?'); $st->execute([$editId]); $edit = $st->fetch() ?: null;
}

require __DIR__ . '/includes/header.php';
$mixes = db()->query('SELECT * FROM perfume_mixes ORDER BY sort, id')->fetchAll();
$money = function ($v) { return $v === null ? '' : money($v); };
?>
<?php if (!empty($_GET['saved'])): ?><div class="alert" style="background:#eef8ee;border-color:#cfe8cf;color:#1d6b1d">تم الحفظ.</div><?php endif; ?>
<?php if (!empty($_GET['deleted'])): ?><div class="alert" style="background:#eef8ee;border-color:#cfe8cf;color:#1d6b1d">تم الحذف.</div><?php endif; ?>
<?php foreach ($errors as $er): ?><div class="alert"><?= esc($er) ?></div><?php endforeach; ?>

<p class="muted small">
  كل خلطة ليها سعرها لوحدها: سعر لكل حجم (16 / 30 / 50 / 70 / 100 مل)، وسعر للتيستر 5 و10 مل لو عايز. سيبت خانة فاضية معناها الحجم ده مش متاح للخلطة دي.
  الخلطات دي هي اللي بتظهر للزبون في تاب «برفانات تركيب» على المتجر.
</p>

<div class="panel">
  <h2><?= $edit ? 'تعديل خلطة' : 'إضافة خلطة' ?></h2>
  <form method="post" enctype="multipart/form-data" class="form-grid">
    <input type="hidden" name="csrf" value="<?= csrf() ?>">
    <input type="hidden" name="action" value="save">
    <?php if ($edit): ?><input type="hidden" name="id" value="<?= (int)$edit['id'] ?>"><?php endif; ?>
    <label>اسم الخلطة<input name="name" value="<?= esc($edit['name'] ?? '') ?>" required placeholder="مثال: عود ملكي"></label>
    <label>وصف قصير (اختياري)<input name="notes" value="<?= esc($edit['notes'] ?? '') ?>" placeholder="مثال: عود تقيل مع مسك وقطرة فانيليا"></label>
    <label>صورة (اختياري)<input type="file" name="image" accept="image/*"></label>
    <label>الترتيب<input type="number" name="sort" value="<?= (int)($edit['sort'] ?? 0) ?>"></label>
    <?php foreach ($SIZES as $k => $lbl): ?>
      <label>سعر <?= esc($lbl) ?> (ج.م)<input type="number" step="0.01" min="0" name="<?= esc($k) ?>" value="<?= $edit && $edit[$k] !== null ? esc($edit[$k]) : '' ?>" placeholder="فاضي = مش متاح"></label>
    <?php endforeach; ?>
    <?php foreach ($TESTERS as $k => $lbl): ?>
      <label><?= esc($lbl) ?> (ج.م)<input type="number" step="0.01" min="0" name="<?= esc($k) ?>" value="<?= $edit && $edit[$k] !== null ? esc($edit[$k]) : '' ?>" placeholder="فاضي = مفيش تيستر"></label>
    <?php endforeach; ?>
    <label style="display:flex;align-items:center;gap:8px">
      <input type="checkbox" name="is_active" value="1" <?= (!$edit || (int)$edit['is_active']) ? 'checked' : '' ?> style="width:auto"> ظاهرة في المتجر
    </label>
    <div style="display:flex;align-items:end;gap:8px">
      <button class="btn primary"><?= $edit ? 'حفظ التعديل' : 'إضافة الخلطة' ?></button>
      <?php if ($edit): ?><a class="btn" href="<?= esc($self) ?>">إلغاء</a><?php endif; ?>
    </div>
  </form>
  <?php if ($edit && !empty($edit['image'])): ?>
    <p style="margin:12px 0 0"><img src="../uploads/<?= esc(basename((string)$edit['image'])) ?>" alt="" style="width:110px;height:110px;object-fit:cover;border-radius:12px"></p>
  <?php endif; ?>
</div>

<div class="panel">
  <h2>الخلطات (<?= count($mixes) ?>)</h2>
  <?php if (!$mixes): ?>
    <p class="muted">لسه مفيش خلطات. أضف أول خلطة من الفورم فوق وهتظهر على المتجر في تاب «برفانات تركيب».</p>
  <?php else: ?>
  <table class="table cards">
    <thead><tr><th>الخلطة</th><th>الأسعار</th><th>الحالة</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($mixes as $m): ?>
      <tr>
        <td data-label="الخلطة">
          <div style="display:flex;align-items:center;gap:10px">
            <?php if (!empty($m['image'])): ?><img src="../uploads/<?= esc(basename((string)$m['image'])) ?>" alt="" style="width:52px;height:52px;object-fit:cover;border-radius:10px"><?php endif; ?>
            <div><b><?= esc($m['name']) ?></b><?php if (!empty($m['notes'])): ?><div class="muted small"><?= esc($m['notes']) ?></div><?php endif; ?></div>
          </div>
        </td>
        <td data-label="الأسعار" class="small">
          <?php $bits = []; foreach (array_merge($SIZES, $TESTERS) as $k => $lbl) { if ($m[$k] !== null) $bits[] = esc($lbl) . ': ' . money($m[$k]); } ?>
          <?= $bits ? implode(' · ', $bits) : '<span class="muted">مفيش أسعار</span>' ?>
        </td>
        <td data-label="الحالة"><span class="badge <?= (int)$m['is_active'] ? 'done' : 'canceled' ?>"><?= (int)$m['is_active'] ? 'ظاهرة' : 'مخفية' ?></span></td>
        <td style="white-space:nowrap">
          <a class="btn sm" href="<?= esc($self . '?edit=' . (int)$m['id']) ?>">تعديل</a>
          <form method="post" style="display:inline">
            <input type="hidden" name="csrf" value="<?= csrf() ?>"><input type="hidden" name="action" value="toggle"><input type="hidden" name="id" value="<?= (int)$m['id'] ?>">
            <button class="btn sm"><?= (int)$m['is_active'] ? 'إخفاء' : 'إظهار' ?></button>
          </form>
          <form method="post" style="display:inline" onsubmit="return confirm('تحذف الخلطة دي؟')">
            <input type="hidden" name="csrf" value="<?= csrf() ?>"><input type="hidden" name="action" value="del"><input type="hidden" name="id" value="<?= (int)$m['id'] ?>">
            <button class="btn sm">حذف</button>
          </form>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  <?php endif; ?>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
