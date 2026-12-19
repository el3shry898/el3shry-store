<?php
$active = 'reviews'; $title = 'المراجعات';
require __DIR__ . '/includes/auth.php';
$a = require_admin();
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  csrf_check();
  $id = (int)($_POST['id'] ?? 0);
  $act = (string)($_POST['action'] ?? '');
  if ($id && in_array($act, ['approve', 'reject', 'pending'], true)) {
    $map = ['approve' => 'approved', 'reject' => 'rejected', 'pending' => 'pending'];
    db()->prepare('UPDATE product_reviews SET status=? WHERE id=?')->execute([$map[$act], $id]);
  }
  if ($id && $act === 'del') db()->prepare('DELETE FROM product_reviews WHERE id=?')->execute([$id]);
  header('Location: reviews.php'); exit;
}
$filter = (string)($_GET['f'] ?? 'pending');
if (!in_array($filter, ['pending', 'approved', 'rejected', 'all'], true)) $filter = 'pending';
$sql = 'SELECT r.*, p.name_ar FROM product_reviews r LEFT JOIN products p ON p.id=r.product_id';
if ($filter !== 'all') $sql .= ' WHERE r.status=? ORDER BY r.id DESC';
else $sql .= ' ORDER BY r.id DESC';
$st = db()->prepare($sql);
if ($filter !== 'all') $st->execute([$filter]); else $st->execute();
$rows = $st->fetchAll();
$counts = ['pending' => 0, 'approved' => 0, 'rejected' => 0];
foreach (db()->query('SELECT status, COUNT(*) c FROM product_reviews GROUP BY status')->fetchAll() as $r) $counts[$r['status']] = (int)$r['c'];
require __DIR__ . '/includes/header.php';
?>
<div class="panel">
  <p style="margin:0 0 8px">
    <?php foreach (['pending' => 'في الانتظار', 'approved' => 'منشورة', 'rejected' => 'مرفوضة', 'all' => 'الكل'] as $k => $lbl): ?>
      <a class="btn sm <?= $filter === $k ? 'primary' : '' ?>" href="reviews.php?f=<?= $k ?>"><?= esc($lbl) ?><?= isset($counts[$k]) ? ' (' . $counts[$k] . ')' : '' ?></a>
    <?php endforeach; ?>
  </p>
  <p class="muted small">المراجعات مش بتظهر على الموقع غير بعد ما توافق عليها من هنا.</p>
</div>
<?php if (!$rows): ?>
  <div class="panel"><p class="muted">مفيش مراجعات في القسم ده.</p></div>
<?php else: ?>
  <?php foreach ($rows as $r): ?>
    <div class="panel">
      <p style="margin:0 0 4px"><b><?= esc($r['name']) ?></b> — <span class="badge"><?= str_repeat('★', (int)$r['rating']) . str_repeat('☆', 5 - (int)$r['rating']) ?></span>
        <?php if ($r['status'] === 'approved'): ?><span class="badge" style="background:#eef7f0;color:#1f7a45">منشورة</span><?php elseif ($r['status'] === 'rejected'): ?><span class="badge" style="background:#fdf2f2;color:#8f1d1d">مرفوضة</span><?php else: ?><span class="badge" style="background:#fdf3e0;color:#9a6a10">في الانتظار</span><?php endif; ?>
      </p>
      <p class="muted small" style="margin:0 0 6px"><?= esc(fmt_dt($r['created_at'])) ?> · <?= esc($r['name_ar'] ?: 'منتج محذوف') ?> · <?= esc($r['email'] ?: 'بدون إيميل') ?> · IP <?= esc($r['ip'] ?: '-') ?></p>
      <p style="margin:0 0 8px"><?= nl2br(esc($r['comment'])) ?></p>
      <form method="post" class="inline">
        <input type="hidden" name="csrf" value="<?= csrf() ?>"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
        <button class="btn sm" name="action" value="approve">موافقة ونشر</button>
        <button class="btn sm" name="action" value="reject">رفض</button>
        <button class="btn sm" name="action" value="pending">رجّعها للانتظار</button>
        <button class="btn sm danger" name="action" value="del" onclick="return confirm('تحذف المراجعة نهائي؟')">حذف</button>
      </form>
    </div>
  <?php endforeach; ?>
<?php endif; ?>
<?php require __DIR__ . '/includes/footer.php'; ?>
