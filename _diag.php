<?php
require_once __DIR__ . '/includes/db.php';
header('Content-Type: text/plain; charset=utf-8');
echo "== columns ==\n";
foreach (['orders','order_items'] as $t) {
  $c = db()->query("SHOW COLUMNS FROM $t")->fetchAll();
  echo $t . ': ' . implode(', ', array_column($c, 'Field')) . "\n";
}
echo "\n== orders count ==\n";
echo db()->query('SELECT COUNT(*) c FROM orders')->fetch()['c'] . "\n";
echo "\n== last 8 orders ==\n";
foreach (db()->query('SELECT id, code, name, phone, status, total, shipping, price_pending, priced_at, created_at FROM orders ORDER BY id DESC LIMIT 8')->fetchAll() as $o) {
  echo "id={$o['id']} code={$o['code']} name={$o['name']} status={$o['status']} total={$o['total']} ship={$o['shipping']} pending={$o['price_pending']} priced_at={$o['priced_at']} at={$o['created_at']}\n";
  $it = db()->prepare('SELECT id, product_id, name, price, qty, price_pending, note FROM order_items WHERE order_id=?');
  $it->execute([$o['id']]);
  foreach ($it->fetchAll() as $r) {
    echo "   item id={$r['id']} pid={$r['product_id']} name={$r['name']} price={$r['price']} qty={$r['qty']} pending={$r['price_pending']} note={$r['note']}\n";
  }
}
echo "\n== php error log tail ==\n";
foreach (['../error_log', 'error_log', '/home/vol9_1/infinityfree.com/if0_43735596/htdocs/error_log'] as $f) {
  if (is_file($f)) { echo "-- $f\n"; echo implode('', array_slice(file($f), -20)); }
}
