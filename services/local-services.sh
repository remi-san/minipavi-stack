#!/bin/sh
# Services image: makes Apache proxy /<Name>/ to each service of LOCAL_SERVICES, which
# runs in its own Docker stack (or on the host), then starts Apache. LOCAL_SERVICES holds
# "Name=URL" entries separated by spaces, e.g.
#   LOCAL_SERVICES="MyService=http://my-service/ Other=http://host.docker.internal:8001/"
# The gateway reaches each one at http://services/<Name>/, as MiniPaviAcc and EXTcall.
set -eu

die() { echo "LOCAL_SERVICES: $*" >&2; exit 1; }

{
    echo 'RewriteEngine On'
    for entry in ${LOCAL_SERVICES:-}; do
        name=${entry%%=*}
        url=${entry#*=}
        [ "$name" != "$entry" ] || die "\"$entry\" is not Name=URL"
        case $name in
            '' | *[!A-Za-z0-9_-]*) die "\"$name\" is not a name (letters, digits, _ and -)" ;;
            MiniPaviAcc | EXTcall | browser-redirect.php) die "\"$name\" is MiniPavi's own" ;;
        esac
        case $url in
            *[!A-Za-z0-9._~:/@%+-]*) die "\"$url\" is not a URL (no query string, no quotes)" ;;
            http://?* | https://?*) ;;
            *) die "\"$url\" is not an http:// or https:// URL" ;;
        esac
        url=${url%/}/
        printf '%s\n' \
            "# $name: $url" \
            "RewriteRule ^/$name\$ /$name/ [R=301,L]" \
            '# Browser requests (not from the gateway) open in the local emulator' \
            'RewriteCond %{HTTP_USER_AGENT} !MiniPAVI' \
            "RewriteRule ^/$name/ /browser-redirect.php [PT,L]" \
            '# Resolved on every request, so that a restarted service is found again' \
            "RewriteRule ^/$name/(.*)\$ $url\$1 [P,L,E=FORWARDED_PREFIX:/$name]" \
            "ProxyPassReverse /$name/ $url"
        echo "Proxying /$name/ to $url" >&2
    done
    # The service sees its paths without /<Name>: this tells it where it is served
    echo 'RequestHeader set X-Forwarded-Prefix "%{FORWARDED_PREFIX}e" env=FORWARDED_PREFIX'
} > /etc/apache2/local-services.conf

exec "$@"
