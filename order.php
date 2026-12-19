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
if ($isCod && $dep > 0) {
  $waLines[] = 'الدفع: كاش عند الاستلام';
  $waLines[] = 'مقدم الشحن على فودافون كاش (' . setting('vodafone') . '): ' . money($dep);
  $waLines[] = 'الباقي كاش للمندوب عند التسليم: ' . money($due);
} elseif ($isCod) {
  $waLines[] = 'الدفع: كاش عند الاستلام — ' . money($due > 0 ? $due : $order['total']) . ' للمندوب، مفيش مقدم';
} else {
  $waLines[] = 'الدفع: فودافون كاش — تحويل كامل المبلغ ' . money($order['total']) . ' على ' . setting('vodafone') . ' قبل الشحن';
}
$waLines[] = 'متابعة الطلب: ' . track_link($order);
if (!empty($order['extra'])) $waLines[] = 'تفاصيل زيادة: ' . $order['extra'];
if (!empty($order['note'])) $waLines[] = 'ملاحظات: ' . $order['note'];
?>
<div class="panel center">
  <h1>تم استلام طلبك ✅</h1>
  <div class="ordercode">رقم الطلب: <b id="ocode"><?= esc($order['code']) ?></b></div>
  <p class="muted small" style="margin:2px 0 10px">احفظ رقم الطلب ده لمتابعة طلبك.</p>
  <p><button class="btn sm" type="button" onclick="var t=document.getElementById('ocode').innerText; if(navigator.clipboard){navigator.clipboard.writeText(t);} this.innerText='اتنسخ ✓';">انسخ رقم الطلب</button></p>
  <p>هنتواصل معاك على واتساب على رقمك <b><?= esc($order['phone']) ?></b> لتأكيد التفاصيل.</p>
  <p class="muted small">ولو محتاج تكلمنا: واتساب المتجر <b><?= esc(wa_display()) ?></b> · <a class="ulink" href="<?= esc(wa_link('استفسار عن طلب ' . $order['code'])) ?>">كلّمنا على واتساب</a></p>
  <a class="btn primary" target="_blank" rel="noopener" href="<?= esc(wa_link(implode("\n", $waLines))) ?>">ابعث الطلب على واتساب</a>
  <p style="margin:14px 0 0"><a class="btn sm" href="exchange.php?ident=<?= urlencode($order['code']) ?>">استبدال قطعة من الطلب</a> <span class="muted small">متاح خلال 14 يوم من الاستلام.</span></p>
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
  <?php if ($order['pay_method'] === 'vodafone'): ?>
    <div class="note-box" style="background:#fbf3da">
      <b>الدفع: فودافون كاش — كامل قيمة الطلب</b>
      <p style="margin:6px 0 0">بتحوّل <b><?= money($order['total']) ?></b> على فودافون كاش </p><div class="pay-num"><span class="muted small" style="display:block">رقم فودافون كاش</span><b dir="ltr" style="display:block;font-size:1.35rem;letter-spacing:.5px;margin-top:2px"><?= esc(setting('vodafone')) ?></b><button type="button" class="btn sm copy-num" data-copy="<?= esc(setting('vodafone')) ?>" style="margin-top:8px">كوبي</button></div><p style="margin:6px 0 0">قبل الشحن. مفيش أي مبلغ بتدفعه للمندوب.</p>
    </div>
  <?php elseif ($isCod && $dep > 0): ?>
    <div class="note-box" style="background:#fbf3da">
      <b>الدفع: كاش عند الاستلام</b>
      <p style="margin:6px 0 0">مقدم الشحن <b><?= money($dep) ?></b> على فودافون كاش <b><?= esc(setting('vodafone')) ?></b>، والباقي <b><?= money($due) ?></b> كاش للمندوب وقت التسليم.</p>
    </div>
  <?php else: ?>
    <div class="note-box" style="background:#fbf3da">
      <b>الدفع: كاش عند الاستلام</b>
      <p style="margin:6px 0 0">مفيش مقدم — بتدفع <b><?= money($due > 0 ? $due : $order['total']) ?></b> كاش للمندوب وقت التسليم.</p>
    </div>
  <?php endif; ?>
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
  <div class="note-box">
    <b>تابع طلبك</b>
    <p style="margin:6px 0 10px">من صفحة التتبع هتشوف حالة الطلب لحظة بلحظة، وصور البوليصة والمنتج بعد الشحن. هتحتاج رقم الطلب ورقم الموبايل اللي طلبت بيه.</p>
    <a class="btn primary" href="<?= esc(track_link($order)) ?>">صفحة تتبع الطلب</a>
    <p class="muted small" style="margin:10px 0 0">لو حابب تلغي طلبك، تقدر تلغيه من صفحة تتبع الطلب قبل ما نشحنه.</p>
  </div>
  <p class="muted small">احتفظ برقم الطلب <?= esc($order['code']) ?> للمتابعة.</p>
  <p class="muted small">لو فيه أي مشكلة في المنتج، تقدر تعمل طلب استبدال من <a class="ulink" href="exchange.php">صفحة الاستبدال والاسترجاع</a> خلال 14 يوم من الاستلام.</p>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
<script>
(function () {
  function done(btn) { var t = btn.textContent; btn.textContent = 'تم النسخ ✓'; setTimeout(function () { btn.textContent = t; }, 1800); }
  function copy(text, btn) {
    if (navigator.clipboard && window.isSecureContext) {
      navigator.clipboard.writeText(text).then(function () { done(btn); }, function () { fallback(text, btn); });
    } else { fallback(text, btn); }
  }
  function fallback(text, btn) {
    var ta = document.createElement('textarea');
    ta.value = text; ta.setAttribute('readonly', ''); ta.style.position = 'fixed'; ta.style.top = '-1000px';
    document.body.appendChild(ta); ta.select(); ta.setSelectionRange(0, text.length);
    try { document.execCommand('copy'); done(btn); } catch (e) { alert('انسخ الرقم يدويًا: ' + text); }
    document.body.removeChild(ta);
  }
  document.addEventListener('click', function (e) {
    var b = e.target.closest ? e.target.closest('.copy-num') : null;
    if (b) { e.preventDefault(); copy(b.getAttribute('data-copy') || '', b); }
  });
})();
</script>
