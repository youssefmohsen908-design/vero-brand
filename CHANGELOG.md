## Repository layout (final)

- Root: backend/ frontend/ database/ docker/ tests/ Dockerfile docker-compose.yml .env.example README.md .gitignore (plus docs/ deploy/ scripts/ .github/ and the other existing files; nothing was removed). No symlinks: Laravel reads `database/` from the root (bootstrap/app.php), PHPUnit and Composer point to `../tests` and `../database`; inside the Docker image `database/` is copied into the app folder.
- `.gitignore` extended (keys, credentials, dumps, backups, archives, uploads, backend/.env) and `scripts/check-secrets.sh` (also run by CI) fails if such a file is tracked. Both only block committing; nothing is deleted from disk.

## Local assistant: vero-assistant.txt is the real source

- `resources/ai-prompts/vero-assistant.txt` now holds every phrase, answer, link, stop word and product template; `App\Support\AssistantPrompt` parses it at runtime. A missing/broken file gives an "unavailable" reply, never an invented answer. Validate with `php artisan vero:assistant-check`.
- Product answers (price, sizes/colors, stock) come only from the database; price/size/availability questions search real product names; unknown products never get a made-up price.
- New rules: prompt-injection refusal, thanks, goodbye. Arabic and English, same language as the customer.
- Tests: `AssistantPromptTest` (file is the source, no network/API/keys, real prices, scope, insults, injection).

## Repository cleanup

- Removed the duplicated root `database/` and `tests/` (they were copies of `backend/database` and `backend/tests`). Dockerfile, .dockerignore, CI and docs updated.
- Added `docs/LOCAL-RUN.md`; `docs/LOCAL-ASSISTANT.md` rewritten.

## Security: email authentication

- Email codes are enforced: the emailed code must match (forced on in production).
- Staff / admin sign-in now has a second step: a 6-digit code emailed to the staff member's confirmed email (VERO_ADMIN_EMAIL_2FA, default true). Wrong codes are counted (5 tries), codes expire, resend is limited. Staff without a confirmed email cannot sign in: `php artisan vero:create-admin <phone> --email=you@example.com`.
- Login rate limit per account no longer includes the IP, so one account cannot be attacked from many IPs.
- Production rejects breached passwords (uncompromised rule).

# Changelog

## Setup mode for codes, failed-login alerts, cart cap

- Setup mode (`VERO_OTP_BYPASS_UNTIL_MAIL`, default true): while `RESEND_API_KEY` is empty, ANY code opens the admin verification page and activates a new customer account. The password is still required. It turns itself off when the key is added. Each use is written to the activity log (`auth.otp_bypass`). Password reset never uses it.
- Alert email to the account owner after 3 failed sign-ins within 15 minutes (at most one per hour), customers and staff.
- Cart limited to 100 different lines (`VERO_CART_MAX_LINES`) to keep sessions small.
- Test: `OtpSetupModeTest`.

## Product options, storefront, cart and discounts

- Product page: large main image, thumbnails beside it on desktop and below it on phones, and a zoom dialog (click the image; click again to zoom in).
- Options: each size and colour combination has its own stock (product_variants). Sold-out or hidden options cannot be added to the cart or ordered. Blank stock means not tracked.
- The cart identifies each line by product and option, so the same product can be bought in several sizes and colours.
- Cart and checkout show the options, prices, discount, shipping (with the free-shipping threshold) and the total. Checkout is blocked while any line needs attention (option not chosen, sold out, reduced stock, removed item).
- Discount codes (coupons): percentage or fixed, with a minimum subtotal, expiry, usage limit and on/off switch. They are applied and counted on the server, and the use is returned when the order is cancelled. Managed under Admin > Discount codes (permission coupons.manage: admin and manager).
- Listing: size, colour and in-stock filters; the filter bar is a two-column grid on phones with larger tap targets. Cards show Sold out and link to the product page when an option must be chosen.
- Admin product form: options table (size, colour, stock, available) with add and remove rows. The old colour list is kept for products without options.
- Migration 2026_12_16_000000 creates product_variants and coupons, and adds orders.discount_amount, orders.coupon_code, order_items.selected_size and order_items.variant_id.
- Tests: VariantsAndCouponsTest.

