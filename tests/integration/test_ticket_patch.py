#!/usr/bin/env python3
"""Verify safe partial ticket updates against disposable PostgreSQL."""

import unittest

from crm_http_fixture import EMAIL, PASSWORD, crm_http


class TicketPatchTest(unittest.TestCase):
    def test_immutable_fields_are_rejected_and_partial_updates_are_persisted(self):
        with crm_http() as (browser, _):
            def request(method, path, expected, payload=None):
                status, _, content = browser.request(method, path, payload)
                self.assertEqual(expected, status, path)
                return content

            request("GET", "/sanctum/csrf-cookie", 204)
            request("POST", "/login", 200, {"email": EMAIL, "password": PASSWORD})
            customer = request("POST", "/api/customers", 201, {"name": "Synthetic customer"})["data"]["id"]
            original = request("POST", "/api/tickets", 201, {
                "customer_id": customer, "subject": "Synthetic ticket", "description": "Synthetic note",
            })["data"]
            path = f"/api/tickets/{original['id']}"

            for field in ("customer_id", "subject", "description"):
                for value in (None, "", [], "synthetic value"):
                    with self.subTest(field=field, value=value):
                        failure = request("PATCH", path, 422, {"version": original["version"], "status": "resolved", field: value})
                        self.assertIn(field, failure["errors"])
            self.assertEqual(original, request("GET", path, 200)["data"])

            request("PATCH", path, 200, {"version": original["version"], "priority": "high"})
            request("PATCH", path, 409, {"version": original["version"], "status": "resolved", "priority": "low"})
            updated = request("GET", path, 200)["data"]
            self.assertEqual("high", updated["priority"])
            self.assertEqual(original["version"] + 1, updated["version"])
            for field in ("customer_id", "subject", "description", "status"):
                self.assertEqual(original[field], updated[field])


if __name__ == "__main__":
    unittest.main(verbosity=2)
