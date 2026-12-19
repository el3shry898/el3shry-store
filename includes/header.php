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
<?php
$__site = setting('store_name', 'El3shry Store');
$__ogTitle = isset($ogTitle) && $ogTitle !== '' ? $ogTitle : ($pageTitle . ' | ' . $__site);
$__ogDesc = isset($ogDesc) && $ogDesc !== '' ? $ogDesc : 'ساعات، إكسسوارات، ذهب، محافظ ورفايف — الدفع كاش عند الاستلام أو فودافون كاش، وشحن لكل محافظات مصر.';
$__ogImg = isset($ogImage) && $ogImage !== '' ? $ogImage : (base_url() . 'img/mark-gold.png');
$__ogUrl = base_url() . ltrim((string)($_SERVER['REQUEST_URI'] ?? 'index.php'), '/');
?>
<title><?= esc($pageTitle) ?> | <?= esc($__site) ?></title>
<meta name="description" content="<?= esc($__ogDesc) ?>">
<meta property="og:type" content="website">
<meta property="og:site_name" content="<?= esc($__site) ?>">
<meta property="og:locale" content="ar_EG">
<meta property="og:title" content="<?= esc($__ogTitle) ?>">
<meta property="og:description" content="<?= esc($__ogDesc) ?>">
<meta property="og:image" content="<?= esc($__ogImg) ?>">
<meta property="og:image:alt" content="<?= esc($__ogTitle) ?>">
<meta property="og:url" content="<?= esc($__ogUrl) ?>">
<meta name="twitter:card" content="summary_large_image">
<meta name="twitter:title" content="<?= esc($__ogTitle) ?>">
<meta name="twitter:description" content="<?= esc($__ogDesc) ?>">
<meta name="twitter:image" content="<?= esc($__ogImg) ?>">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Cairo:wght@400;600;700;800&display=swap" rel="stylesheet">
<link rel="icon" type="image/png" href="img/icon.png">
<link rel="apple-touch-icon" href="img/icon.png">
<link rel="stylesheet" href="css/style.css?v=20261219z4">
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
      <a class="ex-link <?= in_array($self, ['exchange.php', 'exchange-track.php'], true) ? 'active' : '' ?>" href="exchange.php">استبدال</a>
    </nav>
    <a class="track-btn" href="track.php" aria-label="تتبع الطلب" title="تتبع الطلب"><svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="6.5"/><path d="M16 16l4.5 4.5"/></svg><span class="track-lbl">تتبع الطلب</span></a>
    <a class="cart-btn" href="cart.php">السلة <span class="count"><?= cart_count() ?></span></a>
  </div>
</header>
<main class="wrap">
