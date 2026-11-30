#!/bin/bash
# Build a release ONLY from a clean git tag. Usage: tools/release.sh 0.15.4
# Does: checks → manifest.json → commit → tag → zip from the tag (git archive) → verifies the zip.
# Does NOT push. Pushing the tag is what rolls the update out to every site, so do that last,
# after dev.splet99.si and the canary sites (see RELEASING.md).
set -euo pipefail
cd "$(dirname "$0")/.."

V="${1:?usage: tools/release.sh X.Y.Z}"
MAIN=$(ls splet99-*.php)
SLUG="${MAIN%.php}"
UP=$(echo "${SLUG#splet99-}" | tr a-z A-Z)
ZIP="../$SLUG.zip"

[ "$(git branch --show-current)" = main ] || { echo "Not on main"; exit 1; }
[ -z "$(git status --porcelain)" ] || { echo "Uncommitted changes — commit or stash them first"; git status --short; exit 1; }
git rev-parse -q --verify "refs/tags/v$V" >/dev/null && { echo "Tag v$V already exists"; exit 1; }
grep -qE "^\s*\*\s*Version:\s*$V\s*$" "$MAIN" || { echo "Version header in $MAIN is not $V"; exit 1; }
grep -q "define( 'SPLET99_${UP}_VERSION', '$V' );" "$MAIN" || { echo "SPLET99_${UP}_VERSION in $MAIN is not $V"; exit 1; }

# PHP syntax: real php -l if installed, otherwise the node parser if there is one.
if command -v php >/dev/null; then
  git ls-files '*.php' | while read -r f; do php -l "$f" >/dev/null || { echo "Syntax error: $f"; exit 1; }; done
elif [ -n "${PHP_CHECK:-}" ]; then
  node "$PHP_CHECK" $(git ls-files '*.php')
else
  echo "WARNING: no php binary and no PHP_CHECK parser — syntax NOT checked"
fi

python3 tools/manifest.py
if [ -n "$(git status --porcelain manifest.json)" ]; then
  git add manifest.json
  git commit -q -m "manifest.json za $V"
fi

git tag "v$V"
rm -f "$ZIP"
git archive --format=zip --prefix="$SLUG/" -o "$ZIP" "v$V"

TMP=$(mktemp -d)
unzip -q "$ZIP" -d "$TMP"
python3 tools/manifest.py check "$TMP/$SLUG"
rm -rf "$TMP"

echo
echo "Built $ZIP from tag v$V (not pushed)."
echo "Next: install the zip on dev.splet99.si, then 2–3 canary sites, then: git push origin main v$V"