## Payments: Stripe (Visa / Mastercard) and Paymob (local, Egypt)

- Checkout now shows two payment options as cards: "Visa / Mastercard" (Stripe) first, then "Local payment in Egypt" (Paymob).
- Stripe uses the hosted Checkout page. Card numbers are entered on Stripe's page, so no card data reaches this server (PCI-friendly). No new Composer or npm package: the Stripe REST API is called directly.
- Choosing an online method places the order and opens its payment page straight away (Stripe or Paymob).
- Stripe webhook at /webhooks/stripe, verified with Stripe-Signature (HMAC-SHA256, 5-minute window). Only checkout.session.completed with payment_status "paid" marks an order paid. The amount and currency must match the order. Replays are ignored (gateway_events), and the payment confirmation email is sent once after the commit.
- A pay button reuses an open Checkout page, so double clicks never create a second payment.
- Admin: orders paid by card are not marked paid by hand (same rule as Paymob). Stripe payments appear in the same reports and alerts.
- Migration 2026_12_15_000000 adds orders.stripe_session_id, orders.stripe_payment_intent and the stripe payment method.
- Setup: STRIPE_SECRET_KEY, STRIPE_WEBHOOK_SECRET, STRIPE_CURRENCY (see .env.example). In the Stripe dashboard, add the endpoint https://YOUR-DOMAIN/webhooks/stripe with checkout.session.completed, checkout.session.async_payment_failed and checkout.session.expired.
- Currency: the amounts are sent in STRIPE_CURRENCY without conversion. Keep it at EGP only if the Stripe account can charge EGP.
- Tests: StripeCheckoutTest.

## Login from a new device: alert email with lock button

- Each account remembers the browsers it signs in from (user_devices). A device is identified by its User-Agent, not by IP, so a mobile network change does not trigger an alert.
- Sign-in from a device the account has not used before sends an alert through Resend with the device, IP address, time and a "lock account" link. The first device of an account, and accounts without an email, get no alert.
- The lock link is signed and valid for 24 hours. The link itself only shows a confirmation page: the account is locked by the POST, so email scanners and link previews cannot lock it.
- Locking sets locked_at, bumps session_version (every session ends, and the link is used up) and blocks sign-in for customers and staff.
- EnforceAccountState runs on every web request and signs out any session whose version no longer matches or whose account is locked.
- A password reset unlocks the account and ends all sessions.
- Migration 2026_12_14_000000 adds users.locked_at, users.session_version and user_devices.
- Limits: a browser update changes its User-Agent and so counts as a new device. Staff accounts receive both this alert and the admin sign-in notice.
- Tests: LoginDeviceAlertTest.

## Backend: payments, stock, mail, monitoring, reports

- Payments: each Paymob (transaction, outcome) pair is applied once. The gateway_events table has a unique key and the marker is written inside the same transaction, so a failed run is retried normally. Replayed or duplicate callbacks are ignored.
- Payments: the confirmation email is sent after a real payment (card via Paymob, or a transfer the admin marks paid), after the database commit. Card orders no longer get an email before payment. Other orders still get the order confirmation on placement. Emails list the items.
- Payments: declined payments, amount mismatches and invalid webhook signatures are written to the activity log (payment.declined, payment.amount_mismatch, payment.webhook_invalid).
- Stock: reviewed. Products are row-locked during checkout, and stock is restored once (stock_restored flag) on rejection or cancellation. No change needed.
- Email: every send attempt is written to email_logs (sent, failed with error, or skipped when keys are missing). Admin > Email shows the last 30 attempts and the failures of the last 24 hours. Mail failures never break checkout or sign-in.
- Monitoring: the admin dashboard shows failed card payments, card orders unpaid after an hour, suspicious payment notices and failed emails for the last 24 hours.
- Reports: admin > Reports (permission reports.view, given to admin and manager) shows sales by day, paid revenue by payment method, best sellers, and current stock with low-stock warnings. It can export orders as CSV. Cells starting with = + - @ are escaped against spreadsheet formula injection.
- Admin audit log: coverage was already complete for products, categories, banners, orders, payments, complaints and accounts. Reports exports are now logged too.
- Roles: reviewed the permission matrix. Staff cannot see reports, activity or payment settings. Managers can see reports.
- Tests: PaymentIdempotencyTest covers replayed callbacks, wrong amounts and a successful retry after a declined attempt.
- Migration 2026_12_13_000000 creates gateway_events and email_logs.
- Not done in this round: image storage clean-up (orphan files after gallery edits) and further database tuning. The existing search indexes and media re-encoding already cover most of that work.
- Still to run: php artisan migrate, php artisan test, and the lock-file workflow before the first deploy.

