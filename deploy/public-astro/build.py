#!/usr/bin/env python3
"""Build the public-only Astro holding site outside the prototype's docs tree."""
from __future__ import annotations

import argparse
import base64
import hashlib
import json
import os
from pathlib import Path
import shutil
import subprocess
import tempfile

HERE = Path(__file__).resolve().parent
REPO = HERE.parents[1]
PROTOTYPE = REPO / "docs/prototype-v11/prototype"
PUBLIC_ROOTS = ("/brand/", "/fonts/", "/images/", "/_astro/")
FORBIDDEN = (b"/api/public", b"/api/brief", b"/office/", b"contact@elcomware.example", b"demo-seed")


def build(output: Path) -> None:
    if output.exists():
        raise SystemExit("Choose a new empty destination; this builder never overwrites releases.")
    if not (PROTOTYPE / "package-lock.json").is_file():
        raise SystemExit("The versioned Astro prototype is missing.")
    with tempfile.TemporaryDirectory(prefix="elcomware-public-astro-") as temporary:
        root = Path(temporary)
        app = root / "source"
        shutil.copytree(
            PROTOTYPE, app,
            ignore=shutil.ignore_patterns("node_modules", "dist", ".astro", ".git", ".env*"),
        )
        subprocess.run(
            ["patch", "--batch", "--forward", "-p1", "-i", str(HERE / "curated-source.patch")],
            cwd=app, check=True,
        )
        shutil.rmtree(app / "public/downloads", ignore_errors=True)
        if (app / "src/pages/office.astro").exists():
            raise SystemExit("Public build must not contain an office route.")
        for name in ("robots.txt", "sitemap.xml"):
            shutil.copyfile(HERE / name, app / "public" / name)
        for lang in ("en", "fr"):
            name = f"share-{lang}.jpg"
            shutil.copyfile(HERE / name, app / "public/brand" / name)
        shutil.copyfile(HERE / "hero.mp4", app / "public/images/elcomware.mp4")
        env = os.environ.copy()
        env.update(ASTRO_TELEMETRY_DISABLED="1", XDG_CONFIG_HOME=str(root / "config"))
        # The original npm build also generates a demo seed; do not invoke it.
        subprocess.run(
            ["npm", "ci", "--ignore-scripts", "--no-audit", "--no-fund"], cwd=app, env=env, check=True,
        )
        subprocess.run([str(app / "node_modules/.bin/astro"), "build"], cwd=app, env=env, check=True)
        dist = app / "dist"
        manifest = {}
        for file in sorted(dist.rglob("*")):
            if not file.is_file():
                continue
            path = "/" + file.relative_to(dist).as_posix()
            if not (path.endswith(".html") or path in ("/robots.txt", "/sitemap.xml") or path.startswith(PUBLIC_ROOTS)):
                raise SystemExit(f"Unexpected public asset: {path}")
            if path.startswith("/office") or path.endswith((".map", ".json")):
                raise SystemExit(f"Unexpected prototype payload: {path}")
            data = file.read_bytes()
            if file.suffix in (".html", ".js") and any(marker in data for marker in FORBIDDEN):
                raise SystemExit(f"Demo-only content in {path}")
            digest = hashlib.sha256(base64.b64encode(data) + file.suffix.lstrip(".").encode()).hexdigest()
            manifest[path] = {"hash": digest[:32], "size": len(data)}
        pages = [p for p in manifest if p.endswith(".html")]
        if len(pages) != 18 or "/index.html" not in manifest or "/404.html" not in manifest:
            raise SystemExit("Public page inventory changed; review before release.")
        output.mkdir(parents=True)
        shutil.copytree(dist, output / "dist")
        (output / "asset-manifest.json").write_text(json.dumps(manifest, indent=2) + "\n")
        print(f"Public-only site: {len(pages)} HTML pages, {len(manifest)} assets.")


if __name__ == "__main__":
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("output", type=Path, help="A new output directory")
    build(parser.parse_args().output.resolve())
