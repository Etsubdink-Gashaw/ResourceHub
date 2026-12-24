# ResourceHub API — PHP 8.2 + Apache
# Serves backend/ at the container's document root on port 80.

FROM php:8.2-apache

# System packages needed for PDO MySQL and the entrypoint wait loop.
RUN apt-get update -qq && \
    apt-get install -y --no-install-recommends \
        default-mysql-client \
    && rm -rf /var/lib/apt/lists/*

# PHP extensions
RUN docker-php-ext-install pdo pdo_mysql

# Apache: enable rewrite module; replace default vhost with our config.
RUN a2enmod rewrite
COPY docker/apache.conf /etc/apache2/sites-available/000-default.conf

# PHP ini overrides
COPY docker/php.ini /usr/local/etc/php/conf.d/resourcehub.ini

# Copy the full project (Bookscollection PDFs and secrets are in .dockerignore).
COPY . /var/www/html/

# Ensure schema and seed scripts are present.
RUN test -f /var/www/html/db/schema.sql && \
    test -f /var/www/html/db/seed.sql   || \
    (echo "ERROR: db/schema.sql or db/seed.sql missing" && exit 1)

# Create Bookscollection directories the scanner expects.
RUN mkdir -p /var/www/html/backend/Bookscollection/bigBooks \
             /var/www/html/backend/Bookscollection/handouts  \
             /var/www/html/backend/Bookscollection/pending   \
    && chown -R www-data:www-data /var/www/html/backend/Bookscollection

# Entrypoint: wait for MySQL, write db_config.php, apply schema, start Apache.
COPY docker/entrypoint.sh /usr/local/bin/entrypoint.sh
RUN chmod +x /usr/local/bin/entrypoint.sh

EXPOSE 80
ENTRYPOINT ["/usr/local/bin/entrypoint.sh"]
