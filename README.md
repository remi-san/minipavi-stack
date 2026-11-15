# minipavi-stack

Docker setup to run the whole [MiniPavi](https://github.com/ludosevilla/minipavi) Minitel
stack locally: gateway, browser emulator, WebMedia, home services and, optionally, an
Asterisk server with the V23 softmodem for real Minitels.

## Quick start

```sh
cp .env.example .env
docker compose up -d --build
```

Open the emulator at <http://localhost:8081/>, which shows the local MiniPaviAcc home page.

| URL / port                      | What                                                   |
| ------------------------------- | ------------------------------------------------------ |
| http://localhost:8081/          | Minitel emulator, connected to the local gateway       |
| http://localhost:8080/          | VisuWeb: live sessions, recordings, stats (`minipavi` / `minipavi`) |
| http://localhost:8082/          | WebMedia page (enter the PIN shown on the Minitel)     |
| http://localhost:8083/MiniPaviAcc/ | Local home service, opened in the local emulator (also `/EXTcall/?cid=retrocampus`, etc.) |
| `ws://localhost:8182/`          | Gateway WebSocket (emulators, ESP32 / Wi-Fi Minitel adapters) |
| `localhost:8180`                | Gateway raw TCP ("telnet") access                     |

## Services

| Compose service | Image target | Role |
| --------------- | ------------ | ---- |
| `minipavi`      | `gateway`    | `minipavi.php`: accepts WebSocket, telnet and Asterisk connections, calls the services |
| `emulator`      | `emulator`   | `emulminitel` web emulator |
| `webmedia`      | `webmedia`   | WebMedia page (video/sound/images next to a session) |
| `services`      | `services`   | `MiniPaviAcc` (home page and directory) and `EXTcall` (bridge to third-party telnet/WS/phone servers). The gateway reaches it at `http://services/...`. It's also published on `127.0.0.1:8083`; opening a service there redirects the browser to the local emulator, which loads that service through the gateway |
| `asterisk`      | `asterisk`   | Asterisk 22 + spandsp + `app_softmodemminipavi` (profile `asterisk`) |

All images are targets of the single `Dockerfile` and share one download of the
upstream release, pinned by `MINIPAVI_VERSION` (default `1.6.1`). The entrypoints write
each component's config from environment variables at startup (see `.env.example`).

The home directory lives in `services/MiniPaviAcc/config/services.xml`. Third-party servers
go through the local EXTcall, and the minipavi.fr services (chat, weather, SNCF) are reached
on the internet.

## Customizing the welcome screen

The welcome screen is described by `services/MiniPaviAcc/config/pages/index.xml` (root element
`<page type="static">`), which reproduces the stock screen by default. The services listed by the *Guide*
key are in `config/services.xml` (root element `<services>`, one `<service>` per entry). The
whole `services/MiniPaviAcc/` folder (config, PHP code and `vendor/`) is mounted into the `services`
container, so changes show up on the next connection (or press *Répétition* in the emulator).
No rebuild is needed.

If either file is missing or is not valid XML, the Minitel shows "Service d'accueil
indisponible", and `docker compose logs services` gives the reason, e.g. the line of an XML
error. Fix it and press *Répétition*.

```xml
<page type="static">
  <background>accueil.vdt</background>  <!-- optional full-screen Videotex page from this folder -->
  <text row="2" align="center" color="magenta" size="double">MON MINITEL</text>
  <line row="5" char="bottom" color="blue"/>
  <text row="12">Code du service :</text>
  <input row="13" lines="2"/>
  <key row="19" col="29">Envoi</key>
  <endkey/>
</page>
```

The comment at the top of the file documents every element and attribute. With `<page type="template">`,
`index.xml` can also have `{{placeholders}}`, `<foreach>` loops and `<if>` conditions: the welcome page receives
`{{services}}` and `{{serviceCount}}`, so it can list the services itself. A `.vdt` background
can be drawn with any Videotex editor and dropped into the config folder.

### What's in `services/MiniPaviAcc/`

MiniPaviAcc is served from this folder alone. Only `public/` is reachable over HTTP, at
`/MiniPaviAcc`; everything else sits beside it.

| Path | Origin |
| ---- | ------ |
| `public/index.php` | entry point: runs `MiniPaviService\Service` |
| `src/Service.php` | upstream `index.php` logic, moved into a class with a single public `run()`, and patched: welcome and directory screens from `config/pages/`, services from `services.xml`, local browser redirect, visible config errors |
| `src/*.php`, `src/Page/`, `src/Directory/` | this repo: `MiniPaviService` classes, autoloaded by Composer: `Page`; in `Page/`: `StaticPage`, `TemplatePage` (with `Template/`: placeholders, `<foreach>`, `<if>`), `Input`, `Display/` (`Display` and its elements) and `Parser/` (`PageXmlParser`: page XML → `StaticPage` or `TemplatePage`, sharing `ElementFactory`); in `Directory/`: `ServiceList` of `ExternalService`, and `Parser/` (`ServicesXmlParser`: `services.xml` → `ServiceList`) |
| `config/pages/index.xml` | this repo: welcome page (`type="static"`) |
| `config/pages/directory.xml` | this repo: directory page shown by the *Guide* key (`type="template"`), filled in with 4 services per page, `{{serviceCount}}`, `{{page}}` and `{{pageCount}}` |
| `config/services.xml` | this repo: services listed by the *Guide* key (directory) |
| `composer.json`, `composer.lock` | this repo: `main` of the [remi-san/minipaviCli](https://github.com/remi-san/minipaviCli) fork, locked to a commit |
| `vendor/` | installed by Composer, not committed |

`docker compose up` first runs a one-shot `composer` service that runs `composer install` in
this folder, so `vendor/` appears locally and is what the container uses.

The build checks the checksum of the upstream `index.php`, so
bumping `MINIPAVI_VERSION` fails loudly until the copy is re-synced.

The package keeps its upstream name, `ludosevilla/minipavi-cli`, but comes from the fork,
declared as a `vcs` repository in `composer.json` (the package isn't on Packagist). The fork
has no tags, so `composer.json` requires `dev-main` and `composer.lock` pins the commit. To
move to the fork's latest `main`:

```sh
docker compose run --rm composer update
docker compose up -d --build services
```

To pin a release instead, push a tag to the fork (e.g. `git tag 1.1.2 && git push --tags`) and
require that version.

### EXTcall

EXTcall is the upstream folder, unmodified: its own bundled `MiniPaviCli.php` and its
`extcall.conf`, including its connect key (`Key123456`). The gateway accepts that key
in addition to `MINIPAVI_CONNECT_KEY`. To open a browser request in the local emulator rather
than minipavi.fr's, Apache routes browser requests for `/EXTcall/` (those without the
`MiniPAVI` user agent) to `services/browser-redirect.php`; the gateway's requests still reach
EXTcall itself.

## Fixes to upstream

`gateway/patches/*.patch` are fixes to bugs in the upstream sources, applied at build time.
Each one explains the bug at the top of its file. The build fails if a patch no longer applies,
e.g. after a `MINIPAVI_VERSION` bump that fixes or changes the code.

| Patch | Fixes |
| ----- | ----- |
| `wsconnect-handshake-frames.patch` | WebSocket servers that send data right after the handshake (e.g. EXTcall's `hacker`) stay on "Veuillez patienter": the gateway discarded the frames that arrived in the same packet as the handshake response |

## Developing your own service

Run your service on the host, e.g. `php -S 0.0.0.0:8000`, and point the gateway at it:

```sh
MINIPAVI_DEFAULT_URL=http://host.docker.internal:8000/   # in .env
docker compose up -d minipavi
```

To keep the home page instead, add an entry to `services/MiniPaviAcc/config/services.xml`;
it is picked up without a rebuild.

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

## Useful commands

```sh
docker compose logs -f minipavi              # gateway logs
docker compose exec asterisk asterisk -rvvv  # Asterisk console
docker compose down -v                       # stop and delete logs/stats/recordings
```

## License

GPL-3.0, like MiniPavi itself.
