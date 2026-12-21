<?php
// مانيفست لوحة الإدارة — نوع محتوى مظبوط من PHP
header('Content-Type: application/manifest+json; charset=utf-8');
header('Cache-Control: public, max-age=3600');
$m = [
  'id' => '/admin/',
  'name' => 'لوحة إدارة العشري ستور',
  'short_name' => 'إدارة العشري',
  'description' => 'لوحة تحكم متجر المهندس محمد العشري: الطلبات، المبيعات، الشحن، الكاش والمنتجات.',
  'lang' => 'ar',
  'dir' => 'rtl',
  'start_url' => '/admin/index.php',
  'scope' => '/admin/',
  'display' => 'standalone',
  'background_color' => '#fbfaf7',
  'theme_color' => '#111111',
  'icons' => [
    ['src' => '/admin/icon-192.png', 'sizes' => '192x192', 'type' => 'image/png', 'purpose' => 'any'],
    ['src' => '/admin/icon-512.png', 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'any'],
    ['src' => '/admin/icon-512-maskable.png', 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'maskable'],
  ],
];
echo json_encode($m, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
