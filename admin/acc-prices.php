<?php
$active = 'acc-prices'; $title = 'تسعير الإكسسوارات';
require __DIR__ . '/includes/auth.php';
$a = require_admin();
$errors = [];
$self = basename((string)($_SERVER['SCRIPT_NAME'] ?? 'acc-prices.php'));

try {
  db()->exec("CREATE TABLE IF NOT EXISTS acc_prices (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(150) NOT NULL,
    buy_price DECIMAL(10,2) NOT NULL DEFAULT 0,
    sell_price DECIMAL(10,2) NOT NULL DEFAULT 0,
    note VARCHAR(300) NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uniq_name (name)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
} catch (Throwable $e) {}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  csrf_check();
  $action = (string)($_POST['action'] ?? '');
  if ($action === 'add' || $action === 'save') {
    $id = (int)($_POST['id'] ?? 0);
    $name = trim((string)($_POST['name'] ?? ''));
    $buy = (float)($_POST['buy_price'] ?? 0);
    $sell = (float)($_POST['sell_price'] ?? 0);
    $note = trim((string)($_POST['note'] ?? ''));
    if (mb_strlen($name) < 2) $errors[] = 'اكتب اسم الإكسسوار.';
    if ($sell <= 0) $errors[] = 'اكتب سعر البيع.';
    if (!$errors) {
      if ($action === 'add') {
        db()->prepare('INSERT INTO acc_prices (name,buy_price,sell_price,note) VALUES (?,?,?,?)
          ON DUPLICATE KEY UPDATE buy_price=VALUES(buy_price), sell_price=VALUES(sell_price), note=VALUES(note)')
          ->execute([$name, $buy, $sell, ($note !== '' ? $note : null)]);
      } else {
        db()->prepare('UPDATE acc_prices SET name=?, buy_price=?, sell_price=?, note=? WHERE id=?')
          ->execute([$name, $buy, $sell, ($note !== '' ? $note : null), $id]);
      }
      header('Location: ' . $self . '?saved=1&m=' . urlencode((string)($_GET['m'] ?? ''))); exit;
    }
  }
  if ($action === 'del') {
    db()->prepare('DELETE FROM acc_prices WHERE id=?')->execute([(int)($_POST['id'] ?? 0)]);
    header('Location: ' . $self . '?deleted=1'); exit;
  }
}

$edit = null;
$editId = (int)($_GET['edit'] ?? 0);
if ($editId) {
  $st = db()->prepare('SELECT * FROM acc_prices WHERE id=?'); $st->execute([$editId]);
  $edit = $st->fetch() ?: null;
}
$rows = db()->query('SELECT * FROM acc_prices ORDER BY name')->fetchAll();
$cnt = count($rows);
$avgProfit = 0.0;
if ($cnt) {
  $sumP = 0.0;
  foreach ($rows as $r) { $sumP += ((float)$r['sell_price'] - (float)$r['buy_price']); }
  $avgProfit = $sumP / $cnt;
}
require __DIR__ . '/includes/header.php';
?>
<?php if (!empty($_GET['saved'])): ?><div class="alert" style="background:#eef8ee;border-color:#cfe8cf;color:#1d6b1d">تم الحفظ.</div><?php endif; ?>
<?php if (!empty($_GET['deleted'])): ?><div class="alert" style="background:#eef8ee;border-color:#cfe8cf;color:#1d6b1d">تم الحذف.</div><?php endif; ?>
<?php foreach ($errors as $er): ?><div class="alert"><?= esc($er) ?></div><?php endforeach; ?>

<?php
$month = (string)($_GET['m'] ?? date('Y-m'));
if (!preg_match('/^\d{4}-\d{2}$/', $month)) $month = date('Y-m');
$tabCurrent = 'prices';
include __DIR__ . '/includes/shop-tabs.php';
?>
<p class="muted small">تسعير الإكسسوارات لوحده: تكتب اسم الإكسسوار وسعر الشرا وسعر البيع، والسعر بيتحفظ من غير ما تسجل بيعة. لما تيجي تسجّل بيعة إكسسوار في «مبيعات المحل» وتكتب نفس الاسم، سعر الشرا والبيع بييجوا من هنا لوحدهم.</p>

<div class="stats">
  <div class="stat"><b><?= (int)$cnt ?></b><span>عدد الإكسسوارات المسعّرة</span></div>
  <div class="stat"><b><?= money($avgProfit) ?></b><span>متوسط ربح القطعة</span></div>
</div>

<div class="panel">
  <h2><?= $edit ? 'تعديل سعر' : 'إضافة إكسسوار بسعره' ?></h2>
  <p class="muted small" style="margin:-6px 0 12px">مفيش بيعة بتتسجل هنا — الأسعار بس. لو الاسم موجود قبل كده، الأسعار بتتحدّث عليه.</p>
  <form method="post" class="form-grid">
    <input type="hidden" name="csrf" value="<?= csrf() ?>">
    <input type="hidden" name="action" value="<?= $edit ? 'save' : 'add' ?>">
    <?php if ($edit): ?><input type="hidden" name="id" value="<?= (int)$edit['id'] ?>"><?php endif; ?>
    <label>اسم الإكسسوار<input name="name" value="<?= esc($edit['name'] ?? '') ?>" list="ap-names" required placeholder="مثال: جراب موبايل"><datalist id="ap-names"><?php foreach ($rows as $r): ?><option value="<?= esc($r['name']) ?>"></option><?php endforeach; ?></datalist></label>
    <label>سعر الشرا (ج.م)<input type="number" step="0.01" min="0" name="buy_price" value="<?= esc($edit['buy_price'] ?? '') ?>" placeholder="0"></label>
    <label>سعر البيع (ج.م)<input type="number" step="0.01" min="0" name="sell_price" value="<?= esc($edit['sell_price'] ?? '') ?>" required placeholder="0"></label>
    <label>ملاحظة (اختياري)<input name="note" value="<?= esc($edit['note'] ?? '') ?>"></label>
    <div style="display:flex;align-items:end;gap:8px">
      <button class="btn primary"><?= $edit ? 'حفظ التعديل' : 'حفظ السعر' ?></button>
      <?php if ($edit): ?><a class="btn" href="<?= esc($self) ?>">إلغاء</a><?php endif; ?>
    </div>
  </form>
</div>

<div class="panel">
  <h2>الإكسسوارات وأسعارها (<?= (int)$cnt ?>)</h2>
  <?php if (!$rows): ?>
    <p class="muted">لسه مفيش إكسسوارات مسعّرة. اكتب أول واحد فوق.</p>
  <?php else: ?>
  <table class="table cards">
    <thead><tr><th>الإكسسوار</th><th>شرا</th><th>بيع</th><th>الربح</th><th>ملاحظة</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($rows as $r): ?>
      <tr>
        <td data-label="الإكسسوار"><?= esc($r['name']) ?></td>
        <td data-label="شرا"><?= money($r['buy_price']) ?></td>
        <td data-label="بيع"><?= money($r['sell_price']) ?></td>
        <td data-label="الربح"><b><?= money((float)$r['sell_price'] - (float)$r['buy_price']) ?></b></td>
        <td data-label="ملاحظة"><?= $r['note'] ? esc($r['note']) : '<span class="muted">—</span>' ?></td>
        <td style="white-space:nowrap">
          <a class="btn sm" href="<?= esc($self . '?edit=' . (int)$r['id']) ?>">تعديل</a>
          <form method="post" style="display:inline" onsubmit="return confirm('تحذف السعر ده؟')">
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
