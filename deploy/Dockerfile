# Online demo only. XAMPP does not use anything in this folder.
# One container holds Apache + PHP + MariaDB, so the demo needs no separate database service.
# Build from the project root:  docker build -f deploy/Dockerfile -t wanna-park .
FROM php:8.2-apache

RUN apt-get update \
 && apt-get install -y --no-install-recommends mariadb-server \
 && rm -rf /var/lib/apt/lists/* \
 && docker-php-ext-install pdo_mysql pcntl opcache \
 && a2enmod headers remoteip setenvif

COPY deploy/apache.conf /etc/apache2/conf-enabled/wanna-park.conf
COPY deploy/mariadb.cnf /etc/mysql/mariadb.conf.d/99-wanna-park.cnf
COPY deploy/start.sh /usr/local/bin/start-wanna-park
COPY . /var/www/html

# The site is at the web root here, not in /wanna-park.
RUN chmod +x /usr/local/bin/start-wanna-park \
 && sed -i 's#/wanna-park/404.php#/404.php#' /var/www/html/.htaccess \
 && rm -rf /var/www/html/deploy /var/www/html/render.yaml \
 && chown -R www-data:www-data /var/www/html/storage /var/www/html/uploads

ENV PORT=10000 WP_PUBLIC_DEMO=1
EXPOSE 10000
CMD ["start-wanna-park"]
