# syntax=docker/dockerfile:1

# ---------------------------------------------------------------------------
# Front-end build
#
# Its own stage so node and the 300MB of node_modules never reach the runtime
# image. Only public/build comes across.
# ---------------------------------------------------------------------------
FROM node:22-alpine AS assets

WORKDIR /app

# Copied first and alone: this layer is only invalidated when the lockfile
# changes, so an ordinary code change reuses the cached install.
COPY package.json package-lock.json ./
RUN npm ci

COPY resources ./resources
COPY public ./public
COPY vite.config.ts tsconfig.json ./

# Wayfinder writes resources/js/routes at build time from the PHP routes, so
# the generated files have to be in the build context already -- they are
# committed for exactly this reason.
RUN npm run build


# ---------------------------------------------------------------------------
# PHP dependencies
# ---------------------------------------------------------------------------
FROM composer:2 AS vendor

WORKDIR /app

COPY composer.json composer.lock ./

# --no-scripts because the artisan scripts need the application code, which is
# not here yet. --no-dev drops Telescope and the test suite from production.
RUN composer install \
        --no-dev \
        --no-scripts \
        --no-interaction \
        --prefer-dist \
        --optimize-autoloader


# ---------------------------------------------------------------------------
# Runtime
#
# FrankenPHP rather than php-fpm + nginx: Octane is configured for it, and it
# is one process to supervise instead of two. This is also why Octane cannot
# run on the Windows development machine -- see the README.
# ---------------------------------------------------------------------------
FROM dunglas/frankenphp:1-php8.4 AS runtime

WORKDIR /app

# pcntl and posix are what Horizon needs and what Windows does not have; see
# the config.platform block in composer.json.
RUN install-php-extensions \
        pcntl \
        posix \
        pdo_mysql \
        bcmath \
        exif \
        gd \
        intl \
        opcache \
        zip

COPY --from=vendor /app/vendor ./vendor
COPY . .
COPY --from=assets /app/public/build ./public/build

# Runs as a non-root user, which means storage and the cache have to be
# writable by it. bootstrap/cache holds the compiled config and routes.
RUN chown -R www-data:www-data storage bootstrap/cache

# Composer's post-install scripts were skipped above because the code was not
# present; the one that matters is the package manifest.
RUN composer dump-autoload --optimize --no-dev --no-interaction \
    && php artisan package:discover --ansi

USER www-data

EXPOSE 8000

# The default command. docker-compose overrides it for the worker and the
# scheduler, which run the same image with a different entrypoint -- one image
# means the three can never drift out of step with each other.
CMD ["php", "artisan", "octane:frankenphp", "--host=0.0.0.0", "--port=8000"]
