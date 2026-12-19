<?php
$active = 'dash'; $title = 'نظرة عامة';
require __DIR__ . '/includes/header.php';
$stats = [
  'orders' => (int)db()->query('SELECT COUNT(*) c FROM orders')->fetch()['c'],
  'new' => (int)db()->query("SELECT COUNT(*) c FROM orders WHERE status='new'")->fetch()['c'],
  'products' => (int)db()->query('SELECT COUNT(*) c FROM products WHERE is_active=1')->fetch()['c'],
  'hidden' => (int)db()->query('SELECT COUNT(*) c FROM products WHERE is_active=0')->fetch()['c'],
  'sales' => (float)db()->query("SELECT COALESCE(SUM(total),0) s FROM orders WHERE status IN ('confirmed','shipped','done')")->fetch()['s'],
];
$latest = db()->query('SELECT * FROM orders ORDER BY id DESC LIMIT 8')->fetchAll();
?>
<div class="stats">
  <div class="stat"><b><?= $stats['new'] ?></b><span>طلبات جديدة</span></div>
  <div class="stat"><b><?= $stats['orders'] ?></b><span>كل الطلبات</span></div>
  <div class="stat"><b><?= $stats['products'] ?></b><span>منتجات ظاهرة</span></div>
  <div class="stat"><b><?= $stats['hidden'] ?></b><span>منتجات مخفية</span></div>
  <div class="stat"><b><?= money($stats['sales']) ?></b><span>مبيعات مؤكدة</span></div>
</div>

<div class="panel">
  <h2>أحدث الطلبات</h2>
  <?php if (!$latest): ?>
    <p class="muted">لسه مفيش طلبات.</p>
  <?php else: ?>
  <table class="table">
    <thead><tr><th>رقم الطلب</th><th>العميل</th><th>الإجمالي</th><th>الدفع</th><th>الحالة</th><th>التاريخ</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($latest as $o): ?>
      <tr>
        <td><?= esc($o['code']) ?></td>
        <td><?= esc($o['name']) ?></td>
        <td><?= money($o['total']) ?></td>
        <td><?= $o['pay_method'] === 'vodafone' ? 'فودافون كاش' : 'كاش' ?></td>
        <td><span class="badge <?= esc($o['status']) ?>"><?= esc(ORDER_STATUSES[$o['status']] ?? $o['status']) ?></span></td>
        <td class="muted small"><?= esc(date('d/m H:i', strtotime($o['created_at']))) ?></td>
        <td><a class="btn sm" href="orders.php?id=<?= (int)$o['id'] ?>">عرض</a></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  <?php endif; ?>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
