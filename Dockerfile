FROM php:8.4-apache-bookworm AS base
RUN apt-get update && apt-get install -y --no-install-recommends libpq-dev libzip-dev libicu-dev \
    && docker-php-ext-install -j2 pdo_pgsql zip intl bcmath \
    && a2enmod rewrite headers \
    && sed -i 's!/var/www/html!/var/www/html/public!g' /etc/apache2/sites-available/000-default.conf \
    && sed -i 's/Listen 80$/Listen 8080/' /etc/apache2/ports.conf \
    && sed -i 's/:80>/:8080>/' /etc/apache2/sites-available/000-default.conf \
    && printf 'upload_max_filesize=5M\npost_max_size=7M\nexpose_php=Off\n' > "$PHP_INI_DIR/conf.d/app.ini" \
    && printf 'ServerTokens Prod\nHeader always set X-Content-Type-Options "nosniff"\nHeader always set Referrer-Policy "same-origin"\nHeader always set X-Frame-Options "SAMEORIGIN"\n' > /etc/apache2/conf-enabled/privacy.conf
WORKDIR /var/www/html

FROM base AS build
COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer
COPY --from=node:22-bookworm-slim /usr/local/ /usr/local/
ENV COMPOSER_ALLOW_SUPERUSER=1 APP_ENV=production LOG_CHANNEL=stderr DB_CONNECTION=sqlite CACHE_STORE=array SESSION_DRIVER=array
COPY composer.json composer.lock package.json package-lock.json .npmrc ./
RUN composer install --no-dev --prefer-dist --no-interaction --no-scripts --no-autoloader && npm ci --no-audit --no-fund
COPY . .
RUN mkdir -p storage/logs bootstrap/cache storage/framework/cache/data storage/framework/sessions storage/framework/views \
    && composer dump-autoload --no-dev --optimize && npm run build \
    && node deploy/check-routes.mjs

FROM base
COPY . .
COPY --from=build /var/www/html/vendor ./vendor
COPY --from=build /var/www/html/public/build ./public/build
COPY --from=build /var/www/html/storage ./storage
COPY --from=build /var/www/html/bootstrap/cache ./bootstrap/cache
RUN sed -i 's/CustomLog .*/CustomLog \/dev\/null combined/' /etc/apache2/sites-available/000-default.conf
RUN chown -R www-data:www-data storage bootstrap/cache && chmod +x deploy/start.sh
USER www-data
EXPOSE 8080
CMD ["sh", "deploy/start.sh"]
