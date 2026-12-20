<?php
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/functions.php';
start_session();

function admin_user(): ?array { return $_SESSION['admin'] ?? null; }

// بنقرا بيانات المدير من الداتابيز كل مرة، عشان الإيقاف أو الحذف أو تغيير الصلاحية ياخد مفعوله على طول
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

function admin_can_edit(): bool {
  $a = admin_user();
  if (!$a) return false;
  return !empty($a['is_owner']) || ((string)($a['role'] ?? 'editor') === 'editor');
}

function admin_forbidden(string $title, string $text): void {
  http_response_code(403);
  echo '<!doctype html><html lang="ar" dir="rtl"><head><meta charset="utf-8">'
    . '<meta name="viewport" content="width=device-width, initial-scale=1">'
    . '<title>' . htmlspecialchars($title, ENT_QUOTES, 'UTF-8') . '</title>'
    . '<style>body{font-family:system-ui,"Segoe UI",sans-serif;background:#f6f2e9;color:#1f1a12;margin:0}'
    . '.bx{max-width:520px;margin:12vh auto;background:#fff;border:1px solid #e6ddc9;border-radius:16px;padding:26px 24px;text-align:center;line-height:1.9}'
    . 'a{color:#8a6a12;font-weight:700}</style></head><body><div class="bx">'
    . '<h2 style="margin:0 0 10px">' . htmlspecialchars($title, ENT_QUOTES, 'UTF-8') . '</h2>'
    . '<p style="margin:0 0 14px">' . htmlspecialchars($text, ENT_QUOTES, 'UTF-8') . '</p>'
    . '<p style="margin:0"><a href="index.php">رجوع للوحة التحكم</a></p></div></body></html>';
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
    'role' => (string)($row['role'] ?? 'editor'),
  ];
  // حساب «مشاهدة بس»: أي حفظ أو تعديل بيترفض من السيرفر نفسه
  $selfScript = basename((string)($_SERVER['SCRIPT_NAME'] ?? ''));
  if ($_SERVER['REQUEST_METHOD'] === 'POST' && !admin_can_edit() && $selfScript !== 'password.php') {
    admin_forbidden('مش مسموح', 'حسابك للمشاهدة بس، ومينفعش تحفظ أو تعدّل. كلّم صاحب المتجر لو محتاج صلاحية تعديل.');
  }
  return $_SESSION['admin'];
}

function require_owner(): array {
  $a = require_admin();
  if (empty($a['is_owner'])) {
    admin_forbidden('الصفحة دي لصاحب المتجر بس', 'إدارة المدراء والصلاحيات مقصورة على صاحب المتجر.');
  }
  return $a;
}
