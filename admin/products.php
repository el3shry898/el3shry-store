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
    $sku = trim($_POST['sku'] ?? '');
    $catId = (int)($_POST['category_id'] ?? 0);
    $price = (float)($_POST['price'] ?? 0);
    $oldPrice = trim((string)($_POST['old_price'] ?? ''));
    $oldPrice = $oldPrice === '' ? null : (float)$oldPrice;
    if ($oldPrice !== null && $oldPrice <= 0) $oldPrice = null;
    $offerPrice = trim((string)($_POST['offer_price'] ?? ''));
    $offerPrice = $offerPrice === '' ? null : (float)$offerPrice;
    if ($offerPrice !== null && $offerPrice <= 0) $offerPrice = null;
    $desc = trim($_POST['desc_ar'] ?? '');
    $nameEn = trim((string)($_POST['name_en'] ?? ''));
    $descEn = trim((string)($_POST['desc_en'] ?? ''));
    $activeVal = isset($_POST['is_active']) ? 1 : 0;
    $offerVal = isset($_POST['is_offer']) ? 1 : 0;
    $stockVal = isset($_POST['stock']) && $_POST['stock'] !== '' ? max(0, (int)$_POST['stock']) : 1;
    if (mb_strlen($name) < 2) $errors[] = 'اكتب اسم المنتج.';
    if (!one_cat($catId, $cats)) $errors[] = 'اختار القسم.';
    if ($price <= 0) $errors[] = 'السعر لازم يكون أكبر من صفر.';
    $img = save_upload($_FILES['image'] ?? [], $errors);
    if (!$errors) {
      if ($id) {
        $sql = 'UPDATE products SET category_id=?,name_ar=?,name_en=?,sku=?,desc_ar=?,desc_en=?,price=?,offer_price=?,old_price=?,is_active=?,is_offer=?,stock=?' . ($img ? ',image=?' : '') . ' WHERE id=?';
        $args = [$catId, $name, $nameEn, $sku, $desc, $descEn, $price, $offerPrice, $oldPrice, $activeVal, $offerVal, $stockVal];
        if ($img) $args[] = $img;
        $args[] = $id;
        db()->prepare($sql)->execute($args);
      } else {
        db()->prepare('INSERT INTO products (category_id,name_ar,name_en,sku,desc_ar,desc_en,price,offer_price,old_price,image,is_active,is_offer,stock) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)')
          ->execute([$catId, $name, $nameEn, $sku, $desc, $descEn, $price, $offerPrice, $oldPrice, $img, $activeVal, $offerVal, $stockVal]);
        $id = (int)db()->lastInsertId();
      }
      // أقسام إضافية (اختياري): المنتج يظهر في أكتر من قسم
      $extras = array_map('intval', (array)($_POST['extra_cats'] ?? []));
      $extras = array_values(array_unique(array_filter($extras, function ($c) use ($catId, $cats) {
        return $c > 0 && $c !== (int)$catId && one_cat((int)$c, $cats);
      })));
      db()->prepare('DELETE FROM product_categories WHERE product_id=?')->execute([$id]);
      $insE = db()->prepare('INSERT IGNORE INTO product_categories (product_id,category_id) VALUES (?,?)');
      foreach ($extras as $ec) { $insE->execute([$id, $ec]); }
      // صور إضافية للمعرض
      $extra = $_FILES['images'] ?? null;
      if ($extra && isset($extra['name']) && is_array($extra['name'])) {
        $stMax = db()->prepare('SELECT COALESCE(MAX(sort),0) s FROM product_images WHERE product_id=?'); $stMax->execute([$id]);
        $sort = (int)$stMax->fetch()['s'];
        $cnt = count($extra['name']);
        for ($i = 0; $i < $cnt; $i++) {
          if (($extra['error'][$i] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) continue;
          $one = ['name' => $extra['name'][$i], 'type' => $extra['type'][$i], 'tmp_name' => $extra['tmp_name'][$i], 'error' => $extra['error'][$i], 'size' => $extra['size'][$i]];
          $saved = save_upload($one, $errors);
          if ($saved) { $sort++; db()->prepare('INSERT INTO product_images (product_id,image,sort) VALUES (?,?,?)')->execute([$id, $saved, $sort]); }
        }
      }
      header('Location: products.php?saved=1'); exit;
    }
    $editing = ['id' => $id, 'name_ar' => $name, 'name_en' => $nameEn, 'sku' => $sku, 'category_id' => $catId, 'price' => $price, 'offer_price' => $offerPrice, 'old_price' => $oldPrice, 'desc_ar' => $desc, 'desc_en' => $descEn, 'is_active' => $activeVal, 'is_offer' => $offerVal, 'image' => $editing['image'] ?? null];
  }
  if ($action === 'toggle') {
    db()->prepare('UPDATE products SET is_active = 1 - is_active WHERE id=?')->execute([(int)$_POST['id']]);
    header('Location: products.php'); exit;
  }
  if ($action === 'imgdel') {
    db()->prepare('DELETE FROM product_images WHERE id=?')->execute([(int)($_POST['imgid'] ?? 0)]);
    header('Location: products.php?edit=' . (int)($_POST['pid'] ?? 0)); exit;
  }
  if ($action === 'delete') {
    db()->prepare('DELETE FROM products WHERE id=?')->execute([(int)$_POST['id']]);
    header('Location: products.php?deleted=1'); exit;
  }
}
function one_cat(int $id, array $cats): bool { foreach ($cats as $c) if ((int)$c['id'] === $id) return true; return false; }

