export type ApiError = { status: number; message: string; code?: string; body?: unknown };

const BASE = '/api/proxy';

export function getToken(): string | null {
  if (typeof window === 'undefined') return null;
  return window.localStorage.getItem('eduverse_token');
}

export function setToken(token: string | null) {
  if (typeof window === 'undefined') return;
  if (token) window.localStorage.setItem('eduverse_token', token);
  else window.localStorage.removeItem('eduverse_token');
}

export function getTenant(): string | null {
  if (typeof window === 'undefined') return null;
  return window.localStorage.getItem('eduverse_tenant');
}

export function setTenant(tenant: string | null) {
  if (typeof window === 'undefined') return;
  if (tenant) window.localStorage.setItem('eduverse_tenant', tenant);
  else window.localStorage.removeItem('eduverse_tenant');
}

export async function api<T = unknown>(
  path: string,
  options: { method?: string; body?: unknown; tenant?: string | null } = {},
): Promise<T> {
  const headers: Record<string, string> = {
    Accept: 'application/json',
    'Content-Type': 'application/json',
  };

  const token = getToken();
  if (token) headers.Authorization = `Bearer ${token}`;

  const tenant = options.tenant ?? getTenant();
  if (tenant) headers['X-Tenant'] = tenant;

  const response = await fetch(`${BASE}${path}`, {
    method: options.method ?? 'GET',
    headers,
    body: options.body ? JSON.stringify(options.body) : undefined,
    cache: 'no-store',
  });

  const text = await response.text();
  const payload = text ? JSON.parse(text) : null;

  if (!response.ok) {
    const error: ApiError = {
      status: response.status,
      message: payload?.message ?? 'Request failed',
      code: payload?.code,
      body: payload,
    };
    throw error;
  }

  return payload as T;
}

export type LoginResponse = {
  user: { id: number; name: string; email: string; locale: string; is_platform_staff: boolean };
  token: string;
  tenants: { id: number; slug: string; name: string; role: string; status: string }[];
};

export type TwoFactorChallenge = {
  two_factor_required: true;
  challenge_token: string;
  message?: string;
};

function authHeaders(): Record<string, string> {
  const headers: Record<string, string> = { Accept: 'application/json' };
  const token = getToken();
  if (token) headers.Authorization = `Bearer ${token}`;
  const tenant = getTenant();
  if (tenant) headers['X-Tenant'] = tenant;
  return headers;
}

/** Multipart upload; the browser sets the multipart boundary itself. */
export async function upload<T = unknown>(path: string, form: FormData): Promise<T> {
  const response = await fetch(`${BASE}${path}`, { method: 'POST', headers: authHeaders(), body: form });
  const text = await response.text();
  const payload = text ? JSON.parse(text) : null;

  if (!response.ok) {
    const error: ApiError = { status: response.status, message: payload?.message ?? 'Upload failed', code: payload?.code, body: payload };
    throw error;
  }

  return payload as T;
}

/** Authenticated binary download (PDF invoices, certificates, reports). */
export async function download(path: string, filename: string): Promise<void> {
  const response = await fetch(`${BASE}${path}`, { headers: authHeaders() });

  if (!response.ok) {
    throw { status: response.status, message: 'Download failed' } as ApiError;
  }

  const blob = await response.blob();
  const url = window.URL.createObjectURL(blob);
  const link = document.createElement('a');
  link.href = url;
  link.download = filename;
  document.body.appendChild(link);
  link.click();
  link.remove();
  window.URL.revokeObjectURL(url);
}
