<?php
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/functions.php';
start_session();

function admin_user(): ?array { return $_SESSION['admin'] ?? null; }

// بنقرا بيانات المدير من الداتابيز كل مرة، عشان الإيقاف أو الحذف أو تغيير الصلاحيات ياخد مفعوله على طول
function admin_row(): ?array {
  $s = admin_user();
  if (!$s || empty($s['id'])) return null;
  try {
    $st = db()->prepare('SELECT * FROM admins WHERE id=?');
    $st->execute([(int)$s['id']]);
    $r = $st->fetch();
  } catch (Throwable $e) { return null; }
  return $r ?: null;
}

// أقسام لوحة التحكم اللي صاحب المتجر بيحدد عليها صلاحيات كل مدير
function admin_sections(): array {
  return [
    'dash'        => 'نظرة عامة (الرئيسية)',
    'orders'      => 'الطلبات',
    'store_sales' => 'مبيعات المتجر',
    'shop_sales'  => 'مبيعات المحل',
    'ship'        => 'الشحن',
    'cash'        => 'الكاش',
    'exp'         => 'المصروفات',
    'products'    => 'المنتجات',
    'drafts'      => 'مسودات المنتجات',
    'cats'        => 'الأقسام',
    'shipfees'    => 'الشحن (أسعار المحافظات)',
    'settings'    => 'الإعدادات',
  ];
}

// القسم اللي الصفحة الحالية بتتبعه — بيقرا الصفحة والباراميترز (kind/ch) من GET أو POST
function admin_section(): ?string {
  $script = basename((string)($_SERVER['SCRIPT_NAME'] ?? ''));
  $ch = (string)($_REQUEST['ch'] ?? '');
  $kind = (string)($_REQUEST['kind'] ?? '');
  switch ($script) {
    case 'index.php': case 'password.php': case 'logout.php': return null;
    case 'sales.php':
      if ($ch === 'store') return 'store_sales';
      if ($kind === 'ship') return 'ship';
      if ($kind === 'cash') return 'cash';
      if ($kind === 'exp') return 'exp';
      return 'shop_sales';
    case 'orders.php': case 'order-receipt.php': case 'orders-export.php': case 'returns.php': case 'return-photo.php': return 'orders';
    case 'products.php': case 'draft-photo.php': case 'reviews.php': case 'mixes.php': return 'products';
    case 'drafts.php': return 'drafts';
    case 'categories.php': return 'cats';
    case 'acc-prices.php': return 'shop_sales';
    case 'shipping.php': return 'shipfees';
    case 'settings.php': case 'backup.php': case 'backup-file.php': case 'logins.php': return 'settings';
    case 'admins.php': return 'admins';
    default: return 'settings';
  }
}

// صلاحية المدير على قسم: edit / view / null (مفيش)
function admin_perm(string $section): ?string {
  $a = admin_user();
  if (!$a) return null;
  if (!empty($a['is_owner'])) return 'edit';
  $perms = json_decode((string)($a['perms'] ?? ''), true);
  if (!is_array($perms)) return null;
  $p = $perms[$section] ?? null;
  return in_array($p, ['view', 'edit'], true) ? (string)$p : null;
}

// أول صفحة مسموح بيها للمدير — بتستخدم لو مش واخد صلاحية على «نظرة عامة»
function admin_home_url(): string {
  if (admin_perm('dash') !== null) return 'index.php';
  $map = [
    'orders' => 'orders.php', 'store_sales' => 'sales.php?ch=store', 'shop_sales' => 'sales.php?ch=shop',
    'ship' => 'sales.php?ch=shop&kind=ship', 'cash' => 'sales.php?ch=shop&kind=cash', 'exp' => 'sales.php?ch=shop&kind=exp',
    'products' => 'products.php', 'drafts' => 'drafts.php', 'cats' => 'categories.php',
    'shipfees' => 'shipping.php', 'settings' => 'settings.php',
  ];
  foreach ($map as $sec => $url) { if (admin_perm($sec) !== null) return $url; }
  return '';
}

function admin_can_edit_here(): bool {
  $a = admin_user();
  if (!$a) return false;
  if (!empty($a['is_owner'])) return true;
  $sec = admin_section();
  if ($sec === null) return true;
  return admin_perm($sec) === 'edit';
}

function admin_forbidden(string $title, string $text): void {
  http_response_code(403);
  // لو الحساب ملوش أي صلاحية، مفيش صفحة يروحلها — فالخروج والدخول بحساب تاني هو التصرف الصح
  $home = admin_home_url();
  $links = '';
  if ($home !== '') {
    $links .= '<p style="margin:0 0 10px"><a href="' . htmlspecialchars($home, ENT_QUOTES, 'UTF-8') . '">رجوع للوحة التحكم</a></p>';
    $links .= '<p style="margin:0"><a href="logout.php" style="font-weight:600;color:#7a5a10">تسجيل الخروج والدخول بحساب تاني</a></p>';
  } else {
    $links .= '<p style="margin:0"><a href="logout.php" class="btnx">تسجيل الخروج والدخول بحساب تاني</a></p>';
  }
  echo '<!doctype html><html lang="ar" dir="rtl"><head><meta charset="utf-8">'
    . '<meta name="viewport" content="width=device-width, initial-scale=1">'
    . '<title>' . htmlspecialchars($title, ENT_QUOTES, 'UTF-8') . '</title>'
    . '<style>body{font-family:system-ui,"Segoe UI",sans-serif;background:#f6f2e9;color:#1f1a12;margin:0}'
    . '.bx{max-width:520px;margin:12vh auto;background:#fff;border:1px solid #e6ddc9;border-radius:16px;padding:26px 24px;text-align:center;line-height:1.9}'
    . 'a{color:#8a6a12;font-weight:700;text-decoration:none}'
    . '.btnx{display:inline-block;background:#1f1a12;color:#fff !important;border-radius:10px;padding:10px 18px;font-weight:700}'
    . '</style></head><body><div class="bx">'
    . '<h2 style="margin:0 0 10px">' . htmlspecialchars($title, ENT_QUOTES, 'UTF-8') . '</h2>'
    . '<p style="margin:0 0 16px">' . htmlspecialchars($text, ENT_QUOTES, 'UTF-8') . '</p>'
    . $links . '</div></body></html>';
  exit;
}

