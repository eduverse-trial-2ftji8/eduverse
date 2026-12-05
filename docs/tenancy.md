# تعدد المستأجرين (Multi-tenancy)

## الموديل

- **Tenant** = مساحة مدرس واحد (اسم، slug، نطاق، هوية بصرية، عملة، خطة اشتراك).
- **TenantMembership** = علاقة مستخدم بمستأجر + دوره (`teacher_owner`, `teacher_staff`, `student`, `parent` …).
- المستخدم الواحد يمكن أن يكون عضوًا في أكثر من مستأجر (مدرس بمساحتين، أو طالب عند مدرسين مختلفين).

## كيف يُحدَّد المستأجر في الطلب

```
Authorization: Bearer <sanctum token>
X-Tenant: 7
```

1. `BootstrapTenantContext` يحلّ المستخدم من التوكن.
2. `ResolveTenant` يتحقق أن للمستخدم عضوية `active` في المستأجر رقم 7، وإلا يرجع `403 tenant_forbidden`.
3. يضبط `TenantContext::set($tenant)`.

لو الهيدر غايب: المستأجر الأول النشط للمستخدم (أو 400 لو مفيش ولا واحد).

## العزل في الكود

```php
// app/Models/Concerns/BelongsToTenant.php
static::addGlobalScope('tenant', function (Builder $builder) {
    $tenantId = TenantContext::id();
    // fail closed: بدون سياق، الاستعلام يرجّع صفر صفوف
    $builder->where($builder->getModel()->getTable().'.tenant_id', $tenantId ?? 0);
});
```

- الإنشاء يضبط `tenant_id` تلقائيًا من السياق.
- `TenantMembership` **غير** مربوط بالـ scope (لازم يتقرأ قبل تحديد المستأجر).
- عمليات المنصة المركزية تستخدم `TenantContext::usePlatformScope()` أو `withoutGlobalScopes()` صراحة،
  وهي محصورة في `AdminController` و`PaymentService::reconcile`.

## اختبار العزل

`tests/Feature/TenantIsolationTest.php` ينشئ مستأجرين، ويؤكد:

1. مدرس المستأجر (أ) لا يرى طلاب المستأجر (ب) في القوائم.
2. طلب مباشر على مورد تابع للمستأجر (ب) من توكن المستأجر (أ) يرجع 404.
3. طلب بدون هيدر مستأجر لا يسرّب بيانات.
4. طالب في مستأجرين يرى بيانات المستأجر المختار فقط.

## إضافة موديل جديد

1. الجدول لازم يكون فيه `tenant_id` (FK إلى `tenants`, `cascadeOnDelete`).
2. الموديل يستخدم `BelongsToTenant`.
3. أضف اختبار عزل في `TenantIsolationTest`.
