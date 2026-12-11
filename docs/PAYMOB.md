# Card payments with Paymob (Visa / Mastercard)

Customers who pick **Bank card** at checkout are sent to Paymob's hosted payment page, where they type the card
number, expiry date, CVV and name and see the amount. Card data never reaches this server (PCI DSS), and only Paymob's
signed callback can mark the order **Paid**. After payment the order page shows
"Thank you for using Vero Market ... we will contact you about receiving your order" (Arabic or English).

## Setup
1. Paymob dashboard: create a **Card** payment integration and note its **Integration ID**. Copy the **Secret key**, **Public key** and **HMAC secret** (Settings > Account Info).
2. In `.env`: `PAYMOB_SECRET_KEY`, `PAYMOB_PUBLIC_KEY`, `PAYMOB_HMAC_SECRET`, `PAYMOB_INTEGRATION_IDS` (see `.env.example`). Without all four, the card option stays hidden.
3. In the Paymob integration settings set **Transaction processed callback** to `https://YOUR-DOMAIN/webhooks/paymob`.
4. `php artisan migrate` (adds the card method and the Paymob columns), then restart / rebuild.
5. Test with Paymob's **test** keys and test cards before using live keys. Make one successful and one declined payment and check the order page and the admin panel.

## How an order moves
`pending_payment` becomes `paid` only after a signed, matching success callback. A decline can reuse the existing hosted page while its link is current, but does not start a new intention. Checkout waits if a previous attempt cannot be confirmed. Only untouched Paymob orders automatically cancel and return stock after `PAYMOB_UNPAID_EXPIRY_MINUTES` (default 60). A late collection moves to `payment_review` instead of `paid`, with no payment confirmation email. Staff cannot mark card orders paid by hand or fulfill payments flagged for review.

Provider references: [Create Intention](https://developers.paymob.com/paymob-docs/intention-apis/create-intention), [Transaction Callbacks](https://developers.paymob.com/paymob-docs/manage-callback/transaction-callbacks).

## التسوية قبل الإلغاء

الإشعار يطابق معرّف الطلب المحفوظ من واجهة Paymob؛ مرجع التاجر وحده لا يكفي. لا تعتمد على علامة `failed` لإثبات أن رابط الدفع لم يعد صالحًا. التطبيق يحجز المخزون بعد بدء محاولة Paymob ولا يُنهيها تلقائيًا، لأن المشروع لا يتضمن بعد واجهة مؤكدة لإقفال رابطها والتحقق من كل تحصيل أو استرداد. لا تطلب دفع طلب بديل لنفس المشتري قبل مراجعة لوحة Paymob. تابع الطلبات المعلقة وتنبيهات التسوية يدويًا، ولا تعدّل قاعدة البيانات أو المخزون بلا إجراء تشغيل موثق. رد الأموال من لوحة البوابة ومطابقة مبلغ الرد عمليتان يدويتان؛ لا تستخدم التقرير ككشف تسوية Paymob. خلي الدفع الفعلي مقفول لحد ما تختبر وتجهّز الإجراء مع المزود.
