<?php
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/functions.php';
start_session();
$pageTitle = 'استبدال / استرجاع';
$errors = []; $old = ['name' => '', 'phone' => '', 'code' => '', 'product' => '', 'reason' => ''];
$okNo = trim($_GET['ok'] ?? '');
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  csrf_check();
  foreach ($old as $k => $v) $old[$k] = trim($_POST[$k] ?? '');
  if (mb_strlen($old['name']) < 3) $errors[] = 'اكتب الاسم بالكامل.';
  $ph = norm_phone($old['phone']);
  if (strlen($ph) < 10) $errors[] = 'رقم الموبايل مش صح.';
  if ($old['code'] === '') $errors[] = 'اكتب رقم الطلب.';
  if ($old['product'] === '') $errors[] = 'اكتب اسم المنتج.';
  if (mb_strlen($old['reason']) < 10) $errors[] = 'اكتب سبب الاستبدال بتفصيل أكتر.';
  $order = null;
  if (!$errors) {
    $st = db()->prepare('SELECT * FROM orders WHERE code=?'); $st->execute([strtoupper($old['code'])]);
    $order = $st->fetch();
    if (!$order || norm_phone($order['phone']) !== $ph) {
      $order = null;
      $errors[] = 'مفيش طلب بالكود والرقم دول. راجع رقم الطلب والموبايل اللي طلبت بيه.';
    }
  }
  $saved = [];
  if (!$errors) {
    $files = $_FILES['photos'] ?? null;
    $cnt = 0;
    if ($files && isset($files['name']) && is_array($files['name'])) {
      for ($i = 0; $i < count($files['name']); $i++) {
        if (($files['error'][$i] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) continue;
        if ($files['error'][$i] !== UPLOAD_ERR_OK) { $errors[] = 'فشل رفع الصور، جرّب تاني.'; break; }
        if ($files['size'][$i] > 6 * 1024 * 1024) { $errors[] = 'كل صورة لازم تكون أقل من 6 ميجا.'; break; }
        $ext = strtolower(pathinfo($files['name'][$i], PATHINFO_EXTENSION));
        if (!in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true)) { $errors[] = 'الصور لازم تكون jpg أو png أو webp.'; break; }
        $cnt++;
        if ($cnt > 4) { $errors[] = 'أقصى عدد صور 4.'; break; }
        $name = 'ret_' . bin2hex(random_bytes(8)) . '.' . $ext;
        $dir = __DIR__ . '/uploads/returns';
        if (!is_dir($dir)) { @mkdir($dir, 0755, true); }
        if (!is_file($dir . '/.htaccess')) { @file_put_contents($dir . '/.htaccess', "Require all denied\nDeny from all\n"); }
        if (!@move_uploaded_file($files['tmp_name'][$i], $dir . '/' . $name)) { $errors[] = 'فشل حفظ الصور.'; break; }
        $saved[] = $name;
      }
    }
    if (!$errors && count($saved) < 1) $errors[] = 'لازم ترفع صورة واحدة على الأقل للمنتج.';
  }
  if ($errors) {
    foreach ($saved as $s) @unlink(__DIR__ . '/uploads/returns/' . $s);
  } else {
    $reqNo = 'R' . date('ymd') . strtoupper(bin2hex(random_bytes(2)));
    db()->prepare('INSERT INTO return_requests (req_no, order_id, code, name, phone, product, reason, images) VALUES (?,?,?,?,?,?,?,?)')
      ->execute([$reqNo, $order['id'], $order['code'], $old['name'], $old['phone'], $old['product'], $old['reason'], json_encode($saved, JSON_UNESCAPED_UNICODE)]);
    header('Location: exchange.php?ok=' . urlencode($reqNo)); exit;
  }
}
require __DIR__ . '/includes/header.php';
if ($okNo !== ''):
  $st = db()->prepare('SELECT * FROM return_requests WHERE req_no=?'); $st->execute([$okNo]); $req = $st->fetch();
  if (!$req): ?><p class="muted">الطلب مش موجود.</p><?php else: ?>
  <h1 class="page-title">تم إرسال طلب الاستبدال ✅</h1>
  <div class="panel">
    <div class="ordercode">رقم الطلب: <b><?= esc($req['req_no']) ?></b></div>
    <p class="muted small">احفظ الرقم ده للمتابعة.</p>
    <p>وصلنا طلبك لاستبدال <b><?= esc($req['product']) ?></b> الخاص بالطلب <b><?= esc($req['code']) ?></b>، وهراجع الصور وأرد عليك على واتساب في أقرب وقت.</p>
    <a class="btn primary" target="_blank" rel="noopener" href="<?= esc(wa_link('طلب استبدال رقم ' . $req['req_no'] . ' — طلب ' . $req['code'] . ' — المنتج: ' . $req['product'])) ?>">كلّمنا على واتساب</a>
    <p class="muted small" style="margin-top:12px">الخطوة الجاية: ابعتلنا رسالة واتساب فيها رقم الطلب ده عشان نكمل معاك.</p>
  </div>
  <?php endif; ?>
<?php else: ?>
<h1 class="page-title">استبدال / استرجاع</h1>
<div class="panel">
  <p class="muted small">الاستبدال متاح خلال 14 يوم من استلام الطلب. املأ البيانات وارفع صور المنتج، وهنرد عليك على واتساب.</p>
  <?php if ($errors): ?>
    <div class="note-box" style="border-color:#f0c0c0;background:#fdf3f3">
      <?php foreach ($errors as $e): ?><p style="margin:4px 0"><?= esc($e) ?></p><?php endforeach; ?>
    </div>
  <?php endif; ?>
  <form method="post" enctype="multipart/form-data">
    <input type="hidden" name="csrf" value="<?= csrf() ?>">
    <label>الاسم بالكامل<input name="name" value="<?= esc($old['name']) ?>" required></label>
    <label>رقم الموبايل<input name="phone" value="<?= esc($old['phone']) ?>" inputmode="tel" placeholder="01xxxxxxxxx" required></label>
    <label>رقم الطلب<input name="code" value="<?= esc($old['code']) ?>" placeholder="E26121..." required></label>
    <label>اسم المنتج<input name="product" value="<?= esc($old['product']) ?>" required></label>
    <label>سبب الاستبدال<textarea name="reason" rows="4" required placeholder="اكتب المشكلة بالتفصيل"><?= esc($old['reason']) ?></textarea></label>
    <label>صور المنتج (من 1 لـ 4 صور، jpg/png/webp، أقصى 6 ميجا للصورة)<input type="file" name="photos[]" accept="image/*" multiple required></label>
    <button class="btn primary">إرسال طلب الاستبدال</button>
  </form>
</div>
<?php endif; ?>
<?php require __DIR__ . '/includes/footer.php'; ?>
