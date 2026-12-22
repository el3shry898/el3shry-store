<?php
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/lang.php';
start_session();
$id = (int)($_GET['id'] ?? 0);
$token = trim($_GET['t'] ?? '');
$st = db()->prepare('SELECT * FROM orders WHERE id=? AND token=?'); $st->execute([$id, $token]);
$order = $st->fetch();
$pageTitle = L('تأكيد الطلب', 'Order confirmed');
require __DIR__ . '/includes/header.php';
if (!$order) { http_response_code(404); echo '<p class="muted">' . esc(L('الطلب ده مش موجود.', 'This order was not found.')) . '</p>'; require __DIR__ . '/includes/footer.php'; exit; }
$items = db()->prepare('SELECT oi.*, p.name_en AS name_en FROM order_items oi LEFT JOIN products p ON p.id=oi.product_id WHERE oi.order_id=?'); $items->execute([$order['id']]); $items = $items->fetchAll();
$waLines = [];
$waLines[] = L('طلب جديد رقم ', 'New order no. ') . $order['code'];
foreach ($items as $it) $waLines[] = '- ' . item_name($it) . ' × ' . $it['qty'] . ' = ' . (!empty($it['price_pending']) ? L('مستني تسعير', 'waiting for price') : money($it['price'] * $it['qty']));
$waLines[] = L('المنتجات: ', 'Products: ') . money($order['total'] - (float)$order['shipping']);
$waLines[] = L('الشحن: ', 'Shipping: ') . ((float)$order['shipping'] > 0 ? money($order['shipping']) : L('مجاني', 'Free'));
$waLines[] = L('الإجمالي: ', 'Total: ') . money($order['total']);
$waLines[] = L('الاسم: ', 'Name: ') . $order['name'];
$waLines[] = L('الموبايل: ', 'Phone: ') . $order['phone'];
if (!empty($order['phone2'])) $waLines[] = L('موبايل تاني: ', 'Second phone: ') . $order['phone2'];
$waLines[] = L('المحافظة: ', 'Governorate: ') . gov_name($order['governorate']);
$waLines[] = L('العنوان: ', 'Address: ') . $order['address'];
$pendingPrice = (int)($order['price_pending'] ?? 0);
$wasPriced = !empty($order['priced_at']);
$isCod = $order['pay_method'] === 'cod';
$dep = (float)($order['deposit'] ?? 0); $due = (float)($order['due'] ?? 0);
if ($isCod && $dep > 0) {
  $waLines[] = L('الدفع: كاش عند الاستلام', 'Payment: cash on delivery');
  $waLines[] = L('مقدم الشحن على فودافون كاش (', 'Shipping deposit by Vodafone Cash (') . setting('vodafone') . '): ' . money($dep);
  $waLines[] = L('الباقي كاش للمندوب عند التسليم: ', 'Remainder in cash to the courier on delivery: ') . money($due);
} elseif ($isCod) {
  $waLines[] = L('الدفع: كاش عند الاستلام — ', 'Payment: cash on delivery — ') . money($due > 0 ? $due : $order['total']) . L(' للمندوب، مفيش مقدم', ' to the courier, no deposit');
} else {
  $waLines[] = L('الدفع: فودافون كاش — تحويل كامل المبلغ ', 'Payment: Vodafone Cash — transfer the full amount ') . money($order['total']) . L(' على ', ' to ') . setting('vodafone') . L(' قبل الشحن', ' before shipping');
}
$waLines[] = L('متابعة الطلب: ', 'Track your order: ') . track_link($order);
if (!empty($order['extra'])) $waLines[] = L('تفاصيل زيادة: ', 'Extra details: ') . $order['extra'];
if (!empty($order['note'])) $waLines[] = L('ملاحظات: ', 'Notes: ') . $order['note'];
?>
<div class="panel center">
  <h1><?= esc(L('تم استلام طلبك ✅', 'We received your order ✅')) ?></h1>
  <?php if ($pendingPrice): ?>
    <p class="ship-note" style="background:#fbf3da;border:1px solid #f0e0b8;border-radius:12px;padding:10px 12px;font-weight:700;color:#8a5a00;margin:8px 0">طلبك وصل المحل ✓ — مستني تسعير البرفان. مش محتاج تدفع أي حاجة دلوقتي، وأول ما السعر يتحدد هنبعتهولك على واتساب وتقدر تدفع.</p>
  <?php endif; ?>
  <div class="ordercode"><?= esc(L('رقم الطلب: ', 'Order number: ')) ?><b id="ocode"><?= esc($order['code']) ?></b></div>
  <p class="muted small" style="margin:2px 0 10px"><?= esc(L('احفظ رقم الطلب ده لمتابعة طلبك.', 'Keep this order number to track your order.')) ?></p>
  <p><button class="btn sm" type="button" onclick="var t=document.getElementById('ocode').innerText; if(navigator.clipboard){navigator.clipboard.writeText(t);} this.innerText=<?= esc(json_encode(L('اتنسخ ✓', 'Copied ✓'))) ?>;"><?= esc(L('انسخ رقم الطلب', 'Copy the order number')) ?></button></p>
  <p><?= esc(L('هنتواصل معاك على واتساب على رقمك ', 'We will contact you on WhatsApp on ')) ?><b><?= esc($order['phone']) ?></b><?= esc(L(' لتأكيد التفاصيل.', ' to confirm the details.')) ?></p>
  <p class="muted small"><?= esc(L('ولو محتاج تكلمنا: واتساب المتجر ', 'Need to reach us? Store WhatsApp ')) ?><b><?= esc(wa_display()) ?></b> · <a class="ulink" href="<?= esc(wa_link(L('استفسار عن طلب ', 'Question about order ') . $order['code'])) ?>"><?= esc(L('كلّمنا على واتساب', 'Message us on WhatsApp')) ?></a></p>
  <a class="btn primary" target="_blank" rel="noopener" href="<?= esc(wa_link(implode("\n", $waLines))) ?>"><?= esc(L('ابعث الطلب على واتساب', 'Send the order on WhatsApp')) ?></a>
  <p style="margin:14px 0 0"><a class="btn sm" href="exchange.php?ident=<?= urlencode($order['code']) ?>"><?= esc(L('استبدال قطعة من الطلب', 'Exchange an item from this order')) ?></a> <span class="muted small"><?= esc(L('متاح خلال 14 يوم من الاستلام.', 'Available within 14 days of delivery.')) ?></span></p>
