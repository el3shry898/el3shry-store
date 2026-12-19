-- El3shry Store database dump
-- generated 2026-12-19 19:33:44
SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS=0;

DROP TABLE IF EXISTS `admins`;
CREATE TABLE `admins` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `email` varchar(150) NOT NULL,
  `name` varchar(100) NOT NULL,
  `password_hash` varchar(255) NOT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `email` (`email`)
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `admins` (`id`,`email`,`name`,`password_hash`,`created_at`) VALUES ('1','el3shry80@gmail.com','إدارة المتجر','$2y$12$Xvf5ELD5S4eK0iwvVYtl9eLvr/k4TTXtFj6.KYMQWfX2rwdOzuDr6','2026-12-19 04:41:04');

DROP TABLE IF EXISTS `categories`;
CREATE TABLE `categories` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `slug` varchar(60) NOT NULL,
  `name_ar` varchar(80) NOT NULL,
  `sort` int(11) NOT NULL DEFAULT 0,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  PRIMARY KEY (`id`),
  UNIQUE KEY `slug` (`slug`)
) ENGINE=InnoDB AUTO_INCREMENT=6 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `categories` (`id`,`slug`,`name_ar`,`sort`,`is_active`) VALUES ('1','accessories','إكسسوارات','1','1');
INSERT INTO `categories` (`id`,`slug`,`name_ar`,`sort`,`is_active`) VALUES ('2','watches','ساعات','2','1');
INSERT INTO `categories` (`id`,`slug`,`name_ar`,`sort`,`is_active`) VALUES ('3','wallets','محافظ','3','1');
INSERT INTO `categories` (`id`,`slug`,`name_ar`,`sort`,`is_active`) VALUES ('4','gold','ذهب','4','1');
INSERT INTO `categories` (`id`,`slug`,`name_ar`,`sort`,`is_active`) VALUES ('5','perfumes','برفانات','5','1');

DROP TABLE IF EXISTS `login_tries`;
CREATE TABLE `login_tries` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `ip` varchar(45) NOT NULL,
  `email` varchar(190) NOT NULL,
  `ok` tinyint(1) NOT NULL DEFAULT 0,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `ip` (`ip`),
  KEY `email` (`email`)
) ENGINE=InnoDB AUTO_INCREMENT=7 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `login_tries` (`id`,`ip`,`email`,`ok`,`created_at`) VALUES ('1','138.226.198.245','el3shry80@gmail.com','0','2026-12-19 08:15:14');
INSERT INTO `login_tries` (`id`,`ip`,`email`,`ok`,`created_at`) VALUES ('3','154.185.175.159','el3shry80@gmail.com','1','2026-12-19 08:18:47');
INSERT INTO `login_tries` (`id`,`ip`,`email`,`ok`,`created_at`) VALUES ('4','154.185.175.159','elshry16@gmail.com','0','2026-12-19 08:18:59');
INSERT INTO `login_tries` (`id`,`ip`,`email`,`ok`,`created_at`) VALUES ('5','154.185.175.159','el3shry80@gmail.com','1','2026-12-19 08:19:02');
INSERT INTO `login_tries` (`id`,`ip`,`email`,`ok`,`created_at`) VALUES ('6','154.185.175.159','el3shry80@gmail.com','1','2026-12-19 09:19:49');

DROP TABLE IF EXISTS `order_events`;
CREATE TABLE `order_events` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `order_id` int(11) NOT NULL,
  `status` varchar(20) NOT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `order_id` (`order_id`)
) ENGINE=InnoDB AUTO_INCREMENT=23 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `order_events` (`id`,`order_id`,`status`,`created_at`) VALUES ('11','13','processing','2026-12-19 07:39:26');
INSERT INTO `order_events` (`id`,`order_id`,`status`,`created_at`) VALUES ('12','13','shipped','2026-12-19 07:41:30');
INSERT INTO `order_events` (`id`,`order_id`,`status`,`created_at`) VALUES ('13','14','processing','2026-12-19 07:41:34');
INSERT INTO `order_events` (`id`,`order_id`,`status`,`created_at`) VALUES ('14','13','delivered','2026-12-19 07:41:44');
INSERT INTO `order_events` (`id`,`order_id`,`status`,`created_at`) VALUES ('15','15','processing','2026-12-19 07:41:49');
INSERT INTO `order_events` (`id`,`order_id`,`status`,`created_at`) VALUES ('22','14','cancelled','2026-12-19 08:05:01');

