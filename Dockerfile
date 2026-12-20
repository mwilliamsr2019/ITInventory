FROM php:8.3-apache

COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer

RUN apt-get update \
    && apt-get install -y --no-install-recommends libcurl4-openssl-dev libldap2-dev unzip \
    && docker-php-ext-configure ldap --with-libdir=lib/x86_64-linux-gnu \
    && docker-php-ext-install -j"$(nproc)" curl pdo_mysql ldap \
    && apt-get clean \
    && rm -rf /var/lib/apt/lists/*

RUN a2enmod headers rewrite

COPY composer.json composer.lock /var/www/html/
RUN composer install --working-dir=/var/www/html --no-dev --no-interaction --prefer-dist --optimize-autoloader

COPY --chown=www-data:www-data . /var/www/html/

RUN chown -R www-data:www-data /var/www/html \
    && chmod -R 0755 /var/www/html

EXPOSE 80
