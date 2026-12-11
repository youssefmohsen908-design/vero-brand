# التشغيل المحلي · Run locally

## الطريقة 1: Docker (تعمل على Windows وmacOS وLinux)
المتطلبات: Docker Desktop فقط.
```bash
cp .env.example .env
# عدّل في .env: APP_KEY (انظر أدناه) وDB_PASSWORD وREDIS_PASSWORD وAPP_URL=https://localhost وRESEND_API_KEY وMAIL_FROM_ADDRESS
openssl rand -base64 32             # الصق الناتج هكذا: APP_KEY=base64:<الناتج>
docker compose up -d --build
docker compose exec app php artisan vero:create-admin 01000000000 --name="اسمك" --email=you@example.com
docker compose exec app php artisan db:seed --force     # اختياري: أقسام ومنتجات تجريبية
```
> مع التشغيل المحلي فقط، اضبط `APP_ENV=local` و`VERO_VERIFICATION_DELIVERY=local_log` واترك `RESEND_API_KEY` فاضي، والرمز يظهر في `backend/storage/logs/local-verification.log`. ملف Docker الأساسي يعمل في وضع الإنتاج ويتطلب مفتاح Resend.

## الطريقة 2: Linux بدون Docker (Fedora وغيرها)
```bash
./scripts/local-setup.sh     # يجهّز .env وPostgreSQL والاعتمادات والبيانات التجريبية
./scripts/local-run.sh       # يشغّل الموقع على http://127.0.0.1:8000
./scripts/local-test.sh      # الاختبارات + فحوصات الأمان
```
التفاصيل والمتطلبات: `docs/FEDORA-LOCAL.md`.

## الطريقة 3: يدوياً (أي نظام: PHP 8.3 وComposer وNode 22 وPostgreSQL 16)
```bash
cp .env.local.example .env           # ثم ضع DB_PASSWORD وأنشئ قاعدتي vero_store وvero_test
cd backend && composer install && php artisan key:generate
php artisan migrate --seed && php artisan vero:create-admin 01000000000 --email=you@example.com
cd ../frontend && npm ci && npm run build
cd ../backend && php artisan serve
```
## الاختبارات
```bash
cd backend && php artisan test
php artisan vero:assistant-check     # يتحقق من ملف تعليمات المساعد
```
## ملاحظات
- لوحة الإدارة: `/admin/login` (الاسم + الهاتف + كلمة المرور + رمز الإيميل).
- لا تضع `.env` في GitHub أبداً (مُستثنى في `.gitignore`).
