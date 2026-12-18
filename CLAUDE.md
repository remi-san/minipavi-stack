# CLAUDE.md

## What this project is

A local [MiniPavi](https://github.com/ludosevilla/minipavi) stack, in Docker: the gateway, the
browser emulator, WebMedia, MiniPavi's own services (MiniPaviAcc, the home page, and EXTcall,
unmodified from the upstream release) and, optionally, Asterisk with the V23 softmodem.

| Path | Role |
|---|---|
| `Dockerfile`, `docker-compose.yml`, `gateway/`, `web/`, `asterisk/` | The stack: one Dockerfile, one target per image, from one download of the upstream release (`MINIPAVI_VERSION`); `gateway/patches/` fixes upstream bugs at build time |
| `services/browser-redirect.php` | Opens browser requests to MiniPaviAcc, EXTcall and your own services in the local emulator |
| `services/local-services.sh`, `services/local-services.php` | Entrypoint of the `services` image: proxies `http://services/<code>/` to each service of `config/local-services.xml`, and lists them in MiniPaviAcc's directory |
| `.github/workflows/ci.yml`, `.github/scripts/` | CI: shell scripts, Compose file, and the stack built, started and reached through the gateway (not Asterisk) |
| `config/local-services.example.xml` | Example of `config/local-services.xml` (git-ignored): your own services' codes, descriptions and URLs |

Your own services run in their own Docker stacks, from their own repositories, joined to this
stack's `minipavi` network. Their work happens there; this repository only proxies to them.

## Workflow for fixing an issue

Work is tracked in GitHub issues on `remi-san/minipavi-stack`. For each issue:

1. **Read the issue** (`gh issue view <n>`) and the code it points to. If the proposal no longer
   matches the code, or the issue is ambiguous, say so before starting.
2. **Create a branch from an up-to-date `main`**. Never commit to `main` directly.
   ```sh
   git switch main && git pull --ff-only
   git switch -c <type>/<issue-number>-<short-slug>   # e.g. fix/1-change-page-state
   ```
   Fix one issue per branch, and open its PR against `main`: don't stack a PR on another PR's
   branch (branches aren't deleted on merge, so GitHub doesn't retarget it, and it would be
   merged into a dead branch).
3. **Make small commits** that follow the Karma convention (below). Each commit does one
   thing and leaves the code working. A refactoring, a behaviour change, and the docs update are
   separate commits. Stage the paths you changed (`git add Dockerfile ...`), not
   `git add -A`: `.claude/` is untracked, and may hold other sessions' worktrees.
4. **Verify** before pushing (see [Checking a change](#checking-a-change)).
5. **Push and open a PR** against `main`:
   ```sh
   git push -u origin HEAD
   gh pr create --base main --title "<karma-style title>" --body "..."
   ```
   The PR body states what changed and why, how it was checked, and any follow-up. It ends with
   `Closes #<n>`. Don't merge the PR: the user reviews and merges it.

## Commit messages: Karma convention

```
<type>(<scope>): <subject>

<body>

<footer>
```

- **type**:
  - `feat`: new feature
  - `fix`: bug fix
  - `docs`: documentation only
  - `style`: formatting, no code change
  - `refactor`: neither a fix nor a feature
  - `perf`: performance
  - `test`: tests
  - `chore`: build, tooling, dependencies
- **scope**: the part touched, e.g. `gateway`, `docker`, `asterisk`, `services`.
- **subject**: imperative, present tense, lowercase, no final period, about 70 characters at
  most. For example, `fix(gateway): keep the frames sent with the handshake`.
- **body** (optional): why the change was made and how it differs from before, wrapped at 72
  columns.
- **footer**: `Refs #<n>` on intermediate commits, and `Closes #<n>` on the commit that
  resolves the issue (if the PR body doesn't already say it).

## Checking a change

- **Build and run**: `docker compose up -d --build`, then `docker compose ps` (every service
  running) and `docker compose logs <service>` for errors. A `MINIPAVI_VERSION` bump must
  still apply `gateway/patches/` and pass the Dockerfile's checks on the upstream files.
- **In the emulator**: for anything a user sees, open <http://localhost:8081/> and go through
  the affected screens: MiniPaviAcc's home page and directory (*Guide*), EXTcall
  (<http://localhost:8083/EXTcall/?cid=retrocampus>), and a service of
  `config/local-services.xml` (type its code on the home page, and find it in the directory).
- **Shell scripts**: `sh -n` on every changed one.

CI runs the shell, Compose and stack checks on every PR (not Asterisk's build, nor the
emulator screens). Say in the PR which of these checks were run, and which weren't.

## Conventions

- Upstream files stay unmodified: a fix to an upstream bug is a patch in `gateway/patches/`,
  explained at its top; configuration comes from environment variables, written by the
  entrypoints at startup.
- Comment what each Dockerfile step and Compose setting is for.
