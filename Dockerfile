FROM dunglas/frankenphp:php8.2-alpine

# Install PHP zip extension and other required system libraries
RUN install-php-extensions zip pdo_mysql bcmath gd opcache intl

# Set working directory
WORKDIR /app

# Copy application files
COPY . /app

# Install Composer
COPY --from=composer:latest /usr/bin/composer /usr/bin/composer

# Install dependencies ignoring platform requirements for ext-zip/PHP
RUN composer install --no-interaction --optimize-autoloader --no-dev --ignore-platform-reqs

# Build frontend assets
RUN apk add --no-cache nodejs npm && \
    npm install && \
    npm run build

# Set permissions for Laravel
RUN chown -R www-data:www-data /app/storage /app/bootstrap/cache

# Expose FrankenPHP port 80
EXPOSE 80

# Environment variables
ENV PORT=80

ENTRYPOINT ["php", "artisan", "octane:start", "--server=frankenphp", "--host=0.0.0.0", "--port=80"]