<?php
$active = 'returns'; $title = 'طلبات الاستبدال';
require __DIR__ . '/includes/auth.php';
$a = require_admin();

function ret_log(int $rid, string $status): void {
  if ($status !== 'rejected') { db()->prepare('UPDATE return_events SET hidden=1 WHERE req_id=? AND status=?')->execute([$rid, 'rejected']); }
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

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'status') {
  csrf_check();
  $id = (int)($_POST['id'] ?? 0);
  $stt = (string)($_POST['status'] ?? '');
  $note = trim((string)($_POST['admin_note'] ?? ''));
  if ($id && isset(RETURN_STATUSES[$stt])) {
    db()->prepare('UPDATE return_requests SET status=?, admin_note=? WHERE id=?')->execute([$stt, $note, $id]);
    ret_log($id, $stt);
  }
  header('Location: returns.php'); exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'amount') {
  csrf_check();
  $id = (int)($_POST['id'] ?? 0);
  if ($id) {
    $st = db()->prepare('SELECT * FROM return_requests WHERE id=?'); $st->execute([$id]); $r = $st->fetch();
    if ($r) {
      $ourFault = isset($_POST['our_fault']) && $_POST['our_fault'] === '1';
      $ship = $ourFault ? 0.0 : (float)str_replace(',', '.', (string)($_POST['ship'] ?? $r['ship_amount']));
      $diff = (float)$r['diff_amount'];
      $total = round($diff + $ship, 2);
      db()->prepare('UPDATE return_requests SET our_fault=?, ship_amount=?, total_due=?, amount_confirmed=1 WHERE id=?')
        ->execute([$ourFault ? 1 : 0, $ship, $total, $id]);
    }
  }
  header('Location: returns.php'); exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'del') {
  csrf_check();
  $id = (int)($_POST['id'] ?? 0);
  if ($id) {
    $st = db()->prepare('SELECT images FROM return_requests WHERE id=?'); $st->execute([$id]);
    $imgs = json_decode(($st->fetch()['images'] ?? '[]') ?: '[]', true) ?: [];
    foreach ($imgs as $im) { if (is_file(__DIR__ . '/../uploads/returns/' . $im)) @unlink(__DIR__ . '/../uploads/returns/' . $im); }
    db()->prepare('DELETE FROM return_events WHERE req_id=?')->execute([$id]);
    db()->prepare('DELETE FROM return_requests WHERE id=?')->execute([$id]);
  }
  header('Location: returns.php'); exit;
}

$rows = db()->query('SELECT * FROM return_requests ORDER BY id DESC')->fetchAll();
// حساب «مشاهدة بس»: موبايل العميل مقصوص من السيرفر
$custMasked = admin_view_only_here();
require __DIR__ . '/includes/header.php';
?>
<?php if (!$rows): ?>
  <p class="muted">لسه مفيش طلبات استبدال.</p>
