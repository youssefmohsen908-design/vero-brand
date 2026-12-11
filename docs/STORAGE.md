# التخزين: الصور والإيصالات (سيرفر واحد أو عدة سيرفرات)

| | سيرفر واحد (الافتراضي) | عدة سيرفرات / موازن حمل |
|---|---|---|
| صور المنتجات والبانرات | `MEDIA_DISK=public` (Docker volume) | `MEDIA_DISK=s3-public` + CDN |
| إيصالات الدفع | `RECEIPTS_DISK=private` (Docker volume) | `RECEIPTS_DISK=s3-private` |

مفاتيح الملفات (`products/…`، `banners/…`، `receipts/…`) **نفسها** في الحالتين، لذلك التحويل لا يغيّر قاعدة البيانات.

## 1) أنشئ Bucketين منفصلين (مهم للأمان)
- **`vero-media`** للصور: **خاص**، يقرأه الـ CDN فقط (CloudFront + Origin Access Control، أو Cloudflare R2 + دومين عام مربوط بالـ bucket، أو أي CDN يدعم origin خاصًا). لا تفتح الـ bucket نفسه للعموم.
- **`vero-receipts`** للإيصالات: **خاص تمامًا**، بلا CDN وبلا رابط عام. Block Public Access = ON، والتشفير الافتراضي مفعّل، وفعّل Versioning.
- مستخدم IAM / مفتاح API **واحد لكل bucket** بأقل صلاحيات: `s3:PutObject`, `s3:GetObject`, `s3:DeleteObject`, `s3:ListBucket` على ذلك الـ bucket فقط.
- Lifecycle: احذف النسخ غير الحالية بعد 30–90 يومًا، وأوقف الرفع الجزئي غير المكتمل بعد 7 أيام.

## 2) اضبط `.env`
```env
MEDIA_DISK=s3-public
RECEIPTS_DISK=s3-private
AWS_ACCESS_KEY_ID=…
AWS_SECRET_ACCESS_KEY=…
AWS_DEFAULT_REGION=eu-central-1
AWS_ENDPOINT=                      # فارغ لـ AWS S3. لـ R2: https://<account>.r2.cloudflarestorage.com (region=auto)
MEDIA_BUCKET=vero-media
MEDIA_CDN_URL=https://cdn.your-domain.example
RECEIPTS_BUCKET=vero-receipts
RECEIPTS_SSE=AES256                # اتركه فارغًا إن رفض مزوّدك هذا الـ header
```
ثم أعد بناء الصور (`composer.json` أضاف `league/flysystem-aws-s3-v3`): `bash scripts/generate-locks.sh` لتحديث `composer.lock`، ثم `docker compose up -d --build`.

## 3) انقل الملفات الموجودة (مرة واحدة، آمن لإعادة التشغيل)
```bash
docker compose exec app php artisan vero:storage-migrate --dry-run     # يعرض ما سيُنسخ
docker compose exec app php artisan vero:storage-migrate               # ينسخ ويتحقق من الحجم
docker compose exec app php artisan vero:storage-check                 # كتابة/قراءة/حذف + فحص الـ CDN + أن الإيصالات بلا رابط عام
# بعد التأكد من عمل الموقع أسبوعًا:
docker compose exec app php artisan vero:storage-migrate --delete-source
```
احتفظ بنسخة من الـ volumes القديمة (`storage_public`, `storage_private`) حتى تنتهي التجربة.

## ما الذي يحدث تقنيًا
- **الصور:** تُعاد ترميزها (JPEG/PNG/WebP) عبر GD قبل الرفع، فتُحذف بيانات EXIF/GPS وأي حمولة مخفية، وتُحفظ بأسماء عشوائية، مع `Cache-Control: public, max-age=31536000, immutable` ليخزّنها الـ CDN. روابط الصور في الصفحات تصبح `MEDIA_CDN_URL/products/…`.
- **الإيصالات:** تُرفع إلى bucket خاص مشفّر، ويراها الموظفون فقط عبر مسار الإدارة المحمي بالصلاحيات (`receipts.view`) ويسجَّل كل عرض في سجل النشاط. التطبيق يمرّر الملف مباشرة (بلا رابط موقّع) مع `no-store` و`CSP: sandbox`.
- **فشل التخزين:** إن فشل رفع إيصال لا يُنشأ الطلب ويرى العميل رسالة واضحة (لا طلب بلا إيصال بصمت)؛ وإن فشل رفع صورة يظهر خطأ في النموذج.
- الـ CSP الحالي (`img-src 'self' data: https:`) يسمح بصور الـ CDN دون تعديل.

## نسخ احتياطي
`deploy/backup.sh` ينسخ `storage/app` المحلي فقط. عند استخدام S3 اعتمد على Versioning + نسخ بين المناطق (Replication) للـ bucketين، وإلا فلا نسخة احتياطية للملفات.

## استكشاف الأخطاء
- صور مكسورة بعد التحويل: تأكد أن `MEDIA_CDN_URL` يبدأ بـ `https://` ويفتح ملفًا موجودًا (`vero:storage-check` يختبره).
- `AccessControlListNotSupported`: لا تضبط ACL عامًا؛ الكود لا يطلب `public-read`، والوصول يتم عبر سياسة الـ bucket/CDN.
- بعد تغيير `.env` في Docker: `docker compose up -d` ليُعاد بناء كاش الإعدادات.
