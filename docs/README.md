# EDUVERSE

منصة تعليمية SaaS متعددة المستأجرين (multi-tenant) لمدرسي مصر والمنطقة العربية.
كل مدرس يحصل على مساحة مستقلة (tenant) فيها طلابه وكورساته وحصصه وامتحاناته ومدفوعاته،
فوق منصة إدارة مركزية (Super Admin) تدير المدرسين والخطط والعمولات.

- **Backend:** Laravel 12 (PHP 8.3) + PostgreSQL + Sanctum، واجهة REST تحت `/api/v1`.
- **Frontend:** Next.js 14 (App Router) + TypeScript + Tailwind، عربي/إنجليزي مع دعم RTL كامل، وPWA.
- **الاختبارات:** 50 اختبار PHPUnit / 155 assertion على PostgreSQL حقيقي — كلها ناجحة.

## المحتويات

```
eduverse/
├── api/                 Laravel API
├── web/                 Next.js frontend
├── docs/                الوثائق (معمارية، تعدد المستأجرين، مدفوعات، أمان، API، نشر، اختبارات، خارطة طريق)
├── docker/              nginx + php-fpm + supervisor configs
├── docker-compose.yml   api + web + postgres + redis + queue worker + scheduler
└── README.md
```

## التشغيل السريع (Docker — أمر واحد)

المتطلب الوحيد: Docker Desktop شغّال. من جذر المشروع:

```bash
docker compose up --build
```

بيشغّل PostgreSQL وRedis وينفذ `migrate --seed` تلقائيًا (خدمة `setup`)،
وبعدها الـ API والواجهة. الواجهة على http://localhost:3000 والـ API على http://localhost:8000.

`docker compose down` للإيقاف، و`docker compose down -v` لمسح قاعدة البيانات والبدء من الصفر.

## التشغيل اليدوي (بدون Docker)

### 1) قاعدة البيانات

```bash
createdb -h 127.0.0.1 -p 5432 -U postgres eduverse
```

> مهم: أنشئ القاعدة بـ UTF8 وبـ `LC_COLLATE=C` و`LC_CTYPE=C`. أي إعداد ترميز مختلف يمنع إدخال النصوص العربية.

### 2) الـ API

```bash
cd api
cp .env.example .env
composer install
php artisan key:generate
# عدّل DB_* في .env ثم:
php artisan migrate --seed
php artisan serve --port=8000
```

`migrate --seed` ينشئ بيانات تجريبية (في `local` و`testing` فقط):

| الحساب | كلمة المرور | الدور |
| --- | --- | --- |
| `admin@eduverse.test` | `password` | مدير المنصة (Super Admin) |
| `teacher@eduverse.test` | `password` | صاحب مساحة تعليمية (`alnoor`) |
| `sara@eduverse.test` | `password` | طالبة |
| `youssef@eduverse.test` | `password` | ولي أمر |

### 3) الواجهة

```bash
cd web
cp .env.example .env.local      # NEXT_PUBLIC_API_URL=http://localhost:8000
npm install
npm run dev                     # http://localhost:3000
```

الواجهة بتكلّم الـ API من خلال rewrite داخلي على `/api/proxy/*`، فمفيش CORS في التطوير.

## أول ٥ دقائق داخل النظام

1. سجّل دخول بـ `teacher@eduverse.test` → لوحة المدرس.
2. أضف طالب من **الطلاب** (مع خيار إنشاء حساب دخول).
3. أنشئ كورس من **الكورسات** (بيتولد كـ `draft`)، أضف درس منشور، بعدها اضغط **نشر**.
4. سجّل دخول بـ `sara@eduverse.test` → اشترك في الكورس (مجاني فورًا، أو فاتورة + دفع لو عليه سعر).
5. سجّل دخول بـ `youssef@eduverse.test` → اطلب ربط الطالبة، وبعد موافقتها تظهر بيانات التقدم.

## اللي شغّال فعليًا واللي محتاج تفعيل خارجي

راجع [`docs/feature-checklist.md`](docs/feature-checklist.md) للقائمة الكاملة.
الخلاصة: كل منطق المنصة (تعدد المستأجرين، الأدوار، الكورسات، الامتحانات والتصحيح، الفواتير والمدفوعات،
بوابة ولي الأمر، المساعد الذكي، الفيديو) مبني ومُختبَر. التكاملات الخارجية (Paymob، Fawry، Bunny، Mux،
LiveKit، OpenAI، SMTP، S3، WhatsApp) لها محوّلات جاهزة (adapters) لكنها تحتاج مفاتيح ومحاسبة من المزوّد،
وإلا بيشتغل البديل المحلي (بوابة دفع تجريبية موقّعة، فيديو وهمي، مساعد ذكي استخراجي).

## الترخيص

كود المشروع مملوك لصاحبه. الحزم المستخدمة تحت تراخيصها الأصلية (MIT/Apache).
- [التكاملات](integrations.md) — التخزين، البريد، PDF، الاجتماعات، 2FA، SMS/واتساب، النطاقات، ومفاتيح كل مزوّد.
