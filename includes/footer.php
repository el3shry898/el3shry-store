</main>
<?php $__wa = wa_num(); ?>
<footer class="site-footer">
  <div class="wrap">
    <div class="f-brand">
      <a class="f-logo" href="index.php"><img class="logo" src="img/mark-gold.png?v=2" alt="El3shry Store"><span><?= esc(setting('store_name', 'El3shry Store')) ?></span></a>
      <div class="f-tag">ساعات، إكسسوارات، ذهب، محافظ، رفايف — الدفع كاش عند الاستلام أو فودافون كاش</div>
    </div>
    <div class="f-links">
      <a href="index.php">الرئيسية</a><span class="muted">·</span>
      <a href="offers.php">العروض</a><span class="muted">·</span>
      <a href="index.php#products">المنتجات</a><span class="muted">·</span>
      <a href="about.php">من نحن</a><span class="muted">·</span>
      <a href="contact.php">اتصل بنا</a>
    </div>
    <div class="f-chips">
      <div class="f-chip"><span class="f-ic">✓</span><span><b>كاش عند الاستلام</b><i>أو فودافون كاش</i></span></div>
      <div class="f-chip"><span class="f-ic">⚡</span><span><b>شحن لكل المحافظات</b><i><?= count(GOVS) ?> محافظة</i></span></div>
      <div class="f-chip"><span class="f-ic">★</span><span><b>شحن مجاني فوق <?= esc(number_format(free_ship_threshold(), 0)) ?> ج.م</b><i>على إجمالي المنتجات</i></span></div>
    </div>
    <div class="f-soc">
      <a href="https://wa.me/<?= esc($__wa) ?>" target="_blank" rel="noopener" aria-label="واتساب" title="واتساب"><svg viewBox="0 0 24 24" width="16" height="16" fill="currentColor"><path d="M20.5 3.5A11 11 0 0 0 3.6 17.3L2 22l4.8-1.6A11 11 0 1 0 20.5 3.5zM12 20a8 8 0 0 1-4.1-1.1l-.3-.2-2.8.9.9-2.7-.2-.3A8 8 0 1 1 12 20zm4.5-5.9c-.2-.1-1.4-.7-1.6-.8s-.4-.1-.5.1-.6.8-.7 1-.3.2-.5.1a6.5 6.5 0 0 1-1.9-1.2 7.2 7.2 0 0 1-1.3-1.7c-.1-.2 0-.3.1-.4l.4-.5.2-.4v-.4l-.7-1.7c-.2-.4-.4-.4-.5-.4h-.5a1 1 0 0 0-.7.3 2.9 2.9 0 0 0-.9 2.2 5 5 0 0 0 1 2.7 11.4 11.4 0 0 0 4.4 3.9c1.6.6 2.2.7 3 .6a2.6 2.6 0 0 0 1.7-1.2 2.1 2.1 0 0 0 .1-1.2c0-.1-.2-.2-.4-.3z"/></svg></a>
      <a href="https://www.tiktok.com/@el3shry_store" target="_blank" rel="noopener" aria-label="تيك توك" title="تيك توك"><svg viewBox="0 0 24 24" width="16" height="16" fill="currentColor"><path d="M16.5 3h-2.7v11.4a2.6 2.6 0 1 1-2.1-2.5V9.1a5.4 5.4 0 1 0 4.8 5.4V8.6a5.6 5.6 0 0 0 3.3 1.1V7a3.3 3.3 0 0 1-3.3-3.3z"/></svg></a>
      <a href="https://www.instagram.com/el3shry_store1" target="_blank" rel="noopener" aria-label="إنستجرام" title="إنستجرام"><svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="3" y="3" width="18" height="18" rx="5"/><circle cx="12" cy="12" r="4"/><circle cx="17" cy="7" r="1" fill="currentColor" stroke="none"/></svg></a>
    </div>
    <div class="f-contact">
      <a href="https://wa.me/<?= esc($__wa) ?>" target="_blank" rel="noopener">واتساب <?= esc(wa_display()) ?></a>
      <span>|</span><span>مواعيد الرد: يوميًا 10 ص – 12 م</span>
    </div>
    <div class="f-pol">
      <a href="shipping.php">الشحن والتوصيل</a><span>·</span>
      <a href="returns.php">الاستبدال والاسترجاع</a><span>·</span>
      <a href="privacy.php">سياسة الخصوصية</a>
    </div>
    <div class="f-btm">© <?= date('Y') ?> <?= esc(setting('store_name', 'El3shry Store')) ?> — كل الحقوق محفوظة</div>
  </div>
</footer>
<script src="js/app.js"></script>
</body>
</html>
