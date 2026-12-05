'use client';

import { useRef, useState } from 'react';
import { CalendarClock, CheckCircle2, ClipboardList, Upload } from 'lucide-react';
import { AppShell, studentNav } from '@/components/AppShell';
import { Alert, Badge, Button, Card, CardBody, CardHeader, Empty, Field, Textarea } from '@/components/ui/kit';
import { upload } from '@/lib/api';
import { useAuth } from '@/lib/auth';
import { date, useApi, useMutation } from '@/lib/hooks';

type Assignment = {
  id: number;
  title: string;
  description: string | null;
  due_at: string | null;
  max_points: string | number | null;
  allow_late: boolean;
};

type Submission = {
  id: number;
  assignment_id: number;
  status: string;
  submitted_at: string | null;
  is_late: boolean;
  score: string | number | null;
  feedback: string | null;
};

export default function StudentAssignmentsPage() {
  const { t } = useAuth();
  const { data, loading, error, reload } = useApi<{ assignments: Assignment[]; submissions: Submission[] }>('/student/assignments');
  const { run, busy, error: mutationError } = useMutation();

  const [openId, setOpenId] = useState<number | null>(null);
  const [content, setContent] = useState('');
  const [file, setFile] = useState<File | null>(null);
  const [notice, setNotice] = useState<string | null>(null);
  const inputRef = useRef<HTMLInputElement>(null);

  const submit = async (assignment: Assignment) => {
    if (!file) {
      setNotice('اختار ملف التسليم الأول.');
      return;
    }
    const form = new FormData();
    form.append('file', file);
    if (content) form.append('content', content);

    const result = await run(() => upload(`/student/assignments/${assignment.id}/upload`, form));
    if (result) {
      setNotice('تم تسليم الواجب.');
      setOpenId(null);
      setContent('');
      setFile(null);
      await reload();
    }
  };

  const assignments = data?.assignments ?? [];
  const submissions = data?.submissions ?? [];
  const submissionFor = (id: number) => submissions.find((item) => item.assignment_id === id);

  return (
    <AppShell nav={studentNav(t)} area={t.studentSpace}>
      <div className="mb-4">
        <h2 className="text-lg font-semibold">{t.assignments}</h2>
        <p className="text-xs text-slate-500">ارفع تسليمك قبل الموعد، وتابع الدرجة والتقييم</p>
      </div>

      {error ? <Alert tone="error" className="mb-3">{error.message}</Alert> : null}
      {mutationError ? <Alert tone="error" className="mb-3">{mutationError}</Alert> : null}
      {notice ? <Alert tone="success" className="mb-3">{notice}</Alert> : null}

      {loading ? <p className="text-sm text-slate-400">{t.loading}</p> : null}
      {!loading && assignments.length === 0 ? <Empty text={t.noData} /> : null}

      <div className="space-y-3">
        {assignments.map((assignment) => {
          const submission = submissionFor(assignment.id);
          const late = assignment.due_at ? new Date(assignment.due_at).getTime() < Date.now() : false;

          return (
            <Card key={assignment.id}>
              <CardHeader
                title={<span className="flex items-center gap-2"><ClipboardList className="h-4 w-4 text-slate-400" /> {assignment.title}</span>}
                description={assignment.description ?? undefined}
                action={
                  submission ? (
                    <Badge tone={submission.status === 'graded' ? 'green' : 'blue'}>
                      {submission.status === 'graded' ? `تم التقييم ${submission.score ?? ''}` : 'تم التسليم'}
                    </Badge>
                  ) : late && !assignment.allow_late ? (
                    <Badge tone="red">انتهى الموعد</Badge>
                  ) : (
                    <Badge tone="amber">لم يتم التسليم</Badge>
                  )
                }
              />
              <CardBody className="space-y-3">
                <div className="flex flex-wrap items-center gap-3 text-xs text-slate-500">
                  <span className="flex items-center gap-1"><CalendarClock className="h-3.5 w-3.5" /> {assignment.due_at ? date(assignment.due_at) : 'بدون موعد'}</span>
                  <span>الدرجة من {assignment.max_points ?? 100}</span>
                  {assignment.allow_late ? <span>يقبل التسليم المتأخر</span> : null}
                  {submission?.submitted_at ? <span className="flex items-center gap-1 text-emerald-600"><CheckCircle2 className="h-3.5 w-3.5" /> سلمت {date(submission.submitted_at)}</span> : null}
                </div>

                {submission?.feedback ? <Alert tone="info">تقييم المعلم: {submission.feedback}</Alert> : null}

                {openId === assignment.id ? (
                  <div className="space-y-3 rounded-xl border border-slate-200 p-3">
                    <Field label="ملاحظات (اختياري)">
                      <Textarea rows={3} value={content} onChange={(event) => setContent(event.target.value)} />
                    </Field>
                    <Field label="ملف التسليم" hint="PDF أو صورة أو مستند، بحد أقصى حسب إعدادات المنصة">
                      <div className="flex items-center gap-2">
                        <input
                          ref={inputRef}
                          type="file"
                          className="hidden"
                          onChange={(event) => setFile(event.target.files?.[0] ?? null)}
                        />
                        <Button variant="outline" onClick={() => inputRef.current?.click()}>
                          <Upload className="h-4 w-4" /> {file ? file.name : 'اختار ملف'}
                        </Button>
                      </div>
                    </Field>
                    <div className="flex gap-2">
                      <Button onClick={() => void submit(assignment)} disabled={busy || !file}>تسليم</Button>
                      <Button variant="ghost" onClick={() => { setOpenId(null); setFile(null); setContent(''); }}>إلغاء</Button>
                    </div>
                  </div>
                ) : (
                  <Button size="sm" variant={submission ? 'outline' : 'primary'} onClick={() => setOpenId(assignment.id)}>
                    {submission ? 'تسليم نسخة جديدة' : 'تسليم الواجب'}
                  </Button>
                )}
              </CardBody>
            </Card>
          );
        })}
      </div>
    </AppShell>
  );
}
