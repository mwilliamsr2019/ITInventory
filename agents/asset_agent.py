#!/usr/bin/env python3
"""Send an Asset_Gather chassis report to IT Inventory."""

import argparse
import getpass
import json
import os
from pathlib import Path
import ssl
import subprocess
import sys
import tempfile
from urllib.error import HTTPError, URLError
from urllib.parse import urlsplit
from urllib.request import HTTPRedirectHandler, HTTPSHandler, Request, build_opener


DEFAULTS = {
    "use_case": "Desktop",
    "location": "BLDG/225",
    "site": "Gaithersburg",
}

PLACEHOLDERS = {
    "not specified", "not applicable", "not available", "none", "unknown",
    "default string", "to be filled by o.e.m.", "to be filled by oem",
    "system serial number", "no asset tag", "n/a", "na", "null",
}


class NoRedirect(HTTPRedirectHandler):
    def redirect_request(self, req, fp, code, msg, headers, newurl):
        return None


def validate_url(url):
    parts = urlsplit(url)
    if parts.username is not None or parts.password is not None or parts.fragment:
        raise ValueError("API URL must not contain credentials or a fragment")
    if parts.scheme != "https" and not (
        parts.scheme == "http" and parts.hostname in ("localhost", "127.0.0.1", "::1")
    ):
        raise ValueError("API URL must use HTTPS (HTTP is allowed only on loopback)")
    if not parts.hostname:
        raise ValueError("API URL must include a host")
    return url


def collect(collector, report):
    if report:
        return json.loads(Path(report).read_text(encoding="utf-8"))
    with tempfile.TemporaryDirectory(prefix="it-inventory-") as directory:
        subprocess.run(
            [sys.executable, str(collector), "--output-dir", directory],
            check=True,
        )
        return json.loads((Path(directory) / "chassis.json").read_text(encoding="utf-8"))


def usable(value):
    return isinstance(value, str) and value.strip() != "" and value.strip().casefold() not in PLACEHOLDERS


def prompt_value(message, allow_blank=False):
    while True:
        value = input(message).strip()
        if (allow_blank and not value) or usable(value):
            return value
        print("Enter a real value, not a firmware placeholder.", file=sys.stderr)


def complete_chassis(chassis, overrides, interactive):
    data = {}
    for key in ("manufacturer", "type", "serial_number", "asset_tag"):
        value = overrides.get(key)
        if value is None:
            value = chassis.get(key, "")
        data[key] = value.strip() if usable(value) else ""

    for key, label in (("manufacturer", "Manufacturer"), ("type", "Chassis type")):
        if not data[key]:
            if not interactive:
                raise ValueError(f"{label} is missing or a firmware placeholder; provide an override.")
            data[key] = prompt_value(f"{label} (required): ")

    if not data["serial_number"] and interactive:
        data["serial_number"] = prompt_value("Serial number (leave blank to use an asset tag): ", allow_blank=True)
    if not data["serial_number"] and not data["asset_tag"]:
        if not interactive:
            raise ValueError("A usable serial number or asset tag is required; use --serial-number or --asset-tag.")
        data["asset_tag"] = prompt_value("Asset tag (required if no serial number): ")
    return data


def send(url, token, data, ca_file=None):
    request = Request(
        validate_url(url),
        data=json.dumps(data).encode("utf-8"),
        headers={
            "Authorization": "Bearer " + token,
            "Content-Type": "application/json",
            "Accept": "application/json",
        },
        method="POST",
    )
    context = ssl.create_default_context(cafile=str(ca_file)) if ca_file else ssl.create_default_context()
    with build_opener(NoRedirect(), HTTPSHandler(context=context)).open(request, timeout=30) as response:
        return json.load(response)


def main(argv=None):
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--url", default=os.environ.get("IT_INVENTORY_API_URL"))
    parser.add_argument("--collector", type=Path, default=Path(os.environ.get("IT_INVENTORY_COLLECTOR", "asset_gather.py")))
    parser.add_argument("--report", type=Path, help="send an existing chassis.json instead of running the collector")
    parser.add_argument("--ca-file", type=Path, default=os.environ.get("IT_INVENTORY_CA_FILE"),
                        help="trusted certificate or CA bundle for HTTPS")
    parser.add_argument("--non-interactive", action="store_true", help="use defaults without prompting")
    parser.add_argument("--manufacturer", default=os.environ.get("IT_INVENTORY_MANUFACTURER"))
    parser.add_argument("--chassis-type", default=os.environ.get("IT_INVENTORY_CHASSIS_TYPE"))
    parser.add_argument("--serial-number", default=os.environ.get("IT_INVENTORY_SERIAL_NUMBER"))
    parser.add_argument("--asset-tag", default=os.environ.get("IT_INVENTORY_ASSET_TAG"))
    parser.add_argument("--model", default=os.environ.get("IT_INVENTORY_MODEL"))
    for key in DEFAULTS:
        parser.add_argument("--" + key.replace("_", "-"), default=os.environ.get("IT_INVENTORY_" + key.upper()))
    args = parser.parse_args(argv)
    try:
        url = args.url or (input("Inventory API URL: ").strip() if not args.non_interactive else "")
        if not url:
            raise ValueError("API URL is required")
        validate_url(url)
        token = os.environ.get("IT_INVENTORY_API_TOKEN", "")
        if not token and not args.non_interactive:
            token = getpass.getpass("Inventory API token: ")
        if not token:
            raise ValueError("Set IT_INVENTORY_API_TOKEN")
        chassis = collect(args.collector, args.report)
        if not isinstance(chassis, dict):
            raise ValueError("Chassis report must be a JSON object")
        model = args.model if args.model is not None else chassis.get("product_name", "")
        if not usable(model):
            if args.non_interactive:
                raise ValueError("Product name is missing or a firmware placeholder; use --model.")
            model = prompt_value("Model (required; product name unavailable): ")
        model = model.strip()
        metadata = {"model": model}
        for key, default in DEFAULTS.items():
            value = getattr(args, key)
            if not value and not args.non_interactive:
                value = input(f"{key.replace('_', ' ').title()} [{default}]: ").strip()
            metadata[key] = value or default
        payload = complete_chassis(chassis, {
            "manufacturer": args.manufacturer,
            "type": args.chassis_type,
            "serial_number": args.serial_number,
            "asset_tag": args.asset_tag,
        }, not args.non_interactive)
        payload.update(metadata)
        if usable(chassis.get("product_name")):
            payload["product_name"] = model
        result = send(url, token, payload, ca_file=args.ca_file)
        print(f"Inventory item {result['result']}: {result['id']}")
        return 0
    except HTTPError as exc:
        try:
            message = json.loads(exc.read(4096)).get("error", "Request failed")
        except (ValueError, AttributeError):
            message = "Request failed"
        print(f"Inventory API error ({exc.code}): {message}", file=sys.stderr)
    except (EOFError, OSError, ValueError, KeyError, subprocess.CalledProcessError, URLError) as exc:
        print(f"Asset agent failed: {exc}", file=sys.stderr)
    return 1


if __name__ == "__main__":
    sys.exit(main())
