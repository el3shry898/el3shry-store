<?php
$active = 'orders'; $title = 'الطلبات';
require __DIR__ . '/includes/auth.php';
$a = require_admin();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'status') {
  csrf_check();
  $id = (int)($_POST['id'] ?? 0);
  if (isset(ORDER_STATUSES[$_POST['status'] ?? ''])) {
    db()->prepare('UPDATE orders SET status=? WHERE id=?')->execute([$_POST['status'], $id]);
  }
  header('Location: orders.php' . ($id ? '?id=' . $id : '')); exit;
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'del') {
  csrf_check();
  $oid = (int)($_POST['id'] ?? 0);
  if ($oid) {
    $pdo = db();
    $pdo->prepare('DELETE FROM order_items WHERE order_id=?')->execute([$oid]);
    $pdo->prepare('DELETE FROM orders WHERE id=?')->execute([$oid]);
  }
  header('Location: orders.php'); exit;
}

$viewId = (int)($_GET['id'] ?? 0);
$order = null; $items = [];
if ($viewId) {
  $st = db()->prepare('SELECT * FROM orders WHERE id=?'); $st->execute([$viewId]); $order = $st->fetch();
  if ($order) { $it = db()->prepare('SELECT * FROM order_items WHERE order_id=?'); $it->execute([$viewId]); $items = $it->fetchAll(); }
}
require __DIR__ . '/includes/header.php';

if ($order):
  $waLines = ['طلب جديد رقم ' . $order['code']];
  foreach ($items as $it) $waLines[] = '- ' . $it['name'] . ' × ' . (int)$it['qty'] . ' = ' . money($it['price'] * $it['qty']);
  $waLines[] = 'المنتجات: ' . money($order['total'] - (float)$order['shipping']);
  $waLines[] = 'الشحن: ' . ((float)$order['shipping'] > 0 ? money($order['shipping']) : 'مجاني');
  $waLines[] = 'الإجمالي: ' . money($order['total']);
  $waLines[] = 'الاسم: ' . $order['name'];
  $waLines[] = 'الموبايل: ' . $order['phone'];
  if (!empty($order['phone2'])) $waLines[] = 'موبايل تاني: ' . $order['phone2'];
  $waLines[] = 'المحافظة: ' . gov_name($order['governorate']);
  $waLines[] = 'العنوان: ' . $order['address'];
  if (!empty($order['extra'])) $waLines[] = 'تفاصيل زيادة: ' . $order['extra'];
  if (!empty($order['note'])) $waLines[] = 'ملاحظات: ' . $order['note'];
  $waLines[] = 'الدفع: ' . ($order['pay_method'] === 'vodafone' ? 'فودافون كاش' : 'كاش عند الاستلام');
  if ($order['pay_method'] === 'cod' && (float)$order['deposit'] > 0) {
    $waLines[] = 'مقدم الشحن (فودافون كاش): ' . money($order['deposit']);
    $waLines[] = 'الباقي عند الاستلام: ' . money($order['due']);
  }
  $wa = implode("\n", $waLines);
