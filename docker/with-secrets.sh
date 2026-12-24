#!/bin/sh
# Loads the secrets made by setup.sh, then runs the command of the container.
set -eu

if [ -f /data/secrets.env ]; then
    set -a
    . /data/secrets.env
    set +a
fi

exec "$@"
