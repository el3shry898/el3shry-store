<?php
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/lang.php';
start_session();
$id = (int)($_GET['id'] ?? 0);
$isAdmin = !empty($_SESSION['admin']);
$st = db()->prepare('SELECT p.*, c.name_ar AS cat_name, c.name_en AS cat_name_en, c.slug AS cat_slug FROM products p JOIN categories c ON c.id=p.category_id WHERE p.id=?');
$st->execute([$id]); $p = $st->fetch();
// المنتج المخفي بيتشاف للإدارة بس (معاينة قبل النشر)
if ($p && !$p['is_active'] && !$isAdmin) { $p = null; }
$gallery = [];
if ($p) {
  if (!empty($p['image'])) $gallery[] = $p['image'];
  $g = db()->prepare('SELECT image FROM product_images WHERE product_id=? ORDER BY sort, id');
  $g->execute([$p['id']]);
  foreach ($g->fetchAll() as $row) {
    if ($row['image'] && !in_array($row['image'], $gallery, true)) $gallery[] = $row['image'];
  }
}
$pageTitle = $p ? pname($p) : L('المنتج غير موجود','Product not found');
$rvErrors = []; $rvDone = !empty($_GET['rv']);
$reviews = []; $rvAvg = 0; $rvCount = 0;
if ($p && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['review_submit'])) {
  csrf_check();
  $rname = trim((string)($_POST['r_name'] ?? ''));
  $remail = trim((string)($_POST['r_email'] ?? ''));
  $rrating = (int)($_POST['r_rating'] ?? 0);
  $rcomment = trim((string)($_POST['r_comment'] ?? ''));
  $honey = trim((string)($_POST['r_website'] ?? ''));
  $rip = substr((string)($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45);
  $recent = db()->prepare('SELECT COUNT(*) c FROM product_reviews WHERE ip=? AND created_at > DATE_SUB(NOW(), INTERVAL 1 HOUR)');
  $recent->execute([$rip]); $rc = (int)$recent->fetch()['c'];
  if ($honey !== '') { $rvErrors[] = L('مش عارفين نسجل التقييم، جرّب تاني.', 'We could not save the review, try again.'); }
  if ($rc >= 3) $rvErrors[] = L('وصلنا منك تقييمات كتير في وقت قصير. استنى شوية وجرب تاني.', 'Too many reviews from you in a short time. Wait a bit and try again.');
  if (mb_strlen($rname) < 2) $rvErrors[] = L('اكتب اسمك.', 'Write your name.');
  if ($rrating < 1 || $rrating > 5) $rvErrors[] = L('اختار عدد النجوم من 1 لـ 5.', 'Choose a star rating from 1 to 5.');
  if (mb_strlen($rcomment) < 5) $rvErrors[] = L('اكتب تقييمك في سطرين.', 'Write your review in a line or two.');
  if ($remail !== '' && !filter_var($remail, FILTER_VALIDATE_EMAIL)) $rvErrors[] = L('الإيميل مش صح.', 'The email is not valid.');
  if (!$rvErrors) {
    db()->prepare('INSERT INTO product_reviews (product_id,name,email,rating,comment,ip) VALUES (?,?,?,?,?,?)')
      ->execute([(int)$p['id'], $rname, $remail !== '' ? $remail : null, $rrating, $rcomment, $rip]);
    header('Location: product.php?id=' . (int)$p['id'] . '&rv=1#reviews'); exit;
  }
}
if ($p) {
  $rvSt = db()->prepare("SELECT * FROM product_reviews WHERE product_id=? AND status='approved' ORDER BY id DESC LIMIT 30");
  $rvSt->execute([(int)$p['id']]); $reviews = $rvSt->fetchAll();
  $rvCount = count($reviews);
  if ($rvCount) { $sum = 0; foreach ($reviews as $rr) $sum += (int)$rr['rating']; $rvAvg = round($sum / $rvCount, 1); }
}

if ($p) {
  $__op0 = offer_price_of($p);
  $__unit0 = ($__op0 !== null && (($_GET['o'] ?? '') === '1')) ? $__op0 : (float)$p['price'];
  $ogTitle = pname($p) . ' — ' . money($__unit0) . ' | El3shry Store';
  $ogDesc = trim(strip_tags(pdesc($p)));
  if ($ogDesc === '') $ogDesc = pname($p) . L(' بسعر ',' from El3shry Store at ') . money($__unit0) . L(' من El3shry Store — الدفع كاش عند الاستلام أو فودافون كاش.', ' at El3shry Store — cash on delivery or Vodafone Cash.');
  if (mb_strlen($ogDesc) > 180) $ogDesc = mb_substr($ogDesc, 0, 177) . '…';
  $ogImage = !empty($p['image']) ? base_url() . 'uploads/' . rawurlencode($p['image']) : '';
}
require __DIR__ . '/includes/header.php';
if (!$p) { http_response_code(404); echo '<p class="muted">' . esc(L('المنتج ده مش متاح.', 'This product is not available.')) . '</p>'; require __DIR__ . '/includes/footer.php'; exit; }
$mainImg = $gallery ? $gallery[0] : null;
?>
<a class="crumb" href="category.php?slug=<?= esc($p['cat_slug']) ?>">← <?= esc(is_en() && !empty($p['cat_name_en']) ? $p['cat_name_en'] : $p['cat_name']) ?></a>
<?php foreach (product_extra_cats((int)$p['id']) as $xc): ?>
<a class="crumb" href="category.php?slug=<?= esc($xc['slug']) ?>">· <?= esc(is_en() && !empty($xc['name_en']) ? $xc['name_en'] : $xc['name_ar']) ?></a>
<?php endforeach; ?>
<?php if (!$p['is_active']): ?><div class="preview-note"><?= esc(L('معاينة إدارية: المنتج ده مخفي عن المتجر لحد ما تحبه.', 'Admin preview: this product is hidden from the store until you publish it.')) ?></div><?php endif; ?>
<div class="product-page">
  <div class="p-img">
    <a id="pimglink" class="p-img-link" href="<?= esc(product_image($mainImg)) ?>" target="_blank" rel="noopener" title="<?= esc(L('اعرض الصورة بالحجم الكامل', 'Open the full-size photo')) ?>"><img id="pimg" src="<?= esc(product_image($mainImg)) ?>" alt="<?= esc(pname($p)) ?>"></a>
    <?php if (count($gallery) > 1): ?>
    <div class="thumbs">
      <?php foreach ($gallery as $i => $gi): $u = product_image($gi); ?>
        <button type="button" class="thumb<?= $i === 0 ? ' on' : '' ?>" data-src="<?= esc($u) ?>" aria-label="<?= esc(L('صورة', 'Image')) ?> <?= $i + 1 ?>"><img src="<?= esc($u) ?>" alt=""></button>
      <?php endforeach; ?>
    </div>
    <script>
    (function () {
      var thumbs = document.querySelectorAll('.thumb');
      for (var i = 0; i < thumbs.length; i++) {
        thumbs[i].addEventListener('click', function () {
          document.getElementById('pimg').src = this.getAttribute('data-src');
          var lk = document.getElementById('pimglink');
          if (lk) lk.href = this.getAttribute('data-src');
          for (var j = 0; j < thumbs.length; j++) { thumbs[j].className = 'thumb'; }
          this.className = 'thumb on';
        });
      }
    })();
    </script>
    <?php endif; ?>
  </div>
  <div class="p-info">
    <h1><?= esc(pname($p)) ?></h1>
    <?php if (!empty($p['sku'])): ?><p class="sku"><?= esc(L('كود المنتج','Product code')) ?>: <?= esc($p['sku']) ?></p><?php endif; ?>
    <?php $op = offer_price_of($p); $showOffer = $op !== null && (($_GET['o'] ?? '') === '1');
          $unit = $showOffer ? $op : (float)$p['price']; $struck = old_price_of($p); ?>
    <?php if (!empty($p['is_offer'])): ?><p class="offer-line"><?= esc($showOffer ? L('سعر العرض', 'Offer price') : L('عرض', 'Offer')) ?></p><?php endif; ?>
    <p class="price big"><?= money($unit) ?><?php if ($struck && ($showOffer || $op === null)): ?> <span class="old-price"><?= money($struck) ?></span><?php endif; ?></p>
    <p><?= nl2br(esc(pdesc($p))) ?></p>
    <?php $__stock = (int)($p['stock'] ?? 1); ?>
    <?php if ($__stock <= 0): ?>
      <p class="price big" style="margin:6px 0"><span class="badge" style="background:#f4f4f4;color:#6b6b6b;font-size:1rem"><?= esc(t('out_of_stock')) ?></span></p>
      <p class="muted small"><?= esc(L('القطعة دي خلصت. شوف باقي المنتجات في نفس القسم أو كلّمنا على واتساب لو عايز قطعة زيها.','This piece is sold out. Browse the rest of the category or message us on WhatsApp if you want a similar one.')) ?></p>
    <?php else: ?>
    <form method="post" action="cart.php" class="add-form">
      <input type="hidden" name="csrf" value="<?= csrf() ?>">
      <input type="hidden" name="action" value="add">
      <input type="hidden" name="id" value="<?= (int)$p['id'] ?>">
      <input type="hidden" name="price" value="<?= number_format((float)$unit, 2, '.', '') ?>">
      <label><?= esc(L('الكمية', 'Quantity')) ?> <input type="number" name="qty" value="1" min="1" max="<?= max(1, $__stock) ?>"></label>
      <button class="btn primary"><?= esc(t('add_to_cart')) ?></button>
    </form>
    <?php endif; ?>

    <?php $__purl = base_url() . 'product.php?id=' . (int)$p['id']; $__ptxt = pname($p) . ' — ' . money($unit) . L(' من El3shry Store: ', ' from El3shry Store: ') . $__purl; ?>
    <div class="share-row">
      <a class="btn ghost" target="_blank" rel="noopener" href="https://wa.me/?text=<?= rawurlencode($__ptxt) ?>"><?= esc(L('شارك المنتج على واتساب', 'Share the product on WhatsApp')) ?></a>
      <button class="btn ghost" type="button" onclick="var b=this;var t=<?= esc(json_encode($__purl, JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE)) ?>;if(navigator.clipboard){navigator.clipboard.writeText(t);}b.innerText=<?= esc(json_encode(L('اتنسخ ✓', 'Copied ✓'))) ?>;"><?= esc(L('انسخ اللينك', 'Copy the link')) ?></button>
    </div>
    <a class="btn ghost" target="_blank" rel="noopener" href="<?= esc(wa_link(L('مرحبًا، عايز أستفسر عن: ','Hello, I would like to ask about: ') . pname($p))) ?>"><?= esc(L('اسأل على واتساب', 'Ask on WhatsApp')) ?></a>
    <p class="muted small"><?= esc(L('الدفع كاش عند الاستلام أو فودافون كاش على ', 'Cash on delivery, or Vodafone Cash to ')) ?><?= esc(setting('vodafone')) ?>.</p>
  </div>
</div>

<div class="panel" id="reviews">
  <h2><?= esc(L('تقييمات العملاء', 'Customer reviews')) ?><?php if ($rvCount): ?> <span class="muted small">(<?= $rvCount ?> <?= esc(L('تقييم', 'reviews')) ?> · <?= esc(L('متوسط', 'average')) ?> <?= number_format($rvAvg, 1) ?> <?= esc(L('من 5', 'of 5')) ?>)</span><?php endif; ?></h2>
  <?php if ($rvDone): ?><div class="note-box" style="background:#eef7f0"><b><?= esc(L('شكرًا! تقييمك وصلنا وهينشر بعد المراجعة.', 'Thank you. We received your review and it will publish after we check it.')) ?></b></div><?php endif; ?>
  <?php if ($rvErrors): ?><div class="alert"><?php foreach ($rvErrors as $e): ?><div><?= esc($e) ?></div><?php endforeach; ?></div><?php endif; ?>
  <?php if ($reviews): ?>
    <div class="rev-list">
      <?php foreach ($reviews as $rr): ?>
        <div class="rev">
          <p style="margin:0 0 4px"><b><?= esc($rr['name']) ?></b> <span class="badge"><?= str_repeat('★', (int)$rr['rating']) . str_repeat('☆', 5 - (int)$rr['rating']) ?></span></p>
          <p class="muted small" style="margin:0 0 6px"><?= esc(date('d/m/Y', strtotime($rr['created_at']))) ?></p>
          <p style="margin:0"><?= nl2br(esc($rr['comment'])) ?></p>
        </div>
      <?php endforeach; ?>
    </div>
  <?php else: ?>
    <p class="muted small"><?= esc(L('لسه مفيش تقييمات على المنتج ده. كن أول واحد يقيّمه.', 'No reviews on this product yet. Be the first to review it.')) ?></p>
  <?php endif; ?>

  <h3 style="margin-top:16px"><?= esc(L('اكتب تقييمك', 'Write your review')) ?></h3>
  <form method="post" action="product.php?id=<?= (int)$p['id'] ?>#reviews" class="review-form">
    <input type="hidden" name="csrf" value="<?= csrf() ?>">
    <input type="hidden" name="review_submit" value="1">
    <div style="position:absolute;width:1px;height:1px;padding:0;margin:-1px;overflow:hidden;clip:rect(0,0,0,0);border:0" aria-hidden="true"><label><?= esc(L('موقعك', 'Your website')) ?><input name="r_website" tabindex="-1" autocomplete="off"></label></div>
    <label><?= esc(L('اسمك', 'Your name')) ?><input name="r_name" required maxlength="80"></label>
    <label><?= esc(L('إيميلك (اختياري — مش بينشر)', 'Your email (optional, not published)')) ?><input name="r_email" type="email" maxlength="120"></label>
    <label><?= esc(L('تقييمك', 'Your rating')) ?>
      <select name="r_rating" required>
        <option value="5">★★★★★ <?= esc(L('ممتاز', 'Excellent')) ?></option>
        <option value="4">★★★★ <?= esc(L('جيد جدًا', 'Very good')) ?></option>
        <option value="3">★★★ <?= esc(L('مقبول', 'Fair')) ?></option>
        <option value="2">★★ <?= esc(L('ضعيف', 'Poor')) ?></option>
        <option value="1">★ <?= esc(L('سيء', 'Bad')) ?></option>
      </select>
    </label>
    <label><?= esc(L('تعليقك', 'Your comment')) ?><textarea name="r_comment" rows="3" required maxlength="1000"></textarea></label>
    <button class="btn primary"><?= esc(L('ابعت التقييم', 'Send the review')) ?></button>
    <p class="muted small"><?= esc(L('التقييم بيظهر على الموقع بعد ما نراجعه.', 'Reviews appear on the site after we check them.')) ?></p>
  </form>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
