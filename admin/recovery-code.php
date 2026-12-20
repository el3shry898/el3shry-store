<?php
$active = 'password'; $title = 'كود استرجاع';
require __DIR__ . '/includes/auth.php';
$a = require_admin();
$newCode = ''; $err = ''; $ok = '';
$K = 'recovery_';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  csrf_check();
  if (($_POST['action'] ?? '') === 'gen') {
    $raw = strtoupper(bin2hex(random_bytes(8)));
    $pretty = implode('-', str_split($raw, 4));
    set_setting($K . 'hash', password_hash($raw, PASSWORD_DEFAULT));
    set_setting($K . 'at', date('Y-m-d H:i:s'));
    set_setting($K . 'used_at', '');
    $newCode = $pretty;
    $ok = 'الكود الجديد اتولد. ده هو آخر مرة هيظهر فيها على الشاشة.';
  } elseif (($_POST['action'] ?? '') === 'kill') {
    set_setting($K . 'hash', '');
    set_setting($K . 'at', '');
    set_setting($K . 'used_at', '');
    $ok = 'الكود اتلغى. مفيش كود استرجاع شغال دلوقتي.';
  }
}
$has = setting($K . 'hash') !== '';
$at = setting($K . 'at');
$used = setting($K . 'used_at');
require __DIR__ . '/includes/header.php';
?>
<?php if ($ok): ?><div class="note-box" style="background:#eef7f0"><b><?= esc($ok) ?></b></div><?php endif; ?>
<?php if ($err): ?><div class="alert"><?= esc($err) ?></div><?php endif; ?>
<div class="panel">
  <h2>كود استرجاع</h2>
  <p class="muted small">الكود ده بديل لينك «نسيت كلمة المرور»: بتعمله من هنا مرة واحدة، بتحفظه عندك (أو بتصوره)، ولو نسيت كلمة السر بتدخل بيه من صفحة الدخول وتكتب كلمة سر جديدة. الكود بيشتغل مرة واحدة بس، والموقع بيحفظ نسخة مشفرة منه — يعني مش هيظهرلك تاني بعد ما تقفل الصفحة دي.</p>
  <p class="small" style="margin:6px 0 14px">
    <?php if ($has): ?>
      الحالة: <b style="color:#1f7a45">فيه كود شغال</b>
      <?php if ($at): ?>· اتولد في <?= esc($at) ?><?php endif; ?>
    <?php elseif ($used): ?>
      الحالة: <b>الكود اللي كان معاك اتستخدم</b> في <?= esc($used) ?> — اعمل واحد جديد لو محتاج.
    <?php else: ?>
      الحالة: <b style="color:#a32b2b">مفيش كود شغال</b>
    <?php endif; ?>
  </p>

  <?php if ($newCode): ?>
    <div style="border:2px dashed #e3c05a;background:#fffdf5;border-radius:12px;padding:14px;margin:0 0 16px">
      <p class="muted small" style="margin:0 0 8px">الكود بتاعك — اكتبه في مكان آمن دلوقتي:</p>
      <p dir="ltr" style="margin:0;font-size:1.35rem;font-weight:800;letter-spacing:2px;color:#1b1b1b"><?= esc($newCode) ?></p>
      <p style="margin:10px 0 0"><button type="button" class="btn sm copy-code" data-copy="<?= esc($newCode) ?>">انسخ الكود</button> <span class="muted small" style="color:#1f7a45;font-weight:700;display:none" id="cp-note">تم النسخ ✓</span></p>
    </div>
  <?php endif; ?>

  <form method="post" style="display:flex;gap:10px;flex-wrap:wrap;align-items:center">
    <input type="hidden" name="csrf" value="<?= csrf() ?>">
    <input type="hidden" name="action" value="gen">
    <button class="btn primary">اعمل كود جديد<?= $has ? ' (هيلغي القديم)' : '' ?></button>
    <?php if ($has): ?>
      <span class="muted small">لو عملت كود جديد، الكود القديم بيسقط.</span>
    <?php endif; ?>
  </form>
  <?php if ($has): ?>
  <form method="post" style="margin-top:10px" onsubmit="return confirm('متأكد؟ الكود الحالي هيتلغي.')">
    <input type="hidden" name="csrf" value="<?= csrf() ?>">
    <input type="hidden" name="action" value="kill">
    <button class="btn sm">الغي الكود الحالي</button>
  </form>
  <?php endif; ?>
</div>
<script>
document.addEventListener('click', function (e) {
  var b = e.target.closest ? e.target.closest('.copy-code') : null;
  if (!b) return;
  var t = b.getAttribute('data-copy') || '';
  var note = document.getElementById('cp-note');
  function done() { if (note) { note.style.display = 'inline'; } }
  function fb() {
    var ta = document.createElement('textarea'); ta.value = t; ta.style.position = 'fixed'; ta.style.top = '-1000px';
    document.body.appendChild(ta); ta.select();
    try { document.execCommand('copy'); done(); } catch (_) {}
    ta.remove();
  }
  if (navigator.clipboard && window.isSecureContext) { navigator.clipboard.writeText(t).then(done, fb); } else { fb(); }
});
</script>
<?php require __DIR__ . '/includes/footer.php'; ?>
