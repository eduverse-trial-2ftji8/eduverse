'use client';

import { createContext, useContext, useEffect, useMemo, useState } from 'react';
import { api, LoginResponse, TwoFactorChallenge, setTenant, setToken, getToken, getTenant } from './api';
import { Lang, dict, Dict } from './i18n';

type TenantRef = { id: number; slug: string; name: string; role: string; status: string };

type Session = {
  user: { id: number; name: string; email: string; is_platform_staff: boolean } | null;
  tenants: TenantRef[];
  tenant: TenantRef | null;
};

type AuthContextValue = {
  session: Session;
  loading: boolean;
  lang: Lang;
  t: Dict;
  setLang: (lang: Lang) => void;
  login: (email: string, password: string) => Promise<LoginResponse | TwoFactorChallenge>;
  completeTwoFactor: (challengeToken: string, code: string) => Promise<LoginResponse>;
  logout: () => void;
  switchTenant: (tenant: TenantRef) => void;
  refresh: () => Promise<void>;
};

const AuthContext = createContext<AuthContextValue | null>(null);

export function AuthProvider({ children }: { children: React.ReactNode }) {
  const [session, setSession] = useState<Session>({ user: null, tenants: [], tenant: null });
  const [loading, setLoading] = useState(true);
  const [lang, setLangState] = useState<Lang>('ar');

  const refresh = async () => {
    if (!getToken()) {
      setSession({ user: null, tenants: [], tenant: null });
      setLoading(false);
      return;
    }

    try {
      const me = await api<{ user: Session['user']; tenants: TenantRef[] }>('/auth/me');
      const stored = getTenant();
      const tenant = me.tenants.find((t) => String(t.id) === stored) ?? me.tenants[0] ?? null;
      if (tenant) setTenant(String(tenant.id));
      setSession({ user: me.user, tenants: me.tenants, tenant });
    } catch {
      setToken(null);
      setTenant(null);
      setSession({ user: null, tenants: [], tenant: null });
    } finally {
      setLoading(false);
    }
  };

  useEffect(() => {
    const storedLang = (typeof window !== 'undefined' && window.localStorage.getItem('eduverse_lang')) as Lang | null;
    if (storedLang) setLangState(storedLang);
    void refresh();
  }, []);

  useEffect(() => {
    document.documentElement.lang = lang;
    document.documentElement.dir = lang === 'ar' ? 'rtl' : 'ltr';
    if (typeof window !== 'undefined') window.localStorage.setItem('eduverse_lang', lang);
  }, [lang]);

  const value = useMemo<AuthContextValue>(
    () => ({
      session,
      loading,
      lang,
      t: dict[lang],
      setLang: setLangState,
      login: async (email, password) => {
        const response = await api<LoginResponse | TwoFactorChallenge>('/auth/login', { method: 'POST', body: { email, password } });

        if ('two_factor_required' in response) {
          return response;
        }

        setToken(response.token);
        const tenant = response.tenants[0] ?? null;
        if (tenant) setTenant(String(tenant.id));
        setSession({ user: response.user, tenants: response.tenants, tenant });
        return response;
      },
      completeTwoFactor: async (challengeToken, code) => {
        const response = await api<LoginResponse>('/auth/2fa/verify', {
          method: 'POST',
          body: { challenge_token: challengeToken, code },
        });
        setToken(response.token);
        const tenant = response.tenants[0] ?? null;
        if (tenant) setTenant(String(tenant.id));
        setSession({ user: response.user, tenants: response.tenants, tenant });
        return response;
      },
      logout: () => {
        void api('/auth/logout', { method: 'POST' }).catch(() => undefined);
        setToken(null);
        setTenant(null);
        setSession({ user: null, tenants: [], tenant: null });
      },
      switchTenant: (tenant) => {
        setTenant(String(tenant.id));
        setSession((s) => ({ ...s, tenant }));
      },
      refresh,
    }),
    [session, loading, lang],
  );

  return <AuthContext.Provider value={value}>{children}</AuthContext.Provider>;
}

export function useAuth(): AuthContextValue {
  const context = useContext(AuthContext);
  if (!context) throw new Error('useAuth must be used inside AuthProvider');
  return context;
}
