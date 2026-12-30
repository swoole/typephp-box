#!/usr/bin/env bash
set -euo pipefail
[[ ${GITHUB_ACTIONS:-} == true && ${RUNNER_ENVIRONMENT:-} == github-hosted ]]
jobs=$(nproc)
export TYPEPHP_DEDICATED_CI=1 BUILD_JOBS=$jobs CMAKE_BUILD_PARALLEL_LEVEL=$jobs
export PHP_COMPILER_JOBS=$jobs CARGO_BUILD_JOBS=$jobs MAKEFLAGS=-j$jobs MFLAGS=-j$jobs
unset GNUMAKEFLAGS NINJAFLAGS PHP_HOME TYPEPHP_GUI_HOME
export PHP_BIN=$(command -v php) TPC=$PWD/.build/compiler/bin/tpc.php PHPX_HOME=$PWD/.build/phpx
php -n -r 'exit(PHP_ZTS && !PHP_DEBUG && PHP_MAJOR_VERSION === 8 && PHP_MINOR_VERSION === 5 ? 0 : 1);'
for test in tests/{phase1,phase2,config-edit}.php; do php "$test"; done
for test in tests/{phase2,config-ui}.js; do node "$test"; done
python3 -B tests/phase4.py
python3 -B scripts/package.py --check

# Prepare a private php-src with a pinned extension. php-builder otherwise
# resolves external extensions from the latest stable PECL release.
export HOME="$RUNNER_TEMP/box-builder"
src="$HOME/.typephp/src"
php_src="$src/php-8.5.14"
if [[ ! -f "$php_src/configure" ]]; then
    mkdir -p "$src"
    archive="$src/php-8.5.14.tar.gz"
    curl -fsSL --retry 3 https://www.php.net/distributions/php-8.5.14.tar.gz -o "$archive"
    echo "d8dc44125cc86137dbd5d8fa15852ecf319705c07d67ee8068656ee385742ca1  $archive" | sha256sum --check
    tar -xzf "$archive" -C "$src"
    mkdir "$php_src/ext/swoole"
    git -C .build/swoole archive HEAD | tar -xf - -C "$php_src/ext/swoole"
    # Swoole MINIT needs the php:// wrapper registered by standard.
    patch -d "$php_src/ext/swoole" -p1 < scripts/patches/swoole-static-standard.patch
    (cd "$php_src" && ./buildconf --force)
fi
export CFLAGS='-O1 -g1' CXXFLAGS='-O1 -g1'
# The Ubuntu CLI loads tokenizer as a shared module. tpg invokes PHP
# with -n. Use the configured build CLI only for the PHP compiler script.
if ! php -n -r 'exit(defined("T_STRING") ? 0 : 1);'; then
    php -r 'exit(defined("T_STRING") ? 0 : 1);'
    export PHP_BIN="$RUNNER_TEMP/box-compiler-php"
    cat > "$PHP_BIN" <<'SH'
#!/bin/sh
if [ "$1" = -n ]; then shift; fi
exec php "$@"
SH
    chmod +x "$PHP_BIN"
fi
if ! python3 -B desktop.py build; then
    for runtime in "$HOME"/.typephp/php-builder/php-*; do
        test -x "$runtime/install/bin/php" || continue
        cat "$runtime/build/.typephp-configure.json"
        grep -E 'SW_THREAD|SW_SOCKETS|ZTS' "$runtime/build/main/php_config.h" || true
        "$runtime/install/bin/php" -n -r 'echo json_encode(get_loaded_extensions());' || echo "Probe exit $?"
        echo
        "$runtime/install/bin/php" -n -d swoole.enable_library=0 -m || echo "Module list exit $?"
        gdb -nx -batch -ex run -ex 'bt 20' --args "$runtime/install/bin/php" -n -r 'echo json_encode(get_loaded_extensions());' || true
    done
    exit 1
fi
runtime_php=("$HOME"/.typephp/php-builder/php-*/install/bin/php)
"${runtime_php[0]}" -n -r 'exit(PHP_ZTS && extension_loaded("swoole") && extension_loaded("sockets") && in_array("php",stream_get_wrappers(),true) ? 0 : 1);'
git diff --exit-code -- types/desktop.d.ts
binary=$PWD/.build/desktop/typephp-box/app/typephp-box
readelf -d "$binary" | grep NEEDED
python3 -B tests/box-data.py "$binary"
python3 -B tests/php-workflow.py "$binary"
# Extract the independent test daemon only. No installation or system services.
(cd "$RUNNER_TEMP" && apt-get download php8.1-fpm && dpkg-deb -x php8.1-fpm_*.deb box-fpm)
python3 -B tests/fpm-linux.py "$binary" "$RUNNER_TEMP/box-fpm/usr/sbin/php-fpm8.1"
python3 -B scripts/package.py --binary "$binary" --deb --php-source "$php_src" --phpx-source "$PHPX_HOME"

# An absolute path to the build tree must not make a missing resource pass.
mv ui "$HOME/ui"
mv vendor "$HOME/vendor"
trap 'mv "$HOME/ui" .; mv "$HOME/vendor" .' EXIT
export TYPEPHP_IPC_SELFTEST=1
timeout 60 "$binary" | tee "$HOME/ipc.log"
grep -Fx EMBEDDED_SELFTEST=ok "$HOME/ipc.log"
unset TYPEPHP_IPC_SELFTEST
mv "$HOME/ui" .
mv "$HOME/vendor" .
trap - EXIT
xvfb-run -a dbus-run-session -- python3 -B tests/phase4-linux.py --gui
