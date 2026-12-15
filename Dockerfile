FROM drupal:11-php8.4-apache

WORKDIR /opt/drupal
RUN docker-php-ext-install bcmath \
    && composer require 'drupal/commerce:^3.0' --no-interaction --no-progress \
    && composer check-platform-reqs \
    && a2enmod proxy proxy_http

RUN composer require 'drush/drush:^13' --no-interaction --no-progress \
    && composer check-platform-reqs

COPY proxy-chat.conf /etc/apache2/conf-enabled/proxy-chat.conf
COPY web/ /opt/drupal/web/

RUN find web/modules/custom/tienda_alquiler -type f \
    \( -name '*.php' -o -name '*.install' -o -name '*.module' \) -print0 \
    | xargs -0 -n1 php -l
