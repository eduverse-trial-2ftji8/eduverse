'use client';

import { useState } from 'react';
import { AppShell, studentNav } from '@/components/AppShell';
import { Badge, Card, Empty, Table } from '@/components/ui';
import { api } from '@/lib/api';
import { useAuth } from '@/lib/auth';
import { date, money, useApi, useMutation } from '@/lib/hooks';

type Invoice = {
  id: number;
  number: string;
  total: string;
  currency: string;
  status: string;
  due_at: string | null;
  created_at: string;
};

type Checkout = { status: string; provider?: string; redirect_url?: string | null; provider_ref?: string };

export default function StudentInvoicesPage() {
  const { t } = useAuth();
  const { data, loading, reload } = useApi<{ invoices: Invoice[] }>('/student/invoices');
  const { run, busy, error } = useMutation();
  const [checkout, setCheckout] = useState<Checkout | null>(null);

  const pay = async (invoice: Invoice) => {
    setCheckout(null);
    const payload = await run(() => api<Checkout>(`/student/invoices/${invoice.id}/pay`, { method: 'POST', body: {} }));
    if (payload) {
      setCheckout(payload);
      await reload();
    }
  };

  return (
    <AppShell nav={studentNav(t)} area={t.studentSpace}>
      {checkout ? (
        <Card className="mb-4 border-brand-200 bg-brand-50">
          <p className="text-sm text-brand-900">
            تم إنشاء عملية دفع عبر <strong>{checkout.provider}</strong> برقم مرجعي <span className="font-mono">{checkout.provider_ref}</span>.
          </p>
          {checkout.redirect_url ? (
            <a className="btn-primary mt-3" href={checkout.redirect_url} target="_blank" rel="noreferrer">إتمام الدفع</a>
          ) : (
            <p className="mt-2 text-xs text-brand-800">
              بوابة تجريبية: استخدم رابط المحاكاة في الـ API لإكمال الدفع، وحالة الفاتورة تتغير فقط بعد تأكيد الـ webhook.
            </p>
          )}
        </Card>
      ) : null}

      {error ? <p className="mb-4 rounded-xl bg-rose-50 p-3 text-sm text-rose-700">{error}</p> : null}

      <Card>
        <h2 className="mb-3 text-sm font-semibold text-slate-900">فواتيري</h2>
        {loading ? <p className="text-sm text-slate-500">{t.loading}</p> : null}
        {data && data.invoices.length === 0 ? <Empty text={t.noData} /> : null}
        {data && data.invoices.length > 0 ? (
          <Table head={['الرقم', 'الإجمالي', 'الاستحقاق', t.status, t.actions]}>
            {data.invoices.map((invoice) => (
              <tr key={invoice.id}>
                <td className="px-3 py-3 font-mono text-xs text-slate-500">{invoice.number}</td>
                <td className="px-3 py-3 text-slate-700">{money(invoice.total, invoice.currency)}</td>
                <td className="px-3 py-3 text-slate-600">{date(invoice.due_at)}</td>
                <td className="px-3 py-3">
                  <Badge tone={invoice.status === 'paid' ? 'green' : invoice.status === 'unpaid' ? 'amber' : 'slate'}>{invoice.status}</Badge>
                </td>
                <td className="px-3 py-3">
                  {invoice.status !== 'paid' ? (
                    <button className="text-sm font-medium text-brand-600 hover:underline" disabled={busy} onClick={() => pay(invoice)}>دفع</button>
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
