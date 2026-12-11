# One image for the API, queue worker and scheduler.
FROM php:8.4-fpm-bookworm AS base
RUN apt-get -o Acquire::Retries=5 update \
 && apt-get -o Acquire::Retries=5 install -y --no-install-recommends \
      tesseract-ocr tesseract-ocr-eng tesseract-ocr-swa imagemagick poppler-utils libpq-dev libzip-dev unzip \
 && docker-php-ext-install -j"$(nproc)" pdo_pgsql pcntl bcmath opcache zip \
 && rm -rf /var/lib/apt/lists/*
COPY docker/php/php.ini /usr/local/etc/php/conf.d/zz-app.ini
COPY docker/php/imagemagick-policy.xml /etc/ImageMagick-6/policy.xml
COPY docker/php/entrypoint.sh /usr/local/bin/entrypoint
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
RUN chmod +x /usr/local/bin/entrypoint
WORKDIR /var/www/html
ENTRYPOINT ["entrypoint"]
CMD ["php-fpm"]

# With test tools; used by scripts/test.sh.
FROM base AS dev
ENV APP_ENV=testing
COPY backend/composer.json backend/composer.lock ./
RUN --mount=type=cache,target=/tmp/composer COMPOSER_CACHE_DIR=/tmp/composer composer install --no-scripts --no-autoloader --no-interaction --prefer-dist
COPY backend/ ./
RUN touch .env && composer dump-autoload --optimize && chown -R www-data:www-data storage bootstrap/cache
USER www-data

FROM base AS production
COPY backend/composer.json backend/composer.lock ./
RUN --mount=type=cache,target=/tmp/composer COMPOSER_CACHE_DIR=/tmp/composer composer install --no-dev --no-scripts --no-autoloader --no-interaction --prefer-dist
COPY backend/ ./
# The "receipts" directory must exist with the right owner so the named volume inherits it.
RUN mkdir -p storage/app/receipts && composer dump-autoload --no-dev --optimize \
 && chown -R www-data:www-data storage bootstrap/cache
USER www-data
