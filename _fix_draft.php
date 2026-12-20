<?php
require_once __DIR__ . '/includes/db.php';
header('Content-Type: text/plain; charset=utf-8');
$id = 2;
$st = db()->prepare('SELECT id, title, product_id, status FROM product_drafts WHERE id=?');
$st->execute([$id]);
$d = $st->fetch();
if (!$d) { echo "draft $id not found\n"; exit; }
echo "draft: id={$d['id']} title={$d['title']} product_id={$d['product_id']} status={$d['status']}\n";
$p = db()->prepare('SELECT id, name_ar, sku FROM products WHERE id=?');
$p->execute([$d['product_id']]);
$pr = $p->fetch();
if (!$pr) { echo "product missing\n"; exit; }
echo "product: id={$pr['id']} name={$pr['name_ar']} sku={$pr['sku']}\n";
if (trim((string)$pr['sku']) !== '5048') { echo "REFUSED: product sku is not 5048\n"; exit; }
db()->prepare('UPDATE product_drafts SET title=? WHERE id=?')->execute([$pr['name_ar'], $id]);
$chk = db()->prepare('SELECT title FROM product_drafts WHERE id=?'); $chk->execute([$id]);
echo "new title: " . $chk->fetch()['title'] . "\n";
