#!/usr/bin/env python3
"""Test post-validation customer email conflicts against PostgreSQL."""

from pathlib import Path

from crm_http_fixture import crm_http


if __name__ == "__main__":
    fixture = Path(__file__).with_name("fixtures") / "customer_email_conflicts.php"
    code = fixture.read_text(encoding="utf-8").removeprefix("<?php")
    with crm_http() as (_, compose):
        compose("exec", "-T", "app", "php", "-r", code)
