<?php
// إيصال تحويل فودافون كاش — للأدمن بس
require __DIR__ . '/includes/auth.php';
require_admin();
$id = (int)($_GET['id'] ?? 0);
$st = db()->prepare('SELECT receipt_img FROM orders WHERE id=?'); $st->execute([$id]);
$row = $st->fetch();
if (!$row || empty($row['receipt_img'])) { http_response_code(404); exit('مش موجود'); }
$name = basename((string)$row['receipt_img']);
$file = __DIR__ . '/../uploads/receipts/' . $name;
if (!is_file($file)) { http_response_code(404); exit('مش موجود'); }
$ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
$types = ['jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp'];
header('Content-Type: ' . ($types[$ext] ?? 'application/octet-stream'));
header('Content-Length: ' . filesize($file));
header('Cache-Control: private, max-age=600');
readfile($file);
