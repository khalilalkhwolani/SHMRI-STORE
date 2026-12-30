# متجر الشمري للبلاستيك — SHMRI Store

[افتح فرع المتجر الإلكتروني الكامل](https://github.com/khalilalkhwolani/SHMRI-STORE/tree/codex/complete-shmri-store-v1) للاطّلاع على السلة وإتمام الشراء والتوصيل وتتبع الطلبات والفواتير والمرتجعات. الدفع التجريبي لا يُجري تحصيلًا حقيقيًا.

تخص تعليمات التشغيل التالية النسخة التأسيسية في فرع `main`.

**الإصدار:** V1 Foundation (كتالوج + استفسارات + لوحة إدارة)  
**السوق:** المملكة العربية السعودية  
**اللغة:** العربية RTL  
**التشغيل المحلي:** Windows + Laragon/PHP CLI + PostgreSQL المثبت محليًا. **لا يحتاج Docker.**

## 1. المتطلبات
- PHP 8.3 أو أحدث، مع الامتدادات الموضحة أدناه.
- Composer 2.
- Node.js 22.12 أو أحدث + npm.
- PostgreSQL 18، وخدمة Windows تعمل.
- اتصال إنترنت أول مرة لتنزيل حزم Composer وnpm.

> Laravel 13 يدعم PHP 8.3 فأحدث. تم ضبط `composer.json` في هذه النسخة على `^8.3` حتى يتوافق مع PHP 8.3.16 الموجود في بيئتك. Filament 5 يتطلب PHP 8.2+ وLaravel 11.28+.

## 2. فحص البيئة
افتح PowerShell داخل مجلد المشروع ونفّذ:
```powershell
Set-ExecutionPolicy -Scope Process Bypass
.\scripts\check-environment.ps1
```
يجب توفر امتدادات PHP: `bcmath`, `ctype`, `curl`, `dom`, `fileinfo`, `gd`, `intl`, `mbstring`, `openssl`, `pdo`, `pdo_pgsql`, `tokenizer`, `xml`, `zip`.

إذا لم يظهر `psql`، فهذا لا يعني أن خادم PostgreSQL غير مثبت. الخدمة قد تعمل لكن مجلد `bin` غير مضاف إلى PATH. يمكن استخدام pgAdmin لإنشاء قواعد البيانات، أو إضافة مجلد PostgreSQL 18 `bin` إلى PATH بعد معرفة مساره من خصائص الخدمة.

## 3. إنشاء قاعدة البيانات والمستخدم
الخدمة عندك اسمها `postgresql-x64-18` وحالتها Running. افتح pgAdmin واتصل بالخادم المحلي، ثم افتح Query Tool على قاعدة `postgres`.

افتح `database/local-setup.sql`، واستبدل قيمة كلمة المرور الوهمية بكلمة مرور محلية قوية. نفّذ أمر `CREATE ROLE` وحده أولًا، ثم نفّذ كل أمر `CREATE DATABASE` منفصلًا (لا تنفذ أوامر إنشاء قواعد البيانات داخل transaction). ستنشأ:
- `shmri_store` لبيانات المتجر.
- `shmri_test` للاختبارات.
- مستخدم قاعدة بيانات محدود باسم `shmri_app`.

لا تستخدم حساب `postgres` الإداري في ملف `.env` الخاص بالتطبيق.

## 4. إعداد ملف البيئة
شغّل:
```powershell
Copy-Item .env.example .env
```
ثم افتح `.env` واضبط:
```dotenv
DB_CONNECTION=pgsql
DB_HOST=127.0.0.1
DB_PORT=5432
DB_DATABASE=shmri_store
DB_USERNAME=shmri_app
DB_PASSWORD=ضع_نفس_كلمة_المرور_التي_أنشأتها
```
اترك `STORE_MODE=inquiry` و`STORE_SALES_ENABLED=false` كما هما. لا تفعّل الشراء والدفع؛ فهذه النسخة لا تحتوي بعد على Checkout أو بوابة دفع أو شحن أو فواتير ضريبية.

## 5. التثبيت
بعد إعداد قاعدة البيانات وملف `.env` نفّذ:
```powershell
Set-ExecutionPolicy -Scope Process Bypass
.\scripts\setup.ps1
```
يقوم السكربت بفحص الإصدارات والامتدادات، ثم تثبيت Composer وnpm، وتوليد مفتاح التطبيق، وتشغيل migrations، وبناء الواجهة، ثم يطلب إنشاء حساب المالك. لا يحذف قواعد البيانات ولا يعيد إنشاءها.

## 6. التشغيل اليومي
افتح نافذتي PowerShell داخل مجلد المشروع.

النافذة الأولى:
```powershell
php artisan serve
```

النافذة الثانية:
```powershell
npm run dev
```

ثم افتح:
- المتجر: http://127.0.0.1:8000
- لوحة الإدارة: http://127.0.0.1:8000/admin

## 7. الاختبارات
أنشئ قاعدة `shmri_test` كما في الخطوة 3، ثم:
```powershell
php artisan test
vendor\bin\pint --test
npm run typecheck
npm run build
npx playwright install chromium
npm run test:e2e
```

## 8. ما الذي تحتويه V1 فعليًا؟
- الصفحة الرئيسية وكتالوج المنتجات.
- التصنيفات والبحث والتصفية والترتيب.
- تفاصيل المنتج والصور والمواصفات.
- إرسال استفسارات العملاء.
- لوحة Filament لإدارة المنتجات والتصنيفات والبنرات والصفحات والاستفسارات.
- سجل حركات المخزون وخدمة تعديل المخزون.
- إدارة حسابات موظفي الإدارة والأدوار الأساسية.

## 9. ما الذي لم ينفذ بعد؟
السلة، Checkout، الطلبات الفعلية، حسابات العملاء، الدفع الإلكتروني، تكامل الشحن، الفوترة الضريبية وZATCA. لذلك هذه الحزمة **ليست متجرًا جاهزًا لاستقبال مدفوعات أو طلبات شراء حقيقية**. هي أساس V1 للكتالوج والاستفسارات والإدارة، ويجب استكمال الوظائف والاختبارات قبل الإطلاق التجاري.

## 10. الملفات والاعتماديات
لا يحتوي ZIP على `vendor` أو `node_modules` أو lockfiles؛ ينزلها Composer وnpm في أول تثبيت. احتفظ بملفي `composer.lock` و`package-lock.json` الناتجين في Git بعد حل الاعتماديات ومراجعتها.
