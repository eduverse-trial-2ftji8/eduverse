'use client';

import { useRef, useState } from 'react';
import { FolderOpen, Trash2, Upload } from 'lucide-react';
import { AppShell, teacherNav } from '@/components/AppShell';
import { Alert, Badge, Button, Card, CardBody, CardHeader, Empty, Progress, Table } from '@/components/ui/kit';
import { api, download, upload } from '@/lib/api';
import { useAuth } from '@/lib/auth';
import { useApi, useMutation } from '@/lib/hooks';

type Asset = { id: number; path: string; mime: string; size: number; kind: string; url: string; created_at: string };
type Usage = { used_bytes: number; limit_bytes: number; remaining_bytes: number | null; disk: string };

const formatBytes = (bytes: number) => {
  if (!bytes) return '0 MB';
  const mb = bytes / (1024 * 1024);
  return mb >= 1024 ? `${(mb / 1024).toFixed(2)} GB` : `${mb.toFixed(2)} MB`;
};

export default function MediaPage() {
  const { t } = useAuth();
  const { data, loading, reload } = useApi<{ data: Asset[] }>('/teacher/media');
  const usage = useApi<Usage>('/teacher/media/usage');
  const { run, busy, error } = useMutation();
  const inputRef = useRef<HTMLInputElement>(null);
  const [notice, setNotice] = useState<string | null>(null);

  const send = async (file: File) => {
    setNotice(null);
    const form = new FormData();
    form.append('file', file);
    form.append('kind', 'file');

    const result = await run(() => upload('/teacher/media', form));
    if (result) {
      setNotice('تم الرفع.');
      await reload();
      await usage.reload();
    }
  };

  const remove = async (asset: Asset) => {
    if (!window.confirm('حذف الملف؟')) return;
    const result = await run(() => api(`/teacher/media/${asset.id}`, { method: 'DELETE' }));
    if (result) {
      await reload();
      await usage.reload();
    }
  };

  const usedPercent = usage.data && usage.data.limit_bytes > 0 ? (usage.data.used_bytes / usage.data.limit_bytes) * 100 : 0;

  return (
    <AppShell nav={teacherNav(t)} area={t.teacherSpace}>
      <div className="mb-4 flex flex-wrap items-center justify-between gap-3">
        <div>
          <h2 className="text-lg font-semibold">{t.media}</h2>
          <p className="text-xs text-slate-500">مكتبة ملفات المساحة، معزولة لكل مدرس</p>
        </div>
        <div className="flex gap-2">
          <input
            ref={inputRef}
            type="file"
            className="hidden"
            onChange={(event) => {
              const file = event.target.files?.[0];
              if (file) void send(file);
              event.target.value = '';
            }}
          />
          <Button disabled={busy} onClick={() => inputRef.current?.click()}>
            <Upload className="h-4 w-4" /> {t.upload}
          </Button>
        </div>
      </div>

      {error ? <Alert tone="error" className="mb-3">{error}</Alert> : null}
      {notice ? <Alert tone="success" className="mb-3">{notice}</Alert> : null}

      <div className="grid gap-4 lg:grid-cols-4">
        <Card className="lg:col-span-1">
          <CardHeader title={t.quota} description={`disk: ${usage.data?.disk ?? '—'}`} />
          <CardBody className="space-y-2">
            <p className="text-2xl font-bold">{formatBytes(usage.data?.used_bytes ?? 0)}</p>
            <p className="text-xs text-slate-500">
              من {usage.data && usage.data.limit_bytes > 0 ? formatBytes(usage.data.limit_bytes) : 'غير محدود'}
            </p>
            {usage.data && usage.data.limit_bytes > 0 ? <Progress value={usedPercent} /> : null}
          </CardBody>
        </Card>

        <Card className="lg:col-span-3">
          <CardHeader title="الملفات" description={`${data?.data.length ?? 0} ملف`} />
          <CardBody>
            {loading ? <p className="text-sm text-slate-400">{t.loading}</p> : null}
            {data && data.data.length === 0 ? <Empty text={t.noData} /> : null}
            {data && data.data.length > 0 ? (
              <Table head={['الاسم', 'النوع', 'الحجم', 'التاريخ', '']}>
                {data.data.map((asset) => (
                  <tr key={asset.id}>
                    <td className="px-3 py-2">
                      <span className="flex items-center gap-2 text-sm text-slate-700">
                        <FolderOpen className="h-4 w-4 text-slate-400" />
                        {asset.path.split('/').pop()}
                      </span>
                    </td>
                    <td className="px-3 py-2"><Badge tone="slate">{asset.kind}</Badge></td>
                    <td className="px-3 py-2 text-xs text-slate-500">{formatBytes(asset.size)}</td>
                    <td className="px-3 py-2 text-xs text-slate-500">{new Date(asset.created_at).toLocaleDateString('ar-EG')}</td>
                    <td className="px-3 py-2 text-end">
                      <div className="flex justify-end gap-1">
                        <Button size="sm" variant="outline" onClick={() => void download(`/files/${asset.id}/download`, asset.path.split('/').pop() ?? 'file')}>
                          {t.download}
                        </Button>
                        <Button size="icon" variant="ghost" onClick={() => void remove(asset)}>
                          <Trash2 className="h-4 w-4 text-rose-500" />
                        </Button>
                      </div>
                    </td>
                  </tr>
                ))}
              </Table>
            ) : null}
          </CardBody>
        </Card>
      </div>
    </AppShell>
  );
}
