<?php
// نسخة احتياطية تلقائية — محمي بمفتاح من الإعدادات
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/backup.php';
$key = (string)($_GET['key'] ?? '');
$want = (string)setting('backup_key', '');
if ($want === '' || !hash_equals($want, $key)) { http_response_code(403); exit('forbidden'); }
$r = backup_run();
header('Content-Type: application/json; charset=utf-8');
echo json_encode(['file' => $r['file'], 'ok' => $r['ok'], 'counts' => $r['counts']], JSON_UNESCAPED_UNICODE);
