# تشغيل واختبار Vero محليًا على Linux (Fedora) من VS Code

> هيكل المستودع: `backend/` تطبيق Laravel، `frontend/` أصول Vite (CSS/JS)، و`database/` و`tests/` في الجذر، و`.env` واحد في الجذر. أوامر `php artisan` و`composer` تُنفَّذ من `backend/`، وأوامر `npm` من `frontend/`. التشغيل المحلي بلا Redis ولا Docker (الجلسات والكاش والطابور على قاعدة البيانات).

## 1) المتطلبات (مرة واحدة)
```bash
sudo dnf install -y php php-cli php-mbstring php-pgsql php-pdo php-xml php-curl php-zip php-gd php-bcmath php-intl \
  composer nodejs npm git unzip openssl postgresql-server postgresql-contrib
sudo postgresql-setup --initdb        # إن قال إن المجلد غير فارغ فالقاعدة مهيّأة مسبقًا: تجاهله
sudo systemctl enable --now postgresql
# Fedora يستخدم ident للاتصال عبر 127.0.0.1؛ نحوّله لكلمة مرور:
sudo sed -i 's/ident$/scram-sha-256/' /var/lib/pgsql/data/pg_hba.conf && sudo systemctl restart postgresql
```
المطلوب PHP 8.3 أو أحدث وNode 20 أو أحدث.

## 2) الإعداد بأمر واحد
افتح المجلد في VS Code (`code .`) ثم Terminal (`` Ctrl+` ``):
```bash
./scripts/local-setup.sh
```
ينشئ `.env` محليًا بكلمة مرور قاعدة عشوائية، ويُنشئ مستخدم وقاعدتي `vero_store` و`vero_test`، ويثبّت الحزم، ويشغّل الـ migrations مع البيانات التجريبية، ويبني الواجهة، ويعرض إنشاء حساب الأدمن. آمن لإعادة التشغيل ولا يستبدل `.env` الموجود.

## 3) التشغيل
```bash
./scripts/local-run.sh
```
- الموقع: <http://127.0.0.1:8000>
- الأدمن: <http://127.0.0.1:8000/admin/login> (الاسم + الهاتف + كلمة المرور)
- حساب أدمن جديد: `cd backend && php artisan vero:create-admin 01000000000 --name="Vero Admin" --email=you@example.com` (كلمة المرور 12 حرفًا فأكثر، تُطلب بدون إظهارها)

## 4) الاختبار
```bash
./scripts/local-test.sh
```
يشغّل: اختبارات PHPUnit، وفحص المسارات والـ migrations، واختبار دخان حيًّا للصفحات (الرئيسية، المتجر، الدخول، التسجيل، دخول الأدمن، `/up`)، وفحوصات أمان (`/admin` مغلق بدون دخول، `.env` و`.git` و`composer.json` وسجلات التطبيق غير ظاهرة، ترويسات CSP وX-Frame-Options وغيرها). يخرج بقيمة غير صفرية عند أي فشل.

اختبارات يدوية مقترحة في المتصفح: تسجيل عميل، تصفح قسم، إضافة للسلة، إنشاء طلب (دفع عند الاستلام)، ثم من الأدمن: تغيير حالة الطلب، إضافة منتج وقسم وبانر، وتغيير إعدادات الدفع.

## مشاكل شائعة
| العرَض | الحل |
|---|---|
| `could not find driver` | `sudo dnf install php-pgsql` |
| `password authentication failed` أو `ident` | خطوة `pg_hba.conf` أعلاه، ثم أعد `./scripts/local-setup.sh` |
| تسجيل الدخول يعيدك للصفحة نفسها | في `.env` يجب `SESSION_SECURE_COOKIE=false` ثم `php artisan config:clear` |
| تغيّر `.env` ولا يظهر أثر | `php artisan config:clear` |
| اختبارات تفشل بخطأ قاعدة `vero_test` | أعد `./scripts/local-setup.sh` (ينشئها) |
| 429 بعد محاولات دخول خاطئة | انتظر دقيقة (حد 5 محاولات/دقيقة للحساب) |
| تحذيرات `Deprecated` من PHP 8.5 | لا تمنع التشغيل |

## للإنتاج
لا تستخدم `.env.local.example`. اتبع [`DEPLOYMENT.md`](DEPLOYMENT.md) (Docker + Caddy) و[`HA.md`](HA.md) و[`SECURITY-HARDENING.md`](SECURITY-HARDENING.md).
