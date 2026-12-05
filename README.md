# EDUVERSE — منصة تعليمية SaaS متعددة المستأجرين

مشروع كامل: **Laravel 12 API + Next.js 14**، عربي/إنجليزي مع RTL، PWA، مدفوعات، امتحانات،
بوابة ولي أمر، ومساعد ذكي.

```
eduverse/
├── api/      Laravel API (109 راوت، 62 موديل، 50 اختبارًا ناجحًا)
├── web/      Next.js 14 (18 صفحة، ar/en + RTL + PWA)
├── docs/     الوثائق الكاملة
├── docker/   nginx + supervisor
└── docker-compose.yml
```

## ابدأ من هنا

1. [`docs/README.md`](docs/README.md) — التشغيل السريع وحسابات التجربة.
2. [`docs/feature-checklist.md`](docs/feature-checklist.md) — إيه اللي مبني فعلًا وإيه اللي محتاج تفعيل خارجي.
3. [`docs/architecture.md`](docs/architecture.md) — المعمارية وقراراتها.
4. [`docs/deployment.md`](docs/deployment.md) — النشر (لم يُنفَّذ على أي استضافة).

## حالة المشروع بصراحة

- ✅ كل منطق المنصة مبني ومُختبَر (50 اختبارًا / 155 assertion على PostgreSQL حقيقي).
- ✅ الواجهة تبني بنجاح (`npm run build` يمر بدون أخطاء).
- 🔌 التكاملات الخارجية (Paymob، Fawry، Bunny، Mux، LiveKit، OpenAI، SMTP) لها محوّلات جاهزة
  وتحتاج مفاتيح وحسابات عند المزوّد. بدونها يعمل النظام بالبدائل المحلية.
- ⛔ لم يُنشر على أي استضافة. خطة التجربة المجانية: deploy/FREE-HOSTING.md + render.yaml.

## التشغيل بأمر واحد (Docker)

المتطلب الوحيد: [Docker Desktop](https://www.docker.com/products/docker-desktop/) شغّال.

```bash
docker compose up --build
```

أول تشغيل بيبني الصور وينزّل الحزم (٥–١٥ دقيقة حسب النت)، وبعدين بينفذ الـ migrations
والبيانات التجريبية لوحده. لما تشوف `EDUVERSE setup done` في اللوج يبقى جاهز.

- الواجهة: http://localhost:3000
- الـ API: http://localhost:8000

حسابات التجربة (كلمة المرور للكل: `password`):

| الحساب | الدور |
| --- | --- |
| `admin@eduverse.test` | مدير المنصة |
| `teacher@eduverse.test` | مدرس (مساحة `alnoor`) |
| `sara@eduverse.test` | طالبة |
| `youssef@eduverse.test` | ولي أمر |

لإيقاف المشروع: `docker compose down` — ولمسح البيانات كلها والبدء من جديد:
`docker compose down -v` ثم `docker compose up --build`.
