#!/usr/bin/env python3
"""Check identifier boundaries against the actual PostgreSQL binding path."""

import unittest

from crm_http_fixture import EMAIL, PASSWORD, crm_http


class CrmRouteIdentifiersTest(unittest.TestCase):
    def test_identifier_shape_range_and_nested_scope(self):
        with crm_http() as (browser, _):
            def request(method, path, expected, payload=None):
                status, _, content = browser.request(method, path, payload)
                self.assertEqual(expected, status, path)
                return content

            request("GET", "/api/customers/invalid", 401)
            request("GET", "/sanctum/csrf-cookie", 204)
            request("POST", "/login", 200, {"email": EMAIL, "password": PASSWORD})
            customer = request("POST", "/api/customers", 201, {"name": "Synthetic customer"})["data"]["id"]
            ticket_data = {"customer_id": customer, "subject": "Synthetic ticket", "description": "Synthetic note"}
            ticket = request("POST", "/api/tickets", 201, ticket_data)["data"]["id"]
            other = request("POST", "/api/tickets", 201, ticket_data)["data"]["id"]
            analysis = request("POST", f"/api/tickets/{ticket}/analyses", 202, {})["data"]["id"]

            request("GET", f"/api/customers/{customer}", 200)
            request("GET", f"/api/tickets/{ticket}", 200)
            request("GET", f"/api/tickets/{ticket}/analyses/{analysis}", 200)
            request("GET", f"/api/tickets/{other}/analyses/{analysis}", 404)
            for key in ("invalid", "1e2", "0", "-1", "9223372036854775808", "9223372036854775807"):
                with self.subTest(key=key):
                    request("GET", f"/api/customers/{key}", 404)
                    request("GET", f"/api/tickets/{key}", 404)
                    request("GET", f"/api/tickets/{ticket}/analyses/{key}", 404)


if __name__ == "__main__":
    unittest.main(verbosity=2)
