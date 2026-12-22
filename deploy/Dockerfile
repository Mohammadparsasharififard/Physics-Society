FROM physics-society-base:local

RUN {     echo 'short_open_tag=Off'; \
    echo 'opcache.enable=1';     echo 'opcache.memory_consumption=128';     echo 'opcache.interned_strings_buffer=16';     echo 'opcache.max_accelerated_files=10000';     echo 'opcache.validate_timestamps=1';     echo 'opcache.revalidate_freq=2';     echo 'memory_limit=256M';     echo 'max_execution_time=60';     echo 'upload_max_filesize=64M';     echo 'post_max_size=64M'; } > /usr/local/etc/php/conf.d/zz-quantum-perf.ini

RUN {     echo '<IfModule mpm_prefork_module>';     echo '    StartServers             15';     echo '    MinSpareServers          10';     echo '    MaxSpareServers          30';     echo '    ServerLimit             400';     echo '    MaxRequestWorkers       400';     echo '    MaxConnectionsPerChild 1000';     echo '</IfModule>';     echo 'KeepAlive On';     echo 'KeepAliveTimeout 2';     echo 'MaxKeepAliveRequests 100'; } > /etc/apache2/conf-available/zz-quantum-mpm.conf && a2enconf zz-quantum-mpm

WORKDIR /var/www/html
COPY . /var/www/html/
RUN chown -R www-data:www-data /var/www/html && chmod -R 755 /var/www/html
EXPOSE 80
CMD ["apache2-foreground"]
