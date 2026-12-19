<?php
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/lang.php';
start_session();
$pageTitle = L('تتبع طلب الاستبدال', 'Track exchange request');
$code = trim((string)($_REQUEST['code'] ?? ''));
$phone = trim((string)($_REQUEST['phone'] ?? ''));
$isNew = isset($_GET['new']);
$err = ''; $ok = ''; $req = null; $events = [];

function ex_req_load(int $id): array {
  $st = db()->prepare('SELECT r.*, p1.name_en AS item_en, p2.name_en AS repl_en FROM return_requests r LEFT JOIN order_items oi ON oi.id=r.item_id LEFT JOIN products p1 ON p1.id=oi.product_id LEFT JOIN products p2 ON p2.id=r.replacement_id WHERE r.id=?');
  $st->execute([$id]); $row = $st->fetch(); return $row ?: [];
}
function ex_req_log(int $rid, string $status): void {
  $st = db()->prepare('SELECT id FROM return_events WHERE req_id=? AND status=? ORDER BY id DESC LIMIT 1');
  $st->execute([$rid, $status]);
  $eid = $st->fetchColumn();
  if ($eid) {
    db()->prepare('UPDATE return_events SET hidden=1 WHERE req_id=? AND status=? AND id<>?')->execute([$rid, $status, $eid]);
    db()->prepare('UPDATE return_events SET hidden=0 WHERE id=?')->execute([$eid]);
    return;
  }
  db()->prepare('INSERT INTO return_events (req_id, status) VALUES (?,?)')->execute([$rid, $status]);
}

