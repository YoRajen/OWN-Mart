# OWN Mart - PHP + Apache image
# PHP 8.3 with the extensions the app needs:
#   pdo_mysql  -> DatabaseConnection
#   gd (jpeg, png, webp) -> ProductImage::store() re-encodes uploaded photos
#   fileinfo   -> real MIME type check (built into the official image)
FROM php:8.3-apache

RUN apt-get update \
    && apt-get install -y --no-install-recommends libjpeg62-turbo-dev libpng-dev libwebp-dev libfreetype6-dev \
    && docker-php-ext-configure gd --with-jpeg --with-webp --with-freetype \
    && docker-php-ext-install -j"$(nproc)" gd pdo_mysql \
    && rm -rf /var/lib/apt/lists/*

# PHP settings (upload limits, hide version, timezone)
COPY docker/php.ini /usr/local/etc/php/conf.d/own-mart.ini
# Apache settings (no PATH_INFO, hide version)
COPY docker/apache.conf /etc/apache2/conf-available/own-mart.conf
RUN a2enconf own-mart

WORKDIR /var/www/html
COPY . /var/www/html

# Folders the app writes to: product photos and session files
RUN mkdir -p uploads/products storage/sessions \
    && chown -R www-data:www-data uploads storage

EXPOSE 80


## Run the sql script to create the database and tables
COPY cashier_system.sql /docker-entrypoint-initdb.d/init.sql