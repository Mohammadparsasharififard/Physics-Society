"""Offline, backup-first migration of a specific SQLite database. No default database."""
import argparse
import os
import sqlite3
from contextlib import closing
from datetime import datetime, timezone
from pathlib import Path
from uuid import uuid4

TABLES = ("qcat_paradox_event", "qcat_paradox_entries", "qcat_paradox_limits", "qcat_paradox_audit")


def migrate(database, operation, backup_dir, allow_nonempty=False):
    dbfile = database.resolve(strict=True)
    private = backup_dir.resolve()
    public = (Path(__file__).resolve().parents[1] / "source").resolve()
    if dbfile.is_relative_to(public) or private.is_relative_to(public):
        raise ValueError("Use a private database and backup directory outside code/source.")
    private.mkdir(mode=0o700, parents=True, exist_ok=True)
    uri = dbfile.as_uri()
    with closing(sqlite3.connect(uri + "?mode=rw", uri=True, timeout=15)) as db:
        db.execute("PRAGMA foreign_keys=ON")
        db.execute("BEGIN IMMEDIATE")
        existing = {r[0] for r in db.execute("SELECT name FROM sqlite_master WHERE type='table'")}
        if not {"users", "grades", "student_profiles"} <= existing:
            raise ValueError("The target is missing the original Quantum Cat account schema.")
        found = existing.intersection(TABLES)
        if found and found != set(TABLES):
            raise ValueError("Partial event schema found. Inspect the target before recovery.")
        if (operation == "apply" and found) or (operation == "rollback" and not found):
            return "Already in requested state."
        if operation == "rollback" and not allow_nonempty:
            if any(db.execute(f"SELECT 1 FROM {table} LIMIT 1").fetchone() for table in TABLES[1:]):
                raise ValueError("Event history exists. Archive first and explicitly confirm --allow-nonempty.")
        stamp = datetime.now(timezone.utc).strftime("%Y%m%dT%H%M%SZ")
        backup = private / f"paradox-pre-{operation}-{stamp}-{uuid4().hex}.sqlite"
        fd = os.open(backup, os.O_RDWR | os.O_CREAT | os.O_EXCL, 0o600)
        os.close(fd)
        with closing(sqlite3.connect(uri + "?mode=ro", uri=True)) as snapshot:
            with closing(sqlite3.connect(backup)) as destination:
                snapshot.backup(destination)
                if destination.execute("PRAGMA integrity_check").fetchone() != ("ok",):
                    raise ValueError("Backup verification failed.")
        if operation == "apply":
            for statement in Path(__file__).with_suffix(".sql").read_text(encoding="utf-8").split(";"):
                if statement.strip():
                    db.execute(statement)
        else:
            for table in reversed(TABLES):
                db.execute(f"DROP TABLE {table}")
        db.commit()
    return f"{operation} complete. Verified private rollback snapshot: {backup}"


if __name__ == "__main__":
    cli = argparse.ArgumentParser(description=__doc__)
    cli.add_argument("database", type=Path)
    cli.add_argument("operation", choices=("apply", "rollback"))
    cli.add_argument("--backup-dir", type=Path, required=True)
    cli.add_argument("--allow-nonempty", action="store_true")
    opts = cli.parse_args()
    print(migrate(opts.database, opts.operation, opts.backup_dir, opts.allow_nonempty))
