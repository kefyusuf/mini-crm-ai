"""Run a fresh demo environment, authenticated workflow and restore drill.

Only assets belonging to a unique project created here are removed. No access
to the development stack or cloud services.
"""
from __future__ import annotations

import base64
import http.cookiejar
import json
import os
from pathlib import Path
import secrets
import socket
import subprocess
import tempfile
import time
import urllib.error
import urllib.parse
import urllib.request
import uuid

ROOT = Path(__file__).resolve().parents[2]


def main() -> None:
    project = f"mini-crm-ai-demo-{uuid.uuid4().hex[:10]}"
    with socket.socket() as listener:
        listener.bind(("127.0.0.1", 0))
        port = listener.getsockname()[1]
    password = secrets.token_urlsafe(24)
    env = {key: value for key, value in os.environ.items()
           if not key.startswith(("COMPOSE_", "DEMO_"))}
    env.update(DEMO_APP_KEY="base64:" + base64.b64encode(secrets.token_bytes(32)).decode(),
               DEMO_DB_PASSWORD=secrets.token_urlsafe(24), DEMO_PASSWORD=password,
               DEMO_PORT=str(port))
    with tempfile.TemporaryDirectory(prefix=project) as scratch:
        envfile = Path(scratch) / ".env"
        envfile.write_text("", encoding="utf-8")
        command = ["docker", "compose", "--project-name", project, "--env-file", str(envfile),
                   "-f", str(ROOT / "compose.demo.yaml")]

        def compose(*args: str, input: str | None = None, timeout: int = 180) -> str:
            result = subprocess.run([*command, *args], cwd=ROOT, env=env, input=input,
                                    text=True, capture_output=True, timeout=timeout)
            if result.returncode:
                # Never echo complete environments, HTTP bodies or credentials.
                detail = (result.stderr + result.stdout)[-5000:]
                for secret in (password, env["DEMO_DB_PASSWORD"], env["DEMO_APP_KEY"]):
                    detail = detail.replace(secret, "[redacted]")
                raise RuntimeError(f"Compose {args[0]} failed: {detail}")
            return result.stdout

        try:
            print(f"Building isolated demo ({project})", flush=True)
            compose("build", timeout=900)
            compose("up", "-d", "--wait", "db", "redis", "app")
            compose("exec", "-T", "app", "php", "artisan", "migrate", "--force")
            compose("exec", "-T", "app", "php", "artisan", "crm:seed-demo")
            compose("up", "-d", "--wait", "web", "worker", "scheduler")
            jar = http.cookiejar.CookieJar()
            browser = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(jar))
            origin = f"http://127.0.0.1:{port}"

            def request(path: str, payload: dict | None = None, *, expected: int = 200, csrf: bool = True):
                headers = {"Accept": "application/json", "Origin": origin}
                data = None
                if payload is not None:
                    data = json.dumps(payload).encode()
                    headers["Content-Type"] = "application/json"
                    if csrf:
                        headers["X-XSRF-TOKEN"] = next((urllib.parse.unquote(cookie.value)
                            for cookie in jar if cookie.name == "XSRF-TOKEN"), "")
                req = urllib.request.Request(origin + path, data=data, headers=headers)
                try:
                    response = browser.open(req, timeout=15)
                except urllib.error.HTTPError as error:
                    response = error
                with response:
                    assert response.status == expected, f"{path}: expected {expected}, got {response.status}"
                    raw = response.read()
                    return json.loads(raw) if raw and response.headers.get_content_type() == "application/json" else raw

            assert b'<div id="root">' in request("/"), "Built React entry point missing"
            request("/api/me", expected=401)
            request("/api/ready")
            request("/login", {"email": "operator@example.test", "password": password}, expected=419, csrf=False)
            request("/sanctum/csrf-cookie", expected=204)
            request("/login", {"email": "operator@example.test", "password": password})
            assert request("/api/me")["data"]["email"] == "operator@example.test"
            request("/api/customers", {"name": "Workflow Fixture", "email": "workflow@example.test"}, expected=201)
            customers = request("/api/customers?search=Workflow")
            assert customers["meta"]["total"] == 1
            customer_id = customers["data"][0]["id"]
            ticket = request("/api/tickets", {"customer_id": customer_id, "subject": "Synthetic export issue",
                "description": "The synthetic export fails for this demo.", "priority": "high"}, expected=201)["data"]
            ticket_id = ticket["id"]
            intent = {"request_key": str(uuid.uuid4())}
            analysis = request(f"/api/tickets/{ticket_id}/analyses", intent, expected=202)["data"]
            deadline = time.monotonic() + 45
            while time.monotonic() < deadline:
                result = request(f"/api/tickets/{ticket_id}/analyses/{analysis['id']}")["data"]
                if result["status"] in ("completed", "failed"):
                    break
                time.sleep(0.5)
            assert result["status"] == "completed", "Analysis did not complete"
            assert "Synthetic" in result["summary"]
            assert result["provenance"]["kind"] == "synthetic"
            replay = request(f"/api/tickets/{ticket_id}/analyses", intent, expected=202)["data"]
            assert replay["id"] == analysis["id"], "Completed intent was submitted again"
            assert request(f"/api/tickets/{ticket_id}")["data"] == ticket, "Analysis mutated the ticket"
            print("PASS: built UI, 401/419, CSRF login, customer search, ticket and queued synthetic analysis; ticket unchanged", flush=True)

            backup = compose("exec", "-T", "db", "pg_dump", "-U", "demo", "-d", "demo", "--no-owner", "--no-acl")
            compose("exec", "-T", "db", "createdb", "-U", "demo", "restored")
            compose("exec", "-T", "db", "psql", "-v", "ON_ERROR_STOP=1", "-U", "demo", "-d", "restored", input=backup)
            for database in ("demo", "restored"):
                counts = compose("exec", "-T", "db", "psql", "-At", "-U", "demo", "-d", database, "-c",
                    "SELECT (SELECT count(*) FROM users), (SELECT count(*) FROM customers), (SELECT count(*) FROM tickets), (SELECT count(*) FROM ai_analyses)").strip()
                assert counts == "1|4|4|1", f"Unexpected restored counts in {database}"
            restored = compose("exec", "-T", "db", "psql", "-At", "-U", "demo", "-d", "restored", "-c",
                "SELECT status || '|' || suggested_priority FROM ai_analyses").strip()
            assert restored == "completed|normal"
            print("PASS: PostgreSQL backup restored into a separate disposable database; record counts and analysis verified", flush=True)
            request("/logout", {}, expected=204)
            request("/api/me", expected=401)
        except Exception:
            logs = compose("logs", "--tail", "30", "web", "app", "worker")
            for secret in (password, env["DEMO_DB_PASSWORD"], env["DEMO_APP_KEY"]):
                logs = logs.replace(secret, "[redacted]")
            print(logs[-6000:], flush=True)
            raise
        finally:
            compose("down", "--volumes", "--remove-orphans")
            print("Removed only this task's project containers, networks and volumes; kept built images", flush=True)


if __name__ == "__main__":
    main()
