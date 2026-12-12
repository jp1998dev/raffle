FROM dunglas/frankenphp:1.4-php8.4-alpine

# Install build tools & libraries
RUN apk add --no-cache \
    bash \
    git \
    unzip \
    libzip-dev \
    libpng-dev \
    libjpeg-turbo-dev \
    freetype-dev \
    icu-dev \
    mariadb-client \
    nodejs \
    npm \
    build-base \
    autoconf \
    linux-headers

# Configure and install php extensions including GD
RUN docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install -j$(nproc) gd pdo_mysql intl zip opcache

# Get Composer
COPY --from=composer:latest /usr/bin/composer /usr/bin/composer

WORKDIR /app

# Copy application files
COPY . .

# Install PHP dependencies ignoring ext-gd platform check
ENV COMPOSER_ALLOW_SUPERUSER=1
RUN composer install --no-interaction --optimize-autoloader --no-dev --ignore-platform-req=ext-gd

# Build frontend assets
RUN npm install && npm run build

# Ensure storage directories exist and have proper permissions
RUN mkdir -p storage/framework/cache storage/framework/sessions storage/framework/views storage/logs bootstrap/cache \
    && chown -R www-data:www-data storage bootstrap/cache \
    && chmod -R 775 storage bootstrap/cache

# Expose HTTP port
EXPOSE 80

# Environment variables for production FrankenPHP
ENV FRANKENPHP_CONFIG="server { listen :80; root public/; }"

CMD ["frankenphp", "run", "--config", "/etc/caddy/Caddyfile"]