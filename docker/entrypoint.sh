#!/bin/sh
set -e
cd /var/www/singularite
export SINGULARITE_CONFIG=/var/www/singularite/docker/config.docker.php

# Premier démarrage : dossiers, base SQLite, icônes, pages statiques
if [ "$1" = "httpd" ] && [ ! -f storage/singularite.sqlite ]; then
    su app -s /bin/sh -c "php bin/install.php" || true
fi
exec "$@"
