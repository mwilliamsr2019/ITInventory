import re
import unittest
from uuid import uuid4

import test_ingest_settings as web


@unittest.skipUnless(web.URL and web.TOKEN, "requires isolated web test URL and token")
class SessionAuthorizationTests(unittest.TestCase):
    def test_role_changes_and_deactivation_apply_to_existing_sessions(self):
        admin = web.login("test-admin")
        status, _, page = web.request(admin, "/users.php")
        self.assertEqual(status, 200)
        csrf = web.csrf(page)
        username = "session-test-" + uuid4().hex[:12]
        email = username + "@example.test"
        data = {
            "csrf_token": csrf, "username": username, "email": email,
            "first_name": "Session", "last_name": "Test", "role": "admin",
            "auth_type": "local", "is_active": "1",
        }
        status, _, page = web.request(admin, "/users.php", dict(data, action="create"))
        self.assertEqual(status, 200)
        password = re.search(r"Temporary password: ([A-Za-z0-9!]+)", page)
        user = re.search(r'<tr id="user-(\d+)">\s*<td>\d+</td>\s*<td>' + username + r"</td>", page)
        self.assertIsNotNone(password)
        self.assertIsNotNone(user)
        user_id = user.group(1)

        def login():
            client = web.client()
            status, _, page = web.request(client, "/login.php")
            self.assertEqual(status, 200)
            status, headers, _ = web.request(client, "/login.php", {
                "csrf_token": web.csrf(page), "username": username, "password": password.group(1),
            })
            self.assertEqual(status, 302)
            self.assertIn("dashboard.php", headers.get("Location", ""))
            return client

        def update(role, active):
            fields = {
                "csrf_token": csrf, "action": "update", "user_id": user_id,
                "email": email, "first_name": "Session", "last_name": "Test", "role": role,
            }
            if active:
                fields["is_active"] = "1"
            status, _, page = web.request(admin, "/users.php", fields)
            self.assertEqual(status, 200)
            self.assertIn("User updated successfully", page)

        try:
            first, second = login(), login()
            self.assertEqual(web.request(first, "/users.php")[0], 200)
            update("viewer", True)
            for client in (first, second):
                self.assertEqual(web.request(client, "/users.php")[0], 403)
                self.assertEqual(web.request(client, "/add_item.php")[0], 403)
                self.assertEqual(web.request(client, "/dashboard.php")[0], 200)

            update("admin", True)
            self.assertEqual(web.request(first, "/users.php")[0], 200)

            status, _, page = web.request(admin, "/users.php", {
                "csrf_token": csrf, "action": "update", "user_id": user_id,
                "email": email, "first_name": "Session", "last_name": "Test",
                "role": "admin", "groups[]": "2147483647",
            })
            self.assertEqual(status, 200)
            self.assertIn("Failed to update user", page)
            self.assertEqual(web.request(first, "/users.php")[0], 200)

            update("admin", False)
            status, headers, _ = web.request(first, "/dashboard.php")
            self.assertEqual(status, 302)
            self.assertIn("login.php", headers.get("Location", ""))
            update("admin", True)
            status, headers, _ = web.request(second, "/users.php")
            self.assertEqual(status, 302)
            self.assertIn("login.php", headers.get("Location", ""))
            self.assertEqual(web.request(login(), "/users.php")[0], 200)
        finally:
            status, _, _ = web.request(admin, "/users.php", {
                "csrf_token": csrf, "action": "delete", "user_id": user_id,
            })
            self.assertEqual(status, 200)


if __name__ == "__main__":
    unittest.main()
