<?php
// إيقاف المتجر مؤقتًا — الزوار بيشوفوا صفحة تحديث أنيقة، والأدمن بيكمل شغال عادي.
// بيتحمّل من includes/header.php (كل صفحات المتجر) ومن checkout.php قبل أي تسجيل طلب.
if (!function_exists('setting')) return;
if (setting('store_paused', '0') !== '1') return;
if (!empty($_SESSION['admin'])) return; // الأدمن داخل بحسابه — المتجر شغال ليه

// صفحات العميل المهمة بتفضل شغالة وقت الإيقاف: متابعة الطلب، صفحة الطلب، الاستبدال
$__pg = basename((string)($_SERVER['SCRIPT_NAME'] ?? ''));
if (in_array($__pg, ['track.php', 'order.php', 'order-status.php', 'exchange.php', 'exchange-track.php'], true)) return;

http_response_code(503);
header('Retry-After: 3600');
header('Content-Type: text/html; charset=utf-8');
$__note = trim(setting('pause_note', ''));
if ($__note === '') $__note = 'بنحدّث المتجر — راجعين بعد شوية.';
$__store = setting('store_name', 'El3shry Store');
$__wa = preg_replace('/\D/', '', setting('whatsapp', ''));
if ($__wa !== '' && strpos($__wa, '0') === 0) $__wa = '20' . substr($__wa, 1);
?><!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title><?= htmlspecialchars($__store, ENT_QUOTES, 'UTF-8') ?> — بنحدّث المتجر</title>
<style>
:root{--page:#fbfaf7;--ink:#111;--muted:#6f6b63;--line:#e9e3d6;--accent:#c9a227;--accent-soft:#fbf3da}
*{box-sizing:border-box}
body{margin:0;min-height:100vh;display:flex;align-items:center;justify-content:center;background:var(--page);color:var(--ink);font-family:'Cairo','Noto Sans Arabic',system-ui,sans-serif;padding:24px}
.card{width:100%;max-width:560px;background:#fff;border:1px solid var(--line);border-radius:18px;box-shadow:0 10px 30px rgba(17,17,17,.07);padding:34px 26px;text-align:center}
.logo{display:block;width:172px;height:auto;margin:0 auto 14px}
h1{font-size:1.45rem;margin:0 0 8px}
p{color:var(--muted);margin:0 0 18px;line-height:1.8}
.msg{background:var(--accent-soft);border:1px solid #ecd9a0;border-radius:14px;padding:14px 16px;font-size:1rem;color:#111;margin:0 0 20px}
.btn{display:inline-flex;align-items:center;gap:8px;background:#111;color:#fff;border-radius:11px;padding:12px 22px;font-weight:800;text-decoration:none}
.brand{display:flex;align-items:center;justify-content:center;gap:8px;margin-top:22px;color:var(--muted);font-size:.85rem}
.dot{width:8px;height:8px;border-radius:50%;background:var(--accent);display:inline-block}
@media (max-width:420px){.card{padding:26px 18px}h1{font-size:1.25rem}.logo{width:136px;margin-bottom:12px}}
</style>
</head>
<body>
  <div class="card">
    <img class="logo" src="<?= htmlspecialchars(base_url(), ENT_QUOTES, 'UTF-8') ?>img/mark-gold.png?v=2" alt="<?= htmlspecialchars($__store, ENT_QUOTES, 'UTF-8') ?>">
    <h1>بنحدّث المتجر دلوقتي</h1>
    <p>استنى دقايق وافتح الصفحة تاني، أو كلّمنا على واتساب لو مستعجل.</p>
    <div class="msg"><?= htmlspecialchars($__note, ENT_QUOTES, 'UTF-8') ?></div>
    <?php if ($__wa !== ''): ?>
      <a class="btn" href="https://wa.me/<?= htmlspecialchars($__wa, ENT_QUOTES, 'UTF-8') ?>">كلّمنا على واتساب</a>
    <?php endif; ?>
    <div class="brand"><span class="dot"></span> <?= htmlspecialchars($__store, ENT_QUOTES, 'UTF-8') ?></div>
  </div>
</body>
</html>
<?php exit;
