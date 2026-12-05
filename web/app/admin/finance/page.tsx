'use client';

import { AppShell, adminNav } from '@/components/AppShell';
import { Card, Stat, Table } from '@/components/ui';
import { useAuth } from '@/lib/auth';
import { money, useApi } from '@/lib/hooks';

type Finance = {
  invoices: { unpaid: number; paid: number; total_paid: number };
  payments_by_provider: { provider: string; count: number; total: string }[];
  ledger: { entry_type: string; debit: string; credit: string }[];
};

export default function AdminFinancePage() {
  const { t } = useAuth();
  const { data, loading, error } = useApi<Finance>('/admin/finance');

  return (
    <AppShell nav={adminNav(t)} area={t.platform}>
      {loading ? <p className="text-sm text-slate-500">{t.loading}</p> : null}
      {error ? <p className="text-sm text-rose-700">{error.message}</p> : null}

      {data ? (
        <div className="space-y-6">
          <div className="grid gap-4 sm:grid-cols-3">
            <Stat label="فواتير غير مدفوعة" value={data.invoices.unpaid} />
            <Stat label="فواتير مدفوعة" value={data.invoices.paid} />
            <Stat label="إجمالي المحصّل" value={money(data.invoices.total_paid)} />
          </div>

          <Card>
            <h2 className="mb-3 text-sm font-semibold">المدفوعات حسب البوابة</h2>
            <Table head={['البوابة', 'عدد العمليات', 'الإجمالي']}>
              {data.payments_by_provider.map((row) => (
                <tr key={row.provider}>
                  <td className="px-3 py-3 text-slate-700">{row.provider}</td>
                  <td className="px-3 py-3 text-slate-600">{row.count}</td>
                  <td className="px-3 py-3 text-slate-600">{money(row.total)}</td>
                </tr>
              ))}
            </Table>
          </Card>

          <Card>
            <h2 className="mb-3 text-sm font-semibold">دفتر القيود</h2>
            <Table head={['النوع', 'مدين', 'دائن']}>
              {data.ledger.map((row) => (
                <tr key={row.entry_type}>
                  <td className="px-3 py-3 text-slate-700">{row.entry_type}</td>
                  <td className="px-3 py-3 text-slate-600">{money(row.debit)}</td>
                  <td className="px-3 py-3 text-slate-600">{money(row.credit)}</td>
                </tr>
              ))}
            </Table>
          </Card>
        </div>
      ) : null}
    </AppShell>
  );
}
