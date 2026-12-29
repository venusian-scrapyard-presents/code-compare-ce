#!/bin/bash
# Installs the package in dist/ on each release given, in the release's own container, and has the app say that it
# starts there:
#
#   bash .github/scripts/installs.sh ubuntu:24.04 ubuntu:26.04
set -euo pipefail

for IMAGE in "$@"; do
    echo "== $IMAGE"
    docker run --rm -v "$PWD/dist:/dist:ro" "$IMAGE" bash -euc '
        export DEBIAN_FRONTEND=noninteractive
        apt-get update -qq
        apt-get install -y -qq --no-install-recommends /dist/*.deb > /dev/null
        BINARY=$(find /usr/lib/codecompare-ce -maxdepth 1 -type f -perm -u+x | head -1)
        MISSING=$(ldd "$BINARY" | grep "not found" || true)
        [ -z "$MISSING" ] || { echo "$MISSING" >&2; exit 1; }
        HOME=$(mktemp -d) "$BINARY" "phar:///usr/lib/codecompare-ce/codecompare-ce.phar/.venusian-boot-check.php"
    '
done