DROP TABLE IF EXISTS `order_items`;
CREATE TABLE `order_items` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `order_id` int(11) NOT NULL,
  `product_id` int(11) DEFAULT NULL,
  `name` varchar(150) NOT NULL,
  `price` decimal(10,2) NOT NULL,
  `qty` int(11) NOT NULL,
  PRIMARY KEY (`id`),
  KEY `order_id` (`order_id`),
  CONSTRAINT `order_items_ibfk_1` FOREIGN KEY (`order_id`) REFERENCES `orders` (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=20 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `order_items` (`id`,`order_id`,`product_id`,`name`,`price`,`qty`) VALUES ('13','13','5','ساعه جلد شموا ماركات نتيجه','200.00','1');
INSERT INTO `order_items` (`id`,`order_id`,`product_id`,`name`,`price`,`qty`) VALUES ('14','14','2','ساعة رولكس أويستر بربتشوال ستيل','300.00','2');
INSERT INTO `order_items` (`id`,`order_id`,`product_id`,`name`,`price`,`qty`) VALUES ('15','15','5','ساعه جلد شموا ماركات نتيجه','200.00','1');

DROP TABLE IF EXISTS `orders`;
CREATE TABLE `orders` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `code` varchar(20) NOT NULL,
  `token` varchar(40) NOT NULL,
  `name` varchar(100) NOT NULL,
  `phone` varchar(30) NOT NULL,
  `phone2` varchar(30) DEFAULT NULL,
  `address` varchar(300) NOT NULL,
  `governorate` varchar(40) NOT NULL,
  `note` text DEFAULT NULL,
  `extra` text DEFAULT NULL,
  `pay_method` enum('vodafone','cod') NOT NULL,
  `total` decimal(10,2) NOT NULL,
  `deposit` decimal(10,2) NOT NULL DEFAULT 0.00,
  `due` decimal(10,2) NOT NULL DEFAULT 0.00,
  `shipping` decimal(10,2) NOT NULL DEFAULT 0.00,
  `status` varchar(20) NOT NULL DEFAULT 'new',
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `shipped_at` datetime DEFAULT NULL,
  `delivered_at` datetime DEFAULT NULL,
  `label_img` varchar(150) DEFAULT NULL,
  `product_img` varchar(150) DEFAULT NULL,
  `receipt_img` varchar(150) DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=20 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `orders` (`id`,`code`,`token`,`name`,`phone`,`phone2`,`address`,`governorate`,`note`,`extra`,`pay_method`,`total`,`deposit`,`due`,`shipping`,`status`,`created_at`,`shipped_at`,`delivered_at`,`label_img`,`product_img`,`receipt_img`) VALUES ('13','E2612190549','6d6ec67026eba11e7bd694ca','مى العشرى','01096328517','01032350960','المعتمدية مركز المحله الكبرى بجوار مسجد عائشة','gharbia',NULL,'','vodafone','270.00','0.00','0.00','70.00','delivered','2026-12-19 07:39:26','2026-12-19 07:41:30','2026-12-19 07:41:44',NULL,NULL,NULL);
INSERT INTO `orders` (`id`,`code`,`token`,`name`,`phone`,`phone2`,`address`,`governorate`,`note`,`extra`,`pay_method`,`total`,`deposit`,`due`,`shipping`,`status`,`created_at`,`shipped_at`,`delivered_at`,`label_img`,`product_img`,`receipt_img`) VALUES ('14','E261219D019','a2c70fb760663e714ef4aaa8','Ka Rim','01091424329',NULL,'منيه النصر','dakahlia',NULL,'انت شرموط قد الدنياا','cod','600.00','0.00','600.00','0.00','cancelled','2026-12-19 07:41:34',NULL,NULL,NULL,NULL,NULL);
INSERT INTO `orders` (`id`,`code`,`token`,`name`,`phone`,`phone2`,`address`,`governorate`,`note`,`extra`,`pay_method`,`total`,`deposit`,`due`,`shipping`,`status`,`created_at`,`shipped_at`,`delivered_at`,`label_img`,`product_img`,`receipt_img`) VALUES ('15','E261219C556','444ce1ee40b91b16364c3ed2','مى العشرى','01096328517','01032350960','المعتمدية مركز المحله الكبرى بجوار مسجد عائشة','gharbia',NULL,'','vodafone','270.00','0.00','0.00','70.00','processing','2026-12-19 07:41:49',NULL,NULL,NULL,NULL,NULL);

DROP TABLE IF EXISTS `product_images`;
CREATE TABLE `product_images` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `product_id` int(11) NOT NULL,
  `image` varchar(150) NOT NULL,
  `sort` int(11) NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  KEY `product_id` (`product_id`)
) ENGINE=InnoDB AUTO_INCREMENT=10 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `product_images` (`id`,`product_id`,`image`,`sort`) VALUES ('4','2','2be7373c72398e9639aa6e1b.jpg','1');
INSERT INTO `product_images` (`id`,`product_id`,`image`,`sort`) VALUES ('5','2','0f36d6f3d4f31454c915ef4c.jpg','2');
INSERT INTO `product_images` (`id`,`product_id`,`image`,`sort`) VALUES ('6','5','b4190ab4d4aeb6520dddabd6.jpg','1');
INSERT INTO `product_images` (`id`,`product_id`,`image`,`sort`) VALUES ('7','5','c0bb45030f515573a4f4ee6e.jpg','2');
INSERT INTO `product_images` (`id`,`product_id`,`image`,`sort`) VALUES ('8','5','f00b03f5a50559db498e3caa.jpg','3');
INSERT INTO `product_images` (`id`,`product_id`,`image`,`sort`) VALUES ('9','5','e57c04756699ac73b321d821.jpg','4');

