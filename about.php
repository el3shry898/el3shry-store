<?php
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/functions.php';
$pageTitle = 'من نحن';
require __DIR__ . '/includes/header.php';
?>
<h1 class="page-title">من نحن</h1>
<div class="panel">
  <p>El3shry Store متجر مصري بنبيع فيه ساعات، إكسسوارات، ذهب، محافظ ورفايف، والأسعار كلها بالجنيه المصري.</p>
  <p>بنختار القطع ونراجعها قبل الشحن، وبنشحن لكل محافظات مصر (27 محافظة). الدفع إما كاش عند الاستلام أو فودافون كاش، والشحن مجاني على الطلبات اللي إجمالي منتجاتها <?= money(free_ship_threshold()) ?> أو أكتر.</p>
  <p>بعد ما الطلب يتشحن، بتظهرلك في صفحة تتبع الطلب صورة بوليصة الشحن وصورة المنتج قبل الشحن، وتقدر تتابع حالة الطلب في أي وقت برقم الطلب ورقم الموبايل.</p>
  <p>أي استفسار: <a class="ulink" href="https://wa.me/<?= esc(wa_num()) ?>" target="_blank" rel="noopener">واتساب <?= esc(wa_display()) ?></a></p>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
