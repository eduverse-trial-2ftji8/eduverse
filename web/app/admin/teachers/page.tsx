'use client';

import { useState } from 'react';
import { AppShell, adminNav } from '@/components/AppShell';
import { Badge, Card, Empty, Table } from '@/components/ui';
import { api } from '@/lib/api';
import { useAuth } from '@/lib/auth';
import { Paginated, useApi, useMutation } from '@/lib/hooks';

type Tenant = {
  id: number;
  name: string;
  slug: string;
  status: string;
  created_at: string;
  subscription: { status: string; plan: { name_ar: string; name_en: string } | null } | null;
};

export default function AdminTeachersPage() {
  const { t } = useAuth();
  const [search, setSearch] = useState('');
  const [form, setForm] = useState({ name: '', email: '', password: '', tenant_name: '', plan_code: 'free_trial' });
  const [open, setOpen] = useState(false);
  const { data, loading, reload } = useApi<Paginated<Tenant>>(`/admin/teachers${search ? `?search=${encodeURIComponent(search)}` : ''}`);
  const { run, busy, error } = useMutation();

  const submit = async (event: React.FormEvent) => {
    event.preventDefault();
    const result = await run(() => api('/admin/teachers', { method: 'POST', body: form }));
    if (result) {
      setForm({ name: '', email: '', password: '', tenant_name: '', plan_code: 'free_trial' });
      setOpen(false);
      await reload();
    }
  };

  const toggle = async (tenant: Tenant) => {
    const action = tenant.status === 'active' ? 'suspend' : 'restore';
    const result = await run(() => api(`/admin/teachers/${tenant.id}/${action}`, { method: 'POST' }));
    if (result) await reload();
  };

  return (
    <AppShell nav={adminNav(t)} area={t.platform}>
      <div className="mb-4 flex flex-wrap items-center justify-between gap-3">
        <input className="input max-w-xs" placeholder="بحث" value={search} onChange={(e) => setSearch(e.target.value)} />
        <button className="btn-primary" onClick={() => setOpen((value) => !value)}>إضافة مدرس</button>
      </div>

      {open ? (
        <Card className="mb-4">
          <form onSubmit={submit} className="grid gap-3 sm:grid-cols-2">
            <div>
              <label className="label">اسم المدرس</label>
              <input className="input" required value={form.name} onChange={(e) => setForm({ ...form, name: e.target.value })} />
            </div>
            <div>
              <label className="label">{t.email}</label>
              <input className="input" type="email" required value={form.email} onChange={(e) => setForm({ ...form, email: e.target.value })} />
            </div>
            <div>
              <label className="label">كلمة مرور مبدئية</label>
              <input className="input" type="password" minLength={8} required value={form.password} onChange={(e) => setForm({ ...form, password: e.target.value })} />
            </div>
            <div>
              <label className="label">اسم المنصة التعليمية</label>
              <input className="input" required value={form.tenant_name} onChange={(e) => setForm({ ...form, tenant_name: e.target.value })} />
            </div>
            <div>
              <label className="label">الخطة</label>
              <select className="input" value={form.plan_code} onChange={(e) => setForm({ ...form, plan_code: e.target.value })}>
                <option value="free_trial">تجريبي</option>
                <option value="starter">Starter</option>
                <option value="professional">Professional</option>
                <option value="business">Business</option>
              </select>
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
          <Table head={['المنصة', 'Slug', 'الخطة', t.status, t.actions]}>
            {data.data.map((tenant) => (
              <tr key={tenant.id}>
                <td className="px-3 py-3 font-medium text-slate-900">{tenant.name}</td>
                <td className="px-3 py-3 font-mono text-xs text-slate-500">{tenant.slug}</td>
                <td className="px-3 py-3 text-slate-600">{tenant.subscription?.plan?.name_ar ?? tenant.subscription?.plan?.name_en ?? '—'}</td>
                <td className="px-3 py-3">
                  <Badge tone={tenant.status === 'active' ? 'green' : 'red'}>{tenant.status}</Badge>
                </td>
                <td className="px-3 py-3">
                  <button className="text-sm font-medium text-brand-600 hover:underline" onClick={() => toggle(tenant)}>
                    {tenant.status === 'active' ? 'إيقاف' : 'استعادة'}
                  </button>
                </td>
              </tr>
            ))}
          </Table>
        ) : null}
      </Card>
    </AppShell>
  );
}
