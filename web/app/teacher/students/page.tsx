'use client';

import { useState } from 'react';
import { AppShell, teacherNav } from '@/components/AppShell';
import { Badge, Card, Empty, Table } from '@/components/ui';
import { api } from '@/lib/api';
import { useAuth } from '@/lib/auth';
import { Paginated, useApi, useMutation } from '@/lib/hooks';

type Student = {
  id: number;
  name: string;
  email: string | null;
  phone: string | null;
  grade_level: string | null;
  status: string;
  code: string;
};

export default function StudentsPage() {
  const { t } = useAuth();
  const [search, setSearch] = useState('');
  const [form, setForm] = useState({ name: '', email: '', phone: '', grade_level: '', create_account: true });
  const [open, setOpen] = useState(false);
  const { data, loading, error, reload } = useApi<Paginated<Student>>(
    `/teacher/students${search ? `?search=${encodeURIComponent(search)}` : ''}`,
  );
  const { run, busy, error: mutationError } = useMutation();

  const submit = async (event: React.FormEvent) => {
    event.preventDefault();
    const result = await run(() => api('/teacher/students', { method: 'POST', body: form }));
    if (result) {
      setForm({ name: '', email: '', phone: '', grade_level: '', create_account: true });
      setOpen(false);
      await reload();
    }
  };

  return (
    <AppShell nav={teacherNav(t)} area={t.teacherSpace}>
      <div className="mb-4 flex flex-wrap items-center justify-between gap-3">
        <input className="input max-w-xs" placeholder="بحث بالاسم أو البريد" value={search} onChange={(e) => setSearch(e.target.value)} />
        <button className="btn-primary" onClick={() => setOpen((value) => !value)}>{t.addStudent}</button>
      </div>

      {open ? (
        <Card className="mb-4">
          <form onSubmit={submit} className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
            <div>
              <label className="label">{t.name}</label>
              <input className="input" required value={form.name} onChange={(e) => setForm({ ...form, name: e.target.value })} />
            </div>
            <div>
              <label className="label">{t.email}</label>
              <input className="input" type="email" value={form.email} onChange={(e) => setForm({ ...form, email: e.target.value })} />
            </div>
            <div>
              <label className="label">{t.phone}</label>
              <input className="input" value={form.phone} onChange={(e) => setForm({ ...form, phone: e.target.value })} />
            </div>
            <div>
              <label className="label">الصف</label>
              <input className="input" value={form.grade_level} onChange={(e) => setForm({ ...form, grade_level: e.target.value })} />
            </div>
            <label className="flex items-center gap-2 text-sm text-slate-600">
              <input type="checkbox" checked={form.create_account} onChange={(e) => setForm({ ...form, create_account: e.target.checked })} />
              إنشاء حساب دخول للطالب
            </label>
            <div className="sm:col-span-2 lg:col-span-4">
              <button className="btn-primary" disabled={busy}>{busy ? t.loading : t.save}</button>
            </div>
          </form>
          {mutationError ? <p className="mt-2 text-sm text-rose-700">{mutationError}</p> : null}
        </Card>
      ) : null}

      <Card>
        {loading ? <p className="text-sm text-slate-500">{t.loading}</p> : null}
        {error ? <p className="text-sm text-rose-700">{error.message}</p> : null}
        {data && data.data.length === 0 ? <Empty text={t.noData} /> : null}
        {data && data.data.length > 0 ? (
          <Table head={[t.name, t.email, t.phone, 'الصف', 'الكود', t.status]}>
            {data.data.map((student) => (
              <tr key={student.id}>
                <td className="px-3 py-3 font-medium text-slate-900">{student.name}</td>
                <td className="px-3 py-3 text-slate-600">{student.email ?? '—'}</td>
                <td className="px-3 py-3 text-slate-600">{student.phone ?? '—'}</td>
                <td className="px-3 py-3 text-slate-600">{student.grade_level ?? '—'}</td>
                <td className="px-3 py-3 font-mono text-xs text-slate-500">{student.code}</td>
                <td className="px-3 py-3">
                  <Badge tone={student.status === 'active' ? 'green' : 'slate'}>{student.status}</Badge>
                </td>
              </tr>
            ))}
          </Table>
        ) : null}
        {data ? <p className="mt-3 text-xs text-slate-400">إجمالي {data.total} طالب</p> : null}
      </Card>
    </AppShell>
  );
}
