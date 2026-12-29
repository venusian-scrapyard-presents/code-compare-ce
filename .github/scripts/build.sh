#!/bin/bash
# Builds one recipe of the app and leaves the package in dist/, named after the recipe:
#
#   bash .github/scripts/build.sh macos | linux-gtk-gpu | linux-gtk-cpu | linux-qt-gpu | linux-qt-cpu
#
# The PHP that runs the build decides the PHP that is packaged: PHP_SERIES, thread-safe, since the app's workers are
# threads. Every package comes from Packagist.
set -euo pipefail

RECIPE="${1:?usage: build.sh <recipe>}"
SERIES="${PHP_SERIES:-8.6}"
TOOLS="${RUNNER_TEMP:-$(mktemp -d)}/tools"

if [[ "$(uname -s)" == Darwin ]]; then
    export PATH="/opt/homebrew/bin:$PATH" HOMEBREW_NO_INSTALL_CLEANUP=1 HOMEBREW_NO_ENV_HINTS=1
    PHP="$(brew --prefix)/opt/php@$SERIES-zts/bin/php"
    # Judged by what it left: Homebrew reports a keg it could not link as a failure.
    [[ -x "$PHP" ]] || brew install --quiet "shivammathur/php/php@$SERIES-zts" < /dev/null || true
    [[ -f "$(brew --prefix)/opt/php$SERIES-zts-parallel/parallel.so" ]] \
        || brew install --quiet "php-io-extensions/tap/php$SERIES-zts-parallel" < /dev/null || true
    command -v composer > /dev/null || brew install --quiet composer < /dev/null || true
else
    PHP="$(command -v php)"
fi

COMPOSER="$(command -v composer)" || { echo "Composer is not here" >&2; exit 1; }
"$PHP" -r "exit(PHP_ZTS && str_starts_with(PHP_VERSION, '$SERIES.') ? 0 : 1);" \
    || { echo "$PHP is not a thread-safe PHP $SERIES" >&2; exit 1; }

# The build boots the app once to make its database, and the app does not boot without its worker threads.
"$PHP" -r "exit(extension_loaded('parallel') ? 0 : 1);" || { echo "$PHP has no ext-parallel" >&2; exit 1; }

# The tag, the app and its package say the same version.
VERSION="$("$PHP" -r 'echo json_decode(file_get_contents("build.json"))->version;')"
if [[ "${GITHUB_REF_TYPE:-}" == tag && "$GITHUB_REF_NAME" != "v$VERSION" ]]; then
    echo "The tag is $GITHUB_REF_NAME and build.json says $VERSION" >&2
    exit 1
fi

"$PHP" bin/recipe "$RECIPE" --published
# The extensions are compiled into the app by the build and need not be in the PHP that runs it.
"$PHP" "$COMPOSER" update --no-interaction --no-progress --no-scripts --ignore-platform-req='ext-*'

mkdir -p "$TOOLS"
"$PHP" "$COMPOSER" require --working-dir="$TOOLS" --no-interaction --no-progress --ignore-platform-req='ext-*' venusian/installer venusian/build
"$PHP" "$TOOLS/vendor/bin/venusian" build --no-interaction

mkdir -p dist
for FILE in build/*.dmg build/*.deb; do
    [[ -f "$FILE" ]] || continue
    NAME="$(basename "$FILE")"
    # The Linux builds of a CPU have one package name, so that installing one takes the place of another.
    [[ "$RECIPE" == linux-* ]] && NAME="${NAME%.deb}_${RECIPE#linux-}.deb"
    cp "$FILE" "dist/$NAME"
done
ls -l dist
