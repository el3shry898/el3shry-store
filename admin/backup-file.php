<?php
require __DIR__ . '/includes/auth.php';
require_admin();
require_export_allowed();
require_once __DIR__ . '/../includes/backup.php';
$f = basename((string)($_GET['f'] ?? ''));
$path = backup_dir() . '/' . $f;
if ($f === '' || !preg_match('/^backup-[0-9-]+\.json$/', $f) || !is_file($path)) { http_response_code(404); exit('مش موجود'); }
header('Content-Type: application/json; charset=utf-8');
header('Content-Length: ' . filesize($path));
header('Content-Disposition: attachment; filename="' . $f . '"');
readfile($path);
