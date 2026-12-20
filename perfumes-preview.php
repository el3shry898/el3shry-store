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
$pfSizeKeys = ['p16' => '16 مل', 'p30' => '30 مل', 'p50' => '50 مل', 'p70' => '70 مل', 'p100' => '100 مل', 't5' => 'تيستر 5 مل', 't10' => 'تيستر 10 مل'];
$pfMixes = [];
try {
  $pfMixes = db()->query('SELECT * FROM perfume_mixes WHERE is_active=1 ORDER BY sort, id')->fetchAll();
} catch (Throwable $e) { $pfMixes = []; }
$mixDone = null; $mixErr = ''; $customErr = ''; $customVal = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && (string)($_POST['pf_action'] ?? '') === 'mix') {
  $mid  = (int)($_POST['mix_id'] ?? 0);
  $size = trim((string)($_POST['size'] ?? ''));
  $qty  = max(1, min(5, (int)($_POST['qty'] ?? 1)));
  $row = null;
  foreach ($pfMixes as $m) { if ((int)$m['id'] === $mid) { $row = $m; break; } }
  if (!$row) $mixErr = 'اختار الخلطة الأول.';
  elseif (!isset($pfSizeKeys[$size]) || $row[$size] === null) $mixErr = 'اختار الحجم أو التيستر المتاح للخلطة دي.';
  else {
    cart_add_custom('برفان تركيب — ' . $row['name'], (float)$row[$size], $qty, ['mix' => (string)$row['name'], 'size' => $pfSizeKeys[$size]]);
    header('Location: cart-preview.php'); exit;
  }
}
// خلطة كتبها العميل بنفسه: بتتضاف للسلة من غير سعر، والأدمن هو اللي يحدد السعر
if ($_SERVER['REQUEST_METHOD'] === 'POST' && (string)($_POST['pf_action'] ?? '') === 'custom') {
  $customVal = trim((string)($_POST['custom_mix'] ?? ''));
  $csize = trim((string)($_POST['custom_size'] ?? ''));
  $cqty  = max(1, min(5, (int)($_POST['custom_qty'] ?? 1)));
  if (mb_strlen($customVal) < 3) $customErr = 'اكتب الخلطة اللي عايزها (٣ حروف على الأقل).';
  elseif (!isset($pfSizeKeys[$csize])) $customErr = 'اختار الحجم أو التيستر.';
  else {
    cart_add_custom('برفان تركيب — ' . $customVal, 0.0, $cqty, ['mix' => $customVal, 'size' => $pfSizeKeys[$csize], 'pending' => 1]);
    header('Location: cart-preview.php'); exit;
  }
}
$mixOpen = ($mixDone || $mixErr !== '' || $customErr !== '');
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
.pf-mix-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(190px,1fr));gap:14px;margin:0 0 18px}
.pf-mixcard{text-align:right;border:1px solid var(--line);background:#fff;border-radius:var(--radius);padding:10px;cursor:pointer;font:inherit;box-shadow:var(--shadow);transition:.15s}
.pf-mixcard:hover{border-color:var(--accent)}
.pf-mixcard.on{border-color:var(--brand);box-shadow:0 0 0 2px var(--brand) inset}
.pf-mixcard img{width:100%;height:130px;object-fit:cover;border-radius:10px;display:block;margin:0 0 8px;background:#f6f2e8}
.pf-mixcard b{display:block;font-size:1rem}
.pf-mixcard .muted{display:block;margin:2px 0 6px}
.pf-mixcard .price{color:var(--accent-ink);font-weight:700}
.pf-order{display:grid;gap:14px}
.pf-order label{display:block;font-weight:700;margin:0 0 6px;font-size:.95rem}
.pf-order select{width:100%;padding:11px 12px;border:1px solid var(--line);border-radius:12px;font:inherit;background:#fff}
.pf-chips{display:flex;flex-wrap:wrap;gap:8px}
.pf-chip{position:relative;display:inline-block}
.pf-chip input{position:absolute;opacity:0;pointer-events:none}
.pf-chip span{display:inline-flex;flex-direction:column;align-items:center;border:1px solid var(--line);border-radius:14px;padding:8px 14px;background:#fff;cursor:pointer;font-weight:700;font-size:.95rem;min-width:82px}
.pf-chip span i{font-style:normal;font-weight:600;font-size:.82rem;color:var(--muted);margin-top:2px}
.pf-chip input:checked+span{background:var(--brand);color:#fff;border-color:var(--brand)}
.pf-chip input:checked+span i{color:#f3e6bf}
.pf-chip.tester span{border-style:dashed}
.pf-chip.tester input:checked+span{border-style:solid}
.pf-row{display:grid;grid-template-columns:1fr 170px;gap:14px;align-items:end}
.pf-done{background:#f2f9f2;border:1px solid #cfe8cf;border-radius:var(--radius);padding:16px;margin:0 0 16px}
.pf-done ul{margin:8px 0 0;padding-inline-start:20px}
.pf-err{background:#fdf2f2;border:1px solid #f3d0d0;color:#8f1d1d;border-radius:12px;padding:10px 12px;margin:0 0 12px}
@media (max-width:640px){.pf-row{grid-template-columns:1fr}.pf-mix-grid{grid-template-columns:repeat(auto-fill,minmax(150px,1fr))}}
</style>
<div class="pf-head">
  <h1 class="page-title" style="margin:0">برفانات</h1>
  <p class="muted small" style="margin:0">برفانات جاهزة أصلية، وبرفانات تركيب بتعملها على مزاجك — وتيسترات تجربها قبل ما تطلب.</p>
</div>

<div class="pf-tabs" role="tablist">
  <button type="button" class="pf-tab<?= $mixOpen ? '' : ' on' ?>" data-panel="ready" role="tab" aria-selected="<?= $mixOpen ? 'false' : 'true' ?>">برفانات جاهزة</button>
  <button type="button" class="pf-tab<?= $mixOpen ? ' on' : '' ?>" data-panel="mix" role="tab" aria-selected="<?= $mixOpen ? 'true' : 'false' ?>">برفانات تركيب</button>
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

<section class="pf-panel" id="pf-mix"<?= $mixOpen ? '' : ' hidden' ?>>
  <?php if ($mixErr !== ''): ?><div class="pf-err"><?= esc($mixErr) ?></div><?php endif; ?>
  <?php if ($customErr !== ''): ?><div class="pf-err"><?= esc($customErr) ?></div><?php endif; ?>


  <?php if (!$pfMixes): ?>
    <div class="pf-note">
      <b>لسه مفيش خلطات متاحة.</b>
      <p class="muted small" style="margin:6px 0 12px">أول ما تتضاف الخلطات بأسعارها في الأدمن هتظهر هنا، والزبون يختار ويطلب من الموقع.</p>
      <a class="btn primary" target="_blank" rel="noopener" href="<?= esc(wa_link('عايز أعرف الخلطات المتاحة')) ?>">اسأل عن الخلطات على واتساب</a>
    </div>
  <?php else: ?>
    <div class="pf-note" style="margin:0 0 18px">
      <b style="font-size:1.05rem">برفانات تركيب — على مزاجك</b>
      <p class="muted small" style="margin:6px 0 0">اختار الخلطة، بعدها اختار الحجم أو التيستر، والسعر يظهر لوحده. التيستر للتجربة قبل ما تطلب الحجم الكبير.</p>
    </div>
    <div class="pf-mix-grid">
      <?php foreach ($pfMixes as $m): ?>
        <?php
          $pfP = [];
          foreach ($pfSizeKeys as $k => $lbl) { if ($m[$k] !== null) $pfP[$k] = ['label' => $lbl, 'price' => (float)$m[$k]]; }
          if (!$pfP) continue;
          $pfBottles = [];
          foreach ($pfP as $pk => $pv) { if ($pk !== 't5' && $pk !== 't10') $pfBottles[] = $pv['price']; }
          $pfMin = $pfBottles ? min($pfBottles) : min(array_map(function ($x) { return $x['price']; }, $pfP));
        ?>
        <button type="button" class="pf-mixcard" data-id="<?= (int)$m['id'] ?>" data-name="<?= esc($m['name']) ?>" data-prices="<?= esc(json_encode($pfP, JSON_UNESCAPED_UNICODE)) ?>">
          <img src="<?= esc(!empty($m['image']) && is_file(__DIR__ . '/uploads/' . $m['image']) ? 'uploads/' . rawurlencode($m['image']) : 'img/placeholder.svg') ?>" alt="<?= esc($m['name']) ?>">
          <b><?= esc($m['name']) ?></b>
          <?php if (!empty($m['notes'])): ?><span class="muted small"><?= esc($m['notes']) ?></span><?php endif; ?>
          <span class="price">من <?= money($pfMin) ?></span>
        </button>
      <?php endforeach; ?>
    </div>

    <form class="pf-note pf-order" method="post" action="#pf-mix" id="pf-form">
      <input type="hidden" name="pf_action" value="mix">
      <input type="hidden" name="mix_id" id="pf-mix-id" value="0">
      <input type="hidden" name="size" id="pf-size" value="">
      <div>
        <b style="font-size:1.05rem" id="pf-sel">اختار الخلطة من فوق</b>
        <p class="muted small" style="margin:6px 0 0" id="pf-hint">اضغط على الخلطة اللي عايزها، وبعدها هتظهر لك الأحجام وأسعارها.</p>
      </div>
      <div id="pf-chips" class="pf-chips"></div>
      <div class="pf-row">
        <div>
          <label for="pf-qty">الكمية</label>
          <select id="pf-qty" name="qty">
            <?php for ($i = 1; $i <= 5; $i++): ?><option value="<?= $i ?>"><?= $i ?></option><?php endfor; ?>
          </select>
        </div>
        <div>
          <button class="btn primary" id="pf-submit" style="width:100%" disabled>اطلب الآن</button>
        </div>
      </div>
    </form>
  <?php endif; ?>

  <div class="pf-note" id="pf-custom" style="margin:18px 0 0">
    <b style="font-size:1.05rem">مش لاقي خلطتك؟ اكتبها بنفسك</b>
    <p class="muted small" style="margin:6px 0 0">اكتب الخلطة اللي عايزها بكلامك واختار الحجم أو التيستر. مفيش سعر هنا — بنجهّزها وبنحدد سعرها ونبعتهولك، وبعدها تقدر تدفع.</p>
    <form method="post" action="#pf-mix" style="display:grid;gap:14px;margin-top:14px">
      <input type="hidden" name="pf_action" value="custom">
      <div>
        <label for="pf-custom-mix">الخلطة اللي عايزها</label>
        <input id="pf-custom-mix" name="custom_mix" maxlength="80" value="<?= esc($customVal) ?>" placeholder="مثال: خلطة عود ومسك، حلو وثقيل" style="width:100%;padding:11px 12px;border:1px solid var(--line);border-radius:12px;font:inherit;background:#fff">
      </div>
      <div>
        <label>الحجم أو التيستر</label>
        <div class="pf-chips">
          <?php $cf = true; foreach ($pfSizeKeys as $k => $lbl): ?>
            <label class="pf-chip<?= ($k === 't5' || $k === 't10') ? ' tester' : '' ?>">
              <input type="radio" name="custom_size" value="<?= esc($k) ?>"<?= $cf ? ' checked' : '' ?>>
              <span><?= esc($lbl) ?></span>
            </label>
          <?php $cf = false; endforeach; ?>
        </div>
      </div>
      <div class="pf-row">
        <div>
          <label for="pf-custom-qty">الكمية</label>
          <select id="pf-custom-qty" name="custom_qty">
            <?php for ($ci = 1; $ci <= 5; $ci++): ?><option value="<?= $ci ?>"><?= $ci ?></option><?php endfor; ?>
          </select>
        </div>
        <div><button class="btn primary" style="width:100%">أضفها للطلب</button></div>
      </div>
    </form>
  </div>
</section>

<script>
(function () {
  var cards = document.querySelectorAll('.pf-mixcard');
  if (!cards.length) return;
  var chips = document.getElementById('pf-chips');
  var mixId = document.getElementById('pf-mix-id');
  var sizeEl = document.getElementById('pf-size');
  var sel = document.getElementById('pf-sel');
  var hint = document.getElementById('pf-hint');
  var btn = document.getElementById('pf-submit');
  cards.forEach(function (c) {
    c.addEventListener('click', function () {
      cards.forEach(function (x) { x.classList.remove('on'); });
      c.classList.add('on');
      mixId.value = c.getAttribute('data-id');
      sel.textContent = c.getAttribute('data-name');
      hint.textContent = 'اختار الحجم أو التيستر:';
      var prices = JSON.parse(c.getAttribute('data-prices'));
      chips.innerHTML = '';
      sizeEl.value = '';
      btn.disabled = true;
      var first = true;
      Object.keys(prices).forEach(function (k) {
        var d = prices[k];
        var lab = document.createElement('label');
        lab.className = 'pf-chip' + (k.charAt(0) === 't' ? ' tester' : '');
        lab.innerHTML = '<input type="radio" name="size_pick" value="' + k + '"><span>' + d.label + '<i>' + Number(d.price).toFixed(2) + ' ج.م</i></span>';
        var inp = lab.querySelector('input');
        inp.addEventListener('change', function () { sizeEl.value = k; btn.disabled = false; });
        chips.appendChild(lab);
        if (first) { inp.checked = true; sizeEl.value = k; btn.disabled = false; first = false; }
      });
    });
  });
})();
</script>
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
