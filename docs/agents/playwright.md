# Playwright UI checks

Use Playwright for browser-level acceptance checks of `local_ai_task_guide`; retain
PHPUnit and codechecker for the plugin gate. The test configuration is local only:
`/opt/local_ai_task_guide/.playwright.env`. It is gitignored and must never be
printed, committed, or copied into an issue.

## Scope

- Run against the Moodle base URL configured in `.playwright.env`.
- Restrict UI changes and test data to the configured course and its two configured
  assignment activities. Do not alter any other activity, course setting, or course.
- Use the configured teacher and two student accounts only. Preserve their existing
  data; test messages are permitted within the scoped activities.
- Store screenshots and Playwright traces under `.playwright/`, not in the repo.

## AI-call budget

- Check the active student's displayed daily allowance before a live-AI scenario.
- Use the fewest calls needed; never exceed ten chat messages in a scenario.
- Set a small temporary context length when that reduces cost.
- Generate at most one summary per test run.
- Tag real requests as `@live-ai`; skip the scenario cleanly if the remaining
  allowance is insufficient. Prefer ordinary deterministic Playwright checks for
  all interactions that do not need an AI response.

## Local fallback when the tunnel is down

`BASE_URL` in `.playwright.env` points at the external cloudflared tunnel. If the
tunnel is unavailable (e.g. Cloudflare 530), run against the container port
directly instead of editing the env file:

```bash
cd tests/playwright
BASE_URL=http://127.0.0.1:8000 npx playwright test specs/deterministic.spec.ts
```

- The env loader (`helpers/env.ts`) only fills keys missing from `process.env`,
  so an exported `BASE_URL` wins over `.playwright.env`.
- Use `127.0.0.1:8000` (the moodle-docker webserver port mapping), not
  `http://localhost` (port 80): the local nginx there sends
  `X-Forwarded-Proto: https`, Moodle then computes an `https://` wwwroot and the
  login redirect dies with `ERR_CERT_AUTHORITY_INVALID` (self-signed cert).
  Direct container access stays plain http — wwwroot follows the Host header.

## UI-fork acceptance

Run the focused Playwright smoke test after the normal plugin gate. Cover:

1. Student login, launcher and Aufgabenprofil avatar in launcher/header.
2. Existing Aufgabenchat reload; empty chat shows its Opener.
3. Textarea auto-resize; Enter sends and Shift+Enter inserts a newline.
4. Immediate student message, loading state, real response in an `@live-ai` run.
5. Copy button, image/PDF attachment preview, and all existing view modes.
6. Teacher-controlled Plenumsphase hides the complete chat, including history,
   then restores it after unlock.
7. Desktop and mobile viewport screenshots for visual regressions.

## Findings

For a bug hunt, make one fix per commit. Before every commit run the complete plugin
gate from `AGENTS.md`. Record steps to reproduce, screenshot/trace path, root cause,
fix, and commit hash on the relevant issue. Do not close an issue without explicit
owner approval.
