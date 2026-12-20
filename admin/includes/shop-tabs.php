<?php
// شريط تابات المحل — مشترك بين مبيعات المحل وصفحة تسعير الإكسسوارات
if (!isset($self) || $self === '') $self = basename((string)($_SERVER['SCRIPT_NAME'] ?? 'sales.php'));
$tabMonth = (isset($month) && preg_match('/^\d{4}-\d{2}$/', (string)$month)) ? (string)$month : date('Y-m');
$tabCur = isset($tabCurrent) ? (string)$tabCurrent : (string)($_GET['kind'] ?? '');
$tabList = ['ovw' => 'نظرة عامة', 'acc' => 'إكسسوارات', 'fix' => 'صيانة', 'ship' => 'الشحن', 'cash' => 'الكاش', 'exp' => 'المصروفات'];
// كل تاب بيتبع قسم من أقسام الصلاحيات — التابات اللي المدير مش واخد عليها صلاحية بتختفي
$tabSec = ['ovw' => 'shop_sales', 'acc' => 'shop_sales', 'fix' => 'shop_sales', 'ship' => 'ship', 'cash' => 'cash', 'exp' => 'exp'];
foreach ($tabList as $tk => $tlbl) {
  if (function_exists('admin_perm') && admin_perm($tabSec[$tk] ?? 'shop_sales') === null) unset($tabList[$tk]);
}
$canPrices = !function_exists('admin_perm') || admin_perm('shop_sales') !== null;
?>
<div class="pf-tabs" role="tablist" style="display:flex;gap:8px;flex-wrap:wrap;margin:0 0 16px">
  <?php foreach ($tabList as $tk => $tlbl): ?>
    <a class="btn<?= $tabCur === $tk ? ' primary' : '' ?>" style="text-decoration:none" href="sales.php?ch=shop&amp;kind=<?= esc($tk) ?>&amp;m=<?= esc($tabMonth) ?>"><?= esc($tlbl) ?></a>
  <?php endforeach; ?>
  <?php if ($canPrices): ?>
  <a class="btn<?= $tabCur === 'prices' ? ' primary' : '' ?>" style="text-decoration:none" href="acc-prices.php?m=<?= esc($tabMonth) ?>">تسعير الإكسسوارات</a>
  <?php endif; ?>
</div>
