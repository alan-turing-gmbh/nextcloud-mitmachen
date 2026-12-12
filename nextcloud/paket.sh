#!/usr/bin/env bash
# Packt die App „Mitmachen“ für eine andere Nextcloud (ohne Tests, mit gebauten öffentlichen Seiten).
# Ergebnis: dist/mitmachen-<version>.tar.gz
set -euo pipefail
cd "$(dirname "$0")"

# Die öffentlichen Seiten (React) frisch bauen
(cd ../frontend && npm run build:nextcloud >/dev/null)
test -f mitmachen/oeffentlich/mitmachen.js

version=$(sed -n 's:.*<version>\(.*\)</version>.*:\1:p' mitmachen/appinfo/info.xml)
mkdir -p dist
datei="dist/mitmachen-$version.tar.gz"
tar --exclude='mitmachen/tests' --owner=0 --group=0 -czf "$datei" mitmachen
echo "$(pwd)/$datei"
