'use client';

import { useRouter } from 'next/navigation';
import { useState } from 'react';
import { useAuth } from '@/lib/auth';

const demoAccounts = [
  { email: 'teacher@eduverse.test', role: 'مدرس' },
  { email: 'admin@eduverse.test', role: 'مدير منصة' },
  { email: 'sara@eduverse.test', role: 'طالبة' },
  { email: 'youssef@eduverse.test', role: 'ولي أمر' },
];

export default function LoginPage() {
  const { login, completeTwoFactor, t, lang, setLang } = useAuth();
  const router = useRouter();
  const [email, setEmail] = useState('teacher@eduverse.test');
  const [password, setPassword] = useState('password');
  const [error, setError] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);
  const [challenge, setChallenge] = useState<string | null>(null);
  const [code, setCode] = useState('');

  const routeFor = (response: { user: { is_platform_staff: boolean }; tenants: { role: string }[] }) => {
    const role = response.tenants[0]?.role;
    if (response.user.is_platform_staff || role === 'platform_admin') router.replace('/admin');
    else if (role === 'parent') router.replace('/parent');
    else if (role === 'student') router.replace('/student');
    else router.replace('/teacher');
  };

  const submit = async (event: React.FormEvent) => {
    event.preventDefault();
    setBusy(true);
    setError(null);

    try {
      const response = await login(email, password);
      if ('two_factor_required' in response) {
        setChallenge(response.challenge_token);
        return;
      }
      routeFor(response);
    } catch (exception) {
      setError((exception as { message?: string }).message ?? t.error);
    } finally {
      setBusy(false);
    }
  };

  const verify = async (event: React.FormEvent) => {
    event.preventDefault();
    if (!challenge) return;
    setBusy(true);
    setError(null);

    try {
      routeFor(await completeTwoFactor(challenge, code.trim()));
    } catch (exception) {
      setError((exception as { message?: string }).message ?? 'كود غير صحيح');
    } finally {
      setBusy(false);
    }
  };

  return (
    <main className="flex min-h-screen items-center justify-center bg-slate-50 px-4">
      <div className="w-full max-w-md">
        <div className="mb-6 text-center">
          <p className="text-2xl font-bold text-brand-600">{t.appName}</p>
          <p className="mt-1 text-sm text-slate-500">{t.tagline}</p>
        </div>

        {challenge ? (
          <form onSubmit={verify} className="card space-y-4 p-6">
            <div>
              <p className="text-sm font-semibold text-slate-800">التحقق بخطوتين</p>
              <p className="mt-1 text-xs text-slate-500">أدخل الكود من تطبيق Authenticator أو كود استرجاع.</p>
            </div>
            <div>
              <label className="label" htmlFor="code">الكود</label>
              <input
                id="code"
                className="input"
                inputMode="numeric"
                autoComplete="one-time-code"
                value={code}
                onChange={(e) => setCode(e.target.value)}
                maxLength={10}
                required
                autoFocus
              />
            </div>

            {error ? <p className="rounded-xl bg-rose-50 px-3 py-2 text-sm text-rose-700">{error}</p> : null}

            <button className="btn-primary w-full py-2.5" disabled={busy || code.length < 6} type="submit">
              {busy ? t.loading : 'تأكيد الدخول'}
            </button>
            <button type="button" className="btn-ghost w-full" onClick={() => { setChallenge(null); setCode(''); setError(null); }}>
              رجوع
            </button>
          </form>
        ) : (
        <form onSubmit={submit} className="card space-y-4 p-6">
          <div>
            <label className="label" htmlFor="email">{t.email}</label>
            <input id="email" className="input" type="email" value={email} onChange={(e) => setEmail(e.target.value)} required />
          </div>
          <div>
            <label className="label" htmlFor="password">{t.password}</label>
            <input id="password" className="input" type="password" value={password} onChange={(e) => setPassword(e.target.value)} required />
          </div>

          {error ? <p className="rounded-xl bg-rose-50 px-3 py-2 text-sm text-rose-700">{error}</p> : null}

          <button className="btn-primary w-full py-2.5" disabled={busy} type="submit">
            {busy ? t.loading : t.login}
          </button>

          <button type="button" className="btn-ghost w-full" onClick={() => setLang(lang === 'ar' ? 'en' : 'ar')}>
            {lang === 'ar' ? 'English' : 'العربية'}
          </button>
        </form>
        )}

        <div className="mt-4 card p-4 text-sm">
          <p className="mb-2 font-medium text-slate-700">حسابات تجريبية (كلمة المرور: password)</p>
          <ul className="space-y-1 text-slate-600">
            {demoAccounts.map((account) => (
              <li key={account.email}>
                <button className="text-brand-600 hover:underline" onClick={() => { setEmail(account.email); setPassword('password'); }}>
                  {account.email}
                </button>{' '}
                — {account.role}
              </li>
            ))}
          </ul>
        </div>
      </div>
    </main>
  );
}
