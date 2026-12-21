<?php
$ch = (string)($_GET['ch'] ?? 'store');
if (!in_array($ch, ['store', 'shop'], true)) $ch = 'store';
$isShop = $ch === 'shop';
$kind = $isShop ? (string)($_GET['kind'] ?? 'ovw') : '';
if ($isShop && !in_array($kind, ['ovw', 'acc', 'fix', 'exp', 'ship', 'cash'], true)) $kind = 'ovw';
$active = $isShop ? 'sales-shop' : 'sales-store';
$title = $isShop ? 'مبيعات المحل' : 'مبيعات المتجر';
require __DIR__ . '/includes/auth.php';
$a = require_admin();
$errors = [];
$self = basename((string)($_SERVER['SCRIPT_NAME'] ?? 'sales.php'));
$KINDS = ['ovw' => 'نظرة عامة', 'acc' => 'إكسسوارات', 'fix' => 'صيانة', 'ship' => 'الشحن', 'cash' => 'الكاش', 'exp' => 'المصروفات'];
$RC_TYPES = ['credit' => 'رصيد', 'net' => 'نت', 'bundle' => 'باقة'];


try {
  db()->exec("CREATE TABLE IF NOT EXISTS sales (
    id INT AUTO_INCREMENT PRIMARY KEY,
    channel VARCHAR(10) NOT NULL,
    kind VARCHAR(10) NULL,
    product_id INT NULL,
    name VARCHAR(150) NOT NULL,
    buy_price DECIMAL(10,2) NOT NULL DEFAULT 0,
    sell_price DECIMAL(10,2) NOT NULL DEFAULT 0,
    qty INT NOT NULL DEFAULT 1,
    sold_on DATE NOT NULL,
    customer VARCHAR(100) NULL,
    note VARCHAR(300) NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX (channel, sold_on)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
} catch (Throwable $e) {}
try { db()->exec("ALTER TABLE sales ADD COLUMN kind VARCHAR(10) NULL AFTER channel"); } catch (Throwable $e) {}
try {
  db()->exec("CREATE TABLE IF NOT EXISTS shop_expenses (
    id INT AUTO_INCREMENT PRIMARY KEY,
    title VARCHAR(150) NOT NULL,
    amount DECIMAL(10,2) NOT NULL DEFAULT 0,
    spent_on DATE NOT NULL,
    note VARCHAR(300) NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX (spent_on)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
} catch (Throwable $e) {}

// الشحن: عمليات الرصيد والنت والباقات اللي بتتباع في المحل
try {
  db()->exec("CREATE TABLE IF NOT EXISTS shop_recharges (
    id INT AUTO_INCREMENT PRIMARY KEY,
    rtype VARCHAR(10) NOT NULL DEFAULT 'credit',
    customer VARCHAR(100) NOT NULL,
    phone VARCHAR(30) NULL,
    amount DECIMAL(10,2) NOT NULL DEFAULT 0,
    cost DECIMAL(10,2) NOT NULL DEFAULT 0,
    paid DECIMAL(10,2) NOT NULL DEFAULT 0,
    on_date DATE NOT NULL,
    note VARCHAR(200) NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX (on_date), INDEX (paid)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
} catch (Throwable $e) {}

// الكاش: محفظة العميل والنقدي اللي في الإيد — كل حركة بتتسجل بدلتاها
try {
  db()->exec("CREATE TABLE IF NOT EXISTS shop_cash (
    id INT AUTO_INCREMENT PRIMARY KEY,
    kind VARCHAR(10) NOT NULL DEFAULT 'op',
    optype VARCHAR(12) NULL,
    customer VARCHAR(100) NULL,
    phone VARCHAR(30) NULL,
    amount DECIMAL(12,2) NOT NULL DEFAULT 0,
    fee DECIMAL(12,2) NOT NULL DEFAULT 0,
    wdelta DECIMAL(12,2) NOT NULL DEFAULT 0,
    cdelta DECIMAL(12,2) NOT NULL DEFAULT 0,
    on_date DATE NOT NULL,
    note VARCHAR(200) NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX (on_date)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
} catch (Throwable $e) {}

// الشهور: كل شهر ليه أرقامه، والافتراضي الشهر الحالي
$curMonth = date('Y-m');
$month = (string)($_GET['m'] ?? '');
// اختيار شهر وسنة على طول: mo=1..12 و y=2026
if ($month === '') {
  $qy = (int)($_GET['y'] ?? 0); $qm = (int)($_GET['mo'] ?? 0);
  if ($qy >= 2000 && $qy <= 2100 && $qm >= 1 && $qm <= 12) $month = sprintf('%04d-%02d', $qy, $qm);
}
if (!preg_match('/^\d{4}-\d{2}$/', $month)) $month = $curMonth;
$mStart = $month . '-01';
$mEnd = date('Y-m-t', strtotime($mStart));
$AR_MONTHS = [1 => 'يناير', 2 => 'فبراير', 3 => 'مارس', 4 => 'أبريل', 5 => 'مايو', 6 => 'يونيو', 7 => 'يوليو', 8 => 'أغسطس', 9 => 'سبتمبر', 10 => 'أكتوبر', 11 => 'نوفمبر', 12 => 'ديسمبر'];
$mLabel = function (string $m) use ($AR_MONTHS): string {
  $parts = explode('-', $m);
  $mo = (int)($parts[1] ?? 1);
  return ($AR_MONTHS[$mo] ?? $m) . ' ' . ($parts[0] ?? '');
};
$months = [];
try {
  foreach (db()->query("SELECT DISTINCT DATE_FORMAT(sold_on,'%Y-%m') m FROM sales") as $r) { if (!empty($r['m'])) $months[(string)$r['m']] = true; }
  foreach (db()->query("SELECT DISTINCT DATE_FORMAT(spent_on,'%Y-%m') m FROM shop_expenses") as $r) { if (!empty($r['m'])) $months[(string)$r['m']] = true; }
  foreach (db()->query("SELECT DISTINCT DATE_FORMAT(on_date,'%Y-%m') m FROM shop_cash") as $r) { if (!empty($r['m'])) $months[(string)$r['m']] = true; }
} catch (Throwable $e) {}
$months[$curMonth] = true; $months[$month] = true;
$months = array_keys($months);
rsort($months);
// سنين ليستة الاختيار: من أول سنة فيها بيانات (أو السنة اللي فاتت) لحد السنة الحالية
$curYear = (int)date('Y');
$yearsFrom = $curYear - 1;
foreach ($months as $mm) { $yy = (int)substr($mm, 0, 4); if ($yy > 0 && $yy < $yearsFrom) $yearsFrom = $yy; }
$selYear = (int)substr($month, 0, 4);
$selMon = (int)substr($month, 5, 2);
$mLabelMonth = $mLabel($month);
$prevM = date('Y-m', strtotime($mStart . ' -1 month'));
$nextM = date('Y-m', strtotime($mStart . ' +1 month'));
if ($nextM > $curMonth) $nextM = '';
$formDay = ($month === $curMonth) ? date('Y-m-d') : $mStart;

$back = $self . '?ch=' . $ch . ($isShop ? '&kind=' . $kind : '') . '&m=' . $month;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  csrf_check();
  $action = (string)($_POST['action'] ?? '');
  $postKind = $isShop ? (string)($_POST['kind'] ?? $kind) : null;
  if ($isShop && !in_array($postKind, ['acc', 'fix'], true)) $postKind = 'acc';
  if ($action === 'add' || $action === 'save') {
    $id = (int)($_POST['id'] ?? 0);
    $name = trim((string)($_POST['name'] ?? ''));
    $pid = (int)($_POST['product_id'] ?? 0);
    $buy = (float)($_POST['buy_price'] ?? 0);
    $sell = (float)($_POST['sell_price'] ?? 0);
    $qty = max(1, (int)($_POST['qty'] ?? 1));
    $day = trim((string)($_POST['sold_on'] ?? ''));
    $cust = trim((string)($_POST['customer'] ?? ''));
    $note = trim((string)($_POST['note'] ?? ''));
    if (mb_strlen($name) < 2) $errors[] = 'اكتب اسم المنتج.';
    if ($sell <= 0) $errors[] = 'اكتب سعر البيع.';
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $day)) $day = date('Y-m-d');
    if (!$errors) {
      if ($action === 'add') {
        db()->prepare('INSERT INTO sales (channel,kind,product_id,name,buy_price,sell_price,qty,sold_on,customer,note) VALUES (?,?,?,?,?,?,?,?,?,?)')
          ->execute([$ch, $postKind, $pid ?: null, $name, $buy, $sell, $qty, $day, ($cust !== '' ? $cust : null), ($note !== '' ? $note : null)]);
      } else {
        db()->prepare('UPDATE sales SET kind=?, product_id=?, name=?, buy_price=?, sell_price=?, qty=?, sold_on=?, customer=?, note=? WHERE id=? AND channel=?')
          ->execute([$postKind, $pid ?: null, $name, $buy, $sell, $qty, $day, ($cust !== '' ? $cust : null), ($note !== '' ? $note : null), $id, $ch]);
      }
      header('Location: ' . $self . '?ch=' . $ch . ($isShop ? '&kind=' . $postKind : '') . '&m=' . substr($day, 0, 7) . '&saved=1'); exit;
    }
  }
  if ($action === 'del') {
    db()->prepare('DELETE FROM sales WHERE id=? AND channel=?')->execute([(int)($_POST['id'] ?? 0), $ch]);
    header('Location: ' . $back . '&deleted=1'); exit;
  }
  if ($isShop && ($action === 'exp_add' || $action === 'exp_save' || $action === 'exp_del')) {
    if ($action === 'exp_del') {
      db()->prepare('DELETE FROM shop_expenses WHERE id=?')->execute([(int)($_POST['id'] ?? 0)]);
      header('Location: ' . $back . '&expdel=1'); exit;
    }
    $eid = (int)($_POST['id'] ?? 0);
    $etitle = trim((string)($_POST['title'] ?? ''));
    $eamount = (float)($_POST['amount'] ?? 0);
    $eday = trim((string)($_POST['spent_on'] ?? ''));
    $enote = trim((string)($_POST['note'] ?? ''));
    if (mb_strlen($etitle) < 2) $errors[] = 'اكتب اسم المصروف.';
    if ($eamount <= 0) $errors[] = 'اكتب مبلغ المصروف.';
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $eday)) $eday = date('Y-m-d');
    if (!$errors) {
      if ($action === 'exp_add') {
        db()->prepare('INSERT INTO shop_expenses (title,amount,spent_on,note) VALUES (?,?,?,?)')
          ->execute([$etitle, $eamount, $eday, ($enote !== '' ? $enote : null)]);
      } else {
        db()->prepare('UPDATE shop_expenses SET title=?, amount=?, spent_on=?, note=? WHERE id=?')
          ->execute([$etitle, $eamount, $eday, ($enote !== '' ? $enote : null), $eid]);
      }
      header('Location: ' . $self . '?ch=' . $ch . '&kind=exp&m=' . substr($eday, 0, 7) . '&expsaved=1'); exit;
    }
  }
  // الشحن: تسجيل عملية / تسديد جزء أو كل المبلغ / حذف
  if ($isShop && in_array($action, ['rc_add', 'rc_pay', 'rc_payname', 'rc_del'], true)) {
    $shipSt = in_array((string)($_POST['st'] ?? ''), ['add','due','all'], true) ? (string)$_POST['st'] : 'add';
    $shipBack = $self . '?ch=shop&kind=ship&m=' . $month . '&st=' . $shipSt;
    if ($action === 'rc_del') {
      db()->prepare('DELETE FROM shop_recharges WHERE id=?')->execute([(int)($_POST['id'] ?? 0)]);
      header('Location: ' . $shipBack . '&rcdel=1'); exit;
    }
    if ($action === 'rc_payname') {
      // سداد على مستوى الاسم: المبلغ اللي بيكتبه بيتخصم من إجمالي اللي عليه، الأقدم الأول
      $ids = array_values(array_unique(array_filter(array_map('intval', (array)($_POST['ids'] ?? [])))));
      $pay = round((float)($_POST['pay_amount'] ?? 0), 2);
      if ($ids && $pay > 0) {
        $in = implode(',', array_fill(0, count($ids), '?'));
        $stR = db()->prepare("SELECT * FROM shop_recharges WHERE id IN ($in) ORDER BY on_date, id");
        $stR->execute($ids); $rcRowsPay = $stR->fetchAll();
        $remAll = 0.0;
        foreach ($rcRowsPay as $r) $remAll += max(0.0, round((float)$r['amount'] - (float)$r['paid'], 2));
        $remAll = round($remAll, 2);
        if ($pay > $remAll + 0.004) {
          header('Location: ' . $shipBack . '&rcerr=big&rcrem=' . urlencode(number_format($remAll, 2, '.', ''))); exit;
        }
        $left = $pay;
        $upd = db()->prepare('UPDATE shop_recharges SET paid=? WHERE id=?');
        foreach ($rcRowsPay as $r) {
          if ($left <= 0.004) break;
          $room = round((float)$r['amount'] - (float)$r['paid'], 2);
          if ($room <= 0.004) continue;
          $take = min($room, $left);
          $upd->execute([round((float)$r['paid'] + $take, 2), (int)$r['id']]);
          $left = round($left - $take, 2);
        }
      }
      header('Location: ' . $shipBack . '&rcpaid=1'); exit;
    }
    if ($action === 'rc_pay') {
      $rid = (int)($_POST['id'] ?? 0);
      $pay = round((float)($_POST['pay_amount'] ?? 0), 2);
      $stR = db()->prepare('SELECT * FROM shop_recharges WHERE id=?'); $stR->execute([$rid]); $rcRow = $stR->fetch();
      if ($rcRow && $pay > 0) {
        $newPaid = min((float)$rcRow['amount'], round((float)$rcRow['paid'] + $pay, 2));
        db()->prepare('UPDATE shop_recharges SET paid=? WHERE id=?')->execute([$newPaid, $rid]);
      }
      header('Location: ' . $shipBack . '&rcpaid=1'); exit;
    }
    $rcCust = trim((string)($_POST['customer'] ?? ''));
    $rcPhone = trim((string)($_POST['phone'] ?? ''));
    $rcType = (string)($_POST['rtype'] ?? 'credit');
    if (!isset($RC_TYPES[$rcType])) $rcType = 'credit';
    $rcAmt = round((float)($_POST['amount'] ?? 0), 2);
    $rcCost = round((float)($_POST['cost'] ?? 0), 2);
    $rcState = (string)($_POST['pay_state'] ?? 'due');
    $rcPaid = $rcState === 'paid' ? $rcAmt : 0.0;
    $rcDay = trim((string)($_POST['on_date'] ?? ''));
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $rcDay)) $rcDay = $formDay;
    $rcNote = trim((string)($_POST['note'] ?? ''));
    if (mb_strlen($rcCust) < 2) $errors[] = 'اكتب اسم العميل.';
    if ($rcAmt <= 0) $errors[] = 'اكتب المبلغ اللي خدته من العميل.';
    if (!$errors) {
      db()->prepare('INSERT INTO shop_recharges (rtype,customer,phone,amount,cost,paid,on_date,note) VALUES (?,?,?,?,?,?,?,?)')
        ->execute([$rcType, $rcCust, ($rcPhone !== '' ? $rcPhone : null), $rcAmt, $rcCost, $rcPaid, $rcDay, ($rcNote !== '' ? $rcNote : null)]);
      header('Location: ' . $self . '?ch=shop&kind=ship&m=' . substr($rcDay, 0, 7) . '&st=add&rcsaved=1'); exit;
    }
  }
  // الكاش: عملية سحب/إيداع، تعديل رصيد، أو ضبط الأرصدة
  if ($isShop && in_array($action, ['cash_add', 'cash_del', 'cash_adj', 'cash_set', 'cash_payname'], true)) {
    $cashCt = in_array((string)($_POST['ct'] ?? ''), ['add','adj','set','due','all'], true) ? (string)$_POST['ct'] : 'add';
    $cashBack = $self . '?ch=shop&kind=cash&m=' . $month . '&ct=' . $cashCt;
    $balRow = ['w' => 0, 'c' => 0];
    try { $balRow = db()->query('SELECT COALESCE(SUM(wdelta),0) w, COALESCE(SUM(cdelta),0) c FROM shop_cash')->fetch() ?: $balRow; } catch (Throwable $e) {}
    $curW = round((float)($balRow['w'] ?? 0), 2);
    $curC = round((float)($balRow['c'] ?? 0), 2);
    if ($action === 'cash_del') {
      db()->prepare('DELETE FROM shop_cash WHERE id=?')->execute([(int)($_POST['id'] ?? 0)]);
      header('Location: ' . $cashBack . '&cashdel=1'); exit;
    }
    if ($action === 'cash_set') {
      $tw = round((float)($_POST['set_wallet'] ?? 0), 2);
      $tc = round((float)($_POST['set_cash'] ?? 0), 2);
      $setDay = trim((string)($_POST['on_date'] ?? ''));
      if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $setDay)) $setDay = $formDay;
      if ($tw < 0 || $tc < 0) {
        $errors[] = 'الأرصدة مينفعش تكون بالسالب.';
      } else {
        $dw = round($tw - $curW, 2); $dc = round($tc - $curC, 2);
        db()->prepare("INSERT INTO shop_cash (kind,optype,customer,phone,amount,fee,wdelta,cdelta,on_date,note) VALUES ('set',NULL,NULL,NULL,0,0,?,?,?,?)")
          ->execute([$dw, $dc, $setDay, 'ضبط الأرصدة']);
        header('Location: ' . $cashBack . '&cashset=1'); exit;
      }
    }
    if ($action === 'cash_adj' && !$errors) {
      $adjWhere = (string)($_POST['adj_where'] ?? 'wallet');
      $adjDir = (string)($_POST['adj_dir'] ?? 'in');
      $adjAmt = round((float)($_POST['adj_amount'] ?? 0), 2);
      $adjWhy = trim((string)($_POST['adj_reason'] ?? ''));
      $adjDay = trim((string)($_POST['on_date'] ?? ''));
      if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $adjDay)) $adjDay = $formDay;
      if ($adjAmt <= 0) $errors[] = 'اكتب مبلغ التعديل.';
      if ($adjWhy === '') $errors[] = 'اكتب سبب التعديل.';
      $adjSign = $adjDir === 'out' ? -1 : 1;
      $dw = 0.0; $dc = 0.0;
      if ($adjWhere === 'cash') { $dc = $adjSign * $adjAmt; } else { $dw = $adjSign * $adjAmt; }
      if (!$errors && ($curW + $dw) < -0.004) {
        $errors[] = 'رصيد المحفظة مش كفاية: الرصيد الحالي ' . money($curW) . '.';
      }
      if (!$errors && ($curC + $dc) < -0.004) {
        $errors[] = 'النقدي اللي في إيدك مش كفاية: الحالي ' . money($curC) . '.';
      }
      if (!$errors) {
        db()->prepare("INSERT INTO shop_cash (kind,optype,customer,phone,amount,fee,wdelta,cdelta,on_date,note) VALUES ('adj',NULL,NULL,NULL,?,0,?,?,?,?)")
          ->execute([$adjAmt, $dw, $dc, $adjDay, $adjWhy]);
        header('Location: ' . $self . '?ch=shop&kind=cash&m=' . substr($adjDay, 0, 7) . '&cashadj=1'); exit;
      }
    }
    if ($action === 'cash_payname') {
      // سداد مديونية كاش: المبلغ اللي بيكتبه بيتسجل كحركة «سداد» من غير ما يلمس أرصدة المحفظة أو النقدي
      $payName = trim((string)($_POST['customer'] ?? ''));
      $payAmt  = round((float)($_POST['pay_amount'] ?? 0), 2);
      $payDay  = trim((string)($_POST['on_date'] ?? ''));
      if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $payDay)) $payDay = $formDay;
      $payKey = function_exists('mb_strtolower') ? mb_strtolower($payName, 'UTF-8') : strtolower($payName);
      if ($payName !== '' && $payAmt > 0) {
        $rowsC = db()->query("SELECT * FROM shop_cash WHERE kind IN ('op','pay')")->fetchAll();
        $cWith = 0.0; $cSettled = 0.0; $cPhone = '';
        foreach ($rowsC as $r) {
          $nm = trim(preg_replace('/\s+/u', ' ', (string)$r['customer']));
          if ($nm === '') continue;
          $k = function_exists('mb_strtolower') ? mb_strtolower($nm, 'UTF-8') : strtolower($nm);
          if ($k !== $payKey) continue;
          if ((string)$r['kind'] === 'pay') { $cSettled += (float)$r['amount']; continue; }
          if ((string)$r['optype'] === 'withdraw') $cWith += (float)$r['amount'];
          else $cSettled += (float)$r['amount'];
          if ($cPhone === '' && !empty($r['phone'])) $cPhone = (string)$r['phone'];
        }
        $cRem = round($cWith - $cSettled, 2);
        if ($payAmt > $cRem + 0.004) {
          header('Location: ' . $cashBack . '&cashpayerr=big&cashrem=' . urlencode(number_format($cRem, 2, '.', ''))); exit;
        }
        db()->prepare("INSERT INTO shop_cash (kind,optype,customer,phone,amount,fee,wdelta,cdelta,on_date,note) VALUES ('pay','settle',?,?,?,0,0,0,?,?)")
          ->execute([$payName, ($cPhone !== '' ? $cPhone : null), $payAmt, $payDay, 'سداد مديونية كاش']);
        header('Location: ' . $cashBack . '&cashpaid=1'); exit;
      }
      header('Location: ' . $cashBack); exit;
    }
    if ($action === 'cash_add' && !$errors) {
      $opType = (string)($_POST['optype'] ?? 'withdraw');
      if (!in_array($opType, ['withdraw', 'deposit'], true)) $opType = 'withdraw';
      $cAmt = round((float)($_POST['amount'] ?? 0), 2);
      $cFee = round((float)($_POST['fee'] ?? 0), 2);
      $cCust = trim((string)($_POST['customer'] ?? ''));
      $cPhone = trim((string)($_POST['phone'] ?? ''));
      $cDay = trim((string)($_POST['on_date'] ?? ''));
      if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $cDay)) $cDay = $formDay;
      $cNote = trim((string)($_POST['note'] ?? ''));
      if ($cAmt <= 0) $errors[] = 'اكتب المبلغ.';
      if ($cFee < 0) $errors[] = 'العمولة مينفعش تكون بالسالب.';
      // سحب: العميل بياخد كاش من إيدك والمبلغ بيدخل المحفظة — إيداع: العكس
      $dw = $opType === 'withdraw' ? $cAmt : -$cAmt;
      $dc = $opType === 'withdraw' ? -$cAmt : $cAmt;
      if (!$errors && ($curW + $dw) < -0.004) {
        $errors[] = 'رصيد المحفظة مش كفاية: العملية محتاجة ' . money($cAmt) . ' والمتاح ' . money($curW) . '.';
      }
      if (!$errors && ($curC + $dc) < -0.004) {
        $errors[] = 'النقدي اللي في إيدك مش كفاية: العملية محتاجة ' . money($cAmt) . ' والمتاح ' . money($curC) . '.';
      }
      if (!$errors) {
        db()->prepare("INSERT INTO shop_cash (kind,optype,customer,phone,amount,fee,wdelta,cdelta,on_date,note) VALUES ('op',?,?,?,?,?,?,?,?,?)")
          ->execute([$opType, ($cCust !== '' ? $cCust : null), ($cPhone !== '' ? $cPhone : null), $cAmt, $cFee, $dw, $dc, $cDay, ($cNote !== '' ? $cNote : null)]);
        header('Location: ' . $self . '?ch=shop&kind=cash&m=' . substr($cDay, 0, 7) . '&cashsaved=1'); exit;
      }
    }
  }
}

