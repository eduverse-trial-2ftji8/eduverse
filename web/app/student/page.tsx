'use client';

import { AppShell, studentNav } from '@/components/AppShell';
import { Card, Empty, Progress, Stat } from '@/components/ui';
import { useAuth } from '@/lib/auth';
import { date, money, useApi } from '@/lib/hooks';

type Dashboard = {
  tenant: { name: string } | null;
  courses: { course_id: number; title: string; progress: number; status: string }[];
  today_sessions: { id: number; title: string; starts_at: string; join_url: string | null }[];
  upcoming_exams: { id: number; title: string; starts_at: string; duration_minutes: number }[];
  pending_assignments: { id: number; title: string; due_at: string }[];
  attendance_summary: { present: number; absent: number };
  payment_status: { unpaid: number; paid_total: number };
  notifications_unread: number;
};

export default function StudentDashboard() {
  const { t } = useAuth();
  const { data, loading, error } = useApi<Dashboard>('/student/dashboard');

  return (
    <AppShell nav={studentNav(t)} area={t.studentSpace}>
      {loading ? <p className="text-sm text-slate-500">{t.loading}</p> : null}
      {error ? <p className="rounded-xl bg-rose-50 p-3 text-sm text-rose-700">{error.message}</p> : null}

      {data ? (
        <div className="space-y-6">
          <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
            <Stat label="كورساتي" value={data.courses.length} />
            <Stat label="حضور" value={data.attendance_summary.present} hint={`غياب ${data.attendance_summary.absent}`} />
            <Stat label="فواتير غير مدفوعة" value={data.payment_status.unpaid} />
            <Stat label="إشعارات جديدة" value={data.notifications_unread} />
          </div>

          <Card>
            <h2 className="mb-3 text-sm font-semibold text-slate-900">{t.myCourses}</h2>
            {data.courses.length === 0 ? (
              <Empty text={t.noData} />
            ) : (
              <ul className="space-y-3">
                {data.courses.map((course) => (
                  <li key={course.course_id}>
                    <div className="mb-1 flex items-center justify-between text-sm">
                      <span className="font-medium text-slate-800">{course.title}</span>
                      <span className="text-xs text-slate-500">{course.progress}%</span>
                    </div>
                    <Progress value={course.progress} />
                  </li>
                ))}
              </ul>
            )}
          </Card>

          <div className="grid gap-4 lg:grid-cols-2">
            <Card>
              <h2 className="mb-3 text-sm font-semibold text-slate-900">امتحانات قادمة</h2>
              {data.upcoming_exams.length === 0 ? <Empty text={t.noData} /> : (
                <ul className="space-y-2 text-sm">
                  {data.upcoming_exams.map((exam) => (
                    <li key={exam.id} className="flex items-center justify-between rounded-xl bg-slate-50 px-3 py-2">
                      <span>{exam.title}</span>
                      <span className="text-xs text-slate-500">{date(exam.starts_at)}</span>
                    </li>
                  ))}
                </ul>
              )}
            </Card>

            <Card>
              <h2 className="mb-3 text-sm font-semibold text-slate-900">حصص اليوم</h2>
              {data.today_sessions.length === 0 ? <Empty text={t.noData} /> : (
                <ul className="space-y-2 text-sm">
                  {data.today_sessions.map((session) => (
                    <li key={session.id} className="flex items-center justify-between rounded-xl bg-slate-50 px-3 py-2">
                      <span>{session.title}</span>
                      {session.join_url ? (
                        <a className="text-brand-600 hover:underline" href={session.join_url} target="_blank" rel="noreferrer">دخول</a>
                      ) : <span className="text-xs text-slate-500">{date(session.starts_at)}</span>}
                    </li>
                  ))}
                </ul>
              )}
            </Card>
          </div>

          <Card>
            <h2 className="mb-3 text-sm font-semibold text-slate-900">مدفوعات</h2>
            <p className="text-sm text-slate-600">إجمالي المدفوع: {money(data.payment_status.paid_total)}</p>
          </Card>
        </div>
      ) : null}
    </AppShell>
  );
}
