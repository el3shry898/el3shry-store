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
<div class="panel">
  <table class="table">
    <thead><tr><th><?= esc(L('المنتج','Product')) ?></th><th><?= esc(t('price')) ?></th><th><?= esc(L('الكمية','Qty')) ?></th><th><?= esc(t('total')) ?></th><th></th></tr></thead>
    <tbody>
    <?php foreach ($cart['items'] as $it): ?>
      <tr>
        <td>
          <?php if (!empty($it['custom'])): ?>
            <b><?= esc($it['name_ar']) ?></b>
            <?php $mm = is_array($it['meta'] ?? null) ? $it['meta'] : []; $bits = []; if (!empty($mm['mix'])) $bits[] = 'الخلطة: ' . $mm['mix']; if (!empty($mm['size'])) $bits[] = 'الحجم: ' . $mm['size']; ?>
            <?php if ($bits): ?><div class="muted small"><?= esc(implode(' — ', $bits)) ?></div><?php endif; ?>
          <?php else: ?>
            <a class="ulink" href="product.php?id=<?= (int)$it['id'] ?>"><?= esc($it['name_ar']) ?></a>
          <?php endif; ?>
        </td>
        <td><?= (!empty($it['meta']['pending']) ? '<span class="muted">مستني تسعير</span>' : money($it['price'])) ?></td>
        <td>
          <form method="post" class="inline">
            <input type="hidden" name="csrf" value="<?= csrf() ?>">
            <input type="hidden" name="action" value="qty">
            <input type="hidden" name="key" value="<?= esc($it['key']) ?>">
            <input type="number" name="qty" value="<?= (int)$it['qty'] ?>" min="0" max="20">
            <button class="btn sm">تحديث</button>
          </form>
        </td>
        <td><b><?= (!empty($it['meta']['pending']) ? '<span class="muted">—</span>' : money($it['line'])) ?></b></td>
        <td>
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
  <?php $freeShip = ship_free($cart['total']); $fees = shipping_map(); $thr = free_ship_threshold(); ?>
  <div class="sum">
    <div class="sum-row"><span><?= esc(t('subtotal')) ?></span><b><?= money($cart['total']) ?></b></div>
    <div class="sum-row"><span><?= esc(t('shipping')) ?></span><b><?= $freeShip ? esc(L('مجاني','Free')) : esc(L('حسب المحافظة','By governorate')) ?></b></div>
  </div>
  <?php if ($freeShip): ?>
    <p class="ship-note free">الشحن مجاني — طلبك فوق <?= money($thr) ?>.</p>
  <?php elseif ($fees): ?>
    <p class="ship-note">الشحن بيتحدد حسب المحافظة في صفحة إتمام الطلب — من <?= money(min($fees)) ?> لـ <?= money(max($fees)) ?>. والشحن مجاني لو إجمالي المنتجات وصل <?= money($thr) ?>.</p>
  <?php endif; ?>
  <?php if ($hasPending): ?>
    <p class="ship-note">في سطر في السلة مستني تسعير — بنجهّز الخلطة وبنحدد سعرها، والسعر بيتضاف على الطلب. مش محتاج تدفع حاجة دلوقتي، وهنبعتهولك أول ما يبقى جاهز.</p>
  <?php endif; ?>
  <div class="cart-total">
    <span><?= esc(t('total')) ?>: <b><?= money($cart['total']) ?></b></span>
    <a class="btn primary" href="checkout-preview.php"><?= esc(t('checkout')) ?></a>
  </div>
</div>
<?php endif; ?>
<?php require __DIR__ . '/includes/footer.php'; ?>
