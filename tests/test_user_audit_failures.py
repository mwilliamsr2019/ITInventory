import os
import re
import subprocess
import unittest
from uuid import uuid4

import test_ingest_settings as web


CONTAINER = os.environ.get("IT_INVENTORY_WEB_TEST_CONTAINER", "")
ISOLATED = os.environ.get("IT_INVENTORY_INGEST_TEST") == "1"


@unittest.skipUnless(web.URL and web.TOKEN and CONTAINER and ISOLATED, "requires isolated Docker web test")
class UserAuditFailureTests(unittest.TestCase):
    def test_user_changes_roll_back_when_audit_is_unavailable(self):
        admin = web.login("test-admin")
        status, _, page = web.request(admin, "/users.php")
        self.assertEqual(status, 200)
        csrf = web.csrf(page)
        username = "audit-web-" + uuid4().hex[:12]
        email = username + "@example.test"
        data = {
            "csrf_token": csrf, "username": username, "email": email,
            "first_name": "Audit", "last_name": "Test", "role": "viewer",
            "auth_type": "local", "is_active": "1",
        }
        status, _, page = web.request(admin, "/users.php", dict(data, action="create"))
        self.assertEqual(status, 200)
        password = re.search(r"Temporary password: ([A-Za-z0-9!]+)", page)
        user = re.search(r'<tr id="user-(\d+)">\s*<td>\d+</td>\s*<td>' + username + r"</td>", page)
        self.assertIsNotNone(password)
        self.assertIsNotNone(user)
        user_id = user.group(1)

        target = web.client()
        _, _, page = web.request(target, "/login.php")
        status, _, _ = web.request(target, "/login.php", {
            "csrf_token": web.csrf(page), "username": username, "password": password.group(1),
        })
        self.assertEqual(status, 302)

        def rename(old, new):
            code = (
                'require "includes/db_connect.php"; '
                f'Database::getInstance()->getConnection()->exec("RENAME TABLE {old} TO {new}");'
            )
            subprocess.run(["docker", "exec", CONTAINER, "php", "-r", code], check=True, capture_output=True)

        try:
            rename("audit_log", "audit_log_web_failure_test")
            try:
                status, _, page = web.request(admin, "/users.php", dict(
                    data, action="create", username=username + "-new", email="new-" + email,
                ))
                self.assertEqual(status, 200)
                self.assertIn("Failed to create user", page)

                status, _, page = web.request(admin, "/users.php", {
                    "csrf_token": csrf, "action": "update", "user_id": user_id,
                    "email": email, "first_name": "Changed", "last_name": "Test", "role": "admin",
                })
                self.assertEqual(status, 200)
                self.assertIn("Failed to update user", page)
                self.assertEqual(web.request(target, "/dashboard.php")[0], 200)

                for action, error in (("reset_password", "Failed to reset password"), ("delete", "Failed to delete user")):
                    status, _, page = web.request(admin, "/users.php", {
                        "csrf_token": csrf, "action": action, "user_id": user_id,
                    })
                    self.assertEqual(status, 200)
                    self.assertIn(error, page)
            finally:
                rename("audit_log_web_failure_test", "audit_log")

            fresh = web.client()
            _, _, page = web.request(fresh, "/login.php")
            status, headers, _ = web.request(fresh, "/login.php", {
                "csrf_token": web.csrf(page), "username": username, "password": password.group(1),
            })
            self.assertEqual(status, 302)
            self.assertIn("dashboard.php", headers.get("Location", ""))
            self.assertEqual(web.request(fresh, "/users.php")[0], 403)
            _, _, page = web.request(admin, "/users.php")
            self.assertNotIn(username + "-new", page)
            self.assertIn("Audit Test", page)
        finally:
            status, _, page = web.request(admin, "/users.php", {
                "csrf_token": csrf, "action": "delete", "user_id": user_id,
            })
            self.assertEqual(status, 200)
            self.assertIn("User deleted successfully", page)


if __name__ == "__main__":
    unittest.main()
