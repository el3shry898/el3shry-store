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
<script>if ('serviceWorker' in navigator) { window.addEventListener('load', function () { var u = 'sw.js', o = { scope: '/' }, n = 0; (function go() { navigator.serviceWorker.register(u, o).catch(function () { if (++n < 5) setTimeout(go, n * 2000); }); })(); }); }</script>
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
<?php /* شريط التثبيت — تحت الهيدر على طول. دوسة واحدة: لو التثبيت متاح بيفتح نافذته على طول */ ?>
<style>
.pwa-bar{background:#faf7ef;border-bottom:1px solid #e7e0cf;direction:rtl;font-family:inherit}
.pwa-strip{display:flex;align-items:center;gap:10px;padding:9px 14px;font-size:.85rem;font-weight:700;color:#1a1408;cursor:pointer;-webkit-tap-highlight-color:transparent}
.pwa-strip svg{width:16px;height:16px;flex:none;color:#8a6d1f}
.pwa-strip .sp{flex:1 1 auto;min-width:0;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
.pwa-strip .x{flex:none;color:#8a8a8a;font-size:1rem;line-height:1;padding:0 2px;cursor:pointer}
.pwa-hint{display:none;padding:0 14px 10px;font-size:.78rem;line-height:1.75;color:#5b5340}
.pwa-bar.show .pwa-hint{display:block}
.pwa-bar.waiting .sp{opacity:.6}
@media print{.pwa-bar{display:none!important}}
</style>
<div class="pwa-bar" id="pwa-bar">
  <div class="pwa-strip" id="pwa-install" role="button" tabindex="0">
    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3v12"/><path d="M7 11l5 5 5-5"/><path d="M4 20h16"/></svg>
    <span class="sp" id="pwa-label" data-wait="<?= esc(L('بنجهّز التثبيت…', 'Preparing install…')) ?>"><?= esc(L('ثبّت المتجر على موبايلك', 'Install the shop on your phone')) ?></span>
    <span class="x" id="pwa-install-x" role="button" aria-label="<?= esc(L('إخفاء', 'Hide')) ?>">&#215;</span>
  </div>
  <div class="pwa-hint" id="pwa-hint"><?= esc(L('التثبيت من قايمة كروم: دوس على ⋮ فوق يمين ← «تثبيت التطبيق»، ولو مش موجودة اختار «إضافة إلى الشاشة الرئيسية».', 'To install: open the ⋮ menu in Chrome, then "Install app" (or "Add to Home screen").')) ?></div>
</div>
<script>
(function () {
  var bar = document.getElementById('pwa-bar');
  var strip = document.getElementById('pwa-install');
  var labelEl = document.getElementById('pwa-label');
  if (!bar || !strip) return;
  var LABEL = (labelEl ? labelEl.textContent : ''), WAIT = (labelEl ? labelEl.getAttribute('data-wait') : '');
  var deferred = null, KEY = 'pwa-install-hidden', iv = null, t0 = 0;
  function syncPad() {
    if (window.matchMedia('(max-width:900px)').matches && !bar.hidden) {
      document.body.style.paddingTop = bar.offsetHeight + 'px';
    } else { document.body.style.paddingTop = ''; }
  }
  window.addEventListener('resize', syncPad);
  function hideAll() { bar.hidden = true; bar.style.display = 'none'; syncPad(); }
  try { if (localStorage.getItem(KEY) === '1') { bar.hidden = true; bar.style.display = 'none'; } } catch (e) {}
  try { if (window.matchMedia && window.matchMedia('(display-mode: standalone)').matches) { bar.hidden = true; bar.style.display = 'none'; } } catch (e) {}
  syncPad();
  window.addEventListener('beforeinstallprompt', function (e) {
    e.preventDefault(); deferred = e;
    try { document.documentElement.setAttribute('data-pwa-ready', '1'); } catch (err) {}
  });
  function doPrompt() {
    var d = deferred; deferred = null;
    if (labelEl) labelEl.textContent = LABEL;
    bar.classList.remove('waiting');
    d.prompt();
    if (d.userChoice) d.userChoice.then(function (c) {
      try { document.documentElement.setAttribute('data-pwa-choice', c.outcome); } catch (err) {}
      if (c.outcome === 'accepted') { hideAll(); } else if (labelEl) { labelEl.textContent = LABEL; }
    }).catch(function () {});
  }
  function stopWait() { if (iv) { clearInterval(iv); iv = null; } bar.classList.remove('waiting'); if (labelEl) labelEl.textContent = LABEL; }
  function act() {
    if (deferred) { doPrompt(); return; }
    if (bar.classList.contains('show')) { bar.classList.remove('show'); syncPad(); return; }
    if (iv) return;
    bar.classList.add('waiting');
    if (labelEl) labelEl.textContent = WAIT;
    t0 = Date.now();
    iv = setInterval(function () {
      if (deferred) { stopWait(); doPrompt(); return; }
      if (Date.now() - t0 > 4000) {
        stopWait();
        bar.classList.add('show');
        syncPad();
        clearTimeout(window.__pwaHintT);
        window.__pwaHintT = setTimeout(function () { bar.classList.remove('show'); syncPad(); }, 15000);
      }
    }, 150);
  }
  strip.addEventListener('click', function (e) {
    if (e.target && e.target.id === 'pwa-install-x') {
      try { localStorage.setItem(KEY, '1'); } catch (err) {}
      stopWait(); hideAll(); return;
    }
    act();
  });
  strip.addEventListener('keydown', function (e) { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); act(); } });
  window.addEventListener('appinstalled', function () { stopWait(); hideAll(); });
})();
</script>
<main class="wrap">
