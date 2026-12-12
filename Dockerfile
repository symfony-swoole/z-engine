# The image the test suite runs in: the official PHP CLI image with FFI, which z-engine is built on, and
# Composer. compose.yaml builds it for the PHP version this branch supports.
ARG PHP_VERSION
FROM php:${PHP_VERSION}-cli

RUN apt-get update \
    && apt-get install -y --no-install-recommends libffi-dev git unzip \
    && docker-php-ext-install ffi \
    && rm -rf /var/lib/apt/lists/*

# Xdebug is for step debugging locally and is left out by default: it hooks into the engine z-engine
# changes, so the suite runs without it.
ARG INSTALL_XDEBUG=0
RUN if [ "$INSTALL_XDEBUG" = 1 ]; then pecl install xdebug && docker-php-ext-enable xdebug; fi

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /usr/src/z-engine