DROP TABLE IF EXISTS `product_reviews`;
CREATE TABLE `product_reviews` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `product_id` int(11) NOT NULL,
  `name` varchar(120) NOT NULL,
  `email` varchar(190) DEFAULT NULL,
  `rating` tinyint(4) NOT NULL DEFAULT 5,
  `comment` text DEFAULT NULL,
  `status` varchar(12) NOT NULL DEFAULT 'pending',
  `ip` varchar(45) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `product_id` (`product_id`),
  KEY `status` (`status`)
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


DROP TABLE IF EXISTS `products`;
CREATE TABLE `products` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `category_id` int(11) NOT NULL,
  `name_ar` varchar(150) NOT NULL,
  `sku` varchar(40) DEFAULT NULL,
  `desc_ar` text DEFAULT NULL,
  `price` decimal(10,2) NOT NULL,
  `old_price` decimal(10,2) DEFAULT NULL,
  `offer_price` decimal(10,2) DEFAULT NULL,
  `image` varchar(150) DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `is_offer` tinyint(1) NOT NULL DEFAULT 0,
  `stock` int(11) NOT NULL DEFAULT 1,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `category_id` (`category_id`),
  CONSTRAINT `products_ibfk_1` FOREIGN KEY (`category_id`) REFERENCES `categories` (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=8 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `products` (`id`,`category_id`,`name_ar`,`sku`,`desc_ar`,`price`,`old_price`,`offer_price`,`image`,`is_active`,`is_offer`,`stock`,`created_at`) VALUES ('2','2','ساعة رولكس أويستر بربتشوال ستيل','7297','ساعة رولكس أويستر بربتشوال ستيل هاي كوبي، بجودة عالية وتفاصيل زي الأوريجينال.\r\n• مينا أسود وعقارب لومي واضحة في النور\r\n• استيل مقاوم للمية، سوار أويستر بكلبس محفور\r\n• بتيجي بالبوكس والكارت والأوراق زي الصور\r\nالحفر: بيزيد 30 ج.م — لو عايز اسم أو حروف محفورة قولنا على واتساب بعد الطلب.','300.00',NULL,NULL,'45a692b8720bea5fb092ee60.jpg','1','0','1','2026-12-19 05:33:41');
INSERT INTO `products` (`id`,`category_id`,`name_ar`,`sku`,`desc_ar`,`price`,`old_price`,`offer_price`,`image`,`is_active`,`is_offer`,`stock`,`created_at`) VALUES ('5','2','ساعه جلد شموا ماركات نتيجه','الكود :(7714)','','200.00','200.00','150.00','fb88b55a306eeab3335f365e.jpg','1','1','1','2026-12-19 06:41:03');

DROP TABLE IF EXISTS `return_requests`;
CREATE TABLE `return_requests` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `req_no` varchar(20) NOT NULL,
  `order_id` int(11) DEFAULT NULL,
  `code` varchar(20) NOT NULL,
  `name` varchar(120) NOT NULL,
  `phone` varchar(30) NOT NULL,
  `product` varchar(160) NOT NULL,
  `reason` text DEFAULT NULL,
  `images` text DEFAULT NULL,
  `status` varchar(20) NOT NULL DEFAULT 'new',
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `req_no` (`req_no`),
  KEY `order_id` (`order_id`)
) ENGINE=InnoDB AUTO_INCREMENT=3 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


