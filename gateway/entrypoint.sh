#!/bin/sh
# Writes minipavi.conf from environment variables, then starts the gateway.
set -eu

xml() { printf '%s' "$1" | sed -e 's/&/\&amp;/g' -e 's/</\&lt;/g' -e 's/>/\&gt;/g'; }

: "${MINIPAVI_HOST:=localhost}"
: "${MINIPAVI_HTTP_USER:=minipavi}"
: "${MINIPAVI_HTTP_PASSWORD:=minipavi}"
: "${MINIPAVI_DEFAULT_URL:=http://services/MiniPaviAcc/}"
: "${MINIPAVI_EXTCALL_URL:=http://services/EXTcall/}"
: "${MINIPAVI_VIEWER_URL:=http://localhost:8081/}"
: "${MINIPAVI_CONNECT_KEY:=LocalKey1234}"
# Connect key shipped in the upstream EXTcall/extcall.conf, also accepted so that
# EXTcall runs unmodified
: "${MINIPAVI_EXTCALL_KEY:=Key123456}"
: "${MINIPAVI_VISU_KEY:=LocalVisu1234}"
: "${MINIPAVI_VERBOSE:=1}"
: "${MINIPAVI_MAX_CNX:=20}"

# Outgoing calls (EXTcall "tel" servers) need the Asterisk Manager Interface
asterisk_block=''
if [ -n "${AMI_PASSWORD:-}" ]; then
    asterisk_block="
		<asterisk>
			<sipchannel>$(xml "${MINIPAVI_SIP_CHANNEL:-PJSIP/trunk/sip:%NUM%@${SIP_SERVER:-sip.invalid}}")</sipchannel>
			<ip>$(xml "${AMI_HOST:-asterisk}")</ip>
			<port>${AMI_PORT:-5038}</port>
			<user>$(xml "${AMI_USER:-minipavi}")</user>
			<pwd>$(xml "$AMI_PASSWORD")</pwd>
			<context>extcall</context>
			<ext>999</ext>
			<maxtime>600</maxtime>
			<calltimeout>7000</calltimeout>
		</asterisk>"
fi

cat > minipavi.conf <<EOF
<?xml version="1.0" encoding="utf-8"?>
<config>
	<general>
		<host>$(xml "$MINIPAVI_HOST")</host>
		<verbose>$MINIPAVI_VERBOSE</verbose>
		<durl>$(xml "$MINIPAVI_DEFAULT_URL")</durl>
		<maxc>$MINIPAVI_MAX_CNX</maxc>
		<timeout>600</timeout>
		<maxhisto>40</maxhisto>
		<wsport>8182</wsport>
		<telnport>8180</telnport>
		<astport>8183</astport>
		<httpport>8080</httpport>
		<httpuser>$(xml "$MINIPAVI_HTTP_USER")</httpuser>
		<httppwd>$(xml "$MINIPAVI_HTTP_PASSWORD")</httppwd>
		<lpath>./logs</lpath>
		<spath>./stats</spath>
		<viewer>$(xml "$MINIPAVI_VIEWER_URL")</viewer>
	</general>
	<connecttocmd>
		<key>$(xml "$MINIPAVI_CONNECT_KEY")</key>
		<key>$(xml "$MINIPAVI_EXTCALL_KEY")</key>$asterisk_block
		<extcallurl>$(xml "$MINIPAVI_EXTCALL_URL")</extcallurl>
		<visukey>$(xml "$MINIPAVI_VISU_KEY")</visukey>
	</connecttocmd>
	<recordings>
		<rpath>./recordings</rpath>
	</recordings>
</config>
EOF

echo "MiniPavi $(cat VERSION) - default service: $MINIPAVI_DEFAULT_URL"
exec php minipavi.php --cfgfile minipavi.conf
