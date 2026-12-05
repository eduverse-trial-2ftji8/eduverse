'use client';

import { useState } from 'react';
import { Megaphone, Send } from 'lucide-react';
import { AppShell, teacherNav } from '@/components/AppShell';
import { RichTextEditor } from '@/components/RichTextEditor';
import { Alert, Badge, Button, Card, CardBody, CardHeader, Field, Input, Select } from '@/components/ui/kit';
import { api } from '@/lib/api';
import { useAuth } from '@/lib/auth';
import { date, useApi, useMutation } from '@/lib/hooks';

type Announcement = {
  id: number;
  title: string;
  body: string;
  audience: 'all' | 'group' | 'course' | 'parents';
  published_at: string | null;
};

const audiences = [
  { value: 'all', label: 'الجميع' },
  { value: 'group', label: 'مجموعة' },
  { value: 'course', label: 'كورس' },
  { value: 'parents', label: 'أولياء الأمور' },
];

export default function AnnouncementsPage() {
  const { t } = useAuth();
  const list = useApi<{ announcements: { data: Announcement[] } }>('/teacher/announcements');
  const groups = useApi<{ groups: { id: number; name: string }[] }>('/teacher/groups');
  const courses = useApi<{ data: { id: number; title: string }[] }>('/teacher/courses');
  const { run, busy, error } = useMutation();

  const [form, setForm] = useState({ title: '', body: '', audience: 'all', group_id: '', course_id: '' });
  const [notice, setNotice] = useState<string | null>(null);

  const submit = async (event: React.FormEvent) => {
    event.preventDefault();
    const payload: Record<string, unknown> = { title: form.title, body: form.body, audience: form.audience };
    if (form.audience === 'group' && form.group_id) payload.group_id = Number(form.group_id);
    if (form.audience === 'course' && form.course_id) payload.course_id = Number(form.course_id);

    const result = await run(() => api('/teacher/announcements', { method: 'POST', body: payload }));
    if (result) {
      setForm({ title: '', body: '', audience: 'all', group_id: '', course_id: '' });
      setNotice('تم نشر الإعلان وإرسال الإشعارات.');
      await list.reload();
    }
  };

  const groupItems = (groups.data?.groups ?? []).map((group) => ({ value: String(group.id), label: group.name }));
  const courseItems = (courses.data?.data ?? []).map((course) => ({ value: String(course.id), label: course.title }));
  const announcements = list.data?.announcements.data ?? [];

  return (
    <AppShell nav={teacherNav(t)} area={t.teacherSpace}>
      <div className="mb-4">
        <h2 className="text-lg font-semibold">{t.announcements}</h2>
        <p className="text-xs text-slate-500">إعلان يظهر للطلاب وأولياء الأمور، مع بريد وإشعار</p>
      </div>

      {error ? <Alert tone="error" className="mb-3">{error}</Alert> : null}
      {notice ? <Alert tone="success" className="mb-3">{notice}</Alert> : null}

      <div className="grid gap-4 lg:grid-cols-2">
        <Card>
          <CardHeader title="إعلان جديد" description="محتوى منسق مع عناوين وقوائم" />
          <CardBody>
            <form onSubmit={submit} className="space-y-3">
              <Field label="العنوان">
                <Input aria-label="عنوان الإعلان" value={form.title} onChange={(event) => setForm({ ...form, title: event.target.value })} required maxLength={160} />
              </Field>
              <Field label="الجمهور">
                <Select
                  value={form.audience}
                  onValueChange={(value) => setForm({ ...form, audience: value })}
                  items={audiences}
                />
              </Field>
              {form.audience === 'group' ? (
                <Field label="المجموعة">
                  <Select value={form.group_id} onValueChange={(value) => setForm({ ...form, group_id: value })} items={groupItems} placeholder="اختر مجموعة" />
                </Field>
              ) : null}
              {form.audience === 'course' ? (
                <Field label="الكورس">
                  <Select value={form.course_id} onValueChange={(value) => setForm({ ...form, course_id: value })} items={courseItems} placeholder="اختر كورس" />
                </Field>
              ) : null}
              <Field label="المحتوى">
                <div className="rounded-xl border border-slate-300">
                  <RichTextEditor value={form.body} onChange={(html) => setForm({ ...form, body: html })} minHeight={200} />
                </div>
              </Field>
              <Button type="submit" disabled={busy || !form.title || !form.body}>
                <Send className="h-4 w-4" /> نشر
              </Button>
            </form>
          </CardBody>
        </Card>

        <Card>
          <CardHeader title="الإعلانات المنشورة" description={`${announcements.length} إعلان`} />
          <CardBody className="space-y-3">
            {list.loading ? <p className="text-sm text-slate-400">{t.loading}</p> : null}
            {announcements.length === 0 && !list.loading ? <p className="text-sm text-slate-400">{t.noData}</p> : null}
            {announcements.map((announcement) => (
              <div key={announcement.id} className="rounded-xl border border-slate-100 p-3">
                <div className="flex items-center justify-between gap-2">
                  <p className="text-sm font-semibold text-slate-800">{announcement.title}</p>
                  <Badge tone="blue">{audiences.find((item) => item.value === announcement.audience)?.label ?? announcement.audience}</Badge>
                </div>
                <div className="prose prose-sm mt-2 max-w-none text-slate-600" dangerouslySetInnerHTML={{ __html: announcement.body }} />
                <p className="mt-2 flex items-center gap-1 text-xs text-slate-400">
                  <Megaphone className="h-3 w-3" /> {announcement.published_at ? date(announcement.published_at) : 'مسودة'}
                </p>
              </div>
            ))}
          </CardBody>
        </Card>
      </div>
    </AppShell>
  );
}
