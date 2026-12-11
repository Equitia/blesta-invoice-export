#!/usr/bin/env bash
# Build an installable ZIP: dist/invoice_export-<version>.zip
# The archive contains a single "invoice_export/" folder to upload into Blesta's plugins/ directory.
set -euo pipefail

cd "$(dirname "$0")/.."
version=$(php -r 'echo json_decode(file_get_contents("plugins/invoice_export/config.json"), true)["version"];')
out="dist/invoice_export-${version}.zip"

mkdir -p dist
rm -f "$out"
(cd plugins && zip -qr -X "../$out" invoice_export -x '*.DS_Store')
echo "$out"
