'use client';

import { useEffect, useRef, useState } from 'react';
import { Check, Copy, Globe2, KeyRound, Palette, Plug, ShieldCheck, Upload } from 'lucide-react';
import { AppShell, teacherNav } from '@/components/AppShell';
import {
  Alert,
  Badge,
  Button,
  Card,
  CardBody,
  CardHeader,
  Field,
  Input,
  Tabs,
  TabsContent,
  TabsList,
  TabsTrigger,
  Textarea,
} from '@/components/ui/kit';
import { api, upload } from '@/lib/api';
import { useAuth } from '@/lib/auth';
import { useApi, useMutation } from '@/lib/hooks';

type Branding = { logo_path: string | null; primary_color: string; secondary_color: string; bio: string | null };
type Domain = { id: number; host: string; type: string; verified_at: string | null };
type IntegrationStatus = { mail: { driver: string; from: string; ready: boolean }; storage: { disk: string; max_upload_mb: number }; sms: { driver: string; ready: boolean }; whatsapp: { driver: string; ready: boolean }; ai: { provider: string; ready: boolean }; video: { provider: string; ready: boolean }; payments: { default: string; providers: string[] } };
type MfaStatus = { enabled: boolean; recovery_codes_remaining: number };

export default function SettingsPage() {
  const { t } = useAuth();
  const branding = useApi<{ branding: Branding }>('/teacher/branding');
  const domains = useApi<{ domains: Domain[]; txt_prefix: string }>('/teacher/domains');
  const integrations = useApi<IntegrationStatus>('/teacher/integrations');
  const mfa = useApi<MfaStatus>('/auth/2fa/status');
  const { run, busy, error } = useMutation();

  const [brandingForm, setBrandingForm] = useState({ primary_color: '#2563eb', secondary_color: '#0f172a', bio: '' });
  const [newDomain, setNewDomain] = useState('');
  const [instructions, setInstructions] = useState<{ name: string; value: string } | null>(null);
  const [setup, setSetup] = useState<{ secret: string; otpauth_url: string } | null>(null);
  const [code, setCode] = useState('');
  const [recovery, setRecovery] = useState<string[] | null>(null);
  const [password, setPassword] = useState('');
  const [notice, setNotice] = useState<string | null>(null);
  const logoInput = useRef<HTMLInputElement>(null);

  useEffect(() => {
    if (branding.data?.branding) {
      setBrandingForm({
        primary_color: branding.data.branding.primary_color ?? '#2563eb',
        secondary_color: branding.data.branding.secondary_color ?? '#0f172a',
        bio: branding.data.branding.bio ?? '',
      });
    }
  }, [branding.data]);

  const saveBranding = async () => {
    const result = await run(() => api('/teacher/branding', { method: 'PUT', body: brandingForm }));
    if (result) {
      setNotice('تم حفظ الهوية البصرية.');
      await branding.reload();
    }
  };

  const sendLogo = async (file: File) => {
    const form = new FormData();
    form.append('file', file);
    const result = await run(() => upload('/teacher/branding/logo', form));
    if (result) {
      setNotice('تم رفع الشعار.');
      await branding.reload();
    }
  };

  const addDomain = async (event: React.FormEvent) => {
    event.preventDefault();
    const result = await run(() =>
      api<{ instructions: { name: string; value: string } }>('/teacher/domains', { method: 'POST', body: { host: newDomain, type: 'custom' } }),
    );
    if (result) {
      setInstructions(result.instructions);
      setNewDomain('');
      await domains.reload();
    }
  };

  const verifyDomain = async (domain: Domain) => {
    const result = await run(() => api(`/teacher/domains/${domain.id}/verify`, { method: 'POST' }));
    if (result) {
      setNotice('تم التحقق من النطاق.');
      await domains.reload();
    }
  };

  const startTwoFactor = async () => {
    const result = await run(() => api<{ secret: string; otpauth_url: string }>('/auth/2fa/setup', { method: 'POST' }));
    if (result) setSetup(result);
  };

  const enableTwoFactor = async () => {
    const result = await run(() => api<{ recovery_codes: string[] }>('/auth/2fa/enable', { method: 'POST', body: { code } }));
    if (result) {
      setRecovery(result.recovery_codes);
      setSetup(null);
      setCode('');
      await mfa.reload();
    }
  };

  const disableTwoFactor = async () => {
    const result = await run(() => api('/auth/2fa/disable', { method: 'POST', body: { password } }));
    if (result) {
      setPassword('');
      await mfa.reload();
    }
  };

  const copy = async (value: string) => {
    await navigator.clipboard.writeText(value);
    setNotice('تم النسخ.');
  };

  const integrationRow = (label: string, value: string, ready: boolean) => (
    <div className="flex items-center justify-between gap-3 rounded-xl border border-slate-100 px-3 py-2">
      <div>
        <p className="text-sm font-medium text-slate-800">{label}</p>
        <p className="text-xs text-slate-500">{value}</p>
      </div>
      <Badge tone={ready ? 'green' : 'amber'}>{ready ? 'جاهز' : 'محتاج مفاتيح'}</Badge>
    </div>
  );

  return (
    <AppShell nav={teacherNav(t)} area={t.teacherSpace}>
      <div className="mb-4">
        <h2 className="text-lg font-semibold">{t.settings}</h2>
        <p className="text-xs text-slate-500">الهوية، الأمان، النطاقات، والتكاملات</p>
      </div>

      {error ? <Alert tone="error" className="mb-3">{error}</Alert> : null}
      {notice ? <Alert tone="success" className="mb-3">{notice}</Alert> : null}

      <Tabs defaultValue="branding">
        <TabsList>
          <TabsTrigger value="branding"><Palette className="me-1 inline h-4 w-4" /> {t.branding}</TabsTrigger>
          <TabsTrigger value="security"><ShieldCheck className="me-1 inline h-4 w-4" /> {t.security}</TabsTrigger>
          <TabsTrigger value="domains"><Globe2 className="me-1 inline h-4 w-4" /> {t.domains}</TabsTrigger>
          <TabsTrigger value="integrations"><Plug className="me-1 inline h-4 w-4" /> {t.integrations}</TabsTrigger>
        </TabsList>

        <TabsContent value="branding">
          <div className="grid gap-4 lg:grid-cols-2">
            <Card>
              <CardHeader title={t.branding} description="الألوان والنبذة والشعار" />
              <CardBody className="space-y-3">
                <div className="grid gap-3 sm:grid-cols-2">
                  <Field label="اللون الأساسي">
                    <input type="color" className="h-10 w-full rounded-xl border border-slate-300" value={brandingForm.primary_color} onChange={(event) => setBrandingForm({ ...brandingForm, primary_color: event.target.value })} />
                  </Field>
                  <Field label="اللون الثانوي">
                    <input type="color" className="h-10 w-full rounded-xl border border-slate-300" value={brandingForm.secondary_color} onChange={(event) => setBrandingForm({ ...brandingForm, secondary_color: event.target.value })} />
                  </Field>
                </div>
                <Field label="نبذة"><Textarea rows={4} value={brandingForm.bio} onChange={(event) => setBrandingForm({ ...brandingForm, bio: event.target.value })} /></Field>
                <div className="flex items-center justify-between gap-2">
                  <input ref={logoInput} type="file" accept="image/*" className="hidden" onChange={(event) => {
                    const file = event.target.files?.[0];
                    if (file) void sendLogo(file);
                    event.target.value = '';
                  }} />
                  <Button variant="outline" onClick={() => logoInput.current?.click()}><Upload className="h-4 w-4" /> رفع شعار</Button>
                  <Button onClick={() => void saveBranding()} disabled={busy}>{t.save}</Button>
                </div>
                {branding.data?.branding.logo_path ? <p className="text-xs text-slate-400">الشعار الحالي: {branding.data.branding.logo_path}</p> : null}
              </CardBody>
            </Card>

            <Card>
              <CardHeader title="معاينة" description="شكل الهوية على الموقع" />
              <CardBody>
                <div className="rounded-2xl p-6 text-white" style={{ background: brandingForm.primary_color }}>
                  <p className="text-xs opacity-80">مساحة تعليمية</p>
                  <p className="mt-1 text-xl font-bold">{branding.data?.branding ? 'اسم المساحة' : 'EDUVERSE'}</p>
                  <p className="mt-3 text-sm opacity-90">{brandingForm.bio || 'نبذة قصيرة عن المساحة تظهر للطلاب وأولياء الأمور.'}</p>
                </div>
                <div className="mt-3 rounded-2xl p-4 text-white" style={{ background: brandingForm.secondary_color }}>
                  <p className="text-sm">اللون الثانوي</p>
                </div>
              </CardBody>
            </Card>
          </div>
        </TabsContent>

        <TabsContent value="security">
          <Card>
            <CardHeader
              title={t.twoFactor}
              description={mfa.data?.enabled ? `مفعل · باقي ${mfa.data.recovery_codes_remaining} أكواد استرجاع` : 'غير مفعل'}
              action={<Badge tone={mfa.data?.enabled ? 'green' : 'slate'}>{mfa.data?.enabled ? t.active : t.inactive}</Badge>}
            />
            <CardBody className="space-y-3">
              {!mfa.data?.enabled && !setup ? (
                <Button onClick={() => void startTwoFactor()}><KeyRound className="h-4 w-4" /> تفعيل التحقق بخطوتين</Button>
              ) : null}

              {setup ? (
                <div className="space-y-3">
                  <Alert tone="info">
                    أضف الحساب في تطبيق Authenticator (Google Authenticator أو أي تطبيق TOTP) باستخدام المفتاح:
                    <div className="mt-2 flex items-center gap-2">
                      <code className="rounded-lg bg-white px-2 py-1 text-xs">{setup.secret}</code>
                      <Button size="icon" variant="ghost" onClick={() => void copy(setup.secret)}><Copy className="h-4 w-4" /></Button>
                    </div>
                  </Alert>
                  <Field label="الكود من التطبيق"><Input id="totp-code" aria-label="كود التحقق" value={code} onChange={(event) => setCode(event.target.value)} inputMode="numeric" maxLength={6} /></Field>
                  <Button onClick={() => void enableTwoFactor()} disabled={busy || code.length < 6}><Check className="h-4 w-4" /> تأكيد وتفعيل</Button>
                </div>
              ) : null}

              {recovery ? (
                <Alert tone="warning">
                  احفظ أكواد الاسترجاع دي، مش هتظهر تاني:
                  <div className="mt-2 grid grid-cols-2 gap-1 text-xs">
                    {recovery.map((item) => <code key={item} className="rounded bg-white px-2 py-1">{item}</code>)}
                  </div>
                </Alert>
              ) : null}

              {mfa.data?.enabled ? (
                <div className="space-y-2 border-t border-slate-100 pt-3">
                  <Field label="كلمة المرور لإيقاف التحقق"><Input aria-label="كلمة المرور" type="password" value={password} onChange={(event) => setPassword(event.target.value)} /></Field>
                  <Button variant="danger" onClick={() => void disableTwoFactor()} disabled={busy || !password}>إيقاف التحقق بخطوتين</Button>
                </div>
              ) : null}
            </CardBody>
          </Card>
        </TabsContent>

        <TabsContent value="domains">
          <Card>
            <CardHeader title={t.domains} description="نطاق خاص لكل مساحة، مع تحقق DNS" />
            <CardBody className="space-y-3">
              <form onSubmit={addDomain} className="flex flex-wrap items-end gap-2">
                <div className="flex-1">
                  <Field label="النطاق"><Input aria-label="النطاق" value={newDomain} onChange={(event) => setNewDomain(event.target.value)} placeholder="learn.myacademy.com" required /></Field>
                </div>
                <Button type="submit" disabled={busy}>إضافة</Button>
              </form>

              {instructions ? (
                <Alert tone="info">
                  أضف سجل TXT في DNS:
                  <div className="mt-2 space-y-1 text-xs">
                    <p>Name: <code className="rounded bg-white px-1">{instructions.name}</code></p>
                    <p>Value: <code className="rounded bg-white px-1">{instructions.value}</code></p>
                  </div>
                </Alert>
              ) : null}

              <div className="space-y-2">
                {(domains.data?.domains ?? []).map((domain) => (
                  <div key={domain.id} className="flex items-center justify-between gap-3 rounded-xl border border-slate-100 px-3 py-2">
                    <div>
                      <p className="text-sm font-medium text-slate-800">{domain.host}</p>
                      <p className="text-xs text-slate-500">{domain.verified_at ? `تم التحقق ${new Date(domain.verified_at).toLocaleDateString('ar-EG')}` : 'بانتظار التحقق'}</p>
                    </div>
                    {domain.verified_at ? <Badge tone="green">متحقق</Badge> : <Button size="sm" onClick={() => void verifyDomain(domain)}>{t.verify}</Button>}
                  </div>
                ))}
                {(domains.data?.domains ?? []).length === 0 ? <p className="text-sm text-slate-400">{t.noData}</p> : null}
              </div>
            </CardBody>
          </Card>
        </TabsContent>

        <TabsContent value="integrations">
          <Card>
            <CardHeader title={t.integrations} description="حالة كل تكامل: جاهز أو محتاج مفاتيح" />
            <CardBody className="space-y-2">
              {integrations.data ? (
                <>
                  {integrationRow('البريد', `${integrations.data.mail.driver} · ${integrations.data.mail.from}`, integrations.data.mail.ready)}
                  {integrationRow('التخزين', `${integrations.data.storage.disk} · حد ${integrations.data.storage.max_upload_mb}MB`, true)}
                  {integrationRow('SMS', integrations.data.sms.driver, integrations.data.sms.ready)}
                  {integrationRow('WhatsApp', integrations.data.whatsapp.driver, integrations.data.whatsapp.ready)}
                  {integrationRow('الذكاء الاصطناعي', integrations.data.ai.provider, integrations.data.ai.ready)}
                  {integrationRow('الفيديو', integrations.data.video.provider, integrations.data.video.ready)}
                  {integrationRow('المدفوعات', `${integrations.data.payments.default} · ${integrations.data.payments.providers.join(', ')}`, true)}
                </>
              ) : (
                <p className="text-sm text-slate-400">{t.loading}</p>
              )}
            </CardBody>
          </Card>
        </TabsContent>
      </Tabs>
    </AppShell>
  );
}
