#!/bin/bash

set -e # exit on error

PREFIX='[startup] '

echo "${PREFIX}Starting services..."
service cron start

echo "${PREFIX}Running artisan commands..."
echo "${PREFIX}Running config:cache..."
php artisan config:cache
echo "${PREFIX}Running storage:link..."
php artisan storage:link || true
echo "${PREFIX}Running migrations..."
php artisan migrate --force

# artisan ran as root above; queue workers run as www-data and need to write logs
chown -R www-data:www-data storage/logs
# echo "${PREFIX}Running optimize..."
# php artisan optimize
# echo "${PREFIX}Queuing sitemap generation..."
# php artisan sitemap:generate --queue

supervisord -n -c /etc/supervisor/supervisord.conf