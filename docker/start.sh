#!/bin/sh
# تشغيل الخادم: اكتشاف عنوان قاعدة البيانات، تحديثها، ثم بدء الخدمة على المنفذ الذي تحدده المنصة
set -e

# إذا لم يُحدَّد DB_HOST نجرّب عناوين Supabase pooler المعروفة ونختار الذي يتصل فعلاً
if [ -z "$DB_HOST" ] && [ -n "$DB_HOST_CANDIDATES" ]; then
  DB_HOST=$(php -r '
    foreach (preg_split("/\s+/", trim(getenv("DB_HOST_CANDIDATES"))) as $h) {
      try {
        new PDO("pgsql:host=$h;port=".(getenv("DB_PORT") ?: 5432).";dbname=".getenv("DB_DATABASE").";sslmode=".(getenv("DB_SSLMODE") ?: "prefer"),
          getenv("DB_USERNAME"), getenv("DB_PASSWORD"), [PDO::ATTR_TIMEOUT => 8]);
        echo $h; exit(0);
      } catch (Throwable $e) { fwrite(STDERR, "DB host $h: ".$e->getMessage()."\n"); }
    }
    exit(1);
  ') || { echo "لم يتم الاتصال بقاعدة البيانات بأي عنوان. راجع DB_PASSWORD."; exit 1; }
  export DB_HOST
  echo "قاعدة البيانات: $DB_HOST"
fi

# Render يولّد APP_KEY نصاً عشوائياً؛ Laravel يحتاج مفتاحاً بصيغة base64:32 بايت
case "$APP_KEY" in
  base64:*) ;;
  *) APP_KEY=$(php -r 'echo "base64:".base64_encode(hash("sha256", getenv("APP_KEY"), true));'); export APP_KEY ;;
esac

php artisan config:cache
php artisan route:cache
php artisan view:cache
php artisan migrate --force
php artisan db:seed --force          # الباقات وحساب مدير المنصة (آمن للتكرار)
php artisan storage:link || true

exec php artisan serve --host=0.0.0.0 --port="${PORT:-10000}" --no-reload
