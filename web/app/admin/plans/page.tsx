'use client';

import { AppShell, adminNav } from '@/components/AppShell';
import { Badge, Card, Empty, Table } from '@/components/ui';
import { useAuth } from '@/lib/auth';
import { money, useApi } from '@/lib/hooks';

type Plan = {
  id: number;
  code: string;
  name_en: string;
  name_ar: string;
  price_monthly: string;
  price_yearly: string;
  limits: Record<string, number | null> | null;
  is_active: boolean;
};

export default function AdminPlansPage() {
  const { t } = useAuth();
  const { data, loading, error } = useApi<{ plans: Plan[] }>('/admin/plans');

  return (
    <AppShell nav={adminNav(t)} area={t.platform}>
      {loading ? <p className="text-sm text-slate-500">{t.loading}</p> : null}
      {error ? <p className="text-sm text-rose-700">{error.message}</p> : null}

      <Card>
        {data && data.plans.length === 0 ? <Empty text={t.noData} /> : null}
        {data && data.plans.length > 0 ? (
          <Table head={['الكود', 'الاسم', 'شهري', 'سنوي', 'الحدود', t.status]}>
            {data.plans.map((plan) => (
              <tr key={plan.id}>
                <td className="px-3 py-3 font-mono text-xs text-slate-500">{plan.code}</td>
                <td className="px-3 py-3 font-medium text-slate-900">{plan.name_ar} / {plan.name_en}</td>
                <td className="px-3 py-3 text-slate-600">{money(plan.price_monthly)}</td>
                <td className="px-3 py-3 text-slate-600">{money(plan.price_yearly)}</td>
                <td className="px-3 py-3 text-xs text-slate-500">
                  {plan.limits
                    ? Object.entries(plan.limits).map(([key, value]) => `${key}: ${value ?? '∞'}`).join(' · ')
                    : '—'}
                </td>
                <td className="px-3 py-3"><Badge tone={plan.is_active ? 'green' : 'slate'}>{plan.is_active ? 'active' : 'inactive'}</Badge></td>
              </tr>
            ))}
          </Table>
        ) : null}
      </Card>
    </AppShell>
  );
}