<?php else: ?>
  <?php foreach ($rows as $r): $imgs = json_decode(($r['images'] ?? '[]') ?: '[]', true) ?: []; $cur = $r['status']; ?>
  <div class="panel">
    <h2 style="margin:0 0 6px">طلب استبدال <?= esc($r['req_no']) ?> <span class="badge <?= esc($cur) ?>"><?= esc(ret_status_label($cur)) ?></span></h2>
    <p class="muted small" style="margin:0 0 8px"><?= esc(fmt_dt($r['created_at'])) ?> · طلب <a class="ulink" href="orders.php?id=<?= (int)$r['order_id'] ?>"><?= esc($r['code']) ?></a> · <?= esc($r['name']) ?> · <?php if ($custMasked): ?><b dir="ltr" style="letter-spacing:.5px"><?= esc(mask_phone((string)$r['phone'])) ?></b> <span class="muted small">(الرقم الكامل للتعديل الكامل بس)</span><?php else: ?><a class="ulink" href="tel:<?= esc($r['phone']) ?>"><?= esc($r['phone']) ?></a><?php endif; ?></p>

    <table class="table">
      <tr><th>القطعة اللي بترجع</th><td><?= esc($r['product']) ?></td></tr>
      <tr><th>البديل</th><td><?= esc($r['replacement_name'] ?: '—') ?></td></tr>
      <tr><th>ملاحظة العميل</th><td><?= nl2br(esc($r['reason'])) ?></td></tr>
      <tr><th>إيصال التحويل</th><td><?php if ((int)($r['resubmit_count'] ?? 0) > 0): ?><div style="margin-bottom:6px"><span class="badge" style="background:#fdf5e6;color:#8a6a1c">إعادة إرسال إيصال بعد الرفض (<?= (int)$r['resubmit_count'] ?>)</span></div><?php endif; ?><?php if (!empty($r['receipt'])): ?><span class="badge accepted">إيصال ✓</span> <a class="ulink" target="_blank" rel="noopener" href="return-photo.php?req=<?= (int)$r['id'] ?>&receipt=1">افتح الإيصال</a> <span class="muted small"><?= esc(fmt_dt($r['receipt_at'] ?? '')) ?></span><?php else: ?><span class="muted">لسه مرفعش إيصال</span><?php endif; ?>
        <?php if (!empty($r['receipt_prev'])): ?><div style="margin-top:6px" class="small">الإيصال السابق: <a class="ulink" target="_blank" rel="noopener" href="return-photo.php?req=<?= (int)$r['id'] ?>&prev=1">افتح الإيصال السابق</a></div><?php endif; ?></td></tr>
      <?php if (($r['status'] ?? '') === 'cancelled'): ?><tr><th>ملاحظة</th><td><b style="color:#a3522b">العميل لغى الطلب بنفسه</b></td></tr><?php endif; ?>
      <tr><th>الصور</th><td><?php foreach ($imgs as $i2 => $im): ?><a href="return-photo.php?req=<?= (int)$r['id'] ?>&n=<?= (int)$i2 ?>" target="_blank" rel="noopener"><img src="return-photo.php?req=<?= (int)$r['id'] ?>&n=<?= (int)$i2 ?>" alt="" style="width:64px;height:64px;object-fit:cover;border-radius:8px;margin:2px"></a><?php endforeach; ?></td></tr>
    </table>

    <form method="post" style="margin-top:10px;display:flex;gap:10px;flex-wrap:wrap;align-items:flex-end">
      <input type="hidden" name="csrf" value="<?= csrf() ?>"><input type="hidden" name="action" value="amount"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
      <label style="flex:0 0 150px">فرق السعر<input value="<?= esc(number_format((float)$r['diff_amount'], 2, '.', '')) ?>" readonly></label>
      <label style="flex:0 0 130px">الشحن<input name="ship" inputmode="decimal" value="<?= esc(number_format((float)$r['ship_amount'], 2, '.', '')) ?>"></label>
      <label style="display:flex;gap:6px;align-items:center"><input type="checkbox" name="our_fault" value="1" <?= (int)$r['our_fault'] === 1 ? 'checked' : '' ?>> الخطأ من عندنا (الشحن علينا)</label>
      <div style="flex:0 0 auto"><div class="muted small">الإجمالي</div><b><?php $t = (float)$r['total_due']; echo $t > 0 ? money($t) : ($t < 0 ? 'رصيد للعميل ' . money(abs($t)) : '0.00 ج.م'); ?></b></div>
      <button class="btn sm <?= (int)$r['amount_confirmed'] === 1 ? '' : 'primary' ?>"><?= (int)$r['amount_confirmed'] === 1 ? 'تعديل المبلغ' : 'تأكيد المبلغ' ?></button>
      <?php if ((int)$r['amount_confirmed'] === 1): ?><span class="muted small">المبلغ ظاهر للعميل.</span><?php else: ?><span class="muted small">العميل لسه شايف «هنأكد المبلغ بعد المراجعة».</span><?php endif; ?>
    </form>

    <form method="post" style="margin-top:12px;display:flex;gap:10px;flex-wrap:wrap;align-items:flex-end">
      <input type="hidden" name="csrf" value="<?= csrf() ?>"><input type="hidden" name="action" value="status"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
      <label style="flex:0 0 170px">الحالة
        <select name="status">
          <?php foreach (RETURN_STATUSES as $k => $lbl): ?><option value="<?= esc($k) ?>" <?= $cur === $k ? 'selected' : '' ?>><?= esc($lbl) ?></option><?php endforeach; ?>
        </select>
      </label>
      <label style="flex:1 1 240px">سبب الرفض (بيظهر للعميل لو اخترت مرفوض)
        <input name="admin_note" value="<?= esc($r['admin_note'] ?? '') ?>" placeholder="مثال: القطعة مستخدمة أو مش من طلبنا">
      </label>
      <button class="btn">حفظ الحالة</button>
    </form>

    <?php if ($custMasked): ?>
    <p class="muted small" style="margin:12px 0 0">إرسال واتساب للعميل متاح للحسابات اللي عندها «تعديل كامل» على الطلبات بس.</p>
    <?php else: ?>
    <?php
      $waPhone = wa_intl($r['phone']);
      $waMsgs = [
        'مقبول' => 'مرحبًا ' . $r['name'] . '، طلب الاستبدال ' . $r['req_no'] . ' للطلب ' . $r['code'] . ' اتقبل. هنتواصل معاك لاستلام القطعة.',
        'مرفوض' => 'مرحبًا ' . $r['name'] . '، طلب الاستبدال ' . $r['req_no'] . ' للطلب ' . $r['code'] . ' اترفض. السبب: ' . trim((string)($r['admin_note'] ?: '—')) . '. لو عندك استفسار كلمنا.',
        'تم إرسال البديل' => 'مرحبًا ' . $r['name'] . '، البديل بتاع طلب الاستبدال ' . $r['req_no'] . ' اتبعتلك. شكرًا لصبرك.',
      ];
    ?>
    <details class="wa-menu" style="margin-top:12px">
      <summary class="btn sm">واتساب للعميل</summary>
      <div style="display:flex;flex-wrap:wrap;gap:8px;margin-top:8px">
        <?php foreach ($waMsgs as $lab => $txt): ?>
          <a class="btn sm" target="_blank" rel="noopener" href="https://wa.me/<?= esc($waPhone) ?>?text=<?= rawurlencode($txt) ?>"><?= esc($lab) ?></a>
        <?php endforeach; ?>
        <a class="btn sm" target="_blank" rel="noopener" href="https://wa.me/<?= esc($waPhone) ?>">رسالة فاضية</a>
      </div>
      <p class="muted small" style="margin:8px 0 0">بيفتح واتساب على <?= esc($waPhone) ?>. مفيش أي رسالة بتتبعت لوحدها.</p>
    </details>
    <?php endif; ?>

    <form method="post" style="margin-top:12px" onsubmit="return confirm('متأكد من حذف طلب الاستبدال؟')">
      <input type="hidden" name="csrf" value="<?= csrf() ?>"><input type="hidden" name="action" value="del"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
      <button class="btn sm danger">حذف طلب الاستبدال</button>
    </form>
  </div>
  <?php endforeach; ?>
<?php endif; ?>
<?php require __DIR__ . '/includes/footer.php'; ?>
