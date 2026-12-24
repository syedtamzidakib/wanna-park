#!/bin/bash
# Starts MariaDB, loads fresh demo data, then starts the website.
set -euo pipefail

SITE=/var/www/html
DB_PASS=$(head -c 24 /dev/urandom | base64 | tr -dc 'A-Za-z0-9')

mkdir -p /run/mysqld && chown mysql:mysql /run/mysqld
mariadbd --user=mysql &
for _ in $(seq 1 120); do
    mariadb-admin ping --silent >/dev/null 2>&1 && break
    sleep 1
done
mariadb-admin ping --silent

load_demo_data() { mariadb --default-character-set=utf8mb4 < "$SITE/sql/wanna_park.sql"; }

load_demo_data
mariadb <<SQL
CREATE OR REPLACE USER 'wannapark'@'127.0.0.1' IDENTIFIED BY '$DB_PASS';
GRANT ALL PRIVILEGES ON \`wanna\\_park%\`.* TO 'wannapark'@'127.0.0.1';
SQL

cat > "$SITE/config/database.local.php" <<PHP
<?php
return ['username' => 'wannapark', 'password' => '$DB_PASS'];
PHP
chown root:www-data "$SITE/config/database.local.php"
chmod 640 "$SITE/config/database.local.php"
echo "Demo data loaded."

# A busy demo never restarts by itself, so put the demo data back twice a day.
( while sleep 43200; do load_demo_data && echo "Demo data reset." || echo "Demo data reset failed."; done ) &

sed -i "s/^Listen .*/Listen ${PORT:-10000}/" /etc/apache2/ports.conf
sed -i "s/<VirtualHost .*>/<VirtualHost *:${PORT:-10000}>/" /etc/apache2/sites-available/000-default.conf
apache2-foreground &

# If the database or the website stops, stop the container so the host restarts it.
trap 'kill $(jobs -p) 2>/dev/null || true; exit 0' TERM INT
wait -n
exit 1
