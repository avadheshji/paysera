# =====================================
# PHP 8.4 FPM Alpine Image for Symfony 8 (API-only)
# =====================================
FROM php:8.4-fpm-alpine

# --------------------------------------------------
# System dependencies (runtime)
# --------------------------------------------------
RUN apk add --no-cache \
    bash \
    git \
    curl \
    icu-dev \
    zip \
    unzip \
    libzip-dev \
    oniguruma-dev \
    mysql-client

# --------------------------------------------------
# Build dependencies (temporary)
# --------------------------------------------------
RUN apk add --no-cache --virtual .build-deps \
    $PHPIZE_DEPS \
    autoconf \
    gcc \
    g++ \
    make

# --------------------------------------------------
# PHP extensions required by Symfony
# --------------------------------------------------
RUN docker-php-ext-install \
    pdo_mysql \
    intl \
    opcache \
    zip

# --------------------------------------------------
# Redis extension (PECL)
# --------------------------------------------------
RUN pecl install redis \
    && docker-php-ext-enable redis

# --------------------------------------------------
# Remove build dependencies
# --------------------------------------------------
RUN apk del .build-deps

# --------------------------------------------------
# Composer
# --------------------------------------------------
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

# --------------------------------------------------
# Symfony CLI
# --------------------------------------------------
RUN curl -sS https://get.symfony.com/cli/installer | bash \
    && mv /root/.symfony*/bin/symfony /usr/local/bin/symfony

# --------------------------------------------------
# PHP configuration
# --------------------------------------------------
COPY php.ini /usr/local/etc/php/php.ini

# --------------------------------------------------
# Workdir
# --------------------------------------------------
WORKDIR /var/www/symfony

# --------------------------------------------------
# Expose port for PHP-FPM
# --------------------------------------------------
EXPOSE 9000

# --------------------------------------------------
# Default command
# --------------------------------------------------
CMD ["php-fpm"]