$edit = null;
$editId = (int)($_GET['edit'] ?? 0);
if ($editId) {
  $st = db()->prepare('SELECT * FROM sales WHERE id=? AND channel=?');
  $st->execute([$editId, $ch]);
  $edit = $st->fetch() ?: null;
}

require __DIR__ . '/includes/header.php';

$one = function (string $sql, array $args = []) {
  $st = db()->prepare($sql); $st->execute($args); return $st->fetch() ?: [];
};
$sum = function (string $extraSql, array $args) use ($one) {
  return $one('SELECT COUNT(*) n, COALESCE(SUM(qty),0) q, COALESCE(SUM(sell_price*qty),0) rev, COALESCE(SUM(buy_price*qty),0) cost FROM sales WHERE ' . $extraSql, $args);
};
$MW = ' AND sold_on BETWEEN ? AND ?';
$mArgs = [$mStart, $mEnd];

if (!$isShop) {
  $tot = $sum('channel=?', ['store']);
  $mon = $sum('channel=?' . $MW, array_merge(['store'], $mArgs));
  $best = $one('SELECT name, SUM(qty) q FROM sales WHERE channel=? AND sold_on BETWEEN ? AND ? GROUP BY name ORDER BY q DESC LIMIT 1', array_merge(['store'], $mArgs));
  $rows = db()->prepare('SELECT * FROM sales WHERE channel=? AND sold_on BETWEEN ? AND ? ORDER BY sold_on DESC, id DESC LIMIT 300');
  $rows->execute(array_merge(['store'], $mArgs)); $rows = $rows->fetchAll();
  $kTot = $mon;
  $prods = db()->query('SELECT p.id, p.name_ar, p.sku, p.price,
    (SELECT d.source_price FROM product_drafts d WHERE d.product_id=p.id AND d.source_price IS NOT NULL ORDER BY d.id DESC LIMIT 1) AS buy
    FROM products p ORDER BY p.id DESC')->fetchAll();
  $known = []; $knownJs = [];
  $kn = db()->prepare('SELECT name, buy_price, sell_price FROM sales WHERE channel=? ORDER BY id DESC LIMIT 400');
  $kn->execute(['store']);
  foreach ($kn->fetchAll() as $k) {
    $key = mb_strtolower(trim((string)$k['name']));
    if ($key === '' || isset($known[$key])) continue;
    $known[$key] = ['name' => (string)$k['name'], 'b' => (float)$k['buy_price'], 's' => (float)$k['sell_price']];
    $knownJs[$key] = [(float)$k['buy_price'], (float)$k['sell_price']];
  }
} else {
  $acc = $sum('channel=? AND kind=?' . $MW, array_merge(['shop', 'acc'], $mArgs));
  $fix = $sum('channel=? AND kind=?' . $MW, array_merge(['shop', 'fix'], $mArgs));
  $shopAll = $sum('channel=?' . $MW, array_merge(['shop'], $mArgs));
  $exp = $one('SELECT COALESCE(SUM(amount),0) s FROM shop_expenses WHERE spent_on BETWEEN ? AND ?', $mArgs);
  $expRows = db()->prepare('SELECT * FROM shop_expenses WHERE spent_on BETWEEN ? AND ? ORDER BY spent_on DESC, id DESC LIMIT 300');
  $expRows->execute($mArgs); $expRows = $expRows->fetchAll();
  // إجمالي كل الشهور
  $accAll = $sum('channel=? AND kind=?', ['shop', 'acc']);
  $fixAll = $sum('channel=? AND kind=?', ['shop', 'fix']);
  $shopTotAll = $sum('channel=?', ['shop']);
  $expAll = $one('SELECT COALESCE(SUM(amount),0) s FROM shop_expenses');
  $expEdit = null;
  $expEditId = (int)($_GET['expedit'] ?? 0);
  if ($expEditId) {
    $stE = db()->prepare('SELECT * FROM shop_expenses WHERE id=?'); $stE->execute([$expEditId]);
    $expEdit = $stE->fetch() ?: null;
  }
  $profitM = round(((float)$acc['rev'] - (float)$acc['cost']) + ((float)$fix['rev'] - (float)$fix['cost']), 2);
  $netM = round($profitM - (float)$exp['s'], 2);
  $profitAll = round((float)$shopTotAll['rev'] - (float)$shopTotAll['cost'], 2);
  $netAll = round($profitAll - (float)$expAll['s'], 2);
  // الشحن: عمليات الشهر + اللي عند الناس في كل الشهور
  $rcRows = []; $rcDebts = []; $rcDueTotal = 0.0; $rcDebtGroups = []; $rcNames = [];
  $rcMonth = ['n' => 0, 'amt' => 0.0, 'cost' => 0.0, 'paid' => 0.0, 'due' => 0.0];
  if ($kind === 'ship' || $kind === 'ovw') {
    try {
      $stR = db()->prepare('SELECT * FROM shop_recharges WHERE on_date BETWEEN ? AND ? ORDER BY on_date DESC, id DESC');
      $stR->execute($mArgs); $rcRows = $stR->fetchAll();
      foreach ($rcRows as $r) {
        $rcMonth['n']++;
        $rcMonth['amt']  += (float)$r['amount'];
        $rcMonth['cost'] += (float)$r['cost'];
        $rcMonth['paid'] += (float)$r['paid'];
      }
      $rcMonth['amt']  = round($rcMonth['amt'], 2);
      $rcMonth['cost'] = round($rcMonth['cost'], 2);
      $rcMonth['paid'] = round($rcMonth['paid'], 2);
      $rcMonth['due']  = round($rcMonth['amt'] - $rcMonth['paid'], 2);
      $rcDebts = db()->query('SELECT * FROM shop_recharges WHERE amount > paid + 0.004 ORDER BY on_date, id')->fetchAll();
      foreach ($rcDebts as $r) $rcDueTotal += ((float)$r['amount'] - (float)$r['paid']);
      $rcDueTotal = round($rcDueTotal, 2);
      // مديونية واحدة لكل اسم: العمليات غير المسددة بتتجمع على نفس الاسم
      $rcDebtGroups = [];
      foreach ($rcDebts as $r) {
        $nm  = trim(preg_replace('/\s+/u', ' ', (string)$r['customer']));
        $key = function_exists('mb_strtolower') ? mb_strtolower($nm, 'UTF-8') : strtolower($nm);
        if (!isset($rcDebtGroups[$key])) $rcDebtGroups[$key] = ['name' => $nm, 'phone' => '', 'amt' => 0.0, 'paid' => 0.0, 'ops' => []];
        $rcDebtGroups[$key]['amt']  += (float)$r['amount'];
        $rcDebtGroups[$key]['paid'] += (float)$r['paid'];
        if ($rcDebtGroups[$key]['phone'] === '' && !empty($r['phone'])) $rcDebtGroups[$key]['phone'] = (string)$r['phone'];
        $rcDebtGroups[$key]['ops'][] = $r;
      }
      foreach ($rcDebtGroups as $k => $g) $rcDebtGroups[$k]['rem'] = round($g['amt'] - $g['paid'], 2);
      uasort($rcDebtGroups, fn($a, $b) => $b['rem'] <=> $a['rem']);
      // أسماء العملاء الحاليين، عشان يختار نفس الاسم بدل ما يكتبه بشكل تاني
      try { $rcNames = db()->query("SELECT DISTINCT customer FROM shop_recharges WHERE customer <> '' ORDER BY customer")->fetchAll(PDO::FETCH_COLUMN); } catch (Throwable $e) { $rcNames = []; }
    } catch (Throwable $e) {}
  }
  // الكاش: رصيد المحفظة والنقدي الحالي + أرقام الشهر
  $cashW = 0.0; $cashC = 0.0; $cashRows = [];
  $cashMonth = ['n' => 0, 'wd' => 0.0, 'dp' => 0.0, 'fee' => 0.0];
  try {
    $cbRow = db()->query('SELECT COALESCE(SUM(wdelta),0) w, COALESCE(SUM(cdelta),0) c FROM shop_cash')->fetch() ?: [];
    $cashW = round((float)($cbRow['w'] ?? 0), 2);
    $cashC = round((float)($cbRow['c'] ?? 0), 2);
    $stC = db()->prepare('SELECT * FROM shop_cash WHERE on_date BETWEEN ? AND ? ORDER BY on_date DESC, id DESC LIMIT 400');
    $stC->execute($mArgs); $cashRows = $stC->fetchAll();
    foreach ($cashRows as $cr) {
      if ((string)$cr['kind'] !== 'op') continue;
      $cashMonth['n']++;
      if ((string)$cr['optype'] === 'withdraw') $cashMonth['wd'] += (float)$cr['amount'];
      else $cashMonth['dp'] += (float)$cr['amount'];
      $cashMonth['fee'] += (float)$cr['fee'];
    }
    $cashMonth['wd'] = round($cashMonth['wd'], 2);
    $cashMonth['dp'] = round($cashMonth['dp'], 2);
    $cashMonth['fee'] = round($cashMonth['fee'], 2);
  } catch (Throwable $e) {}
  $cashTotal = round($cashW + $cashC, 2);
  // الكاش: مديونيات العملاء — سحب = مديونية، إيداع أو سداد = تخفيض، مجموعة على الاسم
  $cashDebtGroups = []; $cashNames = [];
  try {
    $crowsAll = db()->query("SELECT * FROM shop_cash WHERE kind IN ('op','pay') ORDER BY on_date, id")->fetchAll();
    foreach ($crowsAll as $r) {
      $nm = trim(preg_replace('/\s+/u', ' ', (string)$r['customer']));
      if ($nm === '') continue;
      $k = function_exists('mb_strtolower') ? mb_strtolower($nm, 'UTF-8') : strtolower($nm);
      if (!isset($cashDebtGroups[$k])) $cashDebtGroups[$k] = ['name' => $nm, 'phone' => '', 'wd' => 0.0, 'dp' => 0.0, 'n' => 0, 'ops' => []];
      if ((string)$r['kind'] === 'pay') {
        $cashDebtGroups[$k]['dp'] += (float)$r['amount'];
        $cashDebtGroups[$k]['ops'][] = $r;
        continue;
      }
      if ((string)$r['optype'] === 'withdraw') { $cashDebtGroups[$k]['wd'] += (float)$r['amount']; $cashDebtGroups[$k]['n']++; }
      else { $cashDebtGroups[$k]['dp'] += (float)$r['amount']; }
      if ($cashDebtGroups[$k]['phone'] === '' && !empty($r['phone'])) $cashDebtGroups[$k]['phone'] = (string)$r['phone'];
      $cashDebtGroups[$k]['ops'][] = $r;
    }
    foreach ($cashDebtGroups as $k => $g) {
      $cashDebtGroups[$k]['wd']  = round($g['wd'], 2);
      $cashDebtGroups[$k]['dp']  = round($g['dp'], 2);
      $cashDebtGroups[$k]['rem'] = round($g['wd'] - $g['dp'], 2);
      if ($cashDebtGroups[$k]['rem'] <= 0.004) unset($cashDebtGroups[$k]);
    }
    uasort($cashDebtGroups, fn($a, $b) => $b['rem'] <=> $a['rem']);
    $cashNames = array_values(array_unique(array_map(fn($g) => $g['name'], $cashDebtGroups)));
  } catch (Throwable $e) {}
  $kTot = $kind === 'fix' ? $fix : $acc;
  $best = null; $rows = []; $prods = []; $known = []; $knownJs = [];
  if ($kind !== 'exp' && $kind !== 'cash') {
    $best = $one('SELECT name, SUM(qty) q FROM sales WHERE channel=? AND kind=? AND sold_on BETWEEN ? AND ? GROUP BY name ORDER BY q DESC LIMIT 1', array_merge(['shop', $kind], $mArgs));
    $rows = db()->prepare('SELECT * FROM sales WHERE channel=? AND kind=? AND sold_on BETWEEN ? AND ? ORDER BY sold_on DESC, id DESC LIMIT 300');
    $rows->execute(array_merge(['shop', $kind], $mArgs)); $rows = $rows->fetchAll();
  }
  $kn = db()->prepare('SELECT name, buy_price, sell_price FROM sales WHERE channel=? ORDER BY id DESC LIMIT 400');
  $kn->execute(['shop']);
  foreach ($kn->fetchAll() as $k) {
    $key = mb_strtolower(trim((string)$k['name']));
    if ($key === '' || isset($known[$key])) continue;
    $known[$key] = ['name' => (string)$k['name'], 'b' => (float)$k['buy_price'], 's' => (float)$k['sell_price']];
    $knownJs[$key] = [(float)$k['buy_price'], (float)$k['sell_price']];
  }
  // أسعار الإكسسوارات من صفحة «تسعير الإكسسوارات» بتغلب آخر بيعة بنفس الاسم
  try {
    $ap = db()->query('SELECT name, buy_price, sell_price FROM acc_prices ORDER BY id DESC LIMIT 400')->fetchAll();
    foreach ($ap as $k) {
      $key = mb_strtolower(trim((string)$k['name']));
      if ($key === '') continue;
      $known[$key] = ['name' => (string)$k['name'], 'b' => (float)$k['buy_price'], 's' => (float)$k['sell_price']];
      $knownJs[$key] = [(float)$k['buy_price'], (float)$k['sell_price']];
    }
  } catch (Throwable $e) {}
}

// اقتراحات اسم المنتج: أسماء البيعات القديمة + أسماء منتجات المتجر (الأسعار مش بتتأثر بالاقتراحات)
$nameOpts = [];
foreach ($known as $__k) {
  $__key = mb_strtolower(trim((string)$__k['name']));
  if ($__key !== '') $nameOpts[$__key] = (string)$__k['name'];
}
try {
  $__pn = db()->query("SELECT name_ar FROM products WHERE name_ar <> '' ORDER BY id DESC LIMIT 800")->fetchAll();
  foreach ($__pn as $__p) {
    $__key = mb_strtolower(trim((string)$__p['name_ar']));
    if ($__key !== '' && !isset($nameOpts[$__key])) $nameOpts[$__key] = (string)$__p['name_ar'];
  }
} catch (Throwable $e) {}
$nameOpts = array_values($nameOpts);

$monthBar = function () use ($self, $ch, $kind, $isShop, $month, $curMonth, $months, $mLabel, $prevM, $nextM, $AR_MONTHS, $yearsFrom, $curYear, $selYear, $selMon) {
  $base = $self . '?ch=' . $ch . ($isShop ? '&kind=' . $kind : '');
  echo '<form method="get" class="month-bar">';
  echo '<input type="hidden" name="ch" value="' . esc($ch) . '">';
  if ($isShop) echo '<input type="hidden" name="kind" value="' . esc($kind) . '">';
  echo '<div class="m-pick">';
  echo '<label>الشهر<select name="mo" onchange="this.form.submit()">';
  for ($i = 1; $i <= 12; $i++) {
    echo '<option value="' . $i . '"' . ($i === $selMon ? ' selected' : '') . '>' . esc($AR_MONTHS[$i]) . '</option>';
  }
  echo '</select></label>';
  echo '<label>السنة<select name="y" onchange="this.form.submit()">';
  for ($yy = $curYear; $yy >= $yearsFrom; $yy--) {
    echo '<option value="' . $yy . '"' . ($yy === $selYear ? ' selected' : '') . '>' . $yy . '</option>';
  }
  echo '</select></label>';
  echo '</div>';
  echo '<div class="month-nav">';
  if ($prevM !== '') echo '<a class="btn" href="' . esc($base . '&m=' . $prevM) . '">← الشهر اللي فات</a>';
  if ($nextM !== '') echo '<a class="btn" href="' . esc($base . '&m=' . $nextM) . '">الشهر اللي جاي →</a>';
  echo '<a class="btn' . ($month === $curMonth ? ' primary' : '') . '" href="' . esc($base . '&m=' . $curMonth) . '">الشهر الحالي</a>';
  echo '</div>';
  echo '</form>';
};
?>
<?php
// الرصيد المرحّل: صافي كل شهر (بعد المصروفات في المحل) بيتحوّل للشهر اللي بعده، والسالب بيتحوّل بالسالب
$netByMonth = [];
try {
  if (!$isShop) {
    foreach (db()->query("SELECT DATE_FORMAT(sold_on,'%Y-%m') m, COALESCE(SUM((sell_price-buy_price)*qty),0) net FROM sales WHERE channel='store' GROUP BY 1") as $r) {
      if (!empty($r['m'])) $netByMonth[(string)$r['m']] = round((float)$r['net'], 2);
    }
  } else {
    foreach (db()->query("SELECT DATE_FORMAT(sold_on,'%Y-%m') m, COALESCE(SUM((sell_price-buy_price)*qty),0) net FROM sales WHERE channel='shop' GROUP BY 1") as $r) {
      if (!empty($r['m'])) $netByMonth[(string)$r['m']] = round((float)$r['net'], 2);
    }
    foreach (db()->query("SELECT DATE_FORMAT(spent_on,'%Y-%m') m, COALESCE(SUM(amount),0) s FROM shop_expenses GROUP BY 1") as $r) {
      if (!empty($r['m'])) $netByMonth[(string)$r['m']] = round(($netByMonth[(string)$r['m']] ?? 0) - (float)$r['s'], 2);
    }
  }
} catch (Throwable $e) {}
ksort($netByMonth);
$carryOpen = 0.0;
foreach ($netByMonth as $mm => $nv) { if ((string)$mm < $month) $carryOpen += $nv; }
$carryOpen = round($carryOpen, 2);
$netThisMonth = round((float)($netByMonth[$month] ?? 0), 2);
$carryClose = round($carryOpen + $netThisMonth, 2);
$carryTotal = round(array_sum($netByMonth), 2);
$carryBox = function () use ($carryOpen, $netThisMonth, $carryClose, $carryTotal, $mLabelMonth, $isShop) {
  $neg = function ($v) { return $v < 0 ? ' style="color:#c02626"' : ''; };
  echo '<div class="panel" style="padding:12px 14px;margin:0 0 14px">';
  echo '<p style="margin:0 0 6px;font-weight:700;color:#8a6a12;font-size:.9rem">الرصيد المرحّل — ' . ($isShop ? 'المحل' : 'المتجر') . '</p>';
  echo '<p class="muted small" style="margin:0 0 10px">صافي كل شهر بيتحوّل للشهر اللي بعده — والشهر اللي بيخسر بيتبعت بالسالب.</p>';
  echo '<div class="' . ($isShop ? 'shop-row' : 'stats') . '" style="margin:0">';
  echo '<div class="stat"><b' . $neg($carryOpen) . '>' . money($carryOpen) . '</b><span>رصيد مرحّل من الشهور اللي فاتت</span></div>';
  echo '<div class="stat"><b' . $neg($netThisMonth) . '>' . money($netThisMonth) . '</b><span>صافي شهر ' . esc($mLabelMonth) . '</span></div>';
  echo '<div class="stat"><b' . $neg($carryClose) . '>' . money($carryClose) . '</b><span>الرصيد اللي بيتحوّل للشهر اللي جاي</span></div>';
  echo '<div class="stat"><b' . $neg($carryTotal) . '>' . money($carryTotal) . '</b><span>المتراكم من أول الشهور</span></div>';
  echo '</div></div>';
};
?>
<?php if (!empty($_GET['saved'])): ?><div class="alert" style="background:#eef8ee;border-color:#cfe8cf;color:#1d6b1d">تم الحفظ.</div><?php endif; ?>
<?php if (!empty($_GET['deleted'])): ?><div class="alert" style="background:#eef8ee;border-color:#cfe8cf;color:#1d6b1d">تم الحذف.</div><?php endif; ?>
<?php if (!empty($_GET['expsaved'])): ?><div class="alert" style="background:#eef8ee;border-color:#cfe8cf;color:#1d6b1d">تم حفظ المصروف.</div><?php endif; ?>
<?php if (!empty($_GET['expdel'])): ?><div class="alert" style="background:#eef8ee;border-color:#cfe8cf;color:#1d6b1d">تم حذف المصروف.</div><?php endif; ?>
<?php foreach ($errors as $er): ?><div class="alert"><?= esc($er) ?></div><?php endforeach; ?>
<style>
.month-bar{display:flex;gap:8px;align-items:center;flex-wrap:wrap;background:#fff;border:1px solid var(--line);border-radius:14px;padding:10px 12px;margin:0 0 14px}
.month-bar .m-pick{display:flex;gap:8px;align-items:center;flex:0 1 auto;min-width:0}
.month-bar label{display:flex;align-items:center;gap:8px;font-weight:700;flex:0 1 190px;min-width:0}
.month-bar select{flex:1 1 auto;min-width:0;padding:10px 12px;border:1px solid var(--line);border-radius:10px;font:inherit;background:#fff;color:var(--ink)}
.month-bar .month-nav{display:flex;gap:8px;flex:0 0 auto}
.month-bar .btn{white-space:nowrap;text-decoration:none;line-height:1.6}
@media (max-width:640px){
  .month-bar{flex-direction:column;align-items:stretch;padding:12px}
  .month-bar .m-pick{display:flex;gap:8px}
  .month-bar .m-pick label{flex:1 1 0;min-width:0;flex-direction:column;align-items:stretch;gap:6px}
  .month-bar .month-nav{display:flex;flex-wrap:wrap}
  .month-bar .month-nav .btn{flex:1 1 0;text-align:center;padding:10px 8px;font-size:.9rem}
  .month-bar .month-nav .btn:last-child{flex:1 1 100%}
}
</style>

<?php if (!$isShop): ?>
<p class="muted small">كل بيعة في المتجر (الموقع) بتتسجل هنا لوحدها. الأرقام دي مش بتختلط بمبيعات المحل ومش بتلمس مخزون الموقع.</p>
<?php $monthBar(); ?>
<p class="muted small" style="margin:-6px 0 10px">كل الأرقام اللي تحت لشهر <b><?= esc($mLabelMonth) ?></b> — وإجمالي كل الشهور في الصندوق اللي تحتهم.</p>
<div class="stats">
  <div class="stat"><b><?= money($mon['rev']) ?></b><span>بيع الشهر</span></div>
  <div class="stat"><b><?= money($mon['cost']) ?></b><span>شرا الشهر</span></div>
  <div class="stat"><b><?= money((float)$mon['rev'] - (float)$mon['cost']) ?></b><span>ربح الشهر</span></div>
  <div class="stat"><b><?= (int)$mon['q'] ?></b><span>عدد القطع المباعة في الشهر</span></div>
  <div class="stat"><b><?= (int)$mon['n'] ?></b><span>عمليات بيع</span></div>
  <div class="stat"><b style="font-size:1.05rem;line-height:1.35"><?= $best ? esc($best['name']) : '—' ?></b><span>أكتر منتج بيتبيع<?= $best ? ' (' . (int)$best['q'] . ' قطعة)' : '' ?></span></div>
</div>
<div class="panel" style="padding:12px 14px">
  <p style="margin:0 0 8px;font-weight:700;color:#8a6a12;font-size:.9rem">إجمالي كل الشهور</p>
  <div class="stats" style="margin:0">
    <div class="stat"><b><?= money($tot['rev']) ?></b><span>إجمالي البيع</span></div>
    <div class="stat"><b><?= money($tot['cost']) ?></b><span>إجمالي الشرا</span></div>
    <div class="stat"><b><?= money((float)$tot['rev'] - (float)$tot['cost']) ?></b><span>إجمالي الربح</span></div>
    <div class="stat"><b><?= (int)$tot['q'] ?></b><span>عدد القطع المباعة</span></div>
    <div class="stat"><b><?= (int)$tot['n'] ?></b><span>عدد عمليات البيع</span></div>
  </div>
</div>
<?php $carryBox(); ?>
<?php else: ?>
<p class="muted small">مبيعات المحل منفصلة تمامًا عن المتجر. اختار الشهر من فوق، وكل تاب فيه أرقامه بس — والأرقام العامة (إجمالي المحل وصافي المحل وإجمالي كل الشهور والرصيد المرحّل) في تاب «نظرة عامة».</p>
<style>
.shop-row{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:12px;margin:0 0 8px}
.shop-row-label{margin:0 0 6px;font-weight:700;color:#8a6a12;font-size:.9rem}
@media (max-width:820px){.shop-row{grid-template-columns:repeat(2,minmax(0,1fr))}}
</style>
<?php $monthBar(); ?>
<?php $tabCurrent = $kind; include __DIR__ . '/includes/shop-tabs.php'; ?>

<?php if ($kind === 'ovw'): ?>
<p class="shop-row-label">الإكسسوارات — <?= esc($mLabelMonth) ?></p>
<div class="shop-row">
  <div class="stat"><b><?= money($acc['rev']) ?></b><span>إجمالي الإكسسوارات</span></div>
  <div class="stat"><b><?= money($acc['cost']) ?></b><span>إجمالي شراء الإكسسوارات</span></div>
  <div class="stat"><b><?= money((float)$acc['rev'] - (float)$acc['cost']) ?></b><span>ربح الإكسسوارات</span></div>
  <div class="stat"><b><?= (int)$acc['q'] ?></b><span>عدد القطع المباعة في الشهر</span></div>
</div>
<p class="shop-row-label">الصيانة — <?= esc($mLabelMonth) ?></p>
<div class="shop-row">
  <div class="stat"><b><?= money($fix['rev']) ?></b><span>إجمالي الصيانة</span></div>
  <div class="stat"><b><?= money($fix['cost']) ?></b><span>إجمالي شراء الصيانة</span></div>
  <div class="stat"><b><?= money((float)$fix['rev'] - (float)$fix['cost']) ?></b><span>ربح الصيانة</span></div>
  <div class="stat"><b><?= (int)$fix['q'] ?></b><span>عدد القطع المباعة في الشهر</span></div>
</div>
<p class="shop-row-label">المصروفات — <?= esc($mLabelMonth) ?></p>
<div class="shop-row">
  <div class="stat"><b><?= money($exp['s']) ?></b><span>إجمالي المصروفات</span></div>
  <div class="stat"><b><?= count($expRows) ?></b><span>عدد المصروفات</span></div>
</div>
<p class="shop-row-label">الشحن — <?= esc($mLabelMonth) ?></p>
<div class="shop-row">
  <div class="stat"><b><?= money($rcMonth['amt']) ?></b><span>إجمالي الشحن</span></div>
  <div class="stat"><b><?= money($rcMonth['cost']) ?></b><span>تكلفة الشحن</span></div>
  <div class="stat"><b><?= money(round($rcMonth['amt'] - $rcMonth['cost'], 2)) ?></b><span>ربح الشحن</span></div>
  <div class="stat"><b><?= money($rcMonth['paid']) ?></b><span>المسدد من عمليات الشهر</span></div>
  <div class="stat"><b<?= $rcDueTotal > 0 ? ' style="color:#c02626"' : '' ?>><?= money($rcDueTotal) ?></b><span>اللي لسه عند الناس (كل الشهور)</span></div>
</div>
<p class="shop-row-label">الكاش — <?= esc($mLabelMonth) ?></p>
<div class="shop-row">
  <div class="stat"><b><?= money($cashMonth['fee']) ?></b><span>عمولات الشهر (ربح)</span></div>
  <div class="stat"><b><?= money($cashW) ?></b><span>رصيد المحفظة</span></div>
  <div class="stat"><b><?= money($cashC) ?></b><span>النقدي في إيدك</span></div>
  <div class="stat"><b><?= money($cashTotal) ?></b><span>الإجمالي (محفظة + نقدي)</span></div>
</div>
<div class="panel" style="padding:12px 14px">
  <p class="shop-row-label" style="margin:0 0 8px">إجمالي كل الشهور</p>
  <div class="shop-row" style="margin:0">
    <div class="stat"><b><?= money($shopTotAll['rev']) ?></b><span>إجمالي المحل</span></div>
    <div class="stat"><b><?= money($profitAll) ?></b><span>إجمالي الربح</span></div>
    <div class="stat"><b><?= money($expAll['s']) ?></b><span>إجمالي المصروفات</span></div>
    <div class="stat"><b<?= $netAll < 0 ? ' style="color:#c02626"' : '' ?>><?= money($netAll) ?></b><span>صافي المحل</span></div>
  </div>
</div>
<?php $carryBox(); ?>

<?php elseif ($kind === 'acc'): ?>
<p class="shop-row-label">الإكسسوارات — <?= esc($mLabelMonth) ?></p>
<div class="shop-row">
  <div class="stat"><b><?= money($acc['rev']) ?></b><span>إجمالي الإكسسوارات</span></div>
  <div class="stat"><b><?= money($acc['cost']) ?></b><span>إجمالي شراء الإكسسوارات</span></div>
  <div class="stat"><b><?= money((float)$acc['rev'] - (float)$acc['cost']) ?></b><span>ربح الإكسسوارات</span></div>
  <div class="stat"><b><?= (int)$acc['q'] ?></b><span>عدد القطع المباعة في الشهر</span></div>
</div>

<?php elseif ($kind === 'fix'): ?>
<p class="shop-row-label">الصيانة — <?= esc($mLabelMonth) ?></p>
<div class="shop-row">
  <div class="stat"><b><?= money($fix['rev']) ?></b><span>إجمالي الصيانة</span></div>
  <div class="stat"><b><?= money($fix['cost']) ?></b><span>إجمالي شراء الصيانة</span></div>
  <div class="stat"><b><?= money((float)$fix['rev'] - (float)$fix['cost']) ?></b><span>ربح الصيانة</span></div>
  <div class="stat"><b><?= (int)$fix['q'] ?></b><span>عدد القطع المباعة في الشهر</span></div>
</div>

<?php elseif ($kind === 'cash'): ?>
<p class="shop-row-label">الكاش — <?= esc($mLabelMonth) ?></p>
<div class="shop-row">
  <div class="stat"><b><?= (int)$cashMonth['n'] ?></b><span>عدد العمليات</span></div>
  <div class="stat"><b><?= money($cashMonth['wd']) ?></b><span>إجمالي المسحوب</span></div>
  <div class="stat"><b><?= money($cashMonth['dp']) ?></b><span>إجمالي المودع</span></div>
  <div class="stat"><b><?= money($cashMonth['fee']) ?></b><span>إجمالي العمولات (الربح)</span></div>
</div>

<?php elseif ($kind === 'exp'): ?>
<p class="shop-row-label">المصروفات — <?= esc($mLabelMonth) ?></p>
<div class="shop-row">
  <div class="stat"><b><?= money($exp['s']) ?></b><span>إجمالي المصروفات</span></div>
  <div class="stat"><b><?= count($expRows) ?></b><span>عدد المصروفات</span></div>
</div>
<?php endif; ?>
<?php endif; ?>

<?php if ($isShop && $kind === 'ship'): ?>
<?php if (!empty($_GET['rcsaved'])): ?><div class="alert" style="background:#eef8ee;border-color:#cfe8cf;color:#1d6b1d">تم تسجيل عملية الشحن.</div><?php endif; ?>
<?php if (!empty($_GET['rcpaid'])): ?><div class="alert" style="background:#eef8ee;border-color:#cfe8cf;color:#1d6b1d">تم تسجيل التسديد.</div><?php endif; ?>
<?php if (!empty($_GET['rcdel'])): ?><div class="alert" style="background:#eef8ee;border-color:#cfe8cf;color:#1d6b1d">تم حذف العملية.</div><?php endif; ?>
<?php if (($_GET['rcerr'] ?? '') === 'big'): ?><div class="alert" style="background:#fdecec;border-color:#f3c9c9;color:#a11d1d">المبلغ أكبر من اللي عليه. الباقي عليه <?= esc((string)($_GET['rcrem'] ?? '0.00')) ?> ج.م — عدّل المبلغ وجرب تاني.</div><?php endif; ?>


<?php $st = in_array((string)($_GET['st'] ?? ''), ['add','due','all'], true) ? (string)$_GET['st'] : 'add'; ?>
<div class="pf-tabs" role="tablist" style="display:flex;gap:8px;flex-wrap:wrap;margin:0 0 16px">
  <a class="btn<?= $st === 'add' ? ' primary' : '' ?>" style="text-decoration:none" href="sales.php?ch=shop&amp;kind=ship&amp;m=<?= esc($month) ?>&amp;st=add">تسجيل عملية شحن</a>
  <a class="btn<?= $st === 'due' ? ' primary' : '' ?>" style="text-decoration:none" href="sales.php?ch=shop&amp;kind=ship&amp;m=<?= esc($month) ?>&amp;st=due">اللي عند الناس<?= $rcDueTotal > 0 ? ' (' . money($rcDueTotal) . ')' : '' ?></a>
  <a class="btn<?= $st === 'all' ? ' primary' : '' ?>" style="text-decoration:none" href="sales.php?ch=shop&amp;kind=ship&amp;m=<?= esc($month) ?>&amp;st=all">عمليات الشحن</a>
</div>

<?php ob_start(); ?><div class="panel">
  <h2>الشحن — <?= esc($mLabelMonth) ?></h2>
  <p class="muted small" style="margin:-6px 0 12px">بيع الرصيد والنت والباقات. الأرقام دي لوحدها — مش داخلة في الإكسسوارات ولا الصيانة ولا صافي المحل.</p>
  <div class="stats">
    <div class="stat"><b><?= money($rcMonth['amt']) ?></b><span>إجمالي الشحن</span></div>
    <div class="stat"><b><?= money($rcMonth['cost']) ?></b><span>تكلفة الشحن</span></div>
    <div class="stat"><b><?= money(round($rcMonth['amt'] - $rcMonth['cost'], 2)) ?></b><span>ربح الشحن</span></div>
    <div class="stat"><b><?= money($rcMonth['paid']) ?></b><span>المسدد من عمليات الشهر</span></div>
    <div class="stat"><b<?= $rcMonth['due'] > 0 ? ' style="color:#c02626"' : '' ?>><?= money($rcMonth['due']) ?></b><span>لسه على عمليات الشهر</span></div>
    <div class="stat"><b><?= (int)$rcMonth['n'] ?></b><span>عدد العمليات</span></div>
  </div>
</div>

<?php $rcStatsPanel = ob_get_clean(); ?>
<?php ob_start(); ?><div class="panel">
  <h2>اللي عند الناس — <?= money($rcDueTotal) ?></h2>
  <p class="muted small" style="margin:-6px 0 12px">كل اللي لسه متسددش، من أي شهر، مجموعة على اسم العميل — لو عليه أكتر من عملية، بتظهرلك مديونية واحدة بإجمالي اللي عليه. انت اللي بتكتب المبلغ المدفوع: كامل أو جزء، بيتخصم من الإجمالي والباقي بيفضل مديونية، وأول ما يبقى صفر الاسم بيطلع من القايمة.</p>
  <?php if (!$rcDebtGroups): ?>
    <p class="muted">مفيش حد عليه فلوس. كله متسدد.</p>
  <?php else: ?>
  <div style="margin:0 0 12px">
    <input type="search" id="rcQ" placeholder="دوّر بالاسم أو رقم الموبايل" aria-label="بحث في اللي عند الناس" style="width:100%;max-width:340px;padding:9px 12px;border:1px solid #ddd;border-radius:8px;font-family:inherit">
  </div>
  <table class="table cards" id="rcDebtTable">
    <thead><tr><th>العميل</th><th>عمليات</th><th>إجمالي عليه</th><th>دفع</th><th>الباقي</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($rcDebtGroups as $g): $nOps = count($g['ops']); ?>
      <tr style="vertical-align:top">
        <td data-label="العميل"><b><?= esc($g['name']) ?></b><?php if ($g['phone'] !== ''): ?><div class="muted small" dir="ltr"><?= esc(admin_view_only_here() ? mask_phone($g['phone']) : $g['phone']) ?></div><?php endif; ?></td>
        <td data-label="عمليات"><?= $nOps ?></td>
        <td data-label="إجمالي عليه"><?= money($g['amt']) ?></td>
        <td data-label="دفع"><?= money($g['paid']) ?></td>
        <td data-label="الباقي"><b style="color:#c02626"><?= money($g['rem']) ?></b></td>
        <td data-label="تسدد">
          <form method="post" style="display:flex;gap:6px;align-items:center;flex-wrap:wrap">
            <input type="hidden" name="csrf" value="<?= csrf() ?>">
            <input type="hidden" name="action" value="rc_payname">
            <input type="hidden" name="st" value="<?= esc($st) ?>">
            <?php foreach ($g['ops'] as $op): ?><input type="hidden" name="ids[]" value="<?= (int)$op['id'] ?>"><?php endforeach; ?>
            <input type="number" step="0.01" min="0" max="<?= esc($g['rem']) ?>" name="pay_amount" value="<?= esc($g['rem']) ?>" style="width:120px" aria-label="المبلغ المدفوع">
            <button class="btn sm primary">تسدد</button>
          </form>
          <?php if ($nOps > 1): ?>
            <details style="margin-top:8px">
              <summary class="muted small" style="cursor:pointer">تفاصيل <?= $nOps ?> عمليات</summary>
              <div style="margin-top:8px;display:grid;gap:6px">
                <?php foreach ($g['ops'] as $r): $rem = round((float)$r['amount'] - (float)$r['paid'], 2); ?>
                  <div style="border:1px solid #eee;border-radius:8px;padding:6px 8px" class="muted small">
                    <?= esc(date('d/m/Y', strtotime($r['on_date']))) ?> · <?= esc($RC_TYPES[$r['rtype']] ?? $r['rtype']) ?> · إجمالي <?= money($r['amount']) ?> · مدفوع <?= money($r['paid']) ?> · باقي <b style="color:#c02626"><?= money($rem) ?></b>
                  </div>
                <?php endforeach; ?>
              </div>
            </details>
          <?php endif; ?>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  <?php endif; ?>
  <script>
  (function(){
    var q = document.getElementById('rcQ');
    if (!q) return;
    q.addEventListener('input', function(){
      var v = this.value.trim();
      var rows = document.querySelectorAll('#rcDebtTable tbody tr');
      for (var i = 0; i < rows.length; i++) {
        rows[i].style.display = (!v || rows[i].innerText.indexOf(v) > -1) ? '' : 'none';
      }
    });
  })();
  </script>
</div>

<?php $rcDebtsPanel = ob_get_clean(); ?>
<?php ob_start(); ?><div class="panel">
  <h2>تسجيل عملية شحن</h2>
  <p class="muted small" style="margin:-6px 0 12px">اكتب اسم العميل ورقمه، النوع، المبلغ اللي خدته منه، وتكلفة الشحن عليك. لو دفع كله اختار «اتسدد»، ولو آجل اختار «آجل» وهيفضل مدين في الليستة اللي فوق.</p>
  <form method="post" class="form-grid">
    <input type="hidden" name="csrf" value="<?= csrf() ?>">
    <input type="hidden" name="action" value="rc_add">
    <input type="hidden" name="st" value="<?= esc($st) ?>">
    <label>اسم العميل<input name="customer" required list="rcNames" autocomplete="off" placeholder="مثال: محمد من الشارع">
      <?php if (!empty($rcNames)): ?><datalist id="rcNames"><?php foreach ($rcNames as $nmOpt): ?><option value="<?= esc($nmOpt) ?>"></option><?php endforeach; ?></datalist><?php endif; ?>
    </label>
    <label>رقم الموبايل (اختياري)<input name="phone" inputmode="tel" placeholder="01xxxxxxxxx"></label>
    <label>النوع
      <select name="rtype">
        <?php foreach ($RC_TYPES as $k => $lbl): ?><option value="<?= esc($k) ?>"><?= esc($lbl) ?></option><?php endforeach; ?>
      </select>
    </label>
    <label>المبلغ اللي خدته (ج.م)<input type="number" step="0.01" min="0" name="amount" required placeholder="0"></label>
    <label>تكلفة الشحن عليك (ج.م)<input type="number" step="0.01" min="0" name="cost" placeholder="0"></label>
    <label>الدفع
      <select name="pay_state">
        <option value="paid">اتسدد</option>
        <option value="due">آجل (عليه فلوس)</option>
      </select>
    </label>
    <label>التاريخ<input type="date" name="on_date" value="<?= esc($formDay) ?>"></label>
    <label>ملاحظة (اختياري)<input name="note" placeholder="مثال: باقة 20 جيجا"></label>
    <div style="display:flex;align-items:end;gap:8px"><button class="btn primary">تسجيل العملية</button></div>
  </form>
</div>

<?php $rcFormPanel = ob_get_clean(); ?>
<?php ob_start(); ?><div class="panel">
  <h2>عمليات الشحن — <?= esc($mLabelMonth) ?> (<?= count($rcRows) ?>)</h2>
  <?php if (!$rcRows): ?>
    <p class="muted">لسه مفيش عمليات شحن في الشهر ده.</p>
  <?php else: ?>
  <table class="table cards">
    <thead><tr><th>التاريخ</th><th>العميل</th><th>النوع</th><th>المبلغ</th><th>التكلفة</th><th>الربح</th><th>المدفوع</th><th>الحالة</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($rcRows as $r): $rem = round((float)$r['amount'] - (float)$r['paid'], 2); ?>
      <tr>
        <td data-label="التاريخ" class="muted small"><?= esc(date('d/m/Y', strtotime($r['on_date']))) ?></td>
        <td data-label="العميل"><?= esc($r['customer']) ?><?php if (!empty($r['note'])): ?><div class="muted small"><?= esc($r['note']) ?></div><?php endif; ?></td>
        <td data-label="النوع"><?= esc($RC_TYPES[$r['rtype']] ?? $r['rtype']) ?></td>
        <td data-label="المبلغ"><?= money($r['amount']) ?></td>
        <td data-label="التكلفة"><?= money($r['cost']) ?></td>
        <td data-label="الربح"><?= money(round((float)$r['amount'] - (float)$r['cost'], 2)) ?></td>
        <td data-label="المدفوع"><?= money($r['paid']) ?></td>
        <td data-label="الحالة"><?php if ($rem > 0.004): ?><span class="badge canceled">مدين <?= money($rem) ?></span><?php else: ?><span class="badge done">مسدد</span><?php endif; ?></td>
        <td style="white-space:nowrap">
          <form method="post" style="display:inline" onsubmit="return confirm('تحذف العملية دي؟')">
            <input type="hidden" name="csrf" value="<?= csrf() ?>">
            <input type="hidden" name="action" value="rc_del">
            <input type="hidden" name="st" value="<?= esc($st) ?>">
            <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
            <button class="btn sm">حذف</button>
          </form>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  <?php endif; ?>
</div>
<?php $rcLogPanel = ob_get_clean(); ?>

<?php if ($st === 'add'): ?>
<?= $rcFormPanel ?>
<?= $rcStatsPanel ?>
<?php elseif ($st === 'due'): ?>
<?= $rcStatsPanel ?>
<?= $rcDebtsPanel ?>
<?php else: ?>
<?= $rcStatsPanel ?>
<?= $rcLogPanel ?>
<?php endif; ?>
<?php endif; ?>

<?php if ($isShop && $kind === 'cash'): ?>
<?php if (!$errors && !empty($_GET['cashsaved'])): ?><div class="alert" style="background:#eef8ee;border-color:#cfe8cf;color:#1d6b1d">تم تسجيل العملية.</div><?php endif; ?>
<?php if (!$errors && !empty($_GET['cashdel'])): ?><div class="alert" style="background:#eef8ee;border-color:#cfe8cf;color:#1d6b1d">تم حذف الحركة.</div><?php endif; ?>
<?php if (!$errors && !empty($_GET['cashadj'])): ?><div class="alert" style="background:#eef8ee;border-color:#cfe8cf;color:#1d6b1d">تم تعديل الرصيد.</div><?php endif; ?>
<?php if (!$errors && !empty($_GET['cashset'])): ?><div class="alert" style="background:#eef8ee;border-color:#cfe8cf;color:#1d6b1d">تم ضبط الأرصدة.</div><?php endif; ?>
<style>
.cash-bal{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:12px}
@media (max-width:640px){.cash-bal{grid-template-columns:1fr}}
.cash-bal .stat b{font-size:1.35rem}
.cash-amt b{font-size:1.05rem}
</style>

<?php if (!empty($_GET['cashpaid'])): ?><div class="alert" style="background:#eef8ee;border-color:#cfe8cf;color:#1d6b1d">تم تسجيل السداد.</div><?php endif; ?>
<?php if (($_GET['cashpayerr'] ?? '') === 'big'): ?><div class="alert" style="background:#fdecec;border-color:#f3c9c9;color:#a11d1d">المبلغ أكبر من اللي عليه. الباقي عليه <?= esc((string)($_GET['cashrem'] ?? '0.00')) ?> ج.م — عدّل المبلغ وجرب تاني.</div><?php endif; ?>

<?php $ct = in_array((string)($_GET['ct'] ?? ''), ['add','adj','set','due','all'], true) ? (string)$_GET['ct'] : 'add'; ?>
<div class="pf-tabs" role="tablist" style="display:flex;gap:8px;flex-wrap:wrap;margin:0 0 16px">
  <a class="btn<?= $ct === 'add' ? ' primary' : '' ?>" style="text-decoration:none" href="sales.php?ch=shop&amp;kind=cash&amp;m=<?= esc($month) ?>&amp;ct=add">تسجيل عملية كاش</a>
  <a class="btn<?= $ct === 'adj' ? ' primary' : '' ?>" style="text-decoration:none" href="sales.php?ch=shop&amp;kind=cash&amp;m=<?= esc($month) ?>&amp;ct=adj">تعديل رصيد يدوي</a>
  <a class="btn<?= $ct === 'set' ? ' primary' : '' ?>" style="text-decoration:none" href="sales.php?ch=shop&amp;kind=cash&amp;m=<?= esc($month) ?>&amp;ct=set">ضبط الأرصدة الافتتاحية</a>
  <a class="btn<?= $ct === 'due' ? ' primary' : '' ?>" style="text-decoration:none" href="sales.php?ch=shop&amp;kind=cash&amp;m=<?= esc($month) ?>&amp;ct=due">اللي عند الناس</a>
  <a class="btn<?= $ct === 'all' ? ' primary' : '' ?>" style="text-decoration:none" href="sales.php?ch=shop&amp;kind=cash&amp;m=<?= esc($month) ?>&amp;ct=all">حركات الكاش</a>
</div>

<?php ob_start(); ?><div class="panel">
  <h2>أرصدة الكاش دلوقتي</h2>
  <p class="muted small" style="margin:-6px 0 12px">دي الأرصدة الحالية (مش مرتبطة بالشهر اللي فوق) — بتتحرك لوحدها مع كل عملية سحب أو إيداع.</p>
  <div class="cash-bal">
    <div class="stat"><b><?= money($cashW) ?></b><span>رصيد المحفظة</span></div>
    <div class="stat"><b><?= money($cashC) ?></b><span>النقدي في إيدك</span></div>
    <div class="stat"><b><?= money($cashTotal) ?></b><span>الإجمالي (محفظة + نقدي)</span></div>
  </div>
  <p class="muted small" style="margin:12px 0 0">الكاش منفصل تمامًا عن المحل: مش داخل في صافي المحل ولا في الرصيد المرحّل ولا في مبيعات الإكسسوارات والشحن والمصروفات. العمولة هي ربحك لوحدها، ومش بتتضاف لأي رصيد.</p>
</div>

<?php $cashBalPanel = ob_get_clean(); ?>
<?php ob_start(); ?><div class="panel">
  <h2>تسجيل عملية كاش</h2>
  <p class="muted small" style="margin:-6px 0 12px"><b>سحب:</b> العميل بيسحب كاش منك — بتديله كاش من إيدك والمبلغ بيدخل المحفظة (المحفظة تزيد والنقدي يقل).<br><b>إيداع:</b> العميل بيدفعلك كاش وبتبعتهوله من المحفظة (النقدي يزيد والمحفظة تقل).</p>
  <form method="post" class="form-grid">
    <input type="hidden" name="csrf" value="<?= csrf() ?>">
    <input type="hidden" name="action" value="cash_add">
    <input type="hidden" name="ct" value="<?= esc($ct) ?>">
    <label>النوع
      <select name="optype" id="cash-optype">
        <option value="withdraw">سحب (العميل بياخد كاش)</option>
        <option value="deposit">إيداع (العميل بيدفع كاش)</option>
      </select>
    </label>
    <label>المبلغ (ج.م)<input type="number" step="0.01" min="0.01" name="amount" required placeholder="0"></label>
    <label>العمولة (ج.م)<input type="number" step="0.01" min="0" name="fee" placeholder="0"></label>
    <label>اسم العميل (اختياري)<input name="customer" list="cashNames" autocomplete="off" placeholder="مثال: محمد من الشارع">
      <?php if (!empty($cashNames)): ?><datalist id="cashNames"><?php foreach ($cashNames as $nmC): ?><option value="<?= esc($nmC) ?>"></option><?php endforeach; ?></datalist><?php endif; ?>
    </label>
    <label>رقم الموبايل (اختياري)<input name="phone" inputmode="tel" placeholder="01xxxxxxxxx"></label>
    <label>التاريخ<input type="date" name="on_date" value="<?= esc($formDay) ?>"></label>
    <label>ملاحظة (اختياري)<input name="note" placeholder="مثال: فودافون كاش"></label>
    <div style="display:flex;align-items:end;gap:8px"><button class="btn primary">تسجيل العملية</button></div>
  </form>
</div>

<?php $cashAddPanel = ob_get_clean(); ?>
<?php ob_start(); ?><div class="panel">
  <h2>تعديل رصيد يدوي</h2>
  <p class="muted small" style="margin:-6px 0 12px">لو حطيت فلوس في المحفظة من بره، أو خدت كاش من الإيد للجيب — سجّلها هنا بسببها. الحركة بتتسجل في الليستة تحت ومينفعش تنزل الرصيد تحت الصفر.</p>
  <form method="post" class="form-grid">
    <input type="hidden" name="csrf" value="<?= csrf() ?>">
    <input type="hidden" name="action" value="cash_adj">
    <input type="hidden" name="ct" value="<?= esc($ct) ?>">
    <label>على إيه
      <select name="adj_where">
        <option value="wallet">المحفظة</option>
        <option value="cash">النقدي في إيدك</option>
      </select>
    </label>
    <label>الاتجاه
      <select name="adj_dir">
        <option value="in">زيادة</option>
        <option value="out">نقصان</option>
      </select>
    </label>
    <label>المبلغ (ج.م)<input type="number" step="0.01" min="0.01" name="adj_amount" required placeholder="0"></label>
    <label>السبب<input name="adj_reason" required placeholder="مثال: تحويل من بره"></label>
    <label>التاريخ<input type="date" name="on_date" value="<?= esc($formDay) ?>"></label>
    <div style="display:flex;align-items:end;gap:8px"><button class="btn primary">تعديل الرصيد</button></div>
  </form>
</div>

<?php $cashAdjPanel = ob_get_clean(); ?>
<?php ob_start(); ?><div class="panel">
  <h2>ضبط الأرصدة الافتتاحية</h2>
  <p class="muted small" style="margin:-6px 0 12px">اكتب الرصيد اللي المفروض يكون دلوقتي في المحفظة وفي إيدك، والنظام يسجّل الفرق لوحده في الليستة.</p>
  <form method="post" class="form-grid">
    <input type="hidden" name="csrf" value="<?= csrf() ?>">
    <input type="hidden" name="action" value="cash_set">
    <input type="hidden" name="ct" value="<?= esc($ct) ?>">
    <label>رصيد المحفظة (ج.م)<input type="number" step="0.01" min="0" name="set_wallet" value="<?= esc(number_format($cashW, 2, '.', '')) ?>" required></label>
    <label>النقدي في إيدك (ج.م)<input type="number" step="0.01" min="0" name="set_cash" value="<?= esc(number_format($cashC, 2, '.', '')) ?>" required></label>
    <label>التاريخ<input type="date" name="on_date" value="<?= esc($formDay) ?>"></label>
    <div style="display:flex;align-items:end;gap:8px"><button class="btn">ضبط الأرصدة</button></div>
  </form>
</div>

<?php $cashSetPanel = ob_get_clean(); ?>
<?php ob_start(); ?><div class="panel">
  <h2>حركات الكاش — <?= esc($mLabelMonth) ?> (<?= count($cashRows) ?>)</h2>
  <?php if (!$cashRows): ?>
    <p class="muted">لسه مفيش حركات كاش في الشهر ده.</p>
  <?php else: ?>
  <table class="table cards">
    <thead><tr><th>التاريخ</th><th>النوع</th><th>العميل</th><th>المبلغ</th><th>العمولة</th><th>المحفظة</th><th>النقدي</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($cashRows as $cr):
      $ck = (string)$cr['kind'];
      $cw = (float)$cr['wdelta']; $cc = (float)$cr['cdelta'];
      $fmt = function ($v) { return ($v > 0 ? '+' : ($v < 0 ? '−' : '')) . money(abs($v)); };
      if ($ck === 'op') {
        $tLabel = ((string)$cr['optype'] === 'withdraw') ? 'سحب' : 'إيداع';
      } elseif ($ck === 'adj') {
        $tLabel = 'تعديل رصيد';
      } elseif ($ck === 'pay') {
        $tLabel = 'سداد مديونية';
      } else {
        $tLabel = 'ضبط الأرصدة';
      }
    ?>
      <tr>
        <td data-label="التاريخ" class="muted small"><?= esc(date('d/m/Y', strtotime($cr['on_date']))) ?></td>
        <td data-label="النوع"><b><?= esc($tLabel) ?></b><?php if (!empty($cr['note'])): ?><div class="muted small"><?= esc($cr['note']) ?></div><?php endif; ?></td>
        <td data-label="العميل"><?= !empty($cr['customer']) ? esc($cr['customer']) : '<span class="muted">—</span>' ?><?php if (!empty($cr['phone'])): ?><div class="muted small" dir="ltr"><?= esc(admin_view_only_here() ? mask_phone((string)$cr['phone']) : (string)$cr['phone']) ?></div><?php endif; ?></td>
        <td data-label="المبلغ" class="cash-amt"><b><?= (float)$cr['amount'] > 0 ? money($cr['amount']) : '—' ?></b></td>
        <td data-label="العمولة"><?= (float)$cr['fee'] > 0 ? '<b>' . money($cr['fee']) . '</b>' : '<span class="muted">—</span>' ?></td>
        <td data-label="المحفظة"><?= abs($cw) > 0.004 ? '<b' . ($cw < 0 ? ' style="color:#c02626"' : '') . '>' . esc($fmt($cw)) . '</b>' : '<span class="muted">—</span>' ?></td>
        <td data-label="النقدي"><?= abs($cc) > 0.004 ? '<b' . ($cc < 0 ? ' style="color:#c02626"' : '') . '>' . esc($fmt($cc)) . '</b>' : '<span class="muted">—</span>' ?></td>
        <td style="white-space:nowrap">
          <form method="post" style="display:inline" onsubmit="return confirm('تحذف الحركة دي؟ الأرصدة هتترجع زي ما كانت قبلها.')">
            <input type="hidden" name="csrf" value="<?= csrf() ?>">
            <input type="hidden" name="action" value="cash_del">
            <input type="hidden" name="ct" value="<?= esc($ct) ?>">
            <input type="hidden" name="id" value="<?= (int)$cr['id'] ?>">
            <button class="btn sm">حذف</button>
          </form>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  <?php endif; ?>
</div>
<?php $cashLogPanel = ob_get_clean(); ?>

<?php $cashDueTotal = 0.0; foreach ($cashDebtGroups as $g) $cashDueTotal += $g['rem']; $cashDueTotal = round($cashDueTotal, 2); ?>
<?php ob_start(); ?><div class="panel">
  <h2>اللي عند الناس — <?= money($cashDueTotal) ?></h2>
  <p class="muted small" style="margin:-6px 0 12px">كل اللي لسه عليه فلوس في الكاش، مجموعة على اسم العميل — سحب الكاش مديونية، والإيداع والسداد بينقصوها. انت اللي بتكتب المبلغ المدفوع: كامل أو جزء، والباقي بيفضل مديونية.</p>
  <?php if (!$cashDebtGroups): ?>
    <p class="muted">مفيش حد عليه فلوس في الكاش.</p>
  <?php else: ?>
  <div style="margin:0 0 12px">
    <input type="search" id="cashQ" placeholder="دوّر بالاسم أو رقم الموبايل" aria-label="بحث في اللي عند الناس" style="width:100%;max-width:340px;padding:9px 12px;border:1px solid #ddd;border-radius:8px;font-family:inherit">
  </div>
  <table class="table cards" id="cashDebtTable">
    <thead><tr><th>العميل</th><th>عمليات</th><th>إجمالي عليه</th><th>دفع</th><th>الباقي</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($cashDebtGroups as $g): $nOps = $g['n']; ?>
      <tr style="vertical-align:top">
        <td data-label="العميل"><b><?= esc($g['name']) ?></b><?php if ($g['phone'] !== ''): ?><div class="muted small" dir="ltr"><?= esc(admin_view_only_here() ? mask_phone($g['phone']) : $g['phone']) ?></div><?php endif; ?></td>
        <td data-label="عمليات"><?= (int)$nOps ?></td>
        <td data-label="إجمالي عليه"><?= money($g['wd']) ?></td>
        <td data-label="دفع"><?= money($g['dp']) ?></td>
        <td data-label="الباقي"><b style="color:#c02626"><?= money($g['rem']) ?></b></td>
        <td data-label="تسدد">
          <form method="post" style="display:flex;gap:6px;align-items:center;flex-wrap:wrap">
            <input type="hidden" name="csrf" value="<?= csrf() ?>">
            <input type="hidden" name="action" value="cash_payname">
            <input type="hidden" name="ct" value="<?= esc($ct) ?>">
            <input type="hidden" name="customer" value="<?= esc($g['name']) ?>">
            <input type="number" step="0.01" min="0" max="<?= esc($g['rem']) ?>" name="pay_amount" value="<?= esc($g['rem']) ?>" style="width:120px" aria-label="المبلغ المدفوع">
            <button class="btn sm primary">تسدد</button>
          </form>
          <details style="margin-top:8px">
            <summary class="muted small" style="cursor:pointer">تفاصيل الحركات</summary>
            <div style="margin-top:8px;display:grid;gap:6px">
              <?php foreach ($g['ops'] as $op): ?>
                <div style="border:1px solid #eee;border-radius:8px;padding:6px 8px" class="muted small">
                  <?= esc(date('d/m/Y', strtotime($op['on_date']))) ?> ·
                  <?= (string)$op['kind'] === 'pay' ? 'سداد' : ((string)$op['optype'] === 'withdraw' ? 'سحب' : 'إيداع') ?> ·
                  <?= money($op['amount']) ?>
                </div>
              <?php endforeach; ?>
            </div>
          </details>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  <?php endif; ?>
  <script>
  (function(){
    var q = document.getElementById('cashQ');
    if (!q) return;
    q.addEventListener('input', function(){
      var v = this.value.trim();
      var rows = document.querySelectorAll('#cashDebtTable tbody tr');
      for (var i = 0; i < rows.length; i++) {
        rows[i].style.display = (!v || rows[i].innerText.indexOf(v) > -1) ? '' : 'none';
      }
    });
  })();
  </script>
</div>
<?php $cashDuePanel = ob_get_clean(); ?>

<?php if ($ct === 'add'): ?>
<?= $cashAddPanel ?>
<?= $cashBalPanel ?>
<?php elseif ($ct === 'adj'): ?>
<?= $cashBalPanel ?>
<?= $cashAdjPanel ?>
<?php elseif ($ct === 'set'): ?>
<?= $cashBalPanel ?>
<?= $cashSetPanel ?>
<?php elseif ($ct === 'due'): ?>
<?= $cashBalPanel ?>
<?= $cashDuePanel ?>
<?php else: ?>
<?= $cashBalPanel ?>
<?= $cashLogPanel ?>
<?php endif; ?>
<?php endif; ?>

<style>
.ac-label{position:relative}
.ac-box{position:relative;display:block}
.ac-list{position:absolute;z-index:60;left:0;right:0;top:100%;margin-top:2px;background:#fff;border:1px solid #e6e2d8;border-radius:10px;box-shadow:0 10px 24px rgba(17,17,17,.12);max-height:260px;overflow:auto;display:none}
.ac-list.show{display:block}
.ac-item{padding:10px 12px;cursor:pointer;font-size:.95rem;line-height:1.5;border-bottom:1px solid #f4f1ea}
.ac-item:last-child{border-bottom:0}
.ac-item.on,.ac-item:hover{background:#fbf3da}
@media (max-width:640px){.ac-item{padding:13px 12px;font-size:1rem}}
</style>
<?php if (!$isShop || $kind === 'acc' || $kind === 'fix'): ?>
<div class="panel">
  <h2><?= $edit ? 'تعديل بيعة' : 'تسجيل بيعة' ?><?= $isShop ? ' — ' . esc($KINDS[$kind]) : '' ?></h2>
  <p class="muted small" style="margin:-6px 0 12px"><?= $isShop ? 'اكتب اسم المنتج — سعر الشرا والبيع بييجوا لوحدهم من صفحة «تسعير الإكسسوارات» أو من آخر بيعة بنفس الاسم.' : 'اختار المنتج من اللستة أو اكتب اسمه — لو بعت نفس المنتج قبل كده، سعر الشرا والبيع بييجوا لوحدهم.' ?></p>
  <form method="post" class="form-grid">
    <input type="hidden" name="csrf" value="<?= csrf() ?>">
    <input type="hidden" name="action" value="<?= $edit ? 'save' : 'add' ?>">
    <?php if ($isShop): ?><input type="hidden" name="kind" value="<?= esc($kind) ?>"><?php endif; ?>
    <?php if ($edit): ?><input type="hidden" name="id" value="<?= (int)$edit['id'] ?>"><?php endif; ?>
    <?php if (!$isShop): ?>
    <label>المنتج من القائمة (اختياري)
      <select id="pf-pick">
        <option value="">— اكتب الاسم تحت —</option>
        <?php foreach ($prods as $p): ?>
          <option value="<?= (int)$p['id'] ?>" data-name="<?= esc($p['name_ar']) ?>" data-buy="<?= (float)($p['buy'] ?? 0) ?>" data-sell="<?= (float)$p['price'] ?>"><?= esc($p['name_ar']) ?><?= $p['sku'] ? ' — ' . esc($p['sku']) : '' ?></option>
        <?php endforeach; ?>
      </select>
    </label>
    <?php endif; ?>
    <label class="ac-label">اسم المنتج
      <span class="ac-box">
        <input name="name" id="pf-name" list="pf-names" value="<?= esc($edit['name'] ?? '') ?>" required autocomplete="off" placeholder="مثال: برفان تركي 50 مل">
        <datalist id="pf-names"><?php foreach ($nameOpts as $__nm): ?><option value="<?= esc($__nm) ?>"></option><?php endforeach; ?></datalist>
        <div class="ac-list" id="pf-ac" role="listbox"></div>
      </span>
    </label>
    <input type="hidden" name="product_id" id="pf-pid" value="<?= (int)($edit['product_id'] ?? 0) ?>">
    <label>سعر الشرا (ج.م)<input type="number" step="0.01" min="0" name="buy_price" id="pf-buy" value="<?= esc($edit['buy_price'] ?? '') ?>" placeholder="0"></label>
    <label>سعر البيع (ج.م)<input type="number" step="0.01" min="0" name="sell_price" id="pf-sell" value="<?= esc($edit['sell_price'] ?? '') ?>" required placeholder="0"></label>
    <label>الكمية<input type="number" min="1" name="qty" value="<?= (int)($edit['qty'] ?? 1) ?>"></label>
    <label>التاريخ<input type="date" name="sold_on" value="<?= esc($edit['sold_on'] ?? $formDay) ?>"></label>
    <label>اسم العميل (اختياري)<input name="customer" value="<?= esc($edit['customer'] ?? '') ?>"></label>
    <label>ملاحظة (اختياري)<input name="note" value="<?= esc($edit['note'] ?? '') ?>"></label>
    <div style="display:flex;align-items:end;gap:8px">
      <button class="btn primary"><?= $edit ? 'حفظ التعديل' : 'تسجيل البيعة' ?></button>
      <?php if ($edit): ?><a class="btn" href="<?= esc($back) ?>">إلغاء</a><?php endif; ?>
    </div>
  </form>
</div>

<div class="panel">
  <h2>البيعات<?= $isShop ? ' — ' . esc($KINDS[$kind]) : '' ?> — <?= esc($mLabelMonth) ?> (<?= count($rows) ?>)</h2>
  <?php if (!$rows): ?>
    <p class="muted">لسه مفيش بيعات متسجلة هنا.</p>
  <?php else: ?>
  <table class="table cards">
    <thead><tr><th>التاريخ</th><th>المنتج</th><th>العميل</th><th>الكمية</th><th>شرا</th><th>بيع</th><th>ربح</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($rows as $r): $pr = ((float)$r['sell_price'] - (float)$r['buy_price']) * (int)$r['qty']; ?>
      <tr>
        <td data-label="التاريخ" class="muted small"><?= esc(date('d/m/Y', strtotime($r['sold_on']))) ?></td>
        <td data-label="المنتج"><?= esc($r['name']) ?><?= $r['note'] ? '<div class="muted small">' . esc($r['note']) . '</div>' : '' ?></td>
        <td data-label="العميل"><?= $r['customer'] ? esc($r['customer']) : '<span class="muted">—</span>' ?></td>
        <td data-label="الكمية"><?= (int)$r['qty'] ?></td>
        <td data-label="شرا"><?= money($r['buy_price']) ?></td>
        <td data-label="بيع"><?= money($r['sell_price']) ?></td>
        <td data-label="ربح"><?= money($pr) ?></td>
        <td style="white-space:nowrap">
          <a class="btn sm" href="<?= esc($back . '&edit=' . (int)$r['id']) ?>">تعديل</a>
          <form method="post" style="display:inline" onsubmit="return confirm('تحذف البيعة دي؟')">
            <input type="hidden" name="csrf" value="<?= csrf() ?>">
            <input type="hidden" name="action" value="del">
            <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
            <button class="btn sm">حذف</button>
          </form>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  <p class="muted small">إجمالي اللي ظاهر: بيع <?= money($kTot['rev']) ?> · شرا <?= money($kTot['cost']) ?> · ربح <?= money((float)$kTot['rev'] - (float)$kTot['cost']) ?></p>
  <?php endif; ?>
</div>
<?php endif; ?>

<?php if ($isShop && $kind === 'exp'): ?>
<div class="panel">
  <h2>المصروفات — <?= esc($mLabelMonth) ?> (<?= count($expRows) ?>)</h2>
  <p class="muted small" style="margin:-6px 0 12px">مصاريف الشهر المختار: إيجار، كهربا، قطع غيار، أي حاجة بتدفعها. الإجمالي وصافي المحل فوق بيتحسبوا من الشهر ده.</p>
  <form method="post" class="form-grid">
    <input type="hidden" name="csrf" value="<?= csrf() ?>">
    <input type="hidden" name="action" value="<?= $expEdit ? 'exp_save' : 'exp_add' ?>">
    <?php if ($expEdit): ?><input type="hidden" name="id" value="<?= (int)$expEdit['id'] ?>"><?php endif; ?>
    <label>المصروف<input name="title" value="<?= esc($expEdit['title'] ?? '') ?>" required placeholder="مثال: إيجار المحل"></label>
    <label>المبلغ (ج.م)<input type="number" step="0.01" min="0" name="amount" value="<?= esc($expEdit['amount'] ?? '') ?>" required placeholder="0"></label>
    <label>التاريخ<input type="date" name="spent_on" value="<?= esc($expEdit['spent_on'] ?? $formDay) ?>"></label>
    <label>ملاحظة (اختياري)<input name="note" value="<?= esc($expEdit['note'] ?? '') ?>"></label>
    <div style="display:flex;align-items:end;gap:8px">
      <button class="btn primary"><?= $expEdit ? 'حفظ التعديل' : 'إضافة المصروف' ?></button>
      <?php if ($expEdit): ?><a class="btn" href="<?= esc($back) ?>">إلغاء</a><?php endif; ?>
    </div>
  </form>
  <?php if (!$expRows): ?>
    <p class="muted">لسه مفيش مصروفات متسجلة.</p>
  <?php else: ?>
  <table class="table cards">
    <thead><tr><th>التاريخ</th><th>المصروف</th><th>المبلغ</th><th>ملاحظة</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($expRows as $x): ?>
      <tr>
        <td data-label="التاريخ" class="muted small"><?= esc(date('d/m/Y', strtotime($x['spent_on']))) ?></td>
        <td data-label="المصروف"><?= esc($x['title']) ?></td>
        <td data-label="المبلغ"><b><?= money($x['amount']) ?></b></td>
        <td data-label="ملاحظة"><?= $x['note'] ? esc($x['note']) : '<span class="muted">—</span>' ?></td>
        <td style="white-space:nowrap">
          <a class="btn sm" href="<?= esc($back . '&expedit=' . (int)$x['id']) ?>">تعديل</a>
          <form method="post" style="display:inline" onsubmit="return confirm('تحذف المصروف ده؟')">
            <input type="hidden" name="csrf" value="<?= csrf() ?>"><input type="hidden" name="action" value="exp_del"><input type="hidden" name="id" value="<?= (int)$x['id'] ?>">
            <button class="btn sm">حذف</button>
          </form>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  <p class="muted small">إجمالي مصروفات <?= esc($mLabelMonth) ?>: <b><?= money($exp['s']) ?></b></p>
  <?php endif; ?>
</div>
<?php endif; ?>

<script>
(function () {
  var pick = document.getElementById('pf-pick');
  var KNOWN = <?= json_encode($knownJs, JSON_UNESCAPED_UNICODE) ?>;
  var nameEl = document.getElementById('pf-name');
  function fillFromName() {
    var k = (nameEl.value || '').trim().toLowerCase();
    if (!KNOWN[k]) return;
    var buyEl = document.getElementById('pf-buy'), sellEl = document.getElementById('pf-sell');
    if (!buyEl.value) buyEl.value = Number(KNOWN[k][0]).toFixed(2);
    if (!sellEl.value) sellEl.value = Number(KNOWN[k][1]).toFixed(2);
  }
  if (nameEl) { nameEl.addEventListener('change', fillFromName); nameEl.addEventListener('blur', fillFromName); }

  // اقتراحات اسم المنتج — قايمة في الصفحة نفسها (بتشتغل على أي متصفح، والـ datalist بديل احتياطي)
  var NAMES = <?= json_encode($nameOpts, JSON_UNESCAPED_UNICODE) ?>;
  var acList = document.getElementById('pf-ac');
  if (nameEl && acList && NAMES.length) {
    var acItems = [], acIdx = -1;
    function acNorm(v) {
      return (v || '').toString().trim().toLowerCase()
        .replace(/[أإآ]/g, 'ا').replace(/ى/g, 'ي').replace(/ة/g, 'ه')
        .replace(/\s+/g, ' ');
    }
    function acHide() { acList.classList.remove('show'); acList.innerHTML = ''; acItems = []; acIdx = -1; }
    function acPick(v) { nameEl.value = v; acHide(); fillFromName(); }
    function acRender() {
      var q = acNorm(nameEl.value);
      if (!q) { acHide(); return; }
      var hits = [];
      for (var i = 0; i < NAMES.length && hits.length < 8; i++) {
        if (acNorm(NAMES[i]).indexOf(q) > -1) hits.push(NAMES[i]);
      }
      if (!hits.length) { acHide(); return; }
      acList.innerHTML = '';
      hits.forEach(function (v) {
        var d = document.createElement('div');
        d.className = 'ac-item';
        d.setAttribute('role', 'option');
        d.textContent = v;
        d.addEventListener('mousedown', function (e) { e.preventDefault(); acPick(v); });
        acList.appendChild(d);
      });
      acItems = hits; acIdx = -1;
      acList.classList.add('show');
    }
    nameEl.removeAttribute('list'); // القايمة بتاعتنا بدل قايمة المتصفح
    nameEl.addEventListener('input', acRender);
    nameEl.addEventListener('focus', acRender);
    nameEl.addEventListener('keydown', function (e) {
      if (!acList.classList.contains('show')) return;
      var nodes = acList.querySelectorAll('.ac-item');
      if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
        e.preventDefault();
        acIdx = e.key === 'ArrowDown' ? Math.min(acIdx + 1, nodes.length - 1) : Math.max(acIdx - 1, 0);
        for (var i = 0; i < nodes.length; i++) nodes[i].classList.toggle('on', i === acIdx);
      } else if (e.key === 'Enter') {
        if (acIdx > -1 && acItems[acIdx]) { e.preventDefault(); acPick(acItems[acIdx]); }
      } else if (e.key === 'Escape') {
        acHide();
      }
    });
    nameEl.addEventListener('blur', function () { setTimeout(acHide, 150); });
  }

  if (!pick) return;
  pick.addEventListener('change', function () {
    var o = pick.options[pick.selectedIndex];
    if (!o || !o.value) { document.getElementById('pf-pid').value = '0'; return; }
    document.getElementById('pf-pid').value = o.value;
    document.getElementById('pf-name').value = o.getAttribute('data-name') || '';
    var buy = parseFloat(o.getAttribute('data-buy') || '0');
    var sell = parseFloat(o.getAttribute('data-sell') || '0');
    if (buy > 0) document.getElementById('pf-buy').value = buy.toFixed(2);
    if (sell > 0) document.getElementById('pf-sell').value = sell.toFixed(2);
  });
})();
</script>
<?php require __DIR__ . '/includes/footer.php'; ?>
