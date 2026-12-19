<?php
// إعدادات قاعدة البيانات
// لو فيه config.local.php جنبه بيتحمّل هو (بيتحفظ على السيرفر بس، مش على GitHub).
// غير كده بيستخدم قيم XAMPP الافتراضية عشان المشروع يشتغل على اللابتوب من غير أي تعديل.
$local = __DIR__ . '/config.local.php';
if (is_file($local)) {
  return require $local;
}
return [
  'host' => 'localhost',
  'name' => 'el3shry_store',
  'user' => 'root',
  'pass' => '',
  'debug' => false,
];
