<?php
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/functions.php';
start_session();
$id = (int)($_GET['id'] ?? 0);
$token = trim($_GET['t'] ?? '');
$st = db()->prepare('SELECT * FROM orders WHERE id=? AND token=?'); $st->execute([$id, $token]);
$order = $st->fetch();
$pageTitle = 'تأكيد الطلب';
require __DIR__ . '/includes/header.php';
if (!$order) { http_response_code(404); echo '<p class="muted">الطلب ده مش موجود.</p>'; require __DIR__ . '/includes/footer.php'; exit; }
$items = db()->prepare('SELECT * FROM order_items WHERE order_id=?'); $items->execute([$order['id']]); $items = $items->fetchAll();
$waLines = [];
$waLines[] = 'طلب جديد رقم ' . $order['code'];
foreach ($items as $it) $waLines[] = '- ' . $it['name'] . ' × ' . $it['qty'] . ' = ' . money($it['price'] * $it['qty']);
$waLines[] = 'المنتجات: ' . money($order['total'] - (float)$order['shipping']);
$waLines[] = 'الشحن: ' . ((float)$order['shipping'] > 0 ? money($order['shipping']) : 'مجاني');
$waLines[] = 'الإجمالي: ' . money($order['total']);
$waLines[] = 'الاسم: ' . $order['name'];
$waLines[] = 'الموبايل: ' . $order['phone'];
if (!empty($order['phone2'])) $waLines[] = 'موبايل تاني: ' . $order['phone2'];
$waLines[] = 'المحافظة: ' . gov_name($order['governorate']);
$waLines[] = 'العنوان: ' . $order['address'];
$isCod = $order['pay_method'] === 'cod';
$dep = (float)($order['deposit'] ?? 0); $due = (float)($order['due'] ?? 0);
$waLines[] = 'الدفع: ' . ($isCod ? 'كاش عند الاستلام' : 'فودافون كاش');
if ($isCod && $dep > 0) {
  $waLines[] = 'مقدم الشحن (فودافون كاش): ' . money($dep);
  $waLines[] = 'الباقي عند الاستلام: ' . money($due);
}
if (!empty($order['extra'])) $waLines[] = 'تفاصيل زيادة: ' . $order['extra'];
if (!empty($order['note'])) $waLines[] = 'ملاحظات: ' . $order['note'];
?>
<div class="panel center">
  <h1>تم استلام طلبك ✅</h1>
  <p class="muted">رقم الطلب: <b><?= esc($order['code']) ?></b></p>
  <p>هنتواصل معاك على <?= esc($order['phone']) ?> لتأكيد التفاصيل.</p>
  <a class="btn primary" target="_blank" rel="noopener" href="<?= esc(wa_link(implode("\n", $waLines))) ?>">ابعث الطلب على واتساب</a>
</div>

<div class="panel">
  <h2>تفاصيل الطلب</h2>
  <table class="table">
    <thead><tr><th>المنتج</th><th>الكمية</th><th>السعر</th></tr></thead>
    <tbody>
      <?php foreach ($items as $it): ?>
        <tr><td><?= esc($it['name']) ?></td><td><?= (int)$it['qty'] ?></td><td><?= money($it['price'] * $it['qty']) ?></td></tr>
      <?php endforeach; ?>
    </tbody>
  </table>
  <div class="sum">
    <div class="sum-row"><span>المنتجات</span><b><?= money($order['total'] - (float)$order['shipping']) ?></b></div>
    <div class="sum-row"><span>الشحن</span><b><?= (float)$order['shipping'] > 0 ? money($order['shipping']) : 'مجاني' ?></b></div>
    <div class="cart-total"><span>الإجمالي: <b><?= money($order['total']) ?></b></span></div>
  </div>
  <?php if ($isCod && $dep > 0): ?>
    <div class="sum">
      <div class="sum-row"><span>مقدم الشحن (فودافون كاش)</span><b><?= money($dep) ?></b></div>
      <div class="sum-row"><span>الباقي عند الاستلام</span><b><?= money($due) ?></b></div>
    </div>
  <?php endif; ?>
  <p>الدفع: <b><?= $order['pay_method'] === 'vodafone' ? 'فودافون كاش' : 'كاش عند الاستلام' ?></b></p>
  <?php if (!empty($order['phone2'])): ?><p>موبايل تاني: <b><?= esc($order['phone2']) ?></b></p><?php endif; ?>
  <?php if (!empty($order['extra'])): ?><div class="note-box"><b>تفاصيل زيادة</b><p style="margin:6px 0 0"><?= nl2br(esc($order['extra'])) ?></p></div><?php endif; ?>
  <?php if ($order['pay_method'] === 'vodafone'): ?>
    <div class="note-box">
      <b>تعليمات فودافون كاش</b>
      <ol>
        <li>افتح تطبيق فودافون كاش واختار "تحويل".</li>
        <li>حوّل <b><?= money($order['total']) ?></b> على الرقم <b><?= esc(setting('vodafone')) ?></b>.</li>
        <li>اكتب رقم الطلب <b><?= esc($order['code']) ?></b> في الملاحظات لو أمكن.</li>
        <li>ابعت صورة التحويل على واتساب على نفس الرقم، وهنأكد الطلب فورًا.</li>
      </ol>
    </div>
  <?php elseif ($isCod): ?>
    <div class="note-box">
      <b>تعليمات الدفع عند الاستلام</b>
      <?php if ($dep > 0): ?>
      <ol>
        <li>حوّل مقدم الشحن <b><?= money($dep) ?></b> على فودافون كاش <b><?= esc(setting('vodafone')) ?></b>.</li>
        <li>ابعت صورة التحويل على واتساب على نفس الرقم مع رقم الطلب <b><?= esc($order['code']) ?></b>.</li>
        <li>الباقي <b><?= money($due) ?></b> بتدفعه كاش للمندوب وقت التسليم.</li>
      </ol>
      <?php else: ?>
      <p>الشحن مجاني على الطلب ده، فمفيش مقدم — الإجمالي <b><?= money($due) ?></b> بتدفعه كاش للمندوب عند التسليم.</p>
      <?php endif; ?>
    </div>
  <?php else: ?>
    <p class="muted">الشحن حسب المحافظة ومحسوب في الإجمالي، والدفع كاش للمندوب.</p>
  <?php endif; ?>
  <p class="muted small">احتفظ برقم الطلب <?= esc($order['code']) ?> للمتابعة.</p>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
