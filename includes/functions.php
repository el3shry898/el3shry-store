<?php
function esc($s): string { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
function money($v): string {
  $en = function_exists('is_en') ? is_en() : false;
  return number_format((float)$v, 2) . ($en ? ' EGP' : ' ج.م');
}
function setting(string $k, string $def = ''): string {
  $row = db()->prepare('SELECT v FROM settings WHERE k=?'); $row->execute([$k]);
  $r = $row->fetch(); return $r ? $r['v'] : $def;
}
function set_setting(string $k, string $v): void {
  db()->prepare('INSERT INTO settings (k,v) VALUES (?,?) ON DUPLICATE KEY UPDATE v=VALUES(v)')->execute([$k, $v]);
}
const GOVS = [
  ['cairo','القاهرة'],['giza','الجيزة'],['alexandria','الإسكندرية'],['dakahlia','الدقهلية'],['sharqia','الشرقية'],
  ['gharbia','الغربية'],['qalyubia','القليوبية'],['menoufia','المنوفية'],['beheira','البحيرة'],['kafr_el_sheikh','كفر الشيخ'],
  ['damietta','دمياط'],['port_said','بورسعيد'],['ismailia','الإسماعيلية'],['suez','السويس'],['fayoum','الفيوم'],
  ['beni_suef','بني سويف'],['minya','المنيا'],['assiut','أسيوط'],['sohag','سوهاج'],['qena','قنا'],['luxor','الأقصر'],
  ['aswan','أسوان'],['red_sea','البحر الأحمر'],['new_valley','الوادي الجديد'],['matrouh','مطروح'],
  ['north_sinai','شمال سيناء'],['south_sinai','جنوب سيناء'],
];
// الدفع عند الاستلام: العميل بيدفع مصاريف الشحن مقدم على فودافون كاش، والباقي للمندوب
function cod_upfront(float $total, float $shipping): array {
  $deposit = round(min($shipping, $total), 2);
  return [$deposit, round($total - $deposit, 2)];
}
function free_ship_threshold(): float { return (float)setting('free_ship_threshold', '500'); }
function ship_free(float $subtotal): bool {
  $t = free_ship_threshold();
  return $t > 0 && $subtotal >= $t;
}
function old_price_of(array $p): ?float {
  $o = isset($p['old_price']) ? (float)$p['old_price'] : 0;
  return ($o > (float)$p['price']) ? $o : null;
}
const GOVS_EN = [
  'cairo'=>'Cairo','giza'=>'Giza','alexandria'=>'Alexandria','dakahlia'=>'Dakahlia','sharqia'=>'Sharqia',
  'gharbia'=>'Gharbia','qalyubia'=>'Qalyubia','menoufia'=>'Menoufia','beheira'=>'Beheira','kafr_el_sheikh'=>'Kafr El Sheikh',
  'damietta'=>'Damietta','port_said'=>'Port Said','ismailia'=>'Ismailia','suez'=>'Suez','fayoum'=>'Fayoum',
  'beni_suef'=>'Beni Suef','minya'=>'Minya','assiut'=>'Assiut','sohag'=>'Sohag','qena'=>'Qena','luxor'=>'Luxor',
  'aswan'=>'Aswan','red_sea'=>'Red Sea','new_valley'=>'New Valley','matrouh'=>'Matrouh',
  'north_sinai'=>'North Sinai','south_sinai'=>'South Sinai',
];
function gov_name(string $key): string {
  if (function_exists('is_en') && is_en() && isset(GOVS_EN[$key])) return GOVS_EN[$key];
  foreach (GOVS as $g) if ($g[0] === $key) return $g[1]; return $key;
}

function start_session(): void {
  if (session_status() === PHP_SESSION_ACTIVE) return;
  $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
  if (PHP_VERSION_ID >= 70300) {
    session_set_cookie_params(['lifetime' => 0, 'path' => '/', 'domain' => '', 'secure' => $https, 'httponly' => true, 'samesite' => 'Lax']);
  } else {
    session_set_cookie_params(0, '/; samesite=Lax', '', $https, true);
  }
  session_start();
}

// ---------- السلة ----------
function cart(): array { start_session(); return $_SESSION['cart'] ?? []; }
function cart_set(array $c): void { start_session(); $_SESSION['cart'] = $c; }
function cart_count(): int { $n = 0; foreach (cart() as $l) $n += (int)($l['qty'] ?? 0); return $n; }
// السلة بتحتفظ بسعر كل سطر وقت الإضافة (سعر عادي أو سعر عرض)
function cart_key(int $pid, float $price): string { return $pid . '|' . number_format($price, 2, '.', ''); }
function cart_add(int $pid, int $qty = 1, ?float $price = null): void {
  if ($price === null) {
    $st = db()->prepare('SELECT price FROM products WHERE id=?'); $st->execute([$pid]);
    $price = (float)($st->fetch()['price'] ?? 0);
  }
  $k = cart_key($pid, (float)$price);
  $c = cart();
  $c[$k] = ['qty' => max(1, (int)($c[$k]['qty'] ?? 0) + $qty), 'price' => (float)$price];
  cart_set($c);
}
// سطر مخصص (زي برفان تركيب): مش مربوط بمنتج في المخزن
function cart_add_custom(string $name, float $price, int $qty, array $meta = []): string {
  $sig = $name . '|' . number_format($price, 2, '.', '') . '|' . json_encode($meta, JSON_UNESCAPED_UNICODE);
  $k = 'c|' . substr(sha1($sig), 0, 12);
  $c = cart();
  $c[$k] = [
    'qty' => max(1, (int)($c[$k]['qty'] ?? 0) + max(1, $qty)),
    'price' => (float)$price,
    'name' => $name,
    'meta' => $meta,
  ];
  cart_set($c);
  return $k;
}
function cart_remove(string $key): void { $c = cart(); unset($c[$key]); cart_set($c); }
function cart_set_qty(string $key, int $qty): void {
  $c = cart();
  if (!isset($c[$key])) return;
  if ($qty <= 0) unset($c[$key]); else $c[$key]['qty'] = $qty;
  cart_set($c);
}
function cart_items(): array {
  $c = cart(); if (!$c) return ['items' => [], 'total' => 0];
  $ids = [];
  foreach ($c as $k => $l) { $ids[] = (int)explode('|', $k)[0]; }
  $ids = array_values(array_unique($ids));
  if (!$ids) return ['items' => [], 'total' => 0];
  $in = implode(',', $ids);
  $rows = db()->query("SELECT id,name_ar,price,offer_price,old_price,image,is_active,is_offer FROM products WHERE id IN ($in)")->fetchAll();
  $byId = []; foreach ($rows as $r) $byId[(int)$r['id']] = $r;
  $items = []; $total = 0;
  foreach ($c as $k => $l) {
    if (strpos($k, 'c|') === 0) {
      $qty = (int)($l['qty'] ?? 1);
      $price = (float)($l['price'] ?? 0);
      $line = $price * $qty; $total += $line;
      $items[] = ['id' => 0, 'name_ar' => (string)($l['name'] ?? ''), 'price' => $price, 'qty' => $qty,
        'line' => $line, 'key' => $k, 'image' => null, 'is_active' => 1, 'is_offer' => 0,
        'offer_price' => null, 'old_price' => null, 'custom' => 1, 'meta' => ($l['meta'] ?? [])];
      continue;
    }
    $pid = (int)explode('|', $k)[0];
    if (!isset($byId[$pid]) || !$byId[$pid]['is_active']) continue;
    $r = $byId[$pid];
    $qty = (int)($l['qty'] ?? 1);
    $price = (float)($l['price'] ?? $r['price']);
    $line = $price * $qty; $total += $line;
    $r['qty'] = $qty; $r['price'] = $price; $r['line'] = $line; $r['key'] = $k;
    $items[] = $r;
  }
  return ['items' => $items, 'total' => $total];
}
function offer_price_of(array $p): ?float {
  $o = isset($p['offer_price']) ? (float)$p['offer_price'] : 0;
  return (!empty($p['is_offer']) && $o > 0) ? $o : null;
}
function csrf(): string { start_session(); if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(16)); return $_SESSION['csrf']; }
function csrf_check(): void { start_session(); if (($_POST['csrf'] ?? '') !== ($_SESSION['csrf'] ?? '-')) { http_response_code(400); exit('طلب غير صالح'); } }
function wa_num(): string { $d = preg_replace('/\D/', '', setting('whatsapp', '201556864001')); return $d !== '' ? $d : '201556864001'; }
function wa_display(): string { $d = wa_num(); return (strpos($d, '20') === 0 && strlen($d) === 12) ? '0' . substr($d, 2) : $d; }
function wa_link(string $text): string { return 'https://wa.me/' . wa_num() . '?text=' . rawurlencode($text); }
function shipping_map(): array {
  $m = [];
  foreach (db()->query('SELECT governorate, fee FROM shipping_fees')->fetchAll() as $r) $m[$r['governorate']] = (float)$r['fee'];
  return $m;
}
function shipping_fee(string $gov): float {
  $m = shipping_map();
  return $m[$gov] ?? 0.0;
}
function cart_all_offers(): bool {
  $c = cart(); if (!$c) return false;
  $ids = implode(',', array_map('intval', array_keys($c)));
  $rows = db()->query("SELECT is_active,is_offer FROM products WHERE id IN ($ids)")->fetchAll();
  if (!$rows) return false;
  foreach ($rows as $r) { if (!$r['is_active'] || !$r['is_offer']) return false; }
  return true;
}
function extra_cat_ids(int $pid): array {
  static $cache = [];
  if (isset($cache[$pid])) return $cache[$pid];
  try { $st = db()->prepare('SELECT category_id FROM product_categories WHERE product_id=?'); $st->execute([$pid]);
    $cache[$pid] = array_map('intval', array_column($st->fetchAll(), 'category_id'));
  } catch (Throwable $e) { $cache[$pid] = []; }
  return $cache[$pid];
}
function in_category_sql(string $alias = 'p'): string {
  return "($alias.category_id=? OR $alias.id IN (SELECT product_id FROM product_categories WHERE category_id=?))";
}
function product_extra_cats(int $pid): array {
  $ids = extra_cat_ids($pid); if (!$ids) return [];
  $in = implode(',', array_map('intval', $ids));
  try { return db()->query("SELECT * FROM categories WHERE id IN ($in) ORDER BY sort, id")->fetchAll(); } catch (Throwable $e) { return []; }
}
function product_image(?string $f): string { return $f && is_file(__DIR__ . '/../uploads/' . $f) ? 'uploads/' . rawurlencode($f) : 'img/placeholder.svg'; }

