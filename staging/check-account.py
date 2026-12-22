"""Real account integration checks against a fresh, local-only staging database."""
from __future__ import annotations

import argparse
from contextlib import closing
from http.cookiejar import CookieJar
import json
from pathlib import Path
import secrets
import shutil
import socket
import sqlite3
import subprocess
import sys
import tempfile
import time
from urllib.error import HTTPError, URLError
from urllib.request import Request, HTTPCookieProcessor, build_opener

HERE = Path(__file__).resolve().parent


class Browser:
    def __init__(self, origin):
        self.jar = CookieJar()
        self.client = build_opener(HTTPCookieProcessor(self.jar))
        self.origin = origin
        self.token = ""

    def request(self, path, method="GET", data=None, status=200):
        headers = {"Content-Type": "application/json", "X-CSRF-Token": self.token}
        body = json.dumps(data).encode() if data is not None else None
        try:
            response = self.client.open(Request(self.origin + path, data=body, method=method, headers=headers), timeout=8)
        except HTTPError as error:
            response = error
        with response:
            assert response.status == status, (path, response.status, status)
            if response.status == 204:
                return {}
            result = json.load(response)
            if isinstance(result, dict) and "csrf" in result:
                self.token = result["csrf"]
            return result

    def sid(self):
        return next((c.value for c in self.jar if c.name == "qcat_session"), None)


def run_checks(origin, state):
    a, b = Browser(origin), Browser(origin)
    a.request("/api/auth/csrf")
    anonymous_id = a.sid()
    username = "qa_" + secrets.token_hex(5)
    password, new = secrets.token_urlsafe(18), secrets.token_urlsafe(18)
    data = {"username": username, "password": password, "full_name": "نمونه آزمایشی"}
    a.request("/api/auth/register", "POST", data, 201)
    assert a.sid() and a.sid() != anonymous_id
    assert a.request("/api/auth/me")["username"] == username
    a.request("/api/auth/profile", "PUT", {"display_name": "نمونه"})
    assert a.request("/api/auth/me")["display_name"] == "نمونه"
    a.request("/api/admin/payments", status=403)
    b.request("/api/auth/csrf")
    b.request("/api/auth/login", "POST", {"username": username, "password": secrets.token_urlsafe(10)}, 401)
    b.request("/api/auth/login", "POST", data)
    a.request("/api/auth/change-password", "POST", {"current_password": password, "new_password": new, "confirm_password": new})
    b.request("/api/auth/me", status=401)
    a.request("/api/auth/logout", "POST", {}, 204)
    a.request("/api/auth/me", status=401)
    a.request("/api/auth/csrf")
    a.request("/api/auth/login", "POST", {"username": username, "password": new})
    assert a.request("/api/billing/info")["payments"] == []
    # Force a short idle interval in the isolated fixture without waiting 30 minutes.
    session = state / "sessions" / ("sess_" + a.sid())
    import re
    saved = session.read_bytes()
    aged, matches = re.subn(rb"(last\|i:)\d+(;)", lambda m: m[1] + b"1" + m[2], saved)
    assert matches == 1, "Expected native php session serialization"
    session.write_bytes(aged)
    a.request("/api/auth/me", status=401)
    with sqlite3.connect(state / "staging.sqlite3") as db:
        assert db.execute("SELECT COUNT(*) FROM users").fetchone() == (1,)
        assert db.execute("SELECT COUNT(*) FROM student_profiles").fetchone() == (1,)
        assert db.execute("PRAGMA integrity_check").fetchone() == ("ok",)
    print("PASS: signup, session rotation, own profile, wrong and valid login, role denial, password change, other session revocation, logout, membership, idle expiry, committed rows.")


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--php", default="php")
    args = parser.parse_args()
    if not shutil.which(args.php):
        raise SystemExit("NOT RUN: PHP CLI unavailable.")
    with tempfile.TemporaryDirectory(prefix="qcat-account-check-") as temp, closing(socket.socket()) as probe:
        probe.bind(("127.0.0.1", 0))
        port = probe.getsockname()[1]
        probe.close()
        state = Path(temp)
        origin = f"http://127.0.0.1:{port}"
        command = [sys.executable, str(HERE / "serve.py"), "--php", args.php, "--port", str(port), "--state", str(state)]
        server = subprocess.Popen(command, start_new_session=(sys.platform != "win32"), stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)
        try:
            for _ in range(120):
                if server.poll() is not None:
                    raise RuntimeError("Staging launch failed")
                try:
                    Browser(origin).request("/api/auth/csrf")
                    break
                except URLError:
                    time.sleep(0.1)
            run_checks(origin, state)
        finally:
            # The launcher spawns PHP. Terminate the owned process tree before deleting fixture data.
            if sys.platform == "win32":
                subprocess.run(["taskkill", "/pid", str(server.pid), "/t", "/f"], capture_output=True)
            else:
                import os, signal
                if server.poll() is None:
                    os.killpg(server.pid, signal.SIGTERM)
            server.wait(timeout=8)


if __name__ == "__main__":
    main()
