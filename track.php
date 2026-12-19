<?php
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/functions.php';
start_session();

$code = trim((string)($_REQUEST['code'] ?? ''));
$phone = trim((string)($_REQUEST['phone'] ?? ''));
$order = null; $err = ''; $items = []; $events = []; $cancelled = !empty($_GET['cancelled']);

// إلغاء الطلب من العميل — مسموح بس وهو قيد التنفيذ
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'cancel') {
  csrf_check();
  $st = db()->prepare('SELECT * FROM orders WHERE code=?'); $st->execute([$code]);
  $c = $st->fetch();
  if (!$c || norm_phone($c['phone']) !== norm_phone($phone)) {
    $err = 'مفيش طلب بالكود والرقم دول.';
  } elseif ($c['status'] !== 'processing') {
    $err = 'مينفعش تلغي الطلب دلوقتي — حالته اتغيرت لـ "' . status_label($c['status']) . '". كلّمنا على واتساب لو محتاج مساعدة.';
    $order = $c;
    $it = db()->prepare('SELECT * FROM order_items WHERE order_id=?'); $it->execute([$c['id']]); $items = $it->fetchAll();
    $events = order_events((int)$c['id']);
  } else {
    order_set_status((int)$c['id'], 'cancelled');
    header('Location: track.php?code=' . urlencode($code) . '&phone=' . urlencode($phone) . '&cancelled=1'); exit;
  }
}

