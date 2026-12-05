'use client';

import { AppShell, teacherNav } from '@/components/AppShell';
import { EnrollmentChart, MonthPoint, RevenueChart, StatusPie } from '@/components/Charts';
import { Card, Empty, Stat } from '@/components/ui';
import { useAuth } from '@/lib/auth';
import { date, money, useApi } from '@/lib/hooks';

type Dashboard = {
  tenant: { name: string; plan: { name_ar?: string; name_en?: string } | null; subscription_status: string | null };
  students: { total: number; active: number; new_this_month: number };
  attendance_today: { present: number; absent: number };
  courses: { total: number; published: number };
  enrollments: number;
  upcoming_sessions: { id: number; title: string; starts_at: string; provider: string; join_url: string | null }[];
  upcoming_exams: { id: number; title: string; starts_at: string; status: string }[];
  finance: { unpaid_invoices: number; monthly_revenue: number; available_balance: number; currency: string };
  recent_activity: { action: string; created_at: string }[];
};

type Overview = {
  months: MonthPoint[];
  students_by_status: Record<string, number>;
  courses_by_status: Record<string, number>;
  ai_usage: { requests: number; tokens: number };
};

export default function TeacherDashboard() {
  const { t } = useAuth();
  const { data, loading, error } = useApi<Dashboard>('/teacher/dashboard');
  const overview = useApi<Overview>('/teacher/reports/overview');

  return (
    <AppShell nav={teacherNav(t)} area={t.teacherSpace}>
      {loading ? <p className="text-sm text-slate-500">{t.loading}</p> : null}
      {error ? <p className="rounded-xl bg-rose-50 p-3 text-sm text-rose-700">{error.message}</p> : null}

      {data ? (
        <div className="space-y-6">
          <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
            <Stat label={t.totalStudents} value={data.students.total} hint={`${data.students.new_this_month} جديد هذا الشهر`} />
            <Stat label={t.activeStudents} value={data.students.active} />
            <Stat label={t.monthlyRevenue} value={money(data.finance.monthly_revenue, data.finance.currency)} />
            <Stat label={t.unpaidInvoices} value={data.finance.unpaid_invoices} />
          </div>

          <div className="grid gap-4 lg:grid-cols-3">
            <Card>
              <h2 className="mb-3 text-sm font-semibold text-slate-900">{t.courses}</h2>
              <p className="text-2xl font-bold">{data.courses.published} / {data.courses.total}</p>
              <p className="mt-1 text-xs text-slate-500">منشور من إجمالي · {data.enrollments} اشتراك نشط</p>
            </Card>

            <Card>
              <h2 className="mb-3 text-sm font-semibold text-slate-900">{t.attendance} اليوم</h2>
              <p className="text-sm text-slate-600">حاضر: {data.attendance_today.present}</p>
              <p className="text-sm text-slate-600">غائب: {data.attendance_today.absent}</p>
            </Card>

            <Card>
              <h2 className="mb-3 text-sm font-semibold text-slate-900">الخطة</h2>
              <p className="text-sm text-slate-600">{data.tenant.plan?.name_ar ?? data.tenant.plan?.name_en ?? '—'}</p>
              <p className="mt-1 text-xs text-slate-500">{data.tenant.subscription_status ?? '—'}</p>
            </Card>
          </div>

          <div className="grid gap-4 lg:grid-cols-3">
            <Card className="lg:col-span-2">
              <h2 className="mb-3 text-sm font-semibold text-slate-900">الإيراد آخر 6 شهور</h2>
              {overview.data ? <RevenueChart data={overview.data.months} currency={data.finance.currency} /> : <p className="text-sm text-slate-400">{t.loading}</p>}
            </Card>
            <Card>
              <h2 className="mb-3 text-sm font-semibold text-slate-900">الطلاب حسب الحالة</h2>
              {overview.data ? (
                <StatusPie data={Object.entries(overview.data.students_by_status).map(([name, value]) => ({ name, value }))} />
              ) : (
                <p className="text-sm text-slate-400">{t.loading}</p>
              )}
            </Card>
          </div>

          <Card>
            <h2 className="mb-3 text-sm font-semibold text-slate-900">الاشتراكات الجديدة شهرياً</h2>
            {overview.data ? <EnrollmentChart data={overview.data.months} /> : <p className="text-sm text-slate-400">{t.loading}</p>}
          </Card>

          <div className="grid gap-4 lg:grid-cols-2">
            <Card>
              <h2 className="mb-3 text-sm font-semibold text-slate-900">حصص قادمة</h2>
              {data.upcoming_sessions.length === 0 ? (
                <Empty text={t.noData} />
              ) : (
                <ul className="space-y-2 text-sm">
                  {data.upcoming_sessions.map((session) => (
                    <li key={session.id} className="flex items-center justify-between gap-3 rounded-xl bg-slate-50 px-3 py-2">
                      <span>{session.title}</span>
                      <span className="text-xs text-slate-500">{date(session.starts_at)}</span>
                    </li>
                  ))}
                </ul>
              )}
            </Card>

            <Card>
              <h2 className="mb-3 text-sm font-semibold text-slate-900">امتحانات قادمة</h2>
              {data.upcoming_exams.length === 0 ? (
                <Empty text={t.noData} />
              ) : (
                <ul className="space-y-2 text-sm">
                  {data.upcoming_exams.map((exam) => (
                    <li key={exam.id} className="flex items-center justify-between gap-3 rounded-xl bg-slate-50 px-3 py-2">
                      <span>{exam.title}</span>
                      <span className="text-xs text-slate-500">{date(exam.starts_at)}</span>
                    </li>
                  ))}
                </ul>
              )}
            </Card>
          </div>
        </div>
      ) : null}
    </AppShell>
  );
}
