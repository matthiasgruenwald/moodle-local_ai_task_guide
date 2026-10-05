# local_ai_task_guide Agent Guide

This repository is the Moodle local plugin `local_ai_task_guide`. Keep this file as a
navigation layer for agents; do not copy large project documentation into it.

## Start Here

- Local plugin overview: [README.md](README.md)
- Historical repo/reference decision: [ADR 0009](docs/adr/0009-local-ai-task-guide-eigenes-repo-moo-gpt-lebende-referenz.md)

## Project

- `local_ai_task_guide` is the project. Treat this repository as the source of truth.
- `/opt/moodle` is the Moodle checkout/runtime reference on this LXC.
- Some older local docs still describe `moo-gpt` as a live reference. For agent work
  in this repo, treat that as historical context unless the user explicitly asks for it.

## Legacy Reference

`moo-gpt` is an older reference, not the current project. Use it only when a local
task explicitly needs historical behaviour or prior art that has not yet been
documented in this repo.

- Legacy PRD: [/opt/ref/moo-gpt/docs/plans/prd-local-ai-task-guide-aufgabenbot.md](/opt/ref/moo-gpt/docs/plans/prd-local-ai-task-guide-aufgabenbot.md)
- Legacy domain glossary: [/opt/ref/moo-gpt/GLOSSARY.md](/opt/ref/moo-gpt/GLOSSARY.md)
- Legacy Moodle notes: [/opt/ref/moo-gpt/docs/moodle.md](/opt/ref/moo-gpt/docs/moodle.md)

## Agent Skills

### Issue tracker

Issues are tracked in GitHub for `matthiasgruenwald/local_ai_task_guide`. See [docs/agents/issue-tracker.md](docs/agents/issue-tracker.md).

### Triage labels

Use the canonical triage labels unless the repo labels are changed later. See [docs/agents/triage-labels.md](docs/agents/triage-labels.md).

### Domain docs

This is a single-context repo. Local docs lead; legacy moo-gpt docs are secondary. See [docs/agents/domain.md](docs/agents/domain.md).

### Playwright UI checks

Use the local Playwright runbook for browser smoke tests and UI bug hunts. It defines
the isolated Moodle scope, credential handling, AI-call budget, and evidence rules:
[docs/agents/playwright.md](docs/agents/playwright.md).

## Work Rules

- Read a file before editing it.
- Before changing a function or public entry point, search for callers.
- Keep changes surgical and Moodle-native.
- Do not edit `/opt/ref/moo-gpt`; use it only as legacy reference material.
- Do not push, release, or create GitHub objects unless explicitly asked.

## Test Commands

Claude's local permissions allow Docker/Moodle test execution from this LXC. Use the
same path here when Docker access is available:

```bash
cd /opt/moodle-docker
./mdc exec -T webserver vendor/bin/phpunit \
  local/ai_task_guide/tests/local/hook_callbacks_test.php
```

Initialize PHPUnit when needed:

```bash
cd /opt/moodle-docker
./mdc exec -T webserver php admin/tool/phpunit/cli/init.php
```

Syntax-check plugin PHP through the container:

```bash
cd /opt/moodle-docker
./mdc exec -T webserver php -l local/ai_task_guide/classes/local/hook_callbacks.php
```

Before every commit, run the complete plugin gate in the Docker Moodle checkout:

```bash
cd /opt/moodle-docker
./mdc exec -T webserver local/codechecker/vendor/bin/phpcbf --standard=moodle local/ai_task_guide
./mdc exec -T webserver vendor/bin/phpunit --testsuite local_ai_task_guide_testsuite
./mdc exec -T webserver php local/codechecker/run.php local/ai_task_guide
./mdc exec -T webserver php -l local/ai_task_guide/<each-changed-php-file>.php
```

`phpcbf` auto-fixes what it can (same MoodleCS standard as the codechecker below) before
the read-only check runs, so the checker step should mostly report things it can't fix
itself. Fix test, codechecker, and syntax failures before committing. PHPUnit
deprecation notices are currently non-failing warnings; new errors or warnings from the
codechecker are not accepted.

**The codechecker step must run over the whole plugin** (`local/ai_task_guide`, not a
list of changed files) — running it only on changed files is how a real error slipped
through for four commits during the #199-#205 run (issue #207).

**The local `local/codechecker` gate is only a valid proxy for CI when its pinned
`moodlehq/moodle-cs` version matches the one `moodle-plugin-ci` resolves in
`.github/workflows/ci.yml` (currently `^3.7.0`, via `moodlehq/moodle-plugin-ci ^4`).**
A version mismatch is not cosmetic — moodle-cs 3.6.0 and 3.7.0 configure the
`Universal.OOStructures.AlphabeticExtendsImplements` sniff with different `orderby`
values (`name` vs `full`), so the two levels can flag opposite orderings as correct for
the same code (issue #207). If the local gate ever disagrees with CI again, compare
`local/codechecker/composer.json`'s `moodlehq/moodle-cs` pin against the version
`composer.json` at https://github.com/moodlehq/moodle-plugin-ci resolves for its `^4`
constraint, and re-run `composer require moodlehq/moodle-cs:^<ci-version> --update-with-all-dependencies`
inside `local/codechecker` (`php composer.phar require ...` from
`/opt/moodle-docker/local/codechecker`, after `git config --global --add safe.directory
/var/www/html/local/codechecker` if composer complains about ownership). Until that
comparison has been done, **the CI result is authoritative, not the local gate** — a
green local run with a stale moodle-cs pin proves nothing.

`.github/workflows/ci.yml` runs `moodle-plugin-ci` (phplint, phpcpd, phpmd, codechecker,
phpdoc, validate, savepoints, mustache, grunt, phpunit) on push/PR against MariaDB and
PostgreSQL — the automated equivalent of the manual checklist in
[docs/marketplace-release-requirements.md](docs/marketplace-release-requirements.md).
Behat is deliberately not wired in; the plugin already has scripted Playwright UI
checks, see [docs/agents/playwright.md](docs/agents/playwright.md).

After any change under `db/`, raise `$plugin->version` in `version.php`. Moodle caches
`db/hooks.php` and `db/services.php` and only refreshes them during a plugin upgrade,
which a version bump is what triggers. Without the bump the change ships but never takes
effect on an existing site, and nothing fails loudly — the purpose usage hook added in
issue #202 sat inactive for exactly this reason (issue #209).

After any change to `amd/src/`, rebuild the AMD bundle:

```bash
# Bind-mount required (symlink breaks ESLint config lookup); already mounted on
# this LXC until reboot.
cd /opt/moodle/local
[ ! -L ai_task_guide ] || rm ai_task_guide
mkdir -p ai_task_guide
mountpoint -q ai_task_guide || mount --bind /opt/local_ai_task_guide ai_task_guide

cd /opt/moodle
npx --yes --package=node@22 node ./node_modules/grunt/bin/grunt amd \
  --root=local/ai_task_guide
```

Do NOT run `npm audit fix` or `browserslist --update-db` — those touch Moodle's
dev deps, not the plugin build. Full details: [README.md § AMD-Build](README.md).

After rebuilding, purge Moodle's caches before any browser or Playwright test,
otherwise RequireJS keeps serving stale combo bundles (jsrev):

```bash
./mdc exec -T webserver php admin/cli/purge_caches.php
```

The relevant Claude allowlist entries are in [.claude/settings.json](.claude/settings.json)
and [.claude/settings.local.json](.claude/settings.local.json). The Bash path guard is
[.claude/hooks/bash_path_guard.py](.claude/hooks/bash_path_guard.py).
