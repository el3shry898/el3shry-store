<?php
// صفحة حالة الطلب للعميل — بتتفتح بلينك توكِن طويل عشوائي (مش قابل للتخمين)
// بتعرض: الحالة، شريط التقدّم بأربع خطوات ووقت كل خطوة، التايم لاين، وملاحظة المتجر.
// مفيش أي بيانات شخصية (لا اسم ولا عنوان ولا موبايل) — الأصناف والحالة بس.
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/lang.php';
start_session();

$tok = trim((string)($_GET['t'] ?? ''));
$order = null; $items = []; $events = [];
if ($tok !== '' && preg_match('/^[a-f0-9]{16,40}$/i', $tok)) {
  try {
    $st = db()->prepare('SELECT * FROM orders WHERE stoken=? LIMIT 1');
    $st->execute([$tok]);
    $order = $st->fetch() ?: null;
  } catch (Throwable $e) { $order = null; }
}
if ($order) {
  $it = db()->prepare('SELECT * FROM order_items WHERE order_id=? ORDER BY id');
  $it->execute([(int)$order['id']]);
  $items = $it->fetchAll();
  $events = order_events((int)$order['id'], true);
  if (!$events) $events = [['status' => (string)$order['status'], 'created_at' => $order['created_at'], 'note' => null]];
}

$pageTitle = L('حالة الطلب', 'Order status');
$ogDesc = L('تابع حالة طلبك خطوة بخطوة.', 'Follow your order step by step.');
$ogImage = base_url() . 'img/mark-gold.png';
require __DIR__ . '/includes/header.php';

