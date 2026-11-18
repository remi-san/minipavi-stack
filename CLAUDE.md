# CLAUDE.md

## What this project is

A local MiniPavi stack, and the Minitel services built on the MiniPavi service framework.
**The framework itself** (`remi-san/minipavi-service`, namespace `MiniPaviService`: XML pages and
templates, controllers, routing, the user context, Videotex handling) **lives in its own
repository**, [remi-san/minipavi-service](https://github.com/remi-san/minipavi-service), with
its own CLAUDE.md. Its README (`vendor/remi-san/minipavi-service/README.md` in a service)
documents its API and the page XML format.

| Path | Role |
|---|---|
| `services/MiniPaviAcc/`, `services/MyService/` | Services built on the framework. They require it from its GitHub repository (`vcs`, `dev-main`), at the commit their `composer.lock` pins. |
| `skeleton/` | Service to start from (`composer create-project`, into `services/`), checked by the `Skeleton` workflow |
| `Dockerfile`, `docker-compose.yml`, `gateway/`, `web/`, `asterisk/`, `deploy/` | Local MiniPavi stack (gateway, emulator, services) and deployment |

The services, and the skeleton, are the framework's only users.

## Working with the framework

- **A new framework version** reaches the services when their lock files are updated:
  `composer update remi-san/minipavi-service` in each `services/<name>/` (or
  `docker compose run --rm composer update remi-san/minipavi-service`). Do it in a PR, with the
  changes the new version needs in the services and the skeleton, and run their checks.
- **A framework change and the services together**: change the framework in its repository
  (its own branch and PR), and try it in a service through a `path` repository pointing to a
  local clone, listed before the `vcs` one in the service's `composer.json` (see "Installing" in
  the framework's README). Don't commit that `path` repository: once the framework's PR is
  merged, update the lock files as above.
- A bug or a feature of the framework is an issue on its repository. Its open issues were
  moved there when it got one; the closed ones stay here, prefixed with `framework:`.

## Workflow for fixing an issue

Work is tracked in GitHub issues on `remi-san/minipavi-stack` (and, for the framework, on
`remi-san/minipavi-service`). For each issue:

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
   separate commits. Stage the paths you changed (`git add services skeleton ...`), not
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
- **scope**: the part touched, e.g. `minipaviacc`, `myservice`, `skeleton`, `docker`, `deploy`.
- **subject**: imperative, present tense, lowercase, no final period, about 70 characters at
  most. For example, `fix(myservice): show the last page of an article`.
- **body** (optional): why the change was made and how it differs from before, wrapped at 72
  columns.
- **footer**: `Refs #<n>` on intermediate commits, and `Closes #<n>` on the commit that
  resolves the issue (if the PR body doesn't already say it).

## Checking a change

- **Syntax**: `php -l` on every changed file
  (`git diff --name-only main -- '*.php' | xargs -n1 php -l`).
- **Services**: from each `services/<name>/`, `composer install` once, then `composer test`
  (functional tests with the framework's `ServiceTester`, `tests/`) and `composer lint` (its
  pages). The `Services` workflow runs them on PHP 8.4 and 8.5 when a service changes, its
  `composer.lock` included. Add a test for a change to what a service shows or how it reacts.
- **Skeleton**: the `Skeleton` workflow creates a service from it (`composer create-project`,
  into `services/Created`) and runs its `cs`, `analyse` (Mago), `lint` and `test`. Do the same
  locally for a change to the skeleton, then delete `services/Created`.
- **In the stack**: for anything that changes what a service shows or how it reacts, run
  `docker compose up -d --build services`. Then open <http://localhost:8081/> (MiniPaviAcc,
  code `myservice` for MyService) and go through the affected screens. Check
  `docker compose logs services` for errors.

Say in the PR which of these checks were run, and which weren't.

## Code conventions

- The services need PHP 8.4 (lazy objects). Prefer `final` and `readonly` classes, enums over
  string constants, and typed parameters and returns.
- The skeleton follows the framework's style: Mago's formatter (PER Coding Style), with
  `declare(strict_types=1)`, and its linter and analyzer (`skeleton/mago.toml`). Don't turn off
  or ignore a Mago rule to make an issue go away: fix the code.
- Document classes and methods with PHPDoc (`/** ... */`, typed `@param` / `@return`).
