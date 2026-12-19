<?php
// تبديل اللغة: /lang.php?set=en|ar ثم رجوع لنفس الصفحة
$set = (string)($_GET['set'] ?? '');
if ($set === 'en' || $set === 'ar') {
  setcookie('lang', $set, [
    'expires' => time() + 60 * 60 * 24 * 365,
    'path' => '/',
    'secure' => !empty($_SERVER['HTTPS']),
    'httponly' => false,
    'samesite' => 'Lax',
  ]);
  $_COOKIE['lang'] = $set;
}
$back = (string)($_GET['back'] ?? '');
if ($back === '' || strpos($back, 'http') === 0 || strpos($back, '//') === 0) {
  $ref = (string)($_SERVER['HTTP_REFERER'] ?? '');
  $path = parse_url($ref, PHP_URL_PATH) ?: 'index.php';
  $query = parse_url($ref, PHP_URL_QUERY);
  $back = basename($path) . ($query ? '?' . $query : '');
}
header('Location: ' . $back);
exit;
