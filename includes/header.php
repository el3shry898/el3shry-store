<?php
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/lang.php';
start_session();
// إيقاف المتجر مؤقتًا: لو مفعّل، الزوار بيشوفوا صفحة تحديث (الأدمن بيكمل عادي)
require_once __DIR__ . '/pause-gate.php';
$navCats = db()->query('SELECT * FROM categories WHERE is_active=1 ORDER BY sort, id')->fetchAll();
$pageTitle = $pageTitle ?? setting('store_name', 'El3shry Store');
?>
<!DOCTYPE html>
<html lang="<?= current_lang() ?>" dir="<?= lang_dir() ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<?php
$__site = setting('store_name', 'El3shry Store');
$__ogTitle = isset($ogTitle) && $ogTitle !== '' ? $ogTitle : ($pageTitle . ' | ' . $__site);
$__ogDesc = isset($ogDesc) && $ogDesc !== '' ? $ogDesc : L('ساعات، إكسسوارات، ذهب، محافظ ورفايف — الدفع كاش عند الاستلام أو فودافون كاش، وشحن لكل محافظات مصر.', 'Watches, accessories, gold, wallets and bags — cash on delivery or Vodafone Cash, shipping across Egypt.');
$__ogImg = isset($ogImage) && $ogImage !== '' ? $ogImage : (base_url() . 'img/mark-gold.png');
$__ogUrl = base_url() . ltrim((string)($_SERVER['REQUEST_URI'] ?? 'index.php'), '/');
?>
<title><?= esc($pageTitle) ?> | <?= esc($__site) ?></title>
<meta name="description" content="<?= esc($__ogDesc) ?>">
<meta property="og:type" content="website">
<meta property="og:site_name" content="<?= esc($__site) ?>">
<meta property="og:locale" content="<?= is_en() ? 'en_US' : 'ar_EG' ?>">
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
<link rel="stylesheet" href="css/style3.css?v=20261220c">
<link rel="stylesheet" href="css/search.css?v=20261220a">
</head>
<body class="lang-<?= current_lang() ?>">
<header class="site-header">
  <div class="wrap bar">
    <button class="menu-btn" type="button" aria-label="<?= esc(t('menu')) ?>" aria-expanded="true" onclick="var n=document.querySelector('.nav'); if(n){n.classList.toggle('collapsed'); this.setAttribute('aria-expanded', n.classList.contains('collapsed')?'false':'true');}">&#9776;</button>
    <a class="brand" href="index.php"><img class="logo" src="img/mark-gold.png?v=2" alt="El3shry Store"><span><?= esc(setting('store_name', 'El3shry Store')) ?></span></a>
    <?php $self = basename($_SERVER['SCRIPT_NAME'] ?? ''); $curSlug = $_GET['slug'] ?? ''; ?>
    <nav class="nav">
      <a class="<?= $self === 'index.php' ? 'active' : '' ?>" href="index.php"><?= esc(t('nav_home')) ?></a>
      <a class="offer-link <?= $self === 'offers.php' ? 'active' : '' ?>" href="offers.php"><?= esc(t('nav_offers')) ?></a>
      <?php foreach ($navCats as $c): ?>
        <?php if ($c['slug'] === 'perfume-mix') continue; ?>
        <?php if ($c['slug'] === 'perfumes'): ?>
          <a class="<?= $self === 'perfumes.php' ? 'active' : '' ?>" href="perfumes.php"><?= esc(cname($c)) ?></a>
        <?php else: ?>
          <a class="<?= ($self === 'category.php' && $curSlug === $c['slug']) ? 'active' : '' ?>" href="category.php?slug=<?= esc($c['slug']) ?>"><?= esc(cname($c)) ?></a>
        <?php endif; ?>
      <?php endforeach; ?>
      <a class="track-link <?= $self === 'track.php' ? 'active' : '' ?>" href="track.php"><?= esc(t('nav_track')) ?></a>
      <a class="ex-link <?= in_array($self, ['exchange.php', 'exchange-track.php'], true) ? 'active' : '' ?>" href="exchange.php"><?= esc(t('nav_exchange')) ?></a>
    </nav>
    <button class="search-btn" type="button" aria-label="<?= esc(L('بحث', 'Search')) ?>" title="<?= esc(L('بحث', 'Search')) ?>" aria-expanded="false" onclick="var h=this.closest('.site-header'); var on=h.classList.toggle('search-open'); this.setAttribute('aria-expanded', on?'true':'false'); var i=h.querySelector('.search-panel input[name=q]'); if(on&&i){i.focus();}"><svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="6.5"/><path d="M16 16l4.5 4.5"/></svg></button>
    <a class="lang-btn" href="lang-switch.php?set=<?= is_en() ? 'ar' : 'en' ?>&back=<?= rawurlencode(basename($_SERVER['SCRIPT_NAME'] ?? 'index.php') . (($_SERVER['QUERY_STRING'] ?? '') !== '' ? '?' . $_SERVER['QUERY_STRING'] : '')) ?>" title="<?= is_en() ? 'العربية' : 'English' ?>"><?= is_en() ? 'AR' : 'EN' ?></a>
    <a class="cart-btn" href="cart.php"><?= esc(t('nav_cart')) ?> <span class="count"><?= cart_count() ?></span></a>
  </div>
  <div class="search-panel">
    <form action="search.php" method="get" role="search">
      <input type="search" name="q" value="<?= esc($_GET['q'] ?? '') ?>" placeholder="<?= esc(L('ابحث عن منتج…', 'Search products…')) ?>" aria-label="<?= esc(L('بحث', 'Search')) ?>">
      <?php if ($self === 'category.php' && $curSlug !== ''): ?><input type="hidden" name="cat" value="<?= esc($curSlug) ?>"><?php endif; ?>
      <button class="btn primary" type="submit"><?= esc(L('بحث', 'Search')) ?></button>
    </form>
  </div>
</header>
<main class="wrap">
