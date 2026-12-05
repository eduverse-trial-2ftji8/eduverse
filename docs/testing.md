# الاختبارات

## النتيجة الحالية

```
PHPUnit 11.5.58 · PHP 8.3.37
.................................................. 50 / 50 (100%)
OK (50 tests, 155 assertions)
```

الاختبارات بتشتغل على **PostgreSQL حقيقي** (قاعدة `eduverse_test`) مش SQLite، لأن السلوك اللي بنختبره
(قيود FK، `ilike`، الترميز العربي، المعاملات) لازم يكون مطابق للإنتاج.

## التشغيل

```bash
cd api
cp .env.example .env
php artisan key:generate
createdb -U postgres eduverse_test      # UTF8 + LC_COLLATE=C
php artisan test                        # أو: vendor/bin/phpunit
```

`phpunit.xml` مضبوط على `pgsql` / `eduverse_test`، و`RefreshDatabase` بيعيد بناء المخطط لكل اختبار.

## الملفات

| الملف | يغطي |
| --- | --- |
| `AuthTest` | تسجيل، دخول، توكن غير صالح، تسجيل خروج، `me`، تغيير كلمة المرور |
| `TenantIsolationTest` | عدم تسريب بيانات مستأجر لمستأجر آخر (قوائم، وصول مباشر، بدون هيدر) |
| `TeacherWorkspaceTest` | إنشاء/تعديل طالب، كورس ودرس ونشر، الصلاحيات |
| `StudentFlowTest` | تسجيل في كورس مجاني، منع الوصول لدرس غير مشترك، تقدم الدرس، تقديم امتحان وتصحيحه |
| `PaymentFlowTest` | فاتورة، checkout، webhook موقّع، idempotency، مبلغ خاطئ، توقيع خاطئ، قيود الدفتر، استرداد |
| `PlanLimitTest` | منع تجاوز حد الطلاب/الكورسات حسب الخطة |
| `ParentAccessTest` | لا بيانات قبل موافقة الطالب، وبعدها تظهر، ومنع ربط الحساب بنفسه |
| `AiAssistantTest` | إجابة بمصادر من نفس المستأجر، رفض بدون مصادر، عدم تسريب محتوى مستأجر آخر |

## أدوات مساعدة

`tests/TestCase.php` فيه: `makeTenant()`، `makeUser()`، `makeStudent()`، `actingAsTenant()`.

```php
[$tenant, $teacher] = $this->makeTenant();
$this->actingAsTenant($teacher, $tenant)
     ->getJson('/api/v1/teacher/students')
     ->assertOk();
```

## اللي لسه مش مغطّى

- اختبارات E2E في المتصفح (Playwright) للواجهة.
- اختبارات تحمّل (k6/Artillery) على نقاط النهاية الحرجة.
- اختبارات مكوّنات الواجهة (React Testing Library).

مذكورة في `roadmap.md` كخطوات قبل الإطلاق التجاري.

## اختبارات E2E (Playwright)

الاختبارات بتشتغل على API حقيقي + قاعدة بيانات حقيقية + نسخة build من الواجهة:

```bash
cd web
npm ci
npx playwright install chromium
npm run test:e2e
```

السكربت `web/scripts/e2e-local.sh` بيعمل:
1. `php artisan migrate:fresh --seed` على قاعدة `eduverse_e2e`.
2. تشغيل الـ API على `:8000`.
3. `next build` ثم `next start` على `:3000`.
4. تشغيل الاختبارات، وبعدها يقفل السيرفرين.

متغيرات مهمة: `DB_HOST` / `DB_PORT` / `DB_DATABASE` / `DB_USERNAME` / `DB_PASSWORD`، و`SKIP_BUILD=1` لو عايز تستخدم build موجود بالفعل (لازم يكون حديث وإلا الصفحات هتقع بـ ChunkLoadError).

### التغطية الحالية (15 اختبار)

| الملف | بيغطي |
| --- | --- |
| `e2e/auth.spec.ts` | دخول مدرس/طالب، كلمة مرور غلط، خروج وحماية الصفحات |
| `e2e/teacher.spec.ts` | الإعدادات (هوية/أمان/نطاقات/تكاملات)، حفظ الهوية، نشر إعلان بمحرر نصوص، صفحات المكتبة والكوبونات والشهادات والواجبات والدعم، التقويم |
| `e2e/student.spec.ts` | تحميل شهادة PDF، مسار تعلم، فتح تذكرة دعم والرد عليها، رفع تسليم واجب |
| `e2e/two-factor.spec.ts` | تفعيل 2FA بكود TOTP حقيقي، رفض كود غلط، والدخول بالكود الصحيح |

الـ CI بيشغل نفس السويت على GitHub Actions مع خدمة PostgreSQL (`.github/workflows/ci.yml`).
