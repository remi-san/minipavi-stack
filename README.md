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
| http://localhost:8083/Octoblue/ | Octoblue Studio service, opened in the local emulator (code `octoblue` on the home page) |
| `ws://localhost:8182/`          | Gateway WebSocket (emulators, ESP32 / Wi-Fi Minitel adapters) |
| `localhost:8180`                | Gateway raw TCP ("telnet") access                     |

To publish a service on a public server, see [Deploying a service](#deploying-a-service).

## Services

| Compose service | Image target | Role |
| --------------- | ------------ | ---- |
| `minipavi`      | `gateway`    | `minipavi.php`: accepts WebSocket, telnet and Asterisk connections, calls the services |
| `emulator`      | `emulator`   | `emulminitel` web emulator |
| `webmedia`      | `webmedia`   | WebMedia page (video/sound/images next to a session) |
| `services`      | `services`   | `MiniPaviAcc` (home page and directory), `Octoblue` (Octoblue Studio) and `EXTcall` (bridge to third-party telnet/WS/phone servers). The gateway reaches it at `http://services/...`. It's also published on `127.0.0.1:8083`; opening a service there redirects the browser to the local emulator, which loads that service through the gateway |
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

If either file is missing or is not valid XML, the screens using it show "Erreur ! Sommaire
pour revenir" on line 0, and `docker compose logs services` gives the reason, e.g. the line of
an XML error. Fix it and press *Sommaire*.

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

The comment at the top of the file lists every element and attribute; the full format is in [the framework's README](https://github.com/remi-san/minipavi-service#page-xml-format). With `<page type="template">`,
`index.xml` can also have `{{placeholders}}`, `<foreach>` loops and `<if>` conditions: the welcome page receives
`{{services}}` and `{{serviceCount}}`, so it can list the services itself. A `.vdt` background
can be drawn with any Videotex editor and dropped into the config folder.

### What's in `services/MiniPaviAcc/`

MiniPaviAcc is built on the MiniPavi service framework, [remi-san/minipavi-service](https://github.com/remi-san/minipavi-service)
(namespace `MiniPaviService`), and only holds what is specific to it (namespace `MiniPaviAcc`). Only
`public/` is reachable over HTTP, at `/MiniPaviAcc`; everything else sits beside it.

| Path | Origin |
| ---- | ------ |
| `public/index.php` | entry point: builds the pages, the directory and the controllers, and runs the framework's `ServiceRunner` |
| `src/Controller/` | `IndexController` (welcome page) and `DirectoryController` (directory, *Guide* key): the logic of the upstream `index.php`, refactored |
| `src/Directory.php`, `src/Directory/` | services that can be opened by code: `ServiceList` of `ExternalService`, and `Parser/` (`ServicesXmlParser`: `services.xml` → `ServiceList`) |
| `config/pages/index.xml` | this repo: welcome page (`type="static"`) |
| `config/pages/directory.xml` | this repo: directory page shown by the *Guide* key (`type="template"`), filled in with 4 services per page, `{{serviceCount}}`, `{{page}}` and `{{pageCount}}` |
| `config/services.xml` | this repo: services listed by the *Guide* key (directory) |
| `composer.json`, `composer.lock` | this repo: the framework, from Packagist (`dev-main`), pinned by the lock file |
| `vendor/` | installed by Composer, not committed; the framework in `vendor/remi-san/minipavi-service` |

`docker compose up` first runs a one-shot `composer` service that runs `composer install` in
this folder, so `vendor/` appears locally and is what the container uses. A new version of the
framework comes with `composer update remi-san/minipavi-service` (see CLAUDE.md for working on
both at once, through a local clone).

The build checks the checksum of the upstream `index.php`, so bumping `MINIPAVI_VERSION`
fails loudly until the controllers are re-synced.

The framework requires MiniPaviCli from Packagist as `ludosevilla/minipavi-cli`, the official
package ([ludosevilla/minipaviCli](https://github.com/ludosevilla/minipaviCli)): `^1.1.1`,
with `composer.lock` pinning the release. The framework doesn't use its global `VDT_*`,
`PRO_*` and `MSK_*` constants, which are only defined once `MiniPaviCli` is loaded: it has its
own (`Vdt\Videotex`, `Vdt\Protocol`, `FunctionKey`). To move to the latest 1.x release:

```sh
docker compose run --rm composer update
docker compose up -d --build services
```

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

### Octoblue

`services/Octoblue/` is the Minitel version of [octobluestudio.com](https://octobluestudio.com/),
built on the framework (namespace `Octoblue`): a home menu (who we are, games, team, news,
social links), the list of games, and a page per game (story, concept, mechanics, technical
sheet). Open it at <http://localhost:8083/Octoblue/>, or type `octoblue` on the home page.

| Path | What |
| ---- | ---- |
| `config/pages/home.xml`, `games.xml` | the two menus (static pages); their choices are mapped to screens in `public/index.php` |
| `config/pages/article.xml` | template of the text screens: 16 lines of 38 characters per page, *Suite* / *Retour* to change page, *Sommaire* to go back |
| `config/articles/*.xml` | the text screens, one per file, whose route is the file name; the format is documented in `about.xml` |
| `src/Controller/` | `MenuController` (a typed number opens a screen) and `ArticleController` (paged article) |
| `src/Article/` | `Article` (text cut into lines and pages) and its parser |

Like MiniPaviAcc, the folder is mounted into the `services` container: edits to its config
show up on the next connection.

Any folder of `services/` with a `composer.json` is a service built on the framework: the
`composer` service installs its packages, and the `services` image serves its `public/`
folder at `/<folder name>`.

## Developing your own service

[The framework](https://github.com/remi-san/minipavi-service) has the building blocks MiniPaviAcc is made of: XML pages
and templates, controllers, routing.

### From the skeleton

[The skeleton](https://github.com/remi-san/minipavi-service-skeleton)
(`remi-san/minipavi-service-skeleton`) is a service to start from: a home page asking for the
user's name and greeting them, with its controller, messages, container and functional test.
Create yours in `services/`, from the root of the repository:

```sh
composer create-project remi-san/minipavi-service-skeleton services/MyService --stability=dev
docker compose up -d --build services   # http://localhost:8083/MyService/ (the gateway: http://services/MyService/)
```

Until the skeleton is on Packagist, add this to `composer create-project`:
`--repository='{"type": "vcs", "url": "https://github.com/remi-san/minipavi-service-skeleton"}'`.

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
namespace if you wish). To reach it from the Minitel, add it to
`services/MiniPaviAcc/config/services.xml` (code and URL `http://services/MyService/`), or
make it the gateway's default service (`MINIPAVI_DEFAULT_URL` in `.env`). The skeleton's own
repository checks it, by creating a service from it.

### On the host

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

## Deploying a service

A service built on the framework can run on any server with nginx and PHP-FPM, called by the
public MiniPavi gateway: e.g. Octoblue at `minitel.octoblue.com`. Opening it in a browser
redirects to the minipavi.fr emulator, which opens it through the minipavi.fr gateway (the
service only does that when `EMULATOR_URL` is not set, as on such a server).

1. **Build** a release here, with Docker:

   ```sh
   deploy/build.sh Octoblue          # dist/Octoblue.tar.gz
   ```

   It holds `public/` (the web root), `src/`, `config/` and `vendor/`, with the framework in
   `vendor/`: the server needs neither Composer nor this repository.

2. **Server requirements:** PHP-FPM 8.4 or later with the `mbstring` and `xml` extensions
   (e.g. `apt install php8.4-fpm php8.4-mbstring php8.4-xml`): the services' controllers are
   lazy objects, a PHP 8.4 feature. And a DNS record for
   `minitel.octoblue.com` pointing to the server.

3. **Install** the release in its own folder, and point `current` at it:

   ```sh
   scp dist/Octoblue.tar.gz server:/tmp/
   ssh server
   release=/var/www/minitel.octoblue.com/releases/$(date +%Y%m%d%H%M%S)
   sudo mkdir -p "$release" && sudo tar xzf /tmp/Octoblue.tar.gz -C "$release"
   sudo ln -sfn "$release" /var/www/minitel.octoblue.com/current
   ```

   To update, install the new release the same way; to roll back, point `current` at the
   previous one. The files only need to be readable by PHP-FPM's user (e.g. `www-data`).

4. **nginx:** get a certificate, then add the site from
   [`deploy/nginx/minitel.octoblue.com.conf`](deploy/nginx/minitel.octoblue.com.conf)
   (check `fastcgi_pass` against your PHP-FPM socket):

   ```sh
   sudo certbot certonly --nginx -d minitel.octoblue.com
   sudo cp minitel.octoblue.com.conf /etc/nginx/sites-available/
   sudo ln -s ../sites-available/minitel.octoblue.com.conf /etc/nginx/sites-enabled/
   sudo nginx -t && sudo systemctl reload nginx
   ```

   The site answers on HTTP and HTTPS, without redirecting HTTP to HTTPS: the gateway POSTs to
   the service, and a redirect would turn its POST into a GET. Only `public/index.php` runs;
   nothing else of the release is served.

   The service signs the context it sends to the gateway with a secret key, so that it can't
   be forged. Keep the key out of the repository, in a file only root reads, included next to
   the other `fastcgi_param`s (`include /etc/nginx/minitel-secret.conf;`). Without it, the
   context isn't signed, and the service logs a warning on each request:

   ```sh
   echo "fastcgi_param CONTEXT_SECRET $(openssl rand -base64 32);" | sudo tee /etc/nginx/minitel-secret.conf
   sudo chmod 600 /etc/nginx/minitel-secret.conf
   ```

   nginx terminates TLS itself here, so the service knows when a request came over HTTPS. If
   another reverse proxy terminates TLS in front of it, tell the service, with a
   `fastcgi_param` next to the others: its public URL, or the proxy to trust for
   `X-Forwarded-Proto`:

   ```nginx
   fastcgi_param SERVICE_URL https://minitel.octoblue.com;
   # or: fastcgi_param TRUSTED_PROXIES 10.0.0.1;
   ```

5. **Check** it: a browser opening <https://minitel.octoblue.com/> lands on the minipavi.fr
   emulator with the service, and the gateway's first request gets a page:

   ```sh
   curl -s -A MiniPAVI -H 'Content-Type: application/json' \
     --data '{"PAVI":{"version":"1.6","uniqueId":"1","remoteAddr":"test","typesocket":"websocket","versionminitel":"???","content":[],"context":"","fctn":"CNX"}}' \
     https://minitel.octoblue.com/ | head -c 200
   ```

Users reach the service with the link <https://minitel.octoblue.com/>, or by typing
`https://minitel.octoblue.com/` as the code on the minipavi.fr home page (which accepts
URLs). PHP errors go to PHP-FPM's log; nginx logs to
`/var/log/nginx/minitel.octoblue.com.*.log`.

## Tools

The framework's command line, `bin/minipavi` (`vendor/bin/minipavi` in a service), works on
pages and Videotex files (`minipavi list` lists its commands). It needs PHP 8.2 and the
framework's Composer packages (`composer install` in a service, or in a clone of the framework).

`minipavi lint` checks every page of a service, and `minipavi preview` prints the screen a
page draws (see [the framework's README](https://github.com/remi-san/minipavi-service#command-line)). In a service:

```sh
cd services/Octoblue && composer install
composer lint                                              # its pages, as CI does
vendor/bin/minipavi preview config/pages/home.xml          # the home page, as text
```

`minipavi vdt-offset` moves the content of a Videotex page (`.vdt`, e.g. a `<background>`) by
x columns and y rows (negative: left, up; put `--` before the arguments, or a negative
number is read as an option):

```sh
cd services/Octoblue && composer install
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
