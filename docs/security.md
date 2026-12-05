# الأمان

## المصادقة

- **Sanctum personal access tokens** (Bearer). التوكن بيتخزّن في `personal_access_tokens` مع
  `abilities` و`last_used_at`، وينتهي بتسجيل الخروج (`POST /auth/logout` يمسح التوكن الحالي).
- كلمات المرور بـ bcrypt (Laravel default)، وسياسة `min:8` على التسجيل وتغيير كلمة المرور.
- `POST /auth/password` يتطلب كلمة المرور الحالية.
- تسجيل محاولات الدخول في `login_history`، والدعوات في `invitations` مع `expires_at`.

## التصريح (Authorization)

- RBAC: `roles` + `permissions` + جدول ربط، 17 صلاحية و16 دور في `RolePermissionSeeder`.
- الصلاحيات المستخدمة في الراوتس: `students.view/manage`, `courses.view/manage`, `exams.view/manage/grade`,
  `finance.view/manage`, `groups.manage`, `attendance.manage`, `sessions.manage`, `staff.manage`,
  `branding.manage`, `announcements.manage`, `leads.manage`.
- `EnsurePlatformStaff` يحمي كل مسارات `/admin/*` (Super Admin فقط، ليس صاحب مساحة).
- **كل** مسار تابع لمستأجر يمر بـ `ResolveTenant` (عضوية نشطة) قبل أي قراءة أو كتابة.

## عزل البيانات

- Global Scope على كل موديل مستأجَر، ويفشل مغلقًا (fail-closed) لو السياق غير مضبوط.
- Route-model binding بيحصل بعد ضبط السياق، فمحاولة الوصول لمورد مستأجر آخر ترجع 404 لا 200.
- اختبارات `TenantIsolationTest` تغطي الحالات الأربع الأساسية.

## الأسرار

- كل الأسرار في `.env` فقط: مفاتيح البوابات، OpenAI، Bunny/Mux، LiveKit، SMTP.
- `.env` مستثنى في `.gitignore`، و`.env.example` فيه أسماء المتغيرات بقيم فاضية.
- مفيش أي مفتاح مكتوب في الكود أو في ملفات الوثائق أو الاختبارات.

## الحماية من الإساءة

- Rate limiting: `60/min` لكل IP على المسارات العامة، `240/min` لكل مستخدم مصادَق،
  و`10/min` على تسجيل الدخول/التسجيل، `5/min` على استعادة كلمة المرور، `20/min` على استلام العملاء المحتملين.
- Webhooks محمية بالتوقيع، ومقارنة المبلغ، وidempotency.
- CSRF غير مطبّق لأن الـ API token-based بالكامل (لا كوكيز جلسة).
- التحقق من المدخلات بـ FormRequest/`validate()` في كل متحكم.

## التدقيق

`platform_audit_logs` يسجّل: من عمل العملية (`actor_id`)، نوع العملية، الكيان، قبل/بعد، IP،
و`correlation_id`. مُغطّى حاليًا: الطلاب (إنشاء/تعديل/أرشفة/استيراد)، الكورسات والدروس،
الامتحانات والنشر والتصحيح، المدفوعات والاستردادات، إدارة المدرسين.

## نقاط تحتاج انتباهًا قبل الإنتاج

1. شغّل `APP_DEBUG=false` و`APP_ENV=production`، ومفاتيح حقيقية.
2. اضبط HTTPS إجباري (Secure cookies, HSTS) على الـ proxy.
3. راجع سياسة الاحتفاظ ببيانات الطلاب القُصّر (موافقة ولي الأمر، حق الحذف).
4. أضف مراقبة (Sentry أو ما شابه) وتنبيهًا على `failed_payments` و`pending_jobs`.
5. Backup يومي لقاعدة البيانات + اختبار استرجاع.
