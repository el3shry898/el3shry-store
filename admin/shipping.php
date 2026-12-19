<?php
$active = 'shipping'; $title = 'الشحن';
require __DIR__ . '/includes/auth.php';
$a = require_admin();
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  csrf_check();
  $fees = $_POST['fee'] ?? [];
  $ins = db()->prepare('INSERT INTO shipping_fees (governorate,fee) VALUES (?,?) ON DUPLICATE KEY UPDATE fee=VALUES(fee)');
  foreach (GOVS as $g) {
    if (!isset($fees[$g[0]])) continue;
    $ins->execute([$g[0], max(0, (float)$fees[$g[0]])]);
  }
  header('Location: shipping.php?saved=1'); exit;
}
require __DIR__ . '/includes/header.php';
$map = shipping_map();
?>
<?php if (!empty($_GET['saved'])): ?><div class="alert" style="background:#ecfdf5;border-color:#a7f3d0;color:#065f46">تم حفظ مصاريف الشحن.</div><?php endif; ?>
<div class="panel">
  <h2>مصاريف الشحن لكل محافظة</h2>
  <p class="muted small">المبلغ ده بيتضاف على إجمالي الطلب حسب المحافظة اللي العميل بيختارها في إتمام الطلب. لو الطلب كله منتجات عليها عرض، الشحن بيبقى مجاني تلقائيًا.</p>
  <form method="post">
    <input type="hidden" name="csrf" value="<?= csrf() ?>">
    <div class="ship-grid">
      <?php foreach (GOVS as $g): ?>
        <label><?= esc($g[1]) ?><input type="number" step="1" min="0" inputmode="numeric" name="fee[<?= esc($g[0]) ?>]" value="<?= (int)round($map[$g[0]] ?? 0) ?>"></label>
      <?php endforeach; ?>
    </div>
    <div class="row-actions"><button class="btn primary">حفظ مصاريف الشحن</button></div>
  </form>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
