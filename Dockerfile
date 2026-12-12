FROM dunglas/frankenphp:1.4-php8.4-alpine

# Install system dependencies and PHP headers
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

# Install & configure extensions (including GD for phpspreadsheet)
RUN docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install -j$(nproc) gd pdo_mysql intl zip opcache

# Fetch Composer
COPY --from=composer:latest /usr/bin/composer /usr/bin/composer

WORKDIR /app

# Copy application files
COPY . .

# Set Composer environment & install dependencies ignoring platform checks
ENV COMPOSER_ALLOW_SUPERUSER=1
RUN composer install --no-interaction --optimize-autoloader --no-dev --ignore-platform-req=ext-gd

# Compile Frontend Assets
RUN npm install && npm run build

# Ensure Laravel storage permissions exist
RUN mkdir -p storage/framework/cache storage/framework/sessions storage/framework/views storage/logs bootstrap/cache \
    && chown -R www-data:www-data storage bootstrap/cache \
    && chmod -R 775 storage bootstrap/cache

EXPOSE 80

# Production startup command for FrankenPHP
CMD ["frankenphp", "php-server", "-l", ":80", "-r", "public/"]