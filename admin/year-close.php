<?php
$active = 'year-close'; $title = 'قفل السنة';
require __DIR__ . '/includes/auth.php';
$a = require_admin();
$errors = [];

// جدول أرشيف السنوات المقفولة — مفيش أي حاجة بتتمسح من المبيعات أو الكاش
try {
  db()->exec("CREATE TABLE IF NOT EXISTS year_closes (
    id INT AUTO_INCREMENT PRIMARY KEY,
    year INT NOT NULL,
    closed_at DATETIME NOT NULL,
    opening_w DECIMAL(12,2) NOT NULL DEFAULT 0,
    opening_c DECIMAL(12,2) NOT NULL DEFAULT 0,
    snap TEXT NULL,
    admin_id INT NULL,
    UNIQUE KEY uniq_year (year)
  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
} catch (Throwable $e) {}

$closed = [];
foreach (db()->query('SELECT * FROM year_closes ORDER BY year DESC') as $r) $closed[(int)$r['year']] = $r;

$balRow = db()->query('SELECT COALESCE(SUM(wdelta),0) w, COALESCE(SUM(cdelta),0) c FROM shop_cash')->fetch() ?: ['w' => 0, 'c' => 0];
$balW = (float)$balRow['w'];
$balC = (float)$balRow['c'];

$one = function (string $sql, array $args = []) {
  $st = db()->prepare($sql); $st->execute($args); return $st->fetch() ?: [];
};

function year_totals(int $year): array {
  $one = function (string $sql, array $args = []) {
    $st = db()->prepare($sql); $st->execute($args); return $st->fetch() ?: [];
  };
  $s = $one('SELECT COUNT(*) c, COALESCE(SUM(sell_price*qty),0) total, COALESCE(SUM((sell_price-buy_price)*qty),0) profit FROM sales WHERE YEAR(sold_on)=?', [$year]);
  $e = $one('SELECT COUNT(*) c, COALESCE(SUM(amount),0) total FROM shop_expenses WHERE YEAR(spent_on)=?', [$year]);
  $k = $one('SELECT COUNT(*) c, COALESCE(SUM(CASE WHEN wdelta>0 THEN wdelta ELSE 0 END),0) win, COALESCE(SUM(CASE WHEN wdelta<0 THEN -wdelta ELSE 0 END),0) wout, COALESCE(SUM(CASE WHEN cdelta>0 THEN cdelta ELSE 0 END),0) cin, COALESCE(SUM(CASE WHEN cdelta<0 THEN -cdelta ELSE 0 END),0) cout FROM shop_cash WHERE YEAR(on_date)=?', [$year]);
  $o = $one('SELECT COUNT(*) c, COALESCE(SUM(total),0) total FROM orders WHERE YEAR(created_at)=?', [$year]);
  return [
    'sales_count' => (int)($s['c'] ?? 0), 'sales_total' => (float)($s['total'] ?? 0), 'profit' => (float)($s['profit'] ?? 0),
    'exp_count' => (int)($e['c'] ?? 0), 'exp_total' => (float)($e['total'] ?? 0),
    'cash_count' => (int)($k['c'] ?? 0), 'cash_in' => (float)($k['win'] ?? 0) + (float)($k['cin'] ?? 0), 'cash_out' => (float)($k['wout'] ?? 0) + (float)($k['cout'] ?? 0),
    'orders_count' => (int)($o['c'] ?? 0), 'orders_total' => (float)($o['total'] ?? 0),
  ];
}

$year = (int)($_POST['year'] ?? date('Y'));
if ($year < 2000 || $year > 2100) $year = (int)date('Y');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  csrf_check();
  $confirm = trim((string)($_POST['confirm'] ?? ''));
  $openW = (float)($_POST['opening_w'] ?? 0);
  $openC = (float)($_POST['opening_c'] ?? 0);
  if (isset($closed[$year])) {
    $errors[] = 'السنة ' . $year . ' مقفولة قبل كده.';
  } elseif ($confirm !== 'قفل ' . $year) {
    $errors[] = 'اكتب «قفل ' . $year . '» بالظبط في خانة التأكيد عشان نقفل السنة.';
  } elseif ($openW < 0 || $openC < 0) {
    $errors[] = 'الرصيد الافتتاحي مينفعش يكون بالسالب.';
  } else {
    $snap = year_totals($year);
    $snap['bal_before_w'] = $balW;
    $snap['bal_before_c'] = $balC;
    $snap['opening_w'] = $openW;
    $snap['opening_c'] = $openC;
    $snap['closed_at'] = date('c');
    try {
      $st = db()->prepare('INSERT INTO year_closes (year, closed_at, opening_w, opening_c, snap, admin_id) VALUES (?, NOW(), ?, ?, ?, ?)');
      $st->execute([$year, $openW, $openC, json_encode($snap, JSON_UNESCAPED_UNICODE), (int)($a['id'] ?? 0)]);
      // سطر واحد بيضبط الرصيد على الرصيد الافتتاحي — من غير ما يلمس أي حركة قديمة
      $st = db()->prepare("INSERT INTO shop_cash (kind,optype,customer,phone,amount,fee,wdelta,cdelta,on_date,note)
                           VALUES ('set','year_open',NULL,NULL,?,0,?,?,?,?)");
      $st->execute([
        $openW + $openC, 0, $openW - $balW, $openC - $balC, ($year + 1) . '-01-01',
        'رصيد افتتاحي سنة ' . ($year + 1),
      ]);
      header('Location: year-close.php?ok=1');
      exit;
    } catch (Throwable $e) {
      $errors[] = 'مقدرتش أقفل السنة: ' . $e->getMessage();
    }
  }
}

$t = year_totals($year);
$ok = isset($_GET['ok']);
require __DIR__ . '/includes/header.php';
?>
<?php if ($ok): ?><div class="alert ok">اتقفلت السنة. الرصيد الافتتاحي للسنة الجديدة اتسجل، وكل حركات السنة القديمة زي ما هي.</div><?php endif; ?>
<?php foreach ($errors as $e): ?><div class="alert"><?= esc($e) ?></div><?php endforeach; ?>

<div class="card">
  <h2 style="margin-top:0">قفل السنة — أرشيف كامل من غير أي مسح</h2>
  <p class="muted">لما تقفل السنة، كل مبيعات وكاش ومصروفات وطلبات السنة دي بتفضل موجودة زي ما هي في نفس الشاشات — اللي بيحصل بس إن الرصيد بيتظبط على الرصيد الافتتاحي اللي هتكتبه، والسنة الجديدة بتبدأ منه.</p>
  <div style="display:flex;gap:12px;flex-wrap:wrap;margin:14px 0">
    <div class="stat"><b><?= money($balW) ?></b><span>رصيد المحفظة الحالي</span></div>
    <div class="stat"><b><?= money($balC) ?></b><span>الكاش في الدرج الحالي</span></div>
  </div>
</div>

<div class="card">
  <h2 style="margin-top:0">السنة <?= $year ?></h2>
  <table>
    <tr><th>البند</th><th>العدد</th><th>الإجمالي</th></tr>
    <tr><td>مبيعات (متجر + محل)</td><td><?= (int)$t['sales_count'] ?></td><td><?= money($t['sales_total']) ?></td></tr>
    <tr><td>أرباح المبيعات</td><td>—</td><td><?= money($t['profit']) ?></td></tr>
    <tr><td>مصروفات</td><td><?= (int)$t['exp_count'] ?></td><td><?= money($t['exp_total']) ?></td></tr>
    <tr><td>كاش داخل</td><td><?= (int)$t['cash_count'] ?> حركة</td><td><?= money($t['cash_in']) ?></td></tr>
    <tr><td>كاش خارج</td><td>—</td><td><?= money($t['cash_out']) ?></td></tr>
    <tr><td>طلبات المتجر</td><td><?= (int)$t['orders_count'] ?></td><td><?= money($t['orders_total']) ?></td></tr>
  </table>
</div>

<?php if (isset($closed[$year])): ?>
  <div class="card"><div class="alert ok">السنة <?= $year ?> مقفولة بالفعل — أرشيفها محفوظ تحت.</div></div>
<?php else: ?>
<div class="card">
  <h2 style="margin-top:0">افتح سنة <?= $year + 1 ?></h2>
  <form method="post">
    <input type="hidden" name="csrf" value="<?= csrf() ?>">
    <input type="hidden" name="year" value="<?= $year ?>">
    <div style="display:flex;gap:12px;flex-wrap:wrap">
      <label>الرصيد الافتتاحي — المحفظة (ج.م)<input type="number" step="0.01" min="0" name="opening_w" value="0"></label>
      <label>الرصيد الافتتاحي — الكاش (ج.م)<input type="number" step="0.01" min="0" name="opening_c" value="0"></label>
    </div>
    <p class="muted small">سيبه صفر لو عايز السنة الجديدة تبدأ من الصفر. المخزون مش بيتأثر — بيفضل زي ما هو.</p>
    <label>للتأكيد اكتب: قفل <?= $year ?><input name="confirm" placeholder="قفل <?= $year ?>" required autocomplete="off"></label>
    <button class="btn primary">اقفل السنة <?= $year ?> وافتح <?= $year + 1 ?></button>
  </form>
</div>
<?php endif; ?>

<div class="card">
  <h2 style="margin-top:0">السنوات المقفولة</h2>
  <?php if (!$closed): ?>
    <p class="muted">مفيش سنة مقفولة لسه.</p>
  <?php else: ?>
    <table>
      <tr><th>السنة</th><th>اتقفلت</th><th>الافتتاحي (محفظة)</th><th>الافتتاحي (كاش)</th><th>مبيعات السنة</th></tr>
      <?php foreach ($closed as $y => $r): $sn = json_decode((string)($r['snap'] ?? ''), true) ?: []; ?>
        <tr>
          <td><?= (int)$y ?></td>
          <td><?= esc($r['closed_at']) ?></td>
          <td><?= money((float)$r['opening_w']) ?></td>
          <td><?= money((float)$r['opening_c']) ?></td>
          <td><?= money((float)($sn['sales_total'] ?? 0)) ?></td>
        </tr>
      <?php endforeach; ?>
    </table>
  <?php endif; ?>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
