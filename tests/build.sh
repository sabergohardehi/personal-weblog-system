#!/bin/sh
# Builds the release package: sh tests/build.sh 1.2.3 [output-dir]
set -eu
version="${1:?version}"
case "$version" in *[!0-9.]*|.*|*.|*..*) echo "bad version: $version" >&2; exit 1;; *.*) ;; *) echo "bad version: $version" >&2; exit 1;; esac
root="$(cd "$(dirname "$0")/.." && pwd)"
out="$(mkdir -p "${2:-$root/dist}" && cd "${2:-$root/dist}" && pwd)"
stage="$(mktemp -d)"
cp -r "$root/index.php" "$root/app" "$root/assets" "$root/README.md" "$root/LICENSE" "$stage/"
mkdir "$stage/data"
cp "$root/data/.htaccess" "$root/data/index.php" "$stage/data/"
printf "<?php\n// Written by the release build.\nreturn '%s';\n" "$version" > "$stage/app/version.php"
rm -f "$out/weblog-$version.zip"
(cd "$stage" && zip -qr -X "$out/weblog-$version.zip" .)
(cd "$out" && sha256sum "weblog-$version.zip" > "weblog-$version.zip.sha256")
rm -rf "$stage"
echo "$out/weblog-$version.zip"
