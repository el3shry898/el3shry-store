<?php
// صورة مسودة — للأدمن بس
require __DIR__ . '/includes/auth.php';
require_admin();
$id = (int)($_GET['id'] ?? 0);
$i = (int)($_GET['i'] ?? 0);
$st = db()->prepare('SELECT images FROM product_drafts WHERE id=?');
$st->execute([$id]);
$row = $st->fetch();
if (!$row) { http_response_code(404); exit('مش موجود'); }
$imgs = json_decode((string)$row['images'], true) ?: [];
$name = basename((string)($imgs[$i] ?? ''));
if ($name === '') { http_response_code(404); exit('مش موجود'); }
$file = __DIR__ . '/../uploads/drafts/' . $name;
if (!is_file($file)) { http_response_code(404); exit('مش موجود'); }
$ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
$types = ['jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp'];
header('Content-Type: ' . ($types[$ext] ?? 'application/octet-stream'));
header('Content-Length: ' . filesize($file));
header('Cache-Control: private, max-age=600');
readfile($file);
