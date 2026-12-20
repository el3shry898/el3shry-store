<?php
require_once __DIR__ . '/includes/db.php';
$out = [];
foreach ([
  "ALTER TABLE order_items ADD COLUMN price_pending TINYINT(1) NOT NULL DEFAULT 0",
  "ALTER TABLE orders ADD COLUMN price_pending TINYINT(1) NOT NULL DEFAULT 0",
  "ALTER TABLE orders ADD COLUMN priced_at DATETIME NULL",
] as $q) {
  try { db()->exec($q); $out[] = 'OK: ' . $q; } catch (Throwable $e) { $out[] = 'SKIP: ' . $q . ' -> ' . $e->getMessage(); }
}
header('Content-Type: text/plain; charset=utf-8');
echo implode("\n", $out), "\n";
foreach (['order_items','orders'] as $t) {
  $cols = db()->query("SHOW COLUMNS FROM $t LIKE 'price%'")->fetchAll();
  echo $t, ': ', json_encode(array_column($cols, 'Field'), JSON_UNESCAPED_UNICODE), "\n";
}
