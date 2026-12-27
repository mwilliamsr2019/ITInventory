import contextlib
import importlib.util
import io
import json
import os
from pathlib import Path
import tempfile
import unittest
from unittest import mock


spec = importlib.util.spec_from_file_location("asset_agent", Path(__file__).parents[1] / "agents" / "asset_agent.py")
agent = importlib.util.module_from_spec(spec)
spec.loader.exec_module(agent)


class AssetAgentTests(unittest.TestCase):
    def test_url_restrictions_and_redirects(self):
        self.assertEqual(agent.validate_url("http://127.0.0.1:8080/api/ingest.php"), "http://127.0.0.1:8080/api/ingest.php")
        for value in ("http://example.test/api", "https://u:p@example.test/", "file:///etc/passwd"):
            with self.assertRaises(ValueError):
                agent.validate_url(value)
        self.assertIsNone(agent.NoRedirect().redirect_request(None, None, 302, "", {}, "https://other.test/"))

    def test_existing_report_defaults_and_prompt(self):
        with tempfile.TemporaryDirectory() as directory:
            path = Path(directory) / "chassis.json"
            path.write_text(json.dumps({"manufacturer": "Dell", "type": "Desktop", "serial_number": "S1", "asset_tag": "", "product_name": "OptiPlex 7090"}))
            with mock.patch.dict(os.environ, {"IT_INVENTORY_API_TOKEN": "token"}, clear=True), \
                 mock.patch("builtins.input", side_effect=["", "", ""]), \
                 mock.patch.object(agent, "send", return_value={"result": "created", "id": 7}) as send, \
                 contextlib.redirect_stdout(io.StringIO()):
                self.assertEqual(agent.main(["--url", "https://example.test/api/ingest.php", "--report", str(path)]), 0)
            self.assertEqual(send.call_args.args[2]["location"], "BLDG/225")
            self.assertEqual(send.call_args.args[2]["site"], "Gaithersburg")
            self.assertEqual(send.call_args.args[2]["serial_number"], "S1")
            self.assertEqual(send.call_args.args[2]["model"], "OptiPlex 7090")
            self.assertEqual(send.call_args.args[2]["product_name"], "OptiPlex 7090")

    def test_noninteractive_requires_token(self):
        with mock.patch.dict(os.environ, {}, clear=True), contextlib.redirect_stderr(io.StringIO()):
            self.assertEqual(agent.main(["--url", "https://example.test/api", "--non-interactive"]), 1)

    def test_collector_environment_and_command_line_override(self):
        chassis = {"manufacturer": "Dell", "type": "Desktop", "serial_number": "S1", "product_name": "OptiPlex"}
        env = {"IT_INVENTORY_API_TOKEN": "token", "IT_INVENTORY_API_URL": "https://example.test/gather",
               "IT_INVENTORY_COLLECTOR": "/root/asset_gather.py"}
        with mock.patch.dict(os.environ, env, clear=True), \
             mock.patch.object(agent, "collect", return_value=chassis) as collect, \
             mock.patch.object(agent, "send", return_value={"result": "created", "id": 7}), \
             contextlib.redirect_stdout(io.StringIO()):
            self.assertEqual(agent.main(["--non-interactive"]), 0)
            collect.assert_called_with(Path("/root/asset_gather.py"), None)
            self.assertEqual(agent.main(["--non-interactive", "--collector", "/other/gather.py"]), 0)
            collect.assert_called_with(Path("/other/gather.py"), None)

    def test_prompts_for_firmware_placeholders(self):
        chassis = {
            "manufacturer": "Default string", "type": "Desktop",
            "serial_number": " DEFAULT STRING ", "asset_tag": "Default string"
        }
        with mock.patch("builtins.input", side_effect=["Asus", "Default string", "SER-123"]), \
             contextlib.redirect_stderr(io.StringIO()):
            result = agent.complete_chassis(chassis, {}, interactive=True)
        self.assertEqual(result["manufacturer"], "Asus")
        self.assertEqual(result["serial_number"], "SER-123")
        self.assertEqual(result["asset_tag"], "")

    def test_sends_values_entered_for_placeholders(self):
        chassis = {
            "manufacturer": "Default string", "type": "Desktop",
            "serial_number": "Default string", "asset_tag": "Default string", "product_name": "OptiPlex 7090"
        }
        with mock.patch.dict(os.environ, {"IT_INVENTORY_API_TOKEN": "token"}, clear=True), \
             mock.patch.object(agent, "collect", return_value=chassis), \
             mock.patch("builtins.input", side_effect=["", "", "", "Asus", "SER-123"]), \
             mock.patch.object(agent, "send", return_value={"result": "created", "id": 7}) as send, \
             contextlib.redirect_stdout(io.StringIO()):
            self.assertEqual(agent.main(["--url", "https://example.test/gather"]), 0)
        self.assertEqual(send.call_args.args[2]["manufacturer"], "Asus")
        self.assertEqual(send.call_args.args[2]["serial_number"], "SER-123")

    def test_model_fallback_and_override(self):
        chassis = {"manufacturer": "Dell", "type": "Desktop", "serial_number": "S1", "product_name": "Default string"}
        with mock.patch.dict(os.environ, {"IT_INVENTORY_API_TOKEN": "token"}, clear=True), \
             mock.patch.object(agent, "collect", return_value=chassis), \
             mock.patch.object(agent, "send", return_value={"result": "created", "id": 7}) as send, \
             contextlib.redirect_stdout(io.StringIO()), contextlib.redirect_stderr(io.StringIO()):
            self.assertEqual(agent.main(["--url", "https://example.test/gather", "--non-interactive"]), 1)
            send.assert_not_called()
            self.assertEqual(agent.main(["--url", "https://example.test/gather", "--non-interactive", "--model", "OptiPlex"]), 0)
            self.assertEqual(send.call_args.args[2]["model"], "OptiPlex")
            self.assertNotIn("product_name", send.call_args.args[2])

    def test_prompts_when_product_name_is_missing(self):
        chassis = {"manufacturer": "Dell", "type": "Desktop", "serial_number": "S1"}
        with mock.patch.dict(os.environ, {"IT_INVENTORY_API_TOKEN": "token"}, clear=True), \
             mock.patch.object(agent, "collect", return_value=chassis), \
             mock.patch("builtins.input", side_effect=["OptiPlex 7090", "", "", ""]), \
             mock.patch.object(agent, "send", return_value={"result": "created", "id": 7}) as send, \
             contextlib.redirect_stdout(io.StringIO()):
            self.assertEqual(agent.main(["--url", "https://example.test/gather"]), 0)
            self.assertEqual(send.call_args.args[2]["model"], "OptiPlex 7090")

    def test_model_override_with_product_name(self):
        chassis = {"manufacturer": "Dell", "type": "Desktop", "serial_number": "S1", "product_name": "OptiPlex"}
        with mock.patch.dict(os.environ, {"IT_INVENTORY_API_TOKEN": "token"}, clear=True), \
             mock.patch.object(agent, "collect", return_value=chassis), \
             mock.patch.object(agent, "send", return_value={"result": "updated", "id": 7}) as send, \
             contextlib.redirect_stdout(io.StringIO()):
            self.assertEqual(agent.main(["--url", "https://example.test/gather", "--non-interactive", "--model", "Custom"]), 0)
            self.assertEqual(send.call_args.args[2]["product_name"], "Custom")

    def test_asset_tag_can_replace_missing_serial(self):
        chassis = {"manufacturer": "Asus", "type": "Desktop", "serial_number": "", "asset_tag": "Default string"}
        with mock.patch("builtins.input", side_effect=["", "TAG-123"]):
            result = agent.complete_chassis(chassis, {}, interactive=True)
        self.assertEqual(result["serial_number"], "")
        self.assertEqual(result["asset_tag"], "TAG-123")

    def test_serial_can_be_skipped_if_asset_tag_exists(self):
        chassis = {"manufacturer": "Asus", "type": "Desktop", "serial_number": None, "asset_tag": "TAG-123"}
        with mock.patch("builtins.input", return_value=""):
            result = agent.complete_chassis(chassis, {}, interactive=True)
        self.assertEqual(result["asset_tag"], "TAG-123")

    def test_noninteractive_requires_real_values_or_overrides(self):
        chassis = {"manufacturer": "Default string", "type": "Desktop", "serial_number": "", "asset_tag": ""}
        with self.assertRaisesRegex(ValueError, "Manufacturer"):
            agent.complete_chassis(chassis, {}, interactive=False)
        with self.assertRaisesRegex(ValueError, "serial number or asset tag"):
            agent.complete_chassis(chassis, {"manufacturer": "Asus"}, interactive=False)
        result = agent.complete_chassis(chassis, {"manufacturer": "Asus", "asset_tag": "TAG-123"}, interactive=False)
        self.assertEqual(result["asset_tag"], "TAG-123")

    def test_prompts_for_missing_chassis_type(self):
        chassis = {"manufacturer": "Asus", "type": "Not Specified", "serial_number": "SER-123", "asset_tag": ""}
        with mock.patch("builtins.input", return_value="Desktop"):
            result = agent.complete_chassis(chassis, {}, interactive=True)
        self.assertEqual(result["type"], "Desktop")

    def test_custom_certificate_is_used_for_https(self):
        context = mock.Mock()
        with mock.patch.object(agent.ssl, "create_default_context", return_value=context) as create, \
             mock.patch.object(agent, "build_opener") as opener:
            opener.return_value.open.return_value = io.BytesIO(b'{"id": 1, "result": "created"}')
            self.assertEqual(agent.send("https://example.test/gather", "token", {}, Path("/trusted/cert.pem"))["id"], 1)
            create.assert_called_once_with(cafile="/trusted/cert.pem")


if __name__ == "__main__":
    unittest.main()
