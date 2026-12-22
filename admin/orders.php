<?php
$active = 'orders'; $title = 'الطلبات';
require __DIR__ . '/includes/auth.php';
$a = require_admin();
// حساب «مشاهدة بس» على الطلبات: الموبايل والعنوان بيتقصّوا من السيرفر (الرقم الكامل مبيوصلش للصفحة)
$custMasked = admin_view_only_here();

function order_photo(array $f, array &$errors): ?string {
  if (($f['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) { $errors[] = 'اختار صورة الأول.'; return null; }
  if ($f['error'] !== UPLOAD_ERR_OK) { $errors[] = 'فشل رفع الصورة.'; return null; }
  if ($f['size'] > 6 * 1024 * 1024) { $errors[] = 'حجم الصورة أكبر من 6 ميجا.'; return null; }
  $ext = strtolower(pathinfo($f['name'], PATHINFO_EXTENSION));
  if (!in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true)) { $errors[] = 'الصورة لازم تكون jpg أو png أو webp.'; return null; }
  $name = 'o' . bin2hex(random_bytes(10)) . '.' . $ext;
  $dir = __DIR__ . '/../uploads';
  if (!is_dir($dir)) @mkdir($dir, 0755, true);
  if (!@move_uploaded_file($f['tmp_name'], $dir . '/' . $name)) { $errors[] = 'فشل حفظ الصورة.'; return null; }
  return $name;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'status') {
  csrf_check();
  $id = (int)($_POST['id'] ?? 0);
  if ($id) order_set_status($id, (string)($_POST['status'] ?? ''), (string)($_POST['reason'] ?? ''), (string)($_POST['note'] ?? ''));
  header('Location: orders.php' . ($id ? '?id=' . $id : '')); exit;
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'price') {
  csrf_check();
  $oid = (int)($_POST['id'] ?? 0);
  $itemId = (int)($_POST['item_id'] ?? 0);
  $price = (float)($_POST['price'] ?? 0);
  if ($oid && $itemId && $price > 0) {
    db()->prepare('UPDATE order_items SET price=?, price_pending=0 WHERE id=? AND order_id=?')->execute([$price, $itemId, $oid]);
    order_recalc($oid);
    header('Location: orders.php?id=' . $oid . '&priced=1'); exit;
  }
  header('Location: orders.php?id=' . $oid . '&perr=1'); exit;
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'photo') {
  csrf_check();
  $id = (int)($_POST['id'] ?? 0);
  $which = ($_POST['which'] ?? '') === 'product' ? 'product_img' : 'label_img';
  $errors = [];
  $name = order_photo($_FILES['photo'] ?? [], $errors);
  if ($name) {
    $st = db()->prepare("SELECT $which AS old FROM orders WHERE id=?"); $st->execute([$id]);
    $old = $st->fetch()['old'] ?? null;
    db()->prepare("UPDATE orders SET $which=? WHERE id=?")->execute([$name, $id]);
    if ($old && is_file(__DIR__ . '/../uploads/' . $old)) @unlink(__DIR__ . '/../uploads/' . $old);
  }
  header('Location: orders.php?id=' . $id . ($name ? '' : '&perr=1')); exit;
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'del') {
  csrf_check();
  $oid = (int)($_POST['id'] ?? 0);
  if ($oid) {
    $pdo = db();
    $st = $pdo->prepare('SELECT receipt_img FROM orders WHERE id=?'); $st->execute([$oid]);
    $rc = $st->fetch()['receipt_img'] ?? null;
    if ($rc && is_file(__DIR__ . '/../uploads/receipts/' . basename($rc))) @unlink(__DIR__ . '/../uploads/receipts/' . basename($rc));
    $pdo->prepare('DELETE FROM order_items WHERE order_id=?')->execute([$oid]);
    $pdo->prepare('DELETE FROM order_events WHERE order_id=?')->execute([$oid]);
    $pdo->prepare('DELETE FROM orders WHERE id=?')->execute([$oid]);
  }
  header('Location: orders.php'); exit;
}

function order_delete_full(int $id): int {
  $pdo = db(); $freed = 0;
  $st = $pdo->prepare('SELECT code, receipt_img, product_img, label_img FROM orders WHERE id=?'); $st->execute([$id]);
  $o = $st->fetch(); if (!$o) return 0;
  $map = ['receipt_img' => '../uploads/receipts/', 'product_img' => '../uploads/', 'label_img' => '../uploads/'];
  foreach ($map as $col => $dir) {
    if (!empty($o[$col])) {
      $f = __DIR__ . '/' . $dir . basename((string)$o[$col]);
      if (is_file($f)) { $freed += (int)@filesize($f); @unlink($f); }
    }
  }
  $rq = $pdo->prepare('SELECT id, images FROM return_requests WHERE order_id=? OR code=?'); $rq->execute([$id, (string)$o['code']]);
  foreach ($rq->fetchAll() as $r) {
    $imgs = json_decode((string)$r['images'], true);
    if (is_array($imgs)) {
      foreach ($imgs as $im) {
        $f = __DIR__ . '/../uploads/returns/' . basename((string)$im);
        if (is_file($f)) { $freed += (int)@filesize($f); @unlink($f); }
      }
    }
    $pdo->prepare('DELETE FROM return_requests WHERE id=?')->execute([$r['id']]);
  }
  $pdo->prepare('DELETE FROM order_items WHERE order_id=?')->execute([$id]);
  $pdo->prepare('DELETE FROM order_events WHERE order_id=?')->execute([$id]);
  $pdo->prepare('DELETE FROM orders WHERE id=?')->execute([$id]);
  return $freed;
}

$delPreview = null; $bulkPreview = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'delcode') {
  csrf_check();
  $code = trim((string)($_POST['code'] ?? ''));
  $st = db()->prepare('SELECT * FROM orders WHERE code=? LIMIT 1'); $st->execute([$code]);
  $o = $st->fetch();
  if (!$o) { header('Location: orders.php?delerr=1'); exit; }
  if (($_POST['stage'] ?? '') === 'confirm') {
    $freed = order_delete_full((int)$o['id']);
    header('Location: orders.php?freed=' . $freed . '&delcode=' . urlencode((string)$o['code'])); exit;
  }
  $delPreview = ['code' => $o['code'], 'name' => $o['name'], 'total' => $o['total']];
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'delbulk') {
  csrf_check();
  $status = (string)($_POST['status'] ?? '');
  $all = ($status === 'all');
  if (!$all && !isset(ORDER_STATUSES[$status])) { header('Location: orders.php?delerr=1'); exit; }
  if ($all) {
    $list = db()->query('SELECT id, code, name, total FROM orders ORDER BY id')->fetchAll();
  } else {
    $st = db()->prepare('SELECT id, code, name, total FROM orders WHERE status=? ORDER BY id'); $st->execute([$status]);
    $list = $st->fetchAll();
  }
  $totalVal = 0.0; foreach ($list as $r) { $totalVal += (float)$r['total']; }
  if (($_POST['stage'] ?? '') === 'confirm') {
    if ($all && trim((string)($_POST['typed'] ?? '')) !== 'حذف') { header('Location: orders.php?typederr=1'); exit; }
    $shown = array_map('intval', (array)($_POST['ids'] ?? []));
    $freed = 0; $n = 0;
    foreach ($list as $r) {
      if ($shown && !in_array((int)$r['id'], $shown, true)) continue;
      $freed += order_delete_full((int)$r['id']); $n++;
    }
    header('Location: orders.php?freed=' . $freed . '&delcount=' . $n . '&delstatus=' . urlencode($status)); exit;
  }
  $bulkPreview = ['status' => $status, 'all' => $all, 'rows' => $list, 'total' => $totalVal];
}

$viewId = (int)($_GET['id'] ?? 0);
$order = null; $items = []; $events = [];
if ($viewId) {
  $st = db()->prepare('SELECT * FROM orders WHERE id=?'); $st->execute([$viewId]); $order = $st->fetch();
  if ($order) {
    $it = db()->prepare('SELECT * FROM order_items WHERE order_id=?'); $it->execute([$viewId]); $items = $it->fetchAll();
    $events = order_events($viewId);
  }
}
require __DIR__ . '/includes/header.php';

if ($order):
  $waLines = ['طلب جديد رقم ' . $order['code']];
  foreach ($items as $it) $waLines[] = '- ' . $it['name'] . (!empty($it['note']) ? ' (' . $it['note'] . ')' : '') . ' × ' . (int)$it['qty'] . ' = ' . (!empty($it['price_pending']) ? 'مستني تسعير' : money($it['price'] * $it['qty']));
  $waLines[] = 'المنتجات: ' . money($order['total'] - (float)$order['shipping']);
  $waLines[] = 'الشحن: ' . ((float)$order['shipping'] > 0 ? money($order['shipping']) : 'مجاني');
  $waLines[] = 'الإجمالي: ' . money($order['total']);
  $waLines[] = 'الاسم: ' . $order['name'];
  $waLines[] = 'الموبايل: ' . $order['phone'];
  if (!empty($order['phone2'])) $waLines[] = 'موبايل تاني: ' . $order['phone2'];
  $waLines[] = 'المحافظة: ' . gov_name($order['governorate']);
  $waLines[] = 'العنوان: ' . $order['address'];
  if (!empty($order['extra'])) $waLines[] = 'تفاصيل زيادة: ' . $order['extra'];
  if (!empty($order['note'])) $waLines[] = 'ملاحظات: ' . $order['note'];
  $isCod = $order['pay_method'] === 'cod';
  $depA = (float)($order['deposit'] ?? 0); $dueA = (float)($order['due'] ?? 0);
  if ($isCod && $depA > 0) {
    $waLines[] = 'الدفع: كاش عند الاستلام';
    $waLines[] = 'مقدم الشحن على فودافون كاش (' . setting('vodafone') . '): ' . money($depA);
    $waLines[] = 'الباقي كاش للمندوب عند التسليم: ' . money($dueA);
  } elseif ($isCod) {
    $waLines[] = 'الدفع: كاش عند الاستلام — ' . money($dueA > 0 ? $dueA : $order['total']) . ' للمندوب، مفيش مقدم';
  } else {
    $waLines[] = 'الدفع: فودافون كاش — تحويل كامل المبلغ ' . money($order['total']) . ' على ' . setting('vodafone') . ' قبل الشحن';
  }
  $waLines[] = 'متابعة الطلب: ' . track_link($order);
  $wa = implode("\n", $waLines);
  $notify = order_notify_msg($order);
  $notifyLink = 'https://wa.me/' . wa_intl($order['phone']) . '?text=' . rawurlencode($notify);
  $cur = $order['status'];
  $pendingPrice = (int)($order['price_pending'] ?? 0);
  $wasPriced = !empty($order['priced_at']);
?>
  <p><a class="btn" href="orders.php">← كل الطلبات</a></p>
  <?php if (!empty($_GET['perr'])): ?><div class="alert">الصورة مش اترفعت. اختار صورة jpg أو png أو webp أقل من 6 ميجا.</div><?php endif; ?>
  <div class="panel">
    <h2>طلب <?= esc($order['code']) ?> <span class="badge <?= esc($cur) ?>"><?= esc(status_label($cur)) ?></span><?php if ($pendingPrice): ?> <span class="badge" style="background:#fbf3da;color:#8a5a00">مستني تسعير</span><?php endif; ?><?php if (!empty($order['refused'])): ?> <span class="badge" style="background:#fdf3f3;color:#8c1c1c">العميل رفض السعر</span><?php endif; ?></h2>
    <?php $crText = cancel_reason_text($order); ?>
    <?php if ($cur === 'cancelled' && $crText !== ''): ?>
      <div class="note-box" style="background:#fdf3f3;border-color:#f0d5d5;margin:0 0 12px"><b>سبب الإلغاء:</b> <?= esc($crText) ?></div>
    <?php endif; ?>
    <?php $stLink = order_status_link($order); ?>
    <div class="note-box" style="background:#f7f8fc;border-color:#dfe3ef;margin:0 0 12px">
      <b>لينك حالة الطلب للعميل</b>
      <p class="muted small" style="margin:6px 0 8px">لينك طويل عشوائي، مش قابل للتخمين. اللي معاه اللينك يشوف الحالة والأصناف وملاحظاتك بس — من غير عنوان ولا موبايل ولا بيانات أي عميل تاني.</p>
      <div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap">
        <input id="stlink" value="<?= esc($stLink) ?>" readonly onclick="this.select()" style="flex:1 1 260px;min-width:0;padding:8px 10px;border:1px solid #ddd;border-radius:8px;font-family:inherit;direction:ltr;font-size:.9rem">
        <button type="button" class="btn sm primary copy-num" data-copy="<?= esc($stLink) ?>">انسخ لينك الطلب</button>
        <a class="btn sm" href="<?= esc($stLink) ?>" target="_blank" rel="noopener">افتح اللينك</a>
      </div>
    </div>
    <table class="table">
      <tr><th>العميل</th><td><?= esc($order['name']) ?></td></tr>
      <tr><th>الموبايل</th><td>
        <?php if ($custMasked): ?>
          <b dir="ltr" style="letter-spacing:.5px"><?= esc(mask_phone((string)$order['phone'])) ?></b>
          <div class="muted small">الرقم الكامل متاح للتعديل الكامل بس</div>
        <?php else: ?>
          <a class="ulink" href="tel:<?= esc($order['phone']) ?>"><?= esc($order['phone']) ?></a> · <a class="ulink" target="_blank" rel="noopener" href="https://wa.me/<?= esc(wa_intl($order['phone'])) ?>?text=<?= rawurlencode($wa) ?>">واتساب</a>
        <?php endif; ?>
      </td></tr>
      <?php if (!empty($order['phone2'])): ?>
      <tr><th>موبايل تاني</th><td><?php if ($custMasked): ?><b dir="ltr" style="letter-spacing:.5px"><?= esc(mask_phone((string)$order['phone2'])) ?></b><?php else: ?><a class="ulink" href="tel:<?= esc($order['phone2']) ?>"><?= esc($order['phone2']) ?></a><?php endif; ?></td></tr>
      <?php endif; ?>
      <tr><th>المحافظة</th><td><?= esc(gov_name($order['governorate'])) ?></td></tr>
      <tr><th>العنوان</th><td><?= $custMasked ? esc(mask_address((string)$order['address'])) . ' <span class="muted small">(العنوان الكامل للتعديل الكامل بس)</span>' : esc($order['address']) ?></td></tr>
      <tr><th>تفاصيل زيادة</th><td><b><?= $order['extra'] ? nl2br(esc($order['extra'])) : '—' ?></b></td></tr>
      <tr><th>ملاحظات</th><td><?= esc($order['note'] ?: '—') ?></td></tr>
      <tr><th>الشحن</th><td><?= (float)$order['shipping'] > 0 ? money($order['shipping']) : 'مجاني' ?></td></tr>
      <?php if (!empty($order['receipt_img'])): ?>
      <tr><th>إيصال التحويل</th><td><a href="order-receipt.php?id=<?= (int)$order['id'] ?>" target="_blank" rel="noopener"><img src="order-receipt.php?id=<?= (int)$order['id'] ?>" alt="إيصال التحويل" style="width:88px;height:88px;object-fit:cover;border-radius:8px;border:1px solid #e6e2d8"></a> <span class="muted small">اضغط للتكبير</span></td></tr>
      <?php endif; ?>
      <tr><th>الدفع</th><td><?php if ($pendingPrice): ?>مستني تسعير — الدفع بيتحدد بعد ما تحط سعر الخلطة<?php elseif ($order['pay_method'] === 'vodafone'): ?>فودافون كاش — المبلغ <b><?= money($order['total']) ?></b> على <b dir="ltr"><?= esc(setting('vodafone')) ?></b>، يتحوّل بعد التأكيد على واتساب<div style="margin-top:6px"><button type="button" class="btn sm copy-num" data-copy="<?= esc(setting('vodafone')) ?>">كوبي</button></div><?php elseif ((float)($order['deposit'] ?? 0) > 0): ?>كاش عند الاستلام — مقدم الشحن <b><?= money($order['deposit']) ?></b> على فودافون كاش <b dir="ltr"><?= esc(setting('vodafone')) ?></b><div style="margin-top:6px"><button type="button" class="btn sm copy-num" data-copy="<?= esc(setting('vodafone')) ?>">كوبي</button></div>، والباقي <b><?= money($order['due']) ?></b> للمندوب<?php else: ?>كاش عند الاستلام — <b><?= money($order['total']) ?></b> للمندوب، مفيش مقدم<?php endif; ?></td></tr>
      <?php $isDone = ($order['status'] === 'delivered'); $isNew = ($order['status'] === 'new'); $dep = (float)($order['deposit'] ?? 0); ?>
      <tr><th>المستلم</th><td>
        <?php if ($isNew): ?><b>0.00</b> <span class="muted small">— الطلب جديد ولسه مااتراجعش، مفيش مبالغ محتسبة. أول ما تحوّله «قيد التنفيذ» المقدم يتحسب مستلم.</span>
        <?php elseif ($isDone): ?><b style="color:#1f7a45"><?= money((float)$order['total']) ?></b> <span class="muted small">— الطلب تم تسليمه، كامل المبلغ اتحسب في المبيعات المكتملة</span>
        <?php elseif ($dep > 0): ?><b style="color:#1f7a45"><?= money($dep) ?></b> <span class="muted small">— مقدم الشحن المستلم (فودافون كاش)</span>
        <?php else: ?><b>0.00</b> <span class="muted small" style="color:#a3522b">— مفيش مقدم مسجل على الطلب ده، فمحتسبش أي مبلغ مستلم</span><?php endif; ?>
      </td></tr>
      <tr><th>واتساب</th><td>
        <?php if ($custMasked): ?>
          <span class="muted small">إرسال واتساب للعميل متاح للتعديل الكامل بس.</span>
        <?php else: ?>
        <?php
          $waphone = wa_intl($order['phone']);
          $itemsTxt = [];
          foreach ($items as $it) { $itemsTxt[] = $it['name'] . ' × ' . (int)$it['qty']; }
          $itemsTxt = $itemsTxt ? implode('، ', $itemsTxt) : 'طلبك';
          $waMsgs = [
            'تأكيد الطلب' => 'مرحبًا ' . $order['name'] . '، بنأكد طلبك رقم ' . $order['code'] . ': ' . $itemsTxt . ' — الإجمالي ' . money($order['total']) . '. لو محتاج أي تعديل قولّي.',
            'الرقم اللي حوّلت عليه غلط' => 'مرحبًا ' . $order['name'] . '، بخصوص طلبك رقم ' . $order['code'] . ': رقم فودافون كاش اللي حوّلت عليه غلط. الرقم الصحيح هو ' . setting('vodafone') . ' (فودافون كاش). لو حوّلت على رقم تاني ابعتلي صورة التحويل ونراجع الطلب. آسفين على اللبس.',
            'تم شحن طلبك' => 'مرحبًا ' . $order['name'] . '، طلبك رقم ' . $order['code'] . ' اتشحن وفي الطريق إليك. تابع طلبك من هنا: ' . track_link($order),
            'تم تسليم الطلب' => 'مرحبًا ' . $order['name'] . '، طلبك رقم ' . $order['code'] . ' تم تسليمه. شكرًا ليك!',
          ];
          if ($wasPriced && !$pendingPrice) {
            $waMsgs = ['السعر جاهز — ابعت للعميل' => 'مرحبًا ' . $order['name'] . '، طلبك رقم ' . $order['code'] . ' اتسعر: الإجمالي ' . money($order['total']) . '. تقدر تدفع دلوقتي — فودافون كاش على ' . setting('vodafone') . '، أو كاش للمندوب عند الاستلام. لو محتاج أي تعديل قولّي.'] + $waMsgs;
          }
        ?>
        <details class="wa-menu">
          <summary class="btn sm">واتساب للعميل</summary>
          <div style="display:flex;flex-wrap:wrap;gap:8px;margin-top:8px">
            <?php foreach ($waMsgs as $lab => $txt): ?>
              <a class="btn sm" target="_blank" rel="noopener" href="https://wa.me/<?= esc($waphone) ?>?text=<?= rawurlencode($txt) ?>"><?= esc($lab) ?></a>
            <?php endforeach; ?>
            <a class="btn sm" target="_blank" rel="noopener" href="https://wa.me/<?= esc($waphone) ?>">رسالة فاضية</a>
          </div>
          <p class="muted small" style="margin:8px 0 0">بيفتح واتساب على <?= esc($waphone) ?>. مفيش أي رسالة بتتبعت لوحدها.</p>
        </details>
        <?php endif; ?>
      </td></tr>

      <?php if ($order['pay_method'] === 'cod' && (float)$order['deposit'] > 0): ?>
        <tr><th>مقدم الشحن (فودافون كاش)</th><td><b><?= money($order['deposit']) ?></b></td></tr>
        <tr><th>الباقي عند الاستلام</th><td><b><?= money($order['due']) ?></b></td></tr>
      <?php endif; ?>
      <tr><th>التاريخ</th><td><?= esc($order['created_at']) ?></td></tr>
      <tr><th>رابط التتبع</th><td><?php if ($custMasked): ?><span class="muted small">رابط التتبع فيه رقم العميل — متاح للتعديل الكامل بس.</span><?php else: ?><a class="ulink" target="_blank" rel="noopener" href="<?= esc(track_link($order)) ?>"><?= esc(track_link($order)) ?></a><?php endif; ?></td></tr>
    </table>
    <?php if ($pendingPrice): ?>
      <div class="note-box" style="background:#fbf3da;margin:0 0 12px">
        <b>الطلب ده مستني تسعير</b>
        <p style="margin:6px 0 0">العميل طلب خلطة كتبها بنفسه من غير سعر. حدد سعر القطعة تحت، والإجمالي هيتحسب لوحده، وبعدها العميل يشوف السعر في صفحة طلبه ويقدر يدفع. مفيش أي رسالة بتتبعت لوحدها — فيه زرار واتساب تحت بالرسالة جاهزة.</p>
      </div>
    <?php endif; ?>
    <table class="table" style="margin-top:14px">
      <thead><tr><th>المنتج</th><th>السعر</th><th>الكمية</th><th>الإجمالي</th></tr></thead>
      <tbody>
        <?php foreach ($items as $it): ?>
          <tr>
            <td><?= esc($it['name']) ?><?php if (!empty($it['note'])): ?><div class="muted small"><?= esc($it['note']) ?></div><?php endif; ?></td>
            <td><?= !empty($it['price_pending']) ? '<b style="color:#8a5a00">مستني تسعير</b>' : money($it['price']) ?></td>
            <td><?= (int)$it['qty'] ?></td>
            <td>
              <?php if (!empty($it['price_pending'])): ?>
                <form method="post" style="display:flex;gap:6px;align-items:center;flex-wrap:wrap">
                  <input type="hidden" name="csrf" value="<?= csrf() ?>">
                  <input type="hidden" name="action" value="price">
                  <input type="hidden" name="id" value="<?= (int)$order['id'] ?>">
                  <input type="hidden" name="item_id" value="<?= (int)$it['id'] ?>">
                  <input type="number" name="price" step="0.01" min="0" placeholder="السعر" style="max-width:120px" required>
                  <button class="btn sm primary">حدد السعر</button>
                </form>
              <?php else: ?>
                <?= money($it['price'] * $it['qty']) ?>
              <?php endif; ?>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
    <p class="cart-total"><span>الإجمالي: <b><?= money($order['total']) ?></b></span></p>
    <?php $custDigits = preg_replace('/\D/', '', (string)$order['phone']); $custWa = $custDigits !== '' ? wa_intl((string)$order['phone']) : ''; ?>
    <?php if ($custWa !== '' && !$custMasked): ?>
    <p style="display:flex;gap:10px;flex-wrap:wrap;align-items:center;margin:0 0 6px">
      <a class="btn primary wa-copy-open" target="_blank" rel="noopener" data-msg="<?= esc($wa) ?>" href="<?= esc('https://wa.me/' . $custWa . '?text=' . rawurlencode($wa)) ?>">افتح شات العميل والرسالة جاهزة</a>
      <span class="muted small">رقم العميل على واتساب: <b dir="ltr" style="letter-spacing:.5px"><?= esc($custWa) ?></b></span>
      <span class="muted small wa-note" style="display:none;flex-basis:100%;color:#1f7a45;font-weight:700">تم نسخ الرسالة ✓ — الشات بيفتح والرسالة جواه، دوس إرسال</span>
    </p>
    <details class="wa-msg" style="margin:0 0 10px">
      <summary class="muted small">شوف الرسالة اللي بتتنسخ</summary>
      <pre style="white-space:pre-wrap;font:inherit;background:#faf8f4;border:1px solid #e6e2d8;border-radius:10px;padding:10px;margin:6px 0 0"><?= esc($wa) ?></pre>
    </details>
    <?php endif; ?>
    <form method="post" class="inline" onsubmit="return orderStatusGuard(this)">
      <input type="hidden" name="csrf" value="<?= csrf() ?>">
      <input type="hidden" name="action" value="status">
      <input type="hidden" name="id" value="<?= (int)$order['id'] ?>">
      <select name="status" id="st-sel" onchange="orderReasonToggle(this.value)">
        <?php foreach (ORDER_STATUSES as $k => $label): ?><option value="<?= esc($k) ?>" <?= $cur === $k ? 'selected' : '' ?>><?= esc($label) ?></option><?php endforeach; ?>
      </select>
      <button class="btn primary">تحديث الحالة</button>
      <div id="cancel-reason" style="display:<?= $cur === 'cancelled' ? 'block' : 'none' ?>;flex:1 1 100%;margin-top:10px">
        <label style="display:block;font-weight:700">سبب الإلغاء <span class="muted small">(بيتسجل مع الطلب وبيظهر للعميل في صفحة التتبع)</span>
          <select name="reason" id="cancel-reason-input" style="width:100%;margin-top:6px">
            <?php $curReason = (string)($order['cancel_reason'] ?? ''); ?>
            <?php foreach (CANCEL_REASONS as $cr): ?>
              <option value="<?= esc($cr) ?>" <?= $curReason === $cr ? 'selected' : '' ?>><?= esc($cr) ?></option>
            <?php endforeach; ?>
            <?php if ($curReason !== '' && !in_array($curReason, CANCEL_REASONS, true)): ?>
              <option value="<?= esc($curReason) ?>" selected><?= esc($curReason) ?></option>
            <?php endif; ?>
          </select>
        </label>
      </div>
      <label style="display:block;font-weight:700;flex:1 1 100%;margin-top:10px">ملاحظة تظهر للعميل في صفحة حالة الطلب (اختياري)
        <input type="text" name="note" id="order-note-input" maxlength="200" placeholder="مثال: الشحنة خرجت مع المندوب، التسليم بكرة" value="<?= esc((string)($order['cancel_note'] ?? '')) ?>" style="width:100%;margin-top:6px">
      </label>
    </form>
    <script>
    function orderReasonToggle(v){var b=document.getElementById('cancel-reason');if(b)b.style.display=(v==='cancelled'?'block':'none');}
    function orderStatusGuard(f){
      if(f.status.value!=='cancelled') return true;
      var r=document.getElementById('cancel-reason-input');
      if(r && !r.value) return confirm('مختارتش سبب الإلغاء — تحفظ من غير سبب؟');
      return true;
    }
    </script>
    <?php if ($custMasked): ?>
    <div class="note-box" style="margin-top:12px">
      <b>إشعار العميل على واتساب</b>
      <p style="margin:6px 0 0" class="muted small">إشعار واتساب للعميل متاح للحسابات اللي عندها «تعديل كامل» على الطلبات بس.</p>
    </div>
    <?php else: ?>
    <div class="note-box" style="margin-top:12px">
      <b>إشعار العميل على واتساب</b>
      <p style="margin:6px 0 10px">بعد ما تغيّر الحالة، ابعت للعميل رسالة واتساب فيها رقم الطلب والحالة الجديدة ولينك التتبع. الرسالة بتتبعت من واتساب بتاعك.</p>
      <a class="btn primary" target="_blank" rel="noopener" href="<?= esc($notifyLink) ?>">إشعار العميل على واتساب</a>
      <p class="muted small" style="margin:8px 0 0"><?= esc(status_label($cur)) ?> · <?= esc($order['phone']) ?> → <?= esc(wa_intl($order['phone'])) ?></p>
    </div>
    <?php endif; ?>
    <form method="post" class="inline" onsubmit="return confirm('متأكد من حذف الطلب؟')">
      <input type="hidden" name="csrf" value="<?= csrf() ?>">
      <input type="hidden" name="action" value="del">
      <input type="hidden" name="id" value="<?= (int)$order['id'] ?>">
      <button class="btn sm danger">حذف الطلب</button>
    </form>
  </div>

  <div class="panel">
    <h2>متابعة الطلب</h2>
    <ul class="tl">
      <?php
      if (!$events) $events = [['status' => 'processing', 'created_at' => $order['created_at']]];
      $lastIdx = count($events) - 1;
      foreach ($events as $i => $ev): ?>
        <li class="on <?= $i === $lastIdx ? 'now' : '' ?>">
          <div class="tl-t"><?= esc(status_label($ev['status'])) ?><?= !empty($ev['hidden']) ? ' <span class="small" style="color:#a3522b">(تصحيح — اتشالت من صفحة العميل)</span>' : '' ?></div>
          <div class="tl-d"><?= esc(fmt_dt($ev['created_at'])) ?></div>
          <?php if (!empty($ev['reason'])): ?><div class="tl-d">سبب الإلغاء: <?= esc($ev['reason']) ?></div><?php endif; ?>
        </li>
      <?php endforeach; ?>
    </ul>
    <?php if ($cur === 'processing'): ?>
      <p class="muted small">الصور بتظهر للعميل بعد ما تحوّل الحالة لـ "تم الشحن".</p>
    <?php endif; ?>
    <div class="photos" style="grid-template-columns:1fr 1fr">
      <figure>
        <?php if (!empty($order['label_img'])): ?>
          <a href="uploads/<?= esc(rawurlencode($order['label_img'])) ?>" target="_blank" rel="noopener"><img src="uploads/<?= esc(rawurlencode($order['label_img'])) ?>" alt="صورة بوليصة الشحن"></a>
        <?php endif; ?>
        <figcaption>صورة بوليصة الشحن<?= empty($order['label_img']) ? ' — لسه مرفوعة' : '' ?></figcaption>
      </figure>
      <figure>
        <?php if (!empty($order['product_img'])): ?>
          <a href="uploads/<?= esc(rawurlencode($order['product_img'])) ?>" target="_blank" rel="noopener"><img src="uploads/<?= esc(rawurlencode($order['product_img'])) ?>" alt="صورة المنتج قبل الشحن"></a>
        <?php endif; ?>
        <figcaption>صورة المنتج قبل الشحن<?= empty($order['product_img']) ? ' — لسه مرفوعة' : '' ?></figcaption>
      </figure>
    </div>
    <form method="post" enctype="multipart/form-data" style="margin-top:14px">
      <input type="hidden" name="csrf" value="<?= csrf() ?>">
      <input type="hidden" name="action" value="photo">
      <input type="hidden" name="id" value="<?= (int)$order['id'] ?>">
      <label>صورة بوليصة الشحن<input type="file" name="photo" accept="image/*" required></label>
      <input type="hidden" name="which" value="label">
      <button class="btn primary">ارفع صورة البوليصة</button>
    </form>
    <form method="post" enctype="multipart/form-data" style="margin-top:10px">
      <input type="hidden" name="csrf" value="<?= csrf() ?>">
      <input type="hidden" name="action" value="photo">
      <input type="hidden" name="id" value="<?= (int)$order['id'] ?>">
      <label>صورة المنتج قبل الشحن<input type="file" name="photo" accept="image/*" required></label>
      <input type="hidden" name="which" value="product">
      <button class="btn primary">ارفع صورة المنتج</button>
    </form>
  </div>
<?php else:
  $rows = db()->query('SELECT * FROM orders ORDER BY price_pending DESC, id DESC LIMIT 200')->fetchAll();
  $pendRows = db()->query('SELECT * FROM orders WHERE price_pending=1 ORDER BY id DESC LIMIT 50')->fetchAll();
  $ordersTotal = (int)db()->query('SELECT COUNT(*) c FROM orders')->fetch()['c'];
  $pendItems = [];
  if ($pendRows) {
    $idsIn = implode(',', array_map(function ($r) { return (int)$r['id']; }, $pendRows));
    foreach (db()->query("SELECT * FROM order_items WHERE order_id IN ($idsIn) AND price_pending=1")->fetchAll() as $pi) {
      $pendItems[(int)$pi['order_id']][] = $pi;
    }
  }
?>
  <div class="panel" id="pendPanel" style="border:2px solid #e8d39a">
    <h2 style="margin-top:0">طلبات مستنية تسعير (<?= count($pendRows) ?>)</h2>
    <?php if (!$pendRows): ?>
      <?php if ($ordersTotal === 0): ?>
        <div class="note-box" style="background:#fbf3da;margin:0">
          <b>مفيش أي طلبات لسه.</b>
          <p style="margin:6px 0 0">الطلب بيظهر هنا أول ما العميل يضغط «إتمام الطلب» في السلة ويكمّل بياناته. طول ما الطلب في السلة ومحدش ضغط «إتمام الطلب»، يبقى الأوردر لسه ماتسجلش ومفيش حاجة تظهر هنا.</p>
        </div>
      <?php else: ?>
        <p class="muted" style="margin:0">مفيش طلبات مستنية تسعير دلوقتي — كل الطلبات متسعّرة.</p>
      <?php endif; ?>
    <?php else: ?>
      <p class="muted small" style="margin:-6px 0 10px">الطلبات دي العميل بعتها من غير سعر. حدد السعر هنا على طول، والإجمالي بيتحسب لوحده، والعميل يشوفه في صفحة طلبه ويقدر يدفع.</p>
      <table class="table cards">
        <thead><tr><th>رقم الطلب</th><th>العميل</th><th>الخلطة</th><th>الشحن</th><th>حدد السعر</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($pendRows as $o): ?>
          <tr>
            <td data-label="رقم الطلب"><?= esc($o['code']) ?><div class="muted small"><?= esc(date('d/m H:i', strtotime($o['created_at']))) ?></div></td>
            <td data-label="العميل"><?= esc($o['name']) ?><div class="muted small"><?= esc($custMasked ? mask_phone((string)$o['phone']) : (string)$o['phone']) ?> · <?= esc(gov_name($o['governorate'])) ?></div></td>
            <td data-label="الخلطة">
              <?php foreach (($pendItems[(int)$o['id']] ?? []) as $pi): ?>
                <div><b><?= esc($pi['name']) ?></b><?php if (!empty($pi['note'])): ?><div class="muted small"><?= esc($pi['note']) ?></div><?php endif; ?></div>
              <?php endforeach; ?>
            </td>
            <td data-label="الشحن"><?= money($o['shipping']) ?></td>
            <td data-label="حدد السعر">
              <?php $firstItem = ($pendItems[(int)$o['id']] ?? [])[0] ?? null; ?>
              <?php if ($firstItem): ?>
                <form method="post" style="display:flex;gap:6px;align-items:center;flex-wrap:wrap">
                  <input type="hidden" name="csrf" value="<?= csrf() ?>">
                  <input type="hidden" name="action" value="price">
                  <input type="hidden" name="id" value="<?= (int)$o['id'] ?>">
                  <input type="hidden" name="item_id" value="<?= (int)$firstItem['id'] ?>">
                  <input type="number" name="price" step="0.01" min="0" placeholder="السعر" style="max-width:110px" required>
                  <button class="btn sm primary">حدد السعر</button>
                </form>
              <?php endif; ?>
            </td>
            <td class="cell-actions"><a class="btn sm" href="orders.php?id=<?= (int)$o['id'] ?>">عرض الطلب</a></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    <?php endif; ?>
  </div>

  <div class="panel">
    <?php if (admin_perm('orders') === 'edit'): ?>
    <p style="margin:0 0 10px"><a class="btn sm" href="orders-export.php">تصدير الطلبات (CSV)</a> <span class="muted small">نسخة كاملة من كل الطلبات تفتحها على إكسل.</span></p>
    <?php else: ?>
    <p class="muted small" style="margin:0 0 10px">تصدير الطلبات (CSV) متاح لصاحب المتجر وللحسابات اللي عندها «تعديل كامل» على الطلبات بس.</p>
    <?php endif; ?>
    <?php if (!$rows): ?>
      <p class="muted">لسه مفيش طلبات.</p>
    <?php else: ?>
    <table class="table cards">
      <thead><tr><th>رقم الطلب</th><th>العميل</th><th>الموبايل</th><th>تفاصيل زيادة</th><th>المحافظة</th><th>الإجمالي</th><th>الدفع</th><th>المستلم</th><th>الحالة</th><th>التاريخ</th><th></th></tr></thead>
      <tbody>
      <?php foreach ($rows as $o): ?>
        <tr>
          <td data-label="رقم الطلب"><?= esc($o['code']) ?><?php if (!empty($o['price_pending'])): ?><br><span class="badge" style="background:#fbf3da;color:#8a5a00">مستني تسعير</span><?php endif; ?><?php if (!empty($o['refused'])): ?><br><span class="badge" style="background:#fdf3f3;color:#8c1c1c">العميل رفض السعر</span><?php endif; ?></td>
          <td data-label="العميل"><?= esc($o['name']) ?></td>
          <td data-label="الموبايل"><?= esc($custMasked ? mask_phone((string)$o['phone']) : (string)$o['phone']) ?><?php if (!empty($o['phone2'])): ?><br><span class="muted small"><?= esc($custMasked ? mask_phone((string)$o['phone2']) : (string)$o['phone2']) ?></span><?php endif; ?></td>
          <td data-label="تفاصيل زيادة" style="max-width:220px"><?= !empty($o['extra']) ? nl2br(esc($o['extra'])) : '<span class="muted">—</span>' ?></td>
          <td data-label="المحافظة"><?= esc(gov_name($o['governorate'])) ?></td>
          <td data-label="الإجمالي"><?= money($o['total']) ?></td>
          <td data-label="الدفع"><?= $o['pay_method'] === 'vodafone' ? 'فودافون' : 'كاش' ?><?php if (!empty($o['receipt_img'])): ?> <span class="badge" style="background:#eef7f0;color:#1f7a45">إيصال ✓</span><?php endif; ?><?php if ($o['pay_method'] === 'cod' && (float)$o['deposit'] > 0): ?><br><span class="muted small">مقدم <?= money($o['deposit']) ?> · باقي <?= money($o['due']) ?></span><?php endif; ?></td>
          <td data-label="المستلم"><?php if ($o['status'] === 'new' || $o['status'] === 'cancelled'): ?><span class="muted">0.00</span><?php elseif ($o['status'] === 'delivered'): ?><b style="color:#1f7a45"><?= money((float)$o['total']) ?></b><?php elseif ((float)($o['deposit'] ?? 0) > 0): ?><b style="color:#1f7a45"><?= money((float)$o['deposit']) ?></b><?php else: ?><span class="muted" title="مفيش مقدم مسجل">0.00</span><?php endif; ?></td>
          <td data-label="الحالة"><span class="badge <?= esc($o['status']) ?>"><?= esc(status_label($o['status'])) ?></span><?php $ocr = cancel_reason_text($o); if ($o['status'] === 'cancelled' && $ocr !== ''): ?><br><span class="muted small">سبب الإلغاء: <?= esc($ocr) ?></span><?php endif; ?></td>
          <td data-label="التاريخ" class="muted small"><?= esc(date('d/m H:i', strtotime($o['created_at']))) ?></td>
          <td class="cell-actions"><button type="button" class="btn sm copy-num" data-copy="<?= esc(order_status_link($o)) ?>" title="لينك حالة الطلب للعميل">لينك الطلب</button> <a class="btn sm" href="orders.php?id=<?= (int)$o['id'] ?>">عرض</a>
            <?php if ($custMasked): ?><span class="muted small">واتساب للتعديل الكامل بس</span><?php endif; ?>
            <?php $oDigits = $custMasked ? '' : preg_replace('/\D/', '', (string)$o['phone']); if ($oDigits !== ''): ?><a class="btn sm" target="_blank" rel="noopener" href="https://wa.me/<?= esc(wa_intl($o['phone'])) ?>?text=<?= rawurlencode(order_notify_msg($o)) ?>">واتساب</a><?php endif; ?>
            <?php if (!$custMasked): ?><a class="btn sm" target="_blank" rel="noopener" href="https://wa.me/<?= esc(wa_intl($o['phone'])) ?>?text=<?= rawurlencode('مرحبًا ' . $o['name'] . '، بخصوص طلبك رقم ' . $o['code'] . ': رقم فودافون كاش اللي حوّلت عليه غلط. الرقم الصحيح هو ' . setting('vodafone') . ' (فودافون كاش). لو حوّلت على رقم تاني، ابعتلي صورة التحويل هنا ونراجع الطلب. آسفين على اللبس.') ?>">الرقم غلط</a><?php endif; ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>

  <?php $freed = isset($_GET['freed']) ? (int)$_GET['freed'] : -1; if ($freed >= 0): ?>
    <div class="note-box" style="background:#eef7f0">
      <b>تم الحذف</b>
      <p style="margin:6px 0 0">
        <?php if (isset($_GET['delcode'])): ?>الطلب <b><?= esc((string)$_GET['delcode']) ?></b> اتحذف.<?php endif; ?>
        <?php if (isset($_GET['delcount'])): ?><b><?= (int)$_GET['delcount'] ?></b> طلب اتحذفوا.<?php endif; ?>
        المساحة اللي اتفرغت: <b><?= $freed >= 1048576 ? number_format($freed / 1048576, 1) . ' ميجا' : number_format($freed / 1024, 0) . ' كيلو' ?></b>.
      </p>
    </div>
  <?php endif; ?>
  <?php if (isset($_GET['delerr'])): ?><div class="note-box" style="background:#fdf3f3"><b>مفيش طلب بالكود ده.</b></div><?php endif; ?>
  <div class="panel">
    <h2>حذف طلب بالكود</h2>
    <?php if ($delPreview): ?>
      <div class="note-box" style="background:#fdf3f3">
        <b>متأكد إنك عايز تحذف الطلب ده؟</b>
        <p style="margin:6px 0 0">رقم الطلب <b><?= esc($delPreview['code']) ?></b> — العميل <b><?= esc($delPreview['name']) ?></b> — الإجمالي <b><?= money($delPreview['total']) ?></b></p>
        <p class="muted small" style="margin:6px 0 0">هيتحذف معاه الإيصال وصور الاستبدال، ومش هينفع نرجّعه.</p>
        <form method="post" style="margin-top:10px"><input type="hidden" name="csrf" value="<?= csrf() ?>"><input type="hidden" name="action" value="delcode"><input type="hidden" name="stage" value="confirm"><input type="hidden" name="code" value="<?= esc($delPreview['code']) ?>"><button class="btn primary">أيوه، احذف <?= esc($delPreview['code']) ?></button></form>
      </div>
    <?php else: ?>
      <form method="post" style="display:flex;gap:8px;flex-wrap:wrap;align-items:flex-end">
        <input type="hidden" name="csrf" value="<?= csrf() ?>"><input type="hidden" name="action" value="delcode"><input type="hidden" name="stage" value="preview">
        <label style="flex:1 1 220px">رقم الطلب (الكود)<input name="code" placeholder="مثال: E261219C556" required></label>
        <button class="btn">معاينة الحذف</button>
      </form>
      <p class="muted small" style="margin:8px 0 0">الحذف بالكود بس، مش بالترتيب في الجدول. هتشوف الكود واسم العميل والإجمالي قبل التأكيد.</p>
    <?php endif; ?>
  </div>

  <div class="panel">
    <h2>حذف طلبات بحالة معينة</h2>
    <?php if (isset($_GET['typederr'])): ?><div class="note-box" style="background:#fdf3f3;margin-bottom:10px">ماحذفتش حاجة: لازم تكتب كلمة «حذف» في الخانة عشان تأكد حذف كل الطلبات.</div><?php endif; ?>
    <?php if ($bulkPreview): ?>
      <div class="note-box" style="background:#fdf3f3">
        <b><?= count($bulkPreview['rows']) ?> طلب<?= $bulkPreview['all'] ? ' (كل الطلبات)' : ' بحالة «' . esc(status_label($bulkPreview['status'])) . '»' ?> — بإجمالي <?= money((float)$bulkPreview['total']) ?></b>
        <?php if (!$bulkPreview['rows']): ?>
          <p class="muted" style="margin:6px 0 0">مفيش طلبات بالحالة دي.</p>
        <?php else: ?>
          <p class="small" style="margin:6px 0 0;word-break:break-word"><?= esc(implode(' · ', array_map(function ($r) { return $r['code'] . ' — ' . $r['name'] . ' — ' . money($r['total']); }, $bulkPreview['all'] ? $bulkPreview['rows'] : array_slice($bulkPreview['rows'], 0, 50)))) ?><?= (!$bulkPreview['all'] && count($bulkPreview['rows']) > 50) ? ' …' : '' ?></p>
          <form method="post" style="margin-top:10px" id="bulkConfirmForm">
            <input type="hidden" name="csrf" value="<?= csrf() ?>"><input type="hidden" name="action" value="delbulk"><input type="hidden" name="stage" value="confirm"><input type="hidden" name="status" value="<?= esc($bulkPreview['status']) ?>">
            <?php foreach ($bulkPreview['rows'] as $r): ?><input type="hidden" name="ids[]" value="<?= (int)$r['id'] ?>"><?php endforeach; ?>
            <?php if ($bulkPreview['all']): ?>
              <p class="small" style="margin:0 0 6px;color:#8a1c1c"><b>ده هيمسح كل الطلبات اللي فوق. مفيش رجوع.</b> اكتب كلمة <b>حذف</b> في الخانة دي عشان الزرار يشتغل.</p>
              <input name="typed" id="typedDel" autocomplete="off" placeholder="اكتب: حذف" style="max-width:180px;margin-bottom:8px">
            <?php endif; ?>
            <button class="btn primary" id="bulkGoBtn" <?= $bulkPreview['all'] ? 'disabled' : '' ?>>أيوه، احذف <?= count($bulkPreview['rows']) ?> طلب</button>
          </form>
          <?php if ($bulkPreview['all']): ?>
          <script>
          (function(){var i=document.getElementById('typedDel'),b=document.getElementById('bulkGoBtn');
          if(i&&b){i.addEventListener('input',function(){b.disabled=(i.value.trim()!=='حذف');});}})();
          </script>
          <?php endif; ?>
        <?php endif; ?>
      </div>
    <?php else: ?>
      <form method="post" style="display:flex;gap:8px;flex-wrap:wrap;align-items:flex-end">
        <input type="hidden" name="csrf" value="<?= csrf() ?>"><input type="hidden" name="action" value="delbulk"><input type="hidden" name="stage" value="preview">
        <label style="flex:1 1 200px">الحالة
          <select name="status"><?php foreach (ORDER_STATUSES as $k => $lab): ?><option value="<?= esc($k) ?>"><?= esc($lab) ?></option><?php endforeach; ?><option value="all">الكل (كل الطلبات)</option></select>
        </label>
        <button class="btn">معاينة العدد والأكواد</button>
      </form>
      <p class="muted small" style="margin:8px 0 0">مفيش حاجة بتتحذف قبل ما تشوف العدد والأكواد وتأكد.</p>
    <?php endif; ?>
  </div>
    <?php endif; ?>
  </div>
<?php endif; ?>
<?php require __DIR__ . '/includes/footer.php'; ?>
<script>
(function () {
  function done(b) { var t = b.textContent; b.textContent = 'تم النسخ ✓'; setTimeout(function () { b.textContent = t; }, 1800); }
  function fb(text, b) { var ta = document.createElement('textarea'); ta.value = text; ta.style.position = 'fixed'; ta.style.top = '-1000px'; document.body.appendChild(ta); ta.select(); ta.setSelectionRange(0, text.length); try { document.execCommand('copy'); done(b); } catch (e) { alert('انسخ الرقم يدويًا: ' + text); } document.body.removeChild(ta); }
  document.addEventListener('click', function (e) {
    var b = e.target.closest ? e.target.closest('.copy-num') : null;
    if (!b) return; e.preventDefault();
    var text = b.getAttribute('data-copy') || '';
    if (navigator.clipboard && window.isSecureContext) { navigator.clipboard.writeText(text).then(function () { done(b); }, function () { fb(text, b); }); } else { fb(text, b); }
  });
})();
</script>
