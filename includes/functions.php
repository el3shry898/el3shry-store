<?php
function esc($s): string { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
function money($v): string { return number_format((float)$v, 2) . ' ج.م'; }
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
function gov_name(string $key): string { foreach (GOVS as $g) if ($g[0] === $key) return $g[1]; return $key; }

function start_session(): void { if (session_status() !== PHP_SESSION_ACTIVE) { session_start(); } }

// ---------- السلة ----------
function cart(): array { start_session(); return $_SESSION['cart'] ?? []; }
function cart_set(array $c): void { start_session(); $_SESSION['cart'] = $c; }
function cart_count(): int { $n = 0; foreach (cart() as $q) $n += (int)$q; return $n; }
function cart_add(int $pid, int $qty = 1): void {
  $c = cart(); $c[$pid] = max(1, (int)($c[$pid] ?? 0) + $qty); cart_set($c);
}
function cart_remove(int $pid): void { $c = cart(); unset($c[$pid]); cart_set($c); }
function cart_items(): array {
  $c = cart(); if (!$c) return ['items' => [], 'total' => 0];
  $ids = array_map('intval', array_keys($c));
  $in = implode(',', $ids);
  $rows = db()->query("SELECT id,name_ar,price,image,is_active FROM products WHERE id IN ($in)")->fetchAll();
  $items = []; $total = 0;
  foreach ($rows as $r) {
    if (!$r['is_active']) continue;
    $qty = (int)$c[$r['id']];
    $line = (float)$r['price'] * $qty; $total += $line;
    $r['qty'] = $qty; $r['line'] = $line; $items[] = $r;
  }
  return ['items' => $items, 'total' => $total];
}
function csrf(): string { start_session(); if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(16)); return $_SESSION['csrf']; }
function csrf_check(): void { start_session(); if (($_POST['csrf'] ?? '') !== ($_SESSION['csrf'] ?? '-')) { http_response_code(400); exit('طلب غير صالح'); } }
function wa_link(string $text): string { return 'https://wa.me/' . preg_replace('/\D/', '', setting('whatsapp', '201016324674')) . '?text=' . rawurlencode($text); }
function product_image(?string $f): string { return $f && is_file(__DIR__ . '/../uploads/' . $f) ? 'uploads/' . rawurlencode($f) : 'img/placeholder.svg'; }
