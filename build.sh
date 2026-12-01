#!/bin/sh
# Builds dist/novaposhta_picker.ocmod.zip for Extensions > Installer (OpenCart 3.0.x)
set -e
cd "$(dirname "$0")"
mkdir -p dist
rm -f dist/novaposhta_picker.ocmod.zip
zip -r -X -D -q dist/novaposhta_picker.ocmod.zip install.xml upload
echo "dist/novaposhta_picker.ocmod.zip"
