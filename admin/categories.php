<?php
$active = 'cats'; $title = 'الأقسام';
require __DIR__ . '/includes/auth.php';
$a = require_admin();
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  csrf_check();
  $action = $_POST['action'] ?? '';
  if ($action === 'add') {
    $name = trim($_POST['name_ar'] ?? '');
    $nameEn = trim((string)($_POST['name_en'] ?? ''));
    $slug = strtolower(trim($_POST['slug'] ?? ''));
    $slug = preg_replace('/[^a-z0-9\-]/', '', $slug);
    if (mb_strlen($name) < 2) $errors[] = 'اكتب اسم القسم.';
    if (!$slug) $errors[] = 'اكتب رابط القسم بالإنجليزي (مثال: accessories).';
    if (!$errors) {
      db()->prepare('INSERT INTO categories (slug,name_ar,name_en,sort) VALUES (?,?,?,?)')
        ->execute([$slug, $name, $nameEn, (int)($_POST['sort'] ?? 0)]);
      header('Location: categories.php'); exit;
    }
  }
  if ($action === 'rename') {
    $id = (int)$_POST['id'];
    $name = trim($_POST['name_ar'] ?? '');
    $nameEn = trim((string)($_POST['name_en'] ?? ''));
    if (mb_strlen($name) >= 2) db()->prepare('UPDATE categories SET name_ar=?, name_en=?, sort=? WHERE id=?')->execute([$name, $nameEn, (int)$_POST['sort'], $id]);
    header('Location: categories.php'); exit;
  }
  if ($action === 'toggle') {
    db()->prepare('UPDATE categories SET is_active = 1 - is_active WHERE id=?')->execute([(int)$_POST['id']]);
    header('Location: categories.php'); exit;
  }
}
require __DIR__ . '/includes/header.php';
$cats = db()->query('SELECT c.*, (SELECT COUNT(*) FROM products p WHERE p.category_id=c.id) AS n FROM categories c ORDER BY sort, id')->fetchAll();
?>
<?php foreach ($errors as $er): ?><div class="alert"><?= esc($er) ?></div><?php endforeach; ?>
<div class="panel">
  <h2>إضافة قسم</h2>
  <form method="post" class="form-grid">
    <input type="hidden" name="csrf" value="<?= csrf() ?>">
    <input type="hidden" name="action" value="add">
    <label>اسم القسم<input name="name_ar" placeholder="مثال: سماعات" required></label>
    <label>اسم القسم بالإنجليزي (اختياري)<input name="name_en" dir="ltr" placeholder="Headphones"></label>
    <label>الرابط بالإنجليزي<input name="slug" placeholder="headphones" required></label>
    <label>الترتيب<input type="number" name="sort" value="10"></label>
    <div style="display:flex;align-items:end"><button class="btn primary">إضافة</button></div>
  </form>
</div>
<div class="panel">
  <h2>الأقسام (<?= count($cats) ?>)</h2>
  <table class="table">
    <thead><tr><th>القسم</th><th>الرابط</th><th>منتجات</th><th>الحالة</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($cats as $c): ?>
      <tr>
        <td>
          <form method="post" class="inline">
            <input type="hidden" name="csrf" value="<?= csrf() ?>">
            <input type="hidden" name="action" value="rename">
            <input type="hidden" name="id" value="<?= (int)$c['id'] ?>">
            <input name="name_ar" value="<?= esc($c['name_ar']) ?>" style="width:140px">
            <input name="name_en" dir="ltr" value="<?= esc($c['name_en'] ?? '') ?>" style="width:120px" placeholder="English">
            <input type="number" name="sort" value="<?= (int)$c['sort'] ?>" style="width:70px">
            <button class="btn sm">حفظ</button>
          </form>
        </td>
        <td class="muted"><?= esc($c['slug']) ?></td>
        <td><?= (int)$c['n'] ?></td>
        <td><span class="badge <?= $c['is_active'] ? 'done' : 'canceled' ?>"><?= $c['is_active'] ? 'ظاهر' : 'مخفي' ?></span></td>
        <td>
          <form method="post"><input type="hidden" name="csrf" value="<?= csrf() ?>"><input type="hidden" name="action" value="toggle"><input type="hidden" name="id" value="<?= (int)$c['id'] ?>"><button class="btn sm"><?= $c['is_active'] ? 'إخفاء' : 'إظهار' ?></button></form>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
