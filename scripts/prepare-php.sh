#!/usr/bin/env bash
# Prepare only the private source tree consumed by php-builder. Run with
# a dedicated build HOME and a checkout of swoole/swoole-src (currently master).
set -euo pipefail
swoole=${1:?Supply a Swoole git checkout}
revision=$(git -C "$swoole" rev-parse --verify 'HEAD^{commit}')
echo "Preparing PHP 8.5.14 with swoole/swoole-src@$revision"
src="$HOME/.typephp/src"
target="$src/php-8.5.14"
marker="$target/.box-source"
if [[ -e "$target" ]]; then
    if [[ -f "$marker" && $(cat "$marker") == "$revision" && -f "$target/configure" ]]; then
        exit 0
    fi
    echo "Use a fresh build HOME. Existing PHP sources at $target will not be modified." >&2
    exit 1
fi
mkdir -p "$src"
work=$(mktemp -d "$src/.box-prepare.XXXXXXXX")
trap 'rm -rf -- "$work"' EXIT
archive="$work/php.tar.gz"
curl -fsSL --retry 3 https://www.php.net/distributions/php-8.5.14.tar.gz -o "$archive"
echo "d8dc44125cc86137dbd5d8fa15852ecf319705c07d67ee8068656ee385742ca1  $archive" | shasum -a 256 -c -
tar -xzf "$archive" -C "$work"
php_src="$work/php-8.5.14"
mkdir "$php_src/ext/swoole"
git -C "$swoole" archive "$revision" | tar -xf - -C "$php_src/ext/swoole"
(cd "$php_src" && ./buildconf --force)
printf '%s\n' "$revision" > "$php_src/.box-source"
mv "$php_src" "$target"
