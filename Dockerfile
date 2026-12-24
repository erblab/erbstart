# Development image: the code comes from the mounted folder.
FROM php:8.5-apache-trixie

RUN apt-get update \
    && apt-get install -y --no-install-recommends libicu-dev libzip-dev unzip \
    && docker-php-ext-install -j"$(nproc)" intl zip \
    && a2enmod rewrite \
    && rm -rf /var/lib/apt/lists/* \
    && cp "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini" \
    && install -d -o www-data -g www-data /var/lib/erbstart

COPY docker/php.ini "$PHP_INI_DIR/conf.d/zz-erbstart.ini"
COPY docker/apache.conf /etc/apache2/sites-available/000-default.conf
COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer

ENV COMPOSER_HOME=/tmp/composer \
    XDG_CONFIG_HOME=/tmp/.config

# Not root, so that the web server and the command line can write the same files.
USER www-data
