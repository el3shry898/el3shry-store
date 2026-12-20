<?php
$active = 'admins'; $title = 'المدراء';
require __DIR__ . '/includes/auth.php';
$a = require_owner();
$msg = ''; $errs = [];
$ROLES = ['editor' => 'تعديل كامل', 'viewer' => 'مشاهدة بس'];

$unameOk = function (string $u): bool { return (bool)preg_match('/^[A-Za-z0-9._-]{3,60}$/', $u); };

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  csrf_check();
  $action = (string)($_POST['action'] ?? '');
  $id = (int)($_POST['id'] ?? 0);
  $target = null;
  if ($id > 0) {
    $st = db()->prepare('SELECT * FROM admins WHERE id=?');
    $st->execute([$id]);
    $target = $st->fetch() ?: null;
  }

  if ($action === 'add') {
    $uname = trim((string)($_POST['username'] ?? ''));
    $name = trim((string)($_POST['name'] ?? ''));
    $phone = trim((string)($_POST['phone'] ?? ''));
    $email = mb_strtolower(trim((string)($_POST['email'] ?? '')));
    $role = (string)($_POST['role'] ?? 'viewer');
    if (!isset($ROLES[$role])) $role = 'viewer';
    $p1 = (string)($_POST['password'] ?? '');
    $p2 = (string)($_POST['password2'] ?? '');
    if (!$unameOk($uname)) $errs[] = 'اسم المستخدم لازم 3 حروف على الأقل، وحروف إنجليزي أو أرقام أو . _ -';
    if (mb_strlen($p1) < 8) $errs[] = 'كلمة السر لازم تكون 8 حروف على الأقل.';
    if ($p1 !== $p2) $errs[] = 'كلمتين السر مش زي بعض.';
    if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) $errs[] = 'البريد الإلكتروني مش صح.';
    if (!$errs) {
      $chk = db()->prepare('SELECT COUNT(*) c FROM admins WHERE LOWER(username)=? OR LOWER(email)=?');
      $chk->execute([mb_strtolower($uname), ($email !== '' ? $email : mb_strtolower($uname) . '@el3shrystore.local')]);
      if ((int)$chk->fetch()['c'] > 0) $errs[] = 'فيه مدير تاني بنفس اسم المستخدم أو الإيميل ده.';
    }
    if (!$errs) {
      $emailSave = $email !== '' ? $email : mb_strtolower($uname) . '@el3shrystore.local';
      $nameSave = $name !== '' ? $name : $uname;
      db()->prepare('INSERT INTO admins (email,username,name,phone,role,is_owner,is_active,password_hash) VALUES (?,?,?,?,?,0,1,?)')
        ->execute([$emailSave, $uname, $nameSave, ($phone !== '' ? $phone : null), $role, password_hash($p1, PASSWORD_DEFAULT)]);
      header('Location: admins.php?saved=1'); exit;
    }
  }

  if ($action === 'reset') {
    if (!$target) $errs[] = 'المدير مش موجود.';
    $p1 = (string)($_POST['password'] ?? '');
    $p2 = (string)($_POST['password2'] ?? '');
    if (!$errs && mb_strlen($p1) < 8) $errs[] = 'كلمة السر الجديدة لازم تكون 8 حروف على الأقل.';
    if (!$errs && $p1 !== $p2) $errs[] = 'كلمتين السر مش زي بعض.';
    if (!$errs) {
      db()->prepare('UPDATE admins SET password_hash=? WHERE id=?')->execute([password_hash($p1, PASSWORD_DEFAULT), (int)$target['id']]);
      header('Location: admins.php?reset=1'); exit;
    }
  }

  if ($action === 'role') {
    $role = (string)($_POST['role'] ?? 'viewer');
    if (!isset($ROLES[$role])) $role = 'viewer';
    if (!$target) $errs[] = 'المدير مش موجود.';
    elseif ((int)($target['is_owner'] ?? 0) === 1) $errs[] = 'صاحب المتجر صلاحيته تعديل كامل دايمًا.';
    else {
      db()->prepare('UPDATE admins SET role=? WHERE id=?')->execute([$role, (int)$target['id']]);
      header('Location: admins.php?role=1'); exit;
    }
  }

  if ($action === 'toggle') {
    if (!$target) $errs[] = 'المدير مش موجود.';
    elseif ((int)($target['is_owner'] ?? 0) === 1) $errs[] = 'حساب صاحب المتجر مينفعش يتوقف.';
    elseif ((int)$target['id'] === (int)$a['id']) $errs[] = 'مينفعش توقف حسابك انت.';
    else {
      db()->prepare('UPDATE admins SET is_active = 1 - is_active WHERE id=?')->execute([(int)$target['id']]);
      header('Location: admins.php?toggled=1'); exit;
    }
  }

  if ($action === 'del') {
    if (!$target) $errs[] = 'المدير مش موجود.';
    elseif ((int)($target['is_owner'] ?? 0) === 1) $errs[] = 'حساب صاحب المتجر مينفعش يتشال.';
    elseif ((int)$target['id'] === (int)$a['id']) $errs[] = 'مينفعش تشيل حسابك انت.';
    else {
      db()->prepare('DELETE FROM admins WHERE id=?')->execute([(int)$target['id']]);
      header('Location: admins.php?deleted=1'); exit;
    }
  }
}

