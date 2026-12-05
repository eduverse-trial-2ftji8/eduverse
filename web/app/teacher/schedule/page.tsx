'use client';

import { useMemo, useState } from 'react';
import FullCalendar from '@fullcalendar/react';
import dayGridPlugin from '@fullcalendar/daygrid';
import timeGridPlugin from '@fullcalendar/timegrid';
import interactionPlugin from '@fullcalendar/interaction';
import { CalendarDays, Video } from 'lucide-react';
import { AppShell, teacherNav } from '@/components/AppShell';
import { Alert, Button, Card, CardBody, CardHeader, Dialog, DialogContent, DialogTrigger, Field, Input, Select, Table, Badge } from '@/components/ui/kit';
import { api } from '@/lib/api';
import { useAuth } from '@/lib/auth';
import { date, useApi, useMutation } from '@/lib/hooks';

type Session = {
  id: number;
  title: string;
  provider: string;
  starts_at: string;
  ends_at: string | null;
  join_url: string | null;
  status: string;
};

type Provider = { key: string; label_ar: string; label_en: string; configured: boolean };

export default function SchedulePage() {
  const { t, lang } = useAuth();
  const { data, loading, reload } = useApi<{ sessions: { data: Session[] } }>('/teacher/sessions');
  const providers = useApi<{ providers: Provider[] }>('/teacher/meetings/providers');
  const { run, busy, error } = useMutation();
  const [open, setOpen] = useState(false);
  const [form, setForm] = useState({ title: '', starts_at: '', ends_at: '', provider: 'sandbox' });
  const [notice, setNotice] = useState<string | null>(null);

  const sessions = useMemo(() => data?.sessions.data ?? [], [data]);

  const events = sessions.map((session) => ({
    id: String(session.id),
    title: session.title,
    start: session.starts_at,
    end: session.ends_at ?? undefined,
    backgroundColor: session.provider === 'zoom' ? '#2563eb' : session.provider === 'google_meet' ? '#0ea5e9' : '#22c55e',
    borderColor: 'transparent',
  }));

  const create = async (event: React.FormEvent) => {
    event.preventDefault();
    setNotice(null);

    const created = await run(() =>
      api<{ session: Session }>('/teacher/sessions', {
        method: 'POST',
        body: {
          title: form.title,
          provider: 'external',
          starts_at: form.starts_at,
          ends_at: form.ends_at || null,
        },
      }),
    );

    if (!created) return;

    const meeting = await run(() =>
      api<{ meeting: { join_url: string } }>(`/teacher/sessions/${created.session.id}/meeting`, {
        method: 'POST',
        body: { provider: form.provider },
      }),
    );

    if (!meeting) {
      setNotice('اتعملت الحصة، لكن مزود الاجتماع مش متظبط. ضيف مفاتيحه من الإعدادات.');
    }

    setForm({ title: '', starts_at: '', ends_at: '', provider: 'sandbox' });
    setOpen(false);
    await reload();
  };

  return (
    <AppShell nav={teacherNav(t)} area={t.teacherSpace}>
      <div className="mb-4 flex flex-wrap items-center justify-between gap-3">
        <div>
          <h2 className="text-lg font-semibold">{t.schedule}</h2>
          <p className="text-xs text-slate-500">حصص داخلية أو Zoom أو Google Meet</p>
        </div>
        <Dialog open={open} onOpenChange={setOpen}>
          <DialogTrigger asChild>
            <Button><CalendarDays className="h-4 w-4" /> حصة جديدة</Button>
          </DialogTrigger>
          <DialogContent title="حصة جديدة" description="اختار المزود، ولو مش متظبط هنبلغك.">
            <form onSubmit={create} className="space-y-3">
              <Field label="عنوان الحصة"><Input value={form.title} onChange={(e) => setForm({ ...form, title: e.target.value })} required /></Field>
              <div className="grid gap-3 sm:grid-cols-2">
                <Field label="تبدأ"><Input type="datetime-local" value={form.starts_at} onChange={(e) => setForm({ ...form, starts_at: e.target.value })} required /></Field>
                <Field label="تنتهي"><Input type="datetime-local" value={form.ends_at} onChange={(e) => setForm({ ...form, ends_at: e.target.value })} /></Field>
              </div>
              <Field label={t.provider}>
                <Select
                  value={form.provider}
                  onValueChange={(value) => setForm({ ...form, provider: value })}
                  items={(providers.data?.providers ?? []).map((provider) => ({
                    value: provider.key,
                    label: `${lang === 'ar' ? provider.label_ar : provider.label_en}${provider.configured ? '' : ' (غير متظبط)'}`,
                  }))}
                />
              </Field>
              {error ? <Alert tone="error">{error}</Alert> : null}
              <div className="flex justify-end gap-2 pt-2">
                <Button variant="outline" onClick={() => setOpen(false)}>{t.cancel}</Button>
                <Button type="submit" disabled={busy}>{t.create}</Button>
              </div>
            </form>
          </DialogContent>
        </Dialog>
      </div>

      {notice ? <Alert tone="warning" className="mb-4">{notice}</Alert> : null}

      <div className="grid gap-4 lg:grid-cols-3">
        <Card className="lg:col-span-2">
          <CardBody>
            <FullCalendar
              plugins={[dayGridPlugin, timeGridPlugin, interactionPlugin]}
              initialView="dayGridMonth"
              height={520}
              events={events}
              headerToolbar={{ start: 'prev,next today', center: 'title', end: 'dayGridMonth,timeGridWeek' }}
              buttonText={{ today: 'اليوم', month: 'شهر', week: 'أسبوع' }}
              direction={lang === 'ar' ? 'rtl' : 'ltr'}
            />
          </CardBody>
        </Card>

        <Card>
          <CardHeader title="الحصص القادمة" description={`${sessions.length} حصة`} />
          <CardBody className="space-y-2">
            {loading ? <p className="text-sm text-slate-400">{t.loading}</p> : null}
            {sessions.slice(0, 8).map((session) => (
              <div key={session.id} className="rounded-xl border border-slate-100 p-3">
                <div className="flex items-center justify-between gap-2">
                  <p className="text-sm font-medium text-slate-800">{session.title}</p>
                  <Badge tone={session.provider === 'zoom' ? 'blue' : session.provider === 'google_meet' ? 'purple' : 'green'}>{session.provider}</Badge>
                </div>
                <p className="mt-1 text-xs text-slate-500">{date(session.starts_at)}</p>
                {session.join_url ? (
                  <a className="mt-2 inline-flex items-center gap-1 text-xs text-brand-600" href={session.join_url} target="_blank" rel="noreferrer">
                    <Video className="h-3.5 w-3.5" /> رابط الاجتماع
                  </a>
                ) : null}
              </div>
            ))}
            {!loading && sessions.length === 0 ? <p className="text-sm text-slate-400">{t.noData}</p> : null}
          </CardBody>
        </Card>
      </div>
    </AppShell>
  );
}
