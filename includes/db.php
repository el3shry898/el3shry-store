<?php
// الاتصال بقاعدة البيانات + إنشاء الجداول والبيانات الأساسية أول مرة
date_default_timezone_set('Africa/Cairo');

function db(): PDO {
  static $pdo = null;
  if ($pdo) return $pdo;
  $c = require __DIR__ . '/config.php';
  if (!empty($c['debug'])) { ini_set('display_errors', '1'); error_reporting(E_ALL); }
  $opts = [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC];
  if (!headers_sent()) {
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    header('Pragma: no-cache');
  }
  $pdo = new PDO("mysql:host={$c['host']};dbname={$c['name']};charset=utf8mb4", $c['user'], $c['pass'], $opts);
  if (!$pdo->query("SHOW TABLES LIKE 'products'")->fetch()) install($pdo);
  // ترقية تلقائية: صور إضافية للمنتج + كود المنتج
  try { $pdo->exec("ALTER TABLE order_events ADD COLUMN hidden TINYINT(1) NOT NULL DEFAULT 0"); } catch (Throwable $e) {}
  // سبب إلغاء الطلب: على الطلب نفسه وفي سجل المتابعة
  try { $pdo->exec("ALTER TABLE orders ADD COLUMN cancel_reason VARCHAR(255) NULL"); } catch (Throwable $e) {}
  try { $pdo->exec("ALTER TABLE orders ADD COLUMN cancel_note VARCHAR(255) NULL"); } catch (Throwable $e) {}
  try { $pdo->exec("ALTER TABLE order_events ADD COLUMN reason VARCHAR(255) NULL"); } catch (Throwable $e) {}
  // لينك حالة الطلب للعميل: توكِن طويل عشوائي لكل طلب + ملاحظة المتجر اللي بتظهر للعميل مع كل حالة
  try { $pdo->exec("ALTER TABLE orders ADD COLUMN stoken VARCHAR(40) NULL DEFAULT NULL"); } catch (Throwable $e) {}
  try { $pdo->exec("ALTER TABLE order_events ADD COLUMN note VARCHAR(255) NULL"); } catch (Throwable $e) {}
  // أكتر من مدير: اسم مستخدم، موبايل، صلاحية، تشغيل/إيقاف، آخر دخول — وصاحب المتجر هو المالك
  try { $pdo->exec("ALTER TABLE admins ADD COLUMN username VARCHAR(60) NULL UNIQUE"); } catch (Throwable $e) {}
  try { $pdo->exec("ALTER TABLE admins ADD COLUMN phone VARCHAR(30) NULL"); } catch (Throwable $e) {}
  try { $pdo->exec("ALTER TABLE admins ADD COLUMN role VARCHAR(10) NOT NULL DEFAULT 'editor'"); } catch (Throwable $e) {}
  try { $pdo->exec("ALTER TABLE admins ADD COLUMN perms TEXT NULL"); } catch (Throwable $e) {}
  try { $pdo->exec("ALTER TABLE admins ADD COLUMN is_owner TINYINT(1) NOT NULL DEFAULT 0"); } catch (Throwable $e) {}
  try { $pdo->exec("ALTER TABLE admins ADD COLUMN is_active TINYINT(1) NOT NULL DEFAULT 1"); } catch (Throwable $e) {}
  try { $pdo->exec("ALTER TABLE admins ADD COLUMN last_login DATETIME NULL"); } catch (Throwable $e) {}
  // سجل نشاط المدراء: مين فتح أنهي قسم وامتى، ومين حفظ فيه
  try {
    $pdo->exec("CREATE TABLE IF NOT EXISTS admin_activity (
      id INT AUTO_INCREMENT PRIMARY KEY,
      admin_id INT NOT NULL,
      section VARCHAR(20) NOT NULL,
      action VARCHAR(10) NOT NULL DEFAULT 'view',
      path VARCHAR(60) NULL,
      ip VARCHAR(45) NULL,
      ts DATETIME NOT NULL,
      INDEX (admin_id, ts), INDEX (ts)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $pdo->exec("ALTER TABLE admin_activity MODIFY ts DATETIME NOT NULL");
  } catch (Throwable $e) {}
  try {
    if ((int)$pdo->query('SELECT COUNT(*) c FROM admins WHERE is_owner=1')->fetch()['c'] === 0) {
      $pdo->exec('UPDATE admins SET is_owner=1, role=\'editor\' ORDER BY id ASC LIMIT 1');
    }
  } catch (Throwable $e) {}
  $pdo->exec("CREATE TABLE IF NOT EXISTS product_categories (
    id INT AUTO_INCREMENT PRIMARY KEY, product_id INT NOT NULL, category_id INT NOT NULL,
    UNIQUE KEY uniq_pc (product_id, category_id), INDEX (category_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
  $pdo->exec("CREATE TABLE IF NOT EXISTS product_images (
    id INT AUTO_INCREMENT PRIMARY KEY, product_id INT NOT NULL, image VARCHAR(150) NOT NULL,
    sort INT NOT NULL DEFAULT 0, INDEX (product_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
  $pdo->exec("CREATE TABLE IF NOT EXISTS sales (
    id INT AUTO_INCREMENT PRIMARY KEY, channel VARCHAR(10) NOT NULL, product_id INT NULL,
    name VARCHAR(150) NOT NULL, buy_price DECIMAL(10,2) NOT NULL DEFAULT 0, sell_price DECIMAL(10,2) NOT NULL DEFAULT 0,
    qty INT NOT NULL DEFAULT 1, sold_on DATE NOT NULL, customer VARCHAR(100) NULL, note VARCHAR(300) NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, INDEX (channel, sold_on)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
  if (!$pdo->query("SHOW COLUMNS FROM products LIKE 'stock'")->fetch()) {
    $pdo->exec("ALTER TABLE products ADD COLUMN stock INT NOT NULL DEFAULT 1 AFTER is_offer");
  }
  if (!$pdo->query("SHOW COLUMNS FROM products LIKE 'is_offer'")->fetch()) {
    $pdo->exec("ALTER TABLE products ADD COLUMN is_offer TINYINT(1) NOT NULL DEFAULT 0 AFTER is_active");
  }
  if (!$pdo->query("SHOW COLUMNS FROM order_items LIKE 'note'")->fetch()) {
    $pdo->exec("ALTER TABLE order_items ADD COLUMN note VARCHAR(200) NULL");
  }
  if (!$pdo->query("SHOW COLUMNS FROM orders LIKE 'shipping'")->fetch()) {
    $pdo->exec("ALTER TABLE orders ADD COLUMN shipping DECIMAL(10,2) NOT NULL DEFAULT 0 AFTER total");
  }
  $pdo->exec("CREATE TABLE IF NOT EXISTS shipping_fees (
    governorate VARCHAR(40) PRIMARY KEY, fee DECIMAL(10,2) NOT NULL DEFAULT 0,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
  if ((int)$pdo->query('SELECT COUNT(*) c FROM shipping_fees')->fetch()['c'] === 0) {
    $seed = ['cairo'=>80,'giza'=>80,'alexandria'=>80,'dakahlia'=>80,'sharqia'=>80,'gharbia'=>70,'qalyubia'=>80,
      'menoufia'=>80,'beheira'=>80,'kafr_el_sheikh'=>80,'damietta'=>80,'port_said'=>90,'ismailia'=>90,'suez'=>90,
      'fayoum'=>110,'beni_suef'=>110,'minya'=>110,'assiut'=>110,'sohag'=>125,'qena'=>125,'luxor'=>125,'aswan'=>125,
      'red_sea'=>125,'new_valley'=>130,'matrouh'=>130,'north_sinai'=>130,'south_sinai'=>130];
    $insFee = $pdo->prepare('INSERT INTO shipping_fees (governorate,fee) VALUES (?,?)');
    foreach ($seed as $g => $f) { $insFee->execute([$g, $f]); }
  }
  if (!$pdo->query("SHOW COLUMNS FROM orders LIKE 'phone2'")->fetch()) {
    $pdo->exec("ALTER TABLE orders ADD COLUMN phone2 VARCHAR(30) NULL AFTER phone, ADD COLUMN extra TEXT NULL AFTER note");
  }
  if (!$pdo->query("SHOW COLUMNS FROM orders LIKE 'deposit'")->fetch()) {
    $pdo->exec("ALTER TABLE orders ADD COLUMN deposit DECIMAL(10,2) NOT NULL DEFAULT 0 AFTER total, ADD COLUMN due DECIMAL(10,2) NOT NULL DEFAULT 0 AFTER deposit");
  }
  $pdo->exec("INSERT IGNORE INTO settings (k,v) VALUES ('free_ship_threshold','500')");
  if (!$pdo->query("SHOW COLUMNS FROM products LIKE 'offer_price'")->fetch()) {
    $pdo->exec("ALTER TABLE products ADD COLUMN offer_price DECIMAL(10,2) NULL AFTER old_price");
  }
  if (!$pdo->query("SHOW COLUMNS FROM products LIKE 'old_price'")->fetch()) {
    $pdo->exec("ALTER TABLE products ADD COLUMN old_price DECIMAL(10,2) NULL AFTER price");
  }
  if (!$pdo->query("SHOW COLUMNS FROM products LIKE 'sku'")->fetch()) {
    $pdo->exec("ALTER TABLE products ADD COLUMN sku VARCHAR(40) NULL AFTER name_ar");
  }
  // متابعة الطلب: حالات + تواريخ + صور الشحن + سجل الحالات
  if (!$pdo->query("SHOW COLUMNS FROM orders LIKE 'shipped_at'")->fetch()) {
    $pdo->exec("ALTER TABLE orders ADD COLUMN shipped_at DATETIME NULL, ADD COLUMN delivered_at DATETIME NULL, ADD COLUMN label_img VARCHAR(150) NULL, ADD COLUMN product_img VARCHAR(150) NULL");
  }
  $pdo->exec("CREATE TABLE IF NOT EXISTS order_events (
    id INT AUTO_INCREMENT PRIMARY KEY, order_id INT NOT NULL, status VARCHAR(20) NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, INDEX (order_id)
  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
  if (!$pdo->query("SHOW COLUMNS FROM orders LIKE 'receipt_img'")->fetch()) {
    $pdo->exec("ALTER TABLE orders ADD COLUMN receipt_img VARCHAR(150) NULL");
  }
  $pdo->exec("CREATE TABLE IF NOT EXISTS product_reviews (
    id INT AUTO_INCREMENT PRIMARY KEY, product_id INT NOT NULL, name VARCHAR(120) NOT NULL,
    email VARCHAR(190) NULL, rating TINYINT NOT NULL DEFAULT 5, comment TEXT,
    status VARCHAR(12) NOT NULL DEFAULT 'pending', ip VARCHAR(45) NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, INDEX (product_id), INDEX (status)
  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
  $pdo->exec("CREATE TABLE IF NOT EXISTS login_tries (
    id INT AUTO_INCREMENT PRIMARY KEY, ip VARCHAR(45) NOT NULL, email VARCHAR(190) NOT NULL,
    ok TINYINT(1) NOT NULL DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, INDEX (ip), INDEX (email)
  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
  if (!$pdo->query("SHOW COLUMNS FROM login_tries LIKE 'ok'")->fetch()) {
    $pdo->exec("ALTER TABLE login_tries ADD COLUMN ok TINYINT(1) NOT NULL DEFAULT 0 AFTER email");
  }
  $pdo->exec("CREATE TABLE IF NOT EXISTS return_requests (
    id INT AUTO_INCREMENT PRIMARY KEY, req_no VARCHAR(20) NOT NULL, order_id INT NULL, code VARCHAR(20) NOT NULL,
    name VARCHAR(120) NOT NULL, phone VARCHAR(30) NOT NULL, product VARCHAR(160) NOT NULL, reason TEXT,
    images TEXT, status VARCHAR(20) NOT NULL DEFAULT 'new',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, UNIQUE KEY (req_no), INDEX (order_id)
  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
  $pdo->exec("CREATE TABLE IF NOT EXISTS return_events (
    id INT AUTO_INCREMENT PRIMARY KEY, req_id INT NOT NULL, status VARCHAR(20) NOT NULL,
    hidden TINYINT(1) NOT NULL DEFAULT 0, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, INDEX (req_id)
  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
  $pdo->exec("CREATE TABLE IF NOT EXISTS exchange_tries (
    id INT AUTO_INCREMENT PRIMARY KEY, ip VARCHAR(45) NOT NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, INDEX (ip)
  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
  foreach ([
    "ALTER TABLE return_requests ADD COLUMN item_id INT NULL",
    "ALTER TABLE return_requests ADD COLUMN replacement_id INT NULL",
    "ALTER TABLE return_requests ADD COLUMN replacement_name VARCHAR(160) NULL",
    "ALTER TABLE return_requests ADD COLUMN our_fault TINYINT(1) NOT NULL DEFAULT 0",
    "ALTER TABLE return_requests ADD COLUMN diff_amount DECIMAL(10,2) NOT NULL DEFAULT 0",
    "ALTER TABLE return_requests ADD COLUMN ship_amount DECIMAL(10,2) NOT NULL DEFAULT 0",
    "ALTER TABLE return_requests ADD COLUMN total_due DECIMAL(10,2) NOT NULL DEFAULT 0",
    "ALTER TABLE return_requests ADD COLUMN amount_confirmed TINYINT(1) NOT NULL DEFAULT 0",
    "ALTER TABLE return_requests ADD COLUMN admin_note TEXT NULL",
    "ALTER TABLE products ADD COLUMN name_en VARCHAR(160) NULL",
    "ALTER TABLE products ADD COLUMN desc_en TEXT NULL",
    "ALTER TABLE categories ADD COLUMN name_en VARCHAR(120) NULL",
    "ALTER TABLE return_requests ADD COLUMN receipt VARCHAR(150) NULL",
    "ALTER TABLE return_requests ADD COLUMN receipt_at DATETIME NULL",
    "ALTER TABLE return_requests ADD COLUMN cancelled_by VARCHAR(20) NULL",
    "ALTER TABLE return_requests ADD COLUMN receipt_prev VARCHAR(150) NULL",
    "ALTER TABLE return_requests ADD COLUMN resubmit_count INT NOT NULL DEFAULT 0",
    "ALTER TABLE order_items ADD COLUMN price_pending TINYINT(1) NOT NULL DEFAULT 0",
    "ALTER TABLE orders ADD COLUMN price_pending TINYINT(1) NOT NULL DEFAULT 0",
    "ALTER TABLE orders ADD COLUMN priced_at DATETIME NULL",
    "ALTER TABLE orders ADD COLUMN refused TINYINT(1) NOT NULL DEFAULT 0"
  ] as $q) { try { $pdo->exec($q); } catch (Throwable $e) {} }
  $pdo->exec("UPDATE return_requests SET status='review' WHERE status IN ('new','')");
  $pdo->exec("UPDATE return_requests SET status='sent' WHERE status='done'");
  $pdo->exec("CREATE TABLE IF NOT EXISTS track_tries (
    id INT AUTO_INCREMENT PRIMARY KEY, ip VARCHAR(45) NOT NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, INDEX (ip)
  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
  $pdo->exec("CREATE TABLE IF NOT EXISTS visits (
    id BIGINT AUTO_INCREMENT PRIMARY KEY, d DATE NOT NULL, page VARCHAR(60) NOT NULL,
    ip_hash CHAR(40) NOT NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX (d), INDEX (d, ip_hash)
  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
  foreach (["ALTER TABLE orders ADD COLUMN received_amount DECIMAL(10,2) NULL", "ALTER TABLE orders ADD COLUMN received_at DATETIME NULL"] as $q) {
    try { $pdo->exec($q); } catch (Throwable $e) { /* العمود موجود بالفعل */ }
  }
  $pdo->exec("UPDATE orders SET status='delivered' WHERE status='done'");
  return $pdo;
}

function install(PDO $p): void {
  $t = 'ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';
  $p->exec("CREATE TABLE categories (
    id INT AUTO_INCREMENT PRIMARY KEY, slug VARCHAR(60) NOT NULL UNIQUE, name_ar VARCHAR(80) NOT NULL,
    sort INT NOT NULL DEFAULT 0, is_active TINYINT(1) NOT NULL DEFAULT 1) $t");
  $p->exec("CREATE TABLE products (
    id INT AUTO_INCREMENT PRIMARY KEY, category_id INT NOT NULL, name_ar VARCHAR(150) NOT NULL, sku VARCHAR(40) NULL,
    desc_ar TEXT, price DECIMAL(10,2) NOT NULL, offer_price DECIMAL(10,2) NULL, old_price DECIMAL(10,2) NULL, image VARCHAR(150) NULL, is_active TINYINT(1) NOT NULL DEFAULT 1, is_offer TINYINT(1) NOT NULL DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (category_id) REFERENCES categories(id)) $t");
  $p->exec("CREATE TABLE product_images (
    id INT AUTO_INCREMENT PRIMARY KEY, product_id INT NOT NULL, image VARCHAR(150) NOT NULL,
    sort INT NOT NULL DEFAULT 0, INDEX (product_id)) $t");
  $p->exec("CREATE TABLE orders (
    id INT AUTO_INCREMENT PRIMARY KEY, code VARCHAR(20) NOT NULL, token VARCHAR(40) NOT NULL,
    name VARCHAR(100) NOT NULL, phone VARCHAR(30) NOT NULL, phone2 VARCHAR(30) NULL, address VARCHAR(300) NOT NULL,
    governorate VARCHAR(40) NOT NULL, note TEXT, extra TEXT, pay_method ENUM('vodafone','cod') NOT NULL,
    total DECIMAL(10,2) NOT NULL, shipping DECIMAL(10,2) NOT NULL DEFAULT 0,
    deposit DECIMAL(10,2) NOT NULL DEFAULT 0, due DECIMAL(10,2) NOT NULL DEFAULT 0, status VARCHAR(20) NOT NULL DEFAULT 'new',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, stoken VARCHAR(40) NULL DEFAULT NULL) $t");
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
  $set->execute(['whatsapp', '201556864001']);
  $set->execute(['vodafone', '01016324674']);
  $set->execute(['shipping_note', 'الشحن حسب المحافظة ومحسوب في الإجمالي.']);
  $set->execute(['free_ship_threshold', '500']);

  $p->prepare('INSERT INTO admins (email,name,password_hash) VALUES (?,?,?)')
    ->execute(['el3shry80@gmail.com', 'إدارة المتجر', password_hash('El3shry@2026', PASSWORD_DEFAULT)]);
}