$rows = db()->query('SELECT * FROM admins ORDER BY is_owner DESC, id ASC')->fetchAll();
require __DIR__ . '/includes/header.php';
?>
<?php if (!empty($_GET['saved'])): ?><div class="alert" style="background:#eef8ee;border-color:#cfe8cf;color:#1d6b1d">تمت إضافة المدير.</div><?php endif; ?>
<?php if (!empty($_GET['reset'])): ?><div class="alert" style="background:#eef8ee;border-color:#cfe8cf;color:#1d6b1d">تم تغيير كلمة السر.</div><?php endif; ?>
<?php if (!empty($_GET['role'])): ?><div class="alert" style="background:#eef8ee;border-color:#cfe8cf;color:#1d6b1d">تم تغيير الصلاحية.</div><?php endif; ?>
<?php if (!empty($_GET['toggled'])): ?><div class="alert" style="background:#eef8ee;border-color:#cfe8cf;color:#1d6b1d">تم تغيير حالة الحساب.</div><?php endif; ?>
<?php if (!empty($_GET['deleted'])): ?><div class="alert" style="background:#eef8ee;border-color:#cfe8cf;color:#1d6b1d">تم حذف المدير.</div><?php endif; ?>
<?php foreach ($errs as $er): ?><div class="alert"><?= esc($er) ?></div><?php endforeach; ?>

