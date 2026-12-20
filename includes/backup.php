<?php
// نسخة احتياطية JSON لكل بيانات المتجر
function backup_dir(): string {
  $d = dirname(__DIR__) . '/backups';
  if (!is_dir($d)) @mkdir($d, 0755, true);
  if (!is_file($d . '/.htaccess')) @file_put_contents($d . '/.htaccess', "Require all denied\nDeny from all\n");
  return $d;
}
function backup_tables(): array {
  return ['orders', 'order_items', 'order_events', 'products', 'product_images', 'product_categories', 'product_drafts', 'product_reviews', 'sales', 'categories', 'settings', 'shipping_fees', 'return_requests', 'return_events', 'admins', 'acc_prices', 'perfume_mixes', 'shop_cash', 'shop_expenses', 'shop_recharges'];
}
function backup_run(): array {
  $dir = backup_dir();
  $data = ['created_at' => date('Y-m-d H:i:s'), 'site' => setting('store_name', 'El3shry Store'), 'tables' => []];
  foreach (backup_tables() as $t) {
    try {
      $rows = db()->query("SELECT * FROM $t")->fetchAll();
      $data['tables'][$t] = ['count' => count($rows), 'rows' => $rows];
    } catch (Throwable $e) {
      $data['tables'][$t] = ['count' => 0, 'rows' => [], 'error' => 'skipped'];
    }
  }
  $name = 'backup-' . date('Ymd-His') . '.json';
  $ok = @file_put_contents($dir . '/' . $name, json_encode($data, JSON_UNESCAPED_UNICODE));
  // احتفظ بآخر 14 نسخة بس
  $files = glob($dir . '/backup-*.json') ?: [];
  sort($files);
  while (count($files) > 14) { $old = array_shift($files); @unlink($old); }
  return ['file' => $name, 'ok' => $ok !== false, 'counts' => array_map(function ($t) { return $t['count']; }, $data['tables'])];
}
function backup_list(): array {
  $out = [];
  foreach (glob(backup_dir() . '/backup-*.json') ?: [] as $f) {
    $out[] = ['name' => basename($f), 'size' => filesize($f), 'time' => date('Y-m-d H:i:s', filemtime($f))];
  }
  usort($out, function ($a, $b) { return strcmp($b['name'], $a['name']); });
  return $out;
}
