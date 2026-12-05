import type { Metadata, Viewport } from 'next';
import './globals.css';
import { AuthProvider } from '@/lib/auth';
import { ServiceWorkerRegister } from '@/components/ServiceWorkerRegister';

export const metadata: Metadata = {
  title: 'EDUVERSE — منصة تعليمية متكاملة',
  description: 'منصة SaaS متعددة المستأجرين لإدارة التعليم: مدرسون، طلاب، أولياء أمور، مدفوعات، امتحانات، وذكاء اصطناعي.',
  manifest: '/manifest.webmanifest',
  applicationName: 'EDUVERSE',
  appleWebApp: { capable: true, title: 'EDUVERSE', statusBarStyle: 'default' },
  icons: { icon: '/icons/icon-192.png', apple: '/icons/apple-touch-icon.png' },
};

export const viewport: Viewport = {
  themeColor: '#2563eb',
  width: 'device-width',
  initialScale: 1,
};

export default function RootLayout({ children }: { children: React.ReactNode }) {
  return (
    <html lang="ar" dir="rtl">
      <body>
        <AuthProvider>
          {children}
          <ServiceWorkerRegister />
        </AuthProvider>
      </body>
    </html>
  );
}
