#!/usr/bin/env bash
set -euo pipefail
[[ ${GITHUB_ACTIONS:-} == true && ${RUNNER_ENVIRONMENT:-} == github-hosted ]]
case "$RUNNER_OS" in
    Linux) jobs=$(nproc) ;;
    macOS)
        jobs=$(sysctl -n hw.logicalcpu)
        # The private PHPX CMake build does not inherit Autoconf CPPFLAGS.
        gmp=$(brew --prefix gmp)
        mpfr=$(brew --prefix mpfr)
        export CPLUS_INCLUDE_PATH="$gmp/include:$mpfr/include${CPLUS_INCLUDE_PATH:+:$CPLUS_INCLUDE_PATH}"
        export LIBRARY_PATH="$gmp/lib:$mpfr/lib${LIBRARY_PATH:+:$LIBRARY_PATH}"
        ;;
    *) exit 1 ;;
esac
export TYPEPHP_DEDICATED_CI=1 BUILD_JOBS=$jobs CMAKE_BUILD_PARALLEL_LEVEL=$jobs
export PHP_COMPILER_JOBS=$jobs CARGO_BUILD_JOBS=$jobs MAKEFLAGS=-j$jobs MFLAGS=-j$jobs
unset GNUMAKEFLAGS NINJAFLAGS PHP_HOME TYPEPHP_GUI_HOME enable_swoole_thread
export PHP_BIN=$(command -v php) TPC=$PWD/.build/compiler/bin/tpc.php PHPX_HOME=$PWD/.build/phpx
php -n -r 'exit(PHP_ZTS && !PHP_DEBUG && PHP_MAJOR_VERSION === 8 && PHP_MINOR_VERSION === 5 ? 0 : 1);'
for test in tests/{phase1,phase2,config-edit}.php; do php "$test"; done
for test in tests/{phase1-webview,phase2,config-ui}.js; do node "$test"; done
python3 -B tests/composer.py
python3 -B tests/phase4.py
python3 -B scripts/package.py --check

# Prepare a private php-src with a pinned extension. php-builder otherwise
# resolves external extensions from the latest stable PECL release.
export HOME="$RUNNER_TEMP/box-builder"
bash scripts/prepare-php.sh .build/swoole
php_src="$HOME/.typephp/src/php-8.5.14"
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
verify_runtime() {
    local runtime=$1
    test -s "$runtime/runtime.json" && grep -q -- '"--enable-swoole-thread"' "$runtime/runtime.json" &&
        "$runtime/install/bin/php" -n -r '
        exit(PHP_ZTS && extension_loaded("swoole") && extension_loaded("sockets") &&
             in_array("php", stream_get_wrappers(), true) ? 0 : 1);
    ' && echo "verified=true" >> "$GITHUB_OUTPUT"
}
if ! python3 -B desktop.py build; then
    for runtime in "$HOME"/.typephp/php-builder/php-*; do
        test -x "$runtime/install/bin/php" || continue
        if verify_runtime "$runtime"; then continue; fi
        cat "$runtime/build/.typephp-configure.json"
        grep -E 'SW_THREAD|SW_SOCKETS|ZTS' "$runtime/build/main/php_config.h" || true
        "$runtime/install/bin/php" -n -r 'echo json_encode(get_loaded_extensions());' || echo "Probe exit $?"
        echo
        "$runtime/install/bin/php" -n -d swoole.enable_library=0 -m || echo "Module list exit $?"
        if command -v gdb >/dev/null; then
            gdb -nx -batch -ex run -ex 'bt 20' --args "$runtime/install/bin/php" -n -r 'echo json_encode(get_loaded_extensions());' || true
        fi
    done
    exit 1
fi
runtimes=("$HOME"/.typephp/php-builder/php-*)
[[ ${#runtimes[@]} -eq 1 ]]
verify_runtime "${runtimes[0]}"
"$PHP_BIN" -n "$TPC" tests/embed-fds/project.yml --job "$jobs" --no-color --no-progress \
    --build-dir "$PWD/.build/fd-probe" -o "$PWD/.build/embed-fds"
python3 -B tests/embed-fds/check.py "${runtimes[0]}/install/bin/php" .build/embed-fds
git diff --exit-code -- types/desktop.d.ts
binary=$PWD/.build/desktop/typephp-box/app/typephp-box
python3 -B tests/box-data.py "$binary"
python3 -B tests/php-workflow.py "$binary"
package=(--binary "$binary" --php-source "$php_src" --phpx-source "$PHPX_HOME")
if [[ $RUNNER_OS == Linux ]]; then
    readelf -d "$binary" | grep NEEDED
    # Extract the independent test daemon only. No installation or system services.
    (cd "$RUNNER_TEMP" && apt-get download php8.1-fpm && dpkg-deb -x php8.1-fpm_*.deb box-fpm)
    python3 -B tests/fpm-linux.py "$binary" "$RUNNER_TEMP/box-fpm/usr/sbin/php-fpm8.1"
    package+=(--deb)
else
    otool -L "$binary"
fi
python3 -B scripts/package.py "${package[@]}"

# An absolute path to the build tree must not make a missing resource pass.
mv ui "$HOME/ui"
mv vendor "$HOME/vendor"
trap 'mv "$HOME/ui" .; mv "$HOME/vendor" .' EXIT
export TYPEPHP_IPC_SELFTEST=1
python3 -c 'import subprocess,sys; subprocess.run([sys.argv[1]],timeout=60,check=True)' "$binary" | tee "$HOME/ipc.log"
grep -Fx EMBEDDED_SELFTEST=ok "$HOME/ipc.log"
unset TYPEPHP_IPC_SELFTEST
mv "$HOME/ui" .
mv "$HOME/vendor" .
trap - EXIT
if [[ $RUNNER_OS == Linux ]]; then
    xvfb-run -a dbus-run-session -- python3 -B tests/phase4-linux.py --gui
fi
