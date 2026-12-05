# المدفوعات والمالية

## التدفّق الكامل

```
الطالب يضغط "دفع"
   └─▶ POST /student/invoices/{id}/pay  (أو /student/enroll لكورس بسعر)
         └─▶ PaymentService::checkout()
               ├─ GatewayManager::driver(provider)   // paymob | fawry | fake
               ├─ ينشئ Payment(status=pending, provider_ref)
               └─ يرجّع redirect_url للبوابة

الطالب يكمل الدفع على البوابة
   └─▶ البوابة تنادي POST /payments/webhook/{provider}
         └─▶ PaymentService::handleWebhook()
               ├─ Gateway::verifyWebhook()  // HMAC / توقيع
               ├─ PaymentEvent::firstOrCreate(event_id)   // idempotency
               ├─ مقارنة المبلغ بالفاتورة → mismatch = رفض
               ├─ Invoice.status = paid + paid_at
               ├─ LedgerEntry: debit gateway / credit teacher
               ├─ LedgerEntry: commission
               ├─ TeacherBalance: pending → available
               └─ CourseEnrollment(active) لو الفاتورة لكورس
```

## قواعد لا تُخترق

1. **الحالة `paid` لا تُكتب من العميل أبدًا** — فقط من webhook موقّع (أو `sandboxComplete` في وضع الاختبار).
2. **Idempotency:** نفس `event_id` من البوابة يتعالج مرة واحدة (`payment_events` unique).
3. **مطابقة المبلغ:** أي فرق بين مبلغ الحدث وإجمالي الفاتورة يُرفض ويُسجَّل.
4. **التوقيع:** كل بوابة تتحقق من توقيعها قبل أي كتابة (`GatewayNotConfiguredException` لو المفاتيح ناقصة).
5. **القيود المزدوجة:** كل مبلغ يدخل أو يخرج له صفّان في `ledger_entries` (debit/credit) مع `reference`.

## البوابات

| السائق | الحالة | المطلوب |
| --- | --- | --- |
| `fake` | يعمل بالكامل الآن | لا شيء. يستخدم سرًّا من `EDUVERSE_FAKE_GATEWAY_SECRET` لتوقيع الـ webhook |
| `paymob` | محوّل جاهز | `PAYMOB_API_KEY`, `PAYMOB_INTEGRATION_ID`, `PAYMOB_HMAC_SECRET`, `PAYMOB_IFRAME_ID` |
| `fawry` | محوّل جاهز | `FAWRY_MERCHANT_CODE`, `FAWRY_SECURITY_KEY`, `FAWRY_BASE_URL` |

المفاتيح في `.env` فقط، ومش موجودة في الكود ولا في الشات. `GET /payments/providers` بيرجّع
البوابات المتاحة وحالة التهيئة لكل واحدة.

## العمولة والتسوية

- نسبة العمولة لكل مستأجر في `tenants.commission_rate` (أو من الخطة).
- `GET /teacher/finance/summary` بيرجّع الرصيد المتاح، المعلّق، آخر 20 قيد، ونتيجة المطابقة.
- `POST /teacher/payments/{payment}/refund` (صلاحية `finance.manage`) بيسجّل استرداد + قيد عكسي.
- `PaymentService::reconcile()` يقارن مجموع المدفوعات المدفوعة مع مجموع القيود ويكشف أي فرق.

## الفواتير

- رقم الفاتورة متسلسل لكل مستأجر، والعملة من المستأجر أو الكورس.
- `subtotal + tax - discount = total`، والاستحقاق `due_at` اختياري.
- حالة الفاتورة: `unpaid` → `paid` / `partially_refunded` / `refunded` / `void`.

## وضع الاختبار (Sandbox)

بدون أي مفاتيح خارجية:

```bash
# 1) اطلب دفع
curl -X POST http://localhost:8000/api/v1/student/invoices/1/pay \
  -H "Authorization: Bearer $TOKEN" -H "X-Tenant: 1" -H "Accept: application/json"

# 2) كمّل الدفع بالمحاكاة الموقّعة (تشتغل فقط لو APP_ENV != production)
curl "http://localhost:8000/api/v1/payments/sandbox/<provider_ref>/complete?signature=<sig>"
```

بعدها الفاتورة تبقى `paid` والاشتراك في الكورس يتفعّل — من نفس مسار الـ webhook الحقيقي،
فالسلوك المختبر هو سلوك الإنتاج.
