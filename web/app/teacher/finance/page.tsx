'use client';

import { AppShell, teacherNav } from '@/components/AppShell';
import { Badge, Card, Empty, Stat, Table } from '@/components/ui';
import { useAuth } from '@/lib/auth';
import { date, money, Paginated, useApi } from '@/lib/hooks';

type Summary = {
  balance: { available: number; pending: number; currency: string };
  recent_ledger: { id: number; entry_type: string; amount: string; created_at: string; description: string | null }[];
  reconciliation: Record<string, unknown>;
};

type Invoice = {
  id: number;
  number: string;
  total: string;
  currency: string;
  status: string;
  created_at: string;
  student: { name: string } | null;
};

export default function FinancePage() {
  const { t } = useAuth();
  const summary = useApi<Summary>('/teacher/finance/summary');
  const invoices = useApi<Paginated<Invoice>>('/teacher/invoices');

  return (
    <AppShell nav={teacherNav(t)} area={t.teacherSpace}>
      <div className="space-y-6">
        {summary.data ? (
          <div className="grid gap-4 sm:grid-cols-3">
            <Stat label="الرصيد المتاح" value={money(summary.data.balance.available, summary.data.balance.currency)} />
            <Stat label="قيد التسوية" value={money(summary.data.balance.pending, summary.data.balance.currency)} />
            <Stat label={t.unpaidInvoices} value={invoices.data?.data.filter((invoice) => invoice.status === 'unpaid').length ?? 0} />
          </div>
        ) : null}

        <Card>
          <h2 className="mb-3 text-sm font-semibold text-slate-900">الفواتير</h2>
          {invoices.loading ? <p className="text-sm text-slate-500">{t.loading}</p> : null}
          {invoices.data && invoices.data.data.length === 0 ? <Empty text={t.noData} /> : null}
          {invoices.data && invoices.data.data.length > 0 ? (
            <Table head={['الرقم', 'الطالب', 'الإجمالي', 'التاريخ', t.status]}>
              {invoices.data.data.map((invoice) => (
                <tr key={invoice.id}>
                  <td className="px-3 py-3 font-mono text-xs text-slate-500">{invoice.number}</td>
                  <td className="px-3 py-3 font-medium text-slate-900">{invoice.student?.name ?? '—'}</td>
                  <td className="px-3 py-3 text-slate-600">{money(invoice.total, invoice.currency)}</td>
                  <td className="px-3 py-3 text-slate-600">{date(invoice.created_at)}</td>
                  <td className="px-3 py-3">
                    <Badge tone={invoice.status === 'paid' ? 'green' : invoice.status === 'unpaid' ? 'amber' : 'slate'}>{invoice.status}</Badge>
                  </td>
                </tr>
              ))}
            </Table>
          ) : null}
        </Card>

        <Card>
          <h2 className="mb-3 text-sm font-semibold text-slate-900">آخر الحركات المالية</h2>
          {summary.data && summary.data.recent_ledger.length === 0 ? <Empty text={t.noData} /> : null}
          {summary.data && summary.data.recent_ledger.length > 0 ? (
            <Table head={['النوع', 'المبلغ', 'الوصف', 'التاريخ']}>
              {summary.data.recent_ledger.map((entry) => (
                <tr key={entry.id}>
                  <td className="px-3 py-3 text-slate-700">{entry.entry_type}</td>
                  <td className="px-3 py-3 text-slate-600">{entry.amount}</td>
                  <td className="px-3 py-3 text-slate-600">{entry.description ?? '—'}</td>
                  <td className="px-3 py-3 text-slate-600">{date(entry.created_at)}</td>
                </tr>
              ))}
            </Table>
          ) : null}
        </Card>
      </div>
    </AppShell>
  );
}
