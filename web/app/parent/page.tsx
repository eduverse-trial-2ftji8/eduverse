'use client';

import Link from 'next/link';
import { AppShell, parentNav } from '@/components/AppShell';
import { Badge, Card, Empty } from '@/components/ui';
import { useAuth } from '@/lib/auth';
import { useApi } from '@/lib/hooks';

type Child = { student_user_id: number; name: string; relation: string; status: string; verified_at: string | null };

export default function ParentDashboard() {
  const { t } = useAuth();
  const { data, loading, error } = useApi<{ children: Child[] }>('/parent/children');

  return (
    <AppShell nav={parentNav(t)} area={t.parentSpace}>
      {loading ? <p className="text-sm text-slate-500">{t.loading}</p> : null}
      {error ? <p className="text-sm text-rose-700">{error.message}</p> : null}

      <Card>
        <div className="mb-3 flex items-center justify-between">
          <h2 className="text-sm font-semibold text-slate-900">{t.children}</h2>
          <Link className="text-sm font-medium text-brand-600 hover:underline" href="/parent/children">إدارة الربط</Link>
        </div>

        {data && data.children.length === 0 ? <Empty text="لسه مفيش أبناء مرتبطين. ابدأ من صفحة إدارة الربط." /> : null}

        <ul className="space-y-3">
          {data?.children.map((child) => (
            <li key={child.student_user_id} className="flex items-center justify-between rounded-xl bg-slate-50 px-4 py-3">
              <div>
                <p className="text-sm font-medium text-slate-900">{child.name}</p>
                <p className="text-xs text-slate-500">{child.relation}</p>
              </div>
              <Badge tone={child.status === 'verified' ? 'green' : 'amber'}>{child.status}</Badge>
            </li>
          ))}
        </ul>
      </Card>
    </AppShell>
  );
}
