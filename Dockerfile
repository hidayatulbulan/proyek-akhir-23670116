FROM php:8.2-apache
# pdo_mysql untuk database; mbstring & curl sudah termasuk di image resmi PHP
RUN docker-php-ext-install pdo_mysql \
 && a2enmod rewrite \
 && sed -i 's/AllowOverride None/AllowOverride All/g' /etc/apache2/apache2.conf
COPY . /var/www/html/
RUN mkdir -p /var/www/html/server/cache && chown -R www-data:www-data /var/www/html/server/cache
