FROM php:8.5-cli-bookworm
RUN printf 'upload_max_filesize=8M\npost_max_size=12M\n' > /usr/local/etc/php/conf.d/uploads.ini
RUN apt-get update && apt-get install -y --no-install-recommends libpq-dev libzip-dev libpng-dev libjpeg62-turbo-dev libwebp-dev unzip git curl && docker-php-ext-configure gd --with-jpeg --with-webp && docker-php-ext-install pdo_pgsql pcntl bcmath zip gd && pecl install redis-6.3.0 && docker-php-ext-enable redis && rm -rf /var/lib/apt/lists/*
COPY --from=composer:2.9 /usr/bin/composer /usr/local/bin/composer
RUN groupadd -g 1000 app && useradd -u 1000 -g app -m app && mkdir -p /app && chown app:app /app
WORKDIR /app
COPY --chown=app:app apps/api/composer.json apps/api/composer.lock ./
USER app
RUN composer install --no-interaction --prefer-dist --no-progress --no-scripts --no-autoloader
COPY --chown=app:app apps/api/ .
RUN mkdir -p storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs bootstrap/cache && cp .env.example .env && composer dump-autoload --optimize
EXPOSE 8000
CMD ["php", "artisan", "serve", "--host=0.0.0.0", "--port=8000", "--no-reload"]
