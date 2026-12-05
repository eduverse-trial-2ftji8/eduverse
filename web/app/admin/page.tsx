'use client';

import { AppShell, adminNav } from '@/components/AppShell';
import { Card, Stat } from '@/components/ui';
import { useAuth } from '@/lib/auth';
import { money, useApi } from '@/lib/hooks';

type Overview = {
  teachers: { total: number; active: number; suspended: number };
  students: { total: number; memberships_active: number };
  courses: number;
  enrollments: number;
  subscriptions: { active: number; trialing: number };
  finance: { gross_volume: number; platform_revenue: number; teacher_payables: number; failed_payments: number; currency: string };
  health: { database: string; queue: string; pending_jobs: number };
};

export default function AdminOverview() {
  const { t } = useAuth();
  const { data, loading, error } = useApi<Overview>('/admin/overview');

  return (
    <AppShell nav={adminNav(t)} area={t.platform}>
      {loading ? <p className="text-sm text-slate-500">{t.loading}</p> : null}
      {error ? <p className="rounded-xl bg-rose-50 p-3 text-sm text-rose-700">{error.message}</p> : null}

      {data ? (
        <div className="space-y-6">
          <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
            <Stat label="المدرسون" value={data.teachers.total} hint={`${data.teachers.active} نشط · ${data.teachers.suspended} موقوف`} />
            <Stat label={t.students} value={data.students.total} hint={`${data.students.memberships_active} عضوية نشطة`} />
            <Stat label={t.courses} value={data.courses} hint={`${data.enrollments} اشتراك`} />
            <Stat label="اشتراكات نشطة" value={data.subscriptions.active} hint={`${data.subscriptions.trialing} تجريبي`} />
          </div>

          <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
            <Stat label="إجمالي المبيعات" value={money(data.finance.gross_volume, data.finance.currency)} />
            <Stat label="إيراد المنصة" value={money(data.finance.platform_revenue, data.finance.currency)} />
            <Stat label="مستحقات المدرسين" value={money(data.finance.teacher_payables, data.finance.currency)} />
            <Stat label="مدفوعات فاشلة" value={data.finance.failed_payments} />
          </div>

          <Card>
            <h2 className="mb-3 text-sm font-semibold text-slate-900">حالة النظام</h2>
            <ul className="space-y-1 text-sm text-slate-600">
              <li>قاعدة البيانات: {data.health.database}</li>
              <li>الطابور: {data.health.queue}</li>
              <li>وظائف معلّقة: {data.health.pending_jobs}</li>
            </ul>
          </Card>
        </div>
      ) : null}
    </AppShell>
  );
}