$STEPS = ['new' => 'اتأكد', 'processing' => 'اتحضّر', 'shipped' => 'اتشحن', 'delivered' => 'اتسلم'];
$times = []; $notes = [];
foreach ($events as $ev) {
  $s = (string)$ev['status'];
  if (!isset($times[$s])) $times[$s] = (string)$ev['created_at'];
  if (!empty($ev['note']) && !isset($notes[$s])) $notes[$s] = (string)$ev['note'];
}
$cur = $order ? (string)$order['status'] : '';
$curRank = status_rank($cur);
$lastEvent = $events ? (string)end($events)['created_at'] : '';
// وقت بالعربي (ص/م) للعميل
$ar_dt = function (?string $d): string {
  if (!$d) return '';
  $t = strtotime($d);
  if (!$t) return '';
  return date('d/m/Y', $t) . ' · ' . date('g:i', $t) . ' ' . (date('G', $t) < 12 ? 'ص' : 'م');
};
$total = 0.0;
foreach ($items as $it) $total += ((float)$it['price'] * (int)$it['qty']);
?>
<style>
.st-panel{background:#fff;border:1px solid var(--line);border-radius:var(--radius,16px);box-shadow:var(--shadow,0 10px 30px rgba(17,17,17,.07));padding:22px;margin:0 0 16px}
.st-head{display:flex;align-items:center;gap:10px;flex-wrap:wrap;margin:0 0 6px}
.st-new{display:inline-flex;align-items:center;gap:6px;background:#eef8ee;color:#1d6b1d;border:1px solid #cfe8cf;border-radius:999px;padding:4px 12px;font-weight:800;font-size:.82rem}
.st-new i{width:9px;height:9px;border-radius:50%;background:#22c55e;display:inline-block}
.st-meta{color:var(--muted,#6f6b63);font-size:.9rem;margin:0 0 18px}
.st-meta b{color:var(--ink,#111)}
.steps{position:relative;display:flex;justify-content:space-between;padding:6px 0 0;margin:6px 0 4px}
.steps .track{position:absolute;top:26px;right:8%;left:8%;height:4px;background:#efeae0;border-radius:2px}
.steps .fill{position:absolute;top:26px;right:8%;height:4px;background:var(--accent,#c9a227);border-radius:2px}
.step{position:relative;z-index:1;flex:1;text-align:center;padding:0 4px}
.step .dot{width:44px;height:44px;border-radius:50%;display:grid;place-items:center;margin:0 auto 8px;background:#fff;border:3px solid #e9e3d6;color:#bdb6a6;font-weight:800;font-size:1.05rem}
.step.done .dot{background:var(--accent,#c9a227);border-color:var(--accent,#c9a227);color:#111}
.step.now .dot{background:#111;border-color:var(--accent,#c9a227);color:#fff;box-shadow:0 0 0 6px rgba(201,162,39,.16)}
.step b{display:block;font-size:.95rem}
.step i{display:block;font-style:normal;color:var(--muted,#6f6b63);font-size:.8rem;margin-top:2px;white-space:nowrap}
.step.next b,.step.next i{color:#a9a29a}
.st-note{background:var(--accent-soft,#fbf3da);border:1px solid #ecd9a0;border-radius:12px;padding:10px 12px;margin:8px 0 0;font-size:.92rem}
.st-note b{display:block;font-size:.78rem;color:var(--accent-ink,#8a6a12);margin-bottom:2px}
.st-cancel{background:#fdecec;border:1px solid #f3c9c9;color:#a11d1d;border-radius:12px;padding:12px 14px;font-size:.95rem;margin:0 0 14px}
.st-items{width:100%;border-collapse:collapse}
.st-items th,.st-items td{padding:10px 8px;border-bottom:1px solid var(--line,#e9e3d6);text-align:start}
.st-items th{font-size:.85rem;color:var(--muted,#6f6b63);font-weight:700}
.st-total{display:flex;justify-content:space-between;gap:10px;font-weight:800;padding:12px 8px 0}
.st-tl{list-style:none;margin:18px 0 0;padding:0;position:relative}
.st-tl:before{content:'';position:absolute;right:7px;top:8px;bottom:26px;width:2px;background:#efeae0}
.st-tl li{position:relative;padding:0 34px 18px 0;margin-right:8px}
.st-tl li:last-child{padding-bottom:0}
.st-tl .p{position:absolute;right:-9px;top:6px;width:16px;height:16px;border-radius:50%;background:var(--accent,#c9a227);border:3px solid #fff;box-shadow:0 0 0 1px #efeae0}
.st-tl .t{font-weight:800}
.st-tl .d{color:var(--muted,#6f6b63);font-size:.85rem}
@media (max-width:520px){
  .st-panel{padding:16px}
  .step .dot{width:36px;height:36px;font-size:.95rem}
  .step b{font-size:.8rem}
  .step i{font-size:.68rem}
  .steps .track,.steps .fill{top:22px}
}
</style>

<h1 class="page-title"><?= esc(L('حالة الطلب', 'Order status')) ?></h1>

<?php if (!$order): ?>
  <div class="st-panel">
    <h2 style="margin:0 0 8px">اللينك مش صحيح</h2>
    <p class="muted" style="margin:0">اللينك ده مش بيوصل لطلب. اتأكد إنك نسخته كامل من رسالة المتجر، أو كلّمنا على واتساب وابعتلنا رقم الطلب.</p>
    <p style="margin:14px 0 0"><a class="btn" href="track.php">تتبع الطلب برقم الطلب</a></p>
  </div>
<?php else: ?>
  <?php if ($cur === 'cancelled'): ?>
    <div class="st-cancel"><b>الطلب ملغي.</b> <?= esc((string)($order['cancel_reason'] ?? 'لو محتاج تعرف السبب، كلّمنا على واتساب.')) ?><?php if (!empty($order['cancel_note'])): ?> — <?= esc((string)$order['cancel_note']) ?><?php endif; ?></div>
  <?php endif; ?>

  <div class="st-panel">
    <div class="st-head">
      <span class="badge <?= esc($cur) ?>"><?= esc(status_label($cur)) ?></span>
      <span class="st-new" id="stNew" style="display:none"><i></i> فيه تحديث جديد</span>
    </div>
    <p class="st-meta">رقم الطلب <b><?= esc((string)$order['code']) ?></b><?php if ($lastEvent !== ''): ?> · آخر تحديث <b><?= esc($ar_dt($lastEvent)) ?></b><?php endif; ?></p>

    <?php if ($cur !== 'cancelled'): ?>
    <?php
      $doneCount = 0;
      foreach ($STEPS as $k => $lbl) { if (isset($times[$k])) $doneCount++; }
      $fillPct = max(0, min(100, ($doneCount - 1) * (56 / 3)));
      if ($curRank >= 0) $fillPct = min(100, $curRank * (56 / 3));
    ?>
    <div class="steps">
      <div class="track"></div><div class="fill" style="width:<?= (int)round($fillPct) ?>%"></div>
      <?php $i = 0; foreach ($STEPS as $k => $lbl): $i++; $rk = status_rank($k);
        $cls = ($curRank > $rk) ? 'done' : (($curRank === $rk) ? 'now' : 'next'); ?>
        <div class="step <?= $cls ?>">
          <div class="dot"><?= ($curRank > $rk) ? '✓' : $i ?></div>
          <b><?= esc($lbl) ?></b>
          <?php if (isset($times[$k])): $tk = strtotime($times[$k]); ?>
            <i><?= esc(date('d/m', $tk) . ' · ' . date('g:i', $tk) . ' ' . (date('G', $tk) < 12 ? 'ص' : 'م')) ?></i>
          <?php else: ?><i>—</i><?php endif; ?>
        </div>
      <?php endforeach; ?>
    </div>
    <?php endif; ?>

    <ul class="st-tl">
      <?php $rev = array_reverse($events); foreach ($rev as $ev): ?>
        <li>
          <span class="p"></span>
          <div class="t"><?= esc(status_label((string)$ev['status'])) ?></div>
          <div class="d"><?= esc($ar_dt((string)$ev['created_at'])) ?></div>
          <?php if (!empty($ev['note'])): ?>
            <div class="st-note"><b>ملاحظة من المتجر</b><?= esc((string)$ev['note']) ?></div>
          <?php elseif ((string)$ev['status'] === 'cancelled' && !empty($ev['reason'])): ?>
            <div class="st-note" style="background:#fdf3f3;border-color:#f0d5d5"><b style="color:#a11d1d">سبب الإلغاء</b><?= esc((string)$ev['reason']) ?></div>
          <?php endif; ?>
        </li>
      <?php endforeach; ?>
    </ul>
  </div>

  <div class="st-panel">
    <h2 style="margin:0 0 10px">أصناف الطلب</h2>
    <?php if (!$items): ?>
      <p class="muted" style="margin:0">مفيش أصناف مسجلة على الطلب.</p>
    <?php else: ?>
      <table class="st-items">
        <thead><tr><th>الصنف</th><th>الكمية</th><th>السعر</th></tr></thead>
        <tbody>
        <?php foreach ($items as $it): ?>
          <tr>
            <td><?= esc((string)$it['name']) ?></td>
            <td><?= (int)$it['qty'] ?></td>
            <td><?= money((float)$it['price'] * (int)$it['qty']) ?></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
      <div class="st-total"><span>إجمالي الطلب</span><span><?= money($total) ?></span></div>
    <?php endif; ?>
  </div>

  <p class="muted small" style="margin:0">اللينك ده بيعرض حالة الطلب وأصنافه بس — مفيش فيه عنوان ولا رقم موبايل. لو محتاج تعدّل حاجة في الطلب، كلّمنا على واتساب.</p>

  <script>
  (function(){
    var last = <?= json_encode($lastEvent) ?>;
    var key = 'stseen_' + <?= json_encode((string)$order['code']) ?>;
    if (!last) return;
    try {
      var prev = localStorage.getItem(key);
      if (prev && last > prev) document.getElementById('stNew').style.display = '';
      localStorage.setItem(key, last);
    } catch (e) {}
  })();
  </script>
<?php endif; ?>
<?php require __DIR__ . '/includes/footer.php'; ?>
