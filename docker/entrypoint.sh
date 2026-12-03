#!/bin/sh
set -e

PORT="${PORT:-80}"
sed -i "s/Listen 80/Listen ${PORT}/g" /etc/apache2/ports.conf
sed -i "s/<VirtualHost \*:80>/<VirtualHost *:${PORT}>/g" /etc/apache2/sites-available/000-default.conf

mkdir -p storage/app/backups storage/framework/cache storage/framework/sessions storage/framework/views storage/logs bootstrap/cache database
touch /var/www/html/database/database.sqlite

php artisan config:clear
php artisan migrate --force
php artisan db:seed --class=TravelReferenceSeeder --force
php artisan view:cache

chown -R www-data:www-data storage bootstrap/cache database

exec apache2-foreground

