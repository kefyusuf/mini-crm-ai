#!/usr/bin/env python3
"""Check sensitive API and authentication responses at the Nginx boundary."""

import unittest

from crm_http_fixture import EMAIL, PASSWORD, crm_http


class HttpCachePolicyTest(unittest.TestCase):
    def test_auth_and_crm_responses_forbid_storage_but_static_files_revalidate(self):
        with crm_http() as (browser, compose):
            sensitive = []

            def request(method, path, expected, payload=None):
                status, headers, content = browser.request(method, path, payload)
                self.assertEqual(expected, status, path)
                sensitive.append((path, headers.get_all("Cache-Control", [])))
                return content

            request("GET", "/api/me", 401)
            request("GET", "/sanctum/csrf-cookie", 204)
            request("POST", "/login", 200, {"email": EMAIL, "password": PASSWORD})
            customer = request("POST", "/api/customers", 201, {"name": "Synthetic customer"})["data"]["id"]
            ticket = request("POST", "/api/tickets", 201, {
                "customer_id": customer, "subject": "Synthetic ticket", "description": "Synthetic note",
            })["data"]["id"]
            analysis = request("POST", f"/api/tickets/{ticket}/analyses", 202, {})["data"]["id"]
            compose("exec", "-T", "app", "php", "artisan", "queue:work", "redis", "--once", "--no-ansi")
            request("GET", f"/api/customers/{customer}", 200)
            request("GET", f"/api/tickets/{ticket}", 200)
            result = request("GET", f"/api/tickets/{ticket}/analyses/{analysis}", 200)["data"]
            self.assertEqual("completed", result["status"])
            self.assertTrue(result["summary"])
            request("POST", "/logout", 204, {})

            status, headers, _ = browser.request("GET", "/cache-policy-fixture.css")
            self.assertEqual(200, status)
            self.assertNotIn("no-store", headers.get("Cache-Control", ""))
            self.assertIsNotNone(headers.get("ETag"))
            status, _, _ = browser.request("GET", "/cache-policy-fixture.css", headers={"If-None-Match": headers["ETag"]})
            self.assertEqual(304, status)

            for path, values in sensitive:
                with self.subTest(path=path):
                    directives = {directive.strip().lower() for value in values for directive in value.split(",")}
                    self.assertIn("no-store", directives)


if __name__ == "__main__":
    unittest.main(verbosity=2)
