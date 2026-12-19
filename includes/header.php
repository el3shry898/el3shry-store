<?php
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/functions.php';
start_session();
$cats = db()->query('SELECT * FROM categories WHERE is_active=1 ORDER BY sort, id')->fetchAll();
$pageTitle = $pageTitle ?? setting('store_name', 'El3shry Store');
?>
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= esc($pageTitle) ?> | <?= esc(setting('store_name', 'El3shry Store')) ?></title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Cairo:wght@400;600;700;800&display=swap" rel="stylesheet">
<link rel="icon" type="image/png" href="img/icon.png">
<link rel="apple-touch-icon" href="img/icon.png">
<link rel="stylesheet" href="css/style.css?v=20261219zz">
</head>
<body>
<header class="site-header">
  <div class="wrap bar">
    <button class="menu-btn" type="button" aria-label="القائمة" aria-expanded="true" onclick="var n=document.querySelector('.nav'); if(n){n.classList.toggle('collapsed'); this.setAttribute('aria-expanded', n.classList.contains('collapsed')?'false':'true');}">&#9776;</button>
    <a class="brand" href="index.php"><img class="logo" src="img/mark-gold.png?v=2" alt="El3shry Store"><span><?= esc(setting('store_name', 'El3shry Store')) ?></span></a>
    <?php $self = basename($_SERVER['SCRIPT_NAME'] ?? ''); $curSlug = $_GET['slug'] ?? ''; ?>
    <nav class="nav">
      <a class="<?= $self === 'index.php' ? 'active' : '' ?>" href="index.php">الرئيسية</a>
      <a class="offer-link <?= $self === 'offers.php' ? 'active' : '' ?>" href="offers.php">العروض</a>
      <?php foreach ($cats as $c): ?><a class="<?= ($self === 'category.php' && $curSlug === $c['slug']) ? 'active' : '' ?>" href="category.php?slug=<?= esc($c['slug']) ?>"><?= esc($c['name_ar']) ?></a><?php endforeach; ?>
      <a class="track-link <?= $self === 'track.php' ? 'active' : '' ?>" href="track.php">تتبع الطلب</a>
    </nav>
    <a class="track-btn" href="track.php" aria-label="تتبع الطلب" title="تتبع الطلب"><svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="6.5"/><path d="M16 16l4.5 4.5"/></svg><span class="track-lbl">تتبع الطلب</span></a>
    <a class="cart-btn" href="cart.php">السلة <span class="count"><?= cart_count() ?></span></a>
  </div>
</header>
<main class="wrap">
