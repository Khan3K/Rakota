# Security & personal-data audit

Rakota is published without any user data. This document records what was
checked; you can repeat the scan with `python3 tools/audit.py`.

## Result

- Tracked files: **246**
- Files containing user data: **0**
- Uploaded images, session files, databases, Dropbox logs, exported PDFs: **0**
- Personal-data pattern matches: **3 false positives** (font glyph data, an
  HTML placeholder and a JSZip constant)

## What was checked

| Area | Result |
|---|---|
| 40 demo slides in `app/seed/sample/` | Synthetic GD-generated slides; no people, names or EXIF |
| 11 icons + logo | Brand graphics only |
| Every `.php`, `.js`, `.sql`, `.json`, `.md`, `.css` file | No emails, phones, IC/matric numbers or home paths |
| Fonts, WASM, gzip data | No user data |
| Git history | Only application code and demo assets |
| `storage/` | Empty except `.gitkeep` |

## Runtime data policy

`storage/db`, `storage/logs`, `storage/sessions`, `storage/exports` and
`storage/tmp` are git-ignored and denied by the web server. Uploaded photos,
session cookies, databases and Dropbox logs are created there at runtime and
must never be committed. A pre-commit hook enforces this.

`app/vendor/` is also excluded; install it with
`composer install --working-dir=app --no-dev`.
