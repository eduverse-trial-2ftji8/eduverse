'use client';

import { useState } from 'react';
import { Plus, TicketPercent } from 'lucide-react';
import { AppShell, teacherNav } from '@/components/AppShell';
import { Alert, Badge, Button, Card, CardBody, CardHeader, Dialog, DialogContent, DialogTrigger, Empty, Field, Input, Select, Switch, Table } from '@/components/ui/kit';
import { api } from '@/lib/api';
import { useAuth } from '@/lib/auth';
import { money, useApi, useMutation } from '@/lib/hooks';

type Coupon = { id: number; code: string; type: 'percent' | 'fixed'; value: string; max_uses: number | null; used_count: number; expires_at: string | null; is_active: boolean };

export default function CouponsPage() {
  const { t } = useAuth();
  const { data, loading, reload } = useApi<{ data: Coupon[] }>('/teacher/coupons');
  const { run, busy, error } = useMutation();
  const [open, setOpen] = useState(false);
  const [form, setForm] = useState({ code: '', type: 'percent', value: '10', max_uses: '', expires_at: '' });
  const [notice, setNotice] = useState<string | null>(null);

  const create = async (event: React.FormEvent) => {
    event.preventDefault();
    setNotice(null);

    const result = await run(() =>
      api('/teacher/coupons', {
        method: 'POST',
        body: {
          code: form.code,
          type: form.type,
          value: Number(form.value),
          max_uses: form.max_uses ? Number(form.max_uses) : null,
          expires_at: form.expires_at || null,
        },
      }),
    );

    if (result) {
      setOpen(false);
      setForm({ code: '', type: 'percent', value: '10', max_uses: '', expires_at: '' });
      setNotice('تم إنشاء الكوبون.');
      await reload();
    }
  };

  const toggle = async (coupon: Coupon) => {
    const result = await run(() => api(`/teacher/coupons/${coupon.id}`, { method: 'PATCH', body: { is_active: !coupon.is_active } }));
    if (result) await reload();
  };

  return (
    <AppShell nav={teacherNav(t)} area={t.teacherSpace}>
      <div className="mb-4 flex items-center justify-between gap-3">
        <div>
          <h2 className="text-lg font-semibold">{t.coupons}</h2>
          <p className="text-xs text-slate-500">خصم بنسبة أو مبلغ ثابت مع حد استخدام</p>
        </div>
        <Dialog open={open} onOpenChange={setOpen}>
          <DialogTrigger asChild>
            <Button><Plus className="h-4 w-4" /> كوبون جديد</Button>
          </DialogTrigger>
          <DialogContent title="كوبون جديد">
            <form onSubmit={create} className="space-y-3">
              <Field label="الكود"><Input value={form.code} onChange={(e) => setForm({ ...form, code: e.target.value.toUpperCase() })} required /></Field>
              <div className="grid gap-3 sm:grid-cols-2">
                <Field label="النوع">
                  <Select value={form.type} onValueChange={(value) => setForm({ ...form, type: value })} items={[{ value: 'percent', label: 'نسبة %' }, { value: 'fixed', label: 'مبلغ ثابت' }]} />
                </Field>
                <Field label="القيمة"><Input type="number" min="0" value={form.value} onChange={(e) => setForm({ ...form, value: e.target.value })} required /></Field>
              </div>
              <div className="grid gap-3 sm:grid-cols-2">
                <Field label="حد الاستخدام" hint="سيبه فاضي لغير محدود"><Input type="number" min="1" value={form.max_uses} onChange={(e) => setForm({ ...form, max_uses: e.target.value })} /></Field>
                <Field label="ينتهي في"><Input type="date" value={form.expires_at} onChange={(e) => setForm({ ...form, expires_at: e.target.value })} /></Field>
              </div>
              {error ? <Alert tone="error">{error}</Alert> : null}
              <div className="flex justify-end gap-2 pt-2">
                <Button variant="outline" onClick={() => setOpen(false)}>{t.cancel}</Button>
                <Button type="submit" disabled={busy}>{t.create}</Button>
              </div>
            </form>
          </DialogContent>
        </Dialog>
      </div>

      {notice ? <Alert tone="success" className="mb-3">{notice}</Alert> : null}

      <Card>
        <CardHeader title="الكوبونات" description={`${data?.data.length ?? 0} كوبون`} />
        <CardBody>
          {loading ? <p className="text-sm text-slate-400">{t.loading}</p> : null}
          {data && data.data.length === 0 ? <Empty text={t.noData} /> : null}
          {data && data.data.length > 0 ? (
            <Table head={['الكود', 'القيمة', 'الاستخدام', 'ينتهي', 'مفعل', '']}>
              {data.data.map((coupon) => (
                <tr key={coupon.id}>
                  <td className="px-3 py-2">
                    <span className="flex items-center gap-2 text-sm font-medium">
                      <TicketPercent className="h-4 w-4 text-brand-600" /> {coupon.code}
                    </span>
                  </td>
                  <td className="px-3 py-2 text-sm">{coupon.type === 'percent' ? `${Number(coupon.value)}%` : money(coupon.value)}</td>
                  <td className="px-3 py-2 text-xs text-slate-500">{coupon.used_count}{coupon.max_uses ? ` / ${coupon.max_uses}` : ''}</td>
                  <td className="px-3 py-2 text-xs text-slate-500">{coupon.expires_at ? new Date(coupon.expires_at).toLocaleDateString('ar-EG') : '—'}</td>
                  <td className="px-3 py-2"><Switch checked={coupon.is_active} onCheckedChange={() => void toggle(coupon)} /></td>
                  <td className="px-3 py-2 text-end"><Badge tone={coupon.is_active ? 'green' : 'slate'}>{coupon.is_active ? t.active : t.inactive}</Badge></td>
                </tr>
              ))}
            </Table>
          ) : null}
        </CardBody>
      </Card>
    </AppShell>
  );
}
