FROM php:8.3-fpm-bookworm

RUN apt-get update && apt-get install -y --no-install-recommends \
        libpq-dev \
        libcurl4-openssl-dev \
        libzip-dev \
        libgomp1 \
        python3 \
        python3-venv \
        python3-pip \
    && docker-php-ext-install -j"$(nproc)" pdo_pgsql curl zip opcache \
    && rm -rf /var/lib/apt/lists/*

COPY docker/php/php.ini /usr/local/etc/php/conf.d/99-clinical.ini

WORKDIR /var/www/html

COPY requirements.txt ./
RUN python3 -m venv /var/www/html/.venv \
    && /var/www/html/.venv/bin/pip install --no-cache-dir --upgrade pip \
    && /var/www/html/.venv/bin/pip install --no-cache-dir -r requirements.txt

COPY . /var/www/html

RUN mkdir -p /var/www/html/data /var/www/html/storage/logs \
    && chown -R www-data:www-data /var/www/html/data /var/www/html/storage

USER www-data
EXPOSE 9000
CMD ["php-fpm"]