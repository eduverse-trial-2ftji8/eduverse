# مرجع الـ API

- **Base URL:** `https://<host>/api/v1`
- **المصادقة:** `Authorization: Bearer <token>` (من `POST /auth/login`)
- **المستأجر:** `X-Tenant: <tenant_id>` على كل مسار تابع لمدرس
- **الردود:** JSON، والأخطاء بالشكل `{ "message": "...", "code": "snake_case_code" }`
- **الترقيم:** `{ data: [], current_page, last_page, total, per_page }`

109 راوت إجمالًا. أهمها:

## عام

| Method | Path | الوصف |
| --- | --- | --- |
| GET | `/health` | فحص صحة الخدمة |
| GET | `/public/{tenant}` | الموقع العام للمدرس (هوية بصرية + كورسات منشورة) |
| POST | `/public/{tenant}/leads` | استلام عميل محتمل من الموقع |

## المصادقة

| Method | Path | الوصف |
| --- | --- | --- |
| POST | `/auth/register` | تسجيل مدرس جديد + إنشاء مساحة |
| POST | `/auth/login` | إرجاع `{ user, token, tenants[] }` |
| POST | `/auth/logout` | إبطال التوكن الحالي |
| GET | `/auth/me` | المستخدم + الأدوار + المساحات |
| GET | `/auth/tenants` | مساحات المستخدم |
| PATCH | `/auth/profile` | تعديل الاسم/الهاتف/اللغة |
| POST | `/auth/password` | تغيير كلمة المرور |
| POST | `/auth/invitations/{token}/accept` | قبول دعوة |

## إدارة المنصة (Super Admin)

`GET /admin/overview` · `GET/POST /admin/teachers` · `GET/PATCH /admin/teachers/{tenant}` ·
`POST /admin/teachers/{tenant}/suspend|restore|subscription` · `GET/POST /admin/plans` ·
`PATCH /admin/plans/{plan}` · `GET/PUT /admin/settings` · `GET /admin/audit` · `GET /admin/finance`

## مساحة المدرس

| المجموعة | المسارات |
| --- | --- |
| لوحة | `GET /teacher/dashboard` |
| طلاب | `GET/POST /teacher/students`, `POST /teacher/students/import`, `GET/PATCH/DELETE /teacher/students/{id}` |
| كورسات | `GET/POST /teacher/courses`, `GET/PATCH /teacher/courses/{id}`, `POST .../publish`, `.../sections`, `.../lessons`, `PATCH /teacher/lessons/{id}`, `POST .../resources` |
| مواد | `GET/POST /teacher/subjects` |
| امتحانات | `GET/POST /teacher/exams`, `POST .../questions`, `.../publish`, `GET .../attempts`, `POST /teacher/answers/{id}/grade` |
| بنوك أسئلة | `GET/POST /teacher/questions`, `GET/POST /teacher/question-banks` |
| عمليات | `GET/POST /teacher/groups`, `.../members`, `GET/POST /teacher/attendance`, `GET/POST /teacher/sessions` |
| فريق | `GET /teacher/staff`, `POST /teacher/staff/invite`, `DELETE /teacher/staff/{user}` |
| هوية وإعلانات | `GET/PUT /teacher/branding`, `GET/POST /teacher/announcements` |
| عملاء محتملون | `GET /teacher/leads` |
| معرفة (للمساعد) | `POST /teacher/knowledge` |
| مالية | `GET/POST /teacher/invoices`, `GET /teacher/finance/summary`, `POST /teacher/payments/{id}/refund` |

## بوابة الطالب

`GET /student/dashboard` · `GET /student/courses` · `POST /student/enroll` ·
`GET /student/lessons/{id}` · `POST /student/lessons/{id}/progress` · `GET /student/exams` ·
`POST /student/exams/{id}/start` · `POST /student/attempts/{id}/submit` · `GET /student/attempts` ·
`GET /student/assignments` · `POST /student/assignments/{id}/submit` · `GET /student/invoices` ·
`POST /student/invoices/{id}/pay` · `GET /student/notifications` ·
`POST /student/guardians/{token}/approve` · `GET /student/video/{asset}/playback`

## بوابة ولي الأمر

`GET /parent/children` · `POST /parent/children` (طلب ربط) ·
`GET /parent/children/{id}/progress|attendance|invoices` (بعد موافقة الطالب فقط)

## خدمات

`POST /ai/ask` · `GET /ai/provider` · `GET /payments/providers` ·
`POST /payments/webhook/{provider}` · `GET /payments/sandbox/{ref}/complete` ·
`GET /video/sandbox/{asset}/playlist.m3u8`

## مثال كامل

```bash
TOKEN=$(curl -s -X POST http://localhost:8000/api/v1/auth/login \
  -H 'Content-Type: application/json' -H 'Accept: application/json' \
  -d '{"email":"teacher@eduverse.test","password":"password"}' | jq -r .token)

curl -s http://localhost:8000/api/v1/teacher/dashboard \
  -H "Authorization: Bearer $TOKEN" -H "X-Tenant: 1" -H 'Accept: application/json' | jq
```
