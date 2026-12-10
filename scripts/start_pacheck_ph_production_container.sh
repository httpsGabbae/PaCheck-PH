#!/bin/sh
set -eu

listen_port="${PORT:-8080}"

mkdir -p /app/private_storage/blurred_recon_videos /app/private_storage/raw_uploads_temp /app/private_storage/beta_apk /app/private_storage/openfreemap_tile_cache /app/private_storage/php_sessions
chown -R www-data:www-data /app/private_storage
chmod 750 /app/private_storage /app/private_storage/blurred_recon_videos /app/private_storage/raw_uploads_temp /app/private_storage/beta_apk /app/private_storage/openfreemap_tile_cache
chmod 700 /app/private_storage/php_sessions

if [ -f /app/private_storage/micro_recon_database.sqlite ]; then
    echo "PaCheck PH startup: existing persistent database found at /app/private_storage/micro_recon_database.sqlite"
else
    echo "PaCheck PH startup: creating initial database at /app/private_storage/micro_recon_database.sqlite"
fi

runuser -u www-data -- php /app/database/initialize_micro_recon_sqlite_database.php

cat > /etc/apache2/ports.conf <<EOF
Listen ${listen_port}
EOF

cat > /etc/apache2/sites-available/000-default.conf <<EOF
<VirtualHost *:${listen_port}>
    ServerName localhost
    DocumentRoot /app/public

    <Directory /app/public>
        Options -Indexes +FollowSymLinks
        AllowOverride None
        Require all granted
        DirectoryIndex index.html index.php
    </Directory>

    ErrorLog /dev/stderr
    CustomLog /dev/stdout combined
</VirtualHost>
EOF

rm -f /etc/apache2/mods-enabled/mpm_event.* /etc/apache2/mods-enabled/mpm_worker.*
a2enmod -q mpm_prefork || true

exec apache2-foreground
