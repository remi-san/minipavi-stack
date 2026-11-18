# syntax=docker/dockerfile:1
#
# Every MiniPavi image is a target of this single Dockerfile, so the upstream
# sources are downloaded once and shared. Build a single one with e.g.:
#   docker build --target gateway -t minipavi-gateway .

ARG PHP_VERSION=8.4

# --- Upstream sources (https://github.com/ludosevilla/minipavi) ---------------
FROM alpine:3.20 AS src
ARG MINIPAVI_VERSION=1.6.1
RUN wget -qO- "https://github.com/ludosevilla/minipavi/archive/refs/tags/${MINIPAVI_VERSION}.tar.gz" | tar xz \
    && mv "minipavi-${MINIPAVI_VERSION}" /src \
    && echo "${MINIPAVI_VERSION}" > /src/VERSION
# Fixes to upstream bugs, each explained at the top of its file: the build fails
# if one no longer applies (e.g. fixed or changed in a new upstream release)
COPY gateway/patches/ /patches/
RUN apk add --no-cache patch \
    && for p in /patches/*.patch; do echo "Applying $p"; patch -p1 -d /src < "$p" || exit 1; done
# The web entrypoint rewrites the example addresses at startup, and the gateway
# also accepts the connect key shipped in EXTcall's extcall.conf: fail the build
# early if a new upstream release changed them.
RUN grep -qF 'wss://mapasserelleminipavi.com:YYYY/' /src/emulminitel/index.php \
    && grep -qF 'https://mapasserelleminipavi.com:XXXX?action=webmedia' /src/webmedia/webmedia.js \
    && grep -qF 'key="Key123456"' /src/services/EXTcall/extcall.conf
# The logic of the 1.6.1 MiniPaviAcc/index.php lives, refactored, in the controllers of
# services/MiniPaviAcc/src/Controller/: a new upstream version must be merged into them by hand.
RUN printf '%s  %s\n' \
        9a68ebce107e949c6e37d83fe75e5c966e93e49245f676e2a55ca3763d0d7657 /src/services/MiniPaviAcc/index.php \
    | sha256sum -c - \
    || { echo "Upstream MiniPaviAcc/index.php changed: merge it into services/MiniPaviAcc/src/Controller/ and update this checksum" >&2; exit 1; }

# --- Gateway: minipavi.php (WebSocket, telnet, Asterisk, VisuWeb/WebMedia) ----
FROM php:${PHP_VERSION}-cli-alpine AS gateway
RUN docker-php-ext-install pcntl
WORKDIR /opt/minipavi
COPY --from=src /src/minipavi.php /src/VERSION ./
COPY --from=src /src/lib lib
COPY --from=src /src/css css
RUN mkdir logs stats recordings sockets
COPY gateway/entrypoint.sh /entrypoint.sh
VOLUME ["/opt/minipavi/logs", "/opt/minipavi/stats", "/opt/minipavi/recordings"]
# 8182 WebSocket, 8180 telnet, 8183 Asterisk softmodem, 8080 VisuWeb/WebMedia
EXPOSE 8182 8180 8183 8080
# Looks for the WebSocket port (8182 = 0x1FF6) in LISTEN state: connecting to it
# would open a client session and log a handshake error every time.
HEALTHCHECK --interval=10s --timeout=3s --start-period=5s --retries=3 \
    CMD grep -q ':1FF6 00000000:0000 0A' /proc/net/tcp
ENTRYPOINT ["/entrypoint.sh"]

# --- Common base for the PHP web pages ----------------------------------------
FROM php:${PHP_VERSION}-apache AS web
# PHP's errors go to the log (docker compose logs), never into a page or an answer to the
# gateway, as with php.ini-production
RUN printf '%s\n' 'display_errors = Off' 'log_errors = On' > "$PHP_INI_DIR/conf.d/errors.ini"
# Upstream service configuration files sit next to the scripts and hold keys
RUN printf '%s\n' \
        '<FilesMatch "\.(conf|xml)$">' '    Require all denied' '</FilesMatch>' \
        > /etc/apache2/conf-enabled/deny-conf.conf
COPY web/entrypoint.sh /entrypoint.sh
ENTRYPOINT ["/entrypoint.sh"]
CMD ["apache2-foreground"]

# --- Minitel emulator ---------------------------------------------------------
FROM web AS emulator
COPY --from=src /src/emulminitel/ /var/www/html/

# --- WebMedia page ------------------------------------------------------------
FROM web AS webmedia
COPY --from=src /src/webmedia/ /var/www/html/

# --- Services built on the framework: their Composer packages --------------------
# Every folder of services/ with a composer.json (MiniPaviAcc...). The
# framework (remi-san/minipavi-service) comes from Packagist, as their
# composer.lock pins it
FROM composer:2.8 AS services-vendor
COPY services/ /app/services/
RUN for dir in /app/services/*/; do \
        [ -f "$dir/composer.json" ] || continue; \
        composer install -d "$dir" --no-dev --no-interaction --no-progress --optimize-autoloader || exit 1; \
    done

