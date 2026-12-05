# النشر

> **ملاحظة مهمة:** المشروع **لم يُنشر** على أي استضافة. كل ما هنا خطة جاهزة للتنفيذ،
> والملفات (`Dockerfile`, `docker-compose.yml`, nginx) موجودة في الريبو لتشغيلها وقت ما تقرر.

## الخيار أ: Docker Compose (الأسهل)

```bash
cp .env.example .env          # اضبط APP_KEY وDB_PASSWORD ومفاتيح البوابات
docker compose build
docker compose up -d
docker compose exec api php artisan migrate --seed --force
```

الخدمات: `api` (php-fpm + nginx)، `web` (Next.js standalone)، `postgres:16`، `redis:7`،
`worker` (queue)، `scheduler` (cron).

الواجهة على `http://localhost:3000`، الـ API على `http://localhost:8000`.

## الخيار ب: VPS عادي (Ubuntu 24.04)

```bash
# 1) المتطلبات
apt install -y nginx postgresql redis-server php8.3-fpm php8.3-pgsql php8.3-mbstring \
               php8.3-xml php8.3-curl php8.3-zip php8.3-intl php8.3-bcmath unzip

# 2) الكود
git clone <repo> /var/www/eduverse && cd /var/www/eduverse/api
composer install --no-dev --optimize-autoloader
php artisan key:generate && php artisan migrate --force
php artisan config:cache && php artisan route:cache && php artisan view:cache

# 3) الواجهة
cd ../web && npm ci && npm run build && npm run start   # أو systemd

# 4) nginx + TLS
cp docker/nginx.conf /etc/nginx/sites-available/eduverse
certbot --nginx -d api.example.com -d app.example.com
```

## متغيرات البيئة الحرجة

| المتغير | الوصف |
| --- | --- |
| `APP_ENV=production`, `APP_DEBUG=false` | إلزامي |
| `APP_KEY` | `php artisan key:generate` |
| `APP_URL`, `FRONTEND_URL` | روابط صحيحة للـ CORS وروابط الدفع |
| `DB_*` | PostgreSQL (UTF8) |
| `QUEUE_CONNECTION=redis`, `CACHE_STORE=redis` | للإنتاج |
| `PAYMOB_*` / `FAWRY_*` | بوابات الدفع الحقيقية |
| `BUNNY_*` أو `MUX_*` | الفيديو |
| `OPENAI_API_KEY` | المساعد الذكي (بدونه يعمل الاستخراجي) |
| `LIVEKIT_*` | الحصص المباشرة |
| `MAIL_*` | البريد (بدونه mailer=log) |

## قائمة تحقق قبل الإطلاق

- [ ] نسخ احتياطي يومي مُختبَر للقاعدة
- [ ] HTTPS إجباري + HSTS
- [ ] `php artisan queue:work` تحت supervisor/systemd مع restart
- [ ] `schedule:run` كل دقيقة في cron
- [ ] مفاتيح الإنتاج في مدير أسرار لا في git
- [ ] مراقبة أخطاء + تنبيهات
- [ ] اختبار webhook حقيقي من البوابة على بيئة staging
- [ ] سياسة خصوصية وشروط استخدام لبيانات الطلاب القُصّر

## التوسّع لاحقًا

- Postgres مُدار (RDS/Neon)، Redis مُدار، وتخزين ملفات على S3/R2.
- نسخ أفقية للـ API خلف موازن، الـ session/token في القاعدة فالتوسّع سهل.
- CDN للأصول الثابتة ولواجهة Next.js.
