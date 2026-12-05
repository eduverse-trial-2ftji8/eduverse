'use client';

import { useState } from 'react';
import { AppShell, teacherNav } from '@/components/AppShell';
import { Badge, Card, Empty, Table } from '@/components/ui';
import { api } from '@/lib/api';
import { useAuth } from '@/lib/auth';
import { date, Paginated, useApi, useMutation } from '@/lib/hooks';

type Exam = {
  id: number;
  title: string;
  status: string;
  duration_minutes: number;
  pass_mark: string;
  questions_count: number;
  attempts_count: number;
  starts_at: string | null;
};

export default function ExamsPage() {
  const { t } = useAuth();
  const [form, setForm] = useState({ title: '', duration_minutes: '60', pass_mark: '50' });
  const [open, setOpen] = useState(false);
  const { data, loading, reload } = useApi<Paginated<Exam>>('/teacher/exams');
  const { run, busy, error } = useMutation();

  const submit = async (event: React.FormEvent) => {
    event.preventDefault();
    const result = await run(() =>
      api('/teacher/exams', {
        method: 'POST',
        body: {
          title: form.title,
          duration_minutes: Number(form.duration_minutes),
          pass_mark: Number(form.pass_mark),
        },
      }),
    );
    if (result) {
      setForm({ title: '', duration_minutes: '60', pass_mark: '50' });
      setOpen(false);
      await reload();
    }
  };

  const publish = async (exam: Exam) => {
    const result = await run(() => api(`/teacher/exams/${exam.id}/publish`, { method: 'POST' }));
    if (result) await reload();
  };

  return (
    <AppShell nav={teacherNav(t)} area={t.teacherSpace}>
      <div className="mb-4 flex items-center justify-between">
        <h2 className="text-lg font-semibold">{t.exams}</h2>
        <button className="btn-primary" onClick={() => setOpen((value) => !value)}>امتحان جديد</button>
      </div>

      {open ? (
        <Card className="mb-4">
          <form onSubmit={submit} className="grid gap-3 sm:grid-cols-3">
            <div className="sm:col-span-3">
              <label className="label">عنوان الامتحان</label>
              <input className="input" required value={form.title} onChange={(e) => setForm({ ...form, title: e.target.value })} />
            </div>
            <div>
              <label className="label">المدة (دقيقة)</label>
              <input className="input" type="number" min="1" value={form.duration_minutes} onChange={(e) => setForm({ ...form, duration_minutes: e.target.value })} />
            </div>
            <div>
              <label className="label">درجة النجاح</label>
              <input className="input" type="number" min="0" value={form.pass_mark} onChange={(e) => setForm({ ...form, pass_mark: e.target.value })} />
            </div>
            <div className="flex items-end">
              <button className="btn-primary w-full" disabled={busy}>{busy ? t.loading : t.save}</button>
            </div>
          </form>
          {error ? <p className="mt-2 text-sm text-rose-700">{error}</p> : null}
        </Card>
      ) : null}

      <Card>
        {loading ? <p className="text-sm text-slate-500">{t.loading}</p> : null}
        {data && data.data.length === 0 ? <Empty text={t.noData} /> : null}
        {data && data.data.length > 0 ? (
          <Table head={['العنوان', 'المدة', 'الأسئلة', 'المحاولات', 'البداية', t.status, t.actions]}>
            {data.data.map((exam) => (
              <tr key={exam.id}>
                <td className="px-3 py-3 font-medium text-slate-900">{exam.title}</td>
                <td className="px-3 py-3 text-slate-600">{exam.duration_minutes} د</td>
                <td className="px-3 py-3 text-slate-600">{exam.questions_count}</td>
                <td className="px-3 py-3 text-slate-600">{exam.attempts_count}</td>
                <td className="px-3 py-3 text-slate-600">{date(exam.starts_at)}</td>
                <td className="px-3 py-3"><Badge tone={exam.status === 'published' ? 'green' : 'amber'}>{exam.status}</Badge></td>
                <td className="px-3 py-3">
                  {exam.status !== 'published' ? (
                    <button className="text-sm font-medium text-brand-600 hover:underline" onClick={() => publish(exam)}>نشر</button>
                  ) : <span className="text-xs text-slate-400">—</span>}
                </td>
              </tr>
            ))}
          </Table>
        ) : null}
      </Card>
    </AppShell>
  );
}
