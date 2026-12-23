FROM php:8.3-apache
RUN docker-php-ext-install pdo_mysql \
    && sed -i 's/AllowOverride None/AllowOverride All/' /etc/apache2/apache2.conf /etc/apache2/conf-available/docker-php.conf
COPY site/ /var/www/html/
COPY docker/config.php /var/www/html/api/config.php
