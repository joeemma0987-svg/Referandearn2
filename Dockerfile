# Use official PHP image with Apache
FROM php:8.2-apache

# Install necessary extensions
RUN apt-get update && apt-get install -y \
    curl \
    libcurl4-openssl-dev \
    && docker-php-ext-install curl

# Enable Apache mod_rewrite
RUN a2enmod rewrite

# Copy application files
COPY . /var/www/html/

# Set proper permissions
RUN chown -R www-data:www-data /var/www/html/ \
    && chmod 644 /var/www/html/users.json \
    && chmod 644 /var/www/html/error.log \
    && touch /var/www/html/users.json \
    && touch /var/www/html/error.log

# Expose port 80
EXPOSE 80

# Start Apache in foreground
CMD ["apache2-foreground"]