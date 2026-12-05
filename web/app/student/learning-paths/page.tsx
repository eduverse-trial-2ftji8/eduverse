'use client';

import Link from 'next/link';
import { CheckCircle2, Circle, Route } from 'lucide-react';
import { AppShell, studentNav } from '@/components/AppShell';
import { Alert, Badge, Card, CardBody, CardHeader, Empty, Progress } from '@/components/ui/kit';
import { useAuth } from '@/lib/auth';
import { useApi } from '@/lib/hooks';

type PathCourse = { course_id: number; title: string; lessons: number; completed: number; progress: number; enrolled: boolean };
type LearningPath = { id: number; title: string; courses: PathCourse[]; progress: number };

export default function StudentLearningPathsPage() {
  const { t } = useAuth();
  const { data, loading, error } = useApi<{ paths: LearningPath[] }>('/student/learning-paths');
  const paths = data?.paths ?? [];

  return (
    <AppShell nav={studentNav(t)} area={t.studentSpace}>
      <div className="mb-4">
        <h2 className="text-lg font-semibold">{t.learningPaths}</h2>
        <p className="text-xs text-slate-500">مسار مرتب من الكورسات، بيتابع تقدمك خطوة بخطوة</p>
      </div>

      {error ? <Alert tone="error" className="mb-3">{error.message}</Alert> : null}
      {loading ? <p className="text-sm text-slate-400">{t.loading}</p> : null}
      {!loading && paths.length === 0 ? <Empty text={t.noData} /> : null}

      <div className="grid gap-4 lg:grid-cols-2">
        {paths.map((path) => (
          <Card key={path.id}>
            <CardHeader
              title={<span className="flex items-center gap-2"><Route className="h-4 w-4 text-brand-600" /> {path.title}</span>}
              description={`${path.courses.length} كورس`}
              action={<Badge tone={path.progress >= 100 ? 'green' : 'blue'}>{path.progress}%</Badge>}
            />
            <CardBody className="space-y-3">
              <Progress value={path.progress} />
              <ol className="space-y-2">
                {path.courses.map((course, index) => (
                  <li key={course.course_id} className="flex items-center justify-between gap-3 rounded-xl border border-slate-100 px-3 py-2">
                    <div className="flex items-start gap-2">
                      {course.progress >= 100 ? (
                        <CheckCircle2 className="mt-0.5 h-4 w-4 text-emerald-600" />
                      ) : (
                        <Circle className="mt-0.5 h-4 w-4 text-slate-300" />
                      )}
                      <div>
                        <p className="text-sm font-medium text-slate-800">{index + 1}. {course.title}</p>
                        <p className="text-xs text-slate-500">{course.completed} / {course.lessons} درس · {course.progress}%</p>
                      </div>
                    </div>
                    <Link href="/student/courses" className="rounded-xl px-2 py-1 text-xs text-brand-700 hover:bg-brand-50">
                      {course.enrolled ? 'متابعة' : 'اشترك'}
                    </Link>
                  </li>
                ))}
              </ol>
            </CardBody>
          </Card>
        ))}
      </div>
    </AppShell>
  );
}