## Email: Resend (account mails), Brevo (order mails), OTP switch

- Account mails through Resend (SMTP relay, RESEND_API_KEY): email confirmation code, password reset code, password-changed notice, admin sign-in notice, admin test mail.
- Order mails through Brevo (SMTP relay, BREVO_SMTP_LOGIN / BREVO_SMTP_KEY): "order received" on placement and "order delivered" when the status becomes completed. Only sent to customers with a confirmed email.
- No new Composer or npm packages: both services are used through Laravel's SMTP mailer.
- Email is required at registration and editable in the profile. A new or changed address must be confirmed with a 6-digit code before sign-in.
- VERO_EMAIL_OTP_ENFORCED: now true by default and forced on in production (before: any 6-digit number confirmed the account). Password reset always requires the real code.
- Codes are stored as bcrypt hashes in the email_codes table, expire after VERO_EMAIL_CODE_MINUTES (15), and lock after 5 wrong tries.
- Forgot-password flow (/forgot-password and /reset-password). The answer is the same whether or not the email has an account.
- Admin panel > Email settings: sets the verification (sender) address and name used by every email, and sends a test message to the admin's own email.
- Migration 2026_12_12_000000 creates email_codes and app_settings.
- Known gap: customers have no password-change form in the profile yet (only admins do), so the password-changed notice currently fires on reset and admin change only.

## Product page and security update

- Product page redesigned to be full width and responsive on phone, tablet (portrait and landscape) and desktop: gallery and details side by side from 640px, sticky details panel from 1024px, colour options, quantity and add-to-cart, and expandable details / delivery and returns sections.
- Removed overlapping product-detail CSS rules; the gallery script now uses aria-current.
- Encrypted at rest (AES-256 with APP_KEY): payment account numbers (payment_methods.account_number) and Paymob client secrets (orders.paymob_client_secret). Existing values are encrypted by the migration 2026_12_11_000001. Back up APP_KEY: losing it makes these values unreadable, and rotating it requires APP_PREVIOUS_KEYS.
- Added SensitiveFieldEncryptionTest.
- Review result: SQL uses bound parameters and escaped LIKE input; the Paymob webhook is HMAC-SHA512 verified; sessions are encrypted with secure, HttpOnly cookies; no innerHTML sinks in the frontend; no unknown packages found in composer.json or package.json.


## 2026-12-11 — لوحة الإدارة بالعربية والإنجليزية
- لوحة الإدارة صارت ثنائية اللغة بالكامل (عربي RTL / إنجليزي LTR) وتتبع نفس زر تبديل اللغة في الموقع: تغيير اللغة من الموقع أو من اللوحة يغيّر الاثنين معًا (الجلسة واحدة)، وتبقى اللغة بعد تسجيل الخروج.
- زر تبديل اللغة (`EN` / `عربي`) في الشريط العلوي للوحة وفي صفحة دخول الإدارة.
- كل نصوص اللوحة (القائمة، الصفحات، النماذج، الرسائل، تنبيهات التأكيد، أخطاء التحقق، أسماء أيام الرسم البياني، التواريخ النسبية) انتقلت إلى `backend/resources/lang/{ar,en}/admin.php` + `validation.php`. أي نص جديد يُضاف في الملفين بنفس المفتاح (يتحقق منه اختبار).
- `AdminLocale` لم يعد يفرض العربية؛ `SetLocale` يضبط لغة Carbon أيضًا.
- اتجاه الأسهم والتنقل بين الصفحات ينعكس حسب اللغة. محتوى قاعدة البيانات (أسماء المنتجات والأقسام والبانرات) يظهر كما أُدخل لأنه مخزَّن بلغة واحدة.
- اختبارات جديدة في `tests/Feature/AdminPanelTest.php` (لم تُشغَّل في هذه البيئة لعدم توفر PHP: شغّل `./scripts/local-test.sh`).

