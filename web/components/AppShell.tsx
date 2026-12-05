'use client';

import Link from 'next/link';
import { usePathname, useRouter } from 'next/navigation';
import { useEffect } from 'react';
import { BookOpen, CalendarDays, ClipboardList, GraduationCap, LayoutDashboard, LogOut, Receipt, Users, Globe, FolderOpen, Award, TicketPercent, LifeBuoy, Settings, Megaphone, Route } from 'lucide-react';
import { useAuth } from '@/lib/auth';
import clsx from 'clsx';

type NavItem = { href: string; label: string; icon: React.ComponentType<{ className?: string }> };

export function AppShell({ children, nav, area }: { children: React.ReactNode; nav: NavItem[]; area: string }) {
  const { session, loading, logout, lang, setLang, t, switchTenant } = useAuth();
  const router = useRouter();
  const pathname = usePathname();

  useEffect(() => {
    if (!loading && !session.user) router.replace('/login');
  }, [loading, session.user, router]);

  if (loading) return <div className="p-10 text-sm text-slate-500">{t.loading}</div>;
  if (!session.user) return null;

  return (
    <div className="min-h-screen bg-slate-50">
      <aside className="fixed inset-y-0 start-0 hidden w-64 flex-col border-e border-slate-200 bg-white p-4 lg:flex">
        <Link href="/" className="mb-6 flex items-center gap-2 px-2">
          <GraduationCap className="h-6 w-6 text-brand-600" />
          <span className="text-lg font-bold">{t.appName}</span>
        </Link>

        <p className="mb-2 px-2 text-xs font-medium uppercase tracking-wide text-slate-400">{area}</p>

        <nav className="flex-1 space-y-1">
          {nav.map((item) => {
            const active = pathname === item.href;
            return (
              <Link
                key={item.href}
                href={item.href}
                className={clsx(
                  'flex items-center gap-3 rounded-xl px-3 py-2 text-sm font-medium',
                  active ? 'bg-brand-50 text-brand-700' : 'text-slate-600 hover:bg-slate-50',
                )}
              >
                <item.icon className="h-4 w-4" />
                {item.label}
              </Link>
            );
          })}
        </nav>

        <div className="mt-4 space-y-2 border-t border-slate-100 pt-4">
          {session.tenants.length > 1 ? (
            <select
              className="input"
              value={session.tenant?.id ?? ''}
              onChange={(event) => {
                const tenant = session.tenants.find((item) => String(item.id) === event.target.value);
                if (tenant) switchTenant(tenant);
              }}
            >
              {session.tenants.map((tenant) => (
                <option key={tenant.id} value={tenant.id}>
                  {tenant.name}
                </option>
              ))}
            </select>
          ) : session.tenant ? (
            <p className="px-2 text-xs text-slate-400">{session.tenant.name}</p>
          ) : null}

          <button className="btn-ghost w-full" onClick={() => setLang(lang === 'ar' ? 'en' : 'ar')}>
            <Globe className="h-4 w-4" /> {lang === 'ar' ? 'English' : 'العربية'}
          </button>
          <button className="btn-ghost w-full" onClick={() => { logout(); router.replace('/login'); }}>
            <LogOut className="h-4 w-4" /> {t.logout}
          </button>
        </div>
      </aside>

      <main className="lg:ps-64">
        <header className="sticky top-0 z-10 flex items-center justify-between border-b border-slate-200 bg-white/80 px-6 py-4 backdrop-blur">
          <div>
            <p className="text-xs uppercase tracking-wide text-slate-400">{area}</p>
            <h1 className="text-lg font-semibold text-slate-900">{session.user.name}</h1>
          </div>
          <div className="flex items-center gap-2 text-sm text-slate-500">
            <span className="hidden sm:inline">{session.user.email}</span>
          </div>
        </header>
        <div className="p-4 sm:p-6">{children}</div>
      </main>
    </div>
  );
}

export const teacherNav = (t: { dashboard: string; students: string; courses: string; exams: string; finance: string; schedule: string; media: string; certificates: string; coupons: string; support: string; settings: string; assignments: string; announcements: string }) => [
  { href: '/teacher', label: t.dashboard, icon: LayoutDashboard },
  { href: '/teacher/students', label: t.students, icon: Users },
  { href: '/teacher/courses', label: t.courses, icon: BookOpen },
  { href: '/teacher/exams', label: t.exams, icon: GraduationCap },
  { href: '/teacher/assignments', label: t.assignments, icon: ClipboardList },
  { href: '/teacher/schedule', label: t.schedule, icon: CalendarDays },
  { href: '/teacher/finance', label: t.finance, icon: Receipt },
  { href: '/teacher/coupons', label: t.coupons, icon: TicketPercent },
  { href: '/teacher/certificates', label: t.certificates, icon: Award },
  { href: '/teacher/media', label: t.media, icon: FolderOpen },
  { href: '/teacher/announcements', label: t.announcements, icon: Megaphone },
  { href: '/teacher/support', label: t.support, icon: LifeBuoy },
  { href: '/teacher/settings', label: t.settings, icon: Settings },
];

export const studentNav = (t: { dashboard: string; myCourses: string; exams: string; finance: string; assignments: string; certificates: string; support: string; learningPaths: string }) => [
  { href: '/student', label: t.dashboard, icon: LayoutDashboard },
  { href: '/student/courses', label: t.myCourses, icon: BookOpen },
  { href: '/student/learning-paths', label: t.learningPaths, icon: Route },
  { href: '/student/exams', label: t.exams, icon: GraduationCap },
  { href: '/student/assignments', label: t.assignments, icon: ClipboardList },
  { href: '/student/certificates', label: t.certificates, icon: Award },
  { href: '/student/invoices', label: t.finance, icon: Receipt },
  { href: '/student/support', label: t.support, icon: LifeBuoy },
];

export const adminNav = (t: { overview: string; teachers: string; plans: string; finance: string }) => [
  { href: '/admin', label: t.overview, icon: LayoutDashboard },
  { href: '/admin/teachers', label: t.teachers, icon: Users },
  { href: '/admin/plans', label: t.plans, icon: BookOpen },
  { href: '/admin/finance', label: t.finance, icon: Receipt },
];

export const parentNav = (t: { dashboard: string; children: string }) => [
  { href: '/parent', label: t.dashboard, icon: LayoutDashboard },
  { href: '/parent/children', label: t.children, icon: Users },
];
