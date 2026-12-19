<?php
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/functions.php';
start_session();
$cart = cart_items();
if (!$cart['items']) { header('Location: cart.php'); exit; }
$errors = [];
$old = ['name' => '', 'phone' => '', 'phone2' => '', 'address' => '', 'governorate' => 'cairo', 'extra' => '', 'pay_method' => 'vodafone'];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  csrf_check();
  foreach ($old as $k => $v) $old[$k] = trim((string)($_POST[$k] ?? $v));
  if (mb_strlen($old['name']) < 3) $errors[] = 'اكتب اسمك بالكامل.';
  if (!preg_match('/^0?1[0-9]{9}$/', preg_replace('/\s+/', '', $old['phone']))) $errors[] = 'رقم الموبايل غير صحيح (مثال: 01012345678).';
  if ($old['phone2'] !== '' && !preg_match('/^0?1[0-9]{9}$/', preg_replace('/\s+/', '', $old['phone2']))) $errors[] = 'الرقم التاني مش صحيح (مثال: 01012345678) أو سيبه فاضي.';
  if (mb_strlen($old['address']) < 10) $errors[] = 'اكتب العنوان بالتفصيل.';
  if (!in_array($old['governorate'], array_column(GOVS, 0), true)) $errors[] = 'اختار المحافظة.';
  if (!in_array($old['pay_method'], ['vodafone', 'cod'], true)) $errors[] = 'اختار طريقة الدفع.';
  if (!$errors) {
    $pdo = db(); $pdo->beginTransaction();
    $code = 'E' . date('ymd') . strtoupper(bin2hex(random_bytes(2)));
    $token = bin2hex(random_bytes(12));
    $phone2 = $old['phone2'] !== '' ? preg_replace('/\s+/', '', $old['phone2']) : null;
    $st = $pdo->prepare('INSERT INTO orders (code,token,name,phone,phone2,address,governorate,extra,pay_method,total) VALUES (?,?,?,?,?,?,?,?,?,?)');
    $st->execute([$code, $token, $old['name'], preg_replace('/\s+/', '', $old['phone']), $phone2, $old['address'], $old['governorate'], $old['extra'], $old['pay_method'], $cart['total']]);
    $oid = (int)$pdo->lastInsertId();
    $ins = $pdo->prepare('INSERT INTO order_items (order_id,product_id,name,price,qty) VALUES (?,?,?,?,?)');
    foreach ($cart['items'] as $it) $ins->execute([$oid, $it['id'], $it['name_ar'], $it['price'], $it['qty']]);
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
<form method="post" class="checkout">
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
      <span><b>فودافون كاش</b><br><span class="muted small">حوّل المبلغ على <?= esc(setting('vodafone')) ?> وابعتلنا صورة التحويل على واتساب بعد تأكيد الطلب.</span></span>
    </label>
    <label class="radio">
      <input type="radio" name="pay_method" value="cod" <?= $old['pay_method'] === 'cod' ? 'checked' : '' ?>>
      <span><b>الدفع عند الاستلام</b><br><span class="muted small"><?= esc(setting('shipping_note')) ?></span></span>
    </label>
    <div class="cart-total"><span>الإجمالي: <b><?= money($cart['total']) ?></b></span><button class="btn primary">تأكيد الطلب</button></div>
  </section>
</form>
<?php require __DIR__ . '/includes/footer.php'; ?>
