# حدود الطلبات (Rate limiting) — التصميم وكيف تضبطه

## المشكلة التي حُلّت
1. كان `throttle:global` يعدّ **كل IP كأنه شخص واحد** (`VERO_RATE_LIMIT` لكل IP). عدة أشخاص خلف IP واحد (شبكات الجوال NAT، المكاتب، المقاهي، الجامعات) كانوا يستهلكون حصة بعضهم ويأخذون 429. (ملاحظة: القيمة في `config/vero.php` كانت 600 بينما قيمة احتياطية في `AppServiceProvider` كانت 240، فاختلف السلوك حسب وجود `.env`.)
2. خلف CDN أو Load Balancer يرى nginx والتطبيق **عنوان الـ CDN** لا الزائر، فيشترك كل الزوار في حدّ واحد (ويفشل تقييد لوحة الإدارة بـ IP وسجل النشاط يسجّل IP خاطئ).

## الحلول
### 1) من نعدّ؟ (في التطبيق)
| الفئة | المفتاح | الافتراضي |
|---|---|---|
| عميل مسجّل الدخول | **الحساب** | `VERO_RATE_LIMIT_USER=1200`/دقيقة |
| زائر | **الزائر** = IP + المتصفح + اللغة | `VERO_RATE_LIMIT=600`/دقيقة |
| كل الزوار خلف IP واحد | سقف مرتفع جدًا لكل IP | `VERO_RATE_LIMIT_IP=6000`/دقيقة (`0` = إيقاف) |
| تسجيل الدخول | الحساب (5/دقيقة، لم يتغير) + IP | `VERO_LOGIN_IP_LIMIT=60` (كان 20) |
| إنشاء حساب | IP | `VERO_REGISTER_IP_LIMIT=20` (كان 5) |
| المساعد الذكي | المستخدم أو الزائر (+ سقف IP ×10) | `VERO_ASSISTANT_LIMIT=30` |

- `robots.txt` و`sitemap.xml` و`favicon.svg` لا تُعدّ أبدًا.
- حد الحساب هو الصارم ضد تخمين كلمات المرور؛ حد الـ IP مجرد سقف ضد جهاز واحد يغرق الموقع. من يبدّل User-Agent ليتهرب يوقفه سقف الـ IP ثم nginx/CDN.
- **قائمة الاستثناء** `VERO_RATE_LIMIT_ALLOW_IPS=203.0.113.10,198.51.100.0/24` لعناوين موثوقة (مراقبة، مكتبك، جهاز الـ benchmark). أضفها أيضًا في `docker/rate-limit-allowlist.conf` ثم `docker compose exec web nginx -s reload`. أبقِ القائمة قصيرة.
- عند التجاوز: HTTP 429 مع `Retry-After` وصفحة الخطأ العربية/الإنجليزية.

### 2) nginx: فرامل للفيضانات لا قواعد عدالة
قيم أعلى وتُحسب على **IP الزائر الحقيقي**: `vero_general` = 100 طلب/ث (= 6000/دقيقة) مع burst 300، `limit_conn` = 100، نموذج الدخول 30/دقيقة (burst 15)، دخول الإدارة 10/دقيقة. الملفات الثابتة لا تُحدّ. ردّ 429 سريع مع `Retry-After`، ويظهر الحجب في السجل كتحذير (`grep "limiting requests"`).

### 3) معرفة IP الزائر الحقيقي (Docker: Caddy ← nginx ← PHP)
- Caddy هو الوحيد الذي يقرر من هو الزائر، ويمرّره في ترويسة واحدة `X-Vero-Client-IP` (تُستبدل دائمًا فلا يزوّرها العميل). nginx يصدّقها من شبكة Docker الخاصة فقط، فيصير `REMOTE_ADDR` في PHP هو الزائر.
- **ترويسة `X-Forwarded-For` لم تعد مصدر الحقيقة في Docker** (`TRUSTED_PROXIES="*"` مع تجاهل `X-Forwarded-For`)، فلا يستطيع زائر اختيار IP يريده. عند قائمة وكلاء صريحة (غير `*`) يبقى السلوك القديم؛ ويمكن فرضه بـ `TRUST_FORWARDED_FOR=true|false`.
- الافتراضي «لا نثق بأحد» (نطاق TEST-NET `192.0.2.0/24` في `CDN_TRUSTED_PROXIES`)، وهو الصحيح عند الاتصال المباشر بالسيرفر.

## الإعداد حسب بنيتك
**مباشرة بلا CDN:** لا تفعل شيئًا.

**Cloudflare أمام Caddy:**
```bash
deploy/cdn-ranges.sh cloudflare      # يطبع سطرين جاهزين للصق في .env
# CDN_TRUSTED_PROXIES="173.245.48.0/20 ..."
# CLIENT_IP_HEADERS=CF-Connecting-IP
docker compose up -d caddy
```
(Cloudflare يغيّر نطاقاته أحيانًا: أعد التشغيل كل بضعة أشهر. اجعل جدار السيرفر يقبل 80/443 من نطاقات Cloudflare فقط، وإلا يستطيع أحد الاتصال بالسيرفر مباشرة وتزوير `CF-Connecting-IP`.)

**Load Balancer على شبكة خاصة (AWS ALB وغيره):** `CDN_TRUSTED_PROXIES=private_ranges` و`CLIENT_IP_HEADERS=X-Forwarded-For`، وتأكد أن LB يضيف الترويسة ويستبدل ما يرسله العميل.

**نشر Ubuntu بلا Docker:** افتح `deploy/nginx.conf.example` وفعّل كتلة `set_real_ip_from` + `real_ip_header` المناسبة (`deploy/cdn-ranges.sh cloudflare --nginx` يطبع أسطر Cloudflare).

## تحقق (دقيقتان)
1. `docker compose logs web --tail 5` (أو `tail /var/log/nginx/access.log`): العمود الأول يجب أن يكون **IP الزائر** لا IP الـ CDN أو Caddy أو 172.x. إن رأيت IP الـ CDN فـ `CDN_TRUSTED_PROXIES`/`CLIENT_IP_HEADERS` ناقصان.
2. سجّل دخولًا كمدير ثم افتح «سجل النشاط»: يجب أن يطابق IP جهازك.
3. من جهازين مختلفين خلف نفس الشبكة، استهلك حصة أحدهما (`VERO_RATE_LIMIT=5` مؤقتًا في staging): الآخر لا يتأثر.
4. إن فعّلت `VERO_ADMIN_IPS` تأكد أنك ما زلت تدخل `/admin` بعد وضع CDN.

## ضبط
- زيادة 429 لمستخدمين حقيقيين: ارفع `VERO_RATE_LIMIT`/`VERO_RATE_LIMIT_USER`، لا `VERO_RATE_LIMIT_IP` أولًا. لشبكة جوال كبيرة جدًا ارفع الأخير أو اجعله `0` واعتمد على CDN/WAF.
- الحماية الحقيقية من الهجمات الكبيرة (DDoS) تكون عند الـ CDN/WAF (قواعد Rate limiting لمسارات `/login` و`/register` والبحث)، لا في PHP.
- نتيجة benchmark من جهاز واحد تصطدم بحدود الـ IP: أضف عنوان جهاز الاختبار للقائمة المستثناة (انظر `docs/SCALING.md`) ولا تعطّل الحدود عن الجميع.
- لا يوجد سجل «من حُجب» داخل التطبيق: راقب 429 في `docker compose logs web` (حجب nginx) وفي مقاييس الـ CDN.