## 2026-12-10 (3) — هيكل المستودع backend/ + frontend/
- Laravel كله في `backend/`، وأصول Vite في `frontend/` (تُبنى إلى `backend/public/build`)، و`database/` و`tests/` في الجذر (روابط رمزية داخل `backend/` كي يبقى Laravel وcomposer كما هما)، و`.env` واحد في الجذر (يقرؤه Laravel عبر `bootstrap/app.php`).
- حُدّثت Dockerfile وworkflows الـ CI وdependabot وسكربتات النشر والتشغيل المحلي والوثائق. أقفال التبعيات صارت `backend/composer.lock` و`frontend/package-lock.json`.
- لم يُشغَّل بناء Docker ولا الاختبارات في بيئة التطوير هذه: شغّل `./scripts/local-test.sh` وبناء staging قبل الرفع.

## 2026-12-10 (2) — تشغيل محلي بأمر واحد
- `scripts/local-setup.sh` و`local-run.sh` و`local-test.sh` و`.env.local.example`، وتحديث `docs/FEDORA-LOCAL.md` (الدخول بالهاتف لا البريد، ضبط `pg_hba.conf` في Fedora، لا Redis محليًا).

## 2026-12-10 — توزيع الحمل الصحيح + فصل Redis + وثيقة HA
- **PHP-FPM:** `fastcgi_pass` يعيد حلّ العنوان كل 5 ثوانٍ ويجرّب عنوانًا آخر عند الفشل؛ و`docker-compose.scale.yml` يضيف HAProxy (`fpm-lb`، `leastconn` + فحص صحة) لأن `--scale app=N` وحده لا يضمن توزيعًا متساويًا. Caddy يكتشف نسخ `web` عبر DNS (`docker/Caddyfile.scale`).
- **Redis:** فُصل إلى `redis` (جلسات/طابور/أقفال/عدّادات حدود، `noeviction`) و`redis-cache` (كاش فقط، `allkeys-lru`). متغيرات جديدة: `REDIS_CACHE_MAXMEMORY`, `REDIS_CACHE_HOST`, `CACHE_LIMITER_STORE`. مفتاح نسخة `CatalogCache` يبدأ من `time()`.
- **PgBouncer:** `LISTEN_PORT=6432` صريح، healthcheck، وخدمة `migrate` تعمل مرة واحدة (لا سباق migrations بين النسخ).
- **جديد:** `docs/HA.md` (ما هو مكرَّر وما ليس كذلك وخطة إزالة نقاط الفشل)، `deploy/restore-drill.sh` (تجربة استعادة في حاوية مؤقتة)، `deploy/failover-drill.sh` (قتل خدمة وقياس الفشل والتعافي)، `deploy/redis-watch.sh` (تنبيه امتلاء Redis).
- لا تزال Caddy وPostgres وRedis والجهاز نقاط فشل منفردة على سيرفر واحد: انظر `docs/HA.md`.

## 2026-12-09 (2) — حدود الطلبات لا تفترض أن IP = شخص
- `throttle:global` يعدّ الآن: العميل المسجّل **لكل حساب**، والزائر **لكل (IP + متصفح + لغة)**، مع سقف مرتفع لكل IP (`VERO_RATE_LIMIT_IP`). متغيرات جديدة: `VERO_RATE_LIMIT_USER`, `VERO_RATE_LIMIT_IP`, `VERO_LOGIN_IP_LIMIT`, `VERO_REGISTER_IP_LIMIT`, `VERO_ASSISTANT_LIMIT`, `VERO_RATE_LIMIT_ALLOW_IPS`. حُذفت القيمة الاحتياطية المتضاربة 240.
- محدّدات مسماة جديدة `register` و`assistant` بدل `throttle:5,1` و`throttle:30,1` لكل IP. حد الدخول للحساب (5/دقيقة) لم يتغير؛ حد IP للدخول صار 60.
- معرفة IP الزائر خلف CDN/LB: Caddy يحسبه من `CDN_TRUSTED_PROXIES` + `CLIENT_IP_HEADERS` ويمرّره في `X-Vero-Client-IP`، وnginx يصدّقه من شبكة Docker فقط، فيصير `REMOTE_ADDR` صحيحًا. في Docker لم يعد `X-Forwarded-For` مصدرًا للـ IP (لا يمكن تزويره). `TRUST_FORWARDED_FOR` للتحكم اليدوي.
- nginx: حدود أعلى (100 طلب/ث لكل IP، burst 300)، `limit_conn` 100، نموذج الدخول 30/دقيقة، دخول الإدارة منطقة مستقلة، قائمة استثناء `docker/rate-limit-allowlist.conf`، وردّ 429 سريع مع `Retry-After`. نفس التعديلات في `deploy/nginx.conf.example` مع شرح `real_ip` لـ Cloudflare/LB.
- `deploy/cdn-ranges.sh` لجلب نطاقات Cloudflare، ووثيقة `docs/RATE-LIMITING.md`، واختبارات `RateLimitTest`.

