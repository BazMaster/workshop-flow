#!/bin/sh
# Runs once before the application starts: makes secrets, updates the database, fills the demo.
set -eu

if [ ! -f /data/secrets.env ]; then
    umask 077
    random() { php -r 'echo bin2hex(random_bytes(16));'; }
    {
        echo "APP_KEY=base64:$(php -r 'echo base64_encode(random_bytes(32));')"
        echo "REVERB_APP_KEY=$(random)"
        echo "REVERB_APP_SECRET=$(random)"
    } > /data/secrets.env
fi

set -a
. /data/secrets.env
set +a

php artisan migrate --force

if [ "${DEMO_MODE:-false}" = "true" ]; then
    php artisan demo:fill
else
    php artisan demo:end
fi
