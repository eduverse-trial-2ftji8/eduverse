'use client';

import { AppShell, studentNav } from '@/components/AppShell';
import { Badge, Card, Empty, Progress } from '@/components/ui';
import { useAuth } from '@/lib/auth';
import { useApi } from '@/lib/hooks';

type Enrollment = {
  id: number;
  progress_percent: number;
  status: string;
  course: {
    id: number;
    title: string;
    sections: { id: number; title: string; lessons: { id: number; title: string; type: string; duration_seconds: number }[] }[];
  } | null;
};

export default function StudentCoursesPage() {
  const { t } = useAuth();
  const { data, loading, error } = useApi<{ enrollments: Enrollment[] }>('/student/courses');

  return (
    <AppShell nav={studentNav(t)} area={t.studentSpace}>
      {loading ? <p className="text-sm text-slate-500">{t.loading}</p> : null}
      {error ? <p className="text-sm text-rose-700">{error.message}</p> : null}
      {data && data.enrollments.length === 0 ? <Empty text={t.noData} /> : null}

      <div className="space-y-4">
        {data?.enrollments.map((enrollment) => (
          <Card key={enrollment.id}>
            <div className="mb-2 flex flex-wrap items-center justify-between gap-2">
              <h2 className="text-base font-semibold text-slate-900">{enrollment.course?.title ?? '—'}</h2>
              <Badge tone={enrollment.status === 'active' ? 'green' : 'slate'}>{enrollment.status}</Badge>
            </div>
            <div className="mb-3 flex items-center gap-3">
              <Progress value={enrollment.progress_percent} />
              <span className="text-xs text-slate-500">{enrollment.progress_percent}%</span>
            </div>

            <div className="space-y-3">
              {enrollment.course?.sections.map((section) => (
                <div key={section.id}>
                  <p className="mb-1 text-sm font-medium text-slate-700">{section.title}</p>
                  <ul className="space-y-1 text-sm text-slate-600">
                    {section.lessons.map((lesson) => (
                      <li key={lesson.id} className="flex items-center justify-between rounded-lg bg-slate-50 px-3 py-1.5">
                        <span>{lesson.title}</span>
                        <span className="text-xs text-slate-400">
                          {lesson.type} · {Math.round((lesson.duration_seconds ?? 0) / 60)} د
                        </span>
                      </li>
                    ))}
                  </ul>
                </div>
              ))}
            </div>
          </Card>
        ))}
      </div>
    </AppShell>
  );
}
