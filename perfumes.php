<?php
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/lang.php';
$pageTitle = 'برفانات';

function pf_cat(string $slug) {
  $st = db()->prepare('SELECT * FROM categories WHERE slug=? AND is_active=1'); $st->execute([$slug]);
  return $st->fetch() ?: null;
}
function pf_products(?array $cat): array {
  if (!$cat) return [];
  $st = db()->prepare('SELECT * FROM products WHERE is_active=1 AND (category_id=? OR id IN (SELECT product_id FROM product_categories WHERE category_id=?)) ORDER BY id DESC LIMIT 24');
  $st->execute([$cat['id'], $cat['id']]);
  return $st->fetchAll();
}
$readyCat = pf_cat('perfumes');
$mixCat   = pf_cat('perfume-mix');
$ready    = pf_products($readyCat);
$mix      = pf_products($mixCat);
require __DIR__ . '/includes/header.php';
?>
<style>
.pf-head{display:flex;flex-direction:column;gap:6px;margin:0 0 14px}
.pf-tabs{display:flex;gap:8px;flex-wrap:wrap;margin:0 0 18px}
.pf-tab{border:1px solid var(--line);background:#fff;color:var(--ink);font:inherit;font-weight:700;font-size:.95rem;
  padding:10px 18px;border-radius:999px;cursor:pointer;transition:.15s}
.pf-tab:hover{border-color:var(--accent)}
.pf-tab.on{background:var(--brand);color:#fff;border-color:var(--brand)}
.pf-panel[hidden]{display:none}
.pf-note{background:#fff;border:1px solid var(--line);border-radius:var(--radius);padding:18px;box-shadow:var(--shadow)}
.pf-steps{display:grid;grid-template-columns:repeat(3,1fr);gap:12px;margin:14px 0 0}
.pf-step{background:#fbf8f0;border:1px solid #f0e6cd;border-radius:12px;padding:12px}
.pf-step b{display:block;color:var(--accent-ink);margin:0 0 4px}
.pf-step span{font-size:.9rem;color:var(--muted)}
@media (max-width:640px){.pf-steps{grid-template-columns:1fr}}
</style>
<div class="pf-head">
  <h1 class="page-title" style="margin:0">برفانات</h1>
  <p class="muted small" style="margin:0">برفانات جاهزة أصلية، وبرفانات تركيب بتعملها على مزاجك — وتيسترات تجربها قبل ما تطلب.</p>
</div>

<div class="pf-tabs" role="tablist">
  <button type="button" class="pf-tab on" data-panel="ready" role="tab" aria-selected="true">برفانات جاهزة</button>
  <button type="button" class="pf-tab" data-panel="mix" role="tab" aria-selected="false">برفانات تركيب</button>
</div>

<section class="pf-panel" id="pf-ready">
  <?php if ($ready): ?>
    <p class="muted small"><?= count($ready) ?> برفان متاح</p>
    <div class="grid">
      <?php foreach ($ready as $p): ?>
        <a class="card product" href="product.php?id=<?= (int)$p['id'] ?>">
          <img src="<?= esc(product_image($p['image'])) ?>" alt="<?= esc(pname($p)) ?>">
          <div class="p-body"><b><?= esc(pname($p)) ?></b><span class="price"><?= money($p['price']) ?></span></div>
        </a>
      <?php endforeach; ?>
    </div>
  <?php else: ?>
    <div class="pf-note">
      <b>لسه مفيش برفانات جاهزة متنزلة.</b>
      <p class="muted small" style="margin:6px 0 12px">أول ما نضيف البرفانات الجاهزة (الاسم، الحجم، والسعر) هتظهر هنا كلها بصورها.</p>
      <a class="btn primary" target="_blank" rel="noopener" href="<?= esc(wa_link('عايز أعرف البرفانات الجاهزة المتاحة')) ?>">اسأل عن المتاح على واتساب</a>
    </div>
  <?php endif; ?>
</section>

<section class="pf-panel" id="pf-mix" hidden>
  <?php if ($mix): ?>
    <div class="grid" style="margin:0 0 16px">
      <?php foreach ($mix as $p): ?>
        <a class="card product" href="product.php?id=<?= (int)$p['id'] ?>">
          <img src="<?= esc(product_image($p['image'])) ?>" alt="<?= esc(pname($p)) ?>">
          <div class="p-body"><b><?= esc(pname($p)) ?></b><span class="price"><?= money($p['price']) ?></span></div>
        </a>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
  <div class="pf-note">
    <b style="font-size:1.05rem">برفانات تركيب — على مزاجك</b>
    <p class="muted small" style="margin:6px 0 0">تختار الخلطة اللي بتحبها، وإحنا نعملها لك بتركيزك المفضل. مش متأكد؟ اطلب تيستر صغير الأول، تجربه، وبعدها تطلب الحجم الكبير.</p>
    <div class="pf-steps">
      <div class="pf-step"><b>١. اختار الخلطة</b><span>عود، مسك، موف، فانيليا، فراولة، أو خلطة تجمع أكتر من نوتة.</span></div>
      <div class="pf-step"><b>٢. اختار الحجم</b><span>تيستر صغير للتجربة، أو حجم أكبر للاستخدام اليومي.</span></div>
      <div class="pf-step"><b>٣. اطلب على واتساب</b><span>تقول لنا الخلطة والحجم، ونتفق على التفاصيل والدفع.</span></div>
    </div>
    <p style="margin:16px 0 0">
      <a class="btn primary" target="_blank" rel="noopener" href="<?= esc(wa_link('عايز أطلب برفان تركيب — الخلطة: ... والحجم: ...')) ?>">اطلب برفان تركيب على واتساب</a>
      <a class="btn" style="margin-inline-start:8px" target="_blank" rel="noopener" href="<?= esc(wa_link('عايز أطلب تيستر برفان تركيب')) ?>">عايز تيستر الأول</a>
    </p>
  </div>
</section>

<script>
document.querySelectorAll('.pf-tab').forEach(function (t) {
  t.addEventListener('click', function () {
    document.querySelectorAll('.pf-tab').forEach(function (x) { x.classList.remove('on'); x.setAttribute('aria-selected', 'false'); });
    t.classList.add('on'); t.setAttribute('aria-selected', 'true');
    document.querySelectorAll('.pf-panel').forEach(function (p) { p.hidden = (p.id !== 'pf-' + t.dataset.panel); });
  });
});
</script>
<?php require __DIR__ . '/includes/footer.php'; ?>
