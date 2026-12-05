'use client';

import { useState } from 'react';
import { LifeBuoy, Plus, Send } from 'lucide-react';
import { AppShell, studentNav } from '@/components/AppShell';
import { Alert, Badge, Button, Card, CardBody, CardHeader, Empty, Field, Input, Select, Textarea } from '@/components/ui/kit';
import { api } from '@/lib/api';
import { useAuth } from '@/lib/auth';
import { date, useApi, useMutation } from '@/lib/hooks';

type Ticket = {
  id: number;
  subject: string;
  category: string | null;
  priority: string;
  status: string;
  messages_count?: number;
  created_at: string;
};

const priorities = [
  { value: 'low', label: 'منخفضة' },
  { value: 'normal', label: 'عادية' },
  { value: 'high', label: 'مرتفعة' },
  { value: 'urgent', label: 'عاجلة' },
];

const statusTone: Record<string, 'green' | 'amber' | 'slate' | 'blue'> = {
  open: 'amber',
  pending: 'blue',
  resolved: 'green',
  closed: 'slate',
};

export default function StudentSupportPage() {
  const { t } = useAuth();
  const tickets = useApi<{ tickets: Ticket[] }>('/student/support/tickets');
  const { run, busy, error } = useMutation();

  const [form, setForm] = useState({ subject: '', category: 'general', priority: 'normal', body: '' });
  const [replyTo, setReplyTo] = useState<number | null>(null);
  const [reply, setReply] = useState('');
  const [notice, setNotice] = useState<string | null>(null);

  const openTicket = async (event: React.FormEvent) => {
    event.preventDefault();
    const result = await run(() => api('/student/support/tickets', { method: 'POST', body: form }));
    if (result) {
      setForm({ subject: '', category: 'general', priority: 'normal', body: '' });
      setNotice('تم فتح التذكرة، فريق الدعم هيرد عليك.');
      await tickets.reload();
    }
  };

  const sendReply = async (ticket: Ticket) => {
    const result = await run(() => api(`/student/support/tickets/${ticket.id}/reply`, { method: 'POST', body: { body: reply } }));
    if (result) {
      setReply('');
      setReplyTo(null);
      setNotice('تم إرسال الرد.');
      await tickets.reload();
    }
  };

  const list = tickets.data?.tickets ?? [];

  return (
    <AppShell nav={studentNav(t)} area={t.studentSpace}>
      <div className="mb-4">
        <h2 className="text-lg font-semibold">{t.support}</h2>
        <p className="text-xs text-slate-500">تواصل مع الدعم بخصوص الكورسات أو الدفع أو المنصة</p>
      </div>

      {error ? <Alert tone="error" className="mb-3">{error}</Alert> : null}
      {notice ? <Alert tone="success" className="mb-3">{notice}</Alert> : null}

      <div className="grid gap-4 lg:grid-cols-2">
        <Card>
          <CardHeader title="تذكرة جديدة" description="هنرد على بريدك المسجل" />
          <CardBody>
            <form onSubmit={openTicket} className="space-y-3">
              <Field label="الموضوع"><Input aria-label="الموضوع" value={form.subject} onChange={(event) => setForm({ ...form, subject: event.target.value })} required maxLength={160} /></Field>
              <div className="grid gap-3 sm:grid-cols-2">
                <Field label="النوع">
                  <Select
                    value={form.category}
                    onValueChange={(value) => setForm({ ...form, category: value })}
                    items={[
                      { value: 'general', label: 'عام' },
                      { value: 'billing', label: 'فواتير ودفع' },
                      { value: 'technical', label: 'مشكلة تقنية' },
                      { value: 'content', label: 'محتوى الكورس' },
                    ]}
                  />
                </Field>
                <Field label="الأولوية">
                  <Select value={form.priority} onValueChange={(value) => setForm({ ...form, priority: value })} items={priorities} />
                </Field>
              </div>
              <Field label="التفاصيل"><Textarea aria-label="التفاصيل" rows={4} value={form.body} onChange={(event) => setForm({ ...form, body: event.target.value })} required maxLength={5000} /></Field>
              <Button type="submit" disabled={busy || !form.subject || !form.body}><Plus className="h-4 w-4" /> فتح تذكرة</Button>
            </form>
          </CardBody>
        </Card>

        <Card>
          <CardHeader title="تذاكري" description={`${list.length} تذكرة`} />
          <CardBody className="space-y-3">
            {tickets.loading ? <p className="text-sm text-slate-400">{t.loading}</p> : null}
            {!tickets.loading && list.length === 0 ? <Empty text={t.noData} /> : null}
            {list.map((ticket) => (
              <div key={ticket.id} className="rounded-xl border border-slate-100 p-3">
                <div className="flex items-center justify-between gap-2">
                  <p className="flex items-center gap-2 text-sm font-semibold text-slate-800"><LifeBuoy className="h-4 w-4 text-slate-400" /> {ticket.subject}</p>
                  <Badge tone={statusTone[ticket.status] ?? 'slate'}>{ticket.status}</Badge>
                </div>
                <p className="mt-1 text-xs text-slate-500">
                  #{ticket.id} · {date(ticket.created_at)} · {ticket.messages_count ?? 0} رسالة
                </p>
                {replyTo === ticket.id ? (
                  <div className="mt-2 space-y-2">
                    <Textarea rows={3} value={reply} onChange={(event) => setReply(event.target.value)} placeholder="اكتب ردك..." />
                    <div className="flex gap-2">
                      <Button size="sm" onClick={() => void sendReply(ticket)} disabled={busy || !reply}><Send className="h-4 w-4" /> إرسال</Button>
                      <Button size="sm" variant="ghost" onClick={() => { setReplyTo(null); setReply(''); }}>إلغاء</Button>
                    </div>
                  </div>
                ) : (
                  <Button size="sm" variant="outline" className="mt-2" onClick={() => setReplyTo(ticket.id)}>رد</Button>
                )}
              </div>
            ))}
          </CardBody>
        </Card>
      </div>
    </AppShell>
  );
}
