<?php
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/functions.php';
$pageTitle = 'اتصل بنا';
require __DIR__ . '/includes/header.php';
?>
<h1 class="page-title">اتصل بنا</h1>
<div class="panel">
  <p>أسرع طريقة للتواصل معانا هي واتساب: <b><a class="ulink" href="https://wa.me/<?= esc(wa_num()) ?>" target="_blank" rel="noopener"><?= esc(wa_display()) ?></a></b></p>
  <p>مواعيد الرد: يوميًا من 10 صباحًا لـ 12 بالليل.</p>
  <p>لو عندك سؤال عن طلب موجود، اكتب رقم الطلب في الرسالة عشان نقدر نساعدك أسرع، أو تابع الطلب بنفسك من <a class="ulink" href="track.php">صفحة تتبع الطلب</a>.</p>
  <p>للدفع بفودافون كاش: <b><?= esc(setting('vodafone', '01016324674')) ?></b></p>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