function require_admin(): array {
  $s = admin_user();
  if (!$s) { header('Location: login.php'); exit; }
  $row = admin_row();
  if (!$row || (int)($row['is_active'] ?? 1) !== 1) {
    $_SESSION['admin'] = null;
    header('Location: login.php?off=1'); exit;
  }
  $_SESSION['admin'] = [
    'id' => (int)$row['id'],
    'name' => (string)$row['name'],
    'email' => (string)$row['email'],
    'username' => (string)($row['username'] ?? ''),
    'is_owner' => (int)($row['is_owner'] ?? 0),
    'perms' => (string)($row['perms'] ?? ''),
  ];
  // سجل النشاط: مين فتح أنهي قسم وامتى (مرة كل ١٠ دقايق لكل قسم) + كل حفظ
  static $loggedThisRequest = false;
  if (!$loggedThisRequest) {
    $loggedThisRequest = true;
    try {
      $secLog = admin_section() ?? 'dash';
      $actLog = $_SERVER['REQUEST_METHOD'] === 'POST' ? 'save' : 'view';
      $fresh = true;
      if ($actLog === 'view') {
        $stL = db()->prepare('SELECT ts FROM admin_activity WHERE admin_id=? AND section=? ORDER BY id DESC LIMIT 1');
        $stL->execute([(int)$row['id'], $secLog]);
        $lt = (string)($stL->fetchColumn() ?: '');
        // بنقارن نص الوقت المخزّن (بتوقيت القاهرة) بوقت دلوقتي — مقارنة نصية على DATETIME
        $fresh = ($lt === '' || $lt < date('Y-m-d H:i:s', time() - 600));
      }
      if ($fresh) {
        db()->prepare('INSERT INTO admin_activity (admin_id,section,action,path,ip,ts) VALUES (?,?,?,?,?,?)')
          ->execute([(int)$row['id'], $secLog, $actLog, substr(basename((string)($_SERVER['SCRIPT_NAME'] ?? '')), 0, 60), substr((string)($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45), date('Y-m-d H:i:s')]);
      }
    } catch (Throwable $e) {}
  }
  // الصلاحيات بتتنفذ هنا من السيرفر: صفحة مش متاحة = رفض، وحفظ في قسم «مشاهدة بس» = رفض
  $sec = admin_section();
  if ($sec !== null && $sec !== 'admins') {
    $p = admin_perm($sec);
    $selfScript = basename((string)($_SERVER['SCRIPT_NAME'] ?? ''));
    if ($p === null) {
      admin_forbidden('القسم ده مش متاح لحسابك', 'صاحب المتجر مدّكش صلاحية على القسم ده. لو محتاجه كلّمه.');
    }
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && $p === 'view' && $selfScript !== 'password.php') {
      admin_forbidden('مش مسموح', 'صلاحيتك على القسم ده «مشاهدة بس»، فمينفعش تحفظ أو تعدّل أو تحذف.');
    }
  }
  return $_SESSION['admin'];
}

// تقصيص بيانات العميل الحساسة لحساب «مشاهدة بس» — من السيرفر، فالرقم الكامل مبيوصلش للصفحة خالص
function mask_phone(string $p): string {
  $p = trim($p);
  if ($p === '') return '';
  $d = preg_replace('/\D/', '', $p);
  if (strlen($d) < 7) return str_repeat('*', max(3, strlen($d)));
  // عزل اتجاه LTR عشان الرقم المقصوص يظهر صح جوه نص عربي
  return "\u{2066}" . substr($d, 0, 3) . str_repeat('*', max(3, strlen($d) - 6)) . substr($d, -3) . "\u{2069}";
}

function mask_address(string $a): string {
  $a = trim($a);
  if ($a === '') return '';
  $parts = preg_split('/[،,\n]+/u', $a);
  $first = trim((string)($parts[0] ?? ''));
  if ($first === '') return $a;
  return $first . (count($parts) > 1 ? ' …' : '');
}

// التصدير والتنزيل (CSV / نسخة احتياطية / ملفات) ممنوع لحساب «مشاهدة بس»
function require_export_allowed(): void {
  $a = admin_user();
  if (!$a) { header('Location: login.php'); exit; }
  if (!empty($a['is_owner'])) return;
  $sec = admin_section();
  if (admin_perm((string)$sec) !== 'edit') {
    admin_forbidden('التنزيل والتصدير مش مسموح', 'حسابك «مشاهدة بس» على القسم ده، فمينفعش تنزّل نسخة أو تصدّر بيانات. كلّم صاحب المتجر لو محتاج الصلاحية.');
  }
}

// هل الحساب الحالي «مشاهدة بس» على القسم اللي هو فيه؟
function admin_view_only_here(): bool {
  $a = admin_user();
  if (!$a || !empty($a['is_owner'])) return false;
  $sec = admin_section();
  if ($sec === null) return false;
  return admin_perm($sec) === 'view';
}

function require_owner(): array {
  $a = require_admin();
  if (empty($a['is_owner'])) {
    admin_forbidden('الصفحة دي لصاحب المتجر بس', 'إدارة المدراء والصلاحيات مقصورة على صاحب المتجر.');
  }
  return $a;
}
