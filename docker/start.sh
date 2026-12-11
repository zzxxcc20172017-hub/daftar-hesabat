#!/bin/sh
# تشغيل الخادم: تحديث قاعدة البيانات ثم بدء الخدمة على المنفذ الذي تحدده المنصة
set -e

php artisan config:cache
php artisan route:cache
php artisan view:cache
php artisan migrate --force
php artisan db:seed --force          # الباقات وحساب مدير المنصة (آمن للتكرار)
php artisan storage:link || true

exec php artisan serve --host=0.0.0.0 --port="${PORT:-10000}" --no-reload
