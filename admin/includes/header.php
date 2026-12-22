<?php
require_once __DIR__ . '/auth.php';
$a = require_admin();
$active = $active ?? '';
$title = $title ?? 'لوحة التحكم';
$newOrders = (int)db()->query("SELECT COUNT(*) c FROM orders WHERE status='new'")->fetch()['c'];
$newRets = (int)db()->query("SELECT COUNT(*) c FROM return_requests WHERE status='new'")->fetch()['c'];
$lastLogin = (string)setting('last_admin_login', '');
$failedLogins = (int)db()->query("SELECT COUNT(*) c FROM login_tries WHERE ok=0 AND created_at > '" . ($lastLogin !== '' ? $lastLogin : '1970-01-01 00:00:00') . "'")->fetch()['c'];
$pendingReviews = (int)db()->query("SELECT COUNT(*) c FROM product_reviews WHERE status='pending'")->fetch()['c'];
$pendingDrafts = 0;
try { $pendingDrafts = (int)db()->query("SELECT COUNT(*) c FROM product_drafts WHERE status='draft'")->fetch()['c']; } catch (Throwable $e) {}
$canSee = function (string $sec): bool { return admin_perm($sec) !== null; };
// مبيعات المحل: أول تاب مسموح ليه
$shopFirst = '';
foreach (['ovw' => 'shop_sales', 'ship' => 'ship', 'cash' => 'cash', 'exp' => 'exp'] as $fk => $fs) {
  if ($canSee($fs)) { $shopFirst = $fk; break; }
}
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
<link rel="manifest" href="/admin/manifest.php">
<meta name="theme-color" content="#111111">
<meta name="mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
<meta name="apple-mobile-web-app-title" content="إدارة العشري">
<link rel="apple-touch-icon" sizes="180x180" href="/admin/icon-180.png">
<script>if ('serviceWorker' in navigator) { window.addEventListener('load', function () { var u = '/admin/sw.js', o = { scope: '/admin/' }, n = 0; (function go() { navigator.serviceWorker.register(u, o).catch(function () { if (++n < 5) setTimeout(go, n * 2000); }); })(); }); }</script>
<link rel="stylesheet" href="../css/style.css?v=20261221m2">
<script src="../js/app.js?v=20261220a" defer></script>
<style>
.admin-side{width:300px}
.admin-side .brand{display:grid;grid-template-columns:auto 1fr;align-items:center;gap:10px;width:100%}
.admin-side .brand img.logo{width:84px;height:50px;flex:none}
.admin-side .brand .brand-name{display:block;width:100%;text-align:center;font-size:1.35rem;font-weight:700;letter-spacing:2px;
  line-height:1;color:#fff;text-shadow:0 1px 2px rgba(0,0,0,.55);white-space:nowrap;direction:ltr;unicode-bidi:isolate}
.admin-side .brand .brand-name span{display:inline}
.admin-side .brand .brand-wrap{display:flex;flex-direction:column;align-items:center;gap:3px;width:100%}
.admin-side .brand .owner-name{display:block;font-size:.82rem;font-weight:600;line-height:1;letter-spacing:.4px;color:#e9c96b;opacity:.92;white-space:nowrap;text-shadow:0 1px 2px rgba(0,0,0,.45)}
.admin-side .brand .brand-name .bn-g{color:#e9c96b}
@supports ((-webkit-background-clip:text) or (background-clip:text)){
  .admin-side .brand .brand-name .bn-g{background:linear-gradient(180deg,#f8e8b0 0%,#e3c05a 45%,#b8871f 100%);
    -webkit-background-clip:text;background-clip:text;color:transparent}
}
@media (max-width:820px){
  .admin-side{width:auto}
  .admin-side .brand{grid-template-columns:auto 1fr auto}
  .admin-side .brand::after{content:"";display:block;width:84px;height:1px}
}
@media (max-width:480px){
  .admin-side .brand{gap:8px}
  .admin-side .brand img.logo{width:72px;height:43px}
  .admin-side .brand::after{width:72px}
  .admin-side .brand .brand-name{font-size:1.5rem;letter-spacing:2px}
  .admin-side .brand .owner-name{font-size:.78rem}
}
@media (max-width:360px){
  .admin-side .brand img.logo{width:64px;height:38px}
  .admin-side .brand::after{width:64px}
  .admin-side .brand .brand-name{font-size:1.2rem;letter-spacing:1px}
  .admin-side .brand .owner-name{font-size:.72rem;letter-spacing:0}
}
</style>
</head>
<body>
<div class="admin-veil" id="adminVeil"></div>
<div class="admin-mobilebar">
  <button class="mb-burger" id="adminBurger" type="button" aria-label="القائمة" aria-expanded="false">☰</button>
  <span class="mb-title"><?= esc($title) ?></span>
</div>
<div class="admin-shell">
  <aside class="admin-side" id="adminSide">
    <div class="brand"><img class="logo" src="../img/mark-gold.png?v=2" alt="El3shry Store"><span class="brand-wrap"><span class="owner-name">مهندس محمد العشري</span><span class="brand-name"><span class="bn-g">el3shry</span><span class="bn-w">_store</span></span></span></div>
    <?php if ($canSee('dash')): ?>
    <a class="<?= $active === 'dash' ? 'active' : '' ?>" href="index.php">نظرة عامة</a>
    <?php endif; ?>
    <?php if ($canSee('orders')): ?>
    <a class="<?= $active === 'orders' ? 'active' : '' ?>" href="orders.php">الطلبات<?= $newOrders ? ' (' . $newOrders . ')' : '' ?></a>
    <?php endif; ?>
    <?php if ($canSee('products')): ?>
    <a class="<?= $active === 'reviews' ? 'active' : '' ?>" href="reviews.php">المراجعات<?= $pendingReviews ? ' (' . $pendingReviews . ')' : '' ?></a>
    <?php endif; ?>
    <?php if ($canSee('orders')): ?>
    <a class="<?= $active === 'returns' ? 'active' : '' ?>" href="returns.php">طلبات الاستبدال<?= $newRets ? ' (' . $newRets . ')' : '' ?></a>
    <?php endif; ?>
    <?php if ($canSee('store_sales')): ?>
    <a class="<?= $active === 'sales-store' ? 'active' : '' ?>" href="sales.php?ch=store">مبيعات المتجر</a>
    <?php endif; ?>
    <?php if ($shopFirst !== ''): ?>
    <a class="<?= $active === 'sales-shop' ? 'active' : '' ?>" href="sales.php?ch=shop&amp;kind=<?= esc($shopFirst) ?>">مبيعات المحل</a>
    <?php endif; ?>
    <?php if ($canSee('products')): ?>
    <a class="<?= $active === 'mixes' ? 'active' : '' ?>" href="mixes.php">برفانات تركيب</a>
    <?php endif; ?>
    <?php if ($canSee('shop_sales')): ?>
    <a class="<?= $active === 'acc-prices' ? 'active' : '' ?>" href="acc-prices.php">تسعير الإكسسوارات</a>
    <?php endif; ?>
    <?php if ($canSee('products')): ?>
    <a class="<?= $active === 'products' ? 'active' : '' ?>" href="products.php">المنتجات</a>
    <?php endif; ?>
    <?php if ($canSee('drafts')): ?>
    <a class="<?= $active === 'drafts' ? 'active' : '' ?>" href="drafts.php">مسودات المنتجات<?= $pendingDrafts ? ' (' . $pendingDrafts . ')' : '' ?></a>
    <?php endif; ?>
    <?php if ($canSee('cats')): ?>
    <a class="<?= $active === 'cats' ? 'active' : '' ?>" href="categories.php">الأقسام</a>
    <?php endif; ?>
    <?php if ($canSee('shipfees')): ?>
    <a class="<?= $active === 'shipping' ? 'active' : '' ?>" href="shipping.php">الشحن</a>
    <?php endif; ?>
    <?php if ($canSee('settings')): ?>
    <a class="<?= $active === 'settings' ? 'active' : '' ?>" href="settings.php">الإعدادات</a>
    <?php endif; ?>
    <?php if ($canSee('settings')): ?>
    <a class="<?= $active === 'backup' ? 'active' : '' ?>" href="backup.php">نسخة احتياطية</a>
    <?php endif; ?>
    <a href="../index.php" target="_blank" rel="noopener">فتح المتجر</a>
    <?php if ($canSee('settings')): ?>
    <a class="<?= $active === 'logins' ? 'active' : '' ?>" href="logins.php">محاولات الدخول<?php if ($failedLogins > 0): ?> <span style="background:#c02626;color:#fff;border-radius:999px;padding:1px 7px;font-size:.75rem"><?= $failedLogins ?></span><?php endif; ?></a>
    <?php endif; ?>
    <a class="<?= $active === 'password' ? 'active' : '' ?>" href="password.php">تغيير كلمة السر</a>
    <?php if (!empty(admin_user()['is_owner'])): ?>
    <a class="<?= $active === 'admins' ? 'active' : '' ?>" href="admins.php">المدراء</a>
    <?php endif; ?>
    <a class="<?= $active === 'recovery' ? 'active' : '' ?>" href="recovery-code.php">كود استرجاع</a>
    <?php if (!empty(admin_user()['is_owner'])): ?>
    <a class="<?= $active === 'restore' ? 'active' : '' ?>" href="restore.php">رجوع النسخة</a>
    <a class="<?= $active === 'year-close' ? 'active' : '' ?>" href="year-close.php">قفل السنة</a>
    <?php endif; ?>
    <a href="logout.php">تسجيل الخروج</a>
  </aside>
  <main class="admin-main">
    <h1 class="page-title"><?= esc($title) ?></h1>
    <?php if (!admin_can_edit_here()): ?>
    <div class="alert" style="background:#fff8e6;border-color:#f0dca8;color:#7a5a10"><b>حسابك للمشاهدة بس.</b> تقدر تشوف الصفحات والأرقام والطلبات، بس مش تقدر تحفظ أو تعدّل أو تحذف — والنزّل والتصدير والطباعة مقفولين.</div>
    <style>
    body.nocopy, body.nocopy *{-webkit-user-select:none;-moz-user-select:none;-ms-user-select:none;user-select:none;-webkit-touch-callout:none}
    body.nocopy img{-webkit-user-drag:none;user-drag:none}
    @media print{ body.nocopy{display:none !important} }
    </style>
    <script>
    document.addEventListener('DOMContentLoaded', function () {
      document.body.classList.add('nocopy');
      document.addEventListener('contextmenu', function (e) { e.preventDefault(); });
      document.addEventListener('dragstart', function (e) { e.preventDefault(); });
      document.addEventListener('copy', function (e) { e.preventDefault(); });
      document.addEventListener('cut', function (e) { e.preventDefault(); });
      document.addEventListener('keydown', function (e) {
        var k = (e.key || '').toLowerCase();
        if ((e.ctrlKey || e.metaKey) && ['c','x','p','s','a','u'].indexOf(k) !== -1) { e.preventDefault(); return false; }
      });
    });
    </script>
    <script>
    document.addEventListener('DOMContentLoaded', function () {
      document.querySelectorAll('form').forEach(function (f) {
        var m = (f.getAttribute('method') || 'get').toLowerCase();
        if (m !== 'post') return;
        f.querySelectorAll('button, input[type=submit]').forEach(function (b) {
          b.disabled = true; b.style.opacity = '.45'; b.title = 'حسابك للمشاهدة بس';
        });
      });
    });
    </script>
    <?php endif; ?>

<?php /* شريط التثبيت — تحت الهيدر على طول. دوسة واحدة: لو التثبيت متاح بيفتح نافذته على طول */ ?>
<style>
.pwa-bar{position:fixed;top:54px;left:0;right:0;z-index:9300;background:#faf7ef;border-bottom:1px solid #e7e0cf;direction:rtl;font-family:inherit}
.pwa-strip{display:flex;align-items:center;gap:10px;padding:9px 14px;font-size:.85rem;font-weight:700;color:#1a1408;cursor:pointer;-webkit-tap-highlight-color:transparent}
.pwa-strip svg{width:16px;height:16px;flex:none;color:#8a6d1f}
.pwa-strip .sp{flex:1 1 auto;min-width:0;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
.pwa-strip .x{flex:none;color:#8a8a8a;font-size:1rem;line-height:1;padding:0 2px;cursor:pointer}
.pwa-hint{display:none;padding:0 14px 10px;font-size:.78rem;line-height:1.75;color:#5b5340}
.pwa-bar.show .pwa-hint{display:block}
.pwa-bar.waiting .sp{opacity:.6}
@media (min-width:901px){.pwa-bar{display:none}}
@media print{.pwa-bar{display:none!important}}
</style>
<div class="pwa-bar" id="pwa-bar">
  <div class="pwa-strip" id="pwa-install" role="button" tabindex="0">
    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3v12"/><path d="M7 11l5 5 5-5"/><path d="M4 20h16"/></svg>
    <span class="sp" id="pwa-label" data-wait="بنجهّز التثبيت…">ثبّت لوحة الإدارة على موبايلك</span>
    <span class="x" id="pwa-install-x" role="button" aria-label="إخفاء">&#215;</span>
  </div>
  <div class="pwa-hint" id="pwa-hint">التثبيت من قايمة كروم: دوس على ⋮ فوق يمين ← «تثبيت التطبيق»، ولو مش موجودة اختار «إضافة إلى الشاشة الرئيسية».</div>
</div>
<script>
(function () {
  var bar = document.getElementById('pwa-bar');
  var strip = document.getElementById('pwa-install');
  var labelEl = document.getElementById('pwa-label');
  if (!bar || !strip) return;
  var LABEL = (labelEl ? labelEl.textContent : ''), WAIT = (labelEl ? labelEl.getAttribute('data-wait') : '');
  var deferred = null, KEY = 'pwa-admin-install-hidden', iv = null, t0 = 0;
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
<?php
// علامة مائية على كل صفحات الإدارة — عربي وإنجليزي، سطرين لكل ختم
$wmTiles = str_repeat('<span class="wm-t"><b class="wm-ar" dir="rtl">محمد العشري</b><b class="wm-en" dir="ltr">el3shry_store</b></span>', 48);
?>
<div class="wm" aria-hidden="true"><?= $wmTiles ?></div>
<style>
.wm{position:fixed;inset:0;z-index:9000;pointer-events:none;overflow:hidden;display:grid;
    grid-template-columns:repeat(auto-fill,minmax(250px,1fr));grid-auto-rows:150px;
    align-content:start;justify-items:center;align-items:center}
.wm-t{transform:rotate(-20deg);display:flex;flex-direction:column;align-items:center;
      justify-content:center;gap:8px;white-space:nowrap;pointer-events:none;
      -webkit-user-select:none;user-select:none;font-family:Cairo,system-ui,sans-serif}
.wm-t b{display:block;font-weight:800;line-height:1.6;pointer-events:none}
.wm-ar{font-size:16px;letter-spacing:0;color:rgba(31,26,18,.16)}
.wm-en{font-size:15px;letter-spacing:.6px;color:rgba(31,26,18,.16)}
@media print{.wm{position:fixed;inset:0;z-index:9000}}
</style>

<script>
document.addEventListener('DOMContentLoaded', function () {
  var b = document.getElementById('adminBurger');
  var s = document.getElementById('adminSide');
  var v = document.getElementById('adminVeil');
  if (!b || !s) return;
  function close() { document.body.classList.remove('admin-menu-open'); s.classList.remove('open'); b.setAttribute('aria-expanded', 'false'); }
  b.addEventListener('click', function () {
    var on = !s.classList.contains('open');
    document.body.classList.toggle('admin-menu-open', on);
    s.classList.toggle('open', on);
    b.setAttribute('aria-expanded', on ? 'true' : 'false');
  });
  if (v) v.addEventListener('click', close);
  s.querySelectorAll('a').forEach(function (a) { a.addEventListener('click', function () { if (window.innerWidth <= 900) close(); }); });
  window.addEventListener('resize', function () { if (window.innerWidth > 900) close(); });
});
</script>
