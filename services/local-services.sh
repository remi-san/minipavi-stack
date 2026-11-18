#!/bin/sh
# Entrypoint of the services image: proxies to your own services and lists them in
# MiniPaviAcc's directory (local-services.php), then starts Apache.
set -eu

php /usr/local/lib/minipavi/local-services.php
exec "$@"
