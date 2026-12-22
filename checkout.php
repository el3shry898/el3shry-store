<?php
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/lang.php';
start_session();
require_once __DIR__ . '/includes/pause-gate.php'; // المتجر موقوف مؤقتًا؟ بلاش تسجيل طلبات جديدة
$cart = cart_items();
if (!$cart['items']) { header('Location: cart.php'); exit; }
// المحافظة بتتحدد في السلة الأول، والشحن بيتحسب عليها
if (empty($_SESSION['gov']) || !isset(shipping_map()[$_SESSION['gov']])) { header('Location: cart.php?nogov=1'); exit; }
$hasPending = false;
foreach ($cart['items'] as $it) { if (!empty($it['custom']) && !empty($it['meta']['pending'])) { $hasPending = true; break; } }
$errors = [];
$allOffers = ship_free($cart['total']);
$fees = shipping_map();
$old = ['name' => '', 'phone' => '', 'phone2' => '', 'address' => '', 'governorate' => (string)$_SESSION['gov'], 'extra' => '', 'pay_method' => 'cod'];
if ($hasPending) $old['pay_method'] = 'cod';
list($codDep, $codDue) = cod_upfront($cart['total'] + ($allOffers ? 0.0 : ($fees[$old['governorate']] ?? 0.0)), $allOffers ? 0.0 : ($fees[$old['governorate']] ?? 0.0));
if ($hasPending) { $codDep = 0.0; $codDue = 0.0; }
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  csrf_check();
  foreach ($old as $k => $v) $old[$k] = trim((string)($_POST[$k] ?? $v));
  if (mb_strlen($old['name']) < 3) $errors[] = L('اكتب اسمك بالكامل.', 'Write your full name.');
  if (!preg_match('/^0?1[0-9]{9}$/', preg_replace('/\s+/', '', $old['phone']))) $errors[] = L('رقم الموبايل غير صحيح (مثال: 01012345678).', 'The phone number is not valid (example: 01012345678).');
  if ($old['phone2'] !== '' && !preg_match('/^0?1[0-9]{9}$/', preg_replace('/\s+/', '', $old['phone2']))) $errors[] = L('الرقم التاني مش صحيح (مثال: 01012345678) أو سيبه فاضي.', 'The second number is not valid (example: 01012345678), or leave it empty.');
  if (mb_strlen($old['address']) < 10) $errors[] = L('اكتب العنوان بالتفصيل.', 'Write the address in detail.');
  if (!in_array($old['governorate'], array_column(GOVS, 0), true)) $errors[] = L('اختار المحافظة.', 'Choose the governorate.');
  else $_SESSION['gov'] = $old['governorate'];
  if (!in_array($old['pay_method'], ['vodafone', 'cod'], true)) $old['pay_method'] = 'cod'; // مفيش دفع مقدم — الافتراضي كاش عند الاستلام
  $ship = $allOffers ? 0.0 : ($fees[$old['governorate']] ?? 0.0);
  $grand = $cart['total'] + $ship;
  list($codDep, $codDue) = cod_upfront($grand, $ship);
  // مفيش أي مبلغ مطلوب قبل الشحن — الباقي كله يتفق عليه على واتساب
  $deposit = 0.0;
  $dueAmt  = $grand;
  // إيصال تحويل فودافون كاش
  $rf = $_FILES['receipt'] ?? null;
  $hasReceipt = $rf && ($rf['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;
  // الإيصال مطلوب في أي حالة فيها تحويل فودافون كاش مقدم: دفع كامل فودافون، أو مقدم شحن مع الدفع عند الاستلام
  // الإيصال اختياري بقى — الطلب بيتسجل من غير أي دفع
  $needsReceipt = false;
  if ($hasReceipt) {
    if (($rf['error'] ?? 0) !== UPLOAD_ERR_OK) $errors[] = L('فشل رفع صورة الإيصال، جرّب تاني.', 'The receipt photo did not upload, try again.');
    elseif ($rf['size'] > 6 * 1024 * 1024) $errors[] = L('صورة الإيصال لازم تكون أقل من 6 ميجا.', 'The receipt photo must be under 6 MB.');
    else {
      $rext = strtolower(pathinfo($rf['name'], PATHINFO_EXTENSION));
      if (!in_array($rext, ['jpg', 'jpeg', 'png', 'webp'], true)) $errors[] = L('صورة الإيصال لازم تكون jpg أو png أو webp.', 'The receipt photo must be jpg, png or webp.');
    }
  }
  // التأكد من الكميات المتاحة قبل إنشاء الطلب
  if (!$errors) {
    foreach ($cart['items'] as $it) {
      if (empty($it['id'])) continue;
      $sk = db()->prepare('SELECT stock, name_ar, name_en FROM products WHERE id=?'); $sk->execute([(int)$it['id']]);
      $row0 = $sk->fetch();
      if ($row0 && (int)$row0['stock'] <= 0) { $errors[] = L('المنتج "', 'The product "') . pname($row0) . L('" خلص. شيله من السلة وجرب تاني.', '" is sold out. Remove it from the cart and try again.'); }
      elseif ($row0 && (int)$it['qty'] > (int)$row0['stock']) { $errors[] = is_en() ? ('Only ' . (int)$row0['stock'] . ' of "' . pname($row0) . '" are available. Adjust the quantity.') : ('الكمية المتاحة من "' . $row0['name_ar'] . '" هي ' . (int)$row0['stock'] . ' بس. عدّل الكمية.'); }
    }
  }
  if (!$errors) {
    $pdo = db(); $pdo->beginTransaction();
    $code = 'E' . date('ymd') . strtoupper(bin2hex(random_bytes(2)));
    $token = bin2hex(random_bytes(12));
    $phone2 = $old['phone2'] !== '' ? preg_replace('/\s+/', '', $old['phone2']) : null;
    $st = $pdo->prepare('INSERT INTO orders (code,token,name,phone,phone2,address,governorate,extra,pay_method,total,shipping,deposit,due,status) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?)');
    $st->execute([$code, $token, $old['name'], preg_replace('/\s+/', '', $old['phone']), $phone2, $old['address'], $old['governorate'], $old['extra'], $old['pay_method'], $grand, $ship, $deposit, $dueAmt, 'new']);
    $oid = (int)$pdo->lastInsertId();
    if ($hasPending) { $pdo->prepare('UPDATE orders SET price_pending=1 WHERE id=?')->execute([$oid]); }
    if ($hasReceipt && !$errors) {
      $rdir = __DIR__ . '/uploads/receipts';
      if (!is_dir($rdir)) { @mkdir($rdir, 0755, true); }
      if (!is_file($rdir . '/.htaccess')) { @file_put_contents($rdir . '/.htaccess', "Require all denied\nDeny from all\n"); }
      $rname = 'rcpt_' . bin2hex(random_bytes(8)) . '.' . $rext;
      if (@move_uploaded_file($rf['tmp_name'], $rdir . '/' . $rname)) {
        $pdo->prepare('UPDATE orders SET receipt_img=? WHERE id=?')->execute([$rname, $oid]);
      }
    }
    $pdo->prepare('INSERT INTO order_events (order_id,status) VALUES (?,?)')->execute([$oid, 'new']);
    $ins = $pdo->prepare('INSERT INTO order_items (order_id,product_id,name,price,qty,note,price_pending) VALUES (?,?,?,?,?,?,?)');
    $dec = $pdo->prepare('UPDATE products SET stock = GREATEST(stock - ?, 0) WHERE id=?');
    foreach ($cart['items'] as $it) {
      $itemNote = null;
      if (!empty($it['custom'])) {
        $m = is_array($it['meta'] ?? null) ? $it['meta'] : [];
        $bits = [];
        if (!empty($m['mix'])) $bits[] = 'نوع برفانك المفضل: ' . $m['mix'];
        if (!empty($m['size'])) $bits[] = 'الحجم: ' . $m['size'];
        $itemNote = $bits ? mb_substr(implode(' — ', $bits), 0, 200) : null;
      }
      $pend = (!empty($it['custom']) && !empty($it['meta']['pending'])) ? 1 : 0;
      $ins->execute([$oid, !empty($it['id']) ? (int)$it['id'] : null, $it['name_ar'], $it['price'], $it['qty'], $itemNote, $pend]);
      if (!empty($it['id'])) $dec->execute([(int)$it['qty'], (int)$it['id']]);
    }
    $pdo->commit();
    cart_set([]);
    header('Location: order.php?id=' . $oid . '&t=' . $token); exit;
  }
}
$pageTitle = L('إتمام الطلب', 'Checkout');
require __DIR__ . '/includes/header.php';
?>
<h1 class="page-title"><?= esc(L('إتمام الطلب', 'Checkout')) ?></h1>
<?php if ($errors): ?><div class="alert" id="errBox" style="border-width:2px"><b style="display:block;margin-bottom:6px">الطلب لسه ماتسجلش — صلّح اللي تحت ده الأول:</b><?php foreach ($errors as $e): ?><div><?= esc($e) ?></div><?php endforeach; ?></div><?php endif; ?>
<form method="post" class="checkout" enctype="multipart/form-data">
  <section class="panel">
    <h2><?= esc(L('بيانات التوصيل', 'Delivery details')) ?></h2>
    <input type="hidden" name="csrf" value="<?= csrf() ?>">
    <label><?= esc(L('الاسم بالكامل', 'Full name')) ?><input name="name" value="<?= esc($old['name']) ?>" required></label>
    <label><?= esc(L('رقم الموبايل', 'Phone number')) ?><input name="phone" value="<?= esc($old['phone']) ?>" inputmode="tel" placeholder="01xxxxxxxxx" required></label>
    <label><?= esc(L('رقم موبايل تاني (اختياري)', 'Second phone number (optional)')) ?><input name="phone2" value="<?= esc($old['phone2']) ?>" inputmode="tel" placeholder="01xxxxxxxxx"></label>
    <label><?= esc(L('المحافظة', 'Governorate')) ?>
      <select name="governorate">
        <?php foreach (GOVS as $g): ?><option value="<?= esc($g[0]) ?>" <?= $old['governorate'] === $g[0] ? 'selected' : '' ?>><?= esc(gov_name($g[0])) ?></option><?php endforeach; ?>
      </select>
    </label>
    <label><?= esc(L('العنوان بالتفصيل', 'Address in detail')) ?><input name="address" value="<?= esc($old['address']) ?>" placeholder="<?= esc(L('الشارع، رقم العمارة، علامة مميزة', 'Street, building number, a landmark')) ?>" required></label>
    <label><?= esc(L('تفاصيل زيادة (اختياري)', 'Extra details (optional)')) ?><textarea name="extra" rows="3" placeholder="<?= esc(L('لو عايز تكتب أي حاجة زيادة، اكتبها هنا', 'Anything else you want to tell us, write it here')) ?>"><?= esc($old['extra']) ?></textarea></label>
  </section>
  <?php if ($hasPending): ?>
  <section class="panel">
    <h2><?= esc(L('الدفع', 'Payment')) ?></h2>
    <div class="note-box" style="background:#fbf3da;border:1px solid #f0e0b8">
      <b style="font-size:1.05rem">مفيش دفع دلوقتي — الطلب مستني تسعير</b>
      <p style="margin:8px 0 0">نوع البرفان اللي كتبته لسه بيتحدد سعره. مش مطلوب منك أي طريقة دفع ولا صورة إيصال دلوقتي. أول ما السعر يبقى جاهز هنبعتهولك على واتساب مع الإجمالي النهائي، وبعدها تختار تدفع فودافون كاش أو كاش للمندوب.</p>
    </div>
    <?php $shipNowP = $allOffers ? 0.0 : ($fees[$old['governorate']] ?? 0.0); ?>
    <div class="sum">
      <div class="sum-row"><span><?= esc(L('المنتجات', 'Products')) ?> <span class="muted small"><?= esc(L('+ سعر البرفان بعد التسعير', '+ the mix price once priced')) ?></span></span><b><?= money($cart['total']) ?></b></div>
      <div class="sum-row"><span><?= esc(L('الشحن', 'Shipping')) ?> (<span id="govNameP"><?= esc(gov_name($old['governorate'])) ?></span>) <span class="muted small"><?= esc(L('— بيتحسب على الإجمالي', '— added to the total')) ?></span></span><b id="shipValP"><?= $allOffers ? esc(L('مجاني', 'Free')) : money($shipNowP) ?></b></div>
      <div class="cart-total"><span><?= esc(L('الإجمالي المبدئي: ', 'Provisional total: ')) ?><b id="grandValP"><?= money($cart['total'] + $shipNowP) ?></b></span><button class="btn primary"><?= esc(L('إرسال الطلب', 'Send the order')) ?></button></div>
      <p class="ship-note" style="color:#8a5a00;font-weight:700;margin-top:10px">ده مش الإجمالي النهائي — سعر البرفان لسه بيتحدد. مصاريف الشحن بتتفق عليها وبتتحول قبل الشحن.</p>
      <?php if ($errors): ?><p class="ship-note" style="color:#8f1d1d;font-weight:700;margin-top:10px">الطلب لسه ماتسجلش — فيه تنبيه بالأحمر فوق الصفحة لازم يتصلّح الأول.</p><?php endif; ?>
    </div>
  </section>
  <?php else: ?>
  <section class="panel">
    <h2><?= esc(L('طريقة الدفع', 'Payment method')) ?></h2>
    <p class="ship-note" style="background:#eef7ee;color:#1f7a45;font-weight:700;margin:0 0 12px"><?= esc(L('مفيش دفع تمن الطلب دلوقتي. بنأكد الطلب معاك على واتساب، ومصاريف الشحن بنتفق عليها وبتتحول قبل ما الطلب يتشحن.', 'No payment for the order itself now. We confirm the order with you on WhatsApp, and the shipping fee is agreed and transferred before the order ships.')) ?></p>
    <label class="radio">
      <input type="radio" name="pay_method" value="cod" <?= $old['pay_method'] === 'cod' ? 'checked' : '' ?>>
      <span><b><?= esc(L('الدفع عند الاستلام', 'Cash on delivery')) ?></b><br><span class="muted small"><?= esc(L('مصاريف الشحن بتتحول قبل ما الطلب يتشحن، والباقي بتدفعه للمندوب لما يوصلك.', 'The shipping fee is transferred before the order ships; the rest you pay the courier on delivery.')) ?></span></span>
    </label>
    <label class="radio">
      <input type="radio" name="pay_method" value="vodafone" <?= $old['pay_method'] === 'vodafone' ? 'checked' : '' ?>>
      <span><b><?= esc(L('تحويل فودافون كاش', 'Vodafone Cash transfer')) ?></b><br><span class="muted small"><?= esc(L('مصاريف الشحن بتتحول الأول، والباقي تحويل أو كاش حسب اللي نتفق عليه. رقم المحفظة بيتبعتلك على واتساب بعد التأكيد.', 'The shipping fee is transferred first; the rest is transfer or cash as we agree. We send the wallet number on WhatsApp after we confirm the order.')) ?></span></span>
    </label>
    <label><?= esc(L('صورة تحويل (اختياري — لو حبيت ترفقها)', 'Transfer photo (optional)')) ?><input type="file" name="receipt" accept="image/*" id="rcptInput"><span class="muted small" id="rcptNote"><?= esc(L('مش مطلوبة عشان الطلب يتسجل. لو رفعتها، بنشوفها مع الطلب.', 'Not needed for the order to go through. If you attach one, we see it with the order.')) ?></span></label>
    <?php $shipNow = $allOffers ? 0.0 : ($fees[$old['governorate']] ?? 0.0); ?>
    <div class="sum">
      <div class="sum-row"><span><?= esc(L('المنتجات', 'Products')) ?></span><b><?= money($cart['total']) ?></b></div>
      <div class="sum-row"><span><?= esc(L('الشحن', 'Shipping')) ?> (<span id="govName"><?= esc(gov_name($old['governorate'])) ?></span>) <span class="muted small"><?= esc(L('— بيتحسب على الإجمالي', '— added to the total')) ?></span></span><b id="shipVal"><?= $allOffers ? esc(L('مجاني', 'Free')) : money($shipNow) ?></b></div>
      <div class="cart-total"><span><?= esc(L('الإجمالي: ', 'Total: ')) ?><b id="grandVal"><?= money($cart['total'] + $shipNow) ?></b></span><button class="btn primary"><?= esc(L('تأكيد الطلب', 'Confirm the order')) ?></button></div>
      <p class="ship-note" id="codNote" style="margin-top:10px;font-weight:700;background:#eef7ee;color:#1f7a45"><?= esc(L('الإجمالي ده شامل الشحن. مصاريف الشحن بتتحول قبل ما الطلب يتشحن، والباقي بتدفعه للمندوب عند الاستلام.', 'This total includes shipping. The shipping fee is transferred before the order ships; the rest you pay the courier on delivery.')) ?></p>
      <?php if ($errors): ?><p class="ship-note" style="color:#8f1d1d;font-weight:700;margin-top:10px">الطلب لسه ماتسجلش — فيه تنبيه بالأحمر فوق الصفحة لازم يتصلّح الأول، وبعدها اضغط «تأكيد الطلب» تاني.</p><?php endif; ?>
    </div>
    <?php if ($allOffers): ?><p class="ship-note free"><?= esc(L('الشحن مجاني — إجمالي المنتجات فوق ', 'Shipping is free — the products total is above ')) ?><?= money(free_ship_threshold()) ?>.</p><?php endif; ?>
  </section>
  <?php endif; ?>
</form>
<script>
(function () {
  var fees = <?= json_encode(array_reduce(GOVS, function ($c, $g) use ($fees) { $c[$g[0]] = ['name' => gov_name($g[0]), 'fee' => $fees[$g[0]] ?? 0]; return $c; }, []), JSON_UNESCAPED_UNICODE) ?>;
  var allOffers = <?= $allOffers ? 'true' : 'false' ?>;
  var pendingOrder = <?= $hasPending ? 'true' : 'false' ?>;
  var items = <?= json_encode((float)$cart['total']) ?>;

  var sel = document.querySelector('select[name="governorate"]');
  if (!sel) return;
  var selP = document.getElementById('grandValP');
  if (selP) {
    var shipP = document.getElementById('shipValP'), totP = selP;
    var prods = <?= json_encode((float)$cart['total']) ?>;
    var CURP = <?= json_encode(is_en() ? ' EGP' : ' ج.م') ?>, FREEP = <?= json_encode(L('مجاني', 'Free')) ?>;
    var freeP = <?= $allOffers ? 'true' : 'false' ?>;
    var updP = function () {
      var r = fees[sel.value] || { name: '', fee: 0 };
      var s2 = freeP ? 0 : r.fee;
      document.getElementById('govNameP').textContent = r.name;
      shipP.textContent = freeP ? FREEP : s2.toFixed(2) + CURP;
      totP.textContent = (prods + s2).toFixed(2) + CURP;
    };
    sel.addEventListener('change', updP);
    updP();
    return;
  }
  var CUR = <?= json_encode(is_en() ? ' EGP' : ' ج.م') ?>, FREE = <?= json_encode(L('مجاني', 'Free')) ?>;
  var CODT = <?= json_encode(L('الإجمالي شامل الشحن (__). مصاريف الشحن بتتحول قبل ما الطلب يتشحن، والباقي بتدفعه للمندوب عند الاستلام.', 'This total includes shipping (__). The shipping fee is transferred before the order ships; the rest you pay the courier on delivery.'), JSON_UNESCAPED_UNICODE) ?>;
  function fmt(n) { return n.toFixed(2) + CUR; }
  function isCod0() { var r = document.querySelector('input[name="pay_method"]:checked'); return r && r.value === 'cod'; }
  function upd() {
    if (!document.getElementById('grandVal')) return;
    var row = fees[sel.value] || { name: '', fee: 0 };
    var ship = allOffers ? 0 : row.fee;
    var grand = items + ship;
    document.getElementById('govName').textContent = row.name;
    document.getElementById('shipVal').textContent = allOffers ? FREE : fmt(ship);
    document.getElementById('grandVal').textContent = fmt(grand);
    var note = document.getElementById('codNote');
    if (note) {
      var shipTxt = allOffers ? FREE : fmt(ship);
      note.style.display = isCod0() ? '' : 'none';
      note.textContent = CODT.replace('__', shipTxt);
    }
    // مفيش مقدم ولا باقي في الملخص — الإجمالي بس
  }
  sel.addEventListener('change', upd);
  var radios = document.querySelectorAll('input[name="pay_method"]');
  for (var i = 0; i < radios.length; i++) radios[i].addEventListener('change', upd);
  upd();
})();
</script>
<?php require __DIR__ . '/includes/footer.php'; ?>
<script>
(function () {
  var eb = document.getElementById('errBox');
  if (eb) { try { eb.scrollIntoView({ block: 'center' }); } catch (e) { window.scrollTo(0, 0); } }
})();
</script>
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
