# تشغيل المتجر على XAMPP (خطوة بخطوة)

## 1. حط المشروع في مكانه
- نزّل المشروع (Code ثم Download ZIP) وفك الضغط.
- سمّي المجلد `el3shry-store`.
- انقله جوه `C:\xampp\htdocs` — يعني المسار يبقى `C:\xampp\htdocs\el3shry-store`.

## 2. شغّل Apache و MySQL
- افتح **XAMPP Control Panel** من قائمة ابدأ.
- دوس **Start** جنب **Apache**، وبعدها **Start** جنب **MySQL**.
- الاتنين لازم يبقوا لونهم أخضر.

## 3. اعمل قاعدة البيانات
- افتح المتصفح على `http://localhost/phpmyadmin`.
- من الشمال دوس **New** (أو "جديد").
- اكتب اسم القاعدة: `el3shry_store`، واختار الترميز `utf8mb4_unicode_ci`، ودوس **Create**.

## 4. استورد ملف قاعدة البيانات
- اختار قاعدة `el3shry_store` من الشمال.
- دوس تبويب **Import** من فوق.
- دوس **Choose File** واختار الملف `database/el3shry-store.sql` من جوه مجلد المشروع.
- انزل تحت ودوس **Go** (أو "تنفيذ"). لازم تظهر رسالة نجاح.

## 5. افتح المتجر
- المتجر: `http://localhost/el3shry-store`
- لوحة التحكم: `http://localhost/el3shry-store/admin/`
- الإيميل: `el3shry80@gmail.com`
- الباسورد المحلي الافتراضي: `El3shry@2026` — غيّره من صفحة "تغيير كلمة السر" بعد أول دخول.

## ملاحظات
- مفيش أي تعديل مطلوب في الإعدادات: المشروع بيستخدم `localhost` و`root` وباسورد فاضي أوتوماتيك.
- إعدادات السيرفر المباشر في `includes/config.local.php` وده مش موجود على GitHub.
