<?php
$ch = (string)($_GET['ch'] ?? 'store');
if (!in_array($ch, ['store', 'shop'], true)) $ch = 'store';
$isShop = $ch === 'shop';
$kind = $isShop ? (string)($_GET['kind'] ?? 'acc') : '';
if ($isShop && !in_array($kind, ['acc', 'fix', 'exp'], true)) $kind = 'acc';
$active = $isShop ? 'sales-shop' : 'sales-store';
$title = $isShop ? 'مبيعات المحل' : 'مبيعات المتجر';
require __DIR__ . '/includes/auth.php';
$a = require_admin();
$errors = [];
$self = basename((string)($_SERVER['SCRIPT_NAME'] ?? 'sales.php'));
$KINDS = ['acc' => 'إكسسوارات', 'fix' => 'صيانة', 'exp' => 'المصروفات'];

try {
  db()->exec("CREATE TABLE IF NOT EXISTS sales (
    id INT AUTO_INCREMENT PRIMARY KEY,
    channel VARCHAR(10) NOT NULL,
    kind VARCHAR(10) NULL,
    product_id INT NULL,
    name VARCHAR(150) NOT NULL,
    buy_price DECIMAL(10,2) NOT NULL DEFAULT 0,
    sell_price DECIMAL(10,2) NOT NULL DEFAULT 0,
    qty INT NOT NULL DEFAULT 1,
    sold_on DATE NOT NULL,
    customer VARCHAR(100) NULL,
    note VARCHAR(300) NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX (channel, sold_on)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
} catch (Throwable $e) {}
try { db()->exec("ALTER TABLE sales ADD COLUMN kind VARCHAR(10) NULL AFTER channel"); } catch (Throwable $e) {}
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

$back = $self . '?ch=' . $ch . ($isShop ? '&kind=' . $kind : '');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  csrf_check();
  $action = (string)($_POST['action'] ?? '');
  $postKind = $isShop ? (string)($_POST['kind'] ?? $kind) : null;
  if ($isShop && !in_array($postKind, ['acc', 'fix'], true)) $postKind = 'acc';
  if ($action === 'add' || $action === 'save') {
    $id = (int)($_POST['id'] ?? 0);
    $name = trim((string)($_POST['name'] ?? ''));
    $pid = (int)($_POST['product_id'] ?? 0);
    $buy = (float)($_POST['buy_price'] ?? 0);
    $sell = (float)($_POST['sell_price'] ?? 0);
    $qty = max(1, (int)($_POST['qty'] ?? 1));
    $day = trim((string)($_POST['sold_on'] ?? ''));
    $cust = trim((string)($_POST['customer'] ?? ''));
    $note = trim((string)($_POST['note'] ?? ''));
    if (mb_strlen($name) < 2) $errors[] = 'اكتب اسم المنتج.';
    if ($sell <= 0) $errors[] = 'اكتب سعر البيع.';
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $day)) $day = date('Y-m-d');
    if (!$errors) {
      if ($action === 'add') {
        db()->prepare('INSERT INTO sales (channel,kind,product_id,name,buy_price,sell_price,qty,sold_on,customer,note) VALUES (?,?,?,?,?,?,?,?,?,?)')
          ->execute([$ch, $postKind, $pid ?: null, $name, $buy, $sell, $qty, $day, ($cust !== '' ? $cust : null), ($note !== '' ? $note : null)]);
      } else {
        db()->prepare('UPDATE sales SET kind=?, product_id=?, name=?, buy_price=?, sell_price=?, qty=?, sold_on=?, customer=?, note=? WHERE id=? AND channel=?')
          ->execute([$postKind, $pid ?: null, $name, $buy, $sell, $qty, $day, ($cust !== '' ? $cust : null), ($note !== '' ? $note : null), $id, $ch]);
      }
      header('Location: ' . $back . '&saved=1'); exit;
    }
  }
  if ($action === 'del') {
    db()->prepare('DELETE FROM sales WHERE id=? AND channel=?')->execute([(int)($_POST['id'] ?? 0), $ch]);
    header('Location: ' . $back . '&deleted=1'); exit;
  }
  if ($isShop && ($action === 'exp_add' || $action === 'exp_save' || $action === 'exp_del')) {
    if ($action === 'exp_del') {
      db()->prepare('DELETE FROM shop_expenses WHERE id=?')->execute([(int)($_POST['id'] ?? 0)]);
      header('Location: ' . $back . '&expdel=1'); exit;
    }
    $eid = (int)($_POST['id'] ?? 0);
    $etitle = trim((string)($_POST['title'] ?? ''));
    $eamount = (float)($_POST['amount'] ?? 0);
    $eday = trim((string)($_POST['spent_on'] ?? ''));
    $enote = trim((string)($_POST['note'] ?? ''));
    if (mb_strlen($etitle) < 2) $errors[] = 'اكتب اسم المصروف.';
    if ($eamount <= 0) $errors[] = 'اكتب مبلغ المصروف.';
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $eday)) $eday = date('Y-m-d');
    if (!$errors) {
      if ($action === 'exp_add') {
        db()->prepare('INSERT INTO shop_expenses (title,amount,spent_on,note) VALUES (?,?,?,?)')
          ->execute([$etitle, $eamount, $eday, ($enote !== '' ? $enote : null)]);
      } else {
        db()->prepare('UPDATE shop_expenses SET title=?, amount=?, spent_on=?, note=? WHERE id=?')
          ->execute([$etitle, $eamount, $eday, ($enote !== '' ? $enote : null), $eid]);
      }
      header('Location: ' . $back . '&expsaved=1'); exit;
    }
  }
}

