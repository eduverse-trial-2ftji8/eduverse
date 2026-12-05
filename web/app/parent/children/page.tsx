'use client';

import { useState } from 'react';
import { AppShell, parentNav } from '@/components/AppShell';
import { Badge, Card, Empty, Progress, Table } from '@/components/ui';
import { api } from '@/lib/api';
import { useAuth } from '@/lib/auth';
import { useApi, useMutation } from '@/lib/hooks';

type Child = { student_user_id: number; name: string; relation: string; status: string; verified_at: string | null };
type ProgressData = { courses: { course_id: number; title: string; progress: number }[]; attempts?: { exam: string; score: string }[] };

export default function ParentChildrenPage() {
  const { t } = useAuth();
  const { data, loading, reload } = useApi<{ children: Child[] }>('/parent/children');
  const { run, busy, error } = useMutation();
  const [form, setForm] = useState({ student_email: '', relation: 'father' });
  const [selected, setSelected] = useState<number | null>(null);
  const [approval, setApproval] = useState<string | null>(null);
  const progress = useApi<ProgressData>(selected ? `/parent/children/${selected}/progress` : null, [selected]);

  const submit = async (event: React.FormEvent) => {
    event.preventDefault();
    const payload = await run(() =>
      api<{ approval_path: string | null }>('/parent/children', { method: 'POST', body: form }),
    );
    if (payload) {
      setApproval(payload.approval_path);
      setForm({ student_email: '', relation: 'father' });
      await reload();
    }
  };

  return (
    <AppShell nav={parentNav(t)} area={t.parentSpace}>
      <div className="space-y-6">
        <Card>
          <h2 className="mb-3 text-sm font-semibold text-slate-900">ربط ابن/ابنة</h2>
          <form onSubmit={submit} className="grid gap-3 sm:grid-cols-3">
            <div>
              <label className="label">بريد الطالب</label>
              <input className="input" type="email" required value={form.student_email} onChange={(e) => setForm({ ...form, student_email: e.target.value })} />
            </div>
            <div>
              <label className="label">صلة القرابة</label>
              <select className="input" value={form.relation} onChange={(e) => setForm({ ...form, relation: e.target.value })}>
                <option value="father">الأب</option>
                <option value="mother">الأم</option>
                <option value="guardian">ولي أمر</option>
              </select>
            </div>
            <div className="flex items-end">
              <button className="btn-primary w-full" disabled={busy}>{busy ? t.loading : 'إرسال طلب ربط'}</button>
            </div>
          </form>
          {error ? <p className="mt-2 text-sm text-rose-700">{error}</p> : null}
          {approval ? (
            <p className="mt-3 rounded-xl bg-amber-50 px-3 py-2 text-sm text-amber-800">
              الطلب محتاج موافقة الطالب نفسه. مسار الموافقة: <span className="font-mono text-xs">{approval}</span>
            </p>
          ) : null}
        </Card>

        <Card>
          <h2 className="mb-3 text-sm font-semibold text-slate-900">{t.children}</h2>
          {loading ? <p className="text-sm text-slate-500">{t.loading}</p> : null}
          {data && data.children.length === 0 ? <Empty text={t.noData} /> : null}
          {data && data.children.length > 0 ? (
            <Table head={['الاسم', 'الصلة', t.status, t.actions]}>
              {data.children.map((child) => (
                <tr key={child.student_user_id}>
                  <td className="px-3 py-3 font-medium text-slate-900">{child.name}</td>
                  <td className="px-3 py-3 text-slate-600">{child.relation}</td>
                  <td className="px-3 py-3"><Badge tone={child.status === 'verified' ? 'green' : 'amber'}>{child.status}</Badge></td>
                  <td className="px-3 py-3">
                    <button
                      className="text-sm font-medium text-brand-600 hover:underline disabled:text-slate-400"
                      disabled={child.status !== 'verified'}
                      onClick={() => setSelected(child.student_user_id)}
                    >
                      التقدم
                    </button>
                  </td>
                </tr>
              ))}
            </Table>
          ) : null}
        </Card>

        {selected ? (
          <Card>
            <h2 className="mb-3 text-sm font-semibold text-slate-900">تقدم الطالب</h2>
            {progress.loading ? <p className="text-sm text-slate-500">{t.loading}</p> : null}
            {progress.error ? <p className="text-sm text-rose-700">{progress.error.message}</p> : null}
            {progress.data ? (
              <ul className="space-y-3">
                {progress.data.courses.map((course) => (
                  <li key={course.course_id}>
                    <div className="mb-1 flex justify-between text-sm">
                      <span className="text-slate-800">{course.title}</span>
                      <span className="text-xs text-slate-500">{course.progress}%</span>
                    </div>
                    <Progress value={course.progress} />
                  </li>
                ))}
              </ul>
            ) : null}
          </Card>
        ) : null}
      </div>
    </AppShell>
  );
}
