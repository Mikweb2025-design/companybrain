#!/usr/bin/env bash
# Builds dist/companybrain-<version>.tar.gz (top folder "companybrain") ready to unpack into custom_apps/. Prints the path.
set -euo pipefail
cd "$(dirname "$0")/.."
ROOT="$(pwd)"
OUT="${1:-$ROOT/dist}"
VERSION="$(sed -n 's:.*<version>\(.*\)</version>.*:\1:p' appinfo/info.xml | head -n1)"
python3 bin/build-css.py >/dev/null
find lib appinfo templates -name '*.php' -print0 | xargs -0 -n1 php -l >/dev/null
for f in js/*.js; do node --check "$f"; done
php tests/run.php >/dev/null
xmllint --noout appinfo/info.xml
# the App Store validates info.xml against its schema (element ORDER matters); bin/info.xsd is a copy of https://apps.nextcloud.com/schema/apps/info.xsd
xmllint --noout --schema bin/info.xsd appinfo/info.xml
# the App Store rejects summaries longer than 128 characters
python3 - <<'PY'
import re,sys
s=open('appinfo/info.xml',encoding='utf-8').read()
bad=[(len(m.group(2)),m.group(1).strip() or 'en') for m in re.finditer(r'<summary([^>]*)>(.*?)</summary>',s,re.S) if len(m.group(2))>128]
if bad: sys.exit('info.xml summary too long (max 128): %s' % bad)
PY

STAGE="$(mktemp -d)"; trap 'rm -rf "$STAGE"' EXIT
DEST="$STAGE/companybrain"; mkdir -p "$DEST" "$OUT"
for item in appinfo lib js css img templates l10n LICENSE README.md CHANGELOG.md; do [ -e "$item" ] && cp -R "$item" "$DEST/"; done
find "$DEST" -name '.DS_Store' -delete
# hygiene: no personal names, hosts or private test data in the package
REPO_URL="https://github.com/Mikweb2025-design/companybrain"   # the only allowed public reference
PATTERN="$(printf 'dan%s|mich%s|mik%s|strato%s|cbtest|live\.' iele elin web server)"
# the public donate button in the README (PayPal address, plain and URL-encoded)
DONATE="$(printf 'info(@|%%40)dan%s-mich%s\\.com' iele elin)"
LEAK=0
while IFS= read -r -d '' f; do
	if LC_ALL=C sed -E -e "s#$DONATE##g" -e "s#$REPO_URL##g" -e "s#https://raw.githubusercontent.com/Mikweb2025-design/companybrain/##g" "$f" | grep -qiaE "$PATTERN"; then echo "forbidden reference in: $f" >&2; LEAK=1; fi
done < <(find "$DEST" -type f -print0)
[ "$LEAK" = 0 ] || exit 1
TGZ="$OUT/companybrain-$VERSION.tar.gz"
COPYFILE_DISABLE=1 tar --no-xattrs --no-mac-metadata -czf "$TGZ" -C "$STAGE" companybrain 2>/dev/null || COPYFILE_DISABLE=1 tar -czf "$TGZ" -C "$STAGE" companybrain
echo "$TGZ"
