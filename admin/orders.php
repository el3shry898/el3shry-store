<?php
$active = 'orders'; $title = 'الطلبات';
require __DIR__ . '/includes/auth.php';
$a = require_admin();

function order_photo(array $f, array &$errors): ?string {
  if (($f['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) { $errors[] = 'اختار صورة الأول.'; return null; }
  if ($f['error'] !== UPLOAD_ERR_OK) { $errors[] = 'فشل رفع الصورة.'; return null; }
  if ($f['size'] > 6 * 1024 * 1024) { $errors[] = 'حجم الصورة أكبر من 6 ميجا.'; return null; }
  $ext = strtolower(pathinfo($f['name'], PATHINFO_EXTENSION));
  if (!in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true)) { $errors[] = 'الصورة لازم تكون jpg أو png أو webp.'; return null; }
  $name = 'o' . bin2hex(random_bytes(10)) . '.' . $ext;
  $dir = __DIR__ . '/../uploads';
  if (!is_dir($dir)) @mkdir($dir, 0755, true);
  if (!@move_uploaded_file($f['tmp_name'], $dir . '/' . $name)) { $errors[] = 'فشل حفظ الصورة.'; return null; }
  return $name;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'status') {
  csrf_check();
  $id = (int)($_POST['id'] ?? 0);
  if ($id) order_set_status($id, (string)($_POST['status'] ?? ''));
  header('Location: orders.php' . ($id ? '?id=' . $id : '')); exit;
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'photo') {
  csrf_check();
  $id = (int)($_POST['id'] ?? 0);
  $which = ($_POST['which'] ?? '') === 'product' ? 'product_img' : 'label_img';
  $errors = [];
  $name = order_photo($_FILES['photo'] ?? [], $errors);
  if ($name) {
    $st = db()->prepare("SELECT $which AS old FROM orders WHERE id=?"); $st->execute([$id]);
    $old = $st->fetch()['old'] ?? null;
    db()->prepare("UPDATE orders SET $which=? WHERE id=?")->execute([$name, $id]);
    if ($old && is_file(__DIR__ . '/../uploads/' . $old)) @unlink(__DIR__ . '/../uploads/' . $old);
  }
  header('Location: orders.php?id=' . $id . ($name ? '' : '&perr=1')); exit;
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'del') {
  csrf_check();
  $oid = (int)($_POST['id'] ?? 0);
  if ($oid) {
    $pdo = db();
    $st = $pdo->prepare('SELECT receipt_img FROM orders WHERE id=?'); $st->execute([$oid]);
    $rc = $st->fetch()['receipt_img'] ?? null;
    if ($rc && is_file(__DIR__ . '/../uploads/receipts/' . basename($rc))) @unlink(__DIR__ . '/../uploads/receipts/' . basename($rc));
    $pdo->prepare('DELETE FROM order_items WHERE order_id=?')->execute([$oid]);
    $pdo->prepare('DELETE FROM order_events WHERE order_id=?')->execute([$oid]);
    $pdo->prepare('DELETE FROM orders WHERE id=?')->execute([$oid]);
  }
  header('Location: orders.php'); exit;
}

$viewId = (int)($_GET['id'] ?? 0);
$order = null; $items = []; $events = [];
if ($viewId) {
  $st = db()->prepare('SELECT * FROM orders WHERE id=?'); $st->execute([$viewId]); $order = $st->fetch();
  if ($order) {
    $it = db()->prepare('SELECT * FROM order_items WHERE order_id=?'); $it->execute([$viewId]); $items = $it->fetchAll();
    $events = order_events($viewId);
  }
}
require __DIR__ . '/includes/header.php';

if ($order):
  $waLines = ['طلب جديد رقم ' . $order['code']];
  foreach ($items as $it) $waLines[] = '- ' . $it['name'] . ' × ' . (int)$it['qty'] . ' = ' . money($it['price'] * $it['qty']);
  $waLines[] = 'المنتجات: ' . money($order['total'] - (float)$order['shipping']);
  $waLines[] = 'الشحن: ' . ((float)$order['shipping'] > 0 ? money($order['shipping']) : 'مجاني');
  $waLines[] = 'الإجمالي: ' . money($order['total']);
  $waLines[] = 'الاسم: ' . $order['name'];
  $waLines[] = 'الموبايل: ' . $order['phone'];
  if (!empty($order['phone2'])) $waLines[] = 'موبايل تاني: ' . $order['phone2'];
  $waLines[] = 'المحافظة: ' . gov_name($order['governorate']);
  $waLines[] = 'العنوان: ' . $order['address'];
  if (!empty($order['extra'])) $waLines[] = 'تفاصيل زيادة: ' . $order['extra'];
  if (!empty($order['note'])) $waLines[] = 'ملاحظات: ' . $order['note'];
  $isCod = $order['pay_method'] === 'cod';
  $depA = (float)($order['deposit'] ?? 0); $dueA = (float)($order['due'] ?? 0);
  if ($isCod && $depA > 0) {
    $waLines[] = 'الدفع: كاش عند الاستلام';
    $waLines[] = 'مقدم الشحن على فودافون كاش (' . setting('vodafone') . '): ' . money($depA);
    $waLines[] = 'الباقي كاش للمندوب عند التسليم: ' . money($dueA);
  } elseif ($isCod) {
    $waLines[] = 'الدفع: كاش عند الاستلام — ' . money($dueA > 0 ? $dueA : $order['total']) . ' للمندوب، مفيش مقدم';
  } else {
    $waLines[] = 'الدفع: فودافون كاش — تحويل كامل المبلغ ' . money($order['total']) . ' على ' . setting('vodafone') . ' قبل الشحن';
  }
  if ($order['pay_method'] === 'cod' && (float)$order['deposit'] > 0) {
    $waLines[] = 'مقدم الشحن (فودافون كاش): ' . money($order['deposit']);
    $waLines[] = 'الباقي عند الاستلام: ' . money($order['due']);
  }
  $waLines[] = 'متابعة الطلب: ' . track_link($order);
  $wa = implode("\n", $waLines);
  $notify = order_notify_msg($order);
  $notifyLink = 'https://wa.me/' . wa_intl($order['phone']) . '?text=' . rawurlencode($notify);
  $cur = $order['status'];
?>
  <p><a class="btn" href="orders.php">← كل الطلبات</a></p>
  <?php if (!empty($_GET['perr'])): ?><div class="alert">الصورة مش اترفعت. اختار صورة jpg أو png أو webp أقل من 6 ميجا.</div><?php endif; ?>
  <div class="panel">
    <h2>طلب <?= esc($order['code']) ?> <span class="badge <?= esc($cur) ?>"><?= esc(status_label($cur)) ?></span></h2>
    <table class="table">
      <tr><th>العميل</th><td><?= esc($order['name']) ?></td></tr>
      <tr><th>الموبايل</th><td><a class="ulink" href="tel:<?= esc($order['phone']) ?>"><?= esc($order['phone']) ?></a> · <a class="ulink" target="_blank" rel="noopener" href="https://wa.me/<?= esc(wa_intl($order['phone'])) ?>?text=<?= rawurlencode($wa) ?>">واتساب</a></td></tr>
      <?php if (!empty($order['phone2'])): ?>
      <tr><th>موبايل تاني</th><td><a class="ulink" href="tel:<?= esc($order['phone2']) ?>"><?= esc($order['phone2']) ?></a></td></tr>
      <?php endif; ?>
      <tr><th>المحافظة</th><td><?= esc(gov_name($order['governorate'])) ?></td></tr>
      <tr><th>العنوان</th><td><?= esc($order['address']) ?></td></tr>
      <tr><th>تفاصيل زيادة</th><td><b><?= $order['extra'] ? nl2br(esc($order['extra'])) : '—' ?></b></td></tr>
      <tr><th>ملاحظات</th><td><?= esc($order['note'] ?: '—') ?></td></tr>
      <tr><th>الشحن</th><td><?= (float)$order['shipping'] > 0 ? money($order['shipping']) : 'مجاني' ?></td></tr>
      <?php if (!empty($order['receipt_img'])): ?>
      <tr><th>إيصال التحويل</th><td><a href="order-receipt.php?id=<?= (int)$order['id'] ?>" target="_blank" rel="noopener"><img src="order-receipt.php?id=<?= (int)$order['id'] ?>" alt="إيصال التحويل" style="width:88px;height:88px;object-fit:cover;border-radius:8px;border:1px solid #e6e2d8"></a> <span class="muted small">اضغط للتكبير</span></td></tr>
      <?php endif; ?>
      <tr><th>الدفع</th><td><?php if ($order['pay_method'] === 'vodafone'): ?>فودافون كاش — كامل المبلغ <b><?= money($order['total']) ?></b> على <b><?= esc(setting('vodafone')) ?></b><?php elseif ((float)($order['deposit'] ?? 0) > 0): ?>كاش عند الاستلام — مقدم الشحن <b><?= money($order['deposit']) ?></b> على فودافون كاش <b><?= esc(setting('vodafone')) ?></b>، والباقي <b><?= money($order['due']) ?></b> للمندوب<?php else: ?>كاش عند الاستلام — <b><?= money($order['total']) ?></b> للمندوب، مفيش مقدم<?php endif; ?></td></tr>
      <?php if ($order['pay_method'] === 'cod' && (float)$order['deposit'] > 0): ?>
        <tr><th>مقدم الشحن (فودافون كاش)</th><td><b><?= money($order['deposit']) ?></b></td></tr>
        <tr><th>الباقي عند الاستلام</th><td><b><?= money($order['due']) ?></b></td></tr>
      <?php endif; ?>
      <tr><th>التاريخ</th><td><?= esc($order['created_at']) ?></td></tr>
      <tr><th>رابط التتبع</th><td><a class="ulink" target="_blank" rel="noopener" href="<?= esc(track_link($order)) ?>"><?= esc(track_link($order)) ?></a></td></tr>
    </table>
    <table class="table" style="margin-top:14px">
      <thead><tr><th>المنتج</th><th>السعر</th><th>الكمية</th><th>الإجمالي</th></tr></thead>
      <tbody>
        <?php foreach ($items as $it): ?>
          <tr><td><?= esc($it['name']) ?></td><td><?= money($it['price']) ?></td><td><?= (int)$it['qty'] ?></td><td><?= money($it['price'] * $it['qty']) ?></td></tr>
        <?php endforeach; ?>
      </tbody>
    </table>
    <p class="cart-total"><span>الإجمالي: <b><?= money($order['total']) ?></b></span></p>
    <p><a class="btn primary" target="_blank" rel="noopener" href="<?= esc(wa_link($wa)) ?>">ابعت الطلب ده على واتساب</a></p>
    <form method="post" class="inline">
      <input type="hidden" name="csrf" value="<?= csrf() ?>">
      <input type="hidden" name="action" value="status">
      <input type="hidden" name="id" value="<?= (int)$order['id'] ?>">
      <select name="status">
        <?php foreach (ORDER_STATUSES as $k => $label): ?><option value="<?= esc($k) ?>" <?= $cur === $k ? 'selected' : '' ?>><?= esc($label) ?></option><?php endforeach; ?>
      </select>
      <button class="btn primary">تحديث الحالة</button>
    </form>
    <div class="note-box" style="margin-top:12px">
      <b>إشعار العميل على واتساب</b>
      <p style="margin:6px 0 10px">بعد ما تغيّر الحالة، ابعت للعميل رسالة واتساب فيها رقم الطلب والحالة الجديدة ولينك التتبع. الرسالة بتتبعت من واتساب بتاعك.</p>
      <a class="btn primary" target="_blank" rel="noopener" href="<?= esc($notifyLink) ?>">إشعار العميل على واتساب</a>
      <p class="muted small" style="margin:8px 0 0"><?= esc(status_label($cur)) ?> · <?= esc($order['phone']) ?> → <?= esc(wa_intl($order['phone'])) ?></p>
    </div>
    <form method="post" class="inline" onsubmit="return confirm('متأكد من حذف الطلب؟')">
      <input type="hidden" name="csrf" value="<?= csrf() ?>">
      <input type="hidden" name="action" value="del">
      <input type="hidden" name="id" value="<?= (int)$order['id'] ?>">
      <button class="btn sm danger">حذف الطلب</button>
    </form>
  </div>

  <div class="panel">
    <h2>متابعة الطلب</h2>
    <ul class="tl">
      <?php
      if (!$events) $events = [['status' => 'processing', 'created_at' => $order['created_at']]];
      $lastIdx = count($events) - 1;
      foreach ($events as $i => $ev): ?>
        <li class="on <?= $i === $lastIdx ? 'now' : '' ?>">
          <div class="tl-t"><?= esc(status_label($ev['status'])) ?></div>
          <div class="tl-d"><?= esc(fmt_dt($ev['created_at'])) ?></div>
        </li>
      <?php endforeach; ?>
    </ul>
    <?php if ($cur === 'processing'): ?>
      <p class="muted small">الصور بتظهر للعميل بعد ما تحوّل الحالة لـ "تم الشحن".</p>
    <?php endif; ?>
    <div class="photos" style="grid-template-columns:1fr 1fr">
      <figure>
        <?php if (!empty($order['label_img'])): ?>
          <a href="uploads/<?= esc(rawurlencode($order['label_img'])) ?>" target="_blank" rel="noopener"><img src="uploads/<?= esc(rawurlencode($order['label_img'])) ?>" alt="صورة بوليصة الشحن"></a>
        <?php endif; ?>
        <figcaption>صورة بوليصة الشحن<?= empty($order['label_img']) ? ' — لسه مرفوعة' : '' ?></figcaption>
      </figure>
      <figure>
        <?php if (!empty($order['product_img'])): ?>
          <a href="uploads/<?= esc(rawurlencode($order['product_img'])) ?>" target="_blank" rel="noopener"><img src="uploads/<?= esc(rawurlencode($order['product_img'])) ?>" alt="صورة المنتج قبل الشحن"></a>
        <?php endif; ?>
        <figcaption>صورة المنتج قبل الشحن<?= empty($order['product_img']) ? ' — لسه مرفوعة' : '' ?></figcaption>
      </figure>
    </div>
    <form method="post" enctype="multipart/form-data" style="margin-top:14px">
      <input type="hidden" name="csrf" value="<?= csrf() ?>">
      <input type="hidden" name="action" value="photo">
      <input type="hidden" name="id" value="<?= (int)$order['id'] ?>">
      <label>صورة بوليصة الشحن<input type="file" name="photo" accept="image/*" required></label>
      <input type="hidden" name="which" value="label">
      <button class="btn primary">ارفع صورة البوليصة</button>
    </form>
    <form method="post" enctype="multipart/form-data" style="margin-top:10px">
      <input type="hidden" name="csrf" value="<?= csrf() ?>">
      <input type="hidden" name="action" value="photo">
      <input type="hidden" name="id" value="<?= (int)$order['id'] ?>">
      <label>صورة المنتج قبل الشحن<input type="file" name="photo" accept="image/*" required></label>
      <input type="hidden" name="which" value="product">
      <button class="btn primary">ارفع صورة المنتج</button>
    </form>
  </div>
<?php else:
  $rows = db()->query('SELECT * FROM orders ORDER BY id DESC LIMIT 200')->fetchAll();
?>
  <div class="panel">
    <p style="margin:0 0 10px"><a class="btn sm" href="orders-export.php">تصدير الطلبات (CSV)</a> <span class="muted small">نسخة كاملة من كل الطلبات تفتحها على إكسل.</span></p>
    <?php if (!$rows): ?>
      <p class="muted">لسه مفيش طلبات.</p>
    <?php else: ?>
    <table class="table cards">
      <thead><tr><th>رقم الطلب</th><th>العميل</th><th>الموبايل</th><th>تفاصيل زيادة</th><th>المحافظة</th><th>الإجمالي</th><th>الدفع</th><th>الحالة</th><th>التاريخ</th><th></th></tr></thead>
      <tbody>
      <?php foreach ($rows as $o): ?>
        <tr>
          <td data-label="رقم الطلب"><?= esc($o['code']) ?></td>
          <td data-label="العميل"><?= esc($o['name']) ?></td>
          <td data-label="الموبايل"><?= esc($o['phone']) ?><?php if (!empty($o['phone2'])): ?><br><span class="muted small"><?= esc($o['phone2']) ?></span><?php endif; ?></td>
          <td data-label="تفاصيل زيادة" style="max-width:220px"><?= !empty($o['extra']) ? nl2br(esc($o['extra'])) : '<span class="muted">—</span>' ?></td>
          <td data-label="المحافظة"><?= esc(gov_name($o['governorate'])) ?></td>
          <td data-label="الإجمالي"><?= money($o['total']) ?></td>
          <td data-label="الدفع"><?= $o['pay_method'] === 'vodafone' ? 'فودافون' : 'كاش' ?><?php if (!empty($o['receipt_img'])): ?> <span class="badge" style="background:#eef7f0;color:#1f7a45">إيصال ✓</span><?php endif; ?><?php if ($o['pay_method'] === 'cod' && (float)$o['deposit'] > 0): ?><br><span class="muted small">مقدم <?= money($o['deposit']) ?> · باقي <?= money($o['due']) ?></span><?php endif; ?></td>
          <td data-label="الحالة"><span class="badge <?= esc($o['status']) ?>"><?= esc(status_label($o['status'])) ?></span></td>
          <td data-label="التاريخ" class="muted small"><?= esc(date('d/m H:i', strtotime($o['created_at']))) ?></td>
          <td class="cell-actions"><a class="btn sm" href="orders.php?id=<?= (int)$o['id'] ?>">عرض</a>
            <a class="btn sm" target="_blank" rel="noopener" href="https://wa.me/<?= esc(wa_intl($o['phone'])) ?>?text=<?= rawurlencode(order_notify_msg($o)) ?>">واتساب</a></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
    <?php endif; ?>
  </div>
<?php endif; ?>
<?php require __DIR__ . '/includes/footer.php'; ?>
