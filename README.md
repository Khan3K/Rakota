# Rakota

**Lecture photos, sorted.** Rakota turns a messy camera roll into tidy subject
folders by combining your weekly timetable with OCR and (optionally) a vision
model. Built for students who photograph slides, whiteboards and handouts all
day and never want to hunt for them again.

> Hackathon project. Plain PHP 8.2+, SQLite and vanilla JS — no framework, no
> build step, no external services required.

## Features

- **Timetable-aware sorting** — classify each photo by capture time against the
  week's classes, labs and holidays.
- **On-device OCR** — Tesseract + PDF.js run in the browser; the server can also
  read slide titles and handout text.
- **Optional AI** — plug in any OpenAI-compatible vision/text endpoint to label
  handwriting, diagrams and screenshots. Disabled by default (`AI_ENABLED=0`).
- **Semesters, folders and trash** — open a semester, drag photos between
  folders, restore from trash, export a clean PDF/ZIP.
- **Attendance and calendar** — mark attendance, review the week, download
  wallpapers.
- **Dropbox import (optional)** — OAuth2 + PKCE, no app secret stored.
- **Privacy first** — workspace-scoped sessions, hashed IPs, automatic expiry,
  CSRF protection and a strict CSP. No analytics, no third-party trackers.
- **Admin console** — usage stats, user management, AI/SMTP settings, health
  checks, backups and CSV exports.

## Requirements

- PHP **8.2+** with `pdo_sqlite`, `gd`, `mbstring`, `fileinfo`, `curl`, `zip`
- Composer 2
- A writable `storage/` directory

## Quick start

```bash
git clone https://github.com/<you>/rakota.git
cd rakota

cp .env.example .env
composer install --working-dir=app --no-dev --optimize-autoloader

# Generate your own secrets:
php -r "echo 'IP_HASH_SALT=' . bin2hex(random_bytes(32)) . PHP_EOL;"
php app/bin/make-admin-hash.php   # paste ADMIN_PASSWORD_HASH into .env

# The SQLite database and tables are created automatically on first request.
php -S 127.0.0.1:8000 router.php
```

Open <http://127.0.0.1:8000>. The sample session button loads a bundled set of
synthetic lecture slides, so you can try the sorter without uploading anything.

Admin console: <http://127.0.0.1:8000/admin> (only if `ADMIN_PASSWORD_HASH` is
set).

### Shared hosting (Apache)

Point the document root at the repository root. The bundled `.htaccess` blocks
`app/`, `storage/`, dotfiles and logs. `storage/.htaccess` denies everything as a
second layer.

## Configuration

All configuration lives in `.env` (git-ignored). See `.env.example` for the full
list.

| Key | Purpose |
| --- | --- |
| `APP_URL` | Public base URL. Used for verification links and OAuth redirects. |
| `APP_ENV` | `production` or `development`. |
| `AI_ENABLED` | Set `1` to enable the optional AI pipeline. |
| `ILMU_BASE_URL` / `ILMU_API_KEY` | OpenAI-compatible endpoint and key. |
| `ILMU_VISION_MODEL` / `ILMU_TEXT_MODEL` | Model ids for vision and text. |
| `HEALTH_KEY` | Secret for `/health?key=...`. Leave empty to disable. |
| `IP_HASH_SALT` | Salt for hashed client IPs in rate limiting. |
| `ADMIN_PASSWORD_HASH` | `password_hash()` output from `app/bin/make-admin-hash.php`. |
| `ADMIN_IP_ALLOWLIST` | Optional comma-separated IPs/CIDRs allowed to reach `/admin`. |
| `DROPBOX_APP_KEY` | Dropbox OAuth client id (PKCE, no secret). |
| `MAX_UPLOAD_MB`, `MAX_PHOTOS_PER_SESSION` | Upload limits. |
| `SESSION_RETENTION_HOURS` | How long uploaded photos are kept. |

## Project layout

```
index.php              front controller
app/bootstrap.php      config, DB, services, routes
app/routes.php         HTTP routes
app/src/               domain, services, HTTP layer
app/migrations/        ordered SQLite migrations
app/views/             PHP templates
app/seed/              synthetic demo slides + fonts
assets/                CSS, JS, fonts, icons, vendored libraries
storage/               runtime only (db, logs, sessions, exports) — never public
```

## Security notes

- Never commit `.env`, `storage/db`, `storage/sessions`, `storage/logs` or
  `storage/exports`. They are excluded by `.gitignore` and denied by Apache.
- Rotate any secret that was ever committed or shared. Nothing in this
  repository ships a real credential.
- Uploads are validated by MIME type and size, stored outside the document root,
  and served through a controller with `X-Content-Type-Options: nosniff`.
- Sessions are per-workspace, CSRF-protected and expire automatically.

## Data audit

Every file in the repository has been checked for personal data. See
[SECURITY-AUDIT.md](SECURITY-AUDIT.md) for the per-file result and run
`python3 tools/audit.py` to repeat the scan.

## License

MIT — see [LICENSE](LICENSE).
