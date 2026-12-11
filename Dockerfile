# خادم "دفتر حسابات" — صورة إنتاج واحدة تعمل على Render أو أي منصة Docker
FROM php:8.4-cli-bookworm

RUN apt-get update \
 && apt-get install -y --no-install-recommends git unzip libpq-dev libzip-dev libicu-dev \
 && docker-php-ext-install pdo_pgsql pgsql zip intl bcmath opcache \
 && rm -rf /var/lib/apt/lists/*

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /app

# الحزم أولاً للاستفادة من التخزين المؤقت للبناء
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist --no-interaction

COPY . .
RUN composer dump-autoload --optimize --no-dev \
 && mkdir -p storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs bootstrap/cache \
 && chmod -R ug+rwX storage bootstrap/cache \
 && printf "opcache.enable_cli=1\nopcache.validate_timestamps=0\nmemory_limit=256M\n" > /usr/local/etc/php/conf.d/app.ini

ENV APP_ENV=production \
    APP_DEBUG=false \
    LOG_CHANNEL=stderr \
    PHP_CLI_SERVER_WORKERS=4 \
    PORT=10000

EXPOSE 10000

CMD ["sh", "docker/start.sh"]
