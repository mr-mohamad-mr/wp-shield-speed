#!/usr/bin/env bash
# Builds a release zip (wp-shield-speed/ folder, no tests or tooling) from the committed files.
# The plugin ships its own PSR-4 fallback loader, so no vendor/ directory is needed at runtime.
# Usage: bin/build-zip.sh [output-dir]
set -euo pipefail

cd "$(dirname "$0")/.."
out=${1:-build}
version=$(grep -m1 "^ \* Version:" wp-shield-speed.php | sed 's/.*Version:[[:space:]]*//')
mkdir -p "$out"
git archive --format=zip --prefix=wp-shield-speed/ -o "$out/wp-shield-speed-${version}.zip" HEAD
echo "Built $out/wp-shield-speed-${version}.zip"
