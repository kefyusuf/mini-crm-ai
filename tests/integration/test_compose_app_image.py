#!/usr/bin/env python3
"""Verify the development Compose image contract without starting services."""

import json
import os
from pathlib import Path
import subprocess
import unittest


ROOT = Path(__file__).resolve().parents[2]


class ComposeAppImageTest(unittest.TestCase):
    def test_app_and_workers_share_only_the_current_projects_image(self) -> None:
        env = {key: value for key, value in os.environ.items() if not key.startswith("COMPOSE_")}
        for project in (None, "mini-crm-ai-ops-image-check-a", "mini-crm-ai-ops-image-check-b"):
            with self.subTest(project=project):
                override = ["--project-name", project] if project else []
                result = subprocess.run(
                    ["docker", "compose", "--env-file", ".env.example", "-f", "compose.yaml",
                     "--profile", "queue", *override, "config", "--format", "json"],
                    cwd=ROOT, env=env, check=True, capture_output=True, text=True, timeout=30,
                )
                services = json.loads(result.stdout)["services"]
                expected = f"{project or 'mini-crm-ai'}-app"
                self.assertIn("build", services["app"])
                for worker in ("horizon", "analysis-scheduler"):
                    self.assertEqual(expected, services[worker].get("image"))
                    self.assertNotIn("build", services[worker])
                resolved = subprocess.run(
                    ["docker", "compose", "--env-file", ".env.example", "-f", "compose.yaml",
                     "--profile", "queue", *override, "config", "--images"],
                    cwd=ROOT, env=env, check=True, capture_output=True, text=True, timeout=30,
                )
                self.assertEqual(3, resolved.stdout.splitlines().count(expected))


if __name__ == "__main__":
    unittest.main(verbosity=2)
