<?php
$active = 'products'; $title = 'المنتجات';
require __DIR__ . '/includes/auth.php';
$a = require_admin();
$cats = db()->query('SELECT * FROM categories ORDER BY sort, id')->fetchAll();
$errors = [];
$editId = (int)($_GET['edit'] ?? 0);
$editing = null;
if ($editId) { $st = db()->prepare('SELECT * FROM products WHERE id=?'); $st->execute([$editId]); $editing = $st->fetch(); }

function save_upload(array $f, array &$errors): ?string {
  if (($f['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) return null;
  if ($f['error'] !== UPLOAD_ERR_OK) { $errors[] = 'فشل رفع الصورة.'; return null; }
  if ($f['size'] > 4 * 1024 * 1024) { $errors[] = 'حجم الصورة أكبر من 4 ميجا.'; return null; }
  $ext = strtolower(pathinfo($f['name'], PATHINFO_EXTENSION));
  if (!in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true)) { $errors[] = 'الصورة لازم تكون jpg أو png أو webp.'; return null; }
  $name = bin2hex(random_bytes(12)) . '.' . $ext;
  $dir = __DIR__ . '/../uploads';
  if (!is_dir($dir)) @mkdir($dir, 0755, true);
  if (!@move_uploaded_file($f['tmp_name'], $dir . '/' . $name)) { $errors[] = 'فشل حفظ الصورة.'; return null; }
  return $name;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  csrf_check();
  $action = $_POST['action'] ?? '';
  if ($action === 'save') {
    $id = (int)($_POST['id'] ?? 0);
    $name = trim($_POST['name_ar'] ?? '');
    $catId = (int)($_POST['category_id'] ?? 0);
    $price = (float)($_POST['price'] ?? 0);
    $desc = trim($_POST['desc_ar'] ?? '');
    $activeVal = isset($_POST['is_active']) ? 1 : 0;
    if (mb_strlen($name) < 2) $errors[] = 'اكتب اسم المنتج.';
    if (!one_cat($catId, $cats)) $errors[] = 'اختار القسم.';
    if ($price <= 0) $errors[] = 'السعر لازم يكون أكبر من صفر.';
    $img = save_upload($_FILES['image'] ?? [], $errors);
    if (!$errors) {
      if ($id) {
        $cur = db()->prepare('SELECT image FROM products WHERE id=?'); $cur->execute([$id]); $old = $cur->fetch();
        $sql = 'UPDATE products SET category_id=?,name_ar=?,desc_ar=?,price=?,is_active=?' . ($img ? ',image=?' : '') . ' WHERE id=?';
        $args = [$catId, $name, $desc, $price, $activeVal];
        if ($img) $args[] = $img;
        $args[] = $id;
        db()->prepare($sql)->execute($args);
      } else {
        db()->prepare('INSERT INTO products (category_id,name_ar,desc_ar,price,image,is_active) VALUES (?,?,?,?,?,?)')
          ->execute([$catId, $name, $desc, $price, $img, $activeVal]);
      }
      header('Location: products.php?saved=1'); exit;
    }
    $editing = ['id' => $id, 'name_ar' => $name, 'category_id' => $catId, 'price' => $price, 'desc_ar' => $desc, 'is_active' => $activeVal, 'image' => $editing['image'] ?? null];
  }
  if ($action === 'toggle') {
    db()->prepare('UPDATE products SET is_active = 1 - is_active WHERE id=?')->execute([(int)$_POST['id']]);
    header('Location: products.php'); exit;
  }
  if ($action === 'delete') {
    db()->prepare('DELETE FROM products WHERE id=?')->execute([(int)$_POST['id']]);
    header('Location: products.php?deleted=1'); exit;
  }
}
function one_cat(int $id, array $cats): bool { foreach ($cats as $c) if ((int)$c['id'] === $id) return true; return false; }

require __DIR__ . '/includes/header.php';
$list = db()->query('SELECT p.*, c.name_ar AS cat_name FROM products p JOIN categories c ON c.id=p.category_id ORDER BY p.id DESC')->fetchAll();
$e = $editing ?: ['id' => 0, 'name_ar' => '', 'category_id' => $cats[0]['id'] ?? 0, 'price' => '', 'desc_ar' => '', 'is_active' => 1, 'image' => null];
?>
<?php if (!empty($_GET['saved'])): ?><div class="alert" style="background:#ecfdf5;border-color:#a7f3d0;color:#065f46">تم الحفظ.</div><?php endif; ?>
<?php if (!empty($_GET['deleted'])): ?><div class="alert" style="background:#ecfdf5;border-color:#a7f3d0;color:#065f46">تم الحذف.</div><?php endif; ?>
<?php foreach ($errors as $er): ?><div class="alert"><?= esc($er) ?></div><?php endforeach; ?>

<div class="panel">
  <h2><?= $e['id'] ? 'تعديل منتج' : 'إضافة منتج' ?></h2>
  <form method="post" enctype="multipart/form-data" class="stack">
    <input type="hidden" name="csrf" value="<?= csrf() ?>">
    <input type="hidden" name="action" value="save">
    <input type="hidden" name="id" value="<?= (int)$e['id'] ?>">
    <div class="form-grid">
      <label>اسم المنتج<input name="name_ar" value="<?= esc($e['name_ar']) ?>" required></label>
      <label>القسم
        <select name="category_id">
          <?php foreach ($cats as $c): ?><option value="<?= (int)$c['id'] ?>" <?= (int)$e['category_id'] === (int)$c['id'] ? 'selected' : '' ?>><?= esc($c['name_ar']) ?></option><?php endforeach; ?>
        </select>
      </label>
      <label>السعر (ج.م)<input type="number" step="0.01" min="1" name="price" value="<?= esc($e['price']) ?>" required></label>
      <label>الصورة<input type="file" name="image" accept=".jpg,.jpeg,.png,.webp"></label>
    </div>
    <label>الوصف<textarea name="desc_ar" rows="3"><?= esc($e['desc_ar']) ?></textarea></label>
    <label style="display:flex;gap:8px;align-items:center"><input type="checkbox" name="is_active" style="width:auto" <?= $e['is_active'] ? 'checked' : '' ?>> ظاهر في المتجر</label>
    <?php if (!empty($e['image'])): ?><p class="muted small">الصورة الحالية: <?= esc($e['image']) ?></p><?php endif; ?>
    <div class="row-actions">
      <button class="btn primary"><?= $e['id'] ? 'حفظ التعديل' : 'إضافة المنتج' ?></button>
      <?php if ($e['id']): ?><a class="btn" href="products.php">إلغاء</a><?php endif; ?>
    </div>
  </form>
</div>

<div class="panel">
  <h2>كل المنتجات (<?= count($list) ?>)</h2>
  <?php if (!$list): ?>
    <p class="muted">لسه مفيش منتجات. أضف أول منتج من الفورم فوق.</p>
  <?php else: ?>
  <table class="table">
    <thead><tr><th>الصورة</th><th>المنتج</th><th>القسم</th><th>السعر</th><th>الحالة</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($list as $p): ?>
      <tr>
        <td style="width:64px"><img src="../<?= esc(product_image($p['image'])) ?>" alt="" style="width:52px;height:52px;object-fit:cover;border-radius:10px"></td>
        <td><?= esc($p['name_ar']) ?></td>
        <td><?= esc($p['cat_name']) ?></td>
        <td><?= money($p['price']) ?></td>
        <td><span class="badge <?= $p['is_active'] ? 'done' : 'canceled' ?>"><?= $p['is_active'] ? 'ظاهر' : 'مخفي' ?></span></td>
        <td><div class="row-actions">
          <a class="btn sm" href="products.php?edit=<?= (int)$p['id'] ?>">تعديل</a>
          <form method="post" style="display:inline"><input type="hidden" name="csrf" value="<?= csrf() ?>"><input type="hidden" name="action" value="toggle"><input type="hidden" name="id" value="<?= (int)$p['id'] ?>"><button class="btn sm"><?= $p['is_active'] ? 'إخفاء' : 'إظهار' ?></button></form>
          <form method="post" style="display:inline" onsubmit="return confirm('متأكد من حذف المنتج؟')"><input type="hidden" name="csrf" value="<?= csrf() ?>"><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int)$p['id'] ?>"><button class="btn sm danger">حذف</button></form>
        </div></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  <?php endif; ?>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
