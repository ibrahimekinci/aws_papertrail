FROM php:8.3-apache

# Install mysqli extension and AWS RDS global CA bundle for verified TLS connections.
RUN apt-get update \
    && apt-get install -y --no-install-recommends ca-certificates curl \
    && docker-php-ext-install mysqli \
    && curl --fail --silent --show-error --location \
       https://truststore.pki.rds.amazonaws.com/global/global-bundle.pem \
       --output /usr/local/share/ca-certificates/rds-global-bundle.pem \
    && test -s /usr/local/share/ca-certificates/rds-global-bundle.pem \
    && rm -rf /var/lib/apt/lists/*

# Prepare default EFS mount directory with www-data (33:33) ownership and 0770 permissions.
RUN mkdir -p /mnt/papertrail-uploads/covers \
    && chown -R www-data:www-data /mnt/papertrail-uploads \
    && chmod 0770 /mnt/papertrail-uploads /mnt/papertrail-uploads/covers \
    && printf 'upload_max_filesize=2M\npost_max_size=3M\nmax_file_uploads=2\nexpose_php=Off\ndisplay_errors=Off\ndisplay_startup_errors=Off\nlog_errors=On\nerror_log=/dev/stderr\nsession.gc_maxlifetime=1440\n' \
       > /usr/local/etc/php/conf.d/it-readershelf.ini

COPY docker/apache-security.conf /etc/apache2/conf-available/it-readershelf.conf
RUN a2enconf it-readershelf

# Store SQL seed and bootstrapper outside Apache document root.
COPY init_db/it_readershelf.sql /usr/local/share/it_readershelf/it_readershelf.sql
COPY docker/db_bootstrap.php /usr/local/bin/db_bootstrap.php
COPY docker/docker-entrypoint.sh /usr/local/bin/docker-entrypoint.sh
RUN chmod 755 /usr/local/bin/docker-entrypoint.sh \
    && chmod 644 /usr/local/bin/db_bootstrap.php /usr/local/share/it_readershelf/it_readershelf.sql

WORKDIR /var/www/html
COPY --chown=www-data:www-data *.php /var/www/html/
COPY --chown=www-data:www-data assets/ /var/www/html/assets/
COPY --chown=www-data:www-data images/ /var/www/html/images/
COPY --chown=www-data:www-data includes/ /var/www/html/includes/
COPY --chown=www-data:www-data models/ /var/www/html/models/

EXPOSE 80

ENTRYPOINT ["/usr/local/bin/docker-entrypoint.sh"]
CMD ["apache2-foreground"]
