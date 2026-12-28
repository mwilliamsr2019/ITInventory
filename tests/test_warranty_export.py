import csv
import html
import io
import os
import re
import subprocess
import unittest
from urllib.parse import urlencode
from uuid import uuid4
from html.parser import HTMLParser

import test_ingest_settings as web


CONTAINER = os.environ.get("IT_INVENTORY_WEB_TEST_CONTAINER", "")
ISOLATED = os.environ.get("IT_INVENTORY_INGEST_TEST") == "1"


class DashboardCardParser(HTMLParser):
    def __init__(self):
        super().__init__()
        self.active = False
        self.depth = 0
        self.valid = False
        self.text = ""

    def handle_starttag(self, tag, attrs):
        if tag == "a" and dict(attrs).get("href") == "inventory.php?warranty_status=due&status=active":
            self.active = True
        elif self.active and tag == "div":
            self.depth += 1

    def handle_endtag(self, tag):
        if self.active and tag == "div":
            self.depth -= 1
        elif self.active and tag == "a":
            self.valid = self.depth == 0
            self.active = False

    def handle_data(self, data):
        if self.active:
            self.text += data


@unittest.skipUnless(web.URL and web.TOKEN and CONTAINER and ISOLATED, "requires isolated Docker web test")
class WarrantyExportTests(unittest.TestCase):
    def test_warranty_search_dashboard_and_filtered_csv(self):
        prefix = "warranty-" + uuid4().hex[:12]
        seed = r'''
require "includes/db_connect.php";
$pdo = Database::getInstance()->getConnection();
$prefix = $argv[1];
$actor = $pdo->query("SELECT id FROM users WHERE username = 'test-admin'")->fetchColumn();
$location = $pdo->query("SELECT id FROM locations WHERE is_active = 1 LIMIT 1")->fetchColumn();
$insert = $pdo->prepare("INSERT INTO inventory_items (make, model, serial_number, asset_tag, warranty_end_date, use_case, location_id, site, status, assigned_to, created_by) VALUES (?, 'Model', ?, ?, DATE_ADD(CURDATE(), INTERVAL ? DAY), 'Desktop', ?, 'Boulder', ?, ?, ?)");
for ($i = 0; $i < 105; $i++) {
    $insert->execute([$prefix, $prefix . '-due-' . $i, $prefix . '-tag-' . $i, $i % 31, $location, 'active', $i === 0 ? 'Alice & Bob' : 'Other', $actor]);
}
foreach ([['expired', -1, 'active'], ['future', 31, 'active'], ['repair', 1, 'repair'], ['unknown', null, 'active']] as [$name, $days, $status]) {
    $insert->execute([$prefix, $prefix . '-' . $name, $prefix . '-tag-' . $name, $days, $location, $status, 'Other', $actor]);
}
'''
        cleanup = r'''
require "includes/db_connect.php";
$stmt = Database::getInstance()->prepare("DELETE FROM inventory_items WHERE make = ?");
$stmt->execute([$argv[1]]);
'''
        def db(code):
            return subprocess.run(["docker", "exec", CONTAINER, "php", "-r", code, prefix], check=True, capture_output=True, text=True)

        try:
            db(seed)
            client = web.login("test-viewer")
            status, _, page = web.request(client, "/dashboard.php")
            self.assertEqual(status, 200)
            self.assertIn('href="inventory.php?warranty_status=due&amp;status=active"', page)
            self.assertRegex(page, r'Warranty Expired or Expiring \(30 days\)</div>\s*<div[^>]*>106</div>')
            card = DashboardCardParser()
            card.feed(page)
            self.assertTrue(card.valid, "Warranty card link must contain the complete card")
            self.assertIn("Warranty Expired or Expiring (30 days)", card.text)
            self.assertIn("106", card.text)
            status, _, page = web.request(client, "/inventory.php?warranty_status=due&status=active")
            self.assertEqual(status, 200)
            self.assertIn("Inventory Items (106 total)", page)

            base = {"make": prefix, "status": "active"}
            cases = [("due", 106), ("expiring", 105), ("expired", 1), ("covered", 106), ("unknown", 1)]
            for value, count in cases:
                params = dict(base, warranty_status=value)
                status, _, page = web.request(client, "/inventory.php?" + urlencode(params))
                self.assertEqual(status, 200)
                self.assertIn(f"Inventory Items ({count} total)", page)
                self.assertRegex(page, r'<option value="' + value + r'" selected>')
                self.assertIn("Warranty End Date", page)

            params = dict(base, warranty_status="expiring", asset_tag=prefix + "-tag-0", assigned_to="Alice & Bob")
            status, _, page = web.request(client, "/inventory.php?" + urlencode(params))
            self.assertEqual(status, 200)
            self.assertIn("Inventory Items (1 total)", page)
            link = re.search(r'href="(export\.php\?[^"]+)"[^>]*>\s*<i class="bi bi-download"', page)
            self.assertIsNotNone(link)
            status, _, export_page = web.request(client, "/" + html.unescape(link.group(1)))
            self.assertEqual(status, 200)
            self.assertIn(prefix + "-due-0", export_page)
            self.assertIn("Alice &amp; Bob", export_page)
            token = web.csrf(export_page)
            status, headers, body = web.request(client, "/export.php?" + urlencode(dict(params, download="1", csrf_token=token)))
            self.assertEqual(status, 200)
            self.assertIn("text/csv", headers["Content-Type"])
            rows = list(csv.DictReader(io.StringIO(body)))
            self.assertEqual(len(rows), 1)
            self.assertEqual(rows[0]["serial_number"], prefix + "-due-0")
            self.assertTrue(rows[0]["warranty_end_date"])

            params = dict(base, warranty_status="expiring")
            status, _, page = web.request(client, "/export.php?" + urlencode(params))
            self.assertEqual(status, 200)
            token = web.csrf(page)
            status, _, body = web.request(client, "/export.php?" + urlencode(dict(params, download="1", csrf_token=token)))
            self.assertEqual(status, 200)
            rows = list(csv.DictReader(io.StringIO(body)))
            self.assertEqual(len(rows), 105)
            self.assertEqual({row["serial_number"] for row in rows}, {prefix + "-due-" + str(i) for i in range(105)})

            due = dict(base, warranty_status="due")
            status, _, page = web.request(client, "/export.php?" + urlencode(due))
            self.assertEqual(status, 200)
            status, _, body = web.request(client, "/export.php?" + urlencode(dict(due, download="1", csrf_token=web.csrf(page))))
            self.assertEqual(status, 200)
            due_serials = {row["serial_number"] for row in csv.DictReader(io.StringIO(body))}
            self.assertEqual(due_serials, {prefix + "-due-" + str(i) for i in range(105)} | {prefix + "-expired"})

            expired = dict(base, warranty_status="expired")
            status, _, page = web.request(client, "/inventory.php?" + urlencode(expired))
            self.assertIn(prefix + "-expired", page)
            self.assertNotIn(prefix + "-due-0", page)
            status, _, page = web.request(client, "/export.php?" + urlencode(expired))
            self.assertEqual(status, 200)
            token = web.csrf(page)
            status, _, body = web.request(client, "/export.php?" + urlencode(dict(expired, download="1", csrf_token=token)))
            self.assertEqual(status, 200)
            self.assertEqual([row["serial_number"] for row in csv.DictReader(io.StringIO(body))], [prefix + "-expired"])

            status, _, page = web.request(client, "/inventory.php?" + urlencode(dict(base, assigned_to="Other", asset_tag=prefix + "-tag-future")))
            self.assertEqual(status, 200)
            self.assertIn("Inventory Items (1 total)", page)
            link = re.search(r'href="(export\.php\?[^"]+)"[^>]*>\s*<i class="bi bi-download"', page)
            status, _, page = web.request(client, "/" + html.unescape(link.group(1)))
            self.assertEqual(status, 200)
            self.assertIn(prefix + "-future", page)
            token = web.csrf(page)
            status, _, body = web.request(client, "/export.php?" + urlencode(dict(base, assigned_to="Other", asset_tag=prefix + "-tag-future", download="1", csrf_token=token)))
            self.assertEqual(status, 200)
            self.assertEqual([row["serial_number"] for row in csv.DictReader(io.StringIO(body))], [prefix + "-future"])
            status, headers, _ = web.request(client, "/export.php?" + urlencode(dict(base, download="1", csrf_token="invalid")))
            self.assertEqual(status, 302)
            self.assertIn("export.php?", headers.get("Location", ""))
        finally:
            db(cleanup)


if __name__ == "__main__":
    unittest.main()
