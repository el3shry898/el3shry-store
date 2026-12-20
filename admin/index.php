<?php
$active = 'dash'; $title = 'نظرة عامة';
require __DIR__ . '/includes/auth.php';
$a = require_admin();
// «نظرة عامة» قسم من الأقسام: لو المدير مش واخد صلاحية عليها بيتبعت لأول قسم مسموح ليه
if (admin_perm('dash') === null) {
  $home = admin_home_url();
  if ($home !== '') { header('Location: ' . $home); exit; }
  admin_forbidden('لسه مفيش صلاحيات', 'صاحب المتجر لسه مدّكش أي صلاحية على لوحة التحكم. كلّمه.');
}
require __DIR__ . '/includes/header.php';
$pdo = db();
$one = function (string $sql, array $args = []) use ($pdo) {
  $st = $pdo->prepare($sql); $st->execute($args); return $st->fetch() ?: [];
};
$byStatus = [];
foreach (array_keys(ORDER_STATUSES) as $k) { $byStatus[$k] = (int)($one('SELECT COUNT(*) c FROM orders WHERE status=?', [$k])['c'] ?? 0); }
$totalOrders = (int)($one('SELECT COUNT(*) c FROM orders')['c'] ?? 0);
$sales = (float)($one("SELECT COALESCE(SUM(total),0) s FROM orders WHERE status IN ('processing','shipped','delivered')")['s'] ?? 0);
$deliveredSum = (float)($one("SELECT COALESCE(SUM(total),0) s FROM orders WHERE status='delivered'")['s'] ?? 0);
$received = (float)($one("SELECT COALESCE(SUM(COALESCE(deposit,0)),0) s FROM orders WHERE status IN ('processing','shipped')")['s'] ?? 0);
$completed = (float)($one("SELECT COALESCE(SUM(total),0) s FROM orders WHERE status='delivered'")['s'] ?? 0);
$products = (int)($one('SELECT COUNT(*) c FROM products WHERE is_active=1')['c'] ?? 0);
$hidden = (int)($one('SELECT COUNT(*) c FROM products WHERE is_active=0')['c'] ?? 0);
$visit = function (int $days) use ($one): array {
  $r = $days <= 0
    ? $one('SELECT COUNT(*) pv, COUNT(DISTINCT ip_hash) uv FROM visits WHERE d = CURDATE()')
    : $one('SELECT COUNT(*) pv, COUNT(DISTINCT ip_hash) uv FROM visits WHERE d >= DATE_SUB(CURDATE(), INTERVAL ' . $days . ' DAY)');
  return ['pv' => (int)($r['pv'] ?? 0), 'uv' => (int)($r['uv'] ?? 0)];
};
$vToday = $visit(0); $v7 = $visit(7); $v30 = $visit(30);
$latest = $pdo->query('SELECT * FROM orders ORDER BY id DESC LIMIT 8')->fetchAll();
?>
<?php if (admin_perm('shop_sales') !== null || admin_perm('ship') !== null || admin_perm('cash') !== null || admin_perm('exp') !== null): ?>
<?php require __DIR__ . '/includes/shop-dash.php'; ?>
<?php endif; ?>

<h2 style="margin:18px 0 10px;font-size:1.05rem">الطلبات</h2>
<div class="stats">
  <div class="stat"><b><?= $totalOrders ?></b><span>كل الطلبات</span></div>
  <div class="stat"><b><?= $byStatus['new'] ?? 0 ?></b><span>جديد</span></div>
  <div class="stat"><b><?= $byStatus['processing'] ?? 0 ?></b><span>قيد التنفيذ</span></div>
  <div class="stat"><b><?= $byStatus['shipped'] ?? 0 ?></b><span>تم الشحن</span></div>
  <div class="stat"><b><?= $byStatus['delivered'] ?? 0 ?></b><span>تم التسليم</span></div>
  <div class="stat"><b><?= $byStatus['cancelled'] ?? 0 ?></b><span>ملغي</span></div>
</div>
<div class="stats">
  <div class="stat"><b><?= money($received) ?></b><span>مبالغ مستلمة (المقدمات)</span></div>
  <div class="stat"><b><?= money($completed) ?></b><span>مبيعات مكتملة</span></div>
  <div class="stat"><b><?= $products ?></b><span>منتجات ظاهرة</span></div>
  <div class="stat"><b><?= $hidden ?></b><span>منتجات مخفية</span></div>
</div>

<div class="panel">
  <h2>الزيارات</h2>
  <p class="muted small">عدّاد داخلي: كل زيارة بتتسجل بتاريخها والصفحة، و IP متشفّر (مش بنحفظ الـ IP نفسه). صفحات لوحة التحكم مش بتتحسب.</p>
  <div class="stats" style="margin:0">
    <div class="stat"><b><?= $vToday['uv'] ?></b><span>زوار النهارده</span></div>
    <div class="stat"><b><?= $vToday['pv'] ?></b><span>مشاهدات النهارده</span></div>
    <div class="stat"><b><?= $v7['uv'] ?></b><span>زوار آخر 7 أيام</span></div>
    <div class="stat"><b><?= $v7['pv'] ?></b><span>مشاهدات 7 أيام</span></div>
    <div class="stat"><b><?= $v30['uv'] ?></b><span>زوار آخر 30 يوم</span></div>
    <div class="stat"><b><?= $v30['pv'] ?></b><span>مشاهدات 30 يوم</span></div>
  </div>
</div>

<div class="panel">
  <h2>أحدث الطلبات</h2>
  <?php if (!$latest): ?>
    <p class="muted">لسه مفيش طلبات.</p>
  <?php else: ?>
  <table class="table cards">
    <thead><tr><th>رقم الطلب</th><th>العميل</th><th>الإجمالي</th><th>الدفع</th><th>الحالة</th><th>التاريخ</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($latest as $o): ?>
      <tr>
        <td data-label="رقم الطلب"><?= esc($o['code']) ?></td>
        <td data-label="العميل"><?= esc($o['name']) ?></td>
        <td data-label="الإجمالي"><?= money($o['total']) ?></td>
        <td data-label="الدفع"><?= $o['pay_method'] === 'vodafone' ? 'فودافون كاش' : 'كاش' ?></td>
        <td data-label="الحالة"><span class="badge <?= esc($o['status']) ?>"><?= esc(status_label($o['status'])) ?></span></td>
        <td data-label="التاريخ" class="muted small"><?= esc(date('d/m H:i', strtotime($o['created_at']))) ?></td>
        <td><a class="btn sm" href="orders.php?id=<?= (int)$o['id'] ?>">عرض</a></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  <?php endif; ?>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
