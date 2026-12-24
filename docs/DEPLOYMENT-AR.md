# تشغيل OHON على خادم محلي (LAN)

هذا الدليل لتشغيل OHON على جهاز واحد (الخادم) تدخل عليه أجهزة الموظفين عبر الشبكة المحلية.
التقنيات: PHP 8.2+ و PostgreSQL ثم Laravel 12. الأوامر لـ PowerShell على Windows (XAMPP).

## 1) تجهيز الخادم
1. ثبّت XAMPP (PHP 8.2+) وPostgreSQL وNode.js وComposer.
2. في `php.ini` فعّل الإضافات `pdo_pgsql`, `pgsql`, `openssl`, `mbstring`, `fileinfo`, `iconv`, `zip`, `xmlreader`. يحتاج XLSX إلى الإضافتين الأخيرتين. تحقّق من إعدادات PHP في Apache وفي سطر الأوامر.
3. أنشئ قاعدة بيانات `ohon` ومستخدماً لها في PostgreSQL.
4. انسخ `.env.example` إلى `.env` واضبط:
   - `DB_CONNECTION=pgsql` و`DB_HOST=127.0.0.1` و`DB_DATABASE=ohon` و`DB_USERNAME` و`DB_PASSWORD`.
   - `APP_URL=http://ohon.local` (أو `http://192.168.1.10:8000`).
   - `APP_ENV=production` و`APP_DEBUG=false` على الخادم الفعلي.
5. نفّذ مرة واحدة:
   ```
   composer install
   php artisan key:generate
   php artisan migrate
   npm install
   npm run build
   ```
   لا تستخدم `migrate:fresh` أبداً: يحذف كل البيانات.

## 2) عنوان وبورت ثابت
- أعطِ الخادم عنوان IP ثابتاً من إعدادات الراوتر (مثلاً `192.168.1.10`).
- تشغيل سريع: `php artisan serve --host=0.0.0.0 --port=8000` ثم افتح من أي جهاز: `http://192.168.1.10:8000`.
- لاسم محلي مثل `ohon.local`: أضف في ملف hosts على **كل جهاز** (كمدير): `C:\Windows\System32\drivers\etc\hosts`
  السطر: `192.168.1.10   ohon.local`. ثم اضبط Apache (XAMPP) VirtualHost يشير إلى مجلد `public` وغيّر `APP_URL`.
- افتح المنفذ في جدار الحماية (PowerShell كمدير):
  `New-NetFirewallRule -DisplayName "OHON" -Direction Inbound -Protocol TCP -LocalPort 8000 -Action Allow -Profile Private`
- لا تفتح المنفذ للإنترنت. استخدم الشبكة المحلية فقط.

## عامل طابور الاستيراد والتصدير

اضبط `QUEUE_CONNECTION=database` و`DB_QUEUE_RETRY_AFTER=300` في إعدادات الخادم. عند استخدام ذاكرة التهيئة المؤقتة أعد بناءها بعد التعديل. شغّل العامل من جذر OHON بحساب Windows المخصص للتطبيق:

```powershell
& 'C:\xampp\php\php.exe' artisan queue:work database --queue=imports,exports --sleep=2 --timeout=240 --tries=3 --no-interaction
```

للتشغيل بعد إقلاع الجهاز، اجعل أمر PHP مهمة طويلة الأمد في Windows Task Scheduler مع مجلد العمل الصحيح وإعادة التشغيل عند الفشل. أبقِ الجدولة الدورية منفصلة لتفعيل تنظيف ملفات التصدير والنسخ الاحتياطي. بعد نشر تحديث أعد تحميل العامل باستخدام `php artisan queue:restart` إذا كان مدير المهام يعيد تشغيل العملية عند خروجها. راقب حالة الدفعات والملفات من شاشة الاستيراد والتصدير واستخدم `php artisan queue:failed` لتشخيص الفشل.

## 3) النسخ الاحتياطي والاستعادة

