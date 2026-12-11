FROM php:8.2-apache

# Install MySQL PDO driver and enable Apache mod_rewrite for MVC routing
RUN docker-php-ext-install pdo_mysql \
    && a2enmod rewrite

# Allow .htaccess overrides inside /var/www/html
RUN sed -ri -e 's!/var/www/html!/var/www/html!g' /etc/apache2/sites-available/*.conf \
    && sed -ri -e 's/AllowOverride None/AllowOverride All/g' /etc/apache2/apache2.conf

WORKDIR /var/www/html

COPY . /var/www/html

RUN mkdir -p uploads/avatars uploads/spaces uploads/routines \
    && chown -R www-data:www-data uploads \
    && chmod +x docker-entrypoint.sh

EXPOSE 80

ENTRYPOINT ["./docker-entrypoint.sh"]