$edit = null;
$editId = (int)($_GET['edit'] ?? 0);
if ($editId) {
  $st = db()->prepare('SELECT * FROM sales WHERE id=? AND channel=?');
  $st->execute([$editId, $ch]);
  $edit = $st->fetch() ?: null;
}

require __DIR__ . '/includes/header.php';

$one = function (string $sql, array $args = []) {
  $st = db()->prepare($sql); $st->execute($args); return $st->fetch() ?: [];
};
$sum = function (string $extraSql, array $args) use ($one) {
  return $one('SELECT COUNT(*) n, COALESCE(SUM(qty),0) q, COALESCE(SUM(sell_price*qty),0) rev, COALESCE(SUM(buy_price*qty),0) cost FROM sales WHERE ' . $extraSql, $args);
};
$MONTH = " AND YEAR(sold_on)=YEAR(CURDATE()) AND MONTH(sold_on)=MONTH(CURDATE())";

if (!$isShop) {
  $tot = $sum('channel=?', ['store']);
  $mon = $sum('channel=?' . $MONTH, ['store']);
  $best = $one('SELECT name, SUM(qty) q FROM sales WHERE channel=? GROUP BY name ORDER BY q DESC LIMIT 1', ['store']);
  $rows = db()->prepare('SELECT * FROM sales WHERE channel=? ORDER BY sold_on DESC, id DESC LIMIT 300');
  $rows->execute(['store']); $rows = $rows->fetchAll();
  $kTot = $tot;
  $prods = db()->query('SELECT p.id, p.name_ar, p.sku, p.price,
    (SELECT d.source_price FROM product_drafts d WHERE d.product_id=p.id AND d.source_price IS NOT NULL ORDER BY d.id DESC LIMIT 1) AS buy
    FROM products p ORDER BY p.id DESC')->fetchAll();
  $known = []; $knownJs = [];
  $kn = db()->prepare('SELECT name, buy_price, sell_price FROM sales WHERE channel=? ORDER BY id DESC LIMIT 400');
  $kn->execute(['store']);
  foreach ($kn->fetchAll() as $k) {
    $key = mb_strtolower(trim((string)$k['name']));
    if ($key === '' || isset($known[$key])) continue;
    $known[$key] = ['name' => (string)$k['name'], 'b' => (float)$k['buy_price'], 's' => (float)$k['sell_price']];
    $knownJs[$key] = [(float)$k['buy_price'], (float)$k['sell_price']];
  }
} else {
  $acc = $sum('channel=? AND kind=?', ['shop', 'acc']);
  $fix = $sum('channel=? AND kind=?', ['shop', 'fix']);
  $accM = $sum('channel=? AND kind=?' . $MONTH, ['shop', 'acc']);
  $fixM = $sum('channel=? AND kind=?' . $MONTH, ['shop', 'fix']);
  $shopAll = $sum('channel=?', ['shop']);
  $exp = $one('SELECT COALESCE(SUM(amount),0) s FROM shop_expenses');
  $expM = $one('SELECT COALESCE(SUM(amount),0) s FROM shop_expenses WHERE YEAR(spent_on)=YEAR(CURDATE()) AND MONTH(spent_on)=MONTH(CURDATE())');
  $expRows = db()->query('SELECT * FROM shop_expenses ORDER BY spent_on DESC, id DESC LIMIT 300')->fetchAll();
  $expEdit = null;
  $expEditId = (int)($_GET['expedit'] ?? 0);
  if ($expEditId) {
    $stE = db()->prepare('SELECT * FROM shop_expenses WHERE id=?'); $stE->execute([$expEditId]);
    $expEdit = $stE->fetch() ?: null;
  }
  $profitAll = round((float)$shopAll['rev'] - (float)$shopAll['cost'], 2);
  $profitM = round(((float)$accM['rev'] - (float)$accM['cost']) + ((float)$fixM['rev'] - (float)$fixM['cost']), 2);
  $netAll = round($profitAll - (float)$exp['s'], 2);
  $netM = round($profitM - (float)$expM['s'], 2);
  $kTot = $kind === 'fix' ? $fix : $acc;
  $best = null; $rows = []; $prods = []; $known = []; $knownJs = [];
  if ($kind !== 'exp') {
    $best = $one('SELECT name, SUM(qty) q FROM sales WHERE channel=? AND kind=? GROUP BY name ORDER BY q DESC LIMIT 1', ['shop', $kind]);
    $rows = db()->prepare('SELECT * FROM sales WHERE channel=? AND kind=? ORDER BY sold_on DESC, id DESC LIMIT 300');
    $rows->execute(['shop', $kind]); $rows = $rows->fetchAll();
  }
  $kn = db()->prepare('SELECT name, buy_price, sell_price FROM sales WHERE channel=? ORDER BY id DESC LIMIT 400');
  $kn->execute(['shop']);
  foreach ($kn->fetchAll() as $k) {
    $key = mb_strtolower(trim((string)$k['name']));
    if ($key === '' || isset($known[$key])) continue;
    $known[$key] = ['name' => (string)$k['name'], 'b' => (float)$k['buy_price'], 's' => (float)$k['sell_price']];
    $knownJs[$key] = [(float)$k['buy_price'], (float)$k['sell_price']];
  }
  // أسعار الإكسسوارات من صفحة «تسعير الإكسسوارات» بتغلب آخر بيعة بنفس الاسم
  try {
    $ap = db()->query('SELECT name, buy_price, sell_price FROM acc_prices ORDER BY id DESC LIMIT 400')->fetchAll();
    foreach ($ap as $k) {
      $key = mb_strtolower(trim((string)$k['name']));
      if ($key === '') continue;
      $known[$key] = ['name' => (string)$k['name'], 'b' => (float)$k['buy_price'], 's' => (float)$k['sell_price']];
      $knownJs[$key] = [(float)$k['buy_price'], (float)$k['sell_price']];
    }
  } catch (Throwable $e) {}
}
?>
<?php if (!empty($_GET['saved'])): ?><div class="alert" style="background:#eef8ee;border-color:#cfe8cf;color:#1d6b1d">تم الحفظ.</div><?php endif; ?>
<?php if (!empty($_GET['deleted'])): ?><div class="alert" style="background:#eef8ee;border-color:#cfe8cf;color:#1d6b1d">تم الحذف.</div><?php endif; ?>
<?php if (!empty($_GET['expsaved'])): ?><div class="alert" style="background:#eef8ee;border-color:#cfe8cf;color:#1d6b1d">تم حفظ المصروف.</div><?php endif; ?>
<?php if (!empty($_GET['expdel'])): ?><div class="alert" style="background:#eef8ee;border-color:#cfe8cf;color:#1d6b1d">تم حذف المصروف.</div><?php endif; ?>
<?php foreach ($errors as $er): ?><div class="alert"><?= esc($er) ?></div><?php endforeach; ?>

<?php if (!$isShop): ?>
<p class="muted small">كل بيعة في المتجر (الموقع) بتتسجل هنا لوحدها. الأرقام دي مش بتختلط بمبيعات المحل ومش بتلمس مخزون الموقع.</p>
<div class="stats">
  <div class="stat"><b><?= money($tot['rev']) ?></b><span>إجمالي البيع</span></div>
  <div class="stat"><b><?= money((float)$tot['rev'] - (float)$tot['cost']) ?></b><span>إجمالي الربح</span></div>
  <div class="stat"><b><?= money((float)$mon['rev'] - (float)$mon['cost']) ?></b><span>ربح الشهر ده</span></div>
  <div class="stat"><b><?= (int)$tot['q'] ?></b><span>عدد القطع المباعة</span></div>
  <div class="stat"><b><?= money($mon['rev']) ?></b><span>بيع الشهر ده</span></div>
</div>
<div class="stats">
  <div class="stat"><b style="font-size:1.05rem;line-height:1.35"><?= $best ? esc($best['name']) : '—' ?></b><span>أكتر منتج بيتبيع<?= $best ? ' (' . (int)$best['q'] . ' قطعة)' : '' ?></span></div>
  <div class="stat"><b><?= (int)$tot['n'] ?></b><span>عدد عمليات البيع</span></div>
  <div class="stat"><b><?= money($tot['cost']) ?></b><span>إجمالي الشرا</span></div>
</div>
<?php else: ?>
<p class="muted small">مبيعات المحل منفصلة تمامًا عن المتجر. الإكسسوارات والصيانة كل واحد ليه بيعاته وأرقامه، وتحتهم إجمالي المحل، وصافي المحل = الربح ناقص المصروفات (لو المصروفات أكتر من الربح بيظهر بالسالب وباللون الأحمر).</p>
<style>
.shop-row{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:12px;margin:0 0 8px}
.shop-row-label{margin:0 0 6px;font-weight:700;color:#8a6a12;font-size:.9rem}
@media (max-width:820px){.shop-row{grid-template-columns:repeat(2,minmax(0,1fr))}}
</style>
<p class="shop-row-label">الإكسسوارات</p>
<div class="shop-row">
  <div class="stat"><b><?= money($acc['rev']) ?></b><span>إجمالي الإكسسوارات</span></div>
  <div class="stat"><b><?= money($acc['cost']) ?></b><span>إجمالي شراء الإكسسوارات</span></div>
  <div class="stat"><b><?= money((float)$acc['rev'] - (float)$acc['cost']) ?></b><span>ربح الإكسسوارات</span></div>
  <div class="stat"><b><?= money($shopAll['rev']) ?></b><span>إجمالي المحل</span></div>
</div>
<p class="shop-row-label">الصيانة</p>
<div class="shop-row">
  <div class="stat"><b><?= money($fix['rev']) ?></b><span>إجمالي الصيانة</span></div>
  <div class="stat"><b><?= money($fix['cost']) ?></b><span>إجمالي شراء الصيانة</span></div>
  <div class="stat"><b><?= money((float)$fix['rev'] - (float)$fix['cost']) ?></b><span>ربح الصيانة</span></div>
  <div class="stat"><b><?= money((float)$shopAll['rev'] - (float)$shopAll['cost']) ?></b><span>إجمالي الربح</span></div>
</div>
<p class="shop-row-label">المصروفات</p>
<div class="shop-row">
  <div class="stat"><b><?= money($exp['s']) ?></b><span>إجمالي المصروفات</span></div>
  <div class="stat"><b><?= money($expM['s']) ?></b><span>مصروفات الشهر ده</span></div>
  <div class="stat"><b<?= $netAll < 0 ? ' style="color:#c02626"' : '' ?>><?= money($netAll) ?></b><span>صافي المحل بعد المصروفات</span></div>
  <div class="stat"><b<?= $netM < 0 ? ' style="color:#c02626"' : '' ?>><?= money($netM) ?></b><span>صافي المحل الشهر ده</span></div>
</div>
<div class="pf-tabs" role="tablist" style="display:flex;gap:8px;margin:0 0 16px">
  <?php foreach ($KINDS as $k => $lbl): ?>
    <a class="btn<?= $kind === $k ? ' primary' : '' ?>" href="<?= esc($self . '?ch=shop&kind=' . $k) ?>" style="text-decoration:none"><?= esc($lbl) ?></a>
  <?php endforeach; ?>
</div>
<?php endif; ?>

<?php if ($kind !== 'exp'): ?>
<div class="panel">
  <h2><?= $edit ? 'تعديل بيعة' : 'تسجيل بيعة' ?><?= $isShop ? ' — ' . esc($KINDS[$kind]) : '' ?></h2>
  <p class="muted small" style="margin:-6px 0 12px"><?= $isShop ? 'اكتب اسم المنتج — سعر الشرا والبيع بييجوا لوحدهم من صفحة «تسعير الإكسسوارات» أو من آخر بيعة بنفس الاسم.' : 'اختار المنتج من اللستة أو اكتب اسمه — لو بعت نفس المنتج قبل كده، سعر الشرا والبيع بييجوا لوحدهم.' ?></p>
  <form method="post" class="form-grid">
    <input type="hidden" name="csrf" value="<?= csrf() ?>">
    <input type="hidden" name="action" value="<?= $edit ? 'save' : 'add' ?>">
    <?php if ($isShop): ?><input type="hidden" name="kind" value="<?= esc($kind) ?>"><?php endif; ?>
    <?php if ($edit): ?><input type="hidden" name="id" value="<?= (int)$edit['id'] ?>"><?php endif; ?>
    <?php if (!$isShop): ?>
    <label>المنتج من القائمة (اختياري)
      <select id="pf-pick">
        <option value="">— اكتب الاسم تحت —</option>
        <?php foreach ($prods as $p): ?>
          <option value="<?= (int)$p['id'] ?>" data-name="<?= esc($p['name_ar']) ?>" data-buy="<?= (float)($p['buy'] ?? 0) ?>" data-sell="<?= (float)$p['price'] ?>"><?= esc($p['name_ar']) ?><?= $p['sku'] ? ' — ' . esc($p['sku']) : '' ?></option>
        <?php endforeach; ?>
      </select>
    </label>
    <?php endif; ?>
    <label>اسم المنتج<input name="name" id="pf-name" list="pf-names" value="<?= esc($edit['name'] ?? '') ?>" required placeholder="مثال: برفان تركي 50 مل"><datalist id="pf-names"><?php foreach ($known as $k): ?><option value="<?= esc($k['name']) ?>"></option><?php endforeach; ?></datalist></label>
    <input type="hidden" name="product_id" id="pf-pid" value="<?= (int)($edit['product_id'] ?? 0) ?>">
    <label>سعر الشرا (ج.م)<input type="number" step="0.01" min="0" name="buy_price" id="pf-buy" value="<?= esc($edit['buy_price'] ?? '') ?>" placeholder="0"></label>
    <label>سعر البيع (ج.م)<input type="number" step="0.01" min="0" name="sell_price" id="pf-sell" value="<?= esc($edit['sell_price'] ?? '') ?>" required placeholder="0"></label>
    <label>الكمية<input type="number" min="1" name="qty" value="<?= (int)($edit['qty'] ?? 1) ?>"></label>
    <label>التاريخ<input type="date" name="sold_on" value="<?= esc($edit['sold_on'] ?? date('Y-m-d')) ?>"></label>
    <label>اسم العميل (اختياري)<input name="customer" value="<?= esc($edit['customer'] ?? '') ?>"></label>
    <label>ملاحظة (اختياري)<input name="note" value="<?= esc($edit['note'] ?? '') ?>"></label>
    <div style="display:flex;align-items:end;gap:8px">
      <button class="btn primary"><?= $edit ? 'حفظ التعديل' : 'تسجيل البيعة' ?></button>
      <?php if ($edit): ?><a class="btn" href="<?= esc($back) ?>">إلغاء</a><?php endif; ?>
    </div>
  </form>
</div>

<div class="panel">
  <h2>البيعات<?= $isShop ? ' — ' . esc($KINDS[$kind]) : '' ?> (<?= count($rows) ?>)</h2>
  <?php if (!$rows): ?>
    <p class="muted">لسه مفيش بيعات متسجلة هنا.</p>
  <?php else: ?>
  <table class="table cards">
    <thead><tr><th>التاريخ</th><th>المنتج</th><th>العميل</th><th>الكمية</th><th>شرا</th><th>بيع</th><th>ربح</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($rows as $r): $pr = ((float)$r['sell_price'] - (float)$r['buy_price']) * (int)$r['qty']; ?>
      <tr>
        <td data-label="التاريخ" class="muted small"><?= esc(date('d/m/Y', strtotime($r['sold_on']))) ?></td>
        <td data-label="المنتج"><?= esc($r['name']) ?><?= $r['note'] ? '<div class="muted small">' . esc($r['note']) . '</div>' : '' ?></td>
        <td data-label="العميل"><?= $r['customer'] ? esc($r['customer']) : '<span class="muted">—</span>' ?></td>
        <td data-label="الكمية"><?= (int)$r['qty'] ?></td>
        <td data-label="شرا"><?= money($r['buy_price']) ?></td>
        <td data-label="بيع"><?= money($r['sell_price']) ?></td>
        <td data-label="ربح"><?= money($pr) ?></td>
        <td style="white-space:nowrap">
          <a class="btn sm" href="<?= esc($back . '&edit=' . (int)$r['id']) ?>">تعديل</a>
          <form method="post" style="display:inline" onsubmit="return confirm('تحذف البيعة دي؟')">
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
  <p class="muted small">إجمالي اللي ظاهر: بيع <?= money($kTot['rev']) ?> · شرا <?= money($kTot['cost']) ?> · ربح <?= money((float)$kTot['rev'] - (float)$kTot['cost']) ?></p>
  <?php endif; ?>
</div>
<?php endif; ?>

<?php if ($isShop && $kind === 'exp'): ?>
<div class="panel">
  <h2>المصروفات (<?= count($expRows) ?>)</h2>
  <p class="muted small" style="margin:-6px 0 12px">اكتب مصاريف المحل: إيجار، كهربا، قطع غيار، أي حاجة بتدفعها. إجمالي المصروفات وصافي المحل فوق بيتحسبوا منها على طول.</p>
  <div class="shop-row">
    <div class="stat"><b><?= money($exp['s']) ?></b><span>إجمالي المصروفات</span></div>
    <div class="stat"><b><?= money($expM['s']) ?></b><span>مصروفات الشهر ده</span></div>
    <div class="stat"><b<?= $netAll < 0 ? ' style="color:#c02626"' : '' ?>><?= money($netAll) ?></b><span>صافي المحل بعد المصروفات</span></div>
    <div class="stat"><b<?= $netM < 0 ? ' style="color:#c02626"' : '' ?>><?= money($netM) ?></b><span>صافي المحل الشهر ده</span></div>
  </div>
  <form method="post" class="form-grid">
    <input type="hidden" name="csrf" value="<?= csrf() ?>">
    <input type="hidden" name="action" value="<?= $expEdit ? 'exp_save' : 'exp_add' ?>">
    <?php if ($expEdit): ?><input type="hidden" name="id" value="<?= (int)$expEdit['id'] ?>"><?php endif; ?>
    <label>المصروف<input name="title" value="<?= esc($expEdit['title'] ?? '') ?>" required placeholder="مثال: إيجار المحل"></label>
    <label>المبلغ (ج.م)<input type="number" step="0.01" min="0" name="amount" value="<?= esc($expEdit['amount'] ?? '') ?>" required placeholder="0"></label>
    <label>التاريخ<input type="date" name="spent_on" value="<?= esc($expEdit['spent_on'] ?? date('Y-m-d')) ?>"></label>
    <label>ملاحظة (اختياري)<input name="note" value="<?= esc($expEdit['note'] ?? '') ?>"></label>
    <div style="display:flex;align-items:end;gap:8px">
      <button class="btn primary"><?= $expEdit ? 'حفظ التعديل' : 'إضافة المصروف' ?></button>
      <?php if ($expEdit): ?><a class="btn" href="<?= esc($back) ?>">إلغاء</a><?php endif; ?>
    </div>
  </form>
  <?php if (!$expRows): ?>
    <p class="muted">لسه مفيش مصروفات متسجلة.</p>
  <?php else: ?>
  <table class="table cards">
    <thead><tr><th>التاريخ</th><th>المصروف</th><th>المبلغ</th><th>ملاحظة</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($expRows as $x): ?>
      <tr>
        <td data-label="التاريخ" class="muted small"><?= esc(date('d/m/Y', strtotime($x['spent_on']))) ?></td>
        <td data-label="المصروف"><?= esc($x['title']) ?></td>
        <td data-label="المبلغ"><b><?= money($x['amount']) ?></b></td>
        <td data-label="ملاحظة"><?= $x['note'] ? esc($x['note']) : '<span class="muted">—</span>' ?></td>
        <td style="white-space:nowrap">
          <a class="btn sm" href="<?= esc($back . '&expedit=' . (int)$x['id']) ?>">تعديل</a>
          <form method="post" style="display:inline" onsubmit="return confirm('تحذف المصروف ده؟')">
            <input type="hidden" name="csrf" value="<?= csrf() ?>"><input type="hidden" name="action" value="exp_del"><input type="hidden" name="id" value="<?= (int)$x['id'] ?>">
            <button class="btn sm">حذف</button>
          </form>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  <?php endif; ?>
</div>
<?php endif; ?>

<script>
(function () {
  var pick = document.getElementById('pf-pick');
  var KNOWN = <?= json_encode($knownJs, JSON_UNESCAPED_UNICODE) ?>;
  var nameEl = document.getElementById('pf-name');
  function fillFromName() {
    var k = (nameEl.value || '').trim().toLowerCase();
    if (!KNOWN[k]) return;
    var buyEl = document.getElementById('pf-buy'), sellEl = document.getElementById('pf-sell');
    if (!buyEl.value) buyEl.value = Number(KNOWN[k][0]).toFixed(2);
    if (!sellEl.value) sellEl.value = Number(KNOWN[k][1]).toFixed(2);
  }
  if (nameEl) { nameEl.addEventListener('change', fillFromName); nameEl.addEventListener('blur', fillFromName); }
  if (!pick) return;
  pick.addEventListener('change', function () {
    var o = pick.options[pick.selectedIndex];
    if (!o || !o.value) { document.getElementById('pf-pid').value = '0'; return; }
    document.getElementById('pf-pid').value = o.value;
    document.getElementById('pf-name').value = o.getAttribute('data-name') || '';
    var buy = parseFloat(o.getAttribute('data-buy') || '0');
    var sell = parseFloat(o.getAttribute('data-sell') || '0');
    if (buy > 0) document.getElementById('pf-buy').value = buy.toFixed(2);
    if (sell > 0) document.getElementById('pf-sell').value = sell.toFixed(2);
  });
})();
</script>
<?php require __DIR__ . '/includes/footer.php'; ?>
