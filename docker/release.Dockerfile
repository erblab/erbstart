# What gets released: the image (target "image") and the ZIP for an own web server (target "zip"), both from the same
# folder "program". Built by bin/build-release from what is committed, so nothing else can get into them.
# Before a release look for a newer version of the two images below; "docker buildx imagetools inspect" tells the mark.
FROM composer:2.11.4@sha256:e9b7acaf51666397cca0df2e570b7e1bf01a3bb8154737244025b6e215baaa0e AS composer

FROM php:8.5.14-apache-trixie@sha256:482f5e761acf3dae9115046094165205ec33f6492de9d0f1fc714a634f2b2d5e AS php
RUN apt-get update \
    && apt-get upgrade -y \
    && apt-get install -y --no-install-recommends libicu-dev \
    && docker-php-ext-install -j"$(nproc)" intl \
    && a2enmod rewrite \
    && rm -rf /var/lib/apt/lists/* \
    && cp "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini"


FROM php AS program
RUN apt-get update && apt-get install -y --no-install-recommends unzip zip
COPY --from=composer /usr/bin/composer /usr/local/bin/composer
WORKDIR /build/erbstart
# One by one on purpose: whatever is not listed here is not in the packages.
COPY artisan composer.json composer.lock settings.example.env VERSION CHANGELOG.md LICENSE README.md ./
COPY app app
COPY bootstrap bootstrap
COPY config config
COPY database/migrations database/migrations
COPY database/samples database/samples
COPY docs docs
COPY lang lang
COPY public public
COPY resources resources
COPY routes routes
COPY storage storage
COPY install install
RUN COMPOSER_ALLOW_SUPERUSER=1 composer install --no-dev --no-interaction --no-progress --no-cache \
    && rm -f storage/logs/*.log \
    && find storage bootstrap/cache -name .gitignore -delete \
    && chmod -R u=rwX,go=rX .


FROM program AS zipped
RUN cd .. && zip -qrX9 "/erbstart-$(cat erbstart/VERSION).zip" erbstart

FROM scratch AS zip
COPY --from=zipped /erbstart-*.zip /


FROM php AS image
COPY docker/php.ini "$PHP_INI_DIR/conf.d/zz-erbstart.ini"
COPY docker/apache.conf /etc/apache2/sites-available/000-default.conf
COPY --chmod=755 docker/start.sh /usr/local/bin/erbstart-start
# The program belongs to root, so the web server cannot change it. It only writes the two folders below.
COPY --from=program /build/erbstart /var/www/html
RUN chown -R www-data:www-data storage && install -d -o www-data -g www-data -m 750 /var/lib/erbstart

# What goes wrong is told by "docker compose logs".
ENV LOG_CHANNEL=stderr
VOLUME /var/lib/erbstart
USER www-data
HEALTHCHECK --start-period=30s --interval=60s --timeout=5s CMD curl -fsS -o /dev/null http://localhost/
CMD ["erbstart-start"]
