import re
import unittest
from uuid import uuid4

import test_ingest_settings as web


@unittest.skipUnless(web.URL and web.TOKEN, "requires isolated web test URL and token")
class PasswordPolicyTests(unittest.TestCase):
    def test_password_change_requires_policy_and_accepts_valid_password(self):
        admin = web.login("test-admin")
        _, _, page = web.request(admin, "/users.php")
        csrf = web.csrf(page)
        username = "password-test-" + uuid4().hex[:12]
        status, _, page = web.request(admin, "/users.php", {
            "csrf_token": csrf, "action": "create", "username": username,
            "email": username + "@example.test", "first_name": "Password",
            "last_name": "Test", "role": "viewer", "auth_type": "local", "is_active": "1",
        })
        self.assertEqual(status, 200)
        password = re.search(r"Temporary password: ([A-Za-z0-9!]+)", page)
        user = re.search(r'<tr id="user-(\d+)">\s*<td>\d+</td>\s*<td>' + username + r"</td>", page)
        self.assertIsNotNone(password)
        self.assertIsNotNone(user)
        user_id = user.group(1)
        try:
            target = web.client()
            _, _, page = web.request(target, "/login.php")
            status, _, _ = web.request(target, "/login.php", {
                "csrf_token": web.csrf(page), "username": username, "password": password.group(1),
            })
            self.assertEqual(status, 302)
            status, _, page = web.request(target, "/profile.php")
            self.assertEqual(status, 200)
            self.assertIn("uppercase and lowercase letters", page)
            token = web.csrf(page)
            fields = {
                "csrf_token": token, "action": "change_password", "old_password": password.group(1),
                "new_password": "aaaaaaaa", "confirm_password": "aaaaaaaa",
            }
            status, _, page = web.request(target, "/profile.php", fields)
            self.assertEqual(status, 200)
            self.assertIn("uppercase letter", page)
            self.assertNotIn("Password changed successfully", page)

            fields.update(new_password="ValidNewPassword!2", confirm_password="ValidNewPassword!2")
            status, _, page = web.request(target, "/profile.php", fields)
            self.assertEqual(status, 200)
            self.assertIn("Password changed successfully", page)
            fresh = web.client()
            _, _, page = web.request(fresh, "/login.php")
            status, headers, _ = web.request(fresh, "/login.php", {
                "csrf_token": web.csrf(page), "username": username, "password": "ValidNewPassword!2",
            })
            self.assertEqual(status, 302)
            self.assertIn("dashboard.php", headers.get("Location", ""))
        finally:
            status, _, page = web.request(admin, "/users.php", {
                "csrf_token": csrf, "action": "delete", "user_id": user_id,
            })
            self.assertEqual(status, 200)
            self.assertIn("User deleted successfully", page)


if __name__ == "__main__":
    unittest.main()
