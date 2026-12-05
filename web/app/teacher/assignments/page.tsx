'use client';

import { useState } from 'react';
import { Plus } from 'lucide-react';
import { AppShell, teacherNav } from '@/components/AppShell';
import { Alert, Badge, Button, Card, CardBody, CardHeader, Dialog, DialogContent, DialogTrigger, Empty, Field, Input, Select, Table, Textarea } from '@/components/ui/kit';
import { api, download } from '@/lib/api';
import { useAuth } from '@/lib/auth';
import { date, useApi, useMutation } from '@/lib/hooks';

type Assignment = { id: number; title: string; status: string; due_at: string | null; max_points: string; submissions_count: number; course: { id: number; title: string } | null };
type Submission = { id: number; student_user_id: number; content: string | null; file_path: string | null; score: string | null; status: string; submitted_at: string; student: { id: number; name: string } | null };

export default function AssignmentsPage() {
  const { t } = useAuth();
  const { data, loading, reload } = useApi<{ data: Assignment[] }>('/teacher/assignments');
  const courses = useApi<{ data: { id: number; title: string }[] }>('/teacher/courses');
  const [selected, setSelected] = useState<number | null>(null);
  const detail = useApi<{ assignment: Assignment; submissions: Submission[] }>(selected ? `/teacher/assignments/${selected}/submissions` : null, [selected]);
  const { run, busy, error } = useMutation();
  const [open, setOpen] = useState(false);
  const [form, setForm] = useState({ title: '', instructions: '', course_id: '', due_at: '', max_points: '10', status: 'published' });
  const [grading, setGrading] = useState<{ id: number; score: string; feedback: string } | null>(null);

  const create = async (event: React.FormEvent) => {
    event.preventDefault();
    const result = await run(() =>
      api('/teacher/assignments', {
        method: 'POST',
        body: {
          title: form.title,
          instructions: form.instructions,
          course_id: form.course_id ? Number(form.course_id) : null,
          due_at: form.due_at || null,
          max_points: Number(form.max_points),
          status: form.status,
        },
      }),
    );
    if (result) {
      setOpen(false);
      setForm({ title: '', instructions: '', course_id: '', due_at: '', max_points: '10', status: 'published' });
      await reload();
    }
  };

  const grade = async () => {
    if (!grading) return;
    const result = await run(() =>
      api(`/teacher/submissions/${grading.id}/grade`, { method: 'POST', body: { score: Number(grading.score), feedback: grading.feedback } }),
    );
    if (result) {
      setGrading(null);
      await detail.reload();
    }
  };

  return (
    <AppShell nav={teacherNav(t)} area={t.teacherSpace}>
      <div className="mb-4 flex items-center justify-between gap-3">
        <div>
          <h2 className="text-lg font-semibold">{t.assignments}</h2>
          <p className="text-xs text-slate-500">واجبات وتسليمات وتصحيح</p>
        </div>
        <Dialog open={open} onOpenChange={setOpen}>
          <DialogTrigger asChild>
            <Button><Plus className="h-4 w-4" /> واجب جديد</Button>
          </DialogTrigger>
          <DialogContent title="واجب جديد">
            <form onSubmit={create} className="space-y-3">
              <Field label="العنوان"><Input value={form.title} onChange={(event) => setForm({ ...form, title: event.target.value })} required /></Field>
              <Field label={t.courses}>
                <Select
                  value={form.course_id}
                  onValueChange={(value) => setForm({ ...form, course_id: value })}
                  placeholder="بدون كورس"
                  items={(courses.data?.data ?? []).map((course) => ({ value: String(course.id), label: course.title }))}
                />
              </Field>
              <Field label="التعليمات"><Textarea rows={3} value={form.instructions} onChange={(event) => setForm({ ...form, instructions: event.target.value })} /></Field>
              <div className="grid gap-3 sm:grid-cols-2">
                <Field label="آخر موعد"><Input type="datetime-local" value={form.due_at} onChange={(event) => setForm({ ...form, due_at: event.target.value })} /></Field>
                <Field label="الدرجة من"><Input type="number" min="0" value={form.max_points} onChange={(event) => setForm({ ...form, max_points: event.target.value })} /></Field>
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

      <div className="grid gap-4 lg:grid-cols-5">
        <Card className="lg:col-span-2">
          <CardHeader title="الواجبات" description={`${data?.data.length ?? 0} واجب`} />
          <CardBody className="space-y-2">
            {loading ? <p className="text-sm text-slate-400">{t.loading}</p> : null}
            {data && data.data.length === 0 ? <Empty text={t.noData} /> : null}
            {(data?.data ?? []).map((assignment) => (
              <button
                key={assignment.id}
                onClick={() => setSelected(assignment.id)}
                className={`w-full rounded-xl border p-3 text-start ${selected === assignment.id ? 'border-brand-200 bg-brand-50' : 'border-slate-100 hover:bg-slate-50'}`}
              >
                <div className="flex items-center justify-between gap-2">
                  <p className="text-sm font-medium text-slate-800">{assignment.title}</p>
                  <Badge tone={assignment.status === 'published' ? 'green' : 'slate'}>{assignment.status}</Badge>
                </div>
                <p className="mt-1 text-xs text-slate-500">
                  {assignment.course?.title ?? 'بدون كورس'} · {assignment.submissions_count} تسليم
                </p>
              </button>
            ))}
          </CardBody>
        </Card>

        <Card className="lg:col-span-3">
          <CardHeader title={detail.data?.assignment.title ?? 'اختار واجب'} description={detail.data?.assignment.due_at ? `آخر موعد ${date(detail.data.assignment.due_at)}` : undefined} />
          <CardBody>
            {!selected ? <Empty text="اختار واجب لعرض التسليمات" /> : null}
            {detail.data && detail.data.submissions.length === 0 ? <Empty text="لا توجد تسليمات بعد" /> : null}
            {detail.data && detail.data.submissions.length > 0 ? (
              <Table head={['الطالب', 'الحالة', 'الدرجة', 'التاريخ', '']}>
                {detail.data.submissions.map((submission) => (
                  <tr key={submission.id}>
                    <td className="px-3 py-2 text-sm">{submission.student?.name ?? '—'}</td>
                    <td className="px-3 py-2"><Badge tone={submission.status === 'graded' ? 'green' : 'amber'}>{submission.status}</Badge></td>
                    <td className="px-3 py-2 text-sm">{submission.score ?? '—'}</td>
                    <td className="px-3 py-2 text-xs text-slate-500">{date(submission.submitted_at)}</td>
                    <td className="px-3 py-2 text-end">
                      <Button size="sm" onClick={() => setGrading({ id: submission.id, score: submission.score ?? '', feedback: '' })}>تصحيح</Button>
                    </td>
                  </tr>
                ))}
              </Table>
            ) : null}

            {grading ? (
              <div className="mt-4 space-y-2 rounded-xl border border-slate-200 p-3">
                <Field label="الدرجة"><Input type="number" min="0" value={grading.score} onChange={(event) => setGrading({ ...grading, score: event.target.value })} /></Field>
                <Field label="ملاحظات"><Textarea rows={2} value={grading.feedback} onChange={(event) => setGrading({ ...grading, feedback: event.target.value })} /></Field>
                <div className="flex justify-end gap-2">
                  <Button variant="outline" onClick={() => setGrading(null)}>{t.cancel}</Button>
                  <Button onClick={() => void grade()} disabled={busy}>{t.save}</Button>
                </div>
              </div>
            ) : null}
          </CardBody>
        </Card>
      </div>
    </AppShell>
  );
}
