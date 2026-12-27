import re
import unittest
from urllib.parse import quote
from uuid import uuid4

import test_ingest_settings as web


@unittest.skipUnless(web.URL and web.TOKEN, "requires isolated web test URL and token")
class LocationFormTests(unittest.TestCase):
    def test_select_type_reuse_and_edit(self):
        admin = web.login("test-admin")
        status, _, page = web.request(admin, "/add_item.php")
        self.assertEqual(status, 200)
        self.assertIn('list="location-options"', page)
        self.assertIn('value="Remote Office"', page)
        self.assertNotIn('value="Remote Office 1"', page)
        self.assertNotIn('value="Remote Office 2"', page)
        csrf = web.csrf(page)
        serial = "web-location-" + uuid4().hex[:12]
        data = {
            "csrf_token": csrf, "make": "Dell", "model": "Test", "serial_number": serial + "-1",
            "property_number": "", "asset_tag": "", "use_case": "Desktop",
            "location_name": "Web Test Lab", "site": "Gaithersburg", "status": "active", "on_site": "1",
        }
        status, _, page = web.request(admin, "/add_item.php", data)
        self.assertEqual(status, 200)
        self.assertIn("Inventory item added successfully", page)
        data.update(serial_number=serial + "-2", location_name="web test lab")
        status, _, page = web.request(admin, "/add_item.php", data)
        self.assertEqual(status, 200)
        self.assertIn("Inventory item added successfully", page)
        status, _, page = web.request(admin, "/add_item.php")
        self.assertEqual(page.count('value="Web Test Lab"'), 1)
        self.assertNotIn('value="web test lab"', page)

        status, _, page = web.request(admin, "/inventory.php?serial_number=" + quote(serial + "-1"))
        match = re.search(r'edit_item\.php\?id=(\d+)', page)
        self.assertIsNotNone(match)
        edit = "/edit_item.php?id=" + match.group(1)
        status, _, page = web.request(admin, edit)
        self.assertEqual(status, 200)
        self.assertIn('value="Web Test Lab"', page)
        data.update(csrf_token=web.csrf(page), serial_number=serial + "-1", location_name="Web Second Lab")
        status, headers, _ = web.request(admin, edit, data)
        self.assertEqual(status, 302)
        self.assertIn("inventory.php", headers.get("Location", ""))
        status, _, page = web.request(admin, edit)
        self.assertIn('value="Web Second Lab"', page)

    def test_csv_import_reuses_case_insensitive_location(self):
        admin = web.login("test-admin")
        status, _, page = web.request(admin, "/import.php")
        self.assertEqual(status, 200)
        csrf = web.csrf(page)
        suffix = uuid4().hex[:12]
        name = "CSV Lab " + suffix
        csv = ("Make,Model,Serial Number,Use Case,Location,Base Site,On Site\n"
               f"Dell,Test,csv-{suffix}-1,Desktop,  {name}  ,Gaithersburg,Yes\n"
               f"Dell,Test,csv-{suffix}-2,Desktop,{name.lower()},Gaithersburg,Yes\n")
        boundary = "inventory-csv-test-boundary"
        body = (f'--{boundary}\r\nContent-Disposition: form-data; name="csrf_token"\r\n\r\n{csrf}\r\n'
                f'--{boundary}\r\nContent-Disposition: form-data; name="csv_file"; filename="test.csv"\r\n'
                f'Content-Type: text/csv\r\n\r\n{csv}\r\n--{boundary}--\r\n').encode()
        request = web.Request(web.URL + "/import.php", data=body, headers={"Content-Type": "multipart/form-data; boundary=" + boundary})
        with admin.open(request, timeout=10) as response:
            page = response.read().decode()
        self.assertIn("2 items imported successfully", page)
        status, _, page = web.request(admin, "/add_item.php")
        self.assertEqual(page.count('value="' + name + '"'), 1)
        self.assertNotIn('value="' + name.lower() + '"', page)


if __name__ == "__main__":
    unittest.main()
