FROM php:8.3-apache

RUN apt-get update \
    && apt-get install -y --no-install-recommends libldap2-dev \
    && docker-php-ext-configure ldap --with-libdir=lib/x86_64-linux-gnu \
    && docker-php-ext-install -j"$(nproc)" pdo_mysql ldap \
    && apt-get clean \
    && rm -rf /var/lib/apt/lists/*

RUN a2enmod headers rewrite

COPY --chown=www-data:www-data . /var/www/html/

RUN chown -R www-data:www-data /var/www/html \
    && chmod -R 0755 /var/www/html

EXPOSE 80