require __DIR__ . '/includes/header.php';
$list = db()->query('SELECT p.*, c.name_ar AS cat_name FROM products p JOIN categories c ON c.id=p.category_id ORDER BY p.id DESC')->fetchAll();
if ($editing) { $editing['extra_cats'] = extra_cat_ids((int)$editing['id']); }
$e = $editing ?: ['id' => 0, 'name_ar' => '', 'name_en' => '', 'desc_en' => '', 'sku' => '', 'offer_price' => null, 'old_price' => null, 'is_offer' => 0, 'category_id' => $cats[0]['id'] ?? 0, 'price' => '', 'desc_ar' => '', 'is_active' => 1, 'image' => null];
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
      <label>اسم المنتج بالإنجليزي (اختياري)<input name="name_en" dir="ltr" value="<?= esc($e['name_en'] ?? '') ?>"><span class="muted small">لو سايبه فاضي، صفحة الإنجليزي بتستخدم الاسم العربي.</span></label>
      <label>كود المنتج<input name="sku" value="<?= esc($e['sku'] ?? '') ?>" placeholder="مثال: 7297"></label>
      <label>القسم
        <select name="category_id">
          <?php foreach ($cats as $c): ?><option value="<?= (int)$c['id'] ?>" <?= (int)$e['category_id'] === (int)$c['id'] ? 'selected' : '' ?>><?= esc($c['name_ar']) ?></option><?php endforeach; ?>
        </select>
      </label>
      <label>أقسام إضافية (اختياري — المنتج يظهر فيها كمان)
        <span style="display:flex;flex-wrap:wrap;gap:6px 14px;margin-top:4px">
        <?php foreach ($cats as $c): if ((int)$c['id'] === (int)$e['category_id']) continue; ?>
          <span style="display:inline-flex;gap:6px;align-items:center"><input type="checkbox" name="extra_cats[]" style="width:auto" value="<?= (int)$c['id'] ?>" <?= in_array((int)$c['id'], array_map('intval', $e['extra_cats'] ?? []), true) ? 'checked' : '' ?>> <?= esc($c['name_ar']) ?></span>
        <?php endforeach; ?>
        </span>
        <span class="muted small">القسم الأساسي فوق، وأي قسم تختاره هنا يظهر فيه المنتج كمان من غير ما يتكرر في "كل المنتجات".</span>
      </label>
      <label>الكمية المتاحة<input type="number" step="1" min="0" name="stock" value="<?= (int)($e['stock'] ?? 1) ?>"><span class="muted small">0 يعني "خلص" والمنتج مينفعش يتطلب.</span></label>
      <label>السعر (ج.م)<input type="number" step="0.01" min="1" name="price" value="<?= esc($e['price']) ?>" required></label>
      <label>سعر العرض (اختياري — بيظهر في صفحة العروض)<input type="number" step="0.01" min="0" name="offer_price" value="<?= !empty($e['offer_price']) ? esc($e['offer_price']) : '' ?>"></label>
      <label>السعر المشطوب (اختياري — الرقم اللي بيتشطب على صفحة العروض)<input type="number" step="0.01" min="0" name="old_price" value="<?= !empty($e['old_price']) ? esc($e['old_price']) : '' ?>"></label>
      <label>الصورة الرئيسية<input type="file" name="image" accept=".jpg,.jpeg,.png,.webp"></label>
      <label>صور إضافية (تقدر تختار أكتر من صورة مرة واحدة)<input type="file" name="images[]" accept=".jpg,.jpeg,.png,.webp" multiple></label>
    </div>
    <label>الوصف<textarea name="desc_ar" rows="3"><?= esc($e['desc_ar']) ?></textarea></label>
    <label>الوصف بالإنجليزي (اختياري)<textarea name="desc_en" rows="3" dir="ltr"><?= esc($e['desc_en'] ?? '') ?></textarea></label>
    <label style="display:flex;gap:8px;align-items:center"><input type="checkbox" name="is_active" style="width:auto" <?= $e['is_active'] ? 'checked' : '' ?>> ظاهر في المتجر</label>
    <label style="display:flex;gap:8px;align-items:center"><input type="checkbox" name="is_offer" style="width:auto" <?= !empty($e['is_offer']) ? 'checked' : '' ?>> عليه عرض (بيتضاف لقسم العروض والشحن يبقى مجاني لو الطلب كله عروض)</label>
    <?php if (!empty($e['image'])): ?><p class="muted small">الصورة الحالية: <?= esc($e['image']) ?></p><?php endif; ?>
    <div class="row-actions">
      <button class="btn primary"><?= $e['id'] ? 'حفظ التعديل' : 'إضافة المنتج' ?></button>
      <?php if ($e['id']): ?><a class="btn" href="products.php">إلغاء</a><?php endif; ?>
    </div>
  </form>
