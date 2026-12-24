"""Disposable Nginx, PHP-FPM, PostgreSQL and Redis fixture for HTTP tests."""

import base64
from contextlib import contextmanager
from http.cookiejar import CookieJar
import json
import os
from pathlib import Path
import shutil
import subprocess
import tempfile
from urllib.error import HTTPError
from urllib.parse import unquote
from urllib.request import HTTPCookieProcessor, Request, build_opener
import uuid


ROOT = Path(__file__).resolve().parents[2]
EMAIL = "operator@example.test"
PASSWORD = "disposable-http-fixture-password"


class Browser:
    def __init__(self, url):
        self.url = url
        self.cookies = CookieJar()
        self.opener = build_opener(HTTPCookieProcessor(self.cookies))

    def request(self, method, path, payload=None, headers=None):
        request_headers = {"Host": "localhost", "Origin": "http://localhost", "Accept": "application/json"}
        token = next((cookie.value for cookie in self.cookies if cookie.name == "XSRF-TOKEN"), None)
        if token and method not in ("GET", "HEAD"):
            request_headers["X-XSRF-TOKEN"] = unquote(token)
        if payload is not None:
            request_headers["Content-Type"] = "application/json"
        request = Request(self.url + path, data=json.dumps(payload).encode() if payload is not None else None,
                          headers={**request_headers, **(headers or {})}, method=method)
        try:
            response = self.opener.open(request, timeout=20)
        except HTTPError as error:
            response = error
        with response:
            content = response.read()
            if content and response.headers.get_content_type() == "application/json":
                content = json.loads(content)
            return response.status, response.headers, content


@contextmanager
def crm_http():
    project = f"mini-crm-ai-ops-http-{uuid.uuid4().hex[:8]}"
    env = {key: value for key, value in os.environ.items()
           if not key.startswith(("COMPOSE_", "POSTGRES_")) and key != "APP_HTTP_PORT"}

    with tempfile.TemporaryDirectory(prefix=f"{project}-") as scratch:
        fixture = Path(scratch)
        tracked = subprocess.check_output(
            ["git", "ls-files", "-z", "--", "apps/api", "infra/docker/php", "infra/nginx", "compose.yaml"],
            cwd=ROOT, text=True, timeout=30,
        ).split("\0")
        for path in filter(None, tracked):
            target = fixture / path
            target.parent.mkdir(parents=True, exist_ok=True)
            shutil.copy2(ROOT / path, target)
        (fixture / "apps/api/public/cache-policy-fixture.css").write_text("body { color: black; }\n", encoding="utf-8")
        (fixture / "fixture.env").write_text(
            "APP_HTTP_PORT=0\nPOSTGRES_DB=http_fixture\nPOSTGRES_USER=http_fixture\n"
            "POSTGRES_PASSWORD=disposable_http_fixture\n", encoding="utf-8",
        )
        app_key = "base64:" + base64.b64encode(os.urandom(32)).decode("ascii")
        (fixture / "fixture.json").write_text(json.dumps({"volumes": {"fixture_vendor": {}}, "services": {
            "app": {
                "environment": {"APP_ENV": "local", "APP_URL": "http://localhost", "APP_DEBUG": "false",
                                "APP_KEY": app_key, "SANCTUM_STATEFUL_DOMAINS": "localhost"},
                "volumes": ["fixture_vendor:/var/www/html/vendor"],
            },
            "db": {"healthcheck": {"test": ["CMD-SHELL",
                'PGPASSWORD="$$POSTGRES_PASSWORD" psql -w -h 127.0.0.1 '
                '-U "$$POSTGRES_USER" -d "$$POSTGRES_DB" -Atqc "SELECT 1"']}},
        }}), encoding="utf-8")

        def compose(*args, capture=False, timeout=90):
            result = subprocess.run(
                ["docker", "compose", "--project-name", project, "--env-file", "fixture.env",
                 "-f", "compose.yaml", "-f", "fixture.json", "--profile", "queue", *args],
                env=env, cwd=fixture, text=True, check=True, timeout=timeout,
                stdout=subprocess.PIPE if capture else None,
            )
            return result.stdout.strip() if capture else None

        try:
            compose("build", "app", timeout=600)
            compose("run", "--rm", "--no-deps", "-e", "COMPOSER_ALLOW_SUPERUSER=1", "app",
                    "composer", "install", "--no-interaction", "--no-progress", "--quiet", timeout=300)
            compose("up", "-d", "--wait", "db", "redis", "app", "nginx")
            compose("exec", "-T", "app", "php", "artisan", "migrate", "--force", "--no-ansi")
            compose("exec", "-T", "app", "php", "artisan", "tinker", "--execute="
                    f"App\\Models\\User::factory()->create(['email' => '{EMAIL}', 'password' => '{PASSWORD}']);")
            host_port = compose("port", "nginx", "80", capture=True)
            if not host_port.startswith("127.0.0.1:"):
                raise RuntimeError("The HTTP test requires a loopback-only proxy.")
            yield Browser(f"http://{host_port}"), compose
        finally:
            compose("down", "--volumes", "--remove-orphans")