في بيئة اختبار، يمكن التحقق من نسخة مشفرة وفكها باستخدام `BackupService::decrypt` ثم تشغيل `pg_restore --no-owner --single-transaction --exit-on-error` إلى قاعدة اختبار فارغة. قارن السجلات والعلاقات المتوقعة بعد الاستعادة. احتفظ بالملف المفكوك داخل بيئة الاختبار فقط.
- النسخ مشفّرة (AES-256-GCM) بمفتاح `OHON_BACKUP_KEY` في `.env` (إن تُرك فارغاً يُستخدم `APP_KEY`).
  **احفظ المفتاح في مكان آمن خارج الخادم**: بدونه لا تُفتح النسخ، وتغييره يجعل النسخ القديمة غير قابلة للفتح.
- النسخ تحتاج `pg_dump` و`pg_restore`. إن لم يكونا في PATH اكتب مسارهما في `.env`:
  `OHON_PG_DUMP="C:\Program Files\PostgreSQL\16\bin\pg_dump.exe"` و`OHON_PG_RESTORE=...\pg_restore.exe`.
- يدوياً: من الواجهة «الإدارة ← النسخ الاحتياطي» أو `php artisan ohon:backup --kind=manual`.
- تلقائياً كل يوم 02:00 (`OHON_BACKUP_TIME`): أنشئ مهمة في Windows Task Scheduler تعمل كل دقيقة:
  `php C:\xampp\htdocs\OHON\artisan schedule:run`
- الاحتفاظ: آخر 7 نسخ يومية و4 أسبوعية و3 شهرية. النسخ اليدوية ونسخ «قبل الاستعادة» لا تُحذف تلقائياً.
- انسخ ملفات النسخ دورياً إلى وسيط خارجي (زر «تنزيل» أو من `storage\app\private\backups`).
- الاستعادة: من صفحة النسخ ← «استعادة…». تتطلب صلاحية `backups.restore` وكلمة مرورك وكتابة كلمة التأكيد.
  قبل التنفيذ تُنشأ نسخة أمان تلقائياً، وتُستبدل كل البيانات، ثم يُسجَّل خروج الجميع.
  جرّب الاستعادة على جهاز اختبار قبل أن تحتاجها فعلاً.
- بعد تحديث النظام وإضافة صلاحيات جديدة: `php artisan ohon:sync-permissions`.

## 4) الوثائق الرسمية
- أرقامها مثل `OH-REP-2026-000001` ولا يُعاد استخدام رقم بعد الإلغاء.
- لكل وثيقة نسخة أصلية محفوظة وبصمة SHA-256 وتوقيع HMAC-SHA256 بمفتاح الخادم (`OHON_SIGNING_KEY` أو `APP_KEY`، لا تغيّره بعد الإصدار).
- صفحة التحقق العامة `/verify/{الرقم}` تعيد فحص البصمة والتوقيع. رمز QR يفتح هذه الصفحة فقط ولا يُثبت صحة الوثيقة بنفسه.
- لإظهار رمز QR على الوثائق ثبّت الحزمة الاختيارية: `composer require bacon/bacon-qr-code`. بدونها تظهر الوثيقة برابط التحقق نصاً.
- فحص كل الوثائق: `php artisan ohon:verify-documents`.
- ملاحظة: التوقيع هنا HMAC بمفتاح سري على الخادم (يثبت أن الوثيقة صدرت من هذا الخادم ولم تتغير). التوقيع بمفتاح عام (RSA) مناسب لاحقاً إذا احتاجت جهات خارجية للتحقق دون الاتصال بالخادم.

## 5) بوابة المستفيدين
- مغلقة افتراضياً. في `.env`: `OHON_PORTAL_MODE=online` (بوابة عامة) أو `lan` (نفس الصفحات لكن لأجهزة الشبكة المحلية فقط).
- إن وُجدت أكثر من منظمة اكتب `OHON_PORTAL_ORG=slug-المنظمة`.
- العنوان: `/portal`. الطلبات تظهر في «الإدارة ← طلبات البوابة» وتحتاج صلاحية `portal.review`.
  لا يتغير أي سجل رسمي إلا بعد موافقة موظف. عرض البيانات يتطلب رقم الهوية ورقم الهاتف المسجّل معاً.
- بعد تغيير `.env`: `php artisan config:clear`.

## 6) أمان سريع
- كلمات مرور قوية لكل موظف، وأوقف حسابات من غادروا.
- لا تشغّل `APP_DEBUG=true` على الخادم الفعلي.
- حدّث Windows وPostgreSQL، وخذ نسخة قبل أي تحديث.
- لا تشارك ملف `.env` ولا مفاتيح النسخ.