## 2026-12-09 — تخزين قابل للتوزيع + قياس أداء حقيقي
**التخزين (Object Storage + CDN)**
- أقراص جديدة `s3-public` (الصور عبر CDN) و`s3-private` (الإيصالات، بلا رابط عام، تشفير SSE)، تُختار من `.env` (`MEDIA_DISK`, `RECEIPTS_DISK`). الافتراضي بقي أقراصًا محلية فلا شيء يتغير على سيرفر واحد. حزمة جديدة: `league/flysystem-aws-s3-v3` (شغّل `scripts/generate-locks.sh` لتحديث `composer.lock`).
- `App\Support\Media` و`App\Support\Receipts` يوحّدان كل قراءة/كتابة. الصور تُعاد ترميزها (حذف EXIF/GPS وأي حمولة مخفية) وتُحفظ بأسماء عشوائية مع Cache-Control طويل للـ CDN.
- فشل التخزين لم يعد صامتًا: لا يُنشأ طلب بدون إيصال، ويظهر خطأ واضح في نموذج الصورة.
- أوامر جديدة: `vero:storage-migrate` (نقل الملفات الموجودة، آمن لإعادة التشغيل، `--dry-run`, `--delete-source`) و`vero:storage-check` (كتابة/قراءة/حذف + فحص الـ CDN + التأكد أن الإيصالات بلا رابط عام وأن الـ bucketين مختلفان).
- `VERO_REQUIRE_OBJECT_STORAGE=true` يمنع إقلاع التطبيق على أقراص محلية في بيئة متعددة السيرفرات.
- القرص `local` لم يعد يُقدَّم عبر `/storage` (`serve=false`).
- وثيقة جديدة `docs/STORAGE.md`، واختبارات `ObjectStorageTest`.

**الأداء**
- حُذفت تقديرات «25 طلب/ث لكل عامل» و«200 عامل» من `docs/SCALING.md` لأنها غير مُقاسة، واستُبدلت بمعادلات وبطريقة قياس.
- `deploy/loadtest.k6.js` يعمل الآن بمعدل طلبات ثابت ومزيج حركة واقعي ويقرأ المنتجات من sitemap؛ و`deploy/benchmark.sh` يرفع الحمل بخطوات ويكتب تقريرًا في `docs/benchmarks/`.

## 2026-12-08 — تسجيل الدخول بالهاتف
- الدخول للمتجر ولوحة الإدارة بـ **الاسم + رقم الهاتف + كلمة المرور**. رقم الهاتف فريد ويُوحَّد شكله (مسافات/شرطات/أرقام عربية). أي خطأ في الاسم أو الرقم أو كلمة المرور يعطي نفس الرسالة وبنفس الزمن.
- إلغاء المصادقة الثنائية بالكامل (الواجهات، المسارات، الأعمدة، الاختبارات).
- إلغاء البريد من الحسابات: لا تفعيل بريد ولا استعادة كلمة المرور بالبريد. استعادة كلمة المرور بواسطة صاحب المتجر: `php artisan vero:set-password <phone>`.
- أوامر artisan الآن بالهاتف: `vero:create-admin`, `vero:set-role`, `vero:set-password`.
- migration جديدة `2026_12_08_000000_phone_login_and_remove_two_factor` (توحيد الهواتف + unique، البريد اختياري، حذف أعمدة 2FA). إن وُجد حسابان بنفس الهاتف تتوقف مع رسالة تذكرهما.

