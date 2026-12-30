FROM php:8.3-apache

# Enable required Apache modules
RUN a2enmod rewrite headers expires deflate

# Point Apache document root at /public
ENV APACHE_DOCUMENT_ROOT=/var/www/html/public
RUN sed -ri -e 's!/var/www/html!${APACHE_DOCUMENT_ROOT}!g' /etc/apache2/sites-available/*.conf \
 && sed -ri -e 's!/var/www/!${APACHE_DOCUMENT_ROOT}!g' /etc/apache2/apache2.conf /etc/apache2/conf-available/*.conf \
 && printf '<Directory /var/www/html/public>\n    Options -Indexes +FollowSymLinks\n    AllowOverride All\n    Require all granted\n</Directory>\n' > /etc/apache2/conf-available/hh-public.conf \
 && a2enconf hh-public

# Copy application files
WORKDIR /var/www/html
COPY app/ ./app/
COPY public/ ./public/
COPY storage/.gitkeep ./storage/.gitkeep

# Ensure writable storage directory
RUN mkdir -p /var/www/html/storage/ratelimit \
 && chown -R www-data:www-data /var/www/html/storage \
 && chmod -R 775 /var/www/html/storage

# Respect dynamic $PORT provided by Render / Railway / Cloud Run
EXPOSE 8080
CMD ["sh", "-c", "PORT=${PORT:-8080}; sed -i \"s/Listen 80/Listen ${PORT}/\" /etc/apache2/ports.conf; sed -i \"s/<VirtualHost \\*:80>/<VirtualHost *:${PORT}>/\" /etc/apache2/sites-available/000-default.conf; exec apache2-foreground"]
