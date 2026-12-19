# El3shry Store

متجر إكسسوارات موبايل — PHP + MySQL.

## التشغيل محليًا (XAMPP)
1. حط الملفات في `htdocs/store`.
2. اعمل قاعدة بيانات اسمها `el3shry_store` من phpMyAdmin.
3. عدّل `includes/config.php` لو بيانات الدخول مختلفة (root / بدون كلمة مرور افتراضيًا).
4. افتح `http://localhost/store/` — الجداول بتتعمل تلقائيًا أول مرة.

## لوحة التحكم
`/admin/login.php` — الحساب الافتراضي `el3shry80@gmail.com` وكلمة المرور `El3shry@2026` (غيّرها من الإعدادات).

## الأقسام
إكسسوارات، ساعات، محافظ، ذهب، برفانات.

## الدفع
فودافون كاش على 01016324674 أو كاش عند الاستلام.

## التشغيل على XAMPP (نسخة محلية)

1. حمّل المشروع وسمّي المجلد `el3shry-store` وحطه جوه `C:\xampp\htdocs`.
2. افتح XAMPP Control Panel وابتدئ **Apache** و**MySQL**.
3. افتح `http://localhost/phpmyadmin` واعمل قاعدة بيانات جديدة اسمها `el3shry_store` (ترميز `utf8mb4_unicode_ci`).
4. من تبويب **Import** اختار الملف `database/el3shry-store.sql` واضغط **Go**.
5. افتح `http://localhost/el3shry-store` — المتجر هيشتغل على طول بإعدادات XAMPP الافتراضية (مستخدم `root` وباسورد فاضي).
6. لوحة التحكم: `http://localhost/el3shry-store/admin/` — الإيميل `el3shry80@gmail.com` والباسورد `El3shry@2026` (باسورد محلي افتراضي، غيّره من صفحة "تغيير كلمة السر").

إعدادات السيرفر المباشر بتبقى في `includes/config.local.php` وده مستثنى من GitHub؛ لو الملف مش موجود المشروع بيستخدم قيم XAMPP الافتراضية.
