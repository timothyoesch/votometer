#!/usr/bin/env sh
# Fails if the sharp s (U+00DF) appears in any user-facing text.
# Swiss Standard German always writes «ss» (Strasse, gross, schliessen). See PLAN.md §1.
set -eu

cd "$(dirname "$0")/.."

paths=""
for p in lang resources/js resources/views handbuch; do
    [ -e "$p" ] && paths="$paths $p"
done

# shellcheck disable=SC2086
if grep -rnI "ß" $paths \
    --include='*.php' --include='*.json' --include='*.vue' --include='*.ts' \
    --include='*.md' --include='*.blade.php' \
    --exclude-dir=node_modules --exclude-dir=.vitepress/cache --exclude-dir=.vitepress/dist; then
    echo
    echo "Found «ß» in the lines above. Swiss Standard German uses «ss» instead." >&2
    exit 1
fi

echo "No «ß» found."
