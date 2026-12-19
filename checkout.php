<?php
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/functions.php';
start_session();
$cart = cart_items();
if (!$cart['items']) { header('Location: cart.php'); exit; }
$errors = [];
$allOffers = ship_free($cart['total']);
$fees = shipping_map();
$old = ['name' => '', 'phone' => '', 'phone2' => '', 'address' => '', 'governorate' => 'cairo', 'extra' => '', 'pay_method' => 'vodafone'];
list($codDep, $codDue) = cod_upfront($cart['total'] + ($allOffers ? 0.0 : ($fees[$old['governorate']] ?? 0.0)), $allOffers ? 0.0 : ($fees[$old['governorate']] ?? 0.0));
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  csrf_check();
  foreach ($old as $k => $v) $old[$k] = trim((string)($_POST[$k] ?? $v));
  if (mb_strlen($old['name']) < 3) $errors[] = 'اكتب اسمك بالكامل.';
  if (!preg_match('/^0?1[0-9]{9}$/', preg_replace('/\s+/', '', $old['phone']))) $errors[] = 'رقم الموبايل غير صحيح (مثال: 01012345678).';
  if ($old['phone2'] !== '' && !preg_match('/^0?1[0-9]{9}$/', preg_replace('/\s+/', '', $old['phone2']))) $errors[] = 'الرقم التاني مش صحيح (مثال: 01012345678) أو سيبه فاضي.';
  if (mb_strlen($old['address']) < 10) $errors[] = 'اكتب العنوان بالتفصيل.';
  if (!in_array($old['governorate'], array_column(GOVS, 0), true)) $errors[] = 'اختار المحافظة.';
  if (!in_array($old['pay_method'], ['vodafone', 'cod'], true)) $errors[] = 'اختار طريقة الدفع.';
  $ship = $allOffers ? 0.0 : ($fees[$old['governorate']] ?? 0.0);
  $grand = $cart['total'] + $ship;
  list($codDep, $codDue) = cod_upfront($grand, $ship);
  $deposit = $old['pay_method'] === 'cod' ? $codDep : 0.0;
  $dueAmt  = $old['pay_method'] === 'cod' ? $codDue : 0.0;
  // إيصال تحويل فودافون كاش
  $rf = $_FILES['receipt'] ?? null;
  $hasReceipt = $rf && ($rf['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;
  if ($old['pay_method'] === 'vodafone' && !$hasReceipt) $errors[] = 'ارفع صورة إيصال تحويل فودافون كاش.';
  if ($hasReceipt) {
    if (($rf['error'] ?? 0) !== UPLOAD_ERR_OK) $errors[] = 'فشل رفع صورة الإيصال، جرّب تاني.';
    elseif ($rf['size'] > 6 * 1024 * 1024) $errors[] = 'صورة الإيصال لازم تكون أقل من 6 ميجا.';
    else {
      $rext = strtolower(pathinfo($rf['name'], PATHINFO_EXTENSION));
      if (!in_array($rext, ['jpg', 'jpeg', 'png', 'webp'], true)) $errors[] = 'صورة الإيصال لازم تكون jpg أو png أو webp.';
    }
  }
  // التأكد من الكميات المتاحة قبل إنشاء الطلب
  if (!$errors) {
    foreach ($cart['items'] as $it) {
      $sk = db()->prepare('SELECT stock, name_ar FROM products WHERE id=?'); $sk->execute([(int)$it['id']]);
      $row0 = $sk->fetch();
      if ($row0 && (int)$row0['stock'] <= 0) { $errors[] = 'المنتج "' . $row0['name_ar'] . '" خلص. شيله من السلة وجرب تاني.'; }
      elseif ($row0 && (int)$it['qty'] > (int)$row0['stock']) { $errors[] = 'الكمية المتاحة من "' . $row0['name_ar'] . '" هي ' . (int)$row0['stock'] . ' بس. عدّل الكمية.'; }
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
    $ins = $pdo->prepare('INSERT INTO order_items (order_id,product_id,name,price,qty) VALUES (?,?,?,?,?)');
    $dec = $pdo->prepare('UPDATE products SET stock = GREATEST(stock - ?, 0) WHERE id=?');
    foreach ($cart['items'] as $it) {
      $ins->execute([$oid, $it['id'], $it['name_ar'], $it['price'], $it['qty']]);
      $dec->execute([(int)$it['qty'], (int)$it['id']]);
    }
    $pdo->commit();
    cart_set([]);
    header('Location: order.php?id=' . $oid . '&t=' . $token); exit;
  }
}
$pageTitle = 'إتمام الطلب';
require __DIR__ . '/includes/header.php';
?>
<h1 class="page-title">إتمام الطلب</h1>
<?php if ($errors): ?><div class="alert"><?php foreach ($errors as $e): ?><div><?= esc($e) ?></div><?php endforeach; ?></div><?php endif; ?>
<form method="post" class="checkout" enctype="multipart/form-data">
  <section class="panel">
    <h2>بيانات التوصيل</h2>
    <input type="hidden" name="csrf" value="<?= csrf() ?>">
    <label>الاسم بالكامل<input name="name" value="<?= esc($old['name']) ?>" required></label>
    <label>رقم الموبايل<input name="phone" value="<?= esc($old['phone']) ?>" inputmode="tel" placeholder="01xxxxxxxxx" required></label>
    <label>رقم موبايل تاني (اختياري)<input name="phone2" value="<?= esc($old['phone2']) ?>" inputmode="tel" placeholder="01xxxxxxxxx"></label>
    <label>المحافظة
      <select name="governorate">
        <?php foreach (GOVS as $g): ?><option value="<?= esc($g[0]) ?>" <?= $old['governorate'] === $g[0] ? 'selected' : '' ?>><?= esc($g[1]) ?></option><?php endforeach; ?>
      </select>
    </label>
    <label>العنوان بالتفصيل<input name="address" value="<?= esc($old['address']) ?>" placeholder="الشارع، رقم العمارة، علامة مميزة" required></label>
    <label>تفاصيل زيادة (اختياري)<textarea name="extra" rows="3" placeholder="لو عايز تكتب أي حاجة زيادة، اكتبها هنا"><?= esc($old['extra']) ?></textarea></label>
  </section>
  <section class="panel">
    <h2>طريقة الدفع</h2>
    <label class="radio">
      <input type="radio" name="pay_method" value="vodafone" <?= $old['pay_method'] === 'vodafone' ? 'checked' : '' ?>>
      <span><b>فودافون كاش</b><br><span class="muted small">حوّل المبلغ على الرقم اللي تحت وابعتلنا صورة التحويل على واتساب بعد تأكيد الطلب.</span>
        <span class="pay-num"><span class="muted small" style="display:block">رقم فودافون كاش</span><b dir="ltr" style="display:block;font-size:1.35rem;letter-spacing:.5px;margin-top:2px"><?= esc(setting('vodafone')) ?></b><button type="button" class="btn sm copy-num" data-copy="<?= esc(setting('vodafone')) ?>" style="margin-top:8px">كوبي</button></span>
      </span>
    </label>
    <label class="radio">
      <input type="radio" name="pay_method" value="cod" <?= $old['pay_method'] === 'cod' ? 'checked' : '' ?>>
      <span><b>الدفع عند الاستلام</b><br><span class="muted small">بتدفع مصاريف الشحن مقدم على فودافون كاش <?= esc(setting('vodafone')) ?>، والباقي كاش للمندوب عند التسليم.</span></span>
    </label>
    <label>صورة إيصال التحويل (مطلوبة لو اخترت فودافون كاش)<input type="file" name="receipt" accept="image/*" id="rcptInput"><span class="muted small" id="rcptNote">لو الدفع فودافون كاش، ارفع صورة التحويل عشان نأكد الطلب بسرعة. لو الدفع عند الاستلام مش لازم.</span></label>
    <?php $shipNow = $allOffers ? 0.0 : ($fees[$old['governorate']] ?? 0.0); ?>
    <div class="sum">
      <div class="sum-row"><span>المنتجات</span><b><?= money($cart['total']) ?></b></div>
      <div class="sum-row"><span>الشحن (<span id="govName"><?= esc(gov_name($old['governorate'])) ?></span>)</span><b id="shipVal"><?= $allOffers ? 'مجاني' : money($shipNow) ?></b></div>
      <div class="sum-row cod-only" id="depRow" style="<?= $old['pay_method'] === 'cod' ? '' : 'display:none' ?>"><span>مقدم الشحن (فودافون كاش)</span><b id="depVal"><?= money($codDep) ?></b></div>
      <div class="sum-row cod-only" id="dueRow" style="<?= $old['pay_method'] === 'cod' ? '' : 'display:none' ?>"><span>الباقي عند الاستلام</span><b id="dueVal"><?= money($codDue) ?></b></div>
      <div class="cart-total"><span>الإجمالي: <b id="grandVal"><?= money($cart['total'] + $shipNow) ?></b></span><button class="btn primary">تأكيد الطلب</button></div>
    </div>
    <p class="ship-note" id="codFreeNote" style="<?= ($old['pay_method'] === 'cod' && $allOffers) ? '' : 'display:none' ?>">الشحن مجاني على الطلب ده، فمفيش مقدم — هتدفع الإجمالي كاش للمندوب عند التسليم.</p>
    <?php if ($allOffers): ?><p class="ship-note free">الشحن مجاني — إجمالي المنتجات فوق <?= money(free_ship_threshold()) ?>.</p><?php endif; ?>
  </section>
</form>
<script>
(function () {
  var fees = <?= json_encode(array_reduce(GOVS, function ($c, $g) use ($fees) { $c[$g[0]] = ['name' => $g[1], 'fee' => $fees[$g[0]] ?? 0]; return $c; }, []), JSON_UNESCAPED_UNICODE) ?>;
  var allOffers = <?= $allOffers ? 'true' : 'false' ?>;
  var items = <?= json_encode((float)$cart['total']) ?>;

  var sel = document.querySelector('select[name="governorate"]');
  if (!sel) return;
  function fmt(n) { return n.toFixed(2) + ' ج.م'; }
  function isCod0() { var r = document.querySelector('input[name="pay_method"]:checked'); return r && r.value === 'cod'; }
  function upd() {
    var row = fees[sel.value] || { name: '', fee: 0 };
    var ship = allOffers ? 0 : row.fee;
    var grand = items + ship;
    document.getElementById('govName').textContent = row.name;
    document.getElementById('shipVal').textContent = allOffers ? 'مجاني' : fmt(ship);
    document.getElementById('grandVal').textContent = fmt(grand);
    var dep = ship;
    document.getElementById('depVal').textContent = fmt(dep);
    document.getElementById('dueVal').textContent = fmt(grand - dep);
    var note = document.getElementById('codFreeNote');
    if (note) note.style.display = (isCod0() && ship === 0) ? '' : 'none';
    var isCod = isCod0();
    document.getElementById('depRow').style.display = isCod ? '' : 'none';
    document.getElementById('dueRow').style.display = isCod ? '' : 'none';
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
