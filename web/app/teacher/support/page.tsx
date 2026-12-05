'use client';

import { useState } from 'react';
import { Send } from 'lucide-react';
import { AppShell, teacherNav } from '@/components/AppShell';
import { Alert, Badge, Button, Card, CardBody, CardHeader, Empty, Textarea } from '@/components/ui/kit';
import { api } from '@/lib/api';
import { useAuth } from '@/lib/auth';
import { date, useApi, useMutation } from '@/lib/hooks';

type Ticket = { id: number; subject: string; status: string; priority: string; messages_count: number; created_at: string; user: { id: number; name: string; email: string } | null };
type Message = { id: number; body: string; is_internal: boolean; created_at: string; user_id: number | null };

export default function SupportPage() {
  const { t } = useAuth();
  const { data, loading, reload } = useApi<{ data: Ticket[] }>('/teacher/support/tickets');
  const [selected, setSelected] = useState<number | null>(null);
  const detail = useApi<{ ticket: Ticket & { messages: Message[] } }>(selected ? `/teacher/support/tickets/${selected}` : null, [selected]);
  const { run, busy, error } = useMutation();
  const [reply, setReply] = useState('');
  const [internal, setInternal] = useState(false);

  const send = async () => {
    if (!selected || !reply.trim()) return;
    const result = await run(() => api(`/teacher/support/tickets/${selected}/reply`, { method: 'POST', body: { body: reply, is_internal: internal } }));
    if (result) {
      setReply('');
      await detail.reload();
      await reload();
    }
  };

  const close = async () => {
    if (!selected) return;
    const result = await run(() => api(`/teacher/support/tickets/${selected}/close`, { method: 'POST' }));
    if (result) {
      await detail.reload();
      await reload();
    }
  };

  return (
    <AppShell nav={teacherNav(t)} area={t.teacherSpace}>
      <div className="mb-4">
        <h2 className="text-lg font-semibold">{t.support}</h2>
        <p className="text-xs text-slate-500">تذاكر الطلاب والرد عليها بالبريد</p>
      </div>

      <div className="grid gap-4 lg:grid-cols-5">
        <Card className="lg:col-span-2">
          <CardHeader title="التذاكر" description={`${data?.data.length ?? 0} تذكرة`} />
          <CardBody className="space-y-2">
            {loading ? <p className="text-sm text-slate-400">{t.loading}</p> : null}
            {data && data.data.length === 0 ? <Empty text={t.noData} /> : null}
            {(data?.data ?? []).map((ticket) => (
              <button
                key={ticket.id}
                onClick={() => setSelected(ticket.id)}
                className={`w-full rounded-xl border p-3 text-start transition ${selected === ticket.id ? 'border-brand-200 bg-brand-50' : 'border-slate-100 hover:bg-slate-50'}`}
              >
                <div className="flex items-center justify-between gap-2">
                  <p className="text-sm font-medium text-slate-800">{ticket.subject}</p>
                  <Badge tone={ticket.status === 'closed' ? 'slate' : ticket.status === 'open' ? 'green' : 'amber'}>{ticket.status}</Badge>
                </div>
                <p className="mt-1 text-xs text-slate-500">{ticket.user?.name} · {date(ticket.created_at)}</p>
              </button>
            ))}
          </CardBody>
        </Card>

        <Card className="lg:col-span-3">
          <CardHeader
            title={detail.data?.ticket.subject ?? 'اختار تذكرة'}
            description={detail.data?.ticket.user?.email}
            action={detail.data && detail.data.ticket.status !== 'closed' ? <Button size="sm" variant="outline" onClick={() => void close()}>{t.close}</Button> : null}
          />
          <CardBody className="space-y-3">
            {error ? <Alert tone="error">{error}</Alert> : null}
            {!selected ? <Empty text="اختار تذكرة من القائمة" /> : null}
            {detail.data?.ticket.messages.map((message) => (
              <div key={message.id} className={`rounded-xl p-3 text-sm ${message.is_internal ? 'bg-amber-50 text-amber-900' : 'bg-slate-50 text-slate-700'}`}>
                <p className="whitespace-pre-line">{message.body}</p>
                <p className="mt-1 text-[11px] text-slate-400">{date(message.created_at)}{message.is_internal ? ' · ملاحظة داخلية' : ''}</p>
              </div>
            ))}
            {selected ? (
              <div className="space-y-2 border-t border-slate-100 pt-3">
                <Textarea rows={3} value={reply} onChange={(event) => setReply(event.target.value)} placeholder="اكتب الرد..." />
                <div className="flex items-center justify-between gap-2">
                  <label className="flex items-center gap-2 text-xs text-slate-500">
                    <input type="checkbox" checked={internal} onChange={(event) => setInternal(event.target.checked)} />
                    ملاحظة داخلية (مش هتتبعت للطالب)
                  </label>
                  <Button onClick={() => void send()} disabled={busy || !reply.trim()}><Send className="h-4 w-4" /> {t.reply}</Button>
                </div>
              </div>
            ) : null}
          </CardBody>
        </Card>
      </div>
    </AppShell>
  );
}
