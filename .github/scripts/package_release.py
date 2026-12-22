"""Build minepilot-<version>.zip from the minepilot/ folder.

Usage: python .github/scripts/package_release.py <output-dir>

The zip has one top-level folder "minepilot/", which Pelican's plugin import accepts. Tests, CI files,
dev tool configs and the update feed are left out, and plugin.json is written without "meta".
"""

import json
import sys
import zipfile
from pathlib import Path

PLUGIN_DIR = Path(__file__).resolve().parents[2] / "minepilot"
SKIP_DIRS = {"tests", "vendor", "node_modules", "docs/reviews"}
SKIP_FILES = {"pint.json", "phpstan.neon", "update.json"}


def included(relative: Path) -> bool:
    if any(part.startswith(".") for part in relative.parts) or relative.name in SKIP_FILES:
        return False
    parents = {parent.as_posix() for parent in relative.parents}
    return not parents & SKIP_DIRS


def main() -> None:
    if len(sys.argv) != 2:
        sys.exit(__doc__)

    manifest = json.loads((PLUGIN_DIR / "plugin.json").read_text(encoding="utf-8"))
    manifest.pop("meta", None)
    version = manifest["version"]

    feed = json.loads((PLUGIN_DIR / "update.json").read_text(encoding="utf-8"))["*"]
    name = f"minepilot-{version}.zip"
    if feed["version"] != version or not feed["download_url"].endswith(f"/v{version}/{name}"):
        sys.exit("update.json does not match the version in plugin.json")

    output = Path(sys.argv[1])
    output.mkdir(parents=True, exist_ok=True)

    with zipfile.ZipFile(output / name, "w", zipfile.ZIP_DEFLATED) as archive:
        for path in sorted(PLUGIN_DIR.rglob("*")):
            relative = path.relative_to(PLUGIN_DIR)
            if not path.is_file() or not included(relative):
                continue
            target = f"minepilot/{relative.as_posix()}"
            if relative.as_posix() == "plugin.json":
                # "{}" must stay an object: json.dumps keeps empty dicts as such.
                archive.writestr(target, json.dumps(manifest, indent=2) + "\n")
            else:
                archive.write(path, target)

    print(output / name)


if __name__ == "__main__":
    main()
