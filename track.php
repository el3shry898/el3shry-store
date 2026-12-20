<?php
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/lang.php';
start_session();

$code = trim((string)($_REQUEST['code'] ?? ''));
$phone = trim((string)($_REQUEST['phone'] ?? ''));
$order = null; $orders = []; $err = ''; $items = []; $events = [];
$cancelled = !empty($_GET['cancelled']);
$masked = false;
$isAdmin = !empty($_SESSION['admin']);

// حد لمحاولات البحث من نفس الجهاز
function track_tries_left(): int {
  $ip = substr((string)($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45);
  $st = db()->prepare('SELECT COUNT(*) c FROM track_tries WHERE ip=? AND created_at > DATE_SUB(NOW(), INTERVAL 15 MINUTE)');
  $st->execute([$ip]);
  return 5 - (int)$st->fetch()['c'];
}
function track_fail(): void {
  $ip = substr((string)($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45);
  db()->prepare('INSERT INTO track_tries (ip) VALUES (?)')->execute([$ip]);
  if (random_int(1, 20) === 1) db()->exec('DELETE FROM track_tries WHERE created_at < DATE_SUB(NOW(), INTERVAL 1 DAY)');
}
// إخفاء البيانات الشخصية لما العميل يدخل رقم الطلب لوحده
function mask_phone(string $p): string {
  $d = preg_replace('/\D/', '', $p);
  if ($d === '') return '—';
  return str_repeat('•', max(0, strlen($d) - 3)) . substr($d, -3);
}
function mask_name(string $n): string {
  $n = trim($n);
  if ($n === '') return '—';
  $first = function_exists('mb_substr') ? mb_substr($n, 0, 1) : substr($n, 0, 1);
  return $first . '•••';
}
function track_fill(array $o, bool $masked): array {
  $it = db()->prepare('SELECT * FROM order_items WHERE order_id=?'); $it->execute([$o['id']]);
  $ev = order_events((int)$o['id']);
  if (!$ev) $ev = [['status' => 'processing', 'created_at' => $o['created_at']]];
  return [$it->fetchAll(), $ev];
}

// إلغاء أو رفض الطلب من العميل — بكود الطلب + رقم الموبايل بس
if ($_SERVER['REQUEST_METHOD'] === 'POST' && in_array((string)($_POST['action'] ?? ''), ['cancel', 'refuse'], true)) {
  csrf_check();
  $act = (string)$_POST['action'];
  $st = db()->prepare('SELECT * FROM orders WHERE code=?'); $st->execute([$code]);
  $c = $st->fetch();
  if (!$c || norm_phone($c['phone']) !== norm_phone($phone)) {
    $err = L('مفيش طلب بالكود والرقم دول.', 'No order matches that code and phone number.');
  } elseif (!in_array($c['status'], ['new', 'processing'], true)) {
    $err = L('مينفعش تغيّر الطلب دلوقتي — حالته اتغيرت لـ "', 'You cannot change this order now — its status changed to "') . slabel($c['status']) . L('". كلّمنا على واتساب لو محتاج مساعدة.', '". Message us on WhatsApp if you need help.');
    $order = $c;
    list($items, $events) = track_fill($c, false);
  } elseif ($act === 'refuse' && (int)($c['price_pending'] ?? 0) === 1) {
    $err = L('السعر لسه ماتحددش — تقدر تلغي الطلب دلوقتي، وبعد ما يوصلك السعر تقدر ترفضه.', 'The price has not been set yet — you can cancel now, and refuse once the price arrives.');
    $order = $c;
    list($items, $events) = track_fill($c, false);
  } else {
    if ($act === 'refuse') { db()->prepare('UPDATE orders SET refused=1 WHERE id=?')->execute([(int)$c['id']]); }
    order_set_status((int)$c['id'], 'cancelled', $act === 'refuse' ? 'العميل رفض السعر' : 'العميل لغى الطلب من صفحة التتبع');
    header('Location: track.php?code=' . urlencode($code) . '&phone=' . urlencode($phone) . ($act === 'refuse' ? '&refused=1' : '&cancelled=1')); exit;
  }
}

// دفع مقدم الشحن: العميل بيحوّل فودافون كاش ويرفع صورة التحويل، وبعدها الطلب يتأكد
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'pay_deposit') {
  csrf_check();
  $st = db()->prepare('SELECT * FROM orders WHERE code=?'); $st->execute([$code]);
  $c = $st->fetch();
  if (!$c || norm_phone($c['phone']) !== norm_phone($phone)) {
    $err = L('مفيش طلب بالكود والرقم دول.', 'No order matches that code and phone number.');
  } elseif ((int)($c['price_pending'] ?? 0) === 1) {
    $err = L('السعر لسه ماتحددش — استنى رسالة السعر الأول.', 'The price is not set yet — wait for the price message first.');
  } elseif (!in_array($c['status'], ['new', 'processing'], true)) {
    $err = L('الطلب مش في حالة تسمح بالدفع دلوقتي. كلّمنا على واتساب.', 'This order cannot take a payment now. Message us on WhatsApp.');
  } else {
    $rf = $_FILES['receipt'] ?? null;
    if (!$rf || ($rf['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
      $err = L('ارفع صورة إيصال التحويل.', 'Upload the transfer receipt photo.');
      $order = $c; list($items, $events) = track_fill($c, false);
    } elseif ($rf['error'] !== UPLOAD_ERR_OK) {
      $err = L('فشل رفع الصورة، جرّب تاني.', 'The upload failed, try again.');
      $order = $c; list($items, $events) = track_fill($c, false);
    } elseif ($rf['size'] > 6 * 1024 * 1024) {
      $err = L('الصورة لازم تكون أقل من 6 ميجا.', 'The photo must be under 6 MB.');
      $order = $c; list($items, $events) = track_fill($c, false);
    } else {
      $ext = strtolower(pathinfo((string)$rf['name'], PATHINFO_EXTENSION));
      if (!in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true)) {
        $err = L('الصورة لازم تكون jpg أو png أو webp.', 'The photo must be jpg, png or webp.');
        $order = $c; list($items, $events) = track_fill($c, false);
      } else {
        $dir = __DIR__ . '/uploads/receipts';
        if (!is_dir($dir)) { @mkdir($dir, 0755, true); }
        if (!is_file($dir . '/.htaccess')) { @file_put_contents($dir . '/.htaccess', "Require all denied\nDeny from all\n"); }
        $rname = 'rcpt_' . bin2hex(random_bytes(8)) . '.' . $ext;
        if (@move_uploaded_file($rf['tmp_name'], $dir . '/' . $rname)) {
          $total = (float)$c['total']; $ship = (float)$c['shipping'];
          $dep = $c['pay_method'] === 'cod' ? round(min($ship, $total), 2) : 0.0;
          $due = $c['pay_method'] === 'cod' ? round($total - $dep, 2) : 0.0;
          db()->prepare('UPDATE orders SET receipt_img=?, deposit=?, due=? WHERE id=?')->execute([$rname, $dep, $due, (int)$c['id']]);
          order_set_status((int)$c['id'], 'processing');
          header('Location: track.php?code=' . urlencode($code) . '&phone=' . urlencode($phone) . '&paid=1#complete'); exit;
        }
        $err = L('فشل حفظ الصورة، جرّب تاني.', 'Saving the photo failed, try again.');
        $order = $c; list($items, $events) = track_fill($c, false);
      }
    }
  }
}

if ($code !== '' || $phone !== '') {
  if (track_tries_left() <= 0) {
    $err = L('محاولات كتير على نفس الجهاز. استنى ربع ساعة وجرب تاني.', 'Too many tries from this device. Wait 15 minutes and try again.');
  } elseif ($code !== '' && $phone !== '') {
    // الاتنين: الطلب كامل بكل تفاصيله
    $st = db()->prepare('SELECT * FROM orders WHERE code=?'); $st->execute([$code]);
    $o = $st->fetch();
    $np = norm_phone($phone);
    if ($o && $np !== '' && norm_phone($o['phone']) === $np) {
      $order = $o;
      list($items, $events) = track_fill($o, false);
    } else {
      track_fail();
      $err = L('مفيش طلب بالكود والرقم دول. اتأكد من رقم الطلب ورقم الموبايل اللي طلبت بيه.', 'No order matches that code and phone number. Check both and try again.');
    }
  } elseif ($phone !== '') {
    // رقم الموبايل لوحده: كل طلبات العميل ده
    $np = norm_phone($phone);
    if (strlen($np) < 8) {
      $err = L('رقم الموبايل مش كامل. اكتب الرقم اللي طلبت بيه.', 'That phone number looks incomplete. Enter the number you ordered with.');
    } else {
      $st = db()->prepare("SELECT * FROM orders WHERE RIGHT(REPLACE(REPLACE(REPLACE(phone,' ',''),'-',''),'+',''),10)=? ORDER BY id DESC");
      $st->execute([$np]);
      $found = [];
      foreach ($st->fetchAll() as $o) if (norm_phone((string)$o['phone']) === $np) $found[] = $o;
      if (count($found) === 1) {
        $order = $found[0];
        list($items, $events) = track_fill($order, false);
      } elseif (count($found) > 1) {
        $orders = $found;
      } else {
        track_fail();
        $err = L('مفيش طلبات بالرقم ده. اتأكد من رقم الموبايل اللي طلبت بيه.', 'No orders found with that number. Check the phone number you ordered with.');
      }
    }
  } else {
    // كود الطلب لوحده: الحالة والتايم لاين بس، من غير بيانات شخصية
    $st = db()->prepare('SELECT * FROM orders WHERE code=?'); $st->execute([$code]);
    $o = $st->fetch();
    if ($o) {
      $order = $o;
      $masked = !$isAdmin;
      list($items, $events) = track_fill($o, $masked);
    } else {
      track_fail();
      $err = L('مفيش طلب بالكود ده. اتأكد من رقم الطلب.', 'No order found with that code. Check the order number.');
    }
  }
}

$pageTitle = t('track_title');
require __DIR__ . '/includes/header.php';
?>
<h1 class="page-title"><?= esc(t('track_title')) ?></h1>
<?php if ($isAdmin): ?>
  <div class="note-box" style="background:#eef1f7;border-color:#d6dded;margin:0 0 14px">
    <b><?= esc(L('عرض الأدمن', 'Admin view')) ?></b>
    <p class="muted small" style="margin:6px 0 0"><?= esc(L('انت داخل بحساب الأدمن، فالبيانات كلها ظاهرة كاملة (الاسم والعنوان والموبايل). ده مش الشكل اللي العميل بيشوفه — العميل بكود الطلب لوحده بيشوف الحالة والتايم لاين بس.', 'You are signed in as admin, so all details are shown in full (name, address, phone). This is not what a customer sees — with the order code alone a customer only sees the status and timeline.')) ?></p>
  </div>
<?php endif; ?>

<?php if ($orders): ?>
  <div class="panel">
    <p class="muted" style="margin:0 0 10px"><?= esc(L('عندك', 'You have')) ?> <b><?= count($orders) ?></b> <?= esc(L('طلب بالرقم ده. اختار الطلب اللي عايز تشوفه:', 'orders with this number. Pick one to open:')) ?></p>
    <div class="track-list">
      <?php foreach ($orders as $o): ?>
        <a class="track-item" href="track.php?code=<?= esc(urlencode($o['code'])) ?>&phone=<?= esc(urlencode($phone)) ?>">
          <span class="track-item-main">
            <b><?= esc($o['code']) ?></b>
            <span class="muted small"><?= esc(date('d/m/Y', strtotime($o['created_at']))) ?></span>
          </span>
          <span class="badge <?= esc($o['status']) ?>"><?= esc(slabel($o['status'])) ?></span>
          <span class="price"><?= money($o['total']) ?></span>
        </a>
      <?php endforeach; ?>
    </div>
    <p class="muted small" style="margin:12px 0 0"><?= esc(L('لو الطلب مش موجود هنا، جرّب رقم موبايل تاني أو اكتب كود الطلب لوحده.', 'If your order is not here, try another phone number or enter the order code on its own.')) ?></p>
  </div>
<?php elseif ($order): $cur = $order['status'];
  $pendingPrice = (int)($order['price_pending'] ?? 0);
  $wasPriced = !empty($order['priced_at']);
  $wasRefused = !empty($order['refused']);
  $hasReceipt = !empty($order['receipt_img']);
  $depNeeded = $order['pay_method'] === 'cod' ? round(min((float)$order['shipping'], (float)$order['total']), 2) : round((float)$order['total'], 2);
  $canPay = (!$pendingPrice && $wasPriced && !$hasReceipt && in_array($cur, ['new', 'processing'], true));
?>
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
    <?php if ($masked): ?>
      <div class="note-box" style="background:#fffaf0;border-color:#eadfbf;margin-top:12px">
        <b><?= esc(L('بياناتك الشخصية مخفية', 'Your personal details are hidden')) ?></b>
        <p class="muted small" style="margin:6px 0 10px"><?= esc(L('انت بتشوف حالة الطلب بس. عشان تشوف عنوان الشحن ورقم الموبايل كاملين، اكتب رقم الموبايل اللي طلبت بيه.', 'You are seeing the order status only. To see the delivery address and full phone number, enter the phone number you ordered with.')) ?></p>
        <form method="post" class="track-form" style="margin:0">
          <input type="hidden" name="code" value="<?= esc($order['code']) ?>">
          <label><?= esc(L('رقم الموبايل','Phone number')) ?><input name="phone" inputmode="tel" placeholder="01xxxxxxxxx" required></label>
          <button class="btn primary sm"><?= esc(L('اعرض بياناتي','Show my details')) ?></button>
        </form>
      </div>
    <?php else: ?>
      <p style="margin:12px 0 0"><a class="btn sm" href="exchange.php?ident=<?= urlencode($order['code']) ?>"><?= esc(L('استبدال قطعة من الطلب','Exchange an item from this order')) ?></a> <span class="muted small"><?= esc(L('لو القطعة فيها مشكلة، ابدأ طلب استبدال من هنا.', 'If something is wrong with an item, start an exchange from here.')) ?></span></p>
      <?php if (in_array($cur, ['new', 'processing'], true)): ?>
        <?php if ($wasPriced && !$pendingPrice): ?>
          <form method="post" class="cancel-form" onsubmit="return confirm('<?= esc(L('متأكد إنك عايز ترفض الطلب؟ السعر مش عاجبك؟', 'Are you sure you want to refuse the order?')) ?>')">
            <input type="hidden" name="csrf" value="<?= csrf() ?>">
            <input type="hidden" name="action" value="refuse">
            <input type="hidden" name="code" value="<?= esc($order['code']) ?>">
            <input type="hidden" name="phone" value="<?= esc($order['phone']) ?>">
            <button class="btn sm danger"><?= esc(L('ارفض الطلب','Refuse the order')) ?></button>
          </form>
          <p class="muted small" style="margin:8px 0 0"><?= esc(L('لو السعر مش عاجبك، ارفض الطلب وهيتلغي ومش هتدفع أي حاجة.', 'If the price does not suit you, refuse the order: it gets cancelled and you pay nothing.')) ?></p>
        <?php endif; ?>
        <form method="post" class="cancel-form" onsubmit="return confirm('<?= esc(L('متأكد إنك عايز تلغي الطلب؟', 'Are you sure you want to cancel the order?')) ?>')">
          <input type="hidden" name="csrf" value="<?= csrf() ?>">
          <input type="hidden" name="action" value="cancel">
          <input type="hidden" name="code" value="<?= esc($order['code']) ?>">
          <input type="hidden" name="phone" value="<?= esc($order['phone']) ?>">
          <button class="btn sm danger"><?= esc(L('إلغاء الطلب','Cancel order')) ?></button>
        </form>
        <p class="muted small" style="margin:8px 0 0"><?= esc(L('تقدر تلغي الطلب طول ما هو مستني التسعير أو قيد التنفيذ. بعد الشحن مينفعش يتلغي.', 'You can cancel while it is waiting for a price or being prepared. Once shipped it cannot be cancelled.')) ?></p>
      <?php endif; ?>
    <?php endif; ?>
  </div>
  <?php if ($cancelled || $cur === 'cancelled'): ?>
    <div class="note-box" style="background:#f7f7f7">
      <b><?= esc(($wasRefused || !empty($_GET['refused'])) ? L('الطلب اتلغى — رفضت السعر','Order cancelled — you refused the price') : L('الطلب ملغي','Order cancelled')) ?></b>
      <p style="margin:6px 0 0"><?= esc(L('تم إلغاء الطلب', 'Order')) ?> <?= esc($order['code']) ?> <?= esc(L('ومش هيتشحن. لو حبيت تطلب تاني، المنتجات موجودة على الموقع.', 'is cancelled and will not ship. If you want it again, the products are still on the site.')) ?></p>
      <?php $crText = cancel_reason_text($order); if ($crText !== ''): ?><p style="margin:6px 0 0"><b><?= esc(L('سبب الإلغاء', 'Cancellation reason')) ?>:</b> <?= esc($crText) ?></p><?php endif; ?>
      <p style="margin:8px 0 0"><a class="btn sm" href="index.php"><?= esc(t('continue')) ?></a></p>
    </div>
  <?php endif; ?>

  <?php if (!$masked): ?>
    <?php if (!empty($order['label_img']) || !empty($order['product_img'])): ?>
      <div class="panel">
        <h2><?= esc(L('صور الشحنة','Shipment photos')) ?></h2>
        <div class="photos">
          <?php if (!empty($order['label_img'])): ?>
            <figure><a href="uploads/<?= esc(rawurlencode($order['label_img'])) ?>" target="_blank" rel="noopener"><img src="uploads/<?= esc(rawurlencode($order['label_img'])) ?>" alt="<?= esc(L('صورة بوليصة الشحن','Shipping label photo')) ?>"></a><figcaption><?= esc(L('صورة بوليصة الشحن','Shipping label')) ?></figcaption></figure>
          <?php endif; ?>
          <?php if (!empty($order['product_img'])): ?>
            <figure><a href="uploads/<?= esc(rawurlencode($order['product_img'])) ?>" target="_blank" rel="noopener"><img src="uploads/<?= esc(rawurlencode($order['product_img'])) ?>" alt="<?= esc(L('صورة المنتج قبل الشحن','Product photo before shipping')) ?>"></a><figcaption><?= esc(L('صورة المنتج قبل الشحن','Product before shipping')) ?></figcaption></figure>
          <?php endif; ?>
        </div>
      </div>
    <?php elseif ($cur === 'processing'): ?>
      <div class="panel"><p class="muted"><?= esc(L('صور البوليصة والمنتج بتظهر هنا بعد شحن الطلب.', 'The label and product photos appear here after the order ships.')) ?></p></div>
    <?php endif; ?>
  <?php endif; ?>

  <div class="panel">
    <h2><?= esc(L('تفاصيل الطلب','Order details')) ?></h2>
    <table class="table">
      <thead><tr><th><?= esc(L('المنتج','Product')) ?></th><th><?= esc(L('الكمية','Qty')) ?></th><th><?= esc(L('الإجمالي','Total')) ?></th></tr></thead>
      <tbody>
        <?php foreach ($items as $it): ?>
          <tr><td><?= esc(item_name($it)) ?><?php if (!empty($it['note'])): ?><div class="muted small"><?= esc($it['note']) ?></div><?php endif; ?></td><td><?= (int)$it['qty'] ?></td><td><?= !empty($it['price_pending']) ? '<span class="muted">' . esc(L('مستني تسعير','Waiting for price')) . '</span>' : money($it['price'] * $it['qty']) ?></td></tr>
        <?php endforeach; ?>
      </tbody>
    </table>
    <div class="sum">
      <div class="sum-row"><span><?= esc(L('المنتجات','Products')) ?><?= $pendingPrice ? ' <span class="muted small">' . esc(L('+ سعر البرفان بعد التسعير','+ the perfume price once priced')) . '</span>' : '' ?></span><b><?= money($order['total'] - (float)$order['shipping']) ?></b></div>
      <div class="sum-row"><span><?= esc(L('الشحن','Shipping')) ?> (<?= esc(gov_name($order['governorate'])) ?>)</span><b><?= (float)$order['shipping'] > 0 ? money($order['shipping']) : esc(L('مجاني','Free')) ?></b></div>
      <?php if ($pendingPrice): ?>
        <div class="cart-total"><span><?= esc(L('الإجمالي المبدئي (الشحن بس): ','Provisional total (shipping only): ')) ?><b><?= money($order['total']) ?></b></span></div>
      <?php else: ?>
        <div class="cart-total"><span><?= esc(L('الإجمالي','Total')) ?>: <b><?= money($order['total']) ?></b></span></div>
      <?php endif; ?>
    </div>
    <?php if ($pendingPrice): ?>
      <div class="note-box" style="background:#fbf3da">
        <b><?= esc(L('مستني تسعير','Waiting for a price')) ?></b>
        <p style="margin:6px 0 0"><?= esc(L('طلبك وصل المحل ونوع البرفان اللي طلبته بيتجهّز. مش هتدفع أي حاجة دلوقتي — أول ما السعر يتحدد هنبعتهولك على واتساب مع الإجمالي النهائي، وبعدها تقدر تدفع أو ترفض الطلب.', 'Your order reached the shop and your perfume is being prepared. Nothing to pay now — once the price is set we will send it to you on WhatsApp with the final total, and you can then pay or refuse.')) ?></p>
      </div>
    <?php elseif ($wasPriced): ?>
      <div class="note-box" style="background:#eef7f0">
        <b><?= esc(L('تم تسعير طلبك ✓','Your order has been priced ✓')) ?></b>
        <p style="margin:6px 0 0"><?= esc(L('الإجمالي بقى ','The total is now ')) ?><b><?= money($order['total']) ?></b><?= esc(L(' — كمّل طلبك بدفع مقدم الشحن تحت.',' — complete your order by paying the shipping deposit below.')) ?></p>
      </div>
    <?php endif; ?>
    <?php if (!empty($_GET['paid'])): ?>
      <div class="note-box" style="background:#eef7f0"><b>وصلنا إيصال التحويل ✓ — طلبك اتأكد وهنبدأ نجهّزه.</b></div>
    <?php endif; ?>
    <?php if ($canPay): ?>
      <div class="note-box" id="complete" style="background:#fbf3da;border:2px solid #e8d39a">
        <b style="font-size:1.05rem">أكمل طلبك — ادفع مقدم الشحن</b>
        <p style="margin:6px 0 0">حوّل <b><?= money($depNeeded) ?></b> على فودافون كاش <b dir="ltr"><?= esc(setting('vodafone')) ?></b> وارفع صورة التحويل. أول ما الإيصال يوصل، الطلب بيتأكد وبنبدأ نجهّزه.</p>
        <p style="margin:8px 0 0"><button type="button" class="btn sm copy-num" data-copy="<?= esc(setting('vodafone')) ?>">كوبي رقم فودافون كاش</button></p>
        <form method="post" enctype="multipart/form-data" style="margin-top:12px">
          <input type="hidden" name="csrf" value="<?= csrf() ?>">
          <input type="hidden" name="action" value="pay_deposit">
          <input type="hidden" name="code" value="<?= esc($order['code']) ?>">
          <input type="hidden" name="phone" value="<?= esc($order['phone']) ?>">
          <label>صورة إيصال التحويل<input type="file" name="receipt" accept="image/*" required></label>
          <button class="btn primary">ارفع الإيصال وأكّد الطلب</button>
        </form>
        <p class="muted small" style="margin:8px 0 0">لو التحويل مش عاجبك أو السعر مش مناسب، تقدر ترفض الطلب من تحت.</p>
      </div>
    <?php elseif ($hasReceipt && !$pendingPrice && $wasPriced && $cur !== 'cancelled'): ?>
      <div class="note-box" id="complete" style="background:#eef7f0">
        <b>إيصال التحويل وصل ✓</b>
        <p style="margin:6px 0 0">طلبك اتأكد وهنبدأ نجهّزه. تقدر تتابع الحالة من الصفحة دي في أي وقت.</p>
      </div>
    <?php elseif ($pendingPrice): ?>
      <div class="note-box" id="complete" style="background:#fffaf0;border-color:#eadfbf">
        <b>أكمل طلبك</b>
        <p style="margin:6px 0 0">مستنيين تسعير نوع برفانك. أول ما السعر يتحدد هنبعتهولك على واتساب، وتقدر ترجع هنا بنفس رقم الطلب والموبايل تدفع مقدم الشحن وتأكد الطلب.</p>
      </div>
    <?php endif; ?>
    <?php if ($masked): ?>
      <p><?= esc(L('الاسم','Name')) ?>: <b><?= esc(mask_name((string)$order['name'])) ?></b></p>
      <p><?= esc(L('المحافظة','Governorate')) ?>: <b><?= esc(gov_name($order['governorate'])) ?></b></p>
      <p><?= esc(L('الموبايل','Phone')) ?>: <b><?= esc(mask_phone((string)$order['phone'])) ?></b></p>
      <p class="muted small" style="margin:10px 0 0"><?= esc(L('العنوان وتفاصيل التوصيل مخفيين لحماية بيانات العميل. اكتب رقم الموبايل اللي طلبت بيه فوق عشان تشوفهم.', 'The address and delivery details are hidden to protect the customer. Enter the phone number you ordered with above to see them.')) ?></p>
    <?php else: ?>
      <p><?= esc(L('الاسم','Name')) ?>: <b><?= esc($order['name']) ?></b></p>
      <p><?= esc(L('المحافظة','Governorate')) ?>: <b><?= esc(gov_name($order['governorate'])) ?></b></p>
      <p><?= esc(L('العنوان','Address')) ?>: <b><?= esc($order['address']) ?></b></p>
      <p><?= esc(L('الموبايل','Phone')) ?>: <b><?= esc($order['phone']) ?></b></p>
      <p><?= esc(L('الدفع','Payment')) ?>: <b><?= $order['pay_method'] === 'vodafone' ? esc(L('فودافون كاش','Vodafone Cash')) : esc(L('كاش عند الاستلام','Cash on delivery')) ?></b></p>
      <?php if ($order['pay_method'] === 'cod' && (float)$order['deposit'] > 0): ?>
        <p class="muted small"><?= esc(L('مقدم الشحن','Shipping deposit')) ?> <?= money($order['deposit']) ?> · <?= esc(L('الباقي عند الاستلام','Due on delivery')) ?> <?= money($order['due']) ?></p>
      <?php endif; ?>
    <?php endif; ?>
  </div>
<?php else: ?>
  <div class="panel">
    <p class="muted"><?= esc(L('اكتب رقم الطلب لوحده، أو رقم الموبايل اللي طلبت بيه لوحده — أي واحد فيهم يكفي.', 'Enter the order number on its own, or the phone number you ordered with on its own — either one is enough.')) ?></p>
    <?php if ($err): ?><div class="alert"><?= esc($err) ?></div><?php endif; ?>
    <form method="post" class="track-form">
      <label><?= esc(L('رقم الطلب','Order number')) ?><input name="code" value="<?= esc($code) ?>" placeholder="E261219ABC"></label>
      <label><?= esc(L('رقم الموبايل','Phone number')) ?><input name="phone" value="<?= esc($phone) ?>" inputmode="tel" placeholder="01xxxxxxxxx"></label>
      <button class="btn primary"><?= esc(L('اعرض الطلب','Show order')) ?></button>
    </form>
    <p class="muted small" style="margin:10px 0 0"><?= esc(L('بكود الطلب لوحده هتشوف الحالة والتايم لاين، وبعدها تقدر تكتب رقم الموبايل عشان تشوف بياناتك كاملة.', 'With the order number alone you see the status and timeline, then you can add your phone number to see your full details.')) ?></p>
  </div>
<?php endif; ?>
<script>
(function () {
  document.addEventListener('click', function (e) {
    var b = e.target.closest ? e.target.closest('.copy-num') : null;
    if (!b) return;
    e.preventDefault();
    var t = b.getAttribute('data-copy') || '';
    var done = function () { var o = b.textContent; b.textContent = 'اتنسخ ✓'; setTimeout(function () { b.textContent = o; }, 1600); };
    if (navigator.clipboard && window.isSecureContext) { navigator.clipboard.writeText(t).then(done, done); } else { done(); }
  });
})();
</script>
<style>
.track-list{display:flex;flex-direction:column;gap:10px}
.track-item{display:flex;align-items:center;gap:12px;justify-content:space-between;flex-wrap:wrap;border:1px solid var(--line);border-radius:12px;padding:12px 14px;background:#fffdf8}
.track-item:hover{background:var(--accent-soft)}
.track-item-main{display:flex;flex-direction:column;gap:2px;min-width:0}
.track-item .price{font-weight:800;color:var(--accent-ink)}
</style>
<?php require __DIR__ . '/includes/footer.php'; ?>
