<?php
/**
 * QUANTUM CUT — Containerfile (Pure PHP Edition)
 */
declare(strict_types=1);
header('Content-Type: text/plain; charset=utf-8');
?>
# ==============================================================================
# Dockerfile: Production PHP Container for Physics Association Platform
# Shahid Beheshti 2 High School (دبیرستان استعدادهای درخشان شهید بهشتی ۲)
# ==============================================================================

FROM php:8.3-apache

# Enable Apache mod_rewrite & mod_headers
RUN a2enmod rewrite headers

# Install system dependencies & SQLite / PDO MySQL
RUN apt-get update && apt-get install -y --no-install-recommends \
    libsqlite3-dev \
    libzip-dev \
    curl \
    && docker-php-ext-install pdo pdo_sqlite pdo_mysql opcache \
    && rm -rf /var/lib/apt/lists/*

# Tune PHP OPcache & remove artificial execution/upload limits for 152+ concurrent users
RUN { \
    echo 'short_open_tag=Off'; \
    echo 'opcache.enable=1'; \
    echo 'opcache.memory_consumption=128'; \
    echo 'opcache.interned_strings_buffer=16'; \
    echo 'opcache.max_accelerated_files=10000'; \
    echo 'opcache.validate_timestamps=1'; \
    echo 'opcache.revalidate_freq=2'; \
    echo 'memory_limit=256M'; \
    echo 'max_execution_time=60'; \
    echo 'upload_max_filesize=64M'; \
    echo 'post_max_size=64M'; \
} > /usr/local/etc/php/conf.d/zz-quantum-perf.ini

# Tune Apache MPM Prefork & KeepAlive for 152+ concurrent users
RUN { \
    echo '<IfModule mpm_prefork_module>'; \
    echo '    StartServers             15'; \
    echo '    MinSpareServers          10'; \
    echo '    MaxSpareServers          30'; \
    echo '    ServerLimit             400'; \
    echo '    MaxRequestWorkers       400'; \
    echo '    MaxConnectionsPerChild 1000'; \
    echo '</IfModule>'; \
    echo 'KeepAlive On'; \
    echo 'KeepAliveTimeout 2'; \
    echo 'MaxKeepAliveRequests 100'; \
} > /etc/apache2/conf-available/zz-quantum-mpm.conf && a2enconf zz-quantum-mpm

WORKDIR /var/www/html

# Copy application files
COPY . /var/www/html/

# Set permissions
RUN chown -R www-data:www-data /var/www/html && \
    chmod -R 755 /var/www/html

EXPOSE 80

HEALTHCHECK --interval=30s --timeout=5s --start-period=10s --retries=3 \
    CMD curl -f http://127.0.0.1/api/system/health || exit 1

CMD ["apache2-foreground"]
