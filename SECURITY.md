# Security policy

## Reporting a vulnerability

Please email the maintainer privately instead of opening a public issue.
Include reproduction steps and the affected route or file.

## Secret handling

- Real credentials belong only in `.env` (git-ignored).
- Use `.env.example` for documentation and placeholder values.
- If a secret is committed by mistake: rotate it first, then remove it from the
  working tree and history (`git filter-repo` or the GitHub secret-scanning
  flow). Deleting the file in a new commit does **not** remove it from history.

## Runtime data

`storage/` may contain personal photos, email addresses, OAuth tokens and
session cookies. It is excluded from git and denied by the web server. Back it
up only to private, encrypted storage.
