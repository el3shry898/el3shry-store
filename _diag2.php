<?php
require_once __DIR__ . '/includes/db.php';
header('Content-Type: text/plain; charset=utf-8');
echo "now: " . date('Y-m-d H:i:s') . "\n";
echo "orders total: " . db()->query('SELECT COUNT(*) c FROM orders')->fetch()['c'] . "\n\n";
echo "== orders in the last 6 hours ==\n";
$st = db()->prepare("SELECT id, code, name, phone, governorate, pay_method, status, total, shipping, price_pending, created_at FROM orders WHERE created_at >= NOW() - INTERVAL 6 HOUR ORDER BY id DESC");
$st->execute();
$rows = $st->fetchAll();
if (!$rows) echo "(none)\n";
foreach ($rows as $o) {
  echo "id={$o['id']} code={$o['code']} name={$o['name']} phone={$o['phone']} gov={$o['governorate']} pay={$o['pay_method']} status={$o['status']} total={$o['total']} ship={$o['shipping']} pending={$o['price_pending']} at={$o['created_at']}\n";
  $it = db()->prepare('SELECT name, price, qty, price_pending FROM order_items WHERE order_id=?');
  $it->execute([$o['id']]);
  foreach ($it->fetchAll() as $r) echo "    item: {$r['name']} x{$r['qty']} @{$r['price']} pending={$r['price_pending']}\n";
}
echo "\n== last 5 rows regardless of time ==\n";
foreach (db()->query('SELECT id, code, status, total, created_at FROM orders ORDER BY id DESC LIMIT 5')->fetchAll() as $o) {
  echo "id={$o['id']} code={$o['code']} status={$o['status']} total={$o['total']} at={$o['created_at']}\n";
}
echo "\n== settings sample ==\n";
foreach (db()->query("SELECT k, v FROM settings WHERE k IN ('whatsapp','vodafone','free_ship_threshold')")->fetchAll() as $r) echo "{$r['k']}={$r['v']}\n";
echo "\n== error log ==\n";
foreach (['../error_log', 'error_log'] as $f) { if (is_file($f)) { echo "-- $f\n" . implode('', array_slice(file($f), -25)) . "\n"; } }
