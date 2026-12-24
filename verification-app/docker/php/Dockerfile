# Development image for the verification app: PHP 8.3 (the minimum the host
# must offer) with the extensions the app needs, Composer, and Node.js 22 for
# building the React front end (its Vite plugins call `php artisan`, so both
# must live in the same container).
FROM node:22-bookworm-slim AS node

FROM php:8.3-cli

RUN apt-get update \
 && apt-get install -y --no-install-recommends \
      git unzip libzip-dev libicu-dev libpng-dev libjpeg62-turbo-dev libfreetype6-dev \
      mariadb-client \
 && docker-php-ext-configure gd --with-freetype --with-jpeg \
 && docker-php-ext-install -j"$(nproc)" pdo_mysql intl zip gd bcmath pcntl \
 && rm -rf /var/lib/apt/lists/*

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
COPY --from=node /usr/local/bin/node /usr/local/bin/node
COPY --from=node /usr/local/lib/node_modules /usr/local/lib/node_modules
RUN ln -s /usr/local/lib/node_modules/npm/bin/npm-cli.js /usr/local/bin/npm \
 && ln -s /usr/local/lib/node_modules/npm/bin/npx-cli.js /usr/local/bin/npx

# Run as an unprivileged user so files created in the mounted folder are not owned by root.
RUN useradd --create-home --uid 1000 dev \
 && mkdir -p /app/vendor /app/node_modules \
 && chown -R dev:dev /app
USER dev
WORKDIR /app

ENV COMPOSER_HOME=/home/dev/.composer