if ($code !== '' && $phone !== '') {
  $st = db()->prepare('SELECT r.*, p1.name_en AS item_en, p2.name_en AS repl_en FROM return_requests r LEFT JOIN order_items oi ON oi.id=r.item_id LEFT JOIN products p1 ON p1.id=oi.product_id LEFT JOIN products p2 ON p2.id=r.replacement_id WHERE r.req_no=? LIMIT 1');
  $st->execute([strtoupper($code)]);
  $r = $st->fetch();
  if ($r && norm_phone($r['phone']) === norm_phone($phone)) {
    $req = $r;
  } else {
    $ip = substr((string)($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45);
    db()->prepare('INSERT INTO track_tries (ip) VALUES (?)')->execute([$ip]);
    $err = L('مفيش طلب استبدال بالكود والرقم دول. اتأكد من رقم طلب الاستبدال ورقم الموبايل.', 'No exchange request matches that code and phone. Check the exchange request number and the phone number.');
  }
}

if ($req && $_SERVER['REQUEST_METHOD'] === 'POST') {
  csrf_check();
  $act = (string)($_POST['action'] ?? '');
  if ($act === 'cancel') {
    if (!in_array($req['status'], ['review', 'accepted'], true)) {
      $err = L('مينفعش تلغي الطلب في حالته الحالية. كلمنا على واتساب لو محتاج مساعدة.', 'The request cannot be cancelled in its current state. Message us on WhatsApp if you need help.');
    } else {
      db()->prepare('UPDATE return_requests SET status=?, cancelled_by=? WHERE id=?')->execute(['cancelled', 'customer', $req['id']]);
      ex_req_log((int)$req['id'], 'cancelled');
      $ok = L('تم إلغاء طلب الاستبدال.', 'The exchange request was cancelled.');
      $req = ex_req_load((int)$req['id']);
    }
  }
  if ($act === 'resubmit') {
    if ($req['status'] !== 'rejected') {
      $err = L('مينفعش تبعت إيصال تاني في الحالة دي.', 'A new receipt cannot be sent in this state.');
    } else {
      $f = $_FILES['receipt'] ?? null;
      if (!$f || ($f['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        $err = L('اختار صورة الإيصال.', 'Choose the receipt photo.');
      } elseif ($f['error'] !== UPLOAD_ERR_OK) {
        $err = L('فشل رفع الإيصال، جرّب تاني.', 'The receipt did not upload, try again.');
      } elseif ($f['size'] > 6 * 1024 * 1024) {
        $err = L('الإيصال لازم يكون أقل من 6 ميجا.', 'The receipt must be under 6 MB.');
      } else {
        $ext = strtolower(pathinfo($f['name'], PATHINFO_EXTENSION));
        if (!in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true)) {
          $err = L('الإيصال لازم يكون صورة jpg أو png أو webp.', 'The receipt must be a jpg, png or webp image.');
        } else {
          $dir = __DIR__ . '/uploads/returns';
          if (!is_dir($dir)) { @mkdir($dir, 0755, true); }
          if (!is_file($dir . '/.htaccess')) { @file_put_contents($dir . '/.htaccess', "Require all denied\nDeny from all\n"); }
          $nm = 'rcp_' . bin2hex(random_bytes(8)) . '.' . $ext;
          if (!@move_uploaded_file($f['tmp_name'], $dir . '/' . $nm)) {
            $err = L('فشل حفظ الإيصال.', 'Saving the receipt failed.');
          } else {
            $old = (string)($req['receipt'] ?? '');
            db()->prepare('UPDATE return_requests SET receipt_prev=?, receipt=?, receipt_at=NOW(), status=?, resubmit_count=resubmit_count+1 WHERE id=?')
              ->execute([$old, $nm, 'review', $req['id']]);
            $st = db()->prepare('SELECT id FROM return_events WHERE req_id=? AND status=? ORDER BY id DESC LIMIT 1');
            $st->execute([$req['id'], 'review']);
            $eid = $st->fetchColumn();
            if ($eid) { db()->prepare('UPDATE return_events SET hidden=1 WHERE req_id=? AND status=? AND id<>?')->execute([$req['id'], 'review', $eid]); db()->prepare('UPDATE return_events SET hidden=0 WHERE id=?')->execute([$eid]); }
            else { db()->prepare('INSERT INTO return_events (req_id, status) VALUES (?,?)')->execute([$req['id'], 'review']); }
            $ok = L('وصلنا الإيصال الجديد وبنراجعه من تاني.', 'We received the new receipt and are reviewing the request again.');
            $req = ex_req_load((int)$req['id']);
          }
        }
      }
    }
  }
  if ($act === 'receipt' && $req['status'] !== 'cancelled' && $req['status'] !== 'rejected') {
    $f = $_FILES['receipt'] ?? null;
    if (!$f || ($f['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
      $err = L('اختار صورة الإيصال الأول.', 'Choose the receipt photo first.');
    } elseif ($f['error'] !== UPLOAD_ERR_OK) {
      $err = L('فشل رفع الإيصال، جرّب تاني.', 'The receipt did not upload, try again.');
    } elseif ($f['size'] > 6 * 1024 * 1024) {
      $err = L('الإيصال لازم يكون أقل من 6 ميجا.', 'The receipt must be under 6 MB.');
    } else {
      $ext = strtolower(pathinfo($f['name'], PATHINFO_EXTENSION));
      if (!in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true)) {
        $err = L('الإيصال لازم يكون صورة jpg أو png أو webp.', 'The receipt must be a jpg, png or webp image.');
      } else {
        $dir = __DIR__ . '/uploads/returns';
        if (!is_dir($dir)) { @mkdir($dir, 0755, true); }
        if (!is_file($dir . '/.htaccess')) { @file_put_contents($dir . '/.htaccess', "Require all denied\nDeny from all\n"); }
        $nm = 'rcp_' . bin2hex(random_bytes(8)) . '.' . $ext;
        if (!@move_uploaded_file($f['tmp_name'], $dir . '/' . $nm)) {
          $err = L('فشل حفظ الإيصال.', 'Saving the receipt failed.');
        } else {
          $old = (string)($req['receipt'] ?? '');
          if ($old !== '' && is_file($dir . '/' . basename($old))) @unlink($dir . '/' . basename($old));
          db()->prepare('UPDATE return_requests SET receipt=?, receipt_at=NOW() WHERE id=?')->execute([$nm, $req['id']]);
          $ok = L('تم رفع الإيصال.', 'The receipt was uploaded.');
          $req = ex_req_load((int)$req['id']);
        }
      }
    }
  }
}

if ($req) {
  $ev = db()->prepare('SELECT * FROM return_events WHERE req_id=? AND hidden=0 ORDER BY id');
  $ev->execute([$req['id']]);
  $events = $ev->fetchAll();
  if (!$events) $events = [['status' => $req['status'], 'created_at' => $req['created_at']]];
}
require __DIR__ . '/includes/header.php';
?>
<h1 class="page-title"><?= esc(L('تتبع طلب الاستبدال', 'Track exchange request')) ?></h1>

<?php if ($isNew && $req): ?>
  <div class="note-box" style="background:#f2fbf4;border-color:#bfe3c8;margin-bottom:12px">
    <b><?= esc(L('تم إرسال طلب الاستبدال ✅', 'Exchange request sent ✅')) ?></b>
    <p style="margin:6px 0 0"><?= esc(L('رقم طلب الاستبدال: ', 'Exchange request number: ')) ?><b><?= esc($req['req_no']) ?></b></p>
    <p class="muted small" style="margin:6px 0 0"><?= esc(L('احفظ الرقم ده، وتقدر تتابع منه في أي وقت من صفحة تتبع طلب الاستبدال.', 'Keep this number. You can track the request with it any time from the exchange tracking page.')) ?></p>
    <button type="button" class="btn sm copy-num" data-copy="<?= esc($req['req_no']) ?>" style="margin-top:8px"><?= esc(L('كوبي', 'Copy')) ?></button>
  </div>
<?php endif; ?>

<?php if ($req): $cur = $req['status']; ?>
  <?php if ($ok): ?><div class="note-box" style="background:#f2fbf4;border-color:#bfe3c8"><?= esc($ok) ?></div><?php endif; ?>
  <?php if ($err): ?><div class="alert"><?= esc($err) ?></div><?php endif; ?>
  <div class="panel">
    <p class="muted small" style="margin:0 0 6px"><?= esc(L('حالة طلب الاستبدال', 'Exchange request status')) ?></p>
    <h2 style="margin:0 0 4px"><span class="badge <?= esc($cur) ?>"><?= esc(rlabel($cur)) ?></span></h2>
    <?php if (rnote($cur) !== ''): ?><p class="muted" style="margin:6px 0 0"><?= esc(rnote($cur)) ?></p><?php endif; ?>
    <p class="muted"><?= esc(L('رقم طلب الاستبدال ', 'Exchange request ')) ?><b><?= esc($req['req_no']) ?></b> · <?= esc(L('طلب ', 'Order ')) ?><b><?= esc($req['code']) ?></b> · <?= esc(date('d/m/Y', strtotime($req['created_at']))) ?></p>
    <ul class="tl">
      <?php $lastIdx = count($events) - 1; foreach ($events as $i => $ev): ?>
        <li class="on <?= $i === $lastIdx ? 'now' : '' ?>">
          <div class="tl-t"><?= esc(rlabel($ev['status'])) ?></div>
          <div class="tl-d"><?= esc(fmt_dt($ev['created_at'])) ?></div>
        </li>
      <?php endforeach; ?>
    </ul>
  </div>

  <div class="panel">
    <h2><?= esc(L('تفاصيل الاستبدال', 'Exchange details')) ?></h2>
    <table class="table">
      <tr><th><?= esc(L('القطعة اللي بترجع', 'Item being returned')) ?></th><td><?= esc(is_en() && !empty($req['item_en']) ? $req['item_en'] : $req['product']) ?></td></tr>
      <tr><th><?= esc(L('البديل', 'Replacement')) ?></th><td><?= esc(is_en() && !empty($req['repl_en']) ? $req['repl_en'] : ($req['replacement_name'] ?? '')) ?></td></tr>
      <?php if ((int)($req['amount_confirmed'] ?? 0) === 1): ?>
        <tr><th><?= esc(L('فرق السعر', 'Price difference')) ?></th><td><?= (float)$req['diff_amount'] >= 0 ? money($req['diff_amount']) : esc(L('رصيد لك ', 'Credit for you ')) . money(abs((float)$req['diff_amount'])) ?></td></tr>
        <tr><th><?= esc(L('الشحن', 'Shipping')) ?></th><td><?php if ((int)$req['our_fault'] === 1): ?><?= esc(L('علينا لأن العيب من عندنا', 'On us, the fault is ours')) ?><?php else: ?><?= money($req['ship_amount']) ?><?php endif; ?></td></tr>
        <tr><th><?= esc(L('المطلوب', 'Amount due')) ?></th><td><b><?php $t = (float)$req['total_due']; echo $t > 0 ? money($t) : ($t < 0 ? esc(L('رصيد لك ', 'Credit for you ')) . money(abs($t)) : esc(L('مفيش مبلغ مطلوب', 'No payment required'))); ?></b></td></tr>
      <?php else: ?>
        <tr><th><?= esc(L('المبلغ', 'Amount')) ?></th><td><span class="muted"><?= esc(L('هنأكد المبلغ بعد المراجعة.', 'We will confirm the amount after review.')) ?></span></td></tr>
      <?php endif; ?>
    </table>
    <?php if (in_array($cur, ['rejected', 'review'], true) && trim((string)($req['admin_note'] ?? '')) !== '' && ((int)($req['resubmit_count'] ?? 0) > 0 || $cur === 'rejected')): ?>
      <div class="note-box" style="background:#fdf3f3;border-color:#f0c0c0;margin-top:12px">
        <b><?= esc(L('سبب الرفض', 'Reason for rejection')) ?></b>
        <p style="margin:6px 0 0"><?= nl2br(esc($req['admin_note'])) ?></p>
      </div>
    <?php endif; ?>
    <?php if ((int)$req['our_fault'] === 1 && $cur !== 'rejected'): ?>
      <p class="muted small" style="margin:10px 0 0"><?= esc(L('الشحن علينا لأن العيب من عندنا. الاسترجاع بيتأكد بعد ما نستلم القطعة ونفحصها.', 'We cover the shipping because the fault is ours. The return is confirmed after we receive and inspect the item.')) ?></p>
    <?php endif; ?>
  </div>

  <?php if ($cur === 'accepted'): $due = (float)$req['total_due']; ?>
    <div class="panel">
      <h2><?= esc(L('دفع فرق السعر', 'Paying the price difference')) ?></h2>
      <?php if ((int)($req['amount_confirmed'] ?? 0) !== 1): ?>
        <p class="muted"><?= esc(L('المبلغ لسه بيتأكد بعد المراجعة. هيتظهر هنا أول ما يتأكد.', 'The amount is still being confirmed after review. It appears here as soon as it is confirmed.')) ?></p>
      <?php elseif ($due <= 0): ?>
        <p><?= esc(L('مفيش مبلغ مطلوب منك. هنكمل استلام القطعة والبديل.', 'No payment is required from you. We will continue with collecting the item and sending the replacement.')) ?></p>
      <?php else: ?>
        <p><?= esc(L('المطلوب دفعه: ', 'Amount due: ')) ?><b><?= money($due) ?></b></p>
        <div class="pay-num">
          <span class="muted small" style="display:block"><?= esc(L('رقم فودافون كاش', 'Vodafone Cash number')) ?></span>
          <b dir="ltr" style="display:block;font-size:1.35rem;letter-spacing:.5px;margin-top:2px"><?= esc(setting('vodafone')) ?></b>
          <button type="button" class="btn sm copy-num" data-copy="<?= esc(setting('vodafone')) ?>" style="margin-top:8px"><?= esc(L('كوبي', 'Copy')) ?></button>
        </div>
        <?php if (!empty($req['receipt'])): ?>
          <p style="margin-top:12px"><span class="badge accepted"><?= esc(L('إيصال ✓', 'Receipt ✓')) ?></span> <span class="muted small"><?= esc(L('وصلنا إيصال التحويل، شكرًا.', 'We received the transfer receipt, thank you.')) ?></span></p>
        <?php endif; ?>
        <form method="post" enctype="multipart/form-data" style="margin-top:12px">
          <input type="hidden" name="csrf" value="<?= csrf() ?>">
          <input type="hidden" name="action" value="receipt">
          <input type="hidden" name="code" value="<?= esc($req['req_no']) ?>">
          <input type="hidden" name="phone" value="<?= esc(norm_phone($req['phone'])) ?>">
          <label><?= esc(!empty($req['receipt']) ? L('تغيير صورة الإيصال', 'Change the receipt photo') : L('صورة إيصال التحويل', 'Transfer receipt photo')) ?><input type="file" name="receipt" accept="image/*" required></label>
          <button class="btn primary"><?= esc(L('ارفع الإيصال', 'Upload the receipt')) ?></button>
        </form>
      <?php endif; ?>
    </div>
  <?php endif; ?>

  <?php if ($cur === 'rejected'): ?>
    <div class="panel">
      <h2><?= esc(L('ارفع إيصال تاني', 'Upload another receipt')) ?></h2>
      <p class="muted small"><?= esc(L('لو الرفض كان بسبب إن التحويل لسه ماوصلش أو الإيصال مش واضح، ارفع صورة تانية ونراجع الطلب من تاني. المبلغ ونفس رقم فودافون كاش زي ما هما.', 'If the rejection was because the transfer had not arrived or the receipt was not clear, upload another photo and we will review the request again. The amount and the same Vodafone Cash number stay as they are.')) ?></p>
      <div class="pay-num">
        <span class="muted small" style="display:block"><?= esc(L('رقم فودافون كاش', 'Vodafone Cash number')) ?></span>
        <b dir="ltr" style="display:block;font-size:1.35rem;letter-spacing:.5px;margin-top:2px"><?= esc(setting('vodafone')) ?></b>
        <button type="button" class="btn sm copy-num" data-copy="<?= esc(setting('vodafone')) ?>" style="margin-top:8px"><?= esc(L('كوبي', 'Copy')) ?></button>
      </div>
      <form method="post" enctype="multipart/form-data" style="margin-top:12px">
        <input type="hidden" name="csrf" value="<?= csrf() ?>">
        <input type="hidden" name="action" value="resubmit">
        <input type="hidden" name="code" value="<?= esc($req['req_no']) ?>">
        <input type="hidden" name="phone" value="<?= esc(norm_phone($req['phone'])) ?>">
        <label><?= esc(L('صورة الإيصال الجديدة', 'The new receipt photo')) ?><input type="file" name="receipt" accept="image/*" required></label>
        <button class="btn primary"><?= esc(L('ارفع إيصال تاني', 'Upload another receipt')) ?></button>
      </form>
    </div>
  <?php endif; ?>

  <?php if (in_array($cur, ['review', 'accepted'], true)): ?>
    <div class="panel">
      <h2><?= esc(L('إلغاء الطلب', 'Cancel the request')) ?></h2>
      <p class="muted small"><?= esc(L('تقدر تلغي طلب الاستبدال طول ما هو قيد المراجعة أو مقبول. بعد استلام القطعة مينفعش يتلغي.', 'You can cancel the exchange request while it is under review or accepted. Once we receive the item it cannot be cancelled.')) ?></p>
      <form method="post" onsubmit="return confirm(<?= esc(json_encode(L('متأكد إنك عايز تلغي طلب الاستبدال؟', 'Are you sure you want to cancel the exchange request?'), JSON_UNESCAPED_UNICODE)) ?>)">
        <input type="hidden" name="csrf" value="<?= csrf() ?>">
        <input type="hidden" name="action" value="cancel">
        <input type="hidden" name="code" value="<?= esc($req['req_no']) ?>">
        <input type="hidden" name="phone" value="<?= esc(norm_phone($req['phone'])) ?>">
        <button class="btn sm danger"><?= esc(L('إلغاء طلب الاستبدال', 'Cancel the exchange request')) ?></button>
      </form>
    </div>
  <?php endif; ?>
<?php else: ?>
  <div class="panel">
    <?php if ($err): ?><div class="alert"><?= esc($err) ?></div><?php endif; ?>
    <p class="muted small"><?= esc(L('اكتب رقم طلب الاستبدال ورقم الموبايل اللي طلبت بيه عشان تشوف حالة طلب الاستبدال.', 'Enter the exchange request number and the phone you ordered with to see the request status.')) ?></p>
    <form method="get">
      <label><?= esc(L('رقم طلب الاستبدال', 'Exchange request number')) ?><input name="code" value="<?= esc($code) ?>" placeholder="R2612..." required></label>
      <label><?= esc(L('رقم الموبايل', 'Phone number')) ?><input name="phone" value="<?= esc($phone) ?>" inputmode="tel" placeholder="01xxxxxxxxx" required></label>
      <button class="btn primary"><?= esc(L('اعرض الطلب', 'Show the request')) ?></button>
    </form>
    <p class="muted small" style="margin-top:12px"><a class="ulink" href="exchange.php"><?= esc(L('محتاج تعمل طلب استبدال جديد؟', 'Need to start a new exchange request?')) ?></a></p>
  </div>
<?php endif; ?>
<script>
(function () {
  function done(b) { var t = b.textContent; b.textContent = <?= json_encode(L('تم النسخ ✓', 'Copied ✓')) ?>; setTimeout(function () { b.textContent = t; }, 1800); }
  function fb(text, b) { var ta = document.createElement('textarea'); ta.value = text; ta.style.position = 'fixed'; ta.style.top = '-1000px'; document.body.appendChild(ta); ta.select(); ta.setSelectionRange(0, text.length); try { document.execCommand('copy'); done(b); } catch (e) { alert(<?= json_encode(L('انسخ الرقم يدويًا: ', 'Copy the number manually: ')) ?> + text); } document.body.removeChild(ta); }
  document.addEventListener('click', function (e) {
    var b = e.target.closest ? e.target.closest('.copy-num') : null;
    if (!b) return; e.preventDefault();
    var text = b.getAttribute('data-copy') || '';
    if (navigator.clipboard && window.isSecureContext) { navigator.clipboard.writeText(text).then(function () { done(b); }, function () { fb(text, b); }); } else { fb(text, b); }
  });
})();
</script>
<?php require __DIR__ . '/includes/footer.php'; ?>
