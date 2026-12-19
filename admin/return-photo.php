<?php
// صورة طلب استبدال — متاحة للأدمن بس
$active = ''; 
require __DIR__ . '/includes/auth.php';
require_admin();
$id = (int)($_GET['req'] ?? 0);
$n = (int)($_GET['n'] ?? 0);
$isReceipt = isset($_GET['receipt']);
$isPrev = isset($_GET['prev']);
$st = db()->prepare('SELECT images, receipt, receipt_prev FROM return_requests WHERE id=?'); $st->execute([$id]);
$row = $st->fetch();
if (!$row) { http_response_code(404); exit('مش موجود'); }
if ($isReceipt || $isPrev) {
  $name = basename((string)(($isPrev ? ($row['receipt_prev'] ?? '') : ($row['receipt'] ?? ''))));
  if ($name === '') { http_response_code(404); exit('مش موجود'); }
} else {
  $imgs = json_decode(($row['images'] ?? '[]') ?: '[]', true) ?: [];
  if (!isset($imgs[$n])) { http_response_code(404); exit('مش موجود'); }
  $name = basename((string)$imgs[$n]);
}
$file = __DIR__ . '/../uploads/returns/' . $name;
if (!is_file($file)) { http_response_code(404); exit('مش موجود'); }
$ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
$types = ['jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp'];
header('Content-Type: ' . ($types[$ext] ?? 'application/octet-stream'));
header('Content-Length: ' . filesize($file));
header('Cache-Control: private, max-age=600');
readfile($file);
