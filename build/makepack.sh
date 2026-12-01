#!/bin/sh
# Builds the zip to install with Dolibarr "Setup > Modules > Deploy/install external app/module":
#   dist/module_mcp-<version>.zip, with everything under mcp/.
# The content is the committed tree of HEAD, without the development files listed in .gitattributes.
# Usage: build/makepack.sh [output folder]   (default: dist)
set -eu

cd "$(dirname "$0")/.."
out="${1:-dist}"

version=$(sed -n "s/^[[:space:]]*\$this->version = '\([^']*\)';.*/\1/p" core/modules/modMcp.class.php)
libversion=$(sed -n "s/^[[:space:]]*define('MCP_VERSION', '\([^']*\)');.*/\1/p" lib/mcp.lib.php)
if [ -z "$version" ] || [ "$version" != "$libversion" ]; then
	echo "Version mismatch: modMcp.class.php '$version', lib/mcp.lib.php '$libversion'." >&2
	exit 1
fi
if ! grep -q "^## $version" ChangeLog.md; then
	echo "ChangeLog.md has no '## $version' section." >&2
	exit 1
fi
if [ -n "$(git status --porcelain)" ]; then
	echo "Warning: uncommitted changes are not in the zip (it is built from HEAD)." >&2
fi

mkdir -p "$out"
zip="$out/module_mcp-$version.zip"
rm -f "$zip"
git archive --format=zip --prefix=mcp/ -o "$zip" HEAD

for f in mcp/core/modules/modMcp.class.php mcp/mcp.php mcp/COPYING mcp/.htaccess; do
	if ! unzip -l "$zip" | grep -q " $f\$"; then
		echo "Missing $f in $zip" >&2
		exit 1
	fi
done
if unzip -l "$zip" | grep -qE " mcp/(tests|vendor|build|\.github)/"; then
	echo "Development files found in $zip" >&2
	exit 1
fi
echo "$zip"
