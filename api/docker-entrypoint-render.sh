#!/bin/sh
set -e
mkdir -p storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs bootstrap/cache
php artisan migrate --force
php artisan db:seed --force          # roles + plans (idempotent); demo data only if EDUVERSE_SEED_DEMO=true
php artisan eduverse:create-admin    # only when ADMIN_EMAIL + ADMIN_PASSWORD are set
php artisan storage:link 2>/dev/null || true
php artisan config:cache
php artisan route:cache
echo "EDUVERSE API ready on port ${PORT:-10000}"
exec php artisan serve --host=0.0.0.0 --port="${PORT:-10000}" --no-reload
