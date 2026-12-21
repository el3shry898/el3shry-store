<?php
// مانيفست المتجر — بيتقدم من PHP عشان نوع المحتوى يبقى مظبوط (application/manifest+json)
header('Content-Type: application/manifest+json; charset=utf-8');
header('Cache-Control: public, max-age=3600');
$m = [
  'id' => '/',
  'name' => 'العشري ستور — El3shry Store',
  'short_name' => 'العشري ستور',
  'description' => 'ساعات، إكسسوارات، ذهب، محافظ وشنط — الدفع كاش عند الاستلام أو فودافون كاش، وشحن لكل محافظات مصر.',
  'lang' => 'ar',
  'dir' => 'rtl',
  'start_url' => '/',
  'scope' => '/',
  'display' => 'standalone',
  'background_color' => '#fbfaf7',
  'theme_color' => '#111111',
  'icons' => [
    ['src' => '/img/pwa-192.png', 'sizes' => '192x192', 'type' => 'image/png', 'purpose' => 'any'],
    ['src' => '/img/pwa-512.png', 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'any'],
    ['src' => '/img/pwa-512-maskable.png', 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'maskable'],
  ],
];
echo json_encode($m, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
