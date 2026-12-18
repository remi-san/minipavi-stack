# minipavi-stack

Docker setup to run the whole [MiniPavi](https://github.com/ludosevilla/minipavi) Minitel
stack locally: gateway, browser emulator, WebMedia, home services and, optionally, an
Asterisk server with the V23 softmodem for real Minitels.

This project isn't affiliated with MiniPavi: it builds images from MiniPavi's
[releases](https://github.com/ludosevilla/minipavi/releases), unmodified except for the
[fixes](#fixes-to-upstream) in `gateway/patches/`.

## Requirements

- Docker with Compose v2 (`docker compose`), e.g. Docker Desktop or Docker Engine on Linux.
- An internet connection for the first build, which downloads MiniPavi's release (and
  Asterisk's, with the `asterisk` profile).

## Quick start

```sh
cp .env.example .env
docker compose up -d --build
```

Open the emulator at <http://localhost:8081/>, which shows MiniPavi's home service, MiniPaviAcc.
The ports are published on this machine only (`127.0.0.1`): see [On the LAN](#on-the-lan) to
reach the gateway from a Minitel adapter.

| URL / port                      | What                                                   |
| ------------------------------- | ------------------------------------------------------ |
| http://localhost:8081/          | Minitel emulator, connected to the local gateway       |
| http://localhost:8080/          | VisuWeb: live sessions, recordings, stats (`minipavi` / `minipavi`) |
| http://localhost:8082/          | WebMedia page (enter the PIN shown on the Minitel)     |
| http://localhost:8083/MiniPaviAcc/ | Home service (MiniPavi's MiniPaviAcc), opened in the local emulator (also `/EXTcall/?cid=retrocampus`, etc.) |
| http://localhost:8083/MYSERVICE/ | A service of your own, in its own Docker stack (see [Your own services](#your-own-services)), opened in the local emulator (type its code, `MYSERVICE`, on the home page) |
| `ws://localhost:8182/`          | Gateway WebSocket (emulators, ESP32 / Wi-Fi Minitel adapters) |
| `localhost:8180`                | Gateway raw TCP ("telnet") access                     |

## On the LAN

By default, every port is published on `127.0.0.1`, so only this machine reaches the stack.
To connect a Wi-Fi Minitel adapter (ESP32...) or a telnet client from the LAN, publish the
gateway, emulator and WebMedia ports on every interface:

```sh
# in .env
PUBLISH_ADDRESS=0.0.0.0
VISUWEB_PASSWORD=<random>   # VisuWeb is then reachable from the LAN

docker compose up -d
```

The adapter then connects to `ws://<this machine's LAN IP>:8182/`. The emulator and WebMedia
pages connect the browser to `localhost`, so they still work from this machine only. The
services' port (8083) always stays on `127.0.0.1`, and Asterisk's SIP and RTP ports are
always on every interface (see [Asterisk](#asterisk-real-minitel-over-a-phone-line)).

## Services

| Compose service | Image target | Role |
| --------------- | ------------ | ---- |
| `minipavi`      | `gateway`    | `minipavi.php`: accepts WebSocket, telnet and Asterisk connections, calls the services |
| `emulator`      | `emulator`   | `emulminitel` web emulator |
| `webmedia`      | `webmedia`   | WebMedia page (video/sound/images next to a session) |
| `services`      | `services`   | MiniPavi's `MiniPaviAcc` (home page and directory) and `EXTcall` (bridge to third-party telnet/WS/phone servers), and a proxy to your own services, each in its own Docker stack (e.g. `MYSERVICE`). The gateway reaches it at `http://services/...`. It's also published on `127.0.0.1:8083`; opening a service there redirects the browser to the local emulator, which loads that service through the gateway |
| `asterisk`      | `asterisk`   | Asterisk 22 + spandsp + `app_softmodemminipavi` (profile `asterisk`) |

All images are targets of the single `Dockerfile` and share one download of the
upstream release, pinned by `MINIPAVI_VERSION` (default `1.6.1`). The entrypoints write
each component's config from environment variables at startup (see `.env.example`).

## MiniPaviAcc and EXTcall

MiniPaviAcc (the home page and its directory, the *Guide* key) and EXTcall (the bridge to
third-party servers) are the upstream folders, unmodified, served at `/MiniPaviAcc/` and
`/EXTcall/`, each with its own bundled `MiniPaviCli.php`:

- MiniPaviAcc's directory is its `paviacc.conf`: minipavi.fr services, and third-party servers
  through minipavi.fr's EXTcall, all reached on the internet. Your own services are listed
  before them, with their codes (see [Your own services](#your-own-services)); any other
  service is opened by typing its URL as the code on the home page.
- EXTcall's servers and connect key (`Key123456`) are in its `extcall.conf`. The gateway
  accepts that key in addition to `MINIPAVI_CONNECT_KEY`.

To open a browser request in the local emulator rather than minipavi.fr's, Apache routes
browser requests for both folders (those without the `MiniPAVI` user agent) to
`services/browser-redirect.php`; the gateway's requests still reach the services themselves.

## Fixes to upstream

`gateway/patches/*.patch` are fixes to bugs in the upstream sources, applied at build time.
Each one explains the bug at the top of its file. The build fails if a patch no longer applies,
e.g. after a `MINIPAVI_VERSION` bump that fixes or changes the code.

| Patch | Fixes |
| ----- | ----- |
| `wsconnect-handshake-frames.patch` | WebSocket servers that send data right after the handshake (e.g. EXTcall's `hacker`) stay on "Veuillez patienter": the gateway discarded the frames that arrived in the same packet as the handshake response |

## Your own services

A service of your own runs in its own Docker stack, from its own repository, and the
`services` container proxies `http://services/<code>/` to it: the gateway reaches it there,
as if it were served by this stack, like MiniPaviAcc and EXTcall, and MiniPaviAcc lists it
first in its directory (*Guide*).

This stack's network is named `minipavi`. Join it from the service's `compose.yaml`, with an
alias the stack reaches it at:

```yaml
services:
  web:                          # the service's HTTP server
    # ...
    networks:
      default:
      minipavi:
        aliases: [my-service]   # http://my-service/ from this stack

networks:
  minipavi:
    external: true
```

Then list it in `config/local-services.xml` (git-ignored; copy
`config/local-services.example.xml`), with its code, its description and its URL:

```xml
<services>
	<service code="MYSERVICE">
		<description>My service, running in its own Docker stack</description>
		<url>http://my-service/</url>
	</service>
</services>
```

- **code**: what the user types on MiniPaviAcc's home page (case-insensitive), and the
  service's path: `http://services/MYSERVICE/`.
- **description**: shown under the code in MiniPaviAcc's directory, 80 characters at most (its
  2 lines).
- **url**: where this stack reaches the service: its alias on the `minipavi` network, or a port
  of the host, without joining the network (e.g. `http://host.docker.internal:8001/`).

The file is read when the `services` container starts, which stops with a message on an
invalid entry:

```sh
docker compose up -d --force-recreate services   # http://localhost:8083/MYSERVICE/
docker compose logs services                     # "Proxying /MYSERVICE/ to http://my-service/, ..."
```

Start this stack first, as it creates the `minipavi` network. On the Minitel, type the
service's code on the home page, pick it in the directory, or make it the gateway's default
service (`MINIPAVI_DEFAULT_URL=http://services/MYSERVICE/` in `.env`).

The proxy strips `/<code>`: the service sees `/page` for `/MYSERVICE/page`, with
`X-Forwarded-Prefix: /MYSERVICE` and `X-Forwarded-Host`. The URLs it builds for the gateway
(e.g. its next page) must be `http://services/MYSERVICE/...`: a `Location` header to its own
address is rewritten, but not URLs in its answers. A request from a browser rather than the
gateway opens the service in the local emulator, so the service doesn't have to, unless it
asks for the service's HTML version: `?web=true`, as minipavi-service's services show their
pages (e.g. http://localhost:8083/MYSERVICE/?web=true), or the `/web` path and the paths
under it (e.g. http://localhost:8083/MYSERVICE/web). That one is proxied to the service, as
are the files its pages load (fonts, stylesheets, scripts, images), whatever their path: only
the browser's page openings (`Sec-Fetch-Dest: document`) go to the emulator.
Its own settings (e.g. the key signing its context) are in its own stack.

### On the host

Run your service on the host, e.g. `php -S 0.0.0.0:8000`, and point the gateway at it:

```sh
MINIPAVI_DEFAULT_URL=http://host.docker.internal:8000/   # in .env
docker compose up -d minipavi
```

To keep the home page instead, type the service's URL there
(`http://host.docker.internal:8000/`).

## Asterisk (real Minitel over a phone line)

The first build compiles Asterisk and takes around 10 to 15 minutes.

```sh
# in .env
AMI_PASSWORD=<random>
MINITEL_SIP_PASSWORD=<random>
ASTERISK_EXTERNAL_ADDRESS=<this machine's LAN IP>

docker compose --profile asterisk up -d --build
```

- **Local Minitel:** plug the Minitel into an ATA (e.g. a Grandstream HT80x) and register
  it to `<LAN IP>:5060` with user `minitel` and `MINITEL_SIP_PASSWORD`. Any dialed
  number (3615…) goes to the softmodem, then to the gateway.
- **SIP trunk (optional):** set `SIP_SERVER`, `SIP_USERNAME` and `SIP_PASSWORD` to take
  calls from the phone network and to let EXTcall dial phone Minitel servers.
- The AMI (5038) is never published; only the gateway reaches it on the compose network.
  SIP and RTP are published on every interface, whatever `PUBLISH_ADDRESS` is, for the ATA.
- The build uses Asterisk 22.12.0: set `ASTERISK_VERSION` to another exact release of
  <https://downloads.asterisk.org/pub/telephony/asterisk/releases/> to change it.
- SIP and RTP use UDP ports 5060 and 10000–10050. On Docker Desktop (macOS/Windows), UDP
  NAT can garble modem audio. A Linux host is the most reliable choice for calls.

## Useful commands

```sh
docker compose logs -f minipavi              # gateway logs
docker compose exec asterisk asterisk -rvvv  # Asterisk console
docker compose down -v                       # stop and delete logs/stats/recordings
```

## License

GPL-3.0, like MiniPavi itself.
