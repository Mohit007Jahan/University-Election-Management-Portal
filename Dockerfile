FROM php:8.2-apache

RUN apt-get update && apt-get install -y --no-install-recommends \
        libpq-dev libpng-dev libjpeg62-turbo-dev libwebp-dev libzip-dev libicu-dev \
    && docker-php-ext-configure gd --with-jpeg --with-webp \
    && docker-php-ext-install -j$(nproc) pdo_pgsql pgsql gd zip intl mbstring opcache \
    && a2enmod rewrite headers \
    && rm -rf /var/lib/apt/lists/*

# Harden PHP runtime for production
RUN { \
        echo 'display_errors=Off'; \
        echo 'log_errors=On'; \
        echo 'expose_php=Off'; \
        echo 'session.cookie_httponly=1'; \
        echo 'session.use_only_cookies=1'; \
        echo 'session.cookie_samesite=Lax'; \
        echo 'upload_max_filesize=5M'; \
        echo 'post_max_size=8M'; \
    } > /usr/local/etc/php/conf.d/uemp-security.ini

WORKDIR /var/www/html
COPY . /var/www/html

RUN chown -R www-data:www-data /var/www/html/Public/uploads /var/www/html/storage \
    && chmod -R 755 /var/www/html/Public/uploads /var/www/html/storage

EXPOSE 80
