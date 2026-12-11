# Vero — متجر ملابس (Laravel)

متجر إلكتروني كامل بهوية **Vero** (أبيض وأسود) بواجهتين عربي/إنجليزي، وسلة وطلبات ودفع عند الاستلام/تحويل، ومساعد محلي، ولوحة إدارة بصلاحيات. الدخول (للعملاء والإدارة) بالاسم + رقم الهاتف + كلمة المرور.

| الطبقة | التقنية |
|---|---|
| التطبيق | Laravel 12 / PHP 8.3 |
| قاعدة البيانات | PostgreSQL 16 (فهارس على كل الاستعلامات الثقيلة + بحث trigram) |
| الجلسات والكاش والطابور | Redis |
| الواجهة | Vite + CSS خاص، RTL كامل، متجاوب مع الجوال |
| النشر | Docker Compose (HTTPS تلقائي) **أو** سيرفر Ubuntu عادي (Nginx + PHP-FPM + systemd) |

## هيكل المستودع

```
backend/            تطبيق Laravel 12 (app, routes, config, resources/views, public, storage, composer.json, artisan)
frontend/           أصول الواجهة (Vite): resources/css و resources/js، ويُبنى إلى backend/public/build
database/           migrations وseeders وfactories (يستخدمها Laravel مباشرة من الجذر، بلا روابط رمزية)
docker/             Caddyfile وnginx وPHP-FPM وHAProxy وentrypoint
tests/              اختبارات PHPUnit (تُشغَّل من backend/: php artisan test)
Dockerfile          بناء صورتي app وweb
docker-compose.yml  حزمة الإنتاج (+ docker-compose.scale.yml للتوسعة)
.env.example        إعدادات الإنتاج (.env.local.example للتطوير المحلي)
README.md  .gitignore
docs/  deploy/  scripts/  .github/   وثائق، سكربتات النشر والنسخ الاحتياطي، سكربتات التشغيل المحلي، CI
```
`.env` واحد في **جذر المستودع** (يقرأه Laravel وdocker compose). أوامر `composer` و`php artisan` من `backend/`، وأوامر `npm` من `frontend/`.

## تشغيل سريع بـ Docker (موصى به)

```bash
git clone <your-repo-url> vero-store && cd vero-store
cp .env.example .env
echo "APP_KEY=base64:$(openssl rand -base64 32)"   # الصق الناتج في .env مكان APP_KEY
# عدّل أيضاً في .env: APP_URL, DOMAIN, DB_PASSWORD, REDIS_PASSWORD, RESEND_API_KEY, MAIL_FROM_ADDRESS
docker compose up -d --build
docker compose exec app php artisan vero:create-admin 01000000000 --name="اسمك" --email=you@example.com
docker compose exec app php artisan db:seed --force    # اختياري: أقسام ومنتجات تجريبية
```

اربط الدومين (سجل A) بعنوان السيرفر وسيصدر Caddy شهادة HTTPS تلقائياً.
التفاصيل الكاملة والنشر بدون Docker وعبر GitHub Actions: [`docs/DEPLOYMENT.md`](docs/DEPLOYMENT.md).
عدة سيرفرات؟ الصور والإيصالات على Object Storage + CDN: [`docs/STORAGE.md`](docs/STORAGE.md). قياس السعة الحقيقية: [`docs/SCALING.md`](docs/SCALING.md).

## أكواد التحقق والدفع

- محليًا فقط: `APP_ENV=local` و`VERO_VERIFICATION_DELIVERY=local_log` مع ترك `RESEND_API_KEY` فاضي. التسجيل ودخول الإدارة يطلبوا رمز عشوائي من ٦ أرقام، يُستخدم مرة واحدة، وموجود في `backend/storage/logs/local-verification.log`. الملف خاص وممنوع ترفعه أو تشاركه. استرجاع كلمة المرور وتغيير البريد يحتاجوا البريد الحقيقي حتى محليًا.
- على الإنتاج: اضبط `RESEND_API_KEY` و`MAIL_FROM_ADDRESS` بعنوان إرسال مؤكد عند Resend. وجود المفتاح يحوّل الإرسال للبريد الحقيقي تلقائيًا؛ غيابه يمنع التحقق في الإنتاج، ولا يقبل أي رمز بديل. بعد أي تغيير في `.env` أعد إنشاء الحاويات (`docker compose up -d --force-recreate`)، أو نفّذ `php artisan config:cache` وأعد تشغيل العمليات خارج Docker. وضع Docker الأساسي مخصص للإنتاج؛ استخدم التشغيل المحلي لاختبار سجل الأكواد.
- دخول الإدارة يتطلب رمزًا حتى بعد دخول الموظف من المتجر، وتحتاج جلسة الإدارة إلى تحقق جديد بعد ٣٠ دقيقة. عند تشغيل البريد الحقيقي، الرمز المحلي وتأكيد البريد المحلي لا ينتقلان معه. في قاعدة تجريبية باقية، فعّل البريد الحقيقي أولًا وانتقل لدخول المتجر لإعادة تأكيد بريد حسابك. للإطلاق احذف سجل التجربة واستخدم قاعدة إنتاج مستقلة.
- جرّب الدفع والإلغاء والاسترداد بحسابات اختبار أولًا. التطبيق لا يرسل أمر رد أموال تلقائيًا. أي حالة غير محسومة تراجع في لوحة البوابة قبل إلغاء الطلب أو رد المخزون؛ راجع [دليل التشغيل](docs/DEPLOYMENT.md) و[Paymob](docs/PAYMOB.md).

## تطوير محلي (Linux / VS Code، بلا Redis ولا Docker)

```bash
./scripts/local-setup.sh   # إعداد كامل: .env، PostgreSQL، الحزم، migrations + بيانات تجريبية، أدمن
./scripts/local-run.sh     # http://127.0.0.1:8000  (الأدمن: /admin/login)
./scripts/local-test.sh    # PHPUnit + اختبار دخان + فحوصات أمان
```
المتطلبات والتفاصيل ومشاكل شائعة: [`docs/FEDORA-LOCAL.md`](docs/FEDORA-LOCAL.md).

## أقسام المتجر
الروابط في الشريط العلوي تعتمد على slugs الأقسام: `youth` `men` `women` `kids` `trends` (ينشئها `db:seed`). عند حذف قسم أو إخفائه يُرجع رابطه 404.
روابط `/menu/...` القديمة تُحوَّل تلقائياً (301) إلى `/shop/...` و`/product/...`.

## الوثائق
- [`docs/DEPLOYMENT.md`](docs/DEPLOYMENT.md) — النشر والتشغيل والنسخ الاحتياطي والتوسّع
- [`docs/SECURITY-HARDENING.md`](docs/SECURITY-HARDENING.md) — ما تم تحصينه
- [`docs/ADMIN.md`](docs/ADMIN.md) — دليل لوحة الإدارة والصلاحيات
- [`docs/LOCAL-RUN.md`](docs/LOCAL-RUN.md) — التشغيل المحلي (Docker أو بدونه، أي نظام)
- [`docs/LOCAL-ASSISTANT.md`](docs/LOCAL-ASSISTANT.md) — المساعد المحلي (المصدر: `vero-assistant.txt`)
- [`CHANGELOG.md`](CHANGELOG.md) — ما تغيّر في هذه المراجعة
- [`SECURITY.md`](SECURITY.md) — الإبلاغ عن الثغرات
