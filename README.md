# minipavi-stack

Docker setup to run the whole [MiniPavi](https://github.com/ludosevilla/minipavi) Minitel
stack locally: gateway, browser emulator, WebMedia, home services and, optionally, an
Asterisk server with the V23 softmodem for real Minitels.

## Quick start

```sh
cp .env.example .env
docker compose up -d --build
```

Open the emulator at <http://localhost:8081/>, which shows MiniPavi's home service, MiniPaviAcc.

| URL / port                      | What                                                   |
| ------------------------------- | ------------------------------------------------------ |
| http://localhost:8081/          | Minitel emulator, connected to the local gateway       |
| http://localhost:8080/          | VisuWeb: live sessions, recordings, stats (`minipavi` / `minipavi`) |
| http://localhost:8082/          | WebMedia page (enter the PIN shown on the Minitel)     |
| http://localhost:8083/MiniPaviAcc/ | Home service (MiniPavi's MiniPaviAcc), opened in the local emulator (also `/EXTcall/?cid=retrocampus`, etc.) |
| http://localhost:8083/MyService/ | A service linked or created in `services/` (see [Your own services](#your-own-services)), opened in the local emulator (type `http://services/MyService/` on the home page) |
| `ws://localhost:8182/`          | Gateway WebSocket (emulators, ESP32 / Wi-Fi Minitel adapters) |
| `localhost:8180`                | Gateway raw TCP ("telnet") access                     |

To publish a service on a public server, see [Deploying a service](#deploying-a-service).

## Services

| Compose service | Image target | Role |
| --------------- | ------------ | ---- |
| `minipavi`      | `gateway`    | `minipavi.php`: accepts WebSocket, telnet and Asterisk connections, calls the services |
| `emulator`      | `emulator`   | `emulminitel` web emulator |
| `webmedia`      | `webmedia`   | WebMedia page (video/sound/images next to a session) |
| `services`      | `services`   | MiniPavi's `MiniPaviAcc` (home page and directory) and `EXTcall` (bridge to third-party telnet/WS/phone servers), and the services linked or created in `services/` (e.g. `MyService`). The gateway reaches it at `http://services/...`. It's also published on `127.0.0.1:8083`; opening a service there redirects the browser to the local emulator, which loads that service through the gateway |
| `asterisk`      | `asterisk`   | Asterisk 22 + spandsp + `app_softmodemminipavi` (profile `asterisk`) |

All images are targets of the single `Dockerfile` and share one download of the
upstream release, pinned by `MINIPAVI_VERSION` (default `1.6.1`). The entrypoints write
each component's config from environment variables at startup (see `.env.example`).

## MiniPaviAcc and EXTcall

MiniPaviAcc (the home page and its directory, the *Guide* key) and EXTcall (the bridge to
third-party servers) are the upstream folders, unmodified, served at `/MiniPaviAcc/` and
`/EXTcall/`, each with its own bundled `MiniPaviCli.php`:

- MiniPaviAcc's directory is its `paviacc.conf`: minipavi.fr services, and third-party servers
  through minipavi.fr's EXTcall, all reached on the internet. A local service is opened by
  typing its URL as the code on the home page, e.g. `http://services/MyService/`.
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

Any folder of `services/` with a `composer.json` is a PHP service of your own: the `composer`
service installs its packages, and the `services` container serves its `public/` folder at
`/<folder name>`, with `GATEWAY_URL`, `EMULATOR_URL` and `CONTEXT_SECRET` in its environment.
`services/` ignores everything this repository doesn't track, so they are created there or
linked there.

### Services in their own repositories

A service can live in its own repository. To run it in this stack, clone it next to this
repository and link it into `services/`:

```sh
git clone git@github.com:<owner>/my-service.git ../my-service
ln -s ../../my-service services/MyService
(cd services/MyService && composer install)
docker compose up -d --build services   # http://localhost:8083/MyService/
```

The `services` container mounts this repository's parent folder, read-only, so that the link
resolves there too (set `STACK_DIR` in `.env` if this repository's folder isn't named
`minipavi-stack`). A linked service installs its own `vendor/`: the `composer` service only
installs those of the folders of `services/`. Edits to its files show up on the next
connection. To reach it from the Minitel, type its URL, `http://services/MyService/`, on the
home page, or make it the gateway's default service (`MINIPAVI_DEFAULT_URL` in `.env`).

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
- SIP and RTP use UDP ports 5060 and 10000–10050. On Docker Desktop (macOS/Windows), UDP
  NAT can garble modem audio. A Linux host is the most reliable choice for calls.

## Deploying a service

A service of `services/` can run on any server with nginx and PHP-FPM, called by the public
MiniPavi gateway. `deploy/build.sh` builds a release of it, with Docker:

```sh
deploy/build.sh MyService         # dist/MyService.tar.gz
```

It holds `public/` (the web root), `src/`, `config/` and `vendor/`, with the service's
Composer packages installed: the server needs neither Composer nor this repository. On the
server, an nginx site can serve `public/` over HTTP and HTTPS without a redirect, with the
context's secret key in a root-only file.

## Useful commands

```sh
docker compose logs -f minipavi              # gateway logs
docker compose exec asterisk asterisk -rvvv  # Asterisk console
docker compose down -v                       # stop and delete logs/stats/recordings
```

## License

GPL-3.0, like MiniPavi itself.
