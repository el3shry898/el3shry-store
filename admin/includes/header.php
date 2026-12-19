<?php
require_once __DIR__ . '/auth.php';
$a = require_admin();
$active = $active ?? '';
$title = $title ?? 'لوحة التحكم';
$newOrders = (int)db()->query("SELECT COUNT(*) c FROM orders WHERE status='new'")->fetch()['c'];
$newRets = (int)db()->query("SELECT COUNT(*) c FROM return_requests WHERE status='new'")->fetch()['c'];
?>
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= esc($title) ?> | <?= esc(setting('store_name', 'El3shry Store')) ?></title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Cairo:wght@400;600;700;800&display=swap" rel="stylesheet">
<link rel="icon" type="image/png" href="../img/icon.png">
<link rel="apple-touch-icon" href="../img/icon.png">
<link rel="stylesheet" href="../css/style.css?v=20261219zz">
<script src="../js/app.js" defer></script>
</head>
<body>
<div class="admin-shell">
  <aside class="admin-side">
    <div class="brand"><img class="logo" src="../img/mark-gold.png?v=2" alt="El3shry Store"><span><?= esc(setting('store_name', 'El3shry Store')) ?></span></div>
    <a class="<?= $active === 'dash' ? 'active' : '' ?>" href="index.php">نظرة عامة</a>
    <a class="<?= $active === 'orders' ? 'active' : '' ?>" href="orders.php">الطلبات<?= $newOrders ? ' (' . $newOrders . ')' : '' ?></a>
    <a class="<?= $active === 'returns' ? 'active' : '' ?>" href="returns.php">طلبات الاستبدال<?= $newRets ? ' (' . $newRets . ')' : '' ?></a>
    <a class="<?= $active === 'products' ? 'active' : '' ?>" href="products.php">المنتجات</a>
    <a class="<?= $active === 'cats' ? 'active' : '' ?>" href="categories.php">الأقسام</a>
    <a class="<?= $active === 'shipping' ? 'active' : '' ?>" href="shipping.php">الشحن</a>
    <a class="<?= $active === 'settings' ? 'active' : '' ?>" href="settings.php">الإعدادات</a>
    <a class="<?= $active === 'backup' ? 'active' : '' ?>" href="backup.php">نسخة احتياطية</a>
    <a href="../index.php" target="_blank" rel="noopener">فتح المتجر</a>
    <a href="logout.php">تسجيل الخروج</a>
  </aside>
  <main class="admin-main">
    <h1 class="page-title"><?= esc($title) ?></h1>
