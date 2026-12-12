FROM dunglas/frankenphp:1.4-php8.4-alpine

# Install build dependencies, runtime libraries, and development headers for GD, Zip, and Intl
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

# Install PHP extensions using docker-php-ext-install with GD configuration
RUN docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install -j$(nproc) gd pdo_mysql intl zip opcache

# Copy latest composer binary
COPY --from=composer:latest /usr/bin/composer /usr/bin/composer

WORKDIR /app

# Copy application code
COPY . .

# Install PHP dependencies
ENV COMPOSER_ALLOW_SUPERUSER=1
RUN composer install --no-interaction --optimize-autoloader --no-dev

# Install Node dependencies and compile Vite assets
RUN npm ci || npm install
RUN npm run build

# Set permissions for Laravel
RUN chown -R www-data:www-data storage bootstrap/cache \
    && chmod -R 775 storage bootstrap/cache

EXPOSE 80

# Run FrankenPHP server
CMD ["frankenphp", "php-server", "-r", "public/"]