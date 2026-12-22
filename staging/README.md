# Quantum Cat — local staging & test tools

Requires Python 3.10+ and PHP CLI 8.2+ with PDO SQLite, mbstring, fileinfo, OpenSSL and session support. All commands run from the repository root.

## Run the site locally

```sh
python3 staging/serve.py --php php --state "$HOME/qcat-staging"
# Windows: python staging\serve.py --php "C:/php/php.exe" --state "$env:USERPROFILE\qcat-staging"
```

Open `http://127.0.0.1:8765/`. `--port` changes the loopback port, `--prepare-only` only prepares the database. The state directory must be outside the repository; it holds the private database, sessions and uploads for this rehearsal only.

The launcher verifies the sanitized seed's manifest digest, copies it into the state directory, backs it up with SQLite's online backup API, runs the auth migration and the Paradox migration, then serves the app through the hardened `public/` document root. A fresh fixture contains no users: sign up through `/account/register`, then promote an admin.

## Rehearse administration

```sh
python3 staging/provision-admin.py --state <same-private-directory> <synthetic-username>
```

The command verifies the staging marker, checks the account, saves a private rollback snapshot and invalidates existing sessions for the promoted account. Sign in again, then use `/account/manage` (users, lessons, materials, receipts, payment destination) and `/admin` (Paradox event state and CSV export).

## Rebuild the public documents

After editing `qcat/views/*`, `qcat/layout.html` or the header illustration:

```sh
python3 staging/build-public.py
```

## Integrated tests

```sh
php backend/tests/test_suite.php        # 50 automated checks on a throwaway fixture copy
python3 staging/check-account.py         # full signup/login/role/expiry cycle over HTTP
python3 migrations/paradox.py --help    # event migration apply/rollback
```

## Browser evidence (optional)

With Node 18+ and Playwright Chromium installed:

```sh
node staging/browser-check.cjs <output-dir>
```

It opens the public routes at six widths, captures screenshots at 390 and 1440 px, and records layout overflow, eager-image failures, RTL, headings and script errors.

## Deployment

See `docs/DEPLOYMENT.md`. Keep the state directory private; it may contain synthetic records and session identifiers.
