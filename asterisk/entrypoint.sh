#!/bin/sh
# Writes the Asterisk configuration from environment variables, then starts Asterisk.
#
# Incoming calls reach the MiniPavi gateway through the V23 softmodem from:
#   - a local SIP endpoint "minitel" (an ATA plugged into a real Minitel, or a softphone)
#   - an optional SIP trunk (SIP_SERVER/SIP_USERNAME/SIP_PASSWORD), also used for outgoing calls
set -eu

: "${MINIPAVI_HOST:=minipavi}"
: "${MINIPAVI_AST_PORT:=8183}"
: "${AMI_USER:=minipavi}"
: "${AMI_PASSWORD:?AMI_PASSWORD is required (set it in .env)}"
: "${MINITEL_SIP_PASSWORD:?MINITEL_SIP_PASSWORD is required (set it in .env)}"
: "${RTP_START:=10000}"
: "${RTP_END:=10050}"
: "${ASTERISK_LOCAL_NET:=172.16.0.0/12}"

cd /etc/asterisk

cat > asterisk.conf <<EOF
[options]
verbose = 3
EOF

cat > modules.conf <<EOF
[modules]
autoload = yes
noload = chan_skinny.so
noload = chan_unistim.so
noload = chan_mgcp.so
noload = res_pjsip_phoneprov_provider.so
EOF

cat > logger.conf <<EOF
[logfiles]
console => notice,warning,error,verbose
EOF

cat > rtp.conf <<EOF
[general]
rtpstart=$RTP_START
rtpend=$RTP_END
rtpchecksums=yes
strictrtp=no
EOF

# Never publish 5038: only the gateway, on the compose network, may reach the AMI
cat > manager.conf <<EOF
[general]
enabled = yes
port = 5038
bindaddr = 0.0.0.0

[$AMI_USER]
secret = $AMI_PASSWORD
deny = 0.0.0.0/0.0.0.0
permit = 10.0.0.0/255.0.0.0
permit = 172.16.0.0/255.240.0.0
permit = 192.168.0.0/255.255.0.0
read = call
write = all
EOF

# Dialplan from the MiniPavi example, pointed at the gateway container
cat > extensions.conf <<EOF
[general]
static=yes
writeprotect=yes
clearglobalvars=no

[minipavi]
exten => s,1,Verbose(Appel \${PJSIP_HEADER(read,To)} de \${CDR(src)})
exten => s,n,Set(VOLUME(TX)=2)
exten => s,n,Set(VOLUME(RX)=3)
exten => s,n,Answer()
exten => s,n,Wait(1)
exten => s,n,SoftmodemMinipavi("$MINIPAVI_HOST", $MINIPAVI_AST_PORT,"\${CDR(src)}","",1,r(-38)t(-28))
exten => s,n,Hangup()

[extcall]
exten => 999,1,Verbose(APPEL \${CALLED} DEPUIS MINIPAVI RX=\${RX} TX=\${TX})
same => n,Set(VOLUME(TX)=2)
same => n,Set(VOLUME(RX)=7)
same => n,Answer()
same => n,Set(MASTER_CHANNEL(PJSIP_MEDIA_OFFER(audio))=!all,alaw)
same => n,Set(MASTER_CHANNEL(PJSIP_SEND_SESSION_REFRESH())=invite)
same => n,Wait(10)
same => n,SoftmodemMinipavi("$MINIPAVI_HOST", $MINIPAVI_AST_PORT, "TO \${CALLED}","\${PID}",0,ft(\${TX})r(\${RX}))
same => n,Hangup()

; The local Minitel may dial any number (3615, 3611...): all go to MiniPavi
[local]
exten => _X.,1,Goto(minipavi,s,1)
exten => s,1,Goto(minipavi,s,1)

[public]
include => minipavi
EOF

external=''
if [ -n "${ASTERISK_EXTERNAL_ADDRESS:-}" ]; then
    external="external_media_address=$ASTERISK_EXTERNAL_ADDRESS
external_signaling_address=$ASTERISK_EXTERNAL_ADDRESS"
fi

cat > pjsip.conf <<EOF
[transport-udp]
type=transport
protocol=udp
bind=0.0.0.0
local_net=$ASTERISK_LOCAL_NET
$external

; Local SIP account for an ATA / softphone: user "minitel"
[minitel]
type=endpoint
transport=transport-udp
context=local
disallow=all
allow=alaw,ulaw
auth=minitel
aors=minitel
direct_media=no
rtp_symmetric=yes
force_rport=yes
rewrite_contact=yes

[minitel]
type=auth
auth_type=userpass
username=minitel
password=$MINITEL_SIP_PASSWORD

[minitel]
type=aor
max_contacts=1
remove_existing=yes
EOF

if [ -n "${SIP_SERVER:-}" ]; then
    : "${SIP_USERNAME:?SIP_USERNAME is required with SIP_SERVER}"
    : "${SIP_PASSWORD:?SIP_PASSWORD is required with SIP_SERVER}"
    cat >> pjsip.conf <<EOF

; SIP trunk from the MiniPavi example
[trunk]
type=registration
transport=transport-udp
outbound_auth=trunk
server_uri=sip:$SIP_SERVER
client_uri=sip:$SIP_USERNAME@$SIP_SERVER
retry_interval=600
max_retries=100000
forbidden_retry_interval=600
expiration=1800
line=yes
endpoint=trunk

[trunk]
type=auth
auth_type=userpass
username=$SIP_USERNAME
password=$SIP_PASSWORD

[trunk]
type=aor
contact=sip:$SIP_SERVER

[trunk]
type=endpoint
transport=transport-udp
context=minipavi
disallow=all
allow=alaw,ulaw,gsm
outbound_auth=trunk
aors=trunk
from_user=$SIP_USERNAME
rtp_symmetric=yes
force_rport=yes

[trunk]
type=identify
endpoint=trunk
match=$SIP_SERVER
EOF
fi

exec asterisk -f