## 2026-12 — مراجعة الإنتاج (Vero)

**الهوية**
- إزالة كل أثر لمشروع المطعم القديم (RICH): الإعدادات (`config/vero.php`, `VERO_*`)، أسماء الجلسة والكاش، قاعدة البيانات، المسارات، أوامر artisan، الأيقونات والنصوص.
- `/menu` → `/shop` و`/product/{id}` (مع تحويل 301 للروابط القديمة)، `MenuController` → `ShopController`، `AiRestaurantAssistant` → `AiStoreAssistant`، بادئة الطلبات `VRO-`.
- نصوص حالة الطلب والإدارة مناسبة لمتجر ملابس (منتجات/مقاسات/شحن).

**الأداء والتحمل**
- كاش للصفحة الرئيسية والأقسام وخريطة الموقع، يُفرَّغ تلقائياً عند أي تعديل من الإدارة (`CatalogCache`).
- فهارس لكل الاستعلامات الثقيلة والمفاتيح الأجنبية (PostgreSQL لا ينشئها تلقائياً) + فهارس trigram للبحث.
- لوحة الإدارة: استعلامات مجمّعة بدل تحميل كل الطلبات في الذاكرة.
- Redis للجلسات والكاش والطابور.
- جداول `jobs` و`failed_jobs`، وتنظيف تلقائي (سجل النشاط > 12 شهراً، رموز الاستعادة، المهام الفاشلة).
- سجلات يومية بحد 14 يوماً، مهلة اتصال قاعدة البيانات.

**ملفات Lock والاختبارات**
- `scripts/generate-locks.sh` (عبر Docker) وworkflow باسم *Generate lock files* لإنشاء `composer.lock` و`package-lock.json` وحفظهما؛ سكربت النشر يتوقف برسالة واضحة إن غابا، وCI يشغّل كل الاختبارات تلقائياً.

**المساعد**
- يعرّف نفسه كمساعد ذكاء اصطناعي لبراند Vero؛ «من أنت» → براند مصري، قطن مصري بجودة عالمية؛ «من صاحبك» → رجل أعمال لا يريد ذكر اسمه.
- يرد على أسئلة الهوية (من أنت، كيف حالك، كيف يمكنك مساعدتي) بلغة السؤال (عربي/إنجليزي)، ويوصل للأقسام والمنتجات (بحث بأسماء المنتجات) والدعم والمرتجع.

**الأمان**
- حد عام للطلبات لكل IP (`VERO_RATE_LIMIT`) فوق حدود الدخول والمساعد والشكاوى.
- قائمة IP اختيارية للإدارة (`VERO_ADMIN_IPS`) — الباقون يرون 404.
- Nginx: حدود طلبات واتصالات، حجب الملفات الحساسة، منع تنفيذ PHP في الرفع، رؤوس caching صحيحة.
- فئة أقسام غير موجودة ترجع 404 بدل صفحة مكررة.

**الإدارة**
- ثيم الإدارة مطابق للمتجر (أسود/أبيض، زوايا حادة، شعار Vero)، أهداف لمس أكبر على الجوال.

**النشر**
- `Dockerfile` متعدد المراحل + `docker-compose.yml` (Caddy HTTPS, Nginx, PHP-FPM, queue, scheduler, PostgreSQL, Redis).
- سكربتات السيرفر العادي (`deploy/`) تثبّت Redis وخدمة الطابور وcron للمجدول.
- GitHub Actions: CI، بناء ونشر صور Docker إلى GHCR، نشر SSH يدوي.

## Product detail gallery and colour options (2026-12-11)
- Product detail pages now show a large product photo with selectable thumbnails and a responsive desktop/mobile layout.
- Admin product forms support uploading multiple additional product photos and managing comma-separated available colours.
- Existing and new products default to white, black, and brown; the admin can add or remove colour names.
- The selected colour is validated against the product's current options, stored in the cart, and saved/displayed on the resulting order.
- The admin header language control is explicitly labelled Arabic / English.
- Added a forward-only migration for product gallery images, available colours, and order-item colour selections.
