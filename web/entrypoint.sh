#!/bin/sh
# Emulator and WebMedia images: replaces the example gateway addresses shipped by
# MiniPavi with the local ones, then starts Apache.
set -eu

: "${GATEWAY_URL:=ws://localhost:8182/}"
: "${WEBMEDIA_URL:=http://localhost:8080?action=webmedia}"

# replace <from> <to>: in every file of the site that contains <from>
replace() {
    files=$(grep -rlF -- "$1" /var/www/html || true)
    [ -z "$files" ] && return 0
    FROM="$1" TO="$2" php -r '
        foreach (array_slice($argv, 1) as $f)
            file_put_contents($f, str_replace(getenv("FROM"), getenv("TO"), file_get_contents($f)));
    ' -- $files
}

replace 'wss://mapasserelleminipavi.com:YYYY/' "$GATEWAY_URL"
replace 'https://mapasserelleminipavi.com:XXXX?action=webmedia' "$WEBMEDIA_URL"

exec "$@"
