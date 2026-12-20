<?php
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/lang.php';
start_session();
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  csrf_check();
  $action = $_POST['action'] ?? '';
  if ($action === 'add') {
    $pr = isset($_POST['price']) && $_POST['price'] !== '' ? (float)$_POST['price'] : null;
    $pid0 = (int)($_POST['id'] ?? 0);
    $q0 = max(1, (int)($_POST['qty'] ?? 1));
    $sp = db()->prepare('SELECT stock FROM products WHERE id=?'); $sp->execute([$pid0]);
    $sk = (int)($sp->fetch()['stock'] ?? 1);
    if ($sk > 0) { if ($q0 > $sk) $q0 = $sk; cart_add($pid0, $q0, $pr); }
  }
  if ($action === 'remove') cart_remove((string)($_POST['key'] ?? ''));
  if ($action === 'qty') cart_set_qty((string)($_POST['key'] ?? ''), (int)($_POST['qty'] ?? 0));
  if ($action === 'gov') {
    $g = (string)($_POST['gov'] ?? '');
    if ($g !== '' && isset(shipping_map()[$g])) { $_SESSION['gov'] = $g; }
    elseif ($g === '') { unset($_SESSION['gov']); }
  }
  header('Location: cart.php'); exit;
}
$pageTitle = t('cart_title');
require __DIR__ . '/includes/header.php';
$cart = cart_items();
$hasPending = false;
foreach ($cart['items'] as $it) { if (!empty($it['custom']) && !empty($it['meta']['pending'])) { $hasPending = true; break; } }
?>
<h1 class="page-title">سلة الشراء</h1>
<?php if (!$cart['items']): ?>
  <p class="muted"><?= esc(t('cart_empty')) ?> <a class="ulink" href="index.php"><?= esc(t('continue')) ?></a></p>
<?php else: ?>
<?php
$fees = shipping_map();
$govKey = (string)($_SESSION['gov'] ?? '');
if ($govKey !== '' && !isset($fees[$govKey])) $govKey = '';
$thr = free_ship_threshold();
$freeShip = ship_free($cart['total']);
$shipFee = $govKey !== '' ? (float)$fees[$govKey] : null;
$shipNow = $freeShip ? 0.0 : ($shipFee ?? 0.0);
$grandNow = $cart['total'] + $shipNow;
?>
<?php if (!empty($_GET['nogov'])): ?>
  <div class="alert" id="errBox" style="border-width:2px"><b>اختار المحافظة الأول</b> — الشحن بيتحسب على المحافظة، وبعدها تكمّل الطلب.</div>