</div>
<?php if (!empty($e['id'])):
  $gq = db()->prepare('SELECT * FROM product_images WHERE product_id=? ORDER BY sort, id'); $gq->execute([(int)$e['id']]); $gimgs = $gq->fetchAll(); ?>
<div class="panel">
  <h2>صور المعرض</h2>
  <?php if (!$gimgs): ?><p class="muted">مفيش صور معرض للمنتج ده.</p><?php else: ?>
  <div class="row-actions">
    <?php foreach ($gimgs as $im): ?>
      <span style="display:inline-flex;align-items:center;gap:6px">
        <img src="../<?= esc(product_image($im['image'])) ?>" alt="" style="width:64px;height:64px;object-fit:cover;border-radius:10px">
        <form method="post" style="display:inline"><input type="hidden" name="csrf" value="<?= csrf() ?>"><input type="hidden" name="action" value="imgdel"><input type="hidden" name="imgid" value="<?= (int)$im['id'] ?>"><input type="hidden" name="pid" value="<?= (int)$e['id'] ?>"><button class="btn sm danger">حذف</button></form>
      </span>
    <?php endforeach; ?>
  </div>
  <?php endif; ?>
</div>
<?php endif; ?>

<div class="panel">
  <h2>كل المنتجات (<?= count($list) ?>)</h2>
  <?php if (!$list): ?>
    <p class="muted">لسه مفيش منتجات. أضف أول منتج من الفورم فوق.</p>
  <?php else: ?>
  <table class="table">
    <thead><tr><th>الصورة</th><th>المنتج</th><th>القسم</th><th>السعر</th><th>الكمية</th><th>الحالة</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($list as $p): ?>
      <tr>
        <td style="width:64px"><img src="../<?= esc(product_image($p['image'])) ?>" alt="" style="width:52px;height:52px;object-fit:cover;border-radius:10px"></td>
        <td><?= esc($p['name_ar']) ?><?php if (!empty($p['name_en'])): ?><br><span class="muted small" dir="ltr"><?= esc($p['name_en']) ?></span><?php endif; ?><?php if (!empty($p['sku'])): ?><br><span class="muted small">كود: <?= esc($p['sku']) ?></span><?php endif; ?></td>
        <td><?= esc($p['cat_name']) ?><?php foreach (product_extra_cats((int)$p['id']) as $xc): ?><br><span class="badge" style="font-size:11px">+ <?= esc($xc['name_ar']) ?></span><?php endforeach; ?></td>
        <td><?= money($p['price']) ?></td>
        <td><?php $sk = (int)($p['stock'] ?? 1); ?><?php if ($sk > 0): ?><b><?= $sk ?></b><?php else: ?><span class="badge" style="background:#f4f4f4;color:#6b6b6b">خلص</span><?php endif; ?></td>
        <td><span class="badge <?= $p['is_active'] ? 'done' : 'canceled' ?>"><?= $p['is_active'] ? 'ظاهر' : 'مخفي' ?></span><?php if (!empty($p['is_offer'])): ?> <span class="badge">عرض</span><?php endif; ?></td>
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
