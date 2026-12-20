</main>
<?php $__wa = wa_num(); ?>
<footer class="site-footer">
  <div class="wrap">
    <div class="f-brand">
      <a class="f-logo" href="index.php"><img class="logo" src="img/mark-gold.png?v=2" alt="El3shry Store"><span><?= esc(setting('store_name', 'El3shry Store')) ?></span></a>
      <div class="f-tag"><?= esc(L('ساعات، إكسسوارات، ذهب، محافظ، رفايف — الدفع كاش عند الاستلام أو فودافون كاش', 'Watches, accessories, gold, wallets and bags — cash on delivery or Vodafone Cash')) ?></div>
    </div>
    <div class="f-links">
      <a href="index.php"><?= esc(L('الرئيسية', 'Home')) ?></a><span class="muted">·</span>
      <a href="offers.php"><?= esc(L('العروض', 'Offers')) ?></a><span class="muted">·</span>
      <a href="index.php#products"><?= esc(L('المنتجات', 'Products')) ?></a><span class="muted">·</span>
      <a href="about.php"><?= esc(L('من نحن', 'About us')) ?></a><span class="muted">·</span>
      <a href="contact.php"><?= esc(L('اتصل بنا', 'Contact us')) ?></a>
    </div>
    <div class="f-chips">
      <div class="f-chip"><span class="f-ic">✓</span><span><b><?= esc(L('كاش عند الاستلام', 'Cash on delivery')) ?></b><i><?= esc(L('أو فودافون كاش', 'or Vodafone Cash')) ?></i></span></div>
      <div class="f-chip"><span class="f-ic">⚡</span><span><b><?= esc(L('شحن لكل المحافظات', 'Shipping to every governorate')) ?></b><i><?= count(GOVS) ?> <?= esc(L('محافظة', 'governorates')) ?></i></span></div>
      <div class="f-chip"><span class="f-ic">★</span><span><b><?= esc(L('شحن مجاني فوق ', 'Free shipping above ')) ?><?= esc(number_format(free_ship_threshold(), 0)) ?><?= esc(L(' ج.م', ' EGP')) ?></b><i><?= esc(L('على إجمالي المنتجات', 'on the products total')) ?></i></span></div>
    </div>
    <div class="f-soc">
      <a href="https://wa.me/<?= esc($__wa) ?>" target="_blank" rel="noopener" aria-label="واتساب" title="واتساب"><svg viewBox="0 0 24 24" width="16" height="16" fill="currentColor"><path d="M20.5 3.5A11 11 0 0 0 3.6 17.3L2 22l4.8-1.6A11 11 0 1 0 20.5 3.5zM12 20a8 8 0 0 1-4.1-1.1l-.3-.2-2.8.9.9-2.7-.2-.3A8 8 0 1 1 12 20zm4.5-5.9c-.2-.1-1.4-.7-1.6-.8s-.4-.1-.5.1-.6.8-.7 1-.3.2-.5.1a6.5 6.5 0 0 1-1.9-1.2 7.2 7.2 0 0 1-1.3-1.7c-.1-.2 0-.3.1-.4l.4-.5.2-.4v-.4l-.7-1.7c-.2-.4-.4-.4-.5-.4h-.5a1 1 0 0 0-.7.3 2.9 2.9 0 0 0-.9 2.2 5 5 0 0 0 1 2.7 11.4 11.4 0 0 0 4.4 3.9c1.6.6 2.2.7 3 .6a2.6 2.6 0 0 0 1.7-1.2 2.1 2.1 0 0 0 .1-1.2c0-.1-.2-.2-.4-.3z"/></svg></a>
      <a href="https://www.tiktok.com/@el3shry_store" target="_blank" rel="noopener" aria-label="تيك توك" title="تيك توك"><svg viewBox="0 0 24 24" width="16" height="16" fill="currentColor"><path d="M16.5 3h-2.7v11.4a2.6 2.6 0 1 1-2.1-2.5V9.1a5.4 5.4 0 1 0 4.8 5.4V8.6a5.6 5.6 0 0 0 3.3 1.1V7a3.3 3.3 0 0 1-3.3-3.3z"/></svg></a>
      <a href="https://www.instagram.com/el3shry_store1" target="_blank" rel="noopener" aria-label="إنستجرام" title="إنستجرام"><svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="3" y="3" width="18" height="18" rx="5"/><circle cx="12" cy="12" r="4"/><circle cx="17" cy="7" r="1" fill="currentColor" stroke="none"/></svg></a>
    </div>
    <div class="f-contact">
      <a href="https://wa.me/<?= esc($__wa) ?>" target="_blank" rel="noopener"><?= esc(L('واتساب ', 'WhatsApp ')) ?><?= esc(wa_display()) ?></a>
      <span>|</span><span><?= esc(L('مواعيد الرد: يوميًا 10 ص – 12 م', 'Replies daily, 10 am to 12 midnight')) ?></span>
    </div>
    <div class="f-pol">
      <a href="shipping.php"><?= esc(L('الشحن والتوصيل', 'Shipping and delivery')) ?></a><span>·</span>
      <a href="returns.php"><?= esc(L('الاستبدال والاسترجاع', 'Exchange and returns')) ?></a><span>·</span>
      <a href="privacy.php"><?= esc(L('سياسة الخصوصية', 'Privacy policy')) ?></a>
    </div>
    <div class="f-btm">© <?= date('Y') ?> <?= esc(setting('store_name', 'El3shry Store')) ?> — <?= esc(L('كل الحقوق محفوظة', 'All rights reserved')) ?></div>
  </div>
</footer>
<script src="js/app.js?v=20261220a"></script>
</body>
</html>
