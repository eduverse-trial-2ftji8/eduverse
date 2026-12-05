'use client';

import { useState } from 'react';
import { Award, Download, Plus } from 'lucide-react';
import { AppShell, teacherNav } from '@/components/AppShell';
import { Alert, Badge, Button, Card, CardBody, CardHeader, Dialog, DialogContent, DialogTrigger, Empty, Field, Select, Table } from '@/components/ui/kit';
import { api, download } from '@/lib/api';
import { useAuth } from '@/lib/auth';
import { useApi, useMutation } from '@/lib/hooks';

type Certificate = { id: number; serial: string; issued_at: string; course: { id: number; title: string } | null; student: { id: number; name: string } | null };
type Course = { id: number; title: string };
type Student = { id: number; name: string; user_id: number | null };

export default function CertificatesPage() {
  const { t } = useAuth();
  const { data, loading, reload } = useApi<{ data: Certificate[] }>('/teacher/certificates');
  const courses = useApi<{ data: Course[] }>('/teacher/courses');
  const students = useApi<{ data: Student[] }>('/teacher/students');
  const { run, busy, error } = useMutation();
  const [open, setOpen] = useState(false);
  const [form, setForm] = useState({ course_id: '', student_user_id: '' });
  const [notice, setNotice] = useState<string | null>(null);

  const issue = async (event: React.FormEvent) => {
    event.preventDefault();
    setNotice(null);

    const result = await run(() =>
      api('/teacher/certificates', {
        method: 'POST',
        body: { course_id: Number(form.course_id), student_user_id: Number(form.student_user_id) },
      }),
    );

    if (result) {
      setOpen(false);
      setForm({ course_id: '', student_user_id: '' });
      setNotice('تم إصدار الشهادة وإرسالها للطالب.');
      await reload();
    }
  };

  return (
    <AppShell nav={teacherNav(t)} area={t.teacherSpace}>
      <div className="mb-4 flex items-center justify-between gap-3">
        <div>
          <h2 className="text-lg font-semibold">{t.certificates}</h2>
          <p className="text-xs text-slate-500">شهادات PDF بQR ورقم تسلسلي للتحقق</p>
        </div>
        <Dialog open={open} onOpenChange={setOpen}>
          <DialogTrigger asChild>
            <Button><Plus className="h-4 w-4" /> إصدار شهادة</Button>
          </DialogTrigger>
          <DialogContent title="إصدار شهادة" description="الطالب لازم يكون مشترك في الكورس.">
            <form onSubmit={issue} className="space-y-3">
              <Field label={t.courses}>
                <Select
                  value={form.course_id}
                  onValueChange={(value) => setForm({ ...form, course_id: value })}
                  placeholder="اختار كورس"
                  items={(courses.data?.data ?? []).map((course) => ({ value: String(course.id), label: course.title }))}
                />
              </Field>
              <Field label={t.students}>
                <Select
                  value={form.student_user_id}
                  onValueChange={(value) => setForm({ ...form, student_user_id: value })}
                  placeholder="اختار طالب"
                  items={(students.data?.data ?? []).filter((student) => student.user_id).map((student) => ({ value: String(student.user_id), label: student.name }))}
                />
              </Field>
              {error ? <Alert tone="error">{error}</Alert> : null}
              <div className="flex justify-end gap-2 pt-2">
                <Button variant="outline" onClick={() => setOpen(false)}>{t.cancel}</Button>
                <Button type="submit" disabled={busy || !form.course_id || !form.student_user_id}>{t.create}</Button>
              </div>
            </form>
          </DialogContent>
        </Dialog>
      </div>

      {notice ? <Alert tone="success" className="mb-3">{notice}</Alert> : null}
      {error ? <Alert tone="error" className="mb-3">{error}</Alert> : null}

      <Card>
        <CardHeader title="الشهادات الصادرة" description={`${data?.data.length ?? 0} شهادة`} />
        <CardBody>
          {loading ? <p className="text-sm text-slate-400">{t.loading}</p> : null}
          {data && data.data.length === 0 ? <Empty text={t.noData} /> : null}
          {data && data.data.length > 0 ? (
            <Table head={['الطالب', t.courses, 'الرقم التسلسلي', 'التاريخ', '']}>
              {data.data.map((certificate) => (
                <tr key={certificate.id}>
                  <td className="px-3 py-2 text-sm">{certificate.student?.name ?? '—'}</td>
                  <td className="px-3 py-2 text-sm text-slate-600">{certificate.course?.title ?? '—'}</td>
                  <td className="px-3 py-2"><Badge tone="purple">{certificate.serial}</Badge></td>
                  <td className="px-3 py-2 text-xs text-slate-500">{certificate.issued_at ? new Date(certificate.issued_at).toLocaleDateString('ar-EG') : '—'}</td>
                  <td className="px-3 py-2 text-end">
                    <Button size="sm" variant="outline" onClick={() => void download(`/teacher/certificates/${certificate.id}/pdf`, `certificate-${certificate.serial}.pdf`)}>
                      <Download className="h-4 w-4" /> PDF
                    </Button>
                  </td>
                </tr>
              ))}
            </Table>
          ) : null}
        </CardBody>
      </Card>
    </AppShell>
  );
}
