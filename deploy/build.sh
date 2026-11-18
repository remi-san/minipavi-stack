#!/bin/sh
# Builds a release of a service of services/ built on the framework, to run on a server with
# PHP-FPM (8.4 or later, with mbstring and xml) and no Composer:
#
#   deploy/build.sh MyService        ->  dist/MyService.tar.gz
#
# The archive holds public/ (the web root: point nginx at it), src/, config/ and vendor/,
# with the framework (remi-san/minipavi-service, from its GitHub repository, as composer.lock
# pins it) in vendor/. Composer runs in the composer:2.8 image, so only Docker is needed here.
set -eu

service=${1:?"usage: $0 <service folder of services/, e.g. MyService>"}
root=$(cd "$(dirname "$0")/.." && pwd)
source="$root/services/$service"
[ -f "$source/composer.json" ] || { echo "$source/composer.json not found" >&2; exit 1; }

# A copy of the service, inside dist/ so that Docker Desktop can mount it
stage="$root/dist/.build-$service"
rm -rf "$stage"
trap 'rm -rf "$stage"' EXIT
mkdir -p "$stage"
for part in public src config composer.json composer.lock; do
    cp -R "$source/$part" "$stage/"
done

docker run --rm \
    -v "$stage":/app -w /app \
    -u "$(id -u):$(id -g)" -e COMPOSER_HOME=/tmp/composer \
    composer:2.8 install --no-dev --no-interaction --no-progress --optimize-autoloader

archive="$root/dist/$service.tar.gz"
tar czf "$archive" -C "$stage" public src config vendor composer.json composer.lock
echo "$archive"
