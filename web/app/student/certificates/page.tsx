'use client';

import { useState } from 'react';
import { Award, Download, ExternalLink } from 'lucide-react';
import { AppShell, studentNav } from '@/components/AppShell';
import { Alert, Badge, Button, Card, CardBody, CardHeader, Empty } from '@/components/ui/kit';
import { download } from '@/lib/api';
import { useAuth } from '@/lib/auth';
import { date, useApi } from '@/lib/hooks';

type Certificate = {
  id: number;
  serial: string;
  title: string | null;
  issued_at: string | null;
  course?: { id: number; title: string } | null;
};

export default function StudentCertificatesPage() {
  const { t } = useAuth();
  const { data, loading, error } = useApi<{ certificates: Certificate[] }>('/student/certificates');
  const [busyId, setBusyId] = useState<number | null>(null);
  const [notice, setNotice] = useState<string | null>(null);

  const fetchPdf = async (certificate: Certificate) => {
    setBusyId(certificate.id);
    setNotice(null);
    try {
      await download(`/student/certificates/${certificate.id}/pdf`, `certificate-${certificate.serial}.pdf`);
    } catch {
      setNotice('تعذر تحميل الشهادة. جرب تاني.');
    } finally {
      setBusyId(null);
    }
  };

  const certificates = data?.certificates ?? [];

  return (
    <AppShell nav={studentNav(t)} area={t.studentSpace}>
      <div className="mb-4">
        <h2 className="text-lg font-semibold">{t.certificates}</h2>
        <p className="text-xs text-slate-500">شهاداتك مع رابط تحقق عام لكل واحدة</p>
      </div>

      {error ? <Alert tone="error" className="mb-3">{error.message}</Alert> : null}
      {notice ? <Alert tone="warning" className="mb-3">{notice}</Alert> : null}

      <Card>
        <CardHeader title="شهاداتي" description={`${certificates.length} شهادة`} />
        <CardBody className="space-y-3">
          {loading ? <p className="text-sm text-slate-400">{t.loading}</p> : null}
          {!loading && certificates.length === 0 ? <Empty text={t.noData} /> : null}
          {certificates.map((certificate) => (
            <div key={certificate.id} className="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-slate-100 p-3">
              <div className="flex items-start gap-3">
                <span className="rounded-xl bg-amber-50 p-2 text-amber-600"><Award className="h-5 w-5" /></span>
                <div>
                  <p className="text-sm font-semibold text-slate-800">{certificate.course?.title ?? certificate.title ?? 'شهادة إتمام'}</p>
                  <p className="text-xs text-slate-500">رقم: {certificate.serial} · {certificate.issued_at ? date(certificate.issued_at) : '—'}</p>
                </div>
              </div>
              <div className="flex items-center gap-2">
                <Badge tone="green">{t.active}</Badge>
                <Button size="sm" variant="outline" onClick={() => void fetchPdf(certificate)} disabled={busyId === certificate.id}>
                  <Download className="h-4 w-4" /> PDF
                </Button>
                <a
                  className="inline-flex items-center gap-1 rounded-xl px-2 py-1 text-xs text-brand-700 hover:bg-brand-50"
                  href={`/verify/${certificate.serial}`}
                  target="_blank"
                  rel="noreferrer"
                >
                  <ExternalLink className="h-3.5 w-3.5" /> تحقق
                </a>
              </div>
            </div>
          ))}
        </CardBody>
      </Card>
    </AppShell>
  );
}
