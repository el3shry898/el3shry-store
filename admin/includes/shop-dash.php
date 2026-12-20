<?php
// لوحة أرقام المحل — نفس أرقام تاب «مبيعات المحل» وبنفس الشكل:
// شريط شهور فوق، بلوك لكل نوع، والإجماليات وصافي المحل والرصيد المرحّل تحت.
// كل الأرقام محسوبة بنفس معادلات sales.php — الشكل بس هو اللي اتوحّد.

$AR_MONTHS = [1 => 'يناير', 2 => 'فبراير', 3 => 'مارس', 4 => 'أبريل', 5 => 'مايو', 6 => 'يونيو', 7 => 'يوليو', 8 => 'أغسطس', 9 => 'سبتمبر', 10 => 'أكتوبر', 11 => 'نوفمبر', 12 => 'ديسمبر'];

$curMonth = date('Y-m');
$month = preg_match('/^\d{4}-\d{2}$/', (string)($_GET['m'] ?? '')) ? (string)$_GET['m'] : $curMonth;
$mStart = $month . '-01';
$mEnd = date('Y-m-t', strtotime($mStart));
$mLabelMonth = ($AR_MONTHS[(int)date('n', strtotime($mStart))] ?? $month) . ' ' . date('Y', strtotime($mStart));
$prevM = date('Y-m', strtotime($mStart . ' -1 month'));
$nextM = date('Y-m', strtotime($mStart . ' +1 month'));
$selMon = (int)date('n', strtotime($mStart));
$selYear = (int)date('Y', strtotime($mStart));
$mArgs = [$mStart, $mEnd];

$one = function (string $sql, array $args = []) {
  $st = db()->prepare($sql); $st->execute($args); return $st->fetch() ?: [];
};
$sum = function (string $extraSql, array $args) use ($one) {
  return $one('SELECT COUNT(*) n, COALESCE(SUM(qty),0) q, COALESCE(SUM(sell_price*qty),0) rev, COALESCE(SUM(buy_price*qty),0) cost FROM sales WHERE ' . $extraSql, $args);
};
$MW = ' AND sold_on BETWEEN ? AND ?';

$acc = $sum('channel=? AND kind=?' . $MW, array_merge(['shop', 'acc'], $mArgs));
$fix = $sum('channel=? AND kind=?' . $MW, array_merge(['shop', 'fix'], $mArgs));
$shopAll = $sum('channel=?' . $MW, array_merge(['shop'], $mArgs));
$exp = $one('SELECT COALESCE(SUM(amount),0) s FROM shop_expenses WHERE spent_on BETWEEN ? AND ?', $mArgs);
$accAll = $sum('channel=? AND kind=?', ['shop', 'acc']);
$fixAll = $sum('channel=? AND kind=?', ['shop', 'fix']);
$shopTotAll = $sum('channel=?', ['shop']);
$expAll = $one('SELECT COALESCE(SUM(amount),0) s FROM shop_expenses');
$profitM = round(((float)$acc['rev'] - (float)$acc['cost']) + ((float)$fix['rev'] - (float)$fix['cost']), 2);
$netM = round($profitM - (float)$exp['s'], 2);
$profitAll = round((float)$shopTotAll['rev'] - (float)$shopTotAll['cost'], 2);
$netAll = round($profitAll - (float)$expAll['s'], 2);

// الشحن
$rcMonth = ['n' => 0, 'amt' => 0.0, 'cost' => 0.0, 'paid' => 0.0, 'due' => 0.0];
$rcDueTotal = 0.0;
try {
  $stR = db()->prepare('SELECT * FROM shop_recharges WHERE on_date BETWEEN ? AND ?');
  $stR->execute($mArgs);
  foreach ($stR->fetchAll() as $r) {
    $rcMonth['n']++;
    $rcMonth['amt'] += (float)$r['amount'];
    $rcMonth['cost'] += (float)$r['cost'];
    $rcMonth['paid'] += (float)$r['paid'];
  }
  $rcMonth['amt'] = round($rcMonth['amt'], 2); $rcMonth['cost'] = round($rcMonth['cost'], 2);
  $rcMonth['paid'] = round($rcMonth['paid'], 2); $rcMonth['due'] = round($rcMonth['amt'] - $rcMonth['paid'], 2);
  foreach (db()->query('SELECT amount, paid FROM shop_recharges WHERE amount > paid + 0.004')->fetchAll() as $r) {
    $rcDueTotal += ((float)$r['amount'] - (float)$r['paid']);
  }
  $rcDueTotal = round($rcDueTotal, 2);
} catch (Throwable $e) {}

