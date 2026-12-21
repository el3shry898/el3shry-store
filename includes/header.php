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
<link rel="manifest" href="manifest.php">
<meta name="theme-color" content="#111111">
<meta name="mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-title" content="<?= esc(setting('store_name', 'El3shry Store')) ?>">
<link rel="apple-touch-icon" sizes="180x180" href="img/pwa-192.png">
<script>if ('serviceWorker' in navigator) { window.addEventListener('load', function () { navigator.serviceWorker.register('sw.js', { scope: '/' }).catch(function () {}); }); }</script>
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
<?php /* زرار التثبيت — ظاهر دايمًا على الموبايل، وبيثبّت فورًا لو المتصفح سامح */ ?>
<style>
.pwa-install{position:fixed;left:14px;bottom:14px;z-index:9500;display:inline-flex;align-items:center;gap:8px;
  background:#111;color:#fff;border:0;border-radius:999px;padding:10px 16px;font-family:inherit;font-size:.88rem;font-weight:700;
  box-shadow:0 8px 20px rgba(0,0,0,.22);cursor:pointer;direction:rtl;max-width:calc(100vw - 28px)}
.pwa-install[hidden]{display:none}
.pwa-install svg{width:16px;height:16px;flex:none}
.pwa-install .x{background:none;border:0;color:#bbb;font-size:1rem;line-height:1;padding:0 0 0 2px;cursor:pointer}
.pwa-hint{position:fixed;left:14px;bottom:66px;z-index:9500;max-width:min(330px,calc(100vw - 28px));
  background:#fff;color:#111;border:1px solid #ddd;border-radius:14px;padding:12px 14px;font-family:inherit;
  font-size:.85rem;line-height:1.75;box-shadow:0 10px 26px rgba(0,0,0,.18);direction:rtl;display:none}
.pwa-hint.show{display:block}
@media (max-width:640px){.pwa-install{bottom:12px;left:12px;padding:9px 14px;font-size:.85rem}
  .pwa-hint{left:12px;bottom:62px}}
@media (min-width:901px){.pwa-install:not(.ready){display:none}}
@media print{.pwa-install,.pwa-hint{display:none!important}}
</style>
<button id="pwa-install" class="pwa-install" type="button">
  <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3v12"/><path d="M7 11l5 5 5-5"/><path d="M4 20h16"/></svg>
  <span><?= esc(L('ثبّت المتجر على موبايلك', 'Install the shop on your phone')) ?></span>
  <span class="x" id="pwa-install-x" role="button" aria-label="<?= esc(L('إخفاء', 'Hide')) ?>">&#215;</span>
</button>
<div class="pwa-hint" id="pwa-hint"><?= esc(L('التثبيت من قايمة كروم: دوس على &#8942; فوق يمين ← «تثبيت التطبيق»، ولو مش موجودة اختار «إضافة إلى الشاشة الرئيسية».', 'To install: tap the &#8942; menu in Chrome, then "Install app" (or "Add to Home screen").')) ?></div>
<script>
(function () {
  var btn = document.getElementById('pwa-install'), hint = document.getElementById('pwa-hint');
  if (!btn) return;
  var deferred = null, hideKey = 'pwa-install-hidden';
  function hideAll() { btn.hidden = true; if (hint) hint.classList.remove('show'); }
  try { if (localStorage.getItem(hideKey) === '1') hideAll(); } catch (e) {}
  try { if (window.matchMedia && window.matchMedia('(display-mode: standalone)').matches) hideAll(); } catch (e) {}
  window.addEventListener('beforeinstallprompt', function (e) {
    e.preventDefault(); deferred = e; btn.classList.add('ready');
  });
  btn.addEventListener('click', function (e) {
    if (e.target && e.target.id === 'pwa-install-x') {
      try { localStorage.setItem(hideKey, '1'); } catch (err) {}
      hideAll(); return;
    }
    if (deferred) {
      deferred.prompt();
      deferred.userChoice.then(function () { deferred = null; hideAll(); }).catch(function () { deferred = null; });
      return;
    }
    if (hint) {
      hint.classList.add('show');
      clearTimeout(window.__pwaHintT);
      window.__pwaHintT = setTimeout(function () { hint.classList.remove('show'); }, 12000);
    }
  });
  window.addEventListener('appinstalled', hideAll);
})();
</script>
<main class="wrap">