if ($code !== '' && $phone !== '') {
  $ip = substr((string)($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45);
  $st = db()->prepare('SELECT COUNT(*) c FROM track_tries WHERE ip=? AND created_at > DATE_SUB(NOW(), INTERVAL 15 MINUTE)');
  $st->execute([$ip]); $tries = (int)$st->fetch()['c'];
  if ($tries >= 5) {
    $err = 'محاولات كتير على نفس الجهاز. استنى ربع ساعة وجرب تاني.';
  } else {
    $st = db()->prepare('SELECT * FROM orders WHERE code=?'); $st->execute([$code]);
    $o = $st->fetch();
    $np = norm_phone($phone);
    if ($o && $np !== '' && norm_phone($o['phone']) === $np) {
      $order = $o;
      $it = db()->prepare('SELECT * FROM order_items WHERE order_id=?'); $it->execute([$o['id']]); $items = $it->fetchAll();
      $events = order_events((int)$o['id']);
      if (!$events) $events = [['status' => 'processing', 'created_at' => $o['created_at']]];
    } else {
      db()->prepare('INSERT INTO track_tries (ip) VALUES (?)')->execute([$ip]);
      if (random_int(1, 20) === 1) db()->exec('DELETE FROM track_tries WHERE created_at < DATE_SUB(NOW(), INTERVAL 1 DAY)');
      $err = 'مفيش طلب بالكود والرقم دول. اتأكد من رقم الطلب ورقم الموبايل اللي طلبت بيه.';
    }
  }
}
$pageTitle = t('track_title');
require __DIR__ . '/includes/header.php';
?>
<h1 class="page-title"><?= esc(t('track_title')) ?></h1>

<?php if ($order): $cur = $order['status']; ?>
  <?php if ($err): ?><div class="alert"><?= esc($err) ?></div><?php endif; ?>
  <div class="panel">
    <p class="muted small" style="margin:0 0 6px"><?= esc(L('حالة الطلب','Order status')) ?></p>
    <h2 style="margin:0 0 4px"><span class="badge <?= esc($cur) ?>"><?= esc(slabel($cur)) ?></span></h2>
    <p class="muted"><?= esc(L('رقم الطلب','Order')) ?> <b><?= esc($order['code']) ?></b> · <?= esc(date('d/m/Y', strtotime($order['created_at']))) ?></p>
    <ul class="tl">
      <?php $lastIdx = count($events) - 1; foreach ($events as $i => $ev): ?>
        <li class="on <?= $i === $lastIdx ? 'now' : '' ?>">
          <div class="tl-t"><?= esc(slabel($ev['status'])) ?></div>
          <div class="tl-d"><?= esc(fmt_dt($ev['created_at'])) ?></div>
        </li>
      <?php endforeach; ?>
    </ul>
    <p style="margin:12px 0 0"><a class="btn sm" href="exchange.php?ident=<?= urlencode($order['code']) ?>"><?= esc(L('استبدال قطعة من الطلب','Exchange an item from this order')) ?></a> <span class="muted small">لو القطعة فيها مشكلة، ابدأ طلب استبدال من هنا.</span></p>
    <?php if ($cur === 'processing'): ?>
      <form method="post" class="cancel-form" onsubmit="return confirm('متأكد إنك عايز تلغي الطلب؟')">
        <input type="hidden" name="csrf" value="<?= csrf() ?>">
        <input type="hidden" name="action" value="cancel">
        <input type="hidden" name="code" value="<?= esc($order['code']) ?>">
        <input type="hidden" name="phone" value="<?= esc($order['phone']) ?>">
        <button class="btn sm danger"><?= esc(L('إلغاء الطلب','Cancel order')) ?></button>
      </form>
      <p class="muted small" style="margin:8px 0 0">تقدر تلغي الطلب طول ما هو قيد التنفيذ. بعد الشحن مينفعش يتلغي.</p>
    <?php endif; ?>
  </div>
  <?php if ($cancelled || $cur === 'cancelled'): ?>
    <div class="note-box" style="background:#f7f7f7">
      <b><?= esc(L('الطلب ملغي','Order cancelled')) ?></b>
      <p style="margin:6px 0 0">تم إلغاء الطلب <?= esc($order['code']) ?> ومش هيتشحن. لو حبيت تطلب تاني، المنتجات موجودة على الموقع.</p>
      <p style="margin:8px 0 0"><a class="btn sm" href="index.php"><?= esc(t('continue')) ?></a></p>
    </div>
  <?php endif; ?>

  <?php if (!empty($order['label_img']) || !empty($order['product_img'])): ?>
    <div class="panel">
      <h2>صور الشحنة</h2>
      <div class="photos">
        <?php if (!empty($order['label_img'])): ?>
          <figure><a href="uploads/<?= esc(rawurlencode($order['label_img'])) ?>" target="_blank" rel="noopener"><img src="uploads/<?= esc(rawurlencode($order['label_img'])) ?>" alt="صورة بوليصة الشحن"></a><figcaption>صورة بوليصة الشحن</figcaption></figure>
        <?php endif; ?>
        <?php if (!empty($order['product_img'])): ?>
          <figure><a href="uploads/<?= esc(rawurlencode($order['product_img'])) ?>" target="_blank" rel="noopener"><img src="uploads/<?= esc(rawurlencode($order['product_img'])) ?>" alt="صورة المنتج قبل الشحن"></a><figcaption>صورة المنتج قبل الشحن</figcaption></figure>
        <?php endif; ?>
      </div>
    </div>
  <?php elseif ($cur === 'processing'): ?>
    <div class="panel"><p class="muted">صور البوليصة والمنتج بتظهر هنا بعد شحن الطلب.</p></div>
  <?php endif; ?>

  <div class="panel">
    <h2>تفاصيل الطلب</h2>
    <table class="table">
      <thead><tr><th>المنتج</th><th>الكمية</th><th>الإجمالي</th></tr></thead>
      <tbody>
        <?php foreach ($items as $it): ?>
          <tr><td><?= esc($it['name']) ?></td><td><?= (int)$it['qty'] ?></td><td><?= money($it['price'] * $it['qty']) ?></td></tr>
        <?php endforeach; ?>
      </tbody>
    </table>
    <div class="sum">
      <div class="sum-row"><span>المنتجات</span><b><?= money($order['total'] - (float)$order['shipping']) ?></b></div>
      <div class="sum-row"><span>الشحن</span><b><?= (float)$order['shipping'] > 0 ? money($order['shipping']) : 'مجاني' ?></b></div>
      <div class="cart-total"><span>الإجمالي: <b><?= money($order['total']) ?></b></span></div>
    </div>
    <p>الاسم: <b><?= esc($order['name']) ?></b></p>
    <p>المحافظة: <b><?= esc(gov_name($order['governorate'])) ?></b></p>
    <p>العنوان: <b><?= esc($order['address']) ?></b></p>
    <p>الدفع: <b><?= $order['pay_method'] === 'vodafone' ? 'فودافون كاش' : 'كاش عند الاستلام' ?></b></p>
    <?php if ($order['pay_method'] === 'cod' && (float)$order['deposit'] > 0): ?>
      <p class="muted small">مقدم الشحن <?= money($order['deposit']) ?> · الباقي عند الاستلام <?= money($order['due']) ?></p>
    <?php endif; ?>
  </div>
<?php else: ?>
  <div class="panel">
    <p class="muted">اكتب رقم الطلب ورقم الموبايل اللي طلبت بيه عشان تشوف حالة طلبك.</p>
    <?php if ($err): ?><div class="alert"><?= esc($err) ?></div><?php endif; ?>
    <form method="post" class="track-form">
      <label>رقم الطلب<input name="code" value="<?= esc($code) ?>" placeholder="E261219ABC" required></label>
      <label>رقم الموبايل<input name="phone" value="<?= esc($phone) ?>" inputmode="tel" placeholder="01xxxxxxxxx" required></label>
      <button class="btn primary">اعرض الطلب</button>
    </form>
  </div>
<?php endif; ?>
<?php require __DIR__ . '/includes/footer.php'; ?>
