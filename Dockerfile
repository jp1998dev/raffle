FROM dunglas/frankenphp:1.4-php8.4-alpine

# Install build dependencies & system headers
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

# Install & configure extensions (including gd, pdo_mysql, zip, intl, opcache)
RUN docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install -j$(nproc) gd pdo_mysql intl zip opcache

# Fetch latest composer
COPY --from=composer:latest /usr/bin/composer /usr/bin/composer

WORKDIR /app

# Copy application files
COPY . .

# Install PHP dependencies ignoring platform check
ENV COMPOSER_ALLOW_SUPERUSER=1
RUN composer install --no-interaction --optimize-autoloader --no-dev --ignore-platform-req=ext-gd

# Compile frontend assets
RUN npm install && npm run build

# Ensure storage and bootstrap permissions are set
RUN mkdir -p storage/framework/cache storage/framework/sessions storage/framework/views storage/logs bootstrap/cache \
    && chown -R www-data:www-data storage bootstrap/cache \
    && chmod -R 775 storage bootstrap/cache

# Tell FrankenPHP to serve ONLY plain HTTP on port 80 behind the Coolify reverse proxy
ENV SERVER_NAME=":80"
ENV FRANKENPHP_CONFIG="server { listen :80; root public/; }"

EXPOSE 80

# Start FrankenPHP with public/ as web root
CMD ["frankenphp", "php-server", "-l", ":80", "-r", "public/"]