<?php
// ملف اللغة: عربي / إنجليزي — كل النصوص في مكان واحد
if (!defined('LANG_LOADED')) {
  define('LANG_LOADED', 1);

  function current_lang(): string {
    $l = (string)($_COOKIE['lang'] ?? '');
    return $l === 'en' ? 'en' : 'ar';
  }
  function is_en(): bool { return current_lang() === 'en'; }
  function lang_dir(): string { return is_en() ? 'ltr' : 'rtl'; }

  // قاموس النصوص
  function lang_strings(): array {
    static $s = null;
    if ($s !== null) return $s;
    $s = [
      'ar' => [
        'nav_home' => 'الرئيسية', 'nav_offers' => 'العروض', 'nav_track' => 'تتبع الطلب', 'nav_exchange' => 'استبدال',
        'nav_cart' => 'السلة', 'menu' => 'القائمة',
        'new_products' => 'أحدث المنتجات', 'new_sub' => 'إكسسوارات، ساعات، محافظ، ذهب وبرفانات — الدفع كاش عند الاستلام أو فودافون كاش.',
        'no_products' => 'لسه مفيش منتجات مضافة. تابعنا قريب.',
        'product_count' => 'منتج', 'out_of_stock' => 'خلص', 'categories' => 'الأقسام',
        'cat_missing' => 'القسم غير موجود', 'cat_empty' => 'مفيش منتجات في القسم ده حاليًا.',
        'add_to_cart' => 'أضف للسلة', 'buy_now' => 'اطلب دلوقتي', 'price' => 'السعر',
        'description' => 'الوصف', 'reviews' => 'المراجعات', 'related' => 'منتجات تانية',
        'cart_title' => 'سلة الشراء', 'cart_empty' => 'السلة فاضية.', 'subtotal' => 'إجمالي المنتجات',
        'shipping' => 'الشحن', 'total' => 'الإجمالي', 'checkout' => 'إتمام الطلب', 'continue' => 'تسوق تاني',
        'track_title' => 'تتبع الطلب', 'exchange_title' => 'استبدال / استرجاع',
      ],
      'en' => [
        'nav_home' => 'Home', 'nav_offers' => 'Offers', 'nav_track' => 'Track order', 'nav_exchange' => 'Exchange',
        'nav_cart' => 'Cart', 'menu' => 'Menu',
        'new_products' => 'New arrivals', 'new_sub' => 'Accessories, watches, wallets, gold and perfumes — cash on delivery or Vodafone Cash.',
        'no_products' => 'No products yet. Check back soon.',
        'product_count' => 'products', 'out_of_stock' => 'Sold out', 'categories' => 'Categories',
        'cat_missing' => 'Category not found', 'cat_empty' => 'No products in this category yet.',
        'add_to_cart' => 'Add to cart', 'buy_now' => 'Order now', 'price' => 'Price',
        'description' => 'Description', 'reviews' => 'Reviews', 'related' => 'More products',
        'cart_title' => 'Your cart', 'cart_empty' => 'Your cart is empty.', 'subtotal' => 'Subtotal',
        'shipping' => 'Shipping', 'total' => 'Total', 'checkout' => 'Checkout', 'continue' => 'Continue shopping',
        'track_title' => 'Track order', 'exchange_title' => 'Exchange / Return',
      ],
    ];
    return $s;
  }

  function t(string $key): string {
    $all = lang_strings();
    $lang = current_lang();
    return $all[$lang][$key] ?? ($all['ar'][$key] ?? $key);
  }


  // حالات الطلب والاستبدال بالإنجليزي
  function slabel(string $k): string {
    if (!is_en()) return status_label($k);
    $m = ['new'=>'New','processing'=>'Processing','shipped'=>'Shipped','delivered'=>'Delivered','cancelled'=>'Cancelled'];
    return $m[$k] ?? $k;
  }
  function rlabel(string $k): string {
    if (!is_en()) return ret_status_label($k);
    $m = ['review'=>'Under review','accepted'=>'Accepted','received'=>'Item received','sent'=>'Replacement sent','rejected'=>'Rejected','cancelled'=>'Cancelled'];
    return $m[$k] ?? $k;
  }
  function snote(string $k): string {
    if (!is_en()) return status_note($k);
    $m = [
      'new' => 'We received your order and are reviewing it.',
      'processing' => 'Your order is confirmed and being prepared.',
      'shipped' => 'Your order has shipped and is on its way.',
      'delivered' => 'Your order has been delivered. Thank you.',
      'cancelled' => 'The order is cancelled.',
    ];
    return $m[$k] ?? '';
  }
  function rnote(string $k): string {
    if (!is_en()) return ret_status_note($k);
    $m = [
      'review' => 'We received your exchange request and are reviewing it.',
      'accepted' => 'Your exchange was accepted. We will collect the item soon.',
      'received' => 'We received the item and are checking it.',
      'sent' => 'The replacement has been sent to you.',
      'rejected' => 'The exchange request was rejected. See the reason below.',
      'cancelled' => 'The request was cancelled at your request.',
    ];
    return $m[$k] ?? '';
  }

  // نص مباشر: عربي وإنجليزي جنب بعض
  function L(string $ar, string $en): string { return is_en() ? $en : $ar; }

  // اسم المنتج حسب اللغة، مع الرجوع للعربي لو الإنجليزي فاضي
  function pname(array $row): string {
    if (is_en() && !empty($row['name_en'])) return (string)$row['name_en'];
    return (string)($row['name_ar'] ?? '');
  }
  function pdesc(array $row): string {
    if (is_en() && !empty($row['desc_en'])) return (string)$row['desc_en'];
    return (string)($row['desc_ar'] ?? ($row['description'] ?? ''));
  }
  // اسم صنف داخل طلب (order_items) مع الرجوع للعربي
  function item_name(array $row): string {
    if (is_en() && !empty($row['name_en'])) return (string)$row['name_en'];
    return (string)($row['name'] ?? ($row['name_ar'] ?? ''));
  }
  // اسم القسم حسب اللغة
  function cname(array $row): string {
    if (is_en() && !empty($row['name_en'])) return (string)$row['name_en'];
    return (string)($row['name_ar'] ?? '');
  }
}