# --- MiniPaviAcc (home service) and EXTcall (bridge to third-party servers) ---
FROM web AS services
# Services built on the framework (MiniPaviAcc, and those linked or created there):
# services/, outside the site, with just each service's public/ folder served at
# /<folder name> (e.g. /MiniPaviAcc). The image has its own copy, under /app; Compose
# mounts the folder instead (SERVICES_DIR), within the stack's parent folder so that
# services linked there (symlinks to clones beside the stack) resolve. Which services
# there are is only known when the container starts: services-aliases writes Apache's
# aliases then.
COPY --from=services-vendor /app/ /app/
ENV SERVICES_DIR=/app/services
RUN printf '%s\n' \
        '#!/bin/sh' \
        '# Serves the public/ folder of each service of $SERVICES_DIR at /<folder name>' \
        'for public in "$SERVICES_DIR"/*/public; do' \
        '    [ -d "$public" ] || continue' \
        '    name=$(basename "$(dirname "$public")")' \
        '    printf "%s\\n" "Alias /$name $public" "<Directory $public>" "    Require all granted" "</Directory>"' \
        'done > /etc/apache2/conf-enabled/framework-services.conf' \
        > /usr/local/bin/services-aliases \
    && chmod +x /usr/local/bin/services-aliases
# EXTcall: the upstream folder, unmodified (including its own MiniPaviCli.php and
# extcall.conf, whose connect key the gateway accepts). Browser requests to it are
# routed by Apache to browser-redirect.php, so that they open in the local emulator.
COPY --from=src /src/services/EXTcall/ /var/www/html/EXTcall/
COPY services/browser-redirect.php /var/www/redirect/browser-redirect.php
RUN a2enmod rewrite \
    && printf '%s\n' \
        '<Directory /var/www/html/EXTcall>' \
        '    RewriteEngine On' \
        '    RewriteCond %{HTTP_USER_AGENT} !MiniPAVI' \
        '    RewriteRule ^ /browser-redirect.php [L]' \
        '</Directory>' \
        'Alias /browser-redirect.php /var/www/redirect/browser-redirect.php' \
        '<Directory /var/www/redirect>' '    Require all granted' '</Directory>' \
        > /etc/apache2/conf-enabled/extcall.conf
# At startup, only the services' aliases are written: MiniPaviAcc reads its settings
# from the environment, and EXTcall stays as shipped
ENTRYPOINT ["docker-php-entrypoint"]
# Setting ENTRYPOINT clears the inherited CMD
CMD ["sh", "-c", "services-aliases && exec apache2-foreground"]

# --- Asterisk build: spandsp + Asterisk + MiniPavi V23 softmodem module -------
FROM debian:bookworm-slim AS asterisk-build
ARG ASTERISK_VERSION=22
RUN apt-get update && apt-get install -y --no-install-recommends \
        build-essential autoconf automake libtool pkg-config wget ca-certificates \
        unzip bzip2 patch xmlstarlet libtiff-dev libjpeg-dev libedit-dev uuid-dev \
        libjansson-dev libxml2-dev libsqlite3-dev libssl-dev libsrtp2-dev \
    && rm -rf /var/lib/apt/lists/*
COPY --from=src /src/asterisk /minipavi
RUN cd /tmp && unzip -q /minipavi/spandsp-3.0.0/master.zip && cd spandsp-master \
    && ./bootstrap.sh && ./configure --prefix=/usr \
    && make -j"$(nproc)" && make install && make install DESTDIR=/out
RUN cd /tmp \
    && wget -qO- "https://downloads.asterisk.org/pub/telephony/asterisk/asterisk-${ASTERISK_VERSION}-current.tar.gz" | tar xz \
    && cd asterisk-*/ \
    && cp /minipavi/app_softmodemminipavi.c apps/ \
    && ./configure --with-pjproject-bundled \
    && make menuselect.makeopts \
    && menuselect/menuselect --enable app_softmodemminipavi --disable BUILD_NATIVE \
        --disable-category MENUSELECT_CORE_SOUNDS --disable-category MENUSELECT_MOH \
        --disable-category MENUSELECT_EXTRA_SOUNDS menuselect.makeopts \
    && make -j"$(nproc)" \
    && make install DESTDIR=/out \
    && test -f /out/usr/lib/asterisk/modules/app_softmodemminipavi.so \
    && rm -rf /out/var/run

# --- Asterisk runtime ---------------------------------------------------------
FROM debian:bookworm-slim AS asterisk
RUN apt-get update && apt-get install -y --no-install-recommends \
        libtiff6 libjpeg62-turbo libedit2 libuuid1 libjansson4 libxml2 libsqlite3-0 \
        libssl3 libsrtp2-1 ca-certificates \
    && rm -rf /var/lib/apt/lists/*
COPY --from=asterisk-build /out/ /
RUN ldconfig && mkdir -p /etc/asterisk /var/run/asterisk \
    && ! ldd /usr/sbin/asterisk /usr/lib/asterisk/modules/app_softmodemminipavi.so | grep "not found"
COPY asterisk/entrypoint.sh /entrypoint.sh
EXPOSE 5060/udp
HEALTHCHECK --interval=30s --timeout=10s --start-period=30s --retries=3 \
    CMD asterisk -rx 'core show uptime' > /dev/null
ENTRYPOINT ["/entrypoint.sh"]
