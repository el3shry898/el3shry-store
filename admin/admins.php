<?php
$active = 'admins'; $title = 'المدراء';
require __DIR__ . '/includes/auth.php';
$a = require_owner();
$msg = ''; $errs = [];
$SECTIONS = admin_sections();
$unameOk = function (string $u): bool { return (bool)preg_match('/^[A-Za-z0-9._-]{3,60}$/', $u); };

// بنقرا الصلاحيات من الفورم: كل قسم بيبقى none / view / edit
$readPerms = function (array $in, bool $all) use ($SECTIONS): array {
  $out = [];
  if ($all) {
    foreach ($SECTIONS as $k => $lbl) $out[$k] = 'edit';
    return $out;
  }
  foreach ($SECTIONS as $k => $lbl) {
    $v = (string)($in[$k] ?? 'none');
    if ($v === 'view' || $v === 'edit') $out[$k] = $v;
  }
  return $out;
};
$allFlag = ((string)($_POST['perm_all'] ?? '') === '1');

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
    $p1 = (string)($_POST['password'] ?? '');
    $p2 = (string)($_POST['password2'] ?? '');
    $perms = $readPerms((array)($_POST['perm'] ?? []), $allFlag);
    if (!$unameOk($uname)) $errs[] = 'اسم المستخدم لازم 3 حروف على الأقل، وحروف إنجليزي أو أرقام أو . _ -';
    if (mb_strlen($p1) < 8) $errs[] = 'كلمة السر لازم تكون 8 حروف على الأقل.';
    if ($p1 !== $p2) $errs[] = 'كلمتين السر مش زي بعض.';
    if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) $errs[] = 'البريد الإلكتروني مش صح.';
    if (!$errs) {
      $emailSave = $email !== '' ? $email : mb_strtolower($uname) . '@el3shrystore.local';
      $chk = db()->prepare('SELECT COUNT(*) c FROM admins WHERE LOWER(username)=? OR LOWER(email)=?');
      $chk->execute([mb_strtolower($uname), $emailSave]);
      if ((int)$chk->fetch()['c'] > 0) $errs[] = 'فيه مدير تاني بنفس اسم المستخدم أو الإيميل ده.';
    }
    if (!$errs) {
      $nameSave = $name !== '' ? $name : $uname;
      db()->prepare('INSERT INTO admins (email,username,name,phone,perms,is_owner,is_active,password_hash) VALUES (?,?,?,?,?,0,1,?)')
        ->execute([$emailSave, $uname, $nameSave, ($phone !== '' ? $phone : null), json_encode($perms, JSON_UNESCAPED_UNICODE), password_hash($p1, PASSWORD_DEFAULT)]);
      header('Location: admins.php?saved=1'); exit;
    }
  }

  if ($action === 'perms') {
    if (!$target) $errs[] = 'المدير مش موجود.';
    elseif ((int)($target['is_owner'] ?? 0) === 1) $errs[] = 'صاحب المتجر صلاحيته على كل الأقسام دايمًا.';
    else {
      $perms = $readPerms((array)($_POST['perm'] ?? []), $allFlag);
      db()->prepare('UPDATE admins SET perms=? WHERE id=?')->execute([json_encode($perms, JSON_UNESCAPED_UNICODE), (int)$target['id']]);
      header('Location: admins.php?perms=1'); exit;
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
// سجل النشاط: مين فتح أنهي قسم وامتى، ومين حفظ فيه
$actRows = []; $lastBy = [];
try {
  foreach (db()->query('SELECT a.admin_id, a.section, a.action, a.ts, ad.name FROM admin_activity a JOIN admins ad ON ad.id=a.admin_id ORDER BY a.id DESC LIMIT 80') as $r) $actRows[] = $r;
  foreach (db()->query('SELECT admin_id, MAX(ts) t FROM admin_activity GROUP BY admin_id') as $r) $lastBy[(int)$r['admin_id']] = (string)$r['t'];
} catch (Throwable $e) {}

// جدول الصلاحيات: قسم + اختيار (مفيش / مشاهدة بس / تعديل كامل)
$permTable = function (array $cur): void {
  static $scriptDone = false;
  $total = count(admin_sections());
  $allOn = $total > 0 && count($cur) === $total && !in_array('view', $cur, true);
  echo '<label class="adm-all" style="display:flex;gap:8px;align-items:center;font-weight:700;margin:0 0 6px;background:#fff5dc;border:1px solid #f0dca8;border-radius:10px;padding:8px 10px">'
    . '<input type="checkbox" name="perm_all" value="1"' . ($allOn ? ' checked' : '') . ' onchange="admAllToggle(this)" style="width:18px;height:18px">'
    . '<span>كل الصلاحيات (تعديل كامل على كل حاجة)</span></label>';
  if ($cur && !$allOn) {
    echo '<p class="muted small" style="margin:0 0 8px">مفعّل على <b>' . count($cur) . '</b> من <b>' . $total . '</b> قسم — باقي الأقسام مش متاحة.</p>';
  } elseif (!$cur) {
    echo '<p class="muted small" style="margin:0 0 8px">مفيش أي قسم متاح لحد ما تختار.</p>';
  }
  if (!$scriptDone) {
    $scriptDone = true;
    echo '<script>function admAllToggle(cb){var f=cb.closest(\'form\');if(!f)return;'
      . 'f.querySelectorAll(\'select[name^="perm["]\').forEach(function(s){'
      . 'if(cb.checked){s.dataset.prev=s.value;s.value="edit";s.disabled=true;s.style.opacity=".6";}'
      . 'else{s.disabled=false;s.style.opacity="";if(s.dataset.prev){s.value=s.dataset.prev;}}});}</script>';
  }
  foreach (admin_sections() as $k => $lbl) {
    $v = (string)($cur[$k] ?? 'none');
    echo '<tr><td data-label="القسم"><b>' . esc($lbl) . '</b></td><td data-label="الصلاحية">';
    echo '<select name="perm[' . esc($k) . ']" style="width:100%">';
    echo '<option value="none"' . ($v === 'none' ? ' selected' : '') . '>مفيش</option>';
    echo '<option value="view"' . ($v === 'view' ? ' selected' : '') . '>مشاهدة بس</option>';
    echo '<option value="edit"' . ($v === 'edit' ? ' selected' : '') . '>تعديل كامل</option>';
    echo '</select></td></tr>';
  }
};

require __DIR__ . '/includes/header.php';
?>
<?php if (!empty($_GET['saved'])): ?><div class="alert" style="background:#eef8ee;border-color:#cfe8cf;color:#1d6b1d">تمت إضافة المدير.</div><?php endif; ?>
<?php if (!empty($_GET['perms'])): ?><div class="alert" style="background:#eef8ee;border-color:#cfe8cf;color:#1d6b1d">تم حفظ الصلاحيات.</div><?php endif; ?>
<?php if (!empty($_GET['reset'])): ?><div class="alert" style="background:#eef8ee;border-color:#cfe8cf;color:#1d6b1d">تم تغيير كلمة السر.</div><?php endif; ?>
<?php if (!empty($_GET['toggled'])): ?><div class="alert" style="background:#eef8ee;border-color:#cfe8cf;color:#1d6b1d">تم تغيير حالة الحساب.</div><?php endif; ?>
<?php if (!empty($_GET['deleted'])): ?><div class="alert" style="background:#eef8ee;border-color:#cfe8cf;color:#1d6b1d">تم حذف المدير.</div><?php endif; ?>
<?php foreach ($errs as $er): ?><div class="alert"><?= esc($er) ?></div><?php endforeach; ?>

<style>
.adm-state{display:inline-block;padding:2px 9px;border-radius:999px;font-size:.8rem;font-weight:700}
.adm-on{background:#eef8ee;color:#1d6b1d}
.adm-off{background:#fdecec;color:#a01d1d}
.adm-owner{background:#fff5dc;color:#8a6a12}
.adm-chip{display:inline-block;background:#f6f2e9;border:1px solid #e6ddc9;border-radius:999px;padding:1px 9px;font-size:.78rem;margin:0 0 4px 4px}
.adm-chip b{font-weight:700}
.adm-row-form{display:flex;gap:6px;align-items:center;flex-wrap:wrap}
.adm-row-form input[type=password]{width:140px}
.adm-perm-box{margin-top:8px}
.adm-perm-box summary{cursor:pointer;font-weight:700;color:#8a6a12;font-size:.85rem}
.perm-table{width:100%;margin:8px 0}
@media (max-width:640px){.adm-row-form input[type=password]{width:100%}}
</style>

<div class="panel">
  <h2>إضافة مدير جديد</h2>
  <p class="muted small" style="margin:-6px 0 12px">كل مدير بيدخل من صفحة الدخول العادية باسم المستخدم وكلمة السر بتاعته، وجلسته منفصلة عن جلستك. حدّد لكل قسم: <b>مفيش</b> (مش هيشوفه خالص)، أو <b>مشاهدة بس</b> (يشوف الأرقام والطلبات بس مينفعش يحفظ)، أو <b>تعديل كامل</b>. المدير الجديد بيبدأ من غير أي صلاحية لحد ما تختارله.</p>
  <form method="post">
    <input type="hidden" name="csrf" value="<?= csrf() ?>">
    <input type="hidden" name="action" value="add">
    <div class="form-grid">
      <label>اسم المستخدم<input name="username" required placeholder="مثال: ahmed" autocomplete="off"></label>
      <label>الاسم (اختياري)<input name="name" placeholder="مثال: أحمد"></label>
      <label>الموبايل (اختياري)<input name="phone" inputmode="tel" placeholder="01xxxxxxxxx"></label>
      <label>البريد الإلكتروني (اختياري)<input type="email" name="email" placeholder="name@example.com" autocomplete="off"></label>
      <label>كلمة السر (8 حروف على الأقل)<input type="password" name="password" required minlength="8" autocomplete="new-password"></label>
      <label>تأكيد كلمة السر<input type="password" name="password2" required minlength="8" autocomplete="new-password"></label>
    </div>
    <p class="shop-row-label" style="margin:14px 0 4px">صلاحيات الأقسام</p>
    <table class="table perm-table">
      <thead><tr><th>القسم</th><th>الصلاحية</th></tr></thead>
      <tbody><?php $permTable([]); ?></tbody>
    </table>
    <button class="btn primary">إضافة المدير</button>
  </form>
</div>

<div class="panel">
  <h2>المدراء (<?= count($rows) ?>)</h2>
  <p class="muted small" style="margin:-6px 0 12px">حسابك انت هو صاحب المتجر: كل الأقسام بصلاحية تعديل دايمًا، ومينفعش يتوقف أو يتشال. تقدر تغيّر صلاحيات أي مدير في أي وقت من تحت اسمه.</p>
  <table class="table cards">
    <thead><tr><th>المدير</th><th>الموبايل</th><th>الصلاحيات</th><th>اتضاف في</th><th>آخر دخول</th><th>الحالة</th><th>كلمة سر جديدة</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($rows as $r):
      $isOwner = (int)($r['is_owner'] ?? 0) === 1;
      $isOn = (int)($r['is_active'] ?? 1) === 1;
      $curPerms = json_decode((string)($r['perms'] ?? ''), true);
      if (!is_array($curPerms)) $curPerms = [];
      $showEmail = !empty($r['email']) && !str_ends_with((string)$r['email'], '@el3shrystore.local');
    ?>
      <tr>
        <td data-label="المدير">
          <b><?= esc($r['name']) ?></b>
          <?php if (!empty($r['username'])): ?><div class="muted small" dir="ltr" style="text-align:right">@<?= esc((string)$r['username']) ?></div><?php endif; ?>
          <?php if ($showEmail): ?><div class="muted small" dir="ltr" style="text-align:right"><?= esc($r['email']) ?></div><?php endif; ?>
          <div class="muted small">آخر نشاط: <?= !empty($lastBy[(int)$r['id']]) ? esc(date('d/m/Y H:i', strtotime($lastBy[(int)$r['id']]))) : 'لسه' ?></div>
        </td>
        <td data-label="الموبايل"><?= !empty($r['phone']) ? '<span dir="ltr">' . esc($r['phone']) . '</span>' : '<span class="muted">—</span>' ?></td>
        <td data-label="الصلاحيات">
          <?php if ($isOwner): ?>
            <span class="adm-chip"><b>كل الأقسام</b> — تعديل كامل</span>
          <?php else: ?>
            <?php if (!$curPerms): ?><span class="muted small">مفيش أي قسم</span><?php endif; ?>
            <?php foreach (admin_sections() as $sk => $slbl): $pv = (string)($curPerms[$sk] ?? ''); if ($pv === '') continue; ?>
              <span class="adm-chip"><b><?= esc($slbl) ?></b> — <?= $pv === 'edit' ? 'تعديل' : 'مشاهدة' ?></span>
            <?php endforeach; ?>
            <details class="adm-perm-box">
              <summary>تعديل الصلاحيات</summary>
              <form method="post" style="margin-top:8px">
                <input type="hidden" name="csrf" value="<?= csrf() ?>">
                <input type="hidden" name="action" value="perms">
                <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
                <table class="table perm-table">
                  <thead><tr><th>القسم</th><th>الصلاحية</th></tr></thead>
                  <tbody><?php $permTable($curPerms); ?></tbody>
                </table>
                <button class="btn sm primary">حفظ الصلاحيات</button>
              </form>
            </details>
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
<div class="panel">
  <h2>سجل نشاط المدراء</h2>
  <p class="muted small" style="margin:-6px 0 12px">مين فتح أنهي قسم وامتى، ومين حفظ فيه. الفتح بيتسجل مرة كل ١٠ دقايق لكل قسم، وكل حفظ بيتسجل لوحده — عشان تعرف مين بص على إيه.</p>
  <?php if (!$actRows): ?>
    <p class="muted">لسه مفيش نشاط متسجل.</p>
  <?php else: ?>
  <table class="table cards">
    <thead><tr><th>المدير</th><th>القسم</th><th>النوع</th><th>الوقت</th></tr></thead>
    <tbody>
    <?php foreach ($actRows as $ar): $secLbl = admin_sections()[(string)$ar['section']] ?? (((string)$ar['section'] === 'admins') ? 'المدراء' : (string)$ar['section']); ?>
      <tr>
        <td data-label="المدير"><b><?= esc($ar['name']) ?></b></td>
        <td data-label="القسم"><?= esc($secLbl) ?></td>
        <td data-label="النوع"><?= ((string)$ar['action'] === 'save') ? '<b style="color:#1d6b1d">حفظ</b>' : 'فتح' ?></td>
        <td data-label="الوقت" class="muted small"><?= esc(date('d/m/Y H:i', strtotime((string)$ar['ts']))) ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  <?php endif; ?>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
