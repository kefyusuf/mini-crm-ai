#!/usr/bin/env python3
"""Run the failure drill against fresh PostgreSQL and Redis Compose services."""

import base64
import json
import os
from pathlib import Path
import shutil
import subprocess
import tempfile
import time
import uuid


ROOT = Path(__file__).resolve().parents[2]


def main() -> None:
    project = f"mini-crm-ai-ops-analysis-recovery-{uuid.uuid4().hex[:8]}"
    env = {key: value for key, value in os.environ.items() if not key.startswith(("COMPOSE_", "POSTGRES_"))}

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
        shutil.copy2(ROOT / "tests/integration/fixtures/analysis_recovery.php", fixture / "apps/api")
        (fixture / "fixture.env").write_text(
            "POSTGRES_DB=recovery_fixture\nPOSTGRES_USER=recovery_fixture\n"
            "POSTGRES_PASSWORD=disposable_fixture_password\n", encoding="utf-8",
        )
        app_key = "base64:" + base64.b64encode(os.urandom(32)).decode("ascii")
        (fixture / "fixture.json").write_text(json.dumps({"volumes": {"fixture_vendor": {}}, "services": {
            "app": {
                "environment": {"APP_ENV": "testing", "APP_DEBUG": "false", "CACHE_STORE": "array",
                                "APP_KEY": app_key},
                "volumes": ["fixture_vendor:/var/www/html/vendor"],
            },
            "db": {"healthcheck": {"test": ["CMD-SHELL",
                'PGPASSWORD="$$POSTGRES_PASSWORD" psql -w -h 127.0.0.1 '
                '-U "$$POSTGRES_USER" -d "$$POSTGRES_DB" -Atqc "SELECT 1"']}},
        }}), encoding="utf-8")

        def run(*args: str, capture: bool = False, timeout: int = 90, check: bool = True) -> str:
            result = subprocess.run(args, env=env, cwd=fixture, check=check, text=True,
                                    stdout=subprocess.PIPE if capture else None, timeout=timeout)
            return result.stdout.strip() if capture else ""

        compose = ("docker", "compose", "--project-name", project, "--env-file", "fixture.env",
                   "-f", "compose.yaml", "-f", "fixture.json", "--profile", "queue")
        php = (*compose, "exec", "-T", "app", "php")
        worker = f"{project}-worker-to-kill"
        worker_created = False

        try:
            run(*compose, "build", "app", timeout=600)
            run(*compose, "run", "--rm", "--no-deps", "-e", "COMPOSER_ALLOW_SUPERUSER=1",
                "app", "composer", "install", "--no-interaction", "--no-progress", "--quiet", timeout=300)
            run(*compose, "up", "-d", "--wait", "db", "redis", "app")
            run(*php, "artisan", "migrate", "--force", "--no-ansi")
            run(*compose, "stop", "redis")
            pending = run(*php, "analysis_recovery.php", "dispatch", "redis-down", capture=True)
            run(*compose, "up", "-d", "--wait", "redis")
            processing = run(*php, "analysis_recovery.php", "dispatch", "redis-up", capture=True)

            run(*compose, "run", "--detach", "--no-deps", "--name", worker,
                "app", "php", "analysis_recovery.php", "worker-to-kill", capture=True)
            worker_created = True
            for _ in range(25):
                if run(*php, "analysis_recovery.php", "status", processing, capture=True) == "processing":
                    break
                time.sleep(0.25)
            else:
                raise RuntimeError("The worker never claimed the analysis.")
            run("docker", "kill", "--signal=KILL", worker)

            run(*php, "analysis_recovery.php", "expire", pending, processing)
            run(*php, "artisan", "queue:work", "redis", "--queue=duplicates", "--stop-when-empty", "--no-ansi")
            run(*php, "analysis_recovery.php", "verify", pending, processing)
            run(*php, "vendor/bin/phpunit")
        finally:
            if worker_created:
                run("docker", "rm", "-f", worker, check=False)
            run(*compose, "down", "--volumes", "--remove-orphans")


if __name__ == "__main__":
    main()
