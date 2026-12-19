<?php
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/lang.php';
start_session();
$pageTitle = L('استبدال / استرجاع', 'Exchange / Return');
$errors = [];
$order = null; $items = []; $products = [];
$ident = trim((string)($_REQUEST['ident'] ?? ''));
$step = 'identify';

function exchange_find_order(string $ident): ?array {
  $ident = trim($ident);
  if ($ident === '') return null;
  if (preg_match('/^[0-9+\s\-]+$/', $ident)) {
    $last = substr(norm_phone($ident), -9);
    if ($last === '') return null;
    $st = db()->prepare("SELECT * FROM orders WHERE REPLACE(REPLACE(phone,' ',''),'-','') LIKE ? ORDER BY id DESC LIMIT 1");
    $st->execute(['%' . $last]);
    $o = $st->fetch();
    return $o ?: null;
  }
  $st = db()->prepare('SELECT * FROM orders WHERE code=? LIMIT 1');
  $st->execute([strtoupper($ident)]);
  $o = $st->fetch();
  return $o ?: null;
}

function exchange_rate_ok(): bool {
  $ip = substr((string)($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45);
  $st = db()->prepare('SELECT COUNT(*) c FROM exchange_tries WHERE ip=? AND created_at > DATE_SUB(NOW(), INTERVAL 15 MINUTE)');
  $st->execute([$ip]);
  return ((int)($st->fetch()['c'] ?? 0)) < 8;
}
function exchange_rate_hit(): void {
  $ip = substr((string)($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45);
  db()->prepare('INSERT INTO exchange_tries (ip) VALUES (?)')->execute([$ip]);
}

if ($ident !== '') {
  if (!exchange_rate_ok()) {
    $errors[] = L('محاولات كتير من نفس الجهاز. استنى ربع ساعة وجرب تاني.', 'Too many attempts from this device. Wait 15 minutes and try again.');
  } else {
    $order = exchange_find_order($ident);
    if (!$order) {
      exchange_rate_hit();
      $errors[] = L('مفيش طلب بالكود أو الرقم ده. راجع رقم الطلب أو رقم الموبايل اللي طلبت بيه.', 'No order matches that code or phone number. Check the order number or the phone you ordered with.');
    } elseif ($order['status'] === 'cancelled') {
      $errors[] = L('الطلب ده ملغي، فمينفعش يتعمل له استبدال. كلمنا على واتساب لو محتاج مساعدة.', 'This order is cancelled, so it cannot be exchanged. Message us on WhatsApp if you need help.');
      $order = null;
    } else {
      $st = db()->prepare('SELECT oi.*, p.name_en AS name_en FROM order_items oi LEFT JOIN products p ON p.id=oi.product_id WHERE oi.order_id=? ORDER BY oi.id');
      $st->execute([$order['id']]);
      $items = $st->fetchAll();
      $products = db()->query('SELECT id,name_ar,name_en,price FROM products WHERE is_active=1 ORDER BY name_ar')->fetchAll();
      $step = 'form';
    }
  }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'submit') {
  csrf_check();
  $oid = (int)($_POST['order_id'] ?? 0);
  $st = db()->prepare('SELECT * FROM orders WHERE id=?'); $st->execute([$oid]); $order = $st->fetch();
  if (!$order) { $errors[] = L('الطلب مش موجود.', 'Order not found.'); $step = 'identify'; }
  else {
    $st = db()->prepare('SELECT oi.*, p.name_en AS name_en FROM order_items oi LEFT JOIN products p ON p.id=oi.product_id WHERE oi.order_id=? ORDER BY oi.id'); $st->execute([$oid]); $items = $st->fetchAll();
    $products = db()->query('SELECT id,name_ar,name_en,price FROM products WHERE is_active=1 ORDER BY name_ar')->fetchAll();
    $step = 'form';
    $itemId = (int)($_POST['item_id'] ?? 0);
    $repId = (int)($_POST['replacement_id'] ?? 0);
    $note = trim((string)($_POST['note'] ?? ''));
    $ourFault = false;
    $item = null;
    foreach ($items as $it) { if ((int)$it['id'] === $itemId) $item = $it; }
    if (!$item) $errors[] = L('اختار القطعة اللي عايز تستبدلها.', 'Choose the item you want to exchange.');
    $rep = null;
    foreach ($products as $p) { if ((int)$p['id'] === $repId) $rep = $p; }
    if (!$rep) $errors[] = L('اختار المنتج البديل.', 'Choose the replacement product.');
    if (mb_strlen($note) < 10) $errors[] = L('اكتب سبب الاستبدال بتفصيل أكتر.', 'Describe the reason for the exchange in more detail.');
    $saved = [];
    if (!$errors) {
      $files = $_FILES['photos'] ?? null;
      $cnt = 0;
      if ($files && isset($files['name']) && is_array($files['name'])) {
        for ($i = 0; $i < count($files['name']); $i++) {
          if (($files['error'][$i] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) continue;
          if ($files['error'][$i] !== UPLOAD_ERR_OK) { $errors[] = L('فشل رفع الصور، جرّب تاني.', 'The photos did not upload, try again.'); break; }
          if ($files['size'][$i] > 6 * 1024 * 1024) { $errors[] = L('كل صورة لازم تكون أقل من 6 ميجا.', 'Each photo must be under 6 MB.'); break; }
          $ext = strtolower(pathinfo($files['name'][$i], PATHINFO_EXTENSION));
          if (!in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true)) { $errors[] = L('الصور لازم تكون jpg أو png أو webp.', 'Photos must be jpg, png or webp.'); break; }
          $cnt++;
          if ($cnt > 4) { $errors[] = L('أقصى عدد صور 4.', 'Maximum 4 photos.'); break; }
          $nm = 'ret_' . bin2hex(random_bytes(8)) . '.' . $ext;
          $dir = __DIR__ . '/uploads/returns';
          if (!is_dir($dir)) { @mkdir($dir, 0755, true); }
          if (!is_file($dir . '/.htaccess')) { @file_put_contents($dir . '/.htaccess', "Require all denied\nDeny from all\n"); }
          if (!@move_uploaded_file($files['tmp_name'][$i], $dir . '/' . $nm)) { $errors[] = L('فشل حفظ الصور.', 'Saving the photos failed.'); break; }
          $saved[] = $nm;
        }
      }
      if (!$errors && count($saved) < 1) $errors[] = L('لازم ترفع صورة واحدة على الأقل للقطعة في حالتها الحالية.', 'Upload at least one photo of the item in its current condition.');
    }
    if ($errors) { foreach ($saved as $s) @unlink(__DIR__ . '/uploads/returns/' . $s); }
    else {
      $b = exchange_breakdown((float)$item['price'], (float)$rep['price'], (float)($order['shipping'] ?? 0), $ourFault);
      $reqNo = 'R' . date('ymd') . strtoupper(bin2hex(random_bytes(2)));
      db()->prepare('INSERT INTO return_requests (req_no, order_id, code, name, phone, product, reason, images, status, item_id, replacement_id, replacement_name, our_fault, diff_amount, ship_amount, total_due) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)')
        ->execute([$reqNo, $order['id'], $order['code'], $order['name'], $order['phone'], $item['name'], $note, json_encode($saved, JSON_UNESCAPED_UNICODE), 'review', $itemId, $repId, $rep['name_ar'], $ourFault ? 1 : 0, $b['diff'], $b['ship'], $b['total']]);
      $rid = (int)db()->lastInsertId();
      db()->prepare('INSERT INTO return_events (req_id, status) VALUES (?,?)')->execute([$rid, 'review']);
      header('Location: exchange-track.php?code=' . urlencode($reqNo) . '&phone=' . urlencode(norm_phone($order['phone'])) . '&new=1'); exit;
    }
  }
}
require __DIR__ . '/includes/header.php';
?>
<h1 class="page-title"><?= esc(L('استبدال / استرجاع', 'Exchange / Return')) ?></h1>
<?php if ($errors): ?>
  <div class="note-box" style="border-color:#f0c0c0;background:#fdf3f3">
    <?php foreach ($errors as $e): ?><p style="margin:4px 0"><?= esc($e) ?></p><?php endforeach; ?>
  </div>
<?php endif; ?>

<?php if ($step === 'identify'): ?>
<div class="panel">
  <p class="muted small"><?= esc(L('الاستبدال متاح خلال 14 يوم من استلام الطلب. اكتب رقم الموبايل أو رقم الطلب عشان نطلعلك طلبك.', 'Exchanges are available within 14 days of receiving your order. Enter your phone number or order number and we will pull up your order.')) ?></p>
  <form method="post">
    <input type="hidden" name="csrf" value="<?= csrf() ?>">
    <label><?= esc(L('رقم الموبايل أو رقم الطلب', 'Phone number or order number')) ?><input name="ident" value="<?= esc($ident) ?>" placeholder="<?= esc(L('01xxxxxxxxx أو E26121...', '01xxxxxxxxx or E26121...')) ?>" required></label>
    <button class="btn primary"><?= esc(L('اعرض طلبي', 'Show my order')) ?></button>
  </form>
</div>
<?php else: ?>
<div class="panel">
  <p><b><?= esc(L('طلب', 'Order')) ?> <?= esc($order['code']) ?></b> · <?= esc($order['name']) ?> · <?= esc(fmt_dt($order['created_at'])) ?></p>
  <form method="post" enctype="multipart/form-data" id="exForm">
    <input type="hidden" name="csrf" value="<?= csrf() ?>">
    <input type="hidden" name="action" value="submit">
    <input type="hidden" name="order_id" value="<?= (int)$order['id'] ?>">
    <label><?= esc(L('القطعة اللي عايز تستبدلها', 'The item you want to exchange')) ?>
      <select name="item_id" id="itemSel" required>
        <option value=""><?= esc(L('اختار القطعة', 'Choose the item')) ?></option>
        <?php foreach ($items as $it): ?>
          <option value="<?= (int)$it['id'] ?>" data-price="<?= esc(number_format((float)$it['price'], 2, '.', '')) ?>"><?= esc(item_name($it)) ?> — <?= money($it['price']) ?></option>
        <?php endforeach; ?>
      </select>
    </label>
    <label><?= esc(L('المنتج البديل', 'Replacement product')) ?>
      <select name="replacement_id" id="repSel" required>
        <option value=""><?= esc(L('اختار البديل', 'Choose the replacement')) ?></option>
        <?php foreach ($products as $p): ?>
          <option value="<?= (int)$p['id'] ?>" data-price="<?= esc(number_format((float)$p['price'], 2, '.', '')) ?>"><?= esc(pname($p)) ?> — <?= money($p['price']) ?></option>
        <?php endforeach; ?>
      </select>
    </label>
    <label><?= esc(L('صور القطعة في حالتها الحالية (من 1 لـ 4 صور، jpg/png/webp)', 'Photos of the item in its current condition (1 to 4 photos, jpg/png/webp)')) ?><input type="file" name="photos[]" accept="image/*" multiple required></label>
    <label><?= esc(L('ملاحظات', 'Notes')) ?><textarea name="note" rows="4" required placeholder="<?= esc(L('اكتب المشكلة أو سبب الاستبدال بالتفصيل', 'Describe the problem or the reason for the exchange in detail')) ?>"></textarea></label>

    <div class="pay-num" id="exCalc" style="display:none">
      <span class="muted small" style="display:block"><?= esc(L('حساب فرق السعر', 'Price difference')) ?></span>
      <div class="small" id="exLines" style="margin-top:6px"></div>
      <b id="exTotal" style="display:block;margin-top:8px"></b>
      <span class="muted small"><?= esc(L('تقديري — بيتأكد بعد المراجعة، ولو العيب من عندنا الشحن بيبقى علينا.', 'Estimated — confirmed after review. If the fault is ours, we cover the shipping.')) ?></span>
    </div>
    <button class="btn primary"><?= esc(L('إرسال طلب الاستبدال', 'Send the exchange request')) ?></button>
  </form>
</div>
<script>
(function () {
  var ship = <?= json_encode((float)($order['shipping'] ?? 0)) ?>;
  var i = document.getElementById('itemSel'), r = document.getElementById('repSel'),
      box = document.getElementById('exCalc'),
      lines = document.getElementById('exLines'), tot = document.getElementById('exTotal');
  var CUR = <?= json_encode(is_en() ? ' EGP' : ' ج.م') ?>,
      TXT_DIFF = <?= json_encode(L('فرق السعر: ', 'Price difference: ')) ?>,
      TXT_CRED = <?= json_encode(L('رصيد لك ', 'Credit for you ')) ?>,
      TXT_SHIP = <?= json_encode(L('الشحن: ', 'Shipping: ')) ?>,
      TXT_DUE = <?= json_encode(L('المطلوب دفعه: ', 'Amount due: ')) ?>,
      TXT_CRED2 = <?= json_encode(L('رصيد لك: ', 'Credit for you: ')) ?>,
      TXT_NONE = <?= json_encode(L('مفيش مبلغ مطلوب', 'No payment required')) ?>;
  function fmt(n) { return n.toFixed(2) + CUR; }
  function calc() {
    var ip = parseFloat(i.value ? i.options[i.selectedIndex].getAttribute('data-price') : '');
    var rp = parseFloat(r.value ? r.options[r.selectedIndex].getAttribute('data-price') : '');
    if (isNaN(ip) || isNaN(rp)) { box.style.display = 'none'; return; }
    var diff = rp - ip;
    var sh = ship;
    var total = diff + sh;
    var html = '<div>' + TXT_DIFF + (diff >= 0 ? fmt(diff) : TXT_CRED + fmt(-diff)) + '</div>';
    html += '<div>' + TXT_SHIP + fmt(sh) + '</div>';
    lines.innerHTML = html;
    tot.textContent = total > 0 ? (TXT_DUE + fmt(total)) : (total < 0 ? (TXT_CRED2 + fmt(-total)) : TXT_NONE);
    box.style.display = 'block';
  }
  i.addEventListener('change', calc); r.addEventListener('change', calc);
})();
</script>
<?php endif; ?>
<?php require __DIR__ . '/includes/footer.php'; ?>
