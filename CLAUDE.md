# Email Portal — project context

HR self-service portal for client email accounts on **cPanel shared hosting**.
HR users log in, create mailboxes, activate/deactivate them, reset passwords,
change quotas, and see storage usage vs. the domain's storage limit. Daily
snapshots are the evidence for invoicing (more/less storage next invoice).

The portal runs on the **same shared hosting** as the mail (PHP + SQLite).
The developer is a software dev learning cloud/infra; explain infra trade-offs
briefly and keep code quality high.

## Stack & constraints
- PHP 8.1+, **no Composer, no framework** (shared hosting friendly). Extensions: pdo_sqlite, curl.
- SQLite at `storage/portal.sqlite`. Schema in `app/schema.sql` (idempotent, `CREATE ... IF NOT EXISTS`);
  `Db::migrate()` runs it. Schema changes must stay idempotent (no destructive migrations).
- cPanel **UAPI** over HTTPS with an API token (`Authorization: cpanel user:token`), always POST.
- UI text is **Bahasa Melayu**; code, comments and CLI output are English.

## Layout
- `public/` — the ONLY thing deployed into `public_html`. `index.php` is the front controller (`?r=route`).
- `app/` — code + `config.php` (holds the API token; outside public_html, chmod 600, gitignored).
  - `src/` — one class per file, autoloaded by filename (see `bootstrap.php`).
  - `views/` — plain PHP templates rendered via `render()` inside `layout.php`.
  - `bin/manage.php` — admin CLI (domains, HR users, demo seed). `bin/snapshot.php` — daily cron.
- `tests/run.php` — dependency-free test runner using in-memory SQLite + `FakeMailProvider`.

## Key design
- `MailProvider` interface → `CpanelClient` (real) / `FakeMailProvider` (demo/tests, `mail_driver => 'fake'`).
- `EmailService` holds all business rules. Every method takes a `Domain` that comes from the
  **logged-in HR user, never from form input**, and `requireAccount()` re-checks ownership.
- Quota rules: allocated (sum of quotas) + new quota ≤ domain max; quota can't go below used;
  unlimited accounts are excluded from allocated and shown as a warning.
  Quota-changing ops are serialised per domain with `flock` (`withDomainLock`).
- Deactivate = `suspend_login` + `suspend_incoming` + `suspend_outgoing` (everything off, data kept).
  HR cannot delete mailboxes (deliberate — the owner deletes in cPanel).
- New mailbox: default password from config `password_format` (real pattern lives ONLY in `app/config.php`,
  never in tracked files; empty = fully random),
  then `applyDefaultWebmail()` sets Roundcube as the default webmail client (failure = warning, not rollback).
- Dashboard charts are server-rendered SVG in `Charts.php` (CSS classes for colour, `<title>` for tooltips).
- Email passwords are never stored or logged; generated ones are flashed once.
- `Audit::log()` for every HR/admin action. Never put passwords in `detail`.

## Security conventions (keep these)
- Escape every dynamic value in views with `e()`.
- All POST routes go through `Csrf::verify()` in `index.php`.
- Strict CSP `default-src 'self'`: **no inline `<script>` or `style=""`** — use `public/assets/app.js`
  (e.g. progress bars use `data-pct`, set by JS).
- User-facing errors: throw `ValidationException` (safe message). cPanel errors: `CpanelException`.
  Anything else is logged and shown as a generic 500.
- Don't trust `X-Forwarded-For` (`client_ip()` uses `REMOTE_ADDR`).

## Commands
```bash
php tests/run.php                              # run tests (must pass before finishing a change)
php -S 127.0.0.1:8000 -t public                # local server
php app/bin/manage.php                         # CLI help
php app/bin/manage.php demo:seed client.com    # demo data (fake driver only)
find . -name "*.php" -exec php -l {} \;        # lint
```

## Known open items
- UAPI function/field names in `CpanelClient` (`list_pops_with_disk` fields `_diskused`, `_diskquota`,
  `suspended_login`, `suspended_incoming`; `add_pop`, `passwd_pop`, `edit_pop_quota`,
  `suspend_*`/`unsuspend_*` incl. `suspend_outgoing`, field `suspended_outgoing`;
  `Session::create_webmail_session_for_mail_user` + webmail `NVData::set default_webmail_app`) were written from memory and are **not yet verified against a real
  cPanel server**. If something breaks there, fix it in `CpanelClient` only.
- No web admin UI yet — admin tasks are CLI-only on purpose.
