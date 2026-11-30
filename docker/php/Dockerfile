# syntax=docker/dockerfile:1
FROM php:8.5-fpm

ARG UID=1000
ARG GID=1000

# Extensions PHP (script officiel de mlocati, gère les dépendances système)
COPY --from=ghcr.io/mlocati/php-extension-installer:latest /usr/bin/install-php-extensions /usr/local/bin/
RUN install-php-extensions intl pdo_mysql gd imagick opcache zip \
    && apt-get update \
    && apt-get install -y --no-install-recommends git unzip \
    && rm -rf /var/lib/apt/lists/*

# Composer (copié depuis l'image officielle)
COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer

COPY php.ini /usr/local/etc/php/conf.d/zz-app.ini

# Utilisateur non-root aligné sur l'UID/GID de l'hôte (fichiers créés par Composer = propriétaire WSL)
RUN groupadd --gid ${GID} app \
    && useradd --uid ${UID} --gid ${GID} --create-home --shell /bin/bash app \
    && mkdir -p /var/www/html \
    && chown app:app /var/www/html

WORKDIR /var/www/html
USER app