</div>

<div class="panel">
  <h2><?= esc(L('تفاصيل الطلب', 'Order details')) ?></h2>
  <table class="table">
    <thead><tr><th><?= esc(L('المنتج', 'Product')) ?></th><th><?= esc(L('الكمية', 'Qty')) ?></th><th><?= esc(L('السعر', 'Price')) ?></th></tr></thead>
    <tbody>
      <?php foreach ($items as $it): ?>
        <tr><td><?= esc(item_name($it)) ?><?php if (!empty($it['note'])): ?><div class="muted small"><?= esc($it['note']) ?></div><?php endif; ?></td><td><?= (int)$it['qty'] ?></td><td><?= !empty($it['price_pending']) ? '<span class="muted">' . esc(L('مستني تسعير', 'Waiting for price')) . '</span>' : money($it['price'] * $it['qty']) ?></td></tr>
      <?php endforeach; ?>
    </tbody>
  </table>
  <div class="sum">
    <div class="sum-row"><span><?= esc(L('المنتجات', 'Products')) ?><?= $pendingPrice ? ' <span class="muted small">' . esc(L('+ سعر البرفان بعد التسعير', '+ the mix price once priced')) . '</span>' : '' ?></span><b><?= money($order['total'] - (float)$order['shipping']) ?></b></div>
    <div class="sum-row"><span><?= esc(L('الشحن', 'Shipping')) ?></span><b><?= (float)$order['shipping'] > 0 ? money($order['shipping']) : esc(L('مجاني', 'Free')) ?></b></div>
    <?php if ($pendingPrice): ?>
      <div class="cart-total"><span><?= esc(L('الإجمالي المبدئي (الشحن بس، من غير سعر البرفان): ', 'Provisional total (shipping only, without the mix price): ')) ?><b><?= money($order['total']) ?></b></span></div>
      <p class="ship-note" style="color:#8a5a00;font-weight:700">ده مش الإجمالي النهائي — سعر البرفان لسه بيتحدد، وهنبعتهولك على واتساب مع الإجمالي بعد التسعير.</p>
    <?php else: ?>
      <div class="cart-total"><span><?= esc(L('الإجمالي: ', 'Total: ')) ?><b><?= money($order['total']) ?></b></span></div>
    <?php endif; ?>
  </div>
  <?php if ($pendingPrice): ?>
    <div class="note-box" style="background:#fbf3da">
      <b><?= esc(L('الطلب مستني تسعير', 'This order is waiting for a price')) ?></b>
      <p style="margin:6px 0 0"><?= esc(L('نوع البرفان اللي طلبته بنجهّزه وبنحدد سعره. مش محتاج تدفع أي حاجة دلوقتي — هنبعتلك السعر على واتساب، وأول ما يوصلك تقدر تدفع من هنا.', 'We are preparing your mix and setting its price. Nothing to pay now — we will send you the price on WhatsApp, and you can pay from here as soon as it arrives.')) ?></p>
    </div>
  <?php elseif ($wasPriced): ?>
    <div class="note-box" style="background:#eef7f0">
      <b><?= esc(L('تم تسعير طلبك ✓', 'Your order has been priced ✓')) ?></b>
      <p style="margin:6px 0 0"><?= esc(L('الإجمالي بقى ', 'The total is now ')) ?><b><?= money($order['total']) ?></b><?= esc(L(' — تقدر تدفع دلوقتي.', ' — you can pay now.')) ?></p>
      <p style="margin:8px 0 0"><a class="btn sm" target="_blank" rel="noopener" href="<?= esc(wa_link(L('بخصوص طلب ', 'About order ') . $order['code'] . L(' — عايز أدفع', ' — I want to pay'))) ?>"><?= esc(L('ابعت التحويل على واتساب', 'Send the transfer on WhatsApp')) ?></a></p>
    </div>
  <?php endif; ?>
  <?php if (!$pendingPrice && $isCod && $dep > 0): ?>
    <div class="sum">
      <div class="sum-row"><span><?= esc(L('مقدم الشحن (فودافون كاش)', 'Shipping deposit (Vodafone Cash)')) ?></span><b><?= money($dep) ?></b></div>
      <div class="sum-row"><span><?= esc(L('الباقي عند الاستلام', 'Remainder on delivery')) ?></span><b><?= money($due) ?></b></div>
    </div>
  <?php endif; ?>
  <?php if ($pendingPrice): ?>
  <?php elseif ($order['pay_method'] === 'vodafone'): ?>
    <div class="note-box" style="background:#fbf3da">
      <b><?= esc(L('الدفع: تحويل فودافون كاش — بعد التأكيد على واتساب', 'Payment: Vodafone Cash transfer — after WhatsApp confirmation')) ?></b>
      <p style="margin:6px 0 0"><?= esc(L('مش مطلوب تحوّل دلوقتي. بنأكد الطلب معاك على واتساب، وبعدها تحوّل ', 'Nothing to transfer yet. We confirm the order with you on WhatsApp, then you transfer ')) ?><b><?= money($order['total']) ?></b><?= esc(L(' على فودافون كاش', ' by Vodafone Cash')) ?> </p><div class="pay-num"><span class="muted small" style="display:block"><?= esc(L('رقم فودافون كاش', 'Vodafone Cash number')) ?></span><b dir="ltr" style="display:block;font-size:1.35rem;letter-spacing:.5px;margin-top:2px"><?= esc(setting('vodafone')) ?></b><button type="button" class="btn sm copy-num" data-copy="<?= esc(setting('vodafone')) ?>" style="margin-top:8px"><?= esc(L('كوبي', 'Copy')) ?></button></div><p style="margin:6px 0 0"><?= esc(L('وبعدها نبعتلك تأكيد الشحن.', 'and then we confirm the dispatch.')) ?></p>
    </div>
  <?php elseif ($isCod && $dep > 0): ?>
    <div class="note-box" style="background:#fbf3da">
      <b><?= esc(L('الدفع: كاش عند الاستلام', 'Payment: cash on delivery')) ?></b>
      <p style="margin:6px 0 0"><?= esc(L('مقدم الشحن ', 'Shipping deposit ')) ?><b><?= money($dep) ?></b><?= esc(L(' على فودافون كاش ', ' by Vodafone Cash ')) ?><b><?= esc(setting('vodafone')) ?></b><?= esc(L('، والباقي ', ', and the rest ')) ?><b><?= money($due) ?></b><?= esc(L(' كاش للمندوب وقت التسليم.', ' in cash to the courier on delivery.')) ?></p>
    </div>
  <?php else: ?>
    <div class="note-box" style="background:#fbf3da">
      <b><?= esc(L('الدفع: كاش عند الاستلام', 'Payment: cash on delivery')) ?></b>
      <p style="margin:6px 0 0"><?= esc(L('مفيش مقدم — بتدفع ', 'No deposit — you pay ')) ?><b><?= money($due > 0 ? $due : $order['total']) ?></b><?= esc(L(' كاش للمندوب وقت التسليم.', ' in cash to the courier on delivery.')) ?></p>
    </div>
  <?php endif; ?>
  <?php if (!empty($order['phone2'])): ?><p><?= esc(L('موبايل تاني: ', 'Second phone: ')) ?><b><?= esc($order['phone2']) ?></b></p><?php endif; ?>
  <?php if (!empty($order['extra'])): ?><div class="note-box"><b><?= esc(L('تفاصيل زيادة', 'Extra details')) ?></b><p style="margin:6px 0 0"><?= nl2br(esc($order['extra'])) ?></p></div><?php endif; ?>
  <?php if ($pendingPrice): ?>
  <?php elseif ($order['pay_method'] === 'vodafone'): ?>
    <div class="note-box">
      <b><?= esc(L('تعليمات فودافون كاش', 'Vodafone Cash instructions')) ?></b>
      <ol>
        <li><?= esc(L('استنى تأكيد الطلب على واتساب الأول — مش مطلوب منك أي دفع قبل كده.', 'Wait for the WhatsApp confirmation first — nothing is due before that.')) ?></li>
        <li><?= esc(L('حوّل ', 'Transfer ')) ?><b><?= money($order['total']) ?></b><?= esc(L(' على الرقم ', ' to the number ')) ?><b><?= esc(setting('vodafone')) ?></b>.</li>
        <li><?= esc(L('اكتب رقم الطلب ', 'Put the order number ')) ?><b><?= esc($order['code']) ?></b><?= esc(L(' في الملاحظات لو أمكن.', ' in the notes if you can.')) ?></li>
        <li><?= esc(L('بعد التحويل، ابعت صورة التحويل على واتساب (اختياري بس بيسرّع الشحن).', 'After transferring, send the photo on WhatsApp (optional, but it speeds up dispatch).')) ?></li>
      </ol>
    </div>
  <?php elseif ($isCod): ?>
    <div class="note-box">
      <b><?= esc(L('تعليمات الدفع عند الاستلام', 'Cash on delivery instructions')) ?></b>
      <?php if ($dep > 0): ?>
      <ol>
        <li><?= esc(L('حوّل مقدم الشحن ', 'Transfer the shipping deposit ')) ?><b><?= money($dep) ?></b><?= esc(L(' على فودافون كاش ', ' by Vodafone Cash ')) ?><b><?= esc(setting('vodafone')) ?></b>.</li>
        <li><?= esc(L('ابعت صورة التحويل على واتساب على نفس الرقم مع رقم الطلب ', 'Send the transfer photo on WhatsApp to the same number with the order number ')) ?><b><?= esc($order['code']) ?></b>.</li>
        <li><?= esc(L('الباقي ', 'The remaining ')) ?><b><?= money($due) ?></b><?= esc(L(' بتدفعه كاش للمندوب وقت التسليم.', ' is paid in cash to the courier on delivery.')) ?></li>
      </ol>
      <?php else: ?>
      <p><?= esc(L('الشحن مجاني على الطلب ده، فمفيش مقدم — الإجمالي ', 'Shipping is free on this order, so there is no deposit — the total ')) ?><b><?= money($due) ?></b><?= esc(L(' بتدفعه كاش للمندوب عند التسليم.', ' is paid in cash to the courier on delivery.')) ?></p>
      <?php endif; ?>
    </div>
  <?php else: ?>
    <p class="muted"><?= esc(L('الشحن حسب المحافظة ومحسوب في الإجمالي، والدفع كاش للمندوب.', 'Shipping depends on the governorate and is included in the total. Payment is cash to the courier.')) ?></p>
  <?php endif; ?>
  <div class="note-box">
    <b><?= esc(L('تابع طلبك', 'Track your order')) ?></b>
    <p style="margin:6px 0 10px"><?= esc(L('من صفحة التتبع هتشوف حالة الطلب لحظة بلحظة، وصور البوليصة والمنتج بعد الشحن. هتحتاج رقم الطلب ورقم الموبايل اللي طلبت بيه.', 'The tracking page shows the order status as it changes, plus the shipping label and product photos after dispatch. You will need the order number and the phone you ordered with.')) ?></p>
    <a class="btn primary" href="<?= esc(track_link($order)) ?>"><?= esc(L('صفحة تتبع الطلب', 'Order tracking page')) ?></a>
    <p class="muted small" style="margin:10px 0 0"><?= esc(L('لو حابب تلغي طلبك، تقدر تلغيه من صفحة تتبع الطلب قبل ما نشحنه.', 'If you want to cancel, you can do it from the tracking page before we ship.')) ?></p>
  </div>
  <p class="muted small"><?= esc(L('احتفظ برقم الطلب ', 'Keep the order number ')) ?><?= esc($order['code']) ?><?= esc(L(' للمتابعة.', ' for tracking.')) ?></p>
  <p class="muted small"><?= esc(L('لو فيه أي مشكلة في المنتج، تقدر تعمل طلب استبدال من ', 'If anything is wrong with the product, you can request an exchange from the ')) ?><a class="ulink" href="exchange.php"><?= esc(L('صفحة الاستبدال والاسترجاع', 'exchange and return page')) ?></a><?= esc(L(' خلال 14 يوم من الاستلام.', ' within 14 days of delivery.')) ?></p>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
<script>
(function () {
  function done(btn) { var t = btn.textContent; btn.textContent = <?= json_encode(L('تم النسخ ✓', 'Copied ✓')) ?>; setTimeout(function () { btn.textContent = t; }, 1800); }
  function copy(text, btn) {
    if (navigator.clipboard && window.isSecureContext) {
      navigator.clipboard.writeText(text).then(function () { done(btn); }, function () { fallback(text, btn); });
    } else { fallback(text, btn); }
  }
  function fallback(text, btn) {
    var ta = document.createElement('textarea');
    ta.value = text; ta.setAttribute('readonly', ''); ta.style.position = 'fixed'; ta.style.top = '-1000px';
    document.body.appendChild(ta); ta.select(); ta.setSelectionRange(0, text.length);
    try { document.execCommand('copy'); done(btn); } catch (e) { alert(<?= json_encode(L('انسخ الرقم يدويًا: ', 'Copy the number manually: ')) ?> + text); }
    document.body.removeChild(ta);
  }
  document.addEventListener('click', function (e) {
    var b = e.target.closest ? e.target.closest('.copy-num') : null;
    if (b) { e.preventDefault(); copy(b.getAttribute('data-copy') || '', b); }
  });
})();
</script>
