'use client';

import { useState } from 'react';
import { AppShell, teacherNav } from '@/components/AppShell';
import { Badge, Card, Empty, Table } from '@/components/ui';
import { api } from '@/lib/api';
import { useAuth } from '@/lib/auth';
import { Paginated, money, useApi, useMutation } from '@/lib/hooks';

type Course = {
  id: number;
  title: string;
  status: string;
  price: string;
  currency: string;
  lessons_count: number;
  enrollments_count: number;
  subject: { name: string } | null;
};

export default function CoursesPage() {
  const { t } = useAuth();
  const [form, setForm] = useState({ title: '', description: '', price: '0', currency: 'EGP' });
  const [open, setOpen] = useState(false);
  const { data, loading, reload } = useApi<Paginated<Course>>('/teacher/courses');
  const { run, busy, error } = useMutation();
  const [notice, setNotice] = useState<string | null>(null);

  const submit = async (event: React.FormEvent) => {
    event.preventDefault();
    const result = await run(() => api('/teacher/courses', { method: 'POST', body: form }));
    if (result) {
      setForm({ title: '', description: '', price: '0', currency: 'EGP' });
      setOpen(false);
      await reload();
    }
  };

  const publish = async (course: Course) => {
    setNotice(null);
    const result = await run(() => api(`/teacher/courses/${course.id}/publish`, { method: 'POST' }));
    if (result) await reload();
    else setNotice('لنشر الكورس لازم يكون فيه درس منشور واحد على الأقل.');
  };

  return (
    <AppShell nav={teacherNav(t)} area={t.teacherSpace}>
      <div className="mb-4 flex items-center justify-between">
        <h2 className="text-lg font-semibold">{t.courses}</h2>
        <button className="btn-primary" onClick={() => setOpen((value) => !value)}>كورس جديد</button>
      </div>

      {open ? (
        <Card className="mb-4">
          <form onSubmit={submit} className="grid gap-3 sm:grid-cols-2">
            <div className="sm:col-span-2">
              <label className="label">العنوان</label>
              <input className="input" required value={form.title} onChange={(e) => setForm({ ...form, title: e.target.value })} />
            </div>
            <div className="sm:col-span-2">
              <label className="label">الوصف</label>
              <textarea className="input" rows={3} value={form.description} onChange={(e) => setForm({ ...form, description: e.target.value })} />
            </div>
            <div>
              <label className="label">{t.price}</label>
              <input className="input" type="number" min="0" step="0.01" value={form.price} onChange={(e) => setForm({ ...form, price: e.target.value })} />
            </div>
            <div>
              <label className="label">العملة</label>
              <select className="input" value={form.currency} onChange={(e) => setForm({ ...form, currency: e.target.value })}>
                <option value="EGP">EGP</option>
                <option value="USD">USD</option>
                <option value="SAR">SAR</option>
                <option value="AED">AED</option>
              </select>
            </div>
            <div className="sm:col-span-2">
              <button className="btn-primary" disabled={busy}>{busy ? t.loading : t.save}</button>
            </div>
          </form>
          {error ? <p className="mt-2 text-sm text-rose-700">{error}</p> : null}
        </Card>
      ) : null}

      <Card>
        {loading ? <p className="text-sm text-slate-500">{t.loading}</p> : null}
        {data && data.data.length === 0 ? <Empty text={t.noData} /> : null}
        {data && data.data.length > 0 ? (
          <Table head={['العنوان', t.price, 'الدروس', 'المشتركين', t.status, t.actions]}>
            {data.data.map((course) => (
              <tr key={course.id}>
                <td className="px-3 py-3 font-medium text-slate-900">{course.title}</td>
                <td className="px-3 py-3 text-slate-600">{money(course.price, course.currency)}</td>
                <td className="px-3 py-3 text-slate-600">{course.lessons_count}</td>
                <td className="px-3 py-3 text-slate-600">{course.enrollments_count}</td>
                <td className="px-3 py-3">
                  <Badge tone={course.status === 'published' ? 'green' : 'amber'}>{course.status}</Badge>
                </td>
                <td className="px-3 py-3">
                  {course.status !== 'published' ? (
                    <button className="text-sm font-medium text-brand-600 hover:underline" onClick={() => publish(course)}>نشر</button>
                  ) : <span className="text-xs text-slate-400">منشور</span>}
                </td>
              </tr>
            ))}
          </Table>
        ) : null}
        {notice ? <p className="mt-3 rounded-xl bg-amber-50 px-3 py-2 text-sm text-amber-800">{notice}</p> : null}
      </Card>
    </AppShell>
  );
}