// الكاش
$cashW = 0.0; $cashC = 0.0; $cashTotal = 0.0;
$cashMonth = ['n' => 0, 'wd' => 0.0, 'dp' => 0.0, 'fee' => 0.0];
try {
  $cbRow = db()->query('SELECT COALESCE(SUM(wdelta),0) w, COALESCE(SUM(cdelta),0) c FROM shop_cash')->fetch() ?: [];
  $cashW = round((float)($cbRow['w'] ?? 0), 2);
  $cashC = round((float)($cbRow['c'] ?? 0), 2);
  $stC = db()->prepare('SELECT * FROM shop_cash WHERE on_date BETWEEN ? AND ?');
  $stC->execute($mArgs);
  foreach ($stC->fetchAll() as $cr) {
    if ((string)$cr['kind'] !== 'op') continue;
    $cashMonth['n']++;
    if ((string)$cr['optype'] === 'withdraw') $cashMonth['wd'] += (float)$cr['amount'];
    else $cashMonth['dp'] += (float)$cr['amount'];
    $cashMonth['fee'] += (float)$cr['fee'];
  }
  $cashMonth['wd'] = round($cashMonth['wd'], 2); $cashMonth['dp'] = round($cashMonth['dp'], 2);
  $cashMonth['fee'] = round($cashMonth['fee'], 2);
} catch (Throwable $e) {}
$cashTotal = round($cashW + $cashC, 2);

// الرصيد المرحّل
$netByMonth = [];
try {
  foreach (db()->query("SELECT DATE_FORMAT(sold_on,'%Y-%m') m, COALESCE(SUM((sell_price-buy_price)*qty),0) net FROM sales WHERE channel='shop' GROUP BY 1") as $r) {
    if (!empty($r['m'])) $netByMonth[(string)$r['m']] = round((float)$r['net'], 2);
  }
  foreach (db()->query("SELECT DATE_FORMAT(spent_on,'%Y-%m') m, COALESCE(SUM(amount),0) s FROM shop_expenses GROUP BY 1") as $r) {
    if (!empty($r['m'])) $netByMonth[(string)$r['m']] = round(($netByMonth[(string)$r['m']] ?? 0) - (float)$r['s'], 2);
  }
} catch (Throwable $e) {}
ksort($netByMonth);
$carryOpen = 0.0;
foreach ($netByMonth as $mm => $nv) { if ((string)$mm < $month) $carryOpen += $nv; }
$carryOpen = round($carryOpen, 2);
$netThisMonth = round((float)($netByMonth[$month] ?? 0), 2);
$carryClose = round($carryOpen + $netThisMonth, 2);
$carryTotal = round(array_sum($netByMonth), 2);

// أقل سنة فيها مبيعات (لقايمة السنوات)
$yearsFrom = $selYear;
try {
  $minRow = db()->query("SELECT MIN(sold_on) mn FROM sales WHERE channel='shop'")->fetch() ?: [];
  if (!empty($minRow['mn'])) $yearsFrom = min($selYear, (int)substr((string)$minRow['mn'], 0, 4));
} catch (Throwable $e) {}

