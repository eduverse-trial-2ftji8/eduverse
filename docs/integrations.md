# التكاملات: إيه الجاهز، وإيه اللي محتاج مفاتيح

كل تكامل مبني على **محوّل (adapter)**: فيه نسخة sandbox شغالة بدون أي مفاتيح، ونسخة حقيقية بتتفعّل بمتغيرات بيئة. يعني المنصة بتشتغل كاملة من أول يوم، ولما تحط المفاتيح بتتحول للمزوّد الحقيقي بدون أي تغيير في الكود.

في أي وقت، المدرس يقدر يشوف حالة كل تكامل من:
`GET /api/v1/teacher/integrations` أو من صفحة **الإعدادات ← التكاملات**.

## 1. رفع الملفات والتخزين

- القرص الافتراضي: `local` (مجلد `storage/app`)، وبيشتغل على S3 أو أي تخزين متوافق.
- حصة تخزين لكل مساحة: بتتراجع قبل كل رفع وترجع خطأ `storage_limit` لو اتعدت.
- الرفع من: مكتبة المدرس، شعار المساحة، مرفقات الدرس، تسليم الواجب، مرفقات التذاكر.

| المتغير | الوظيفة |
| --- | --- |
| `EDUVERSE_STORAGE_DISK` | `local` أو `s3` |
| `EDUVERSE_MAX_UPLOAD_MB` | أقصى حجم للملف (افتراضي 25) |
| `AWS_ACCESS_KEY_ID` / `AWS_SECRET_ACCESS_KEY` / `AWS_BUCKET` / `AWS_DEFAULT_REGION` | بيانات S3 |

## 2. البريد الإلكتروني

كل الرسائل مبنية بقوالب عربية RTL: دعوة فريق، استعادة كلمة المرور، فاتورة، إيصال دفع، إعلان، شهادة، رد دعم.

- افتراضيًا `MAIL_MAILER=log` (الرسائل تتكتب في اللوج، مناسب للتطوير).
- للتفعيل الحقيقي: `MAIL_MAILER=smtp` + `MAIL_HOST` / `MAIL_PORT` / `MAIL_USERNAME` / `MAIL_PASSWORD` / `MAIL_ENCRYPTION`.
- إعلانات الجمهور الكبير بتتبعت في الطابور (`SendAnnouncementEmails`) — شغّل worker: `php artisan queue:work`.

## 3. مستندات PDF

- مولّد PDF داخلي (TCPDF) بيدعم العربي RTL: فاتورة، إيصال، شهادة، تقرير مالي.
- تخصيص: `EDUVERSE_PDF_COMPANY`، `EDUVERSE_PDF_SUPPORT_EMAIL`، `EDUVERSE_PDF_FOOTER`.

## 4. الاجتماعات (Zoom / Google Meet)

- `MeetingProvider` بواجهة واحدة: `fake` (روابط تجريبية للاختبار)، `zoom`، `google_meet`.
- كل مزوّد له اختبارات sandbox؛ التفعيل بمتغيرات:
  - Zoom: `ZOOM_ACCOUNT_ID`، `ZOOM_CLIENT_ID`، `ZOOM_CLIENT_SECRET`.
  - Google Meet: `GOOGLE_MEET_CREDENTIALS_PATH` (ملف service account).
- بدون مفاتيح: الحصص بتتجدول عادي وبتاخد رابط تجريبي، وواجهة المدرس بتقول إن المزوّد مش مفعّل.

## 5. التحقق بخطوتين (2FA)

- TOTP متوافق مع Google Authenticator، بالإضافة لـ 8 أكواد استرجاع تُعرض مرة واحدة.
- التفعيل من: **الإعدادات ← الأمان**.
- تسجيل الدخول بيرجع `two_factor_required` + `challenge_token`، والتحقق عبر `POST /auth/2fa/verify`.
- إعدادات: `EDUVERSE_TWO_FACTOR_ISSUER`، ومعدل المحاولات `LOGIN_THROTTLE`.

## 6. SMS وواتساب

- `SmsGateway`: `log` (تطوير) أو `twilio`.
- `WhatsAppGateway`: `log` أو `cloud` (WhatsApp Cloud API).
- المتغيرات: `TWILIO_ACCOUNT_SID` / `TWILIO_AUTH_TOKEN` / `TWILIO_FROM_NUMBER`، و`WHATSAPP_PHONE_NUMBER_ID` / `WHATSAPP_TOKEN`.

## 7. النطاقات المخصصة

- إضافة نطاق من **الإعدادات ← النطاقات**، المنصة بترجع سجل TXT المطلوب، والتحقق بيتم عبر `DnsResolver` (قابل للاستبدال في الاختبارات).
- `EDUVERSE_DOMAIN_TXT_PREFIX` بيتحكم في بادئة السجل (افتراضي `_eduverse`).

## 8. المدفوعات والفيديو والذكاء الاصطناعي

| التكامل | Sandbox | حقيقي |
| --- | --- | --- |
| المدفوعات | `fake` | `PAYMOB_*` أو `FAWRY_*` |
| الفيديو | `fake` | `BUNNY_STREAM_*` أو `MUX_*` |
| الذكاء الاصطناعي | `ExtractiveProvider` (بدون مفتاح) | `OPENAI_API_KEY` |

## خطوات التفعيل السريعة

1. انسخ `api/.env.example` إلى `api/.env`.
2. حط مفاتيح المزوّد اللي عايزه (ابدأ بالبريد والتخزين).
3. `php artisan config:clear && php artisan queue:restart`.
4. اتأكد من صفحة **الإعدادات ← التكاملات**: لازم كل صف يبقى "جاهز".
