<?php
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/functions.php';
start_session();
$pageTitle = 'تتبع طلب الاستبدال';
$code = trim((string)($_REQUEST['code'] ?? ''));
$phone = trim((string)($_REQUEST['phone'] ?? ''));
$isNew = isset($_GET['new']);
$err = ''; $ok = ''; $req = null; $events = [];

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
  $st = db()->prepare('SELECT * FROM return_requests WHERE req_no=? LIMIT 1');
  $st->execute([strtoupper($code)]);
  $r = $st->fetch();
  if ($r && norm_phone($r['phone']) === norm_phone($phone)) {
    $req = $r;
  } else {
    $ip = substr((string)($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45);
    db()->prepare('INSERT INTO track_tries (ip) VALUES (?)')->execute([$ip]);
    $err = 'مفيش طلب استبدال بالكود والرقم دول. اتأكد من رقم طلب الاستبدال ورقم الموبايل.';
  }
}

if ($req && $_SERVER['REQUEST_METHOD'] === 'POST') {
  csrf_check();
  $act = (string)($_POST['action'] ?? '');
  if ($act === 'cancel') {
    if (!in_array($req['status'], ['review', 'accepted'], true)) {
      $err = 'مينفعش تلغي الطلب في حالته الحالية. كلمنا على واتساب لو محتاج مساعدة.';
    } else {
      db()->prepare('UPDATE return_requests SET status=?, cancelled_by=? WHERE id=?')->execute(['cancelled', 'customer', $req['id']]);
      ex_req_log((int)$req['id'], 'cancelled');
      $ok = 'تم إلغاء طلب الاستبدال.';
      $st = db()->prepare('SELECT * FROM return_requests WHERE id=?'); $st->execute([$req['id']]); $req = $st->fetch();
    }
  }
  if ($act === 'resubmit') {
    if ($req['status'] !== 'rejected') {
      $err = 'مينفعش تبعت إيصال تاني في الحالة دي.';
    } else {
      $f = $_FILES['receipt'] ?? null;
      if (!$f || ($f['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        $err = 'اختار صورة الإيصال.';
      } elseif ($f['error'] !== UPLOAD_ERR_OK) {
        $err = 'فشل رفع الإيصال، جرّب تاني.';
      } elseif ($f['size'] > 6 * 1024 * 1024) {
        $err = 'الإيصال لازم يكون أقل من 6 ميجا.';
      } else {
        $ext = strtolower(pathinfo($f['name'], PATHINFO_EXTENSION));
        if (!in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true)) {
          $err = 'الإيصال لازم يكون صورة jpg أو png أو webp.';
        } else {
          $dir = __DIR__ . '/uploads/returns';
          if (!is_dir($dir)) { @mkdir($dir, 0755, true); }
          if (!is_file($dir . '/.htaccess')) { @file_put_contents($dir . '/.htaccess', "Require all denied\nDeny from all\n"); }
          $nm = 'rcp_' . bin2hex(random_bytes(8)) . '.' . $ext;
          if (!@move_uploaded_file($f['tmp_name'], $dir . '/' . $nm)) {
            $err = 'فشل حفظ الإيصال.';
          } else {
            $old = (string)($req['receipt'] ?? '');
            db()->prepare('UPDATE return_requests SET receipt_prev=?, receipt=?, receipt_at=NOW(), status=?, resubmit_count=resubmit_count+1 WHERE id=?')
              ->execute([$old, $nm, 'review', $req['id']]);
            $st = db()->prepare('SELECT id FROM return_events WHERE req_id=? AND status=? ORDER BY id DESC LIMIT 1');
            $st->execute([$req['id'], 'review']);
            $eid = $st->fetchColumn();
            if ($eid) { db()->prepare('UPDATE return_events SET hidden=1 WHERE req_id=? AND status=? AND id<>?')->execute([$req['id'], 'review', $eid]); db()->prepare('UPDATE return_events SET hidden=0 WHERE id=?')->execute([$eid]); }
            else { db()->prepare('INSERT INTO return_events (req_id, status) VALUES (?,?)')->execute([$req['id'], 'review']); }
            $ok = 'وصلنا الإيصال الجديد وبنراجعه من تاني.';
            $st = db()->prepare('SELECT * FROM return_requests WHERE id=?'); $st->execute([$req['id']]); $req = $st->fetch();
          }
        }
      }
    }
  }
  if ($act === 'receipt' && $req['status'] !== 'cancelled' && $req['status'] !== 'rejected') {
    $f = $_FILES['receipt'] ?? null;
    if (!$f || ($f['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
      $err = 'اختار صورة الإيصال الأول.';
    } elseif ($f['error'] !== UPLOAD_ERR_OK) {
      $err = 'فشل رفع الإيصال، جرّب تاني.';
    } elseif ($f['size'] > 6 * 1024 * 1024) {
      $err = 'الإيصال لازم يكون أقل من 6 ميجا.';
    } else {
      $ext = strtolower(pathinfo($f['name'], PATHINFO_EXTENSION));
      if (!in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true)) {
        $err = 'الإيصال لازم يكون صورة jpg أو png أو webp.';
      } else {
        $dir = __DIR__ . '/uploads/returns';
        if (!is_dir($dir)) { @mkdir($dir, 0755, true); }
        if (!is_file($dir . '/.htaccess')) { @file_put_contents($dir . '/.htaccess', "Require all denied\nDeny from all\n"); }
        $nm = 'rcp_' . bin2hex(random_bytes(8)) . '.' . $ext;
        if (!@move_uploaded_file($f['tmp_name'], $dir . '/' . $nm)) {
          $err = 'فشل حفظ الإيصال.';
        } else {
          $old = (string)($req['receipt'] ?? '');
          if ($old !== '' && is_file($dir . '/' . basename($old))) @unlink($dir . '/' . basename($old));
          db()->prepare('UPDATE return_requests SET receipt=?, receipt_at=NOW() WHERE id=?')->execute([$nm, $req['id']]);
          $ok = 'تم رفع الإيصال.';
          $st = db()->prepare('SELECT * FROM return_requests WHERE id=?'); $st->execute([$req['id']]); $req = $st->fetch();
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
<h1 class="page-title">تتبع طلب الاستبدال</h1>

<?php if ($isNew && $req): ?>
  <div class="note-box" style="background:#f2fbf4;border-color:#bfe3c8;margin-bottom:12px">
    <b>تم إرسال طلب الاستبدال ✅</b>
    <p style="margin:6px 0 0">رقم طلب الاستبدال: <b><?= esc($req['req_no']) ?></b></p>
    <p class="muted small" style="margin:6px 0 0">احفظ الرقم ده، وتقدر تتابع منه في أي وقت من صفحة تتبع طلب الاستبدال.</p>
    <button type="button" class="btn sm copy-num" data-copy="<?= esc($req['req_no']) ?>" style="margin-top:8px">كوبي</button>
  </div>
<?php endif; ?>

<?php if ($req): $cur = $req['status']; ?>
  <?php if ($ok): ?><div class="note-box" style="background:#f2fbf4;border-color:#bfe3c8"><?= esc($ok) ?></div><?php endif; ?>
  <?php if ($err): ?><div class="alert"><?= esc($err) ?></div><?php endif; ?>
  <div class="panel">
    <p class="muted small" style="margin:0 0 6px">حالة طلب الاستبدال</p>
    <h2 style="margin:0 0 4px"><span class="badge <?= esc($cur) ?>"><?= esc(ret_status_label($cur)) ?></span></h2>
    <?php if (ret_status_note($cur) !== ''): ?><p class="muted" style="margin:6px 0 0"><?= esc(ret_status_note($cur)) ?></p><?php endif; ?>
    <p class="muted">رقم طلب الاستبدال <b><?= esc($req['req_no']) ?></b> · طلب <b><?= esc($req['code']) ?></b> · <?= esc(date('d/m/Y', strtotime($req['created_at']))) ?></p>
    <ul class="tl">
      <?php $lastIdx = count($events) - 1; foreach ($events as $i => $ev): ?>
        <li class="on <?= $i === $lastIdx ? 'now' : '' ?>">
          <div class="tl-t"><?= esc(ret_status_label($ev['status'])) ?></div>
          <div class="tl-d"><?= esc(fmt_dt($ev['created_at'])) ?></div>
        </li>
      <?php endforeach; ?>
    </ul>
  </div>

  <div class="panel">
    <h2>تفاصيل الاستبدال</h2>
    <table class="table">
      <tr><th>القطعة اللي بترجع</th><td><?= esc($req['product']) ?></td></tr>
      <tr><th>البديل</th><td><?= esc($req['replacement_name'] ?? '') ?></td></tr>
      <?php if ((int)($req['amount_confirmed'] ?? 0) === 1): ?>
        <tr><th>فرق السعر</th><td><?= (float)$req['diff_amount'] >= 0 ? money($req['diff_amount']) : 'رصيد لك ' . money(abs((float)$req['diff_amount'])) ?></td></tr>
        <tr><th>الشحن</th><td><?php if ((int)$req['our_fault'] === 1): ?>علينا لأن العيب من عندنا<?php else: ?><?= money($req['ship_amount']) ?><?php endif; ?></td></tr>
        <tr><th>المطلوب</th><td><b><?php $t = (float)$req['total_due']; echo $t > 0 ? money($t) : ($t < 0 ? 'رصيد لك ' . money(abs($t)) : 'مفيش مبلغ مطلوب'); ?></b></td></tr>
      <?php else: ?>
        <tr><th>المبلغ</th><td><span class="muted">هنأكد المبلغ بعد المراجعة.</span></td></tr>
      <?php endif; ?>
    </table>
    <?php if (in_array($cur, ['rejected', 'review'], true) && trim((string)($req['admin_note'] ?? '')) !== '' && ((int)($req['resubmit_count'] ?? 0) > 0 || $cur === 'rejected')): ?>
      <div class="note-box" style="background:#fdf3f3;border-color:#f0c0c0;margin-top:12px">
        <b>سبب الرفض</b>
        <p style="margin:6px 0 0"><?= nl2br(esc($req['admin_note'])) ?></p>
      </div>
    <?php endif; ?>
    <?php if ((int)$req['our_fault'] === 1 && $cur !== 'rejected'): ?>
      <p class="muted small" style="margin:10px 0 0">الشحن علينا لأن العيب من عندنا. الاسترجاع بيتأكد بعد ما نستلم القطعة ونفحصها.</p>
    <?php endif; ?>
  </div>

  <?php if ($cur === 'accepted'): $due = (float)$req['total_due']; ?>
    <div class="panel">
      <h2>دفع فرق السعر</h2>
      <?php if ((int)($req['amount_confirmed'] ?? 0) !== 1): ?>
        <p class="muted">المبلغ لسه بيتأكد بعد المراجعة. هيتظهر هنا أول ما يتأكد.</p>
      <?php elseif ($due <= 0): ?>
        <p>مفيش مبلغ مطلوب منك. هنكمل استلام القطعة والبديل.</p>
      <?php else: ?>
        <p>المطلوب دفعه: <b><?= money($due) ?></b></p>
        <div class="pay-num">
          <span class="muted small" style="display:block">رقم فودافون كاش</span>
          <b dir="ltr" style="display:block;font-size:1.35rem;letter-spacing:.5px;margin-top:2px"><?= esc(setting('vodafone')) ?></b>
          <button type="button" class="btn sm copy-num" data-copy="<?= esc(setting('vodafone')) ?>" style="margin-top:8px">كوبي</button>
        </div>
        <?php if (!empty($req['receipt'])): ?>
          <p style="margin-top:12px"><span class="badge accepted">إيصال ✓</span> <span class="muted small">وصلنا إيصال التحويل، شكرًا.</span></p>
        <?php endif; ?>
        <form method="post" enctype="multipart/form-data" style="margin-top:12px">
          <input type="hidden" name="csrf" value="<?= csrf() ?>">
          <input type="hidden" name="action" value="receipt">
          <input type="hidden" name="code" value="<?= esc($req['req_no']) ?>">
          <input type="hidden" name="phone" value="<?= esc(norm_phone($req['phone'])) ?>">
          <label><?= !empty($req['receipt']) ? 'تغيير صورة الإيصال' : 'صورة إيصال التحويل' ?><input type="file" name="receipt" accept="image/*" required></label>
          <button class="btn primary">ارفع الإيصال</button>
        </form>
      <?php endif; ?>
    </div>
  <?php endif; ?>

  <?php if ($cur === 'rejected'): ?>
    <div class="panel">
      <h2>ارفع إيصال تاني</h2>
      <p class="muted small">لو الرفض كان بسبب إن التحويل لسه ماوصلش أو الإيصال مش واضح، ارفع صورة تانية ونراجع الطلب من تاني. المبلغ ونفس رقم فودافون كاش زي ما هما.</p>
      <div class="pay-num">
        <span class="muted small" style="display:block">رقم فودافون كاش</span>
        <b dir="ltr" style="display:block;font-size:1.35rem;letter-spacing:.5px;margin-top:2px"><?= esc(setting('vodafone')) ?></b>
        <button type="button" class="btn sm copy-num" data-copy="<?= esc(setting('vodafone')) ?>" style="margin-top:8px">كوبي</button>
      </div>
      <form method="post" enctype="multipart/form-data" style="margin-top:12px">
        <input type="hidden" name="csrf" value="<?= csrf() ?>">
        <input type="hidden" name="action" value="resubmit">
        <input type="hidden" name="code" value="<?= esc($req['req_no']) ?>">
        <input type="hidden" name="phone" value="<?= esc(norm_phone($req['phone'])) ?>">
        <label>صورة الإيصال الجديدة<input type="file" name="receipt" accept="image/*" required></label>
        <button class="btn primary">ارفع إيصال تاني</button>
      </form>
    </div>
  <?php endif; ?>

  <?php if (in_array($cur, ['review', 'accepted'], true)): ?>
    <div class="panel">
      <h2>إلغاء الطلب</h2>
      <p class="muted small">تقدر تلغي طلب الاستبدال طول ما هو قيد المراجعة أو مقبول. بعد استلام القطعة مينفعش يتلغي.</p>
      <form method="post" onsubmit="return confirm('متأكد إنك عايز تلغي طلب الاستبدال؟')">
        <input type="hidden" name="csrf" value="<?= csrf() ?>">
        <input type="hidden" name="action" value="cancel">
        <input type="hidden" name="code" value="<?= esc($req['req_no']) ?>">
        <input type="hidden" name="phone" value="<?= esc(norm_phone($req['phone'])) ?>">
        <button class="btn sm danger">إلغاء طلب الاستبدال</button>
      </form>
    </div>
  <?php endif; ?>
<?php else: ?>
  <div class="panel">
    <?php if ($err): ?><div class="alert"><?= esc($err) ?></div><?php endif; ?>
    <p class="muted small">اكتب رقم طلب الاستبدال ورقم الموبايل اللي طلبت بيه عشان تشوف حالة طلب الاستبدال.</p>
    <form method="get">
      <label>رقم طلب الاستبدال<input name="code" value="<?= esc($code) ?>" placeholder="R2612..." required></label>
      <label>رقم الموبايل<input name="phone" value="<?= esc($phone) ?>" inputmode="tel" placeholder="01xxxxxxxxx" required></label>
      <button class="btn primary">اعرض الطلب</button>
    </form>
    <p class="muted small" style="margin-top:12px"><a class="ulink" href="exchange.php">محتاج تعمل طلب استبدال جديد؟</a></p>
  </div>
<?php endif; ?>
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
<?php require __DIR__ . '/includes/footer.php'; ?>