$canAcc = admin_perm('shop_sales') !== null;
$canShip = admin_perm('ship') !== null;
$canCash = admin_perm('cash') !== null;
$canExp = admin_perm('exp') !== null;
$neg = function ($v) { return $v < 0 ? ' style="color:#c02626"' : ''; };
?>
<style>
.shop-row{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:12px;margin:0 0 8px}
.shop-row-label{margin:0 0 6px;font-weight:700;color:#8a6a12;font-size:.9rem}
@media (max-width:820px){.shop-row{grid-template-columns:repeat(2,minmax(0,1fr))}}
.dash-month{display:flex;gap:8px;align-items:center;flex-wrap:wrap;background:#fff;border:1px solid var(--line);border-radius:14px;padding:10px 12px;margin:0 0 14px}
.dash-month .m-pick{display:flex;gap:8px;align-items:center;flex:0 1 auto;min-width:0}
.dash-month label{display:flex;align-items:center;gap:8px;font-weight:700;flex:0 1 190px;min-width:0}
.dash-month select{flex:1 1 auto;min-width:0;padding:10px 12px;border:1px solid var(--line);border-radius:10px;font:inherit;background:#fff;color:var(--ink)}
.dash-month .month-nav{display:flex;gap:8px;flex:0 0 auto}
.dash-month .btn{white-space:nowrap;text-decoration:none;line-height:1.6}
@media (max-width:640px){
  .dash-month{flex-direction:column;align-items:stretch;padding:12px}
  .dash-month .m-pick label{flex:1 1 0;min-width:0;flex-direction:column;align-items:stretch;gap:6px}
  .dash-month .month-nav{display:flex;flex-wrap:wrap}
  .dash-month .month-nav .btn{flex:1 1 0;text-align:center;padding:10px 8px;font-size:.9rem}
  .dash-month .month-nav .btn:last-child{flex:1 1 100%}
}
</style>

<form method="get" class="dash-month">
  <div class="m-pick">
    <label>الشهر<select name="mo" onchange="this.form.submit()">
      <?php for ($i = 1; $i <= 12; $i++): ?>
        <option value="<?= $i ?>"<?= $i === $selMon ? ' selected' : '' ?>><?= esc($AR_MONTHS[$i]) ?></option>
      <?php endfor; ?>
    </select></label>
    <label>السنة<select name="y" onchange="this.form.submit()">
      <?php for ($yy = $selYear; $yy >= $yearsFrom; $yy--): ?>
        <option value="<?= $yy ?>"<?= $yy === $selYear ? ' selected' : '' ?>><?= $yy ?></option>
      <?php endfor; ?>
    </select></label>
  </div>
  <div class="month-nav">
    <a class="btn" href="?m=<?= esc($prevM) ?>">← الشهر اللي فات</a>
    <?php if ($nextM <= $curMonth): ?><a class="btn" href="?m=<?= esc($nextM) ?>">الشهر اللي جاي →</a><?php endif; ?>
    <a class="btn<?= $month === $curMonth ? ' primary' : '' ?>" href="?m=<?= esc($curMonth) ?>">الشهر الحالي</a>
  </div>
</form>

<?php if ($canAcc): ?>
<p class="shop-row-label">الإكسسوارات — <?= esc($mLabelMonth) ?></p>
<div class="shop-row">
  <div class="stat"><b><?= money($acc['rev']) ?></b><span>إجمالي الإكسسوارات</span></div>
  <div class="stat"><b><?= money($acc['cost']) ?></b><span>إجمالي شراء الإكسسوارات</span></div>
  <div class="stat"><b><?= money((float)$acc['rev'] - (float)$acc['cost']) ?></b><span>ربح الإكسسوارات</span></div>
  <div class="stat"><b><?= money($shopAll['rev']) ?></b><span>إجمالي المحل</span></div>
</div>
<p class="shop-row-label">الصيانة — <?= esc($mLabelMonth) ?></p>
<div class="shop-row">
  <div class="stat"><b><?= money($fix['rev']) ?></b><span>إجمالي الصيانة</span></div>
  <div class="stat"><b><?= money($fix['cost']) ?></b><span>إجمالي شراء الصيانة</span></div>
  <div class="stat"><b><?= money((float)$fix['rev'] - (float)$fix['cost']) ?></b><span>ربح الصيانة</span></div>
  <div class="stat"><b><?= money($profitM) ?></b><span>إجمالي الربح</span></div>
</div>
<?php endif; ?>

<?php if ($canExp || $canAcc): ?>
<p class="shop-row-label">المصروفات — <?= esc($mLabelMonth) ?></p>
<div class="shop-row">
  <div class="stat"><b><?= money($exp['s']) ?></b><span>إجمالي المصروفات</span></div>
  <div class="stat"><b<?= $neg($netM) ?>><?= money($netM) ?></b><span>صافي المحل بعد المصروفات</span></div>
  <div class="stat"><b><?= money((float)$shopAll['rev'] - (float)$shopAll['cost']) ?></b><span>ربح الشهر قبل المصروفات</span></div>
  <div class="stat"><b><?= (int)$shopAll['q'] ?></b><span>عدد القطع المباعة في الشهر</span></div>
</div>
<?php endif; ?>

<?php if ($canShip): ?>
<p class="shop-row-label">الشحن — <?= esc($mLabelMonth) ?></p>
<div class="shop-row">
  <div class="stat"><b><?= money($rcMonth['amt']) ?></b><span>إجمالي الشحن</span></div>
  <div class="stat"><b><?= money($rcMonth['cost']) ?></b><span>تكلفة الشحن</span></div>
  <div class="stat"><b><?= money(round($rcMonth['amt'] - $rcMonth['cost'], 2)) ?></b><span>ربح الشحن</span></div>
  <div class="stat"><b><?= money($rcMonth['paid']) ?></b><span>المسدد من عمليات الشهر</span></div>
  <div class="stat"><b<?= $rcDueTotal > 0 ? ' style="color:#c02626"' : '' ?>><?= money($rcDueTotal) ?></b><span>اللي لسه عند الناس (كل الشهور)</span></div>
</div>
<?php endif; ?>

<?php if ($canCash): ?>
<p class="shop-row-label">الكاش — <?= esc($mLabelMonth) ?></p>
<div class="shop-row">
  <div class="stat"><b><?= money($cashMonth['fee']) ?></b><span>عمولات الشهر (ربح)</span></div>
  <div class="stat"><b><?= money($cashW) ?></b><span>رصيد المحفظة</span></div>
  <div class="stat"><b><?= money($cashC) ?></b><span>النقدي في إيدك</span></div>
  <div class="stat"><b><?= money($cashTotal) ?></b><span>الإجمالي (محفظة + نقدي)</span></div>
</div>
<?php endif; ?>

<?php if ($canAcc || $canExp): ?>
<div class="panel" style="padding:12px 14px">
  <p class="shop-row-label" style="margin:0 0 8px">إجمالي كل الشهور</p>
  <div class="shop-row" style="margin:0">
    <div class="stat"><b><?= money($shopTotAll['rev']) ?></b><span>إجمالي المحل</span></div>
    <div class="stat"><b><?= money($profitAll) ?></b><span>إجمالي الربح</span></div>
    <div class="stat"><b><?= money($expAll['s']) ?></b><span>إجمالي المصروفات</span></div>
    <div class="stat"><b<?= $neg($netAll) ?>><?= money($netAll) ?></b><span>صافي المحل</span></div>
  </div>
</div>
<div class="panel" style="padding:12px 14px;margin:0 0 14px">
  <p style="margin:0 0 6px;font-weight:700;color:#8a6a12;font-size:.9rem">الرصيد المرحّل — المحل</p>
  <p class="muted small" style="margin:0 0 10px">صافي كل شهر بيتحوّل للشهر اللي بعده — والشهر اللي بيخسر بيتبعت بالسالب.</p>
  <div class="shop-row" style="margin:0">
    <div class="stat"><b<?= $neg($carryOpen) ?>><?= money($carryOpen) ?></b><span>رصيد مرحّل من الشهور اللي فاتت</span></div>
    <div class="stat"><b<?= $neg($netThisMonth) ?>><?= money($netThisMonth) ?></b><span>صافي شهر <?= esc($mLabelMonth) ?></span></div>
    <div class="stat"><b<?= $neg($carryClose) ?>><?= money($carryClose) ?></b><span>الرصيد اللي بيتحوّل للشهر اللي جاي</span></div>
    <div class="stat"><b<?= $neg($carryTotal) ?>><?= money($carryTotal) ?></b><span>المتراكم من أول الشهور</span></div>
  </div>
</div>
<?php endif; ?>
