'use client';

import { useState } from 'react';
import { AppShell, studentNav } from '@/components/AppShell';
import { Badge, Card, Empty, Table } from '@/components/ui';
import { api } from '@/lib/api';
import { useAuth } from '@/lib/auth';
import { date, useApi, useMutation } from '@/lib/hooks';

type Exam = {
  id: number;
  title: string;
  starts_at: string | null;
  duration_minutes: number;
  attempt_limit: number;
  pass_mark: string;
};

type Question = { id: number; type: string; prompt: string; options: { key?: string; text?: string }[] | null; points: number };

type Attempt = {
  id: number;
  exam_id: number;
  status: string;
  score: string | null;
  max_score: string | null;
  passed: boolean | null;
  submitted_at: string | null;
  exam?: { title: string };
};

export default function StudentExamsPage() {
  const { t } = useAuth();
  const exams = useApi<{ exams: Exam[] }>('/student/exams');
  const attempts = useApi<{ attempts: Attempt[] }>('/student/attempts');
  const { run, busy, error } = useMutation();

  const [session, setSession] = useState<{ attemptId: number; examTitle: string; questions: Question[] } | null>(null);
  const [answers, setAnswers] = useState<Record<number, string>>({});
  const [result, setResult] = useState<{ score: number; max_score: number; needs_review: boolean; passed: boolean | null } | null>(null);

  const start = async (exam: Exam) => {
    setResult(null);
    const payload = await run(() =>
      api<{ attempt: { id: number }; exam: { title: string }; questions: Question[] }>(`/student/exams/${exam.id}/start`, { method: 'POST' }),
    );
    if (payload) {
      setAnswers({});
      setSession({ attemptId: payload.attempt.id, examTitle: payload.exam.title, questions: payload.questions });
    }
  };

  const submit = async () => {
    if (!session) return;
    const payload = await run(() =>
      api<{ score: number; max_score: number; needs_review: boolean; passed: boolean | null }>(
        `/student/attempts/${session.attemptId}/submit`,
        { method: 'POST', body: { answers } },
      ),
    );
    if (payload) {
      setResult(payload);
      setSession(null);
      await attempts.reload();
    }
  };

  return (
    <AppShell nav={studentNav(t)} area={t.studentSpace}>
      <div className="space-y-6">
        {result ? (
          <Card className="border-brand-200 bg-brand-50">
            <h2 className="text-base font-semibold text-brand-800">نتيجة الامتحان</h2>
            <p className="mt-2 text-sm text-brand-900">
              الدرجة {result.score} من {result.max_score}
              {result.needs_review ? ' · في أسئلة مقالية بانتظار تصحيح المدرس' : ''}
              {result.passed === null ? '' : result.passed ? ' · ناجح' : ' · لم يجتَز'}
            </p>
          </Card>
        ) : null}

        {error ? <p className="rounded-xl bg-rose-50 p-3 text-sm text-rose-700">{error}</p> : null}

        {session ? (
          <Card>
            <div className="mb-4 flex items-center justify-between">
              <h2 className="text-base font-semibold">{session.examTitle}</h2>
              <button className="btn-ghost" onClick={() => setSession(null)}>إلغاء</button>
            </div>

            <ol className="space-y-5">
              {session.questions.map((question, index) => (
                <li key={question.id}>
                  <p className="mb-2 text-sm font-medium text-slate-800">
                    {index + 1}. {question.prompt} <span className="text-xs text-slate-400">({question.points} درجة)</span>
                  </p>
                  {question.type === 'true_false' ? (
                    <div className="flex gap-4 text-sm">
                      {['true', 'false'].map((value) => (
                        <label key={value} className="flex items-center gap-2">
                          <input type="radio" name={`q-${question.id}`} checked={answers[question.id] === value} onChange={() => setAnswers({ ...answers, [question.id]: value })} />
                          {value === 'true' ? 'صح' : 'خطأ'}
                        </label>
                      ))}
                    </div>
                  ) : question.options && question.options.length > 0 ? (
                    <div className="space-y-1 text-sm">
                      {question.options.map((option, optionIndex) => {
                        const value = option.key ?? String(optionIndex);
                        return (
                          <label key={value} className="flex items-center gap-2">
                            <input type="radio" name={`q-${question.id}`} checked={answers[question.id] === value} onChange={() => setAnswers({ ...answers, [question.id]: value })} />
                            {option.text ?? value}
                          </label>
                        );
                      })}
                    </div>
                  ) : (
                    <textarea className="input" rows={3} value={answers[question.id] ?? ''} onChange={(e) => setAnswers({ ...answers, [question.id]: e.target.value })} />
                  )}
                </li>
              ))}
            </ol>

            <button className="btn-primary mt-5" disabled={busy} onClick={submit}>{busy ? t.loading : 'تسليم الامتحان'}</button>
          </Card>
        ) : null}

        <Card>
          <h2 className="mb-3 text-sm font-semibold text-slate-900">امتحانات متاحة</h2>
          {exams.loading ? <p className="text-sm text-slate-500">{t.loading}</p> : null}
          {exams.data && exams.data.exams.length === 0 ? <Empty text={t.noData} /> : null}
          {exams.data && exams.data.exams.length > 0 ? (
            <Table head={['العنوان', 'المدة', 'المحاولات', 'البداية', t.actions]}>
              {exams.data.exams.map((exam) => (
                <tr key={exam.id}>
                  <td className="px-3 py-3 font-medium text-slate-900">{exam.title}</td>
                  <td className="px-3 py-3 text-slate-600">{exam.duration_minutes} د</td>
                  <td className="px-3 py-3 text-slate-600">{exam.attempt_limit}</td>
                  <td className="px-3 py-3 text-slate-600">{date(exam.starts_at)}</td>
                  <td className="px-3 py-3">
                    <button className="text-sm font-medium text-brand-600 hover:underline" onClick={() => start(exam)}>{t.start}</button>
                  </td>
                </tr>
              ))}
            </Table>
          ) : null}
        </Card>

        <Card>
          <h2 className="mb-3 text-sm font-semibold text-slate-900">محاولاتي</h2>
          {attempts.data && attempts.data.attempts.length === 0 ? <Empty text={t.noData} /> : null}
          {attempts.data && attempts.data.attempts.length > 0 ? (
            <Table head={['الامتحان', 'الدرجة', 'التسليم', t.status]}>
              {attempts.data.attempts.map((attempt) => (
                <tr key={attempt.id}>
                  <td className="px-3 py-3 font-medium text-slate-900">{attempt.exam?.title ?? `#${attempt.exam_id}`}</td>
                  <td className="px-3 py-3 text-slate-600">{attempt.score ?? '—'} / {attempt.max_score ?? '—'}</td>
                  <td className="px-3 py-3 text-slate-600">{date(attempt.submitted_at)}</td>
                  <td className="px-3 py-3">
                    <Badge tone={attempt.status === 'graded' ? 'green' : 'amber'}>{attempt.status}</Badge>
                  </td>
                </tr>
              ))}
            </Table>
          ) : null}
        </Card>
      </div>
    </AppShell>
  );
}
