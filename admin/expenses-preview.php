<?php
$active = 'expenses'; $title = 'المصروفات';
require __DIR__ . '/includes/auth.php';
$a = require_admin();
$errors = [];
$self = basename((string)($_SERVER['SCRIPT_NAME'] ?? 'expenses.php'));

try {
  db()->exec("CREATE TABLE IF NOT EXISTS shop_expenses (
    id INT AUTO_INCREMENT PRIMARY KEY,
    title VARCHAR(150) NOT NULL,
    amount DECIMAL(10,2) NOT NULL DEFAULT 0,
    spent_on DATE NOT NULL,
    note VARCHAR(300) NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX (spent_on)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
} catch (Throwable $e) {}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  csrf_check();
  $action = (string)($_POST['action'] ?? '');
  if ($action === 'add' || $action === 'save') {
    $id = (int)($_POST['id'] ?? 0);
    $title = trim((string)($_POST['title'] ?? ''));
    $amount = (float)($_POST['amount'] ?? 0);
    $day = trim((string)($_POST['spent_on'] ?? ''));
    $note = trim((string)($_POST['note'] ?? ''));
    if (mb_strlen($title) < 2) $errors[] = 'اكتب اسم المصروف.';
    if ($amount <= 0) $errors[] = 'اكتب مبلغ المصروف.';
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $day)) $day = date('Y-m-d');
    if (!$errors) {
      if ($action === 'add') {
        db()->prepare('INSERT INTO shop_expenses (title,amount,spent_on,note) VALUES (?,?,?,?)')
          ->execute([$title, $amount, $day, ($note !== '' ? $note : null)]);
      } else {
        db()->prepare('UPDATE shop_expenses SET title=?, amount=?, spent_on=?, note=? WHERE id=?')
          ->execute([$title, $amount, $day, ($note !== '' ? $note : null), $id]);
      }
      header('Location: ' . $self . '?saved=1'); exit;
    }
  }
  if ($action === 'del') {
    db()->prepare('DELETE FROM shop_expenses WHERE id=?')->execute([(int)($_POST['id'] ?? 0)]);
    header('Location: ' . $self . '?deleted=1'); exit;
  }
}

$edit = null;
$editId = (int)($_GET['edit'] ?? 0);
if ($editId) {
  $st = db()->prepare('SELECT * FROM shop_expenses WHERE id=?'); $st->execute([$editId]); $edit = $st->fetch() ?: null;
}

require __DIR__ . '/includes/header.php';
$one = function (string $sql) {
  $st = db()->query($sql); return $st->fetch() ?: [];
};
$all = $one('SELECT COUNT(*) n, COALESCE(SUM(amount),0) s FROM shop_expenses');
$mon = $one('SELECT COALESCE(SUM(amount),0) s FROM shop_expenses WHERE YEAR(spent_on)=YEAR(CURDATE()) AND MONTH(spent_on)=MONTH(CURDATE())');
$salesAll = $one("SELECT COALESCE(SUM(sell_price*qty),0) s FROM sales WHERE channel='shop'");
$rows = db()->query('SELECT * FROM shop_expenses ORDER BY spent_on DESC, id DESC LIMIT 300')->fetchAll();
?>
<?php if (!empty($_GET['saved'])): ?><div class="alert" style="background:#eef8ee;border-color:#cfe8cf;color:#1d6b1d">تم الحفظ.</div><?php endif; ?>
<?php if (!empty($_GET['deleted'])): ?><div class="alert" style="background:#eef8ee;border-color:#cfe8cf;color:#1d6b1d">تم الحذف.</div><?php endif; ?>
<?php foreach ($errors as $er): ?><div class="alert"><?= esc($er) ?></div><?php endforeach; ?>

<p class="muted small">مصاريف المحل: إيجار، كهربا، بضاعة، صيانة، أي حاجة بتدفعها. المصاريف دي بتتخصم من إجمالي المحل عشان يطلع صافي المحل.</p>

<div class="stats">
  <div class="stat"><b><?= money($all['s']) ?></b><span>إجمالي المصروفات</span></div>
  <div class="stat"><b><?= money($mon['s']) ?></b><span>مصروفات الشهر ده</span></div>
  <div class="stat"><b><?= money($salesAll['s']) ?></b><span>إجمالي مبيعات المحل</span></div>
  <div class="stat"><b><?= money((float)$salesAll['s'] - (float)$all['s']) ?></b><span>صافي المحل</span></div>
  <div class="stat"><b><?= (int)$all['n'] ?></b><span>عدد المصروفات</span></div>
</div>

<div class="panel">
  <h2><?= $edit ? 'تعديل مصروف' : 'إضافة مصروف' ?></h2>
  <form method="post" class="form-grid">
    <input type="hidden" name="csrf" value="<?= csrf() ?>">
    <input type="hidden" name="action" value="<?= $edit ? 'save' : 'add' ?>">
    <?php if ($edit): ?><input type="hidden" name="id" value="<?= (int)$edit['id'] ?>"><?php endif; ?>
    <label>المصروف<input name="title" value="<?= esc($edit['title'] ?? '') ?>" required placeholder="مثال: إيجار المحل"></label>
    <label>المبلغ (ج.م)<input type="number" step="0.01" min="0" name="amount" value="<?= esc($edit['amount'] ?? '') ?>" required placeholder="0"></label>
    <label>التاريخ<input type="date" name="spent_on" value="<?= esc($edit['spent_on'] ?? date('Y-m-d')) ?>"></label>
    <label>ملاحظة (اختياري)<input name="note" value="<?= esc($edit['note'] ?? '') ?>"></label>
    <div style="display:flex;align-items:end;gap:8px">
      <button class="btn primary"><?= $edit ? 'حفظ التعديل' : 'إضافة المصروف' ?></button>
      <?php if ($edit): ?><a class="btn" href="<?= esc($self) ?>">إلغاء</a><?php endif; ?>
    </div>
  </form>
</div>

<div class="panel">
  <h2>المصروفات (<?= count($rows) ?>)</h2>
  <?php if (!$rows): ?>
    <p class="muted">لسه مفيش مصروفات متسجلة.</p>
  <?php else: ?>
  <table class="table cards">
    <thead><tr><th>التاريخ</th><th>المصروف</th><th>المبلغ</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($rows as $r): ?>
      <tr>
        <td data-label="التاريخ" class="muted small"><?= esc(date('d/m/Y', strtotime($r['spent_on']))) ?></td>
        <td data-label="المصروف"><?= esc($r['title']) ?><?= $r['note'] ? '<div class="muted small">' . esc($r['note']) . '</div>' : '' ?></td>
        <td data-label="المبلغ"><b><?= money($r['amount']) ?></b></td>
        <td style="white-space:nowrap">
          <a class="btn sm" href="<?= esc($self . '?edit=' . (int)$r['id']) ?>">تعديل</a>
          <form method="post" style="display:inline" onsubmit="return confirm('تحذف المصروف ده؟')">
            <input type="hidden" name="csrf" value="<?= csrf() ?>">
            <input type="hidden" name="action" value="del">
            <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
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