<?php endif; ?>
<div class="panel">
  <h2 style="margin-top:0">المحافظة</h2>
  <p class="muted small" style="margin:-6px 0 10px">اختار محافظتك الأول عشان نحسب الشحن، وبعدها كمّل الطلب.</p>
  <form method="post" style="display:flex;gap:10px;flex-wrap:wrap;align-items:end;margin:0 0 14px">
    <input type="hidden" name="csrf" value="<?= csrf() ?>">
    <input type="hidden" name="action" value="gov">
    <label style="flex:1 1 240px;font-weight:700">محافظتك
      <select name="gov" id="cartGov" onchange="this.form.submit()" style="width:100%;padding:11px 12px;border:1px solid var(--line);border-radius:12px;font:inherit;background:#fff">
        <option value="">— اختار المحافظة —</option>
        <?php foreach (GOVS as $g): ?><option value="<?= esc($g[0]) ?>"<?= $govKey === $g[0] ? ' selected' : '' ?>><?= esc(gov_name($g[0])) ?> — <?= money($fees[$g[0]] ?? 0) ?></option><?php endforeach; ?>
      </select>
    </label>
    <button class="btn">حفظ المحافظة</button>
  </form>
  <?php if ($govKey !== ''): ?>
    <p class="ship-note free" style="margin:0 0 14px">الشحن لمحافظة <?= esc(gov_name($govKey)) ?>: <b><?= $freeShip ? 'مجاني' : money($shipFee) ?></b></p>
  <?php endif; ?>
  <table class="table cards">
    <thead><tr><th><?= esc(L('المنتج','Product')) ?></th><th><?= esc(t('price')) ?></th><th><?= esc(L('الكمية','Qty')) ?></th><th><?= esc(t('total')) ?></th><th></th></tr></thead>
    <tbody>
    <?php foreach ($cart['items'] as $it): ?>
      <tr>
        <td data-label="<?= esc(L('المنتج','Product')) ?>" class="cell-name">
          <?php if (!empty($it['custom'])): ?>
            <b><?= esc($it['name_ar']) ?></b>
            <?php $mm = is_array($it['meta'] ?? null) ? $it['meta'] : []; $bits = []; if (!empty($mm['mix'])) $bits[] = 'نوع برفانك المفضل: ' . $mm['mix']; if (!empty($mm['size'])) $bits[] = 'الحجم: ' . $mm['size']; ?>
            <?php if ($bits): ?><div class="muted small"><?= esc(implode(' — ', $bits)) ?></div><?php endif; ?>
          <?php else: ?>
            <a class="ulink" href="product.php?id=<?= (int)$it['id'] ?>"><?= esc($it['name_ar']) ?></a>
          <?php endif; ?>
        </td>
        <td data-label="<?= esc(t('price')) ?>"><?= (!empty($it['meta']['pending']) ? '<span class="muted">مستني تسعير</span>' : money($it['price'])) ?></td>
        <td data-label="<?= esc(L('الكمية','Qty')) ?>" class="cell-qty">
          <form method="post" class="inline">
            <input type="hidden" name="csrf" value="<?= csrf() ?>">
            <input type="hidden" name="action" value="qty">
            <input type="hidden" name="key" value="<?= esc($it['key']) ?>">
            <input type="number" name="qty" value="<?= (int)$it['qty'] ?>" min="0" max="20">
            <button class="btn sm">تحديث</button>
          </form>
        </td>
        <td data-label="<?= esc(t('total')) ?>"><b><?= (!empty($it['meta']['pending']) ? '<span class="muted">—</span>' : money($it['line'])) ?></b></td>
        <td class="cell-actions">
          <form method="post">
            <input type="hidden" name="csrf" value="<?= csrf() ?>">
            <input type="hidden" name="action" value="remove">
            <input type="hidden" name="key" value="<?= esc($it['key']) ?>">
            <button class="btn sm danger">حذف</button>
          </form>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  <div class="sum">
    <div class="sum-row"><span><?= esc(t('subtotal')) ?></span><b><?= money($cart['total']) ?></b></div>
    <div class="sum-row"><span><?= esc(t('shipping')) ?></span><b><?= $govKey === '' ? esc(L('اختار المحافظة','Choose your governorate')) : ($freeShip ? esc(L('مجاني','Free')) : money($shipFee)) ?></b></div>
    <?php if ($govKey !== ''): ?>
      <div class="sum-row"><span><?= esc(L('المحافظة','Governorate')) ?></span><b><?= esc(gov_name($govKey)) ?></b></div>
    <?php endif; ?>
  </div>
  <?php if ($freeShip): ?>
    <p class="ship-note free">الشحن مجاني — طلبك فوق <?= money($thr) ?>.</p>
  <?php endif; ?>
  <?php if ($hasPending): ?>
    <p class="ship-note" style="background:#fbf3da;border:1px solid #f0e0b8"><b>لسه ماتسجلش أي أوردر.</b> السطر اللي فوق مستني تسعير — لازم تضغط «<?= esc(t('checkout')) ?>» وتكمّل بياناتك، وبعدها الطلب يظهر في الأدمن «مستني تسعير» والمتجر يحط السعر، والعميل يشوف الإجمالي ويدفع. مفيش دفع دلوقتي.</p>
  <?php endif; ?>
  <div class="cart-total">
    <span><?= esc(t('total')) ?>: <b><?= money($grandNow) ?></b></span>
    <?php if ($govKey === ''): ?>
      <span class="btn primary" style="opacity:.55;cursor:not-allowed"><?= esc(t('checkout')) ?></span>
    <?php else: ?>
      <a class="btn primary" href="checkout.php"><?= esc(t('checkout')) ?></a>
    <?php endif; ?>
  </div>
  <?php if ($govKey === ''): ?>
    <p class="ship-note" style="color:#8f1d1d;font-weight:700;margin-top:10px">اختار المحافظة من فوق الأول — الشحن بيتحسب عليها، ومش هينفع تكمّل الطلب من غيرها.</p>
  <?php endif; ?>
</div>
<?php endif; ?>
<?php require __DIR__ . '/includes/footer.php'; ?>
