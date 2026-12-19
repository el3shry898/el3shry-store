<?php
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/functions.php';
start_session();
$pageTitle = 'تتبع طلب الاستبدال';
$code = trim((string)($_GET['code'] ?? $_POST['code'] ?? ''));
$phone = trim((string)($_GET['phone'] ?? $_POST['phone'] ?? ''));
$isNew = isset($_GET['new']);
$err = ''; $req = null; $events = [];
$tries = 0;

if ($code !== '' && $phone !== '') {
  $ip = substr((string)($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45);
  $st = db()->prepare('SELECT COUNT(*) c FROM track_tries WHERE ip=? AND created_at > DATE_SUB(NOW(), INTERVAL 15 MINUTE)');
  $st->execute([$ip]); $tries = (int)($st->fetch()['c'] ?? 0);
  if ($tries >= 8) {
    $err = 'محاولات كتير على نفس الجهاز. استنى ربع ساعة وجرب تاني.';
  } else {
    $st = db()->prepare('SELECT * FROM return_requests WHERE req_no=? LIMIT 1');
    $st->execute([strtoupper($code)]);
    $r = $st->fetch();
    if ($r && norm_phone($r['phone']) === norm_phone($phone)) {
      $req = $r;
      $ev = db()->prepare('SELECT * FROM return_events WHERE req_id=? AND hidden=0 ORDER BY id');
      $ev->execute([$r['id']]);
      $events = $ev->fetchAll();
      if (!$events) $events = [['status' => $r['status'], 'created_at' => $r['created_at']]];
    } else {
      db()->prepare('INSERT INTO track_tries (ip) VALUES (?)')->execute([$ip]);
      $err = 'مفيش طلب استبدال بالكود والرقم دول. اتأكد من رقم طلب الاستبدال ورقم الموبايل.';
    }
  }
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
    <?php if ($cur === 'rejected' && trim((string)($req['admin_note'] ?? '')) !== ''): ?>
      <div class="note-box" style="background:#fdf3f3;border-color:#f0c0c0;margin-top:12px">
        <b>سبب الرفض</b>
        <p style="margin:6px 0 0"><?= nl2br(esc($req['admin_note'])) ?></p>
      </div>
    <?php endif; ?>
    <?php if ((int)$req['our_fault'] === 1 && $cur !== 'rejected'): ?>
      <p class="muted small" style="margin:10px 0 0">الشحن علينا لأن العيب من عندنا. الاسترجاع بيتأكد بعد ما نستلم القطعة ونفحصها.</p>
    <?php endif; ?>
  </div>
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
