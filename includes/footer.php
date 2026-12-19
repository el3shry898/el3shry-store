</main>
<footer class="site-footer">
  <div class="wrap foot">
    <div>
      <b><?= esc(setting('store_name', 'El3shry Store')) ?></b>
      <p class="muted">موبايلات وإكسسوارات — توصيل لكل المحافظات.</p>
    </div>
    <div>
      <p>واتساب: <a href="<?= esc(wa_link('مرحبًا، عايز أستفسر عن منتج')) ?>" target="_blank" rel="noopener"><?= esc(setting('whatsapp', '201016324674')) ?></a></p>
      <p>فودافون كاش: <b><?= esc(setting('vodafone', '01016324674')) ?></b></p>
    </div>
  </div>
  <div class="wrap muted small">© <?= date('Y') ?> <?= esc(setting('store_name', 'El3shry Store')) ?></div>
</footer>
<script src="js/app.js"></script>
</body>
</html>
