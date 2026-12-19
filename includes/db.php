<?php
// الاتصال بقاعدة البيانات + إنشاء الجداول والبيانات الأساسية أول مرة
function db(): PDO {
  static $pdo = null;
  if ($pdo) return $pdo;
  $c = require __DIR__ . '/config.php';
  if (!empty($c['debug'])) { ini_set('display_errors', '1'); error_reporting(E_ALL); }
  $opts = [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC];
  $pdo = new PDO("mysql:host={$c['host']};dbname={$c['name']};charset=utf8mb4", $c['user'], $c['pass'], $opts);
  if (!$pdo->query("SHOW TABLES LIKE 'products'")->fetch()) install($pdo);
  // ترقية تلقائية: صور إضافية للمنتج + كود المنتج
  $pdo->exec("CREATE TABLE IF NOT EXISTS product_images (
    id INT AUTO_INCREMENT PRIMARY KEY, product_id INT NOT NULL, image VARCHAR(150) NOT NULL,
    sort INT NOT NULL DEFAULT 0, INDEX (product_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
  if (!$pdo->query("SHOW COLUMNS FROM orders LIKE 'phone2'")->fetch()) {
    $pdo->exec("ALTER TABLE orders ADD COLUMN phone2 VARCHAR(30) NULL AFTER phone, ADD COLUMN extra TEXT NULL AFTER note");
  }
  if (!$pdo->query("SHOW COLUMNS FROM products LIKE 'sku'")->fetch()) {
    $pdo->exec("ALTER TABLE products ADD COLUMN sku VARCHAR(40) NULL AFTER name_ar");
  }
  return $pdo;
}

function install(PDO $p): void {
  $t = 'ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';
  $p->exec("CREATE TABLE categories (
    id INT AUTO_INCREMENT PRIMARY KEY, slug VARCHAR(60) NOT NULL UNIQUE, name_ar VARCHAR(80) NOT NULL,
    sort INT NOT NULL DEFAULT 0, is_active TINYINT(1) NOT NULL DEFAULT 1) $t");
  $p->exec("CREATE TABLE products (
    id INT AUTO_INCREMENT PRIMARY KEY, category_id INT NOT NULL, name_ar VARCHAR(150) NOT NULL, sku VARCHAR(40) NULL,
    desc_ar TEXT, price DECIMAL(10,2) NOT NULL, image VARCHAR(150) NULL, is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (category_id) REFERENCES categories(id)) $t");
  $p->exec("CREATE TABLE product_images (
    id INT AUTO_INCREMENT PRIMARY KEY, product_id INT NOT NULL, image VARCHAR(150) NOT NULL,
    sort INT NOT NULL DEFAULT 0, INDEX (product_id)) $t");
  $p->exec("CREATE TABLE orders (
    id INT AUTO_INCREMENT PRIMARY KEY, code VARCHAR(20) NOT NULL, token VARCHAR(40) NOT NULL,
    name VARCHAR(100) NOT NULL, phone VARCHAR(30) NOT NULL, phone2 VARCHAR(30) NULL, address VARCHAR(300) NOT NULL,
    governorate VARCHAR(40) NOT NULL, note TEXT, extra TEXT, pay_method ENUM('vodafone','cod') NOT NULL,
    total DECIMAL(10,2) NOT NULL, status VARCHAR(20) NOT NULL DEFAULT 'new',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP) $t");
  $p->exec("CREATE TABLE order_items (
    id INT AUTO_INCREMENT PRIMARY KEY, order_id INT NOT NULL, product_id INT NULL,
    name VARCHAR(150) NOT NULL, price DECIMAL(10,2) NOT NULL, qty INT NOT NULL,
    FOREIGN KEY (order_id) REFERENCES orders(id)) $t");
  $p->exec("CREATE TABLE settings (k VARCHAR(40) PRIMARY KEY, v VARCHAR(300) NOT NULL) $t");
  $p->exec("CREATE TABLE admins (
    id INT AUTO_INCREMENT PRIMARY KEY, email VARCHAR(150) NOT NULL UNIQUE, name VARCHAR(100) NOT NULL,
    password_hash VARCHAR(255) NOT NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP) $t");

  $cats = [['accessories', 'إكسسوارات', 1], ['watches', 'ساعات', 2], ['wallets', 'محافظ', 3], ['gold', 'ذهب', 4], ['perfumes', 'برفانات', 5]];
  $st = $p->prepare('INSERT INTO categories (slug,name_ar,sort) VALUES (?,?,?)');
  foreach ($cats as $c) $st->execute($c);

  $set = $p->prepare('INSERT INTO settings (k,v) VALUES (?,?)');
  $set->execute(['store_name', 'El3shry Store']);
  $set->execute(['whatsapp', '201016324674']);
  $set->execute(['vodafone', '01016324674']);
  $set->execute(['shipping_note', 'الشحن بيتم الاتفاق عليه على واتساب بعد تأكيد الطلب.']);

  $p->prepare('INSERT INTO admins (email,name,password_hash) VALUES (?,?,?)')
    ->execute(['el3shry80@gmail.com', 'إدارة المتجر', password_hash('El3shry@2026', PASSWORD_DEFAULT)]);
}