DROP TABLE IF EXISTS `settings`;
CREATE TABLE `settings` (
  `k` varchar(40) NOT NULL,
  `v` varchar(300) NOT NULL,
  PRIMARY KEY (`k`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `settings` (`k`,`v`) VALUES ('backup_key','16fb51f088f3bcb2601bb26d');
INSERT INTO `settings` (`k`,`v`) VALUES ('cod_deposit_percent','50');
INSERT INTO `settings` (`k`,`v`) VALUES ('free_ship_threshold','500');
INSERT INTO `settings` (`k`,`v`) VALUES ('last_admin_login','2026-12-19 19:15:22');
INSERT INTO `settings` (`k`,`v`) VALUES ('shipping_note','الشحن بيتم الاتفاق عليه على واتساب بعد تأكيد الطلب.');
INSERT INTO `settings` (`k`,`v`) VALUES ('store_name','El3shry Store');
INSERT INTO `settings` (`k`,`v`) VALUES ('vodafone','01016324674');
INSERT INTO `settings` (`k`,`v`) VALUES ('whatsapp','201556864001');

DROP TABLE IF EXISTS `shipping_fees`;
CREATE TABLE `shipping_fees` (
  `governorate` varchar(40) NOT NULL,
  `fee` decimal(10,2) NOT NULL DEFAULT 0.00,
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`governorate`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `shipping_fees` (`governorate`,`fee`,`updated_at`) VALUES ('alexandria','80.00','2026-12-19 06:15:52');
INSERT INTO `shipping_fees` (`governorate`,`fee`,`updated_at`) VALUES ('assiut','110.00','2026-12-19 06:15:53');
INSERT INTO `shipping_fees` (`governorate`,`fee`,`updated_at`) VALUES ('aswan','125.00','2026-12-19 06:15:53');
INSERT INTO `shipping_fees` (`governorate`,`fee`,`updated_at`) VALUES ('beheira','80.00','2026-12-19 06:15:52');
INSERT INTO `shipping_fees` (`governorate`,`fee`,`updated_at`) VALUES ('beni_suef','110.00','2026-12-19 06:15:53');
INSERT INTO `shipping_fees` (`governorate`,`fee`,`updated_at`) VALUES ('cairo','80.00','2026-12-19 06:15:52');
INSERT INTO `shipping_fees` (`governorate`,`fee`,`updated_at`) VALUES ('dakahlia','80.00','2026-12-19 06:15:52');
INSERT INTO `shipping_fees` (`governorate`,`fee`,`updated_at`) VALUES ('damietta','80.00','2026-12-19 06:15:52');
INSERT INTO `shipping_fees` (`governorate`,`fee`,`updated_at`) VALUES ('fayoum','110.00','2026-12-19 06:15:53');
INSERT INTO `shipping_fees` (`governorate`,`fee`,`updated_at`) VALUES ('gharbia','70.00','2026-12-19 06:15:52');
INSERT INTO `shipping_fees` (`governorate`,`fee`,`updated_at`) VALUES ('giza','80.00','2026-12-19 06:15:52');
INSERT INTO `shipping_fees` (`governorate`,`fee`,`updated_at`) VALUES ('ismailia','90.00','2026-12-19 06:15:53');
INSERT INTO `shipping_fees` (`governorate`,`fee`,`updated_at`) VALUES ('kafr_el_sheikh','80.00','2026-12-19 06:15:52');
INSERT INTO `shipping_fees` (`governorate`,`fee`,`updated_at`) VALUES ('luxor','125.00','2026-12-19 06:15:53');
INSERT INTO `shipping_fees` (`governorate`,`fee`,`updated_at`) VALUES ('matrouh','130.00','2026-12-19 06:15:53');
INSERT INTO `shipping_fees` (`governorate`,`fee`,`updated_at`) VALUES ('menoufia','80.00','2026-12-19 06:15:52');
INSERT INTO `shipping_fees` (`governorate`,`fee`,`updated_at`) VALUES ('minya','110.00','2026-12-19 06:15:53');
INSERT INTO `shipping_fees` (`governorate`,`fee`,`updated_at`) VALUES ('new_valley','130.00','2026-12-19 06:15:53');
INSERT INTO `shipping_fees` (`governorate`,`fee`,`updated_at`) VALUES ('north_sinai','130.00','2026-12-19 06:15:53');
INSERT INTO `shipping_fees` (`governorate`,`fee`,`updated_at`) VALUES ('port_said','90.00','2026-12-19 06:15:53');
INSERT INTO `shipping_fees` (`governorate`,`fee`,`updated_at`) VALUES ('qalyubia','80.00','2026-12-19 06:15:52');
INSERT INTO `shipping_fees` (`governorate`,`fee`,`updated_at`) VALUES ('qena','125.00','2026-12-19 06:15:53');
INSERT INTO `shipping_fees` (`governorate`,`fee`,`updated_at`) VALUES ('red_sea','125.00','2026-12-19 06:15:53');
INSERT INTO `shipping_fees` (`governorate`,`fee`,`updated_at`) VALUES ('sharqia','80.00','2026-12-19 06:15:52');
INSERT INTO `shipping_fees` (`governorate`,`fee`,`updated_at`) VALUES ('sohag','125.00','2026-12-19 06:15:53');
INSERT INTO `shipping_fees` (`governorate`,`fee`,`updated_at`) VALUES ('south_sinai','130.00','2026-12-19 06:15:53');
INSERT INTO `shipping_fees` (`governorate`,`fee`,`updated_at`) VALUES ('suez','90.00','2026-12-19 06:15:53');

DROP TABLE IF EXISTS `track_tries`;
CREATE TABLE `track_tries` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `ip` varchar(45) NOT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `ip` (`ip`)
) ENGINE=InnoDB AUTO_INCREMENT=3 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `track_tries` (`id`,`ip`,`created_at`) VALUES ('1','138.226.198.245','2026-12-19 07:02:41');
INSERT INTO `track_tries` (`id`,`ip`,`created_at`) VALUES ('2','138.226.198.245','2026-12-19 07:15:08');

SET FOREIGN_KEY_CHECKS=1;