// ---------- حالات الطلب ومتابعته ----------
if (!defined('ORDER_STATUSES')) {
  define('ORDER_STATUSES', ['new' => 'جديد', 'processing' => 'قيد التنفيذ', 'shipped' => 'تم الشحن', 'delivered' => 'تم التسليم', 'cancelled' => 'ملغي']);
}
function status_label(string $k): string { return ORDER_STATUSES[$k] ?? $k; }
// جملة للعميل توضح معنى الحالة من غير ما تبان كأنها دفعة
function status_note(string $k): string {
  $m = [
    'new' => 'طلبك وصل وبنراجعه. مش محتاج تعمل أي حاجة دلوقتي.',
    'processing' => 'طلبك اتأكد وجاري التجهيز.',
    'shipped' => 'طلبك اتشحن وفي الطريق إليك.',
    'delivered' => 'طلبك تم تسليمه. شكرًا ليك.',
    'cancelled' => 'الطلب ملغي.',
  ];
  return $m[$k] ?? '';
}
if (!defined('RETURN_STATUSES')) {
  define('RETURN_STATUSES', ['review' => 'قيد المراجعة', 'accepted' => 'مقبول', 'received' => 'استلمت القطعة', 'sent' => 'تم إرسال البديل', 'rejected' => 'مرفوض', 'cancelled' => 'ملغي']);
}
function ret_status_label(string $k): string { return RETURN_STATUSES[$k] ?? $k; }
function ret_status_note(string $k): string {
  $m = [
    'review' => 'طلب الاستبدال وصل وبنراجعه.',
    'accepted' => 'وافقنا على طلب الاستبدال، وهنستلم القطعة قريب.',
    'received' => 'استلمنا القطعة وبنفحصها.',
    'sent' => 'البديل اتبعتلك.',
    'rejected' => 'طلب الاستبدال مرفوض. شوف السبب تحت.',
    'cancelled' => 'الطلب اتلغى بناءً على طلبك.',
  ];
  return $m[$k] ?? '';
}
// فرق السعر + الشحن لطلب الاستبدال
function exchange_breakdown(float $origPrice, float $repPrice, float $ship, bool $ourFault): array {
  $diff = round($repPrice - $origPrice, 2);
  $ship = $ourFault ? 0.0 : round($ship, 2);
  return ['diff' => $diff, 'ship' => $ship, 'total' => round($diff + $ship, 2)];
}
// مقارنة أرقام الموبايل: آخر 10 أرقام (01012345678 و +201012345678 و 00201012345678 كلهم نفس الرقم)
function norm_phone(string $p): string {
  $d = preg_replace('/\D/', '', $p);
  return strlen($d) > 10 ? substr($d, -10) : $d;
}
function base_url(): string {
  $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || ((int)($_SERVER['SERVER_PORT'] ?? 0) === 443);
  $dir = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/'));
  if (basename($dir) === 'admin') $dir = dirname($dir);
  $dir = rtrim($dir, '/');
  return ($https ? 'https' : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost') . $dir . '/';
}
function track_link(array $order): string {
  return base_url() . 'track.php?code=' . rawurlencode($order['code']) . '&phone=' . rawurlencode($order['phone']);
}
// توكِن لينك حالة الطلب: بيتولّد مرة واحدة لكل طلب ويثبت — مش بيتغير لوحده
function order_stoken(array $o): string {
  $t = (string)($o['stoken'] ?? '');
  if (preg_match('/^[a-f0-9]{24,40}$/i', $t)) return $t;
  $t = bin2hex(random_bytes(16));
  try { db()->prepare('UPDATE orders SET stoken=? WHERE id=?')->execute([$t, (int)$o['id']]); } catch (Throwable $e) {}
  return $t;
}
function order_status_link(array $o): string {
  return base_url() . 'order-status.php?t=' . order_stoken($o);
}
function order_events(int $oid, bool $visibleOnly = false): array {
  $sql = 'SELECT * FROM order_events WHERE order_id=?' . ($visibleOnly ? ' AND hidden=0' : '') . ' ORDER BY id';
  $st = db()->prepare($sql); $st->execute([$oid]);
  return $st->fetchAll();
}
// ترتيب الحالات: العميل مايشوفش الطلب بيرجع لورا
function status_rank(string $k): int { $r = ['new' => 0, 'processing' => 1, 'shipped' => 2, 'delivered' => 3]; return $r[$k] ?? -1; }
function order_log(int $oid, string $status, string $reason = ''): void {
  $ev = order_events($oid, true);
  if ($ev && end($ev)['status'] === $status) return;
  db()->prepare('INSERT INTO order_events (order_id,status,reason) VALUES (?,?,?)')->execute([$oid, $status, ($reason !== '' ? $reason : null)]);
}
// إخفاء أحداث صفحة العميل اللي بعد الحالة الجديدة (لو رجعنا لورا) من غير ما نمسح سجل الأدمن
function order_events_reconcile(int $oid, string $status): bool {
  $rank = status_rank($status);
  if ($rank < 0) return false;
  $higher = [];
  foreach (['new', 'processing', 'shipped', 'delivered'] as $k) { if (status_rank($k) > $rank) $higher[] = $k; }
  if ($higher) {
    $in = implode(',', array_fill(0, count($higher), '?'));
    db()->prepare('UPDATE order_events SET hidden=1 WHERE order_id=? AND hidden=0 AND status IN (' . $in . ')')
      ->execute(array_merge([$oid], $higher));
  }
  $ex = db()->prepare('SELECT id FROM order_events WHERE order_id=? AND status=? ORDER BY id DESC LIMIT 1');
  $ex->execute([$oid, $status]);
  $eid = $ex->fetchColumn();
  if ($eid) {
    // نسخة واحدة بس من كل حالة: نخفي أي نسخة أقدم منها
    db()->prepare('UPDATE order_events SET hidden=1 WHERE order_id=? AND status=? AND id<>?')->execute([$oid, $status, $eid]);
    db()->prepare('UPDATE order_events SET hidden=0 WHERE id=?')->execute([$eid]);
    return true;
  }
  return false;
}
// أسباب الإلغاء الجاهزة — الأدمن بيختار واحد منهم ويقدر يكتب ملاحظة زيادة
if (!defined('CANCEL_REASONS')) {
  define('CANCEL_REASONS', ['خلص من المخزن', 'العميل مردش', 'العنوان غلط', 'السعر', 'طلب مكرر', 'سبب آخر']);
}
function cancel_reason_text(array $o): string {
  $r = trim((string)($o['cancel_reason'] ?? ''));
  $n = trim((string)($o['cancel_note'] ?? ''));
  if ($r === '' && $n === '') return '';
  if ($r === '') return $n;
  return $n !== '' ? $r . ' — ' . $n : $r;
}
function order_set_status(int $oid, string $status, string $reason = '', string $note = ''): void {
  if (!isset(ORDER_STATUSES[$status])) return;
  $st = db()->prepare('SELECT * FROM orders WHERE id=?'); $st->execute([$oid]); $o = $st->fetch();
  if (!$o) return;
  $cl = function (string $v, int $max): string {
    $v = trim(preg_replace('/\s+/u', ' ', $v));
    if (function_exists('mb_strlen') && mb_strlen($v) > $max) $v = mb_substr($v, 0, $max);
    return $v;
  };
  $reason = $cl((string)$reason, 100);
  $note   = $cl((string)$note, 200);
  $sets = ['status=?']; $args = [$status];
  if ($status === 'shipped' && empty($o['shipped_at'])) $sets[] = 'shipped_at=NOW()';
  if ($status === 'delivered') {
    if (empty($o['shipped_at'])) $sets[] = 'shipped_at=NOW()';
    if (empty($o['delivered_at'])) $sets[] = 'delivered_at=NOW()';
  }
  // سبب الإلغاء بيتسجل مع الطلب — لو مفيش سبب مكتوب بنكتب ده صريح بدل ما نسيبها فاضية
  if ($status === 'cancelled') {
    if ($reason === '') $reason = $note !== '' ? 'سبب آخر' : 'مفيش سبب مكتوب';
    $sets[] = 'cancel_reason=?'; $args[] = $reason;
    $sets[] = 'cancel_note=?';   $args[] = ($note !== '' ? $note : null);
  } else {
    $sets[] = 'cancel_reason=NULL';
    $sets[] = 'cancel_note=NULL';
  }
  $args[] = $oid;
  db()->prepare('UPDATE orders SET ' . implode(',', $sets) . ' WHERE id=?')->execute($args);
  $evText = ($reason !== '' && $status === 'cancelled') ? ($note !== '' ? $reason . ' — ' . $note : $reason) : '';
  if (!order_events_reconcile($oid, $status)) {
    order_log($oid, $status, $evText);
  } elseif ($evText !== '') {
    $ev = db()->prepare('SELECT id FROM order_events WHERE order_id=? AND status=? ORDER BY id DESC LIMIT 1');
    $ev->execute([$oid, $status]);
    $eid = (int)($ev->fetch()['id'] ?? 0);
    if ($eid) db()->prepare('UPDATE order_events SET reason=? WHERE id=?')->execute([$evText, $eid]);
  }
  // ملاحظة المتجر: بتتحفظ مع الحدث وبتظهر للعميل في صفحة حالة الطلب
  if ($note !== '') {
    try {
      $evn = db()->prepare('SELECT id FROM order_events WHERE order_id=? AND status=? ORDER BY id DESC LIMIT 1');
      $evn->execute([$oid, $status]);
      $nid = (int)($evn->fetch()['id'] ?? 0);
      if ($nid) db()->prepare('UPDATE order_events SET note=? WHERE id=?')->execute([$note, $nid]);
    } catch (Throwable $e) {}
  }
}
// سطر مستني تسعير (خلطة كتبها العميل بنفسه): بعد ما الأدمن يحدد السعر بنعيد حساب إجمالي الطلب
function order_has_pending(int $oid): bool {
  $st = db()->prepare('SELECT COUNT(*) c FROM order_items WHERE order_id=? AND price_pending=1');
  $st->execute([$oid]);
  return (int)($st->fetch()['c'] ?? 0) > 0;
}
function order_recalc(int $oid): void {
  $st = db()->prepare('SELECT * FROM orders WHERE id=?'); $st->execute([$oid]); $o = $st->fetch();
  if (!$o) return;
  $sm = db()->prepare('SELECT COALESCE(SUM(price*qty),0) s FROM order_items WHERE order_id=?');
  $sm->execute([$oid]);
  $products = (float)($sm->fetch()['s'] ?? 0);
  $ship = (float)$o['shipping'];
  $total = round($products + $ship, 2);
  $pending = order_has_pending($oid) ? 1 : 0;
  $dep = (float)($o['deposit'] ?? 0); $due = (float)($o['due'] ?? 0);
  if ((int)($o['price_pending'] ?? 0) === 1) {
    // طلب كان مستني تسعير: مفيش مبلغ اتحصّل وقت الطلب، فالدفع كله بعد التسعير
    $dep = 0.0; $due = $total;
  } elseif ($o['pay_method'] === 'cod') {
    list($dep, $due) = cod_upfront($total, $ship);
  }
  db()->prepare('UPDATE orders SET total=?, deposit=?, due=?, price_pending=?, priced_at=IF(?=0 AND priced_at IS NULL, NOW(), priced_at) WHERE id=?')
    ->execute([$total, $dep, $due, $pending, $pending, $oid]);
}
function fmt_dt(?string $d): string {
  if (!$d) return '';
  $t = strtotime($d); if (!$t) return '';
  return date('d/m/Y - g:i A', $t);
}

// رقم واتساب بالصيغة الدولية 20xxxxxxxxxx
function wa_intl(string $p): string {
  $d = preg_replace('/\D/', '', $p);
  if (strpos($d, '0020') === 0) $d = substr($d, 2);
  if (strpos($d, '20') === 0) return $d;
  if ($d !== '' && $d[0] === '0') return '20' . substr($d, 1);
  return '20' . $d;
}
// رسالة إشعار العميل بحالة الطلب
function order_notify_msg(array $order): string {
  return "طلبك رقم " . $order['code'] . "\nالحالة الجديدة: " . status_label($order['status'])
    . (status_note($order['status']) !== '' ? "\n" . status_note($order['status']) : '')
    . "\nتابع طلبك من هنا:\n" . track_link($order);
}
