# CLAUDE.md

## What this project is

The main part of this repository is **the framework in `framework/`**: a PHP 8.2 library
(namespace `MiniPaviService`, package `remi-san/minipavi-service`) for writing Minitel services
behind a MiniPavi gateway. It provides XML pages and templates, controllers, routing, the user
context, and Videotex (`.vdt`) handling. Its README (`framework/README.md`) documents the API
and the page XML format. Keep the README up to date when behaviour or the XML format changes,
and the XML Schema (`framework/schema/page.xsd`) when the XML format changes.

The rest supports the framework or uses it:

| Path | Role |
|---|---|
| `services/MiniPaviAcc/`, `services/MyService/` | Services built on the framework. They use it as a Composer `path` repository, symlinked into their `vendor/`, so framework changes apply to them right away. |
| `Dockerfile`, `docker-compose.yml`, `gateway/`, `web/`, `asterisk/`, `deploy/` | Local MiniPavi stack (gateway, emulator, services) and deployment |
| `skeleton/` | Service to start from (`composer create-project`, into `services/`), checked by the `Skeleton` workflow |
| `framework/bin/minipavi` | The framework's command line (`vdt-offset`, ...), `vendor/bin/minipavi` in a service |

The services, and the skeleton, are the framework's real users. Before changing a framework API,
check how they call it (`grep -rn` in `services/*/src`, `services/*/public` and `skeleton/`),
and update them in the same branch.

## Workflow for fixing an issue

Work is tracked in GitHub issues on `remi-san/minipavi-stack`. Framework issues are prefixed with
`framework:`. For each issue:

1. **Read the issue** (`gh issue view <n>`) and the code it points to. If the proposal no longer
   matches the code, or the issue is ambiguous, say so before starting.
2. **Create a branch from an up-to-date `main`**. Never commit to `main` directly.
   ```sh
   git switch main && git pull --ff-only
   git switch -c <type>/<issue-number>-<short-slug>   # e.g. fix/1-change-page-state
   ```
   Fix one issue per branch.
3. **Make small commits** that follow the Karma convention (below). Each commit does one
   thing and leaves the code working. A refactoring, a behaviour change, and the docs update are
   separate commits.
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
- **scope**: the part touched, e.g. `framework`, `vdt`, `page`, `router`, `context`, `minipaviacc`,
  `myservice`, `docker`.
- **subject**: imperative, present tense, lowercase, no final period, about 70 characters at
  most. For example, `fix(context): fall back to the default route when it is missing`.
- **body** (optional): why the change was made and how it differs from before, wrapped at 72
  columns.
- **footer**: `Refs #<n>` on intermediate commits, and `Closes #<n>` on the commit that
  resolves the issue (if the PR body doesn't already say it). Put `BREAKING CHANGE: ...` there
  when a public framework API changes.

## Checking a change

- **Syntax**: `php -l` on every changed file
  (`git diff --name-only main -- '*.php' | xargs -n1 php -l`).
- **Formatting**: `composer cs` from `framework/` (Mago's formatter).
- **Tests and static analysis**: from `framework/`, `composer test` (PHPUnit, `tests/`) and
  `composer analyse` (Mago's linter and analyzer, `mago.toml`, failing on any issue, no
  baseline). Add or update tests for the changed
  behaviour. A fix starts with a test that fails without it. CI runs `cs`, `analyse` and
  `test` on PHP 8.2–8.5 (`.github/workflows/framework.yml`); the PR must be green.
- **Services**: from each `services/<name>/`, `composer install` once, then `composer test`
  (functional tests with `ServiceTester`, `tests/`). The `Services` workflow runs them on PHP
  8.4 and 8.5 when a service or the framework changes. Add a test for a change to what a
  service shows or how it reacts.
- **Videotex output**: `tests/Vdt` compares `offset()` with golden files. After an intended
  change to the bytes written, regenerate them with `UPDATE_GOLDEN=1 composer test`, and
  explain the change in the commit.
- **In the stack**: for anything that changes what a service shows or how it reacts, run
  `docker compose up -d --build services`. Then open <http://localhost:8081/> (MiniPaviAcc,
  code `myservice` for MyService) and go through the affected screens. Check
  `docker compose logs services` for errors.

Say in the PR which of these checks were run, and which weren't.

## Code conventions

- PHP 8.2+, PSR-4 under `framework/src/`. Prefer `final` and `readonly` classes, enums over
  string constants, and typed parameters and returns.
- The framework's style is Mago's formatter (PER Coding Style), with
  `declare(strict_types=1)`. From `framework/`, run `composer install` once, then
  `composer cs` before committing (`composer cs-fix` formats). Don't mix reformatting into a
  fix. The skeleton is checked the same way, in a service created from it (`Skeleton`
  workflow).
- Don't turn off or ignore a Mago rule to make an issue go away: fix the code. When a rule
  conflicts with a convention, or Mago's analyzer can't follow correct code, say why in
  `mago.toml`, ignoring it only in the files concerned. `framework/lint-baseline.toml` holds
  the issues known when a rule was turned on: don't add new ones to it. After fixing one,
  regenerate it (`vendor/bin/mago lint --generate-baseline`), or `composer analyse` fails.
- Document classes and methods with PHPDoc (`/** ... */`, typed `@param` / `@return`).
- Errors in page XML must give the file and line (`PageXmlException`), as they do now.