<style>
.adm-state{display:inline-block;padding:2px 9px;border-radius:999px;font-size:.8rem;font-weight:700}
.adm-on{background:#eef8ee;color:#1d6b1d}
.adm-off{background:#fdecec;color:#a01d1d}
.adm-owner{background:#fff5dc;color:#8a6a12}
.adm-row-form{display:flex;gap:6px;align-items:center;flex-wrap:wrap}
.adm-row-form input[type=password]{width:150px}
@media (max-width:640px){.adm-row-form input[type=password]{width:100%}}
</style>

<div class="panel">
  <h2>إضافة مدير جديد</h2>
  <p class="muted small" style="margin:-6px 0 12px">كل مدير بيدخل من صفحة الدخول العادية باسم المستخدم وكلمة السر بتاعته، وجلسته منفصلة عن جلستك. اختار الصلاحية: <b>تعديل كامل</b> بيشتغل زيك، أو <b>مشاهدة بس</b> بيشوف الأرقام والطلبات بس مينفعش يحفظ أو يعدّل.</p>
  <form method="post" class="form-grid">
    <input type="hidden" name="csrf" value="<?= csrf() ?>">
    <input type="hidden" name="action" value="add">
    <label>اسم المستخدم<input name="username" required placeholder="مثال: ahmed" autocomplete="off"></label>
    <label>الاسم (اختياري)<input name="name" placeholder="مثال: أحمد"></label>
    <label>الموبايل (اختياري)<input name="phone" inputmode="tel" placeholder="01xxxxxxxxx"></label>
    <label>البريد الإلكتروني (اختياري)<input type="email" name="email" placeholder="name@example.com" autocomplete="off"></label>
    <label>الصلاحية
      <select name="role">
        <option value="viewer">مشاهدة بس</option>
        <option value="editor">تعديل كامل</option>
      </select>
    </label>
    <label>كلمة السر (8 حروف على الأقل)<input type="password" name="password" required minlength="8" autocomplete="new-password"></label>
    <label>تأكيد كلمة السر<input type="password" name="password2" required minlength="8" autocomplete="new-password"></label>
    <div style="display:flex;align-items:end;gap:8px"><button class="btn primary">إضافة المدير</button></div>
  </form>
</div>

<div class="panel">
  <h2>المدراء (<?= count($rows) ?>)</h2>
  <p class="muted small" style="margin:-6px 0 12px">حسابك انت هو صاحب المتجر: مينفعش يتوقف أو يتشال، وصلاحيته تعديل كامل دايمًا.</p>
  <table class="table cards">
    <thead><tr><th>المدير</th><th>الموبايل</th><th>الصلاحية</th><th>اتضاف في</th><th>آخر دخول</th><th>الحالة</th><th>كلمة سر جديدة</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($rows as $r):
      $isOwner = (int)($r['is_owner'] ?? 0) === 1;
      $isOn = (int)($r['is_active'] ?? 1) === 1;
      $roleKey = (string)($r['role'] ?? 'editor');
      $showEmail = !empty($r['email']) && !str_ends_with((string)$r['email'], '@el3shrystore.local');
    ?>
      <tr>
        <td data-label="المدير">
          <b><?= esc($r['name']) ?></b>
          <div class="muted small" dir="ltr" style="text-align:right">@<?= esc((string)($r['username'] ?? '')) ?></div>
          <?php if ($showEmail): ?><div class="muted small" dir="ltr" style="text-align:right"><?= esc($r['email']) ?></div><?php endif; ?>
        </td>
        <td data-label="الموبايل"><?= !empty($r['phone']) ? '<span dir="ltr">' . esc($r['phone']) . '</span>' : '<span class="muted">—</span>' ?></td>
        <td data-label="الصلاحية">
          <?php if ($isOwner): ?>
            <span class="adm-state adm-owner">صاحب المتجر</span>
          <?php else: ?>
            <form method="post" class="adm-row-form">
              <input type="hidden" name="csrf" value="<?= csrf() ?>">
              <input type="hidden" name="action" value="role">
              <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
              <select name="role" aria-label="الصلاحية">
                <?php foreach ($ROLES as $rk => $rl): ?><option value="<?= esc($rk) ?>"<?= $roleKey === $rk ? ' selected' : '' ?>><?= esc($rl) ?></option><?php endforeach; ?>
              </select>
              <button class="btn sm">حفظ</button>
            </form>
          <?php endif; ?>
        </td>
        <td data-label="اتضاف في" class="muted small"><?= !empty($r['created_at']) ? esc(date('d/m/Y', strtotime((string)$r['created_at']))) : '—' ?></td>
        <td data-label="آخر دخول" class="muted small"><?= !empty($r['last_login']) ? esc(date('d/m/Y H:i', strtotime((string)$r['last_login']))) : 'لسه' ?></td>
        <td data-label="الحالة">
          <?php if ($isOwner): ?><span class="adm-state adm-owner">مالك</span>
          <?php elseif ($isOn): ?><span class="adm-state adm-on">نشط</span>
          <?php else: ?><span class="adm-state adm-off">متوقف</span><?php endif; ?>
        </td>
        <td data-label="كلمة سر جديدة">
          <form method="post" class="adm-row-form">
            <input type="hidden" name="csrf" value="<?= csrf() ?>">
            <input type="hidden" name="action" value="reset">
            <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
            <input type="password" name="password" minlength="8" required placeholder="8 حروف على الأقل" autocomplete="new-password" aria-label="كلمة سر جديدة">
            <input type="password" name="password2" minlength="8" required placeholder="تأكيد" autocomplete="new-password" aria-label="تأكيد كلمة السر">
            <button class="btn sm">تغيير</button>
          </form>
        </td>
        <td style="white-space:nowrap">
          <?php if (!$isOwner && (int)$r['id'] !== (int)$a['id']): ?>
            <form method="post" style="display:inline">
              <input type="hidden" name="csrf" value="<?= csrf() ?>">
              <input type="hidden" name="action" value="toggle">
              <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
              <button class="btn sm"><?= $isOn ? 'إيقاف' : 'تشغيل' ?></button>
            </form>
            <form method="post" style="display:inline" onsubmit="return confirm('تحذف المدير ده خالص؟')">
              <input type="hidden" name="csrf" value="<?= csrf() ?>">
              <input type="hidden" name="action" value="del">
              <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
              <button class="btn sm">حذف</button>
            </form>
          <?php else: ?>
            <span class="muted small">—</span>
          <?php endif; ?>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