?>
  <p><a class="btn" href="orders.php">← كل الطلبات</a></p>
  <div class="panel">
    <h2>طلب <?= esc($order['code']) ?></h2>
    <table class="table">
      <tr><th>العميل</th><td><?= esc($order['name']) ?></td></tr>
      <tr><th>الموبايل</th><td><a class="ulink" href="tel:<?= esc($order['phone']) ?>"><?= esc($order['phone']) ?></a> · <a class="ulink" target="_blank" rel="noopener" href="https://wa.me/2<?= esc(preg_replace('/^0/', '', $order['phone'])) ?>?text=<?= rawurlencode($wa) ?>">واتساب</a></td></tr>
      <?php if (!empty($order['phone2'])): ?>
      <tr><th>موبايل تاني</th><td><a class="ulink" href="tel:<?= esc($order['phone2']) ?>"><?= esc($order['phone2']) ?></a></td></tr>
      <?php endif; ?>
      <tr><th>المحافظة</th><td><?= esc(gov_name($order['governorate'])) ?></td></tr>
      <tr><th>العنوان</th><td><?= esc($order['address']) ?></td></tr>
      <tr><th>تفاصيل زيادة</th><td><b><?= $order['extra'] ? nl2br(esc($order['extra'])) : '—' ?></b></td></tr>
      <tr><th>ملاحظات</th><td><?= esc($order['note'] ?: '—') ?></td></tr>
      <tr><th>الشحن</th><td><?= (float)$order['shipping'] > 0 ? money($order['shipping']) : 'مجاني' ?></td></tr>
      <tr><th>الدفع</th><td><?= $order['pay_method'] === 'vodafone' ? 'فودافون كاش' : 'كاش عند الاستلام' ?></td></tr>
      <?php if ($order['pay_method'] === 'cod' && (float)$order['deposit'] > 0): ?>
        <tr><th>مقدم الشحن (فودافون كاش)</th><td><b><?= money($order['deposit']) ?></b></td></tr>
        <tr><th>الباقي عند الاستلام</th><td><b><?= money($order['due']) ?></b></td></tr>
      <?php endif; ?>
      <tr><th>التاريخ</th><td><?= esc($order['created_at']) ?></td></tr>
    </table>
    <table class="table" style="margin-top:14px">
      <thead><tr><th>المنتج</th><th>السعر</th><th>الكمية</th><th>الإجمالي</th></tr></thead>
      <tbody>
        <?php foreach ($items as $it): ?>
          <tr><td><?= esc($it['name']) ?></td><td><?= money($it['price']) ?></td><td><?= (int)$it['qty'] ?></td><td><?= money($it['price'] * $it['qty']) ?></td></tr>
        <?php endforeach; ?>
      </tbody>
    </table>
    <p class="cart-total"><span>الإجمالي: <b><?= money($order['total']) ?></b></span></p>
    <p><a class="btn primary" target="_blank" rel="noopener" href="<?= esc(wa_link($wa)) ?>">ابعت الطلب ده على واتساب</a></p>
    <form method="post" class="inline">
      <input type="hidden" name="csrf" value="<?= csrf() ?>">
      <input type="hidden" name="action" value="status">
      <input type="hidden" name="id" value="<?= (int)$order['id'] ?>">
      <select name="status">
        <?php foreach (ORDER_STATUSES as $k => $label): ?><option value="<?= esc($k) ?>" <?= $order['status'] === $k ? 'selected' : '' ?>><?= esc($label) ?></option><?php endforeach; ?>
      </select>
      <button class="btn primary">تحديث الحالة</button>
    </form>
    <form method="post" class="inline" onsubmit="return confirm('متأكد من حذف الطلب؟')">
      <input type="hidden" name="csrf" value="<?= csrf() ?>">
      <input type="hidden" name="action" value="del">
      <input type="hidden" name="id" value="<?= (int)$order['id'] ?>">
      <button class="btn sm danger">حذف الطلب</button>
    </form>
  </div>
<?php else:
  $rows = db()->query('SELECT * FROM orders ORDER BY id DESC LIMIT 200')->fetchAll();
?>
  <div class="panel">
    <?php if (!$rows): ?>
      <p class="muted">لسه مفيش طلبات.</p>
    <?php else: ?>
    <table class="table cards">
      <thead><tr><th>رقم الطلب</th><th>العميل</th><th>الموبايل</th><th>تفاصيل زيادة</th><th>المحافظة</th><th>الإجمالي</th><th>الدفع</th><th>الحالة</th><th>التاريخ</th><th></th></tr></thead>
      <tbody>
      <?php foreach ($rows as $o): ?>
        <tr>
          <td data-label="رقم الطلب"><?= esc($o['code']) ?></td>
          <td data-label="العميل"><?= esc($o['name']) ?></td>
          <td data-label="الموبايل"><?= esc($o['phone']) ?><?php if (!empty($o['phone2'])): ?><br><span class="muted small"><?= esc($o['phone2']) ?></span><?php endif; ?></td>
          <td data-label="تفاصيل زيادة" style="max-width:220px"><?= !empty($o['extra']) ? nl2br(esc($o['extra'])) : '<span class="muted">—</span>' ?></td>
          <td data-label="المحافظة"><?= esc(gov_name($o['governorate'])) ?></td>
          <td data-label="الإجمالي"><?= money($o['total']) ?></td>
          <td data-label="الدفع"><?= $o['pay_method'] === 'vodafone' ? 'فودافون' : 'كاش' ?><?php if ($o['pay_method'] === 'cod' && (float)$o['deposit'] > 0): ?><br><span class="muted small">مقدم <?= money($o['deposit']) ?> · باقي <?= money($o['due']) ?></span><?php endif; ?></td>
          <td data-label="الحالة"><span class="badge <?= esc($o['status']) ?>"><?= esc(ORDER_STATUSES[$o['status']] ?? $o['status']) ?></span></td>
          <td data-label="التاريخ" class="muted small"><?= esc(date('d/m H:i', strtotime($o['created_at']))) ?></td>
          <td class="cell-actions"><a class="btn sm" href="orders.php?id=<?= (int)$o['id'] ?>">عرض</a></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
    <?php endif; ?>
  </div>
<?php endif; ?>
<?php require __DIR__ . '/includes/footer.php'; ?>
