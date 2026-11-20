# -------------- STAGE 1: Build Frontend Assets --------------
FROM oven/bun:1 AS frontend-builder
WORKDIR /app

ARG VITE_APP_NAME
ENV VITE_APP_NAME=${VITE_APP_NAME}

# reverb websocket vars baked into the client bundle at build time
ARG VITE_REVERB_APP_KEY
ARG VITE_REVERB_HOST
ARG VITE_REVERB_PORT
ARG VITE_REVERB_SCHEME
ARG VITE_REVERB_PATH
ENV VITE_REVERB_APP_KEY=${VITE_REVERB_APP_KEY}
ENV VITE_REVERB_HOST=${VITE_REVERB_HOST}
ENV VITE_REVERB_PORT=${VITE_REVERB_PORT}
ENV VITE_REVERB_SCHEME=${VITE_REVERB_SCHEME}
ENV VITE_REVERB_PATH=${VITE_REVERB_PATH}

# copy files and install dependencies
COPY package.json tsconfig.json vite.config.ts eslint.config.js ./
RUN bun install
COPY resources ./resources
COPY public ./public
# build assets
RUN bun run build

# -------------- STAGE 2: Setup and Configure Backend --------------
# use FrankenPHP and Octane for high concurrency
# pin to the 1.x line for php8.3 -- the `latest-php8.3` tag is frozen at
# frankenphp 1.1.5, which is below octane's required >=1.5.0 and triggers a
# slow runtime binary re-download + crash loop on every container start
FROM dunglas/frankenphp:1-php8.4
WORKDIR /var/www/html

# force caddy to use port 80
# ENV SERVER_NAME=:80

# install system dependencies
RUN apt-get update && apt-get install -y \
    git \
    curl \
    libpng-dev \
    libonig-dev \
    libxml2-dev \
    libwebp-dev \
    libjpeg62-turbo-dev \
    libfreetype6-dev \
    zip \
    unzip \
    libzip-dev \
    cron \
    supervisor \
    nano \
    && rm -rf /var/lib/apt/lists/*

# install PHP extensions
RUN install-php-extensions \
    pdo_mysql \
    mbstring \
    exif \
    pcntl \
    bcmath \
    gd \
    zip \
    redis \
    opcache \
    pdo_pgsql \
    pgsql

# install composer
COPY --from=composer:2.7 /usr/bin/composer /usr/bin/composer

# create necessary directories
RUN mkdir -p storage/logs storage/framework/cache storage/framework/sessions storage/framework/views \
    && mkdir -p storage/app/private storage/app/public \
    && mkdir -p bootstrap/cache \
    && chown -R www-data:www-data storage bootstrap/cache \
    && chmod -R 775 storage bootstrap/cache

# copy only composer files to leverage docker cache
COPY --chown=www-data:www-data composer.json composer.lock ./
# install php dependencies without running scripts (needs full app)
RUN composer install --optimize-autoloader --no-dev --no-interaction --prefer-dist --no-scripts

# copy application files
COPY --chown=www-data:www-data . .
# copy built frontend assets
COPY --from=frontend-builder /app/public/build ./public/build

# now run composer scripts (package:discover, etc) with full app present
RUN composer run-script post-autoload-dump

# copy custom configuration files
COPY docker/supervisord.conf /etc/supervisor/conf.d/supervisord.conf
COPY docker/opcache.ini "$PHP_INI_DIR/conf.d/zz-opcache.ini"

# configure cron for Laravel scheduler
RUN echo "* * * * * www-data cd /var/www/html && /usr/local/bin/php artisan schedule:run >> /var/www/html/storage/logs/scheduler.log 2>&1" > /etc/cron.d/laravel-scheduler && \
    chmod 0644 /etc/cron.d/laravel-scheduler && \
    crontab /etc/cron.d/laravel-scheduler

EXPOSE 80 443

# cache routes and views at build time - these don't depend on runtime env vars
# config:cache runs at startup instead (reads the real .env from the container)
RUN php artisan route:cache && \
    php artisan view:cache

# startup script
COPY docker/startup.sh /startup.sh
RUN chmod +x /startup.sh
CMD ["/startup.sh"]