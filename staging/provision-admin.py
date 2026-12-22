"""Promote an existing synthetic staging account through the local operator CLI."""

import argparse
from contextlib import closing
from pathlib import Path
import sqlite3
import sys

from serve import ROOT, FIXTURE_HASH, MARKER, backup


def provision(state: Path, username: str) -> None:
    state = state.resolve(strict=True)
    marker = state / MARKER
    if state.is_relative_to(ROOT) or not marker.is_file() or marker.read_text("ascii") != FIXTURE_HASH:
        raise ValueError("Use a private state directory created by the staging launcher.")
    database = (state / "staging.sqlite3").resolve(strict=True)
    if database.parent != state:
        raise ValueError("The staging database must be inside its own state directory.")
    with closing(sqlite3.connect(database.as_uri() + "?mode=rw", uri=True)) as conn:
        conn.execute("BEGIN IMMEDIATE")
        user = conn.execute(
            "SELECT id,role,is_active,auth_revision FROM users WHERE username = ?", (username,),
        ).fetchone()
        if not user or not user[2]:
            raise ValueError("No active staging account matches that username.")
        if user[1] == "admin":
            print("Account already has the staging administrator role.")
            return
        if user[1] != "student":
            raise ValueError("Select an active synthetic student account created for this rehearsal.")
        snapshot = backup(database, state)
        conn.execute("UPDATE users SET role='admin',auth_revision=auth_revision+1,"
                     "updated_at=CURRENT_TIMESTAMP WHERE id=?", (user[0],))
        conn.commit()
        print(f"Staging role granted. Sign in again. Private rollback copy: {snapshot}")


if __name__ == "__main__":
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--state", required=True, type=Path)
    parser.add_argument("username", help="Username of the synthetic staging account")
    args = parser.parse_args()
    try:
        provision(args.state, args.username)
    except (ValueError, OSError, sqlite3.Error) as error:
        sys.exit(f"Staging provisioning failed: {error}")
