import base64
import unittest
from urllib.error import HTTPError
from urllib.request import Request

import test_ingest_settings as web


PNG = base64.b64decode(
    "iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+/lWQAAAAASUVORK5CYII="
)


def save(opener, csrf, banner, image=None, remove=False):
    boundary = "inventory-test-boundary"
    parts = []
    for name, value in (("csrf_token", csrf), ("banner_text", banner)):
        parts.append(f'--{boundary}\r\nContent-Disposition: form-data; name="{name}"\r\n\r\n{value}\r\n'.encode())
    if remove:
        parts.append(f'--{boundary}\r\nContent-Disposition: form-data; name="remove_image"\r\n\r\n1\r\n'.encode())
    if image is not None:
        parts.append(f'--{boundary}\r\nContent-Disposition: form-data; name="image"; filename="logo.png"\r\nContent-Type: image/png\r\n\r\n'.encode() + image + b"\r\n")
    body = b"".join(parts) + f"--{boundary}--\r\n".encode()
    request = Request(web.URL + "/login_branding_settings.php", data=body, headers={"Content-Type": "multipart/form-data; boundary=" + boundary})
    try:
        response = opener.open(request, timeout=10)
    except HTTPError as exc:
        response = exc
    with response:
        return response.status, response.read().decode()


@unittest.skipUnless(web.URL and web.TOKEN, "requires isolated web test URL and token")
class LoginBrandingTests(unittest.TestCase):
    def test_branding_is_admin_only_and_safe(self):
        admin = web.login("test-admin")
        viewer = web.login("test-viewer")
        status, _, page = web.request(admin, "/login_branding_settings.php")
        self.assertEqual(status, 200)
        csrf = web.csrf(page)
        status, _, _ = web.request(viewer, "/login_branding_settings.php")
        self.assertEqual(status, 403)
        status, _ = save(viewer, csrf, "unauthorized")
        self.assertEqual(status, 403)
        status, _ = save(admin, "invalid", "unauthorized")
        self.assertEqual(status, 403)

        try:
            banner = "Authorized users only\n<script>alert(1)</script>"
            status, body = save(admin, csrf, banner, image=PNG)
            self.assertEqual(status, 200)
            self.assertIn("Login branding saved", body)
            anonymous = web.client()
            status, _, body = web.request(anonymous, "/login.php")
            self.assertEqual(status, 200)
            self.assertIn("Authorized users only", body)
            self.assertIn("&lt;script&gt;alert(1)&lt;/script&gt;", body)
            self.assertNotIn("<script>alert(1)</script>", body)
            self.assertIn('src="login_branding_image.php"', body)
            self.assertIn('row justify-content-center mt-3 pb-3', body)
            self.assertNotIn('min-vh-100', body)
            with anonymous.open(web.URL + "/login_branding_image.php") as response:
                self.assertEqual(response.headers["Content-Type"], "image/png")
                self.assertEqual(response.headers["X-Content-Type-Options"], "nosniff")
                self.assertEqual(response.read(), PNG)
            status, body = save(admin, csrf, "should not save", image=b"<svg>bad</svg>")
            self.assertEqual(status, 200)
            self.assertIn("Use a valid", body)
            status, _, body = web.request(anonymous, "/login.php")
            self.assertIn("Authorized users only", body)
            self.assertNotIn("should not save", body)
        finally:
            status, _ = save(admin, csrf, "", remove=True)
            self.assertEqual(status, 200)
        status, _, body = web.request(web.client(), "/login.php")
        self.assertEqual(status, 200)
        self.assertNotIn('src="login_branding_image.php"', body)
        self.assertIn('row justify-content-center align-items-center min-vh-100', body)
        status, _, _ = web.request(web.client(), "/login_branding_image.php")
        self.assertEqual(status, 404)


if __name__ == "__main__":
    unittest.main()
