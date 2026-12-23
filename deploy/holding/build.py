"""Build a single temporary Worker module from existing repository brand assets."""
import base64
import json
import sys
from pathlib import Path

root = Path(__file__).resolve().parents[2]
template = root / 'deploy/holding/worker.mjs'
items = {
    '/assets/logo.svg': ('public/brand/logo.svg', 'image/svg+xml'),
    '/assets/icon.png': ('public/android-chrome-192x192.png', 'image/png'),
    '/assets/manrope.woff2': ('public/fonts/manrope.woff2', 'font/woff2'),
    '/assets/newsreader.woff2': ('public/fonts/newsreader.woff2', 'font/woff2'),
}
assets = {url: {'type': kind, 'base64': base64.b64encode((root / file).read_bytes()).decode()} for url, (file, kind) in items.items()}
source = template.read_text(encoding='utf-8')
assert source.count('__HOLDING_ASSETS__') == 1
out = Path(sys.argv[1])
out.write_text(source.replace('__HOLDING_ASSETS__', json.dumps(assets, separators=(',', ':'))), encoding='utf-8')
