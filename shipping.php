<?php
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/functions.php';
$pageTitle = 'الشحن والتوصيل';
require __DIR__ . '/includes/header.php';
?>
<h1 class="page-title">الشحن والتوصيل</h1>
<div class="panel">
  <p>بنشحن لكل محافظات مصر (<?= count(GOVS) ?> محافظة). مصاريف الشحن بتتحدد حسب المحافظة وبتظهر في صفحة الطلب قبل التأكيد.</p>
  <p><b>الشحن مجاني</b> على الطلبات اللي إجمالي منتجاتها <?= money(free_ship_threshold()) ?> أو أكتر.</p>
  <h2>مصاريف الشحن</h2>
  <table class="table">
    <thead><tr><th>المحافظة</th><th>مصاريف الشحن</th></tr></thead>
    <tbody>
    <?php $__fees = shipping_map(); foreach (GOVS as $__g): ?>
      <tr><td><?= esc($__g[1]) ?></td><td><?= money($__fees[$__g[0]] ?? 0) ?></td></tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  <h2>الدفع عند الاستلام</h2>
  <p>لو اخترت الدفع عند الاستلام، بتدفع مصاريف الشحن بس مقدم على فودافون كاش <b><?= esc(setting('vodafone', '01016324674')) ?></b>، والباقي بتدفعه كاش للمندوب وقت التسليم. لو الشحن مجاني على طلبك، مفيش أي مبلغ مقدم.</p>
  <h2>متابعة الطلب</h2>
  <p>بعد الشحن، تقدر تشوف حالة الطلب وصورة البوليصة وصورة المنتج من <a class="ulink" href="track.php">صفحة تتبع الطلب</a> برقم الطلب ورقم الموبايل.</p>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
