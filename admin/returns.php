<?php
$active = 'returns'; $title = 'طلبات الاستبدال';
require __DIR__ . '/includes/auth.php';
$a = require_admin();
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'status') {
  csrf_check();
  $id = (int)($_POST['id'] ?? 0);
  $stt = (string)($_POST['status'] ?? '');
  if ($id && isset(RETURN_STATUSES[$stt])) {
    db()->prepare('UPDATE return_requests SET status=? WHERE id=?')->execute([$stt, $id]);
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
    db()->prepare('DELETE FROM return_requests WHERE id=?')->execute([$id]);
  }
  header('Location: returns.php'); exit;
}
$rows = db()->query('SELECT * FROM return_requests ORDER BY id DESC')->fetchAll();
require __DIR__ . '/includes/header.php';
?>
<?php if (!$rows): ?>
  <p class="muted">لسه مفيش طلبات استبدال.</p>
<?php else: ?>
  <div class="table-wrap">
  <table class="table cards">
    <thead><tr><th>الطلب</th><th>العميل</th><th>المنتج</th><th>السبب</th><th>الصور</th><th>الحالة</th></tr></thead>
    <tbody>
    <?php foreach ($rows as $r): $imgs = json_decode($r['images'] ?: '[]', true) ?: []; ?>
      <tr>
        <td data-label="الطلب"><b><?= esc($r['req_no']) ?></b><br><span class="muted small"><?= esc(fmt_dt($r['created_at'])) ?></span><br><a class="ulink" href="orders.php?id=<?= (int)$r['order_id'] ?>">طلب <?= esc($r['code']) ?></a></td>
        <td data-label="العميل"><?= esc($r['name']) ?><br><a class="ulink" href="tel:<?= esc($r['phone']) ?>"><?= esc($r['phone']) ?></a> · <a class="ulink" target="_blank" rel="noopener" href="https://wa.me/<?= esc(wa_intl($r['phone'])) ?>?text=<?= rawurlencode('بخصوص طلب الاستبدال ' . $r['req_no'] . ' للطلب ' . $r['code']) ?>">واتساب</a></td>
        <td data-label="المنتج"><?= esc($r['product']) ?></td>
        <td data-label="السبب"><?= nl2br(esc($r['reason'])) ?></td>
        <td data-label="الصور"><?php foreach ($imgs as $i2 => $im): ?><a href="return-photo.php?req=<?= (int)$r['id'] ?>&n=<?= (int)$i2 ?>" target="_blank" rel="noopener"><img src="return-photo.php?req=<?= (int)$r['id'] ?>&n=<?= (int)$i2 ?>" alt="" style="width:64px;height:64px;object-fit:cover;border-radius:8px;margin:2px"></a><?php endforeach; ?></td>
        <td data-label="الحالة">
          <form method="post" class="inline">
            <input type="hidden" name="csrf" value="<?= csrf() ?>">
            <input type="hidden" name="action" value="status">
            <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
            <select name="status">
              <?php foreach (RETURN_STATUSES as $k => $lbl): ?><option value="<?= esc($k) ?>" <?= $r['status'] === $k ? 'selected' : '' ?>><?= esc($lbl) ?></option><?php endforeach; ?>
            </select>
            <button class="btn sm">حفظ</button>
          </form>
          <form method="post" class="inline" onsubmit="return confirm('متأكد من حذف طلب الاستبدال؟')">
            <input type="hidden" name="csrf" value="<?= csrf() ?>">
            <input type="hidden" name="action" value="del">
            <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
            <button class="btn sm danger">حذف</button>
          </form>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  </div>
<?php endif; ?>
<?php require __DIR__ . '/includes/footer.php'; ?>
