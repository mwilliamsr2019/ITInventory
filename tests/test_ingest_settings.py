import http.cookiejar
import os
import re
import unittest
from urllib.error import HTTPError
from urllib.parse import urlencode
from urllib.request import HTTPCookieProcessor, HTTPRedirectHandler, Request, build_opener


URL = os.environ.get("IT_INVENTORY_WEB_TEST_URL", "").rstrip("/")
TOKEN = os.environ.get("IT_INVENTORY_WEB_TEST_TOKEN", "")
PUBLIC_URL = "https://inventory.example.test/gather"
PASSWORD = "isolated-test-password"


class NoRedirect(HTTPRedirectHandler):
    def redirect_request(self, req, fp, code, msg, headers, newurl):
        return None


def client():
    return build_opener(HTTPCookieProcessor(http.cookiejar.CookieJar()), NoRedirect())


def request(opener, path, data=None):
    body = urlencode(data).encode() if data is not None else None
    try:
        response = opener.open(Request(URL + path, data=body), timeout=10)
    except HTTPError as exc:
        response = exc
    with response:
        return response.status, response.headers, response.read().decode()


def csrf(html):
    match = re.search(r'name="csrf_token" value="([a-f0-9]+)"', html)
    if not match:
        raise AssertionError("CSRF token not found")
    return match.group(1)


def login(username):
    opener = client()
    status, _, body = request(opener, "/login.php")
    if status != 200:
        raise AssertionError("Login page unavailable")
    status, headers, _ = request(opener, "/login.php", {
        "csrf_token": csrf(body), "username": username, "password": PASSWORD,
    })
    if status != 302 or "dashboard.php" not in headers.get("Location", ""):
        raise AssertionError("Test login failed")
    return opener


@unittest.skipUnless(URL and TOKEN, "requires isolated web test URL and token")
class IngestSettingsTests(unittest.TestCase):
    def test_anonymous_and_non_admin_cannot_access(self):
        anonymous = client()
        for data in (None, {"action": "reveal", "csrf_token": "invalid"}):
            status, _, body = request(anonymous, "/ingest_settings.php", data)
            self.assertEqual(status, 302)
            self.assertNotIn(TOKEN, body)
        for role in ("viewer", "manager", "user"):
            opener = login("test-" + role)
            status, _, body = request(opener, "/dashboard.php")
            self.assertEqual(status, 200)
            self.assertNotIn("ingest_settings.php", body)
            for data in (None, {"action": "reveal", "csrf_token": "invalid"}):
                status, _, body = request(opener, "/ingest_settings.php", data)
                self.assertEqual(status, 403)
                self.assertNotIn(TOKEN, body)

    def test_admin_must_submit_valid_csrf_to_reveal(self):
        opener = login("test-admin")
        status, headers, body = request(opener, "/ingest_settings.php")
        self.assertEqual(status, 200)
        self.assertIn(PUBLIC_URL, body)
        self.assertIn("no-store", headers["Cache-Control"])
        self.assertNotIn(TOKEN, body)
        token = csrf(body)
        status, _, body = request(opener, "/ingest_settings.php", {"action": "reveal", "csrf_token": "bad"})
        self.assertEqual(status, 403)
        self.assertNotIn(TOKEN, body)
        status, headers, body = request(opener, "/ingest_settings.php", {"action": "reveal", "csrf_token": token})
        self.assertEqual(status, 200)
        self.assertIn(TOKEN, body)
        self.assertIn("no-store", headers["Cache-Control"])
        self.assertIn("script-src 'self' 'unsafe-inline'", headers["Content-Security-Policy"])


if __name__ == "__main__":
    unittest.main()
