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
<script>if ('serviceWorker' in navigator) { window.addEventListener('load', function () { navigator.serviceWorker.register('/admin/sw.js', { scope: '/admin/' }).catch(function () {}); }); }</script>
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
  <span>ثبّت لوحة الإدارة على موبايلك</span>
  <span class="x" id="pwa-install-x" role="button" aria-label="إخفاء">&#215;</span>
</button>
<div class="pwa-hint" id="pwa-hint">التثبيت من قايمة كروم: دوس على &#8942; فوق يمين ← «تثبيت التطبيق»، ولو مش موجودة اختار «إضافة إلى الشاشة الرئيسية».</div>
<script>
(function () {
  var btn = document.getElementById('pwa-install'), hint = document.getElementById('pwa-hint');
  if (!btn) return;
  var deferred = null, hideKey = 'pwa-admin-install-hidden';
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
</body>
</html>
