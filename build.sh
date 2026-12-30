#!/usr/bin/env bash
# Builds dist/turmite.zip from the last commit. The folder in the zip is the plugin folder in payment/gateway/.
set -euo pipefail
cd "$(dirname "$0")"
mkdir -p dist
rm -f dist/turmite.zip
git archive --format=zip --prefix=turmite/ -o dist/turmite.zip HEAD
echo dist/turmite.zip
