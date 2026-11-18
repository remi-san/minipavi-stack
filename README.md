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
| http://localhost:8083/Octoblue/ | Octoblue Studio service, when linked into `services/` (see [Services in their own repositories](#services-in-their-own-repositories)), opened in the local emulator (type `http://services/Octoblue/` on the home page) |
| `ws://localhost:8182/`          | Gateway WebSocket (emulators, ESP32 / Wi-Fi Minitel adapters) |
| `localhost:8180`                | Gateway raw TCP ("telnet") access                     |

To publish a service on a public server, see [Deploying a service](#deploying-a-service).

## Services

| Compose service | Image target | Role |
| --------------- | ------------ | ---- |
| `minipavi`      | `gateway`    | `minipavi.php`: accepts WebSocket, telnet and Asterisk connections, calls the services |
| `emulator`      | `emulator`   | `emulminitel` web emulator |
| `webmedia`      | `webmedia`   | WebMedia page (video/sound/images next to a session) |
| `services`      | `services`   | MiniPavi's `MiniPaviAcc` (home page and directory) and `EXTcall` (bridge to third-party telnet/WS/phone servers), and the services linked or created in `services/` (e.g. `Octoblue`). The gateway reaches it at `http://services/...`. It's also published on `127.0.0.1:8083`; opening a service there redirects the browser to the local emulator, which loads that service through the gateway |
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
  typing its URL as the code on the home page, e.g. `http://services/Octoblue/`.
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

## Services built on the framework

Any folder of `services/` with a `composer.json` is a service built on
[the framework](https://github.com/remi-san/minipavi-service): the `composer` service
installs its packages, and the `services` container serves its `public/` folder at
`/<folder name>`. `services/` ignores everything this repository doesn't track, so they are
created there (see [Developing your own service](#developing-your-own-service)) or linked
there.

### Services in their own repositories

A service can live in its own repository, as Octoblue does:
[remi-san/octoblue-minitel](https://github.com/remi-san/octoblue-minitel), the Minitel version of
[octobluestudio.com](https://octobluestudio.com/). To run it in this stack, clone it next to
this repository and link it into `services/`:

```sh
git clone git@github.com:remi-san/octoblue-minitel.git ../octoblue-minitel
ln -s ../../octoblue-minitel services/Octoblue
(cd services/Octoblue && composer install)
docker compose up -d --build services   # http://localhost:8083/Octoblue/
```

The `services` container mounts this repository's parent folder, read-only, so that the link
resolves there too (set `STACK_DIR` in `.env` if this repository's folder isn't named
`minipavi-stack`). A linked service installs its own `vendor/`: the `composer` service only
installs those of the folders of `services/`. Edits to its config show up on the next
connection. On the Minitel, type `http://services/Octoblue/` on the home page.

## Developing your own service

[The framework](https://github.com/remi-san/minipavi-service) has the building blocks: XML
pages and templates, controllers, routing.

### From the skeleton

[The skeleton](https://github.com/remi-san/minipavi-service-skeleton)
(`remi-san/minipavi-service-skeleton`) is a service to start from: a home page asking for the
user's name and greeting them, with its controller, messages, container and functional test.
Create yours in `services/`, from the root of the repository:

```sh
composer create-project remi-san/minipavi-service-skeleton services/MyService --stability=dev
docker compose up -d --build services   # http://localhost:8083/MyService/ (the gateway: http://services/MyService/)
```

`--stability=dev` takes the skeleton's `main` (from Packagist).

Then, in `services/MyService/`:

| Path | Role |
|---|---|
| `public/index.php` | entry point: the framework's `KernelBuilder`, with the logger, `CONTEXT_SECRET`, and the URLs and emulator of the environment |
| `config/container.php` | the routes and controllers (PHP-DI, lazy controllers), the messages, the environment |
| `config/pages/home.xml` | the home page (`type="template"`) |
| `config/messages.xml`, `src/AppMessage.php` | the texts shown on screen, and their enum |
| `src/Controller/HomeController.php` | the home screen's logic |
| `tests/HomeTest.php` | a user's session, with the framework's `ServiceTester` (`composer test`) |

`composer lint` checks its pages, `composer cs` and `composer analyse` its code (Mago's
formatter, linter and analyzer, `mago.toml`). Rename it in `composer.json` (`name`, and the `App\`
namespace if you wish). To reach it from the Minitel, type its URL,
`http://services/MyService/`, on the home page, or make it the gateway's default service
(`MINIPAVI_DEFAULT_URL` in `.env`). The skeleton's own
repository checks it, by creating a service from it.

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

A service built on the framework can run on any server with nginx and PHP-FPM (8.4 or later,
with the `mbstring` and `xml` extensions), called by the public MiniPavi gateway. Opening it in
a browser redirects to the minipavi.fr emulator, which opens it through the minipavi.fr
gateway (the service only does that when `EMULATOR_URL` is not set, as on such a server).

`deploy/build.sh` builds a release of a service of `services/`, with Docker:

```sh
deploy/build.sh MyService         # dist/MyService.tar.gz
```

It holds `public/` (the web root), `src/`, `config/` and `vendor/`, with the framework in
`vendor/`: the server needs neither Composer nor this repository. Octoblue's repository,
[remi-san/octoblue-minitel](https://github.com/remi-san/octoblue-minitel), has a complete example: its own build script, its nginx
site (`minitel.octoblue.com`, HTTP and HTTPS without a redirect, the context's secret key in
a root-only file), and the steps to install, update and check a release.

## Tools

The framework's command line, `bin/minipavi` (`vendor/bin/minipavi` in a service), works on
pages and Videotex files (`minipavi list` lists its commands). It needs PHP 8.2 and the
framework's Composer packages (`composer install` in a service, or in a clone of the framework).

`minipavi lint` checks every page of a service, and `minipavi preview` prints the screen a
page draws (see [the framework's README](https://github.com/remi-san/minipavi-service#command-line)). In a service:

```sh
cd services/MyService && composer install
composer lint                                              # its pages, as CI does
vendor/bin/minipavi preview config/pages/home.xml          # the home page, as text
```

`minipavi vdt-offset` moves the content of a Videotex page (`.vdt`, e.g. a `<background>`) by
x columns and y rows (negative: left, up; put `--` before the arguments, or a negative
number is read as an option):

```sh
cd services/Octoblue && composer install                         # a service with .vdt files
vendor/bin/minipavi vdt-offset --preview -- background.vdt 8 -2   # the screen as text, before and after
vendor/bin/minipavi vdt-offset -- background.vdt 8 -2 moved.vdt   # writes moved.vdt (or the standard output)
```

It uses the framework's `MiniPaviService\Vdt` classes, which also draw the `<image>` elements
of pages (see [the framework's README](https://github.com/remi-san/minipavi-service#videotex-content)): the page is
played on a simulated screen rather than having its positions patched, as text also flows
from cell to cell. Characters pushed off the screen are dropped instead of wrapping onto the
next row, and the cursor is positioned again, with the current attributes, where needed.
Row 0 (the status line) is not moved.

## Useful commands

```sh
docker compose logs -f minipavi              # gateway logs
docker compose exec asterisk asterisk -rvvv  # Asterisk console
docker compose down -v                       # stop and delete logs/stats/recordings
```

## License

GPL-3.0, like MiniPavi itself.
