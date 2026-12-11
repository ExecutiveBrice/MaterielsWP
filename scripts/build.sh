#!/usr/bin/env bash
set -euo pipefail

cd "$(dirname "${BASH_SOURCE[0]}")/.."

mkdir -p dist
archive=$(mktemp dist/.materiels-wp.XXXXXX)
trap 'rm -f "$archive"' EXIT

zip -qr - materiels-wp -x '*.DS_Store' > "$archive"
chmod 644 "$archive"
mv -f "$archive" dist/materiels-wp.zip
printf '%s\n' 'dist/materiels-wp.zip'
