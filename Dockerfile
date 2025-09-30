FROM php:8.2-apache

# Install system dependencies
RUN apt-get update && apt-get install -y \
    git \
    unzip \
    curl \
    libzip-dev \
    && docker-php-ext-install zip

# Enable Apache mod_rewrite
RUN a2enmod rewrite

# Set working directory
WORKDIR /var/www/html

# Copy composer files first for better caching
COPY composer.json ./

# Install Composer
COPY --from=composer:latest /usr/bin/composer /usr/bin/composer

# Install dependencies (this will work now since we removed the invalid package)
RUN composer install --no-dev --optimize-autoloader

# Copy the rest of the application files
COPY . .

# Set proper permissions
RUN chown -R www-data:www-data /var/www/html \
    && chmod -R 755 /var/www/html

# Create bot_data.json if it doesn't exist and set permissions
RUN touch bot_data.json && chmod 666 bot_data.json

# Configure Apache
COPY .htaccess .htaccess