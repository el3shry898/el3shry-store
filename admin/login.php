<?php
require_once __DIR__ . '/includes/auth.php';
if (admin_user()) { header('Location: index.php'); exit; }
$err = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  csrf_check();
  $loginVal = trim((string)($_POST['email'] ?? ''));
  $pass = (string)($_POST['password'] ?? '');
  $ip = substr((string)($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45);
  // الدخول بالإيميل أو باسم المستخدم
  $st = db()->prepare('SELECT * FROM admins WHERE LOWER(email)=? OR LOWER(username)=? LIMIT 1');
  $st->execute([mb_strtolower($loginVal), mb_strtolower($loginVal)]);
  $row = $st->fetch();
  $accOn = $row ? ((int)($row['is_active'] ?? 1) === 1) : false;
  if ($row && $accOn && password_verify($pass, $row['password_hash'])) {
    db()->prepare('INSERT INTO login_tries (ip,email,ok) VALUES (?,?,1)')->execute([$ip, $loginVal]);
    set_setting('last_admin_login', date('Y-m-d H:i:s'));
    try { db()->prepare('UPDATE admins SET last_login=NOW() WHERE id=?')->execute([(int)$row['id']]); } catch (Throwable $e) {}
    session_regenerate_id(true);
    $_SESSION['admin'] = [
      'id' => (int)$row['id'],
      'name' => (string)$row['name'],
      'email' => (string)$row['email'],
      'username' => (string)($row['username'] ?? ''),
      'is_owner' => (int)($row['is_owner'] ?? 0),
    ];
    header('Location: index.php'); exit;
  }
  if ($row && !$accOn && password_verify($pass, $row['password_hash'])) {
    $err = 'الحساب ده متوقف. كلّم صاحب المتجر.';
  } else {
    db()->prepare('INSERT INTO login_tries (ip,email,ok) VALUES (?,?,0)')->execute([$ip, $loginVal]);
    if (random_int(1, 10) === 1) db()->exec('DELETE FROM login_tries WHERE created_at < DATE_SUB(NOW(), INTERVAL 60 DAY)');
    sleep(1); // تأخير بسيط بعد كل محاولة فاشلة
    $err = 'بيانات الدخول مش صح.';
  }
}
if (!$err && !empty($_GET['off'])) $err = 'الحساب ده متوقف أو اتشال. كلّم صاحب المتجر.';
?>
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>دخول الإدارة | El3shry Store</title>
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
<link rel="stylesheet" href="../css/style.css?v=20261219gb">
</head>
<body>
<div class="login-box">
  <img class="login-mark" src="../img/lockup-black.png" alt="El3shry Store">
  <h1 style="font-size:26px;line-height:1.45">لوحة تحكم متجر المهندس محمد العشري</h1>
  <?php if ($err): ?><div class="alert"><?= esc($err) ?></div><?php endif; ?>
  <form method="post">
    <input type="hidden" name="csrf" value="<?= csrf() ?>">
    <label>البريد الإلكتروني أو اسم المستخدم<input type="text" name="email" required autocomplete="username"></label>
    <label>كلمة المرور<span class="pw"><input type="password" name="password" required autocomplete="current-password"><button type="button" class="pw-toggle" aria-label="إظهار كلمة المرور" aria-pressed="false"><svg class="i-on" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7-10-7-10-7z"/><circle cx="12" cy="12" r="3"/></svg><svg class="i-off" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 3l18 18"/><path d="M10.6 5.2A10.9 10.9 0 0 1 12 5c6.4 0 10 7 10 7a17.6 17.6 0 0 1-3.4 4.3"/><path d="M6.5 6.7A17.3 17.3 0 0 0 2 12s3.6 7 10 7a10.8 10.8 0 0 0 4.4-.9"/><path d="M9.9 9.9a3 3 0 0 0 4.2 4.2"/></svg></button></span></label>
    <button class="btn primary">دخول</button>
  </form>
  <p class="muted small" style="margin:0 0 6px"><a class="ulink" href="forgot.php">نسيت كلمة المرور؟</a></p>
  <p class="muted small"><a class="ulink" href="../index.php">← رجوع للمتجر</a></p>
</div>
<script src="../js/app.js?v=20261220a" defer></script>
<?php /* شريط التثبيت — تحت الهيدر على طول. دوسة واحدة: لو التثبيت متاح بيفتح نافذته على طول */ ?>
<style>
.pwa-bar{position:fixed;top:0;left:0;right:0;z-index:9300;background:#faf7ef;border-bottom:1px solid #e7e0cf;direction:rtl;font-family:inherit}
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
</body>
</html>
