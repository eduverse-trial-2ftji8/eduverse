import Link from 'next/link';

const features = [
  { title: 'مساحات معلمين متعددة', body: 'كل معلم بمساحة مستقلة: طلاب، كورسات، حصص، وامتحانات مع عزل كامل للبيانات.' },
  { title: 'مدفوعات واشتراكات', body: 'تكامل Paymob وFawry مع بوابة تجريبية، تسوية تلقائية للعمولات وفواتير PDF.' },
  { title: 'امتحانات وتصحيح آلي', body: 'بنك أسئلة، امتحانات مؤقتة، تصحيح تلقائي للأسئلة الموضوعية ومراجعة للمقالية.' },
  { title: 'مساعد ذكاء اصطناعي', body: 'إجابات مبنية على محتوى الكورس فقط، مع ذكر المصادر ورفض الإجابة عند غيابها.' },
  { title: 'بوابة ولي الأمر', body: 'متابعة تقدم الأبناء وربط الحساب بموافقة الطالب نفسه.' },
  { title: 'عربي وإنجليزي وPWA', body: 'واجهة ثنائية اللغة مع دعم كامل للاتجاه من اليمين لليسار وتطبيق ويب قابل للتثبيت.' },
];

export default function LandingPage() {
  return (
    <main className="min-h-screen bg-white">
      <header className="mx-auto flex max-w-6xl items-center justify-between px-6 py-6">
        <span className="text-xl font-bold text-brand-600">EDUVERSE</span>
        <nav className="flex items-center gap-3 text-sm">
          <Link href="/login" className="btn-ghost">تسجيل الدخول</Link>
          <Link href="/login" className="btn-primary">ابدأ الآن</Link>
        </nav>
      </header>

      <section className="mx-auto max-w-6xl px-6 pb-16 pt-10 text-center">
        <h1 className="mx-auto max-w-3xl text-4xl font-bold leading-tight text-slate-900 sm:text-5xl">
          منصة تعليمية واحدة تدير مدرستك بالكامل
        </h1>
        <p className="mx-auto mt-5 max-w-2xl text-lg text-slate-600">
          مدرسون، طلاب، أولياء أمور، مدفوعات، امتحانات، ومحتوى ذكي — في نظام واحد متعدد المستأجرين.
        </p>
        <div className="mt-8 flex flex-wrap justify-center gap-3">
          <Link href="/login" className="btn-primary px-6 py-3">جرّب النسخة التجريبية</Link>
          <Link href="/login" className="btn-ghost px-6 py-3">لدي حساب</Link>
        </div>
      </section>

      <section className="mx-auto grid max-w-6xl gap-4 px-6 pb-20 sm:grid-cols-2 lg:grid-cols-3">
        {features.map((feature) => (
          <div key={feature.title} className="card p-6">
            <h2 className="text-base font-semibold text-slate-900">{feature.title}</h2>
            <p className="mt-2 text-sm leading-relaxed text-slate-600">{feature.body}</p>
          </div>
        ))}
      </section>

      <footer className="border-t border-slate-200 py-8 text-center text-sm text-slate-500">
        EDUVERSE · منصة تعليمية متعددة المستأجرين · Laravel + Next.js
      </footer>
    </main>
  );
}
