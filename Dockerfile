FROM dunglas/frankenphp:1.1-php8.2

# 1. Install system dependencies & PHP extensions
RUN apt-get update && apt-get install -y \
    libzip-dev \
    unzip \
    git \
    libpng-dev \
    libjpeg-dev \
    libfreetype6-dev \
    && docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install zip pdo_mysql bcmath gd opcache intl \
    && apt-get clean && rm -rf /var/lib/apt/lists/*

# 2. Set up working directory
WORKDIR /app
COPY . /app

# 3. Install Composer & dependencies
COPY --from=composer:2.7 /usr/bin/composer /usr/bin/composer
ENV COMPOSER_ALLOW_SUPERUSER=1
RUN composer install --no-interaction --optimize-autoloader --no-dev --ignore-platform-reqs

# 4. Install Node & build frontend assets
RUN curl -fsSL https://deb.nodesource.com/setup_20.x | bash - \
    && apt-get install -y nodejs \
    && npm install && npm run build

# 5. Set correct Laravel permissions
RUN chown -R www-data:www-data /app/storage /app/bootstrap/cache

ENV PORT=80
EXPOSE 80

CMD ["frankenphp", "run", "--config", "/etc/caddy/Caddyfile"]