"""Launch the real PHP application against a private copy of its V2.5 fixture.

Repo layout: run from anywhere; the repository root (parent of staging/) is
the application source. Requires Python 3.10+ and PHP CLI 8.2+ with PDO
SQLite, mbstring, fileinfo, OpenSSL and session support.

    python3 staging/serve.py --php php --state ~/qcat-staging [--port 8765]
"""

import argparse
import hashlib
import os
from pathlib import Path
import shutil
import sqlite3
import subprocess
import sys
import tempfile
from datetime import datetime, timezone

ROOT = Path(__file__).resolve().parents[1]
FIXTURE = ROOT / "physics_platform.db"
FIXTURE_HASH = "d5190cbe05e842b4eaa18af0c3b3904bfaadbaab00ebdb184d9c3735b3815fbb"
MARKER = ".quantum-cat-v3-staging"


def setup_state(state: Path) -> Path:
    state = state.resolve()
    if state.is_relative_to(ROOT) or ROOT.is_relative_to(state):
        raise ValueError("Use a dedicated directory outside the project for staging state.")
    state.mkdir(parents=True, exist_ok=True, mode=0o700)
    marker = state / MARKER
    if any(state.iterdir()) and not marker.is_file():
        raise ValueError("The state directory is in use. Select an empty staging directory.")
    if marker.exists() and marker.read_text(encoding="ascii") != FIXTURE_HASH:
        raise ValueError("This state belongs to a different staging fixture.")
    marker.write_text(FIXTURE_HASH, encoding="ascii")
    database = state / "staging.sqlite3"
    if not database.exists():
        if hashlib.sha256(FIXTURE.read_bytes()).hexdigest() != FIXTURE_HASH:
            raise ValueError("The supplied staging seed differs from the sanitized V2.5 fixture.")
        # Publish the clone only after the copy completes.
        with tempfile.NamedTemporaryFile(dir=state, delete=False) as clone:
            with FIXTURE.open("rb") as source:
                shutil.copyfileobj(source, clone)
        Path(clone.name).replace(database)
    for name in ("backups", "sessions", "uploads"):
        (state / name).mkdir(mode=0o700, exist_ok=True)
    return database


def backup(database: Path, state: Path) -> Path:
    stamp = datetime.now(timezone.utc).strftime("%Y%m%d-%H%M%S-%fZ")
    destination = state / "backups" / f"before-start-{stamp}.sqlite3"
    with sqlite3.connect(database.as_uri() + "?mode=ro", uri=True) as source:
        with sqlite3.connect(destination) as target:
            source.backup(target)
            if target.execute("PRAGMA integrity_check").fetchone() != ("ok",):
                raise ValueError("Backup integrity check failed.")
    return destination


def launch(args: argparse.Namespace) -> int:
    php = shutil.which(args.php)
    if not php:
        raise ValueError(f"PHP CLI is unavailable: {args.php}")
    if not 1 <= args.port <= 65535:
        raise ValueError("Port must be between 1 and 65535.")
    required = ("pdo_sqlite", "mbstring", "fileinfo", "openssl", "session")
    check = "exit(PHP_VERSION_ID >= 80200" + "".join(
        f" && extension_loaded('{module}')" for module in required
    ) + " ? 0 : 1);"
    if subprocess.run([php, "-r", check], check=False).returncode:
        raise ValueError("PHP 8.2+ CLI with " + ", ".join(required) + " is required.")
    for env_file in (ROOT / ".env", ROOT / "backend" / ".env"):
        if env_file.exists():
            raise ValueError("A project .env exists. Use a sanitized staging checkout.")
    state = args.state.resolve()
    database = setup_state(state)
    environment = os.environ.copy()
    environment.update(
        APP_ENV="staging",
        DATABASE_URL="sqlite:///" + database.as_posix(),
        UPLOAD_DIR=str(state / "uploads"),
    )
    before = backup(database, state)
    print(f"Verified pre-migration backup: {before}", flush=True)
    php_args = [php, "-d", f"session.save_path={state / 'sessions'}", "-d", "display_errors=0",
                "-d", "short_open_tag=0"]
    subprocess.run([*php_args, str(ROOT / "staging" / "migrate-auth.php")],
                   env=environment, cwd=ROOT, check=True)
    subprocess.run([sys.executable, str(ROOT / "migrations" / "paradox.py"), str(database),
                    "apply", "--backup-dir", str(state / "backups")],
                   env=environment, cwd=ROOT, check=True)
    if args.prepare_only:
        return 0
    address = f"127.0.0.1:{args.port}"
    print(f"Quantum Cat staging: http://{address}/", flush=True)
    return subprocess.run([*php_args, "-S", address, "-t", str(ROOT / "public"), str(ROOT / "router.php")],
                          env=environment, cwd=ROOT).returncode


if __name__ == "__main__":
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--php", default="php", help="Installed PHP CLI executable")
    parser.add_argument("--port", type=int, default=8765)
    parser.add_argument("--state", required=True, type=Path,
                        help="Private, dedicated directory outside project")
    parser.add_argument("--prepare-only", action="store_true", help="Prepare database without starting server")
    try:
        sys.exit(launch(parser.parse_args()))
    except (ValueError, OSError, sqlite3.Error, subprocess.CalledProcessError) as error:
        sys.exit(f"Staging setup failed: {error}")
