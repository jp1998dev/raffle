FROM dunglas/frankenphp:1.4-php8.4-alpine

# Install lightweight runtime dependencies
RUN apk add --no-cache \
    bash \
    git \
    unzip \
    mariadb-client \
    nodejs \
    npm

# Use the official PHP Extension Installer for instant, pre-compiled extensions
COPY --from=mlocati/php-extension-installer /usr/bin/install-php-extensions /usr/local/bin/

# Installs gd (with JPEG/FreeType), pdo_mysql, intl, zip, opcache instantly
RUN install-php-extensions gd pdo_mysql intl zip opcache

# Fetch latest Composer
COPY --from=composer:latest /usr/bin/composer /usr/bin/composer

WORKDIR /app

# Copy application files
COPY . .

# Install PHP dependencies without dev dependencies
ENV COMPOSER_ALLOW_SUPERUSER=1
RUN composer install --no-interaction --optimize-autoloader --no-dev --ignore-platform-req=ext-gd

# Install frontend dependencies and build Vite assets
RUN npm ci || npm install
RUN npm run build

# Ensure Laravel storage permissions exist
RUN mkdir -p storage/framework/cache storage/framework/sessions storage/framework/views storage/logs bootstrap/cache \
    && chown -R www-data:www-data storage bootstrap/cache \
    && chmod -R 775 storage bootstrap/cache

# Serve plain HTTP on port 80 behind Coolify's reverse proxy
ENV SERVER_NAME=":80"
ENV FRANKENPHP_CONFIG="server { listen :80; root public/; }"

EXPOSE 80

CMD ["frankenphp", "php-server", "-l", ":80", "-r", "public/"]