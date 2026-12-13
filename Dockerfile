FROM dunglas/frankenphp:1.4-php8.4-alpine

# Install lightweight system dependencies
RUN apk add --no-cache \
    bash \
    git \
    unzip \
    mariadb-client \
    nodejs \
    npm

# Fast pre-compiled PHP extensions
COPY --from=mlocati/php-extension-installer /usr/bin/install-php-extensions /usr/local/bin/
RUN install-php-extensions gd pdo_mysql intl zip opcache

# Fetch latest Composer
COPY --from=composer:latest /usr/bin/composer /usr/bin/composer

WORKDIR /app

# Copy application files
COPY . .

# Install PHP dependencies with security audit bypass and platform override
ENV COMPOSER_ALLOW_SUPERUSER=1
RUN composer install --no-interaction --optimize-autoloader --no-dev --no-audit --ignore-platform-req=ext-gd

# Compile frontend assets
RUN npm install && npm run build

# Set directory permissions
RUN mkdir -p storage/framework/cache storage/framework/sessions storage/framework/views storage/logs bootstrap/cache \
    && chown -R www-data:www-data storage bootstrap/cache \
    && chmod -R 775 storage bootstrap/cache

# Server environment configuration
ENV SERVER_NAME=":80"
ENV FRANKENPHP_CONFIG="server { listen :80; root public/; }"

EXPOSE 80

CMD ["frankenphp", "php-server", "-l", ":80", "-r", "public/"]