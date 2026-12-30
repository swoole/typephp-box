#!/usr/bin/env bash
# 生成 macOS .app bundle。直接双击 Unix 可执行文件 typephp-flyenv 会被
# Finder 交给 Terminal.app 打开；打包成 .app 后才能像普通 GUI 应用启动。
set -euo pipefail

if [ "$(uname -s)" != "Darwin" ]; then
    echo "此脚本只能在 macOS 上运行" >&2
    exit 1
fi

ROOT="$(cd "$(dirname "$0")/.." && pwd)"
TPC="${TPC:-$ROOT/../compiler/bin/tpc.php}"
BUILD_DIR="${BUILD_DIR:-$ROOT/.build/macos}"
OUT="${1:-$ROOT/dist/TypePHP FlyEnv.app}"
BIN="$BUILD_DIR/typephp-flyenv"
if [ -e "$OUT" ]; then
    echo "输出目录已存在，请指定新的 .app 路径 $OUT" >&2
    exit 1
fi
python3 -B "$ROOT/scripts/package.py" --check

# 编译器需要带 libphp.dylib/libphp.a 的宿主 PHP；Homebrew 的 php 通常不带嵌入库。
if [ -z "${PHP_BIN:-}" ]; then
    for candidate in "$HOME"/.phpbrew/php/*/bin/php; do
        if [ -f "$(dirname "$(dirname "$candidate")")/lib/libphp.dylib" ]; then
            PHP_BIN="$candidate"
            PHP_VERSION="$(basename "$(dirname "$(dirname "$candidate")")" | sed -E 's/^php-([0-9]+\.[0-9]+).*/\1/')"
            break
        fi
    done
    PHP_BIN="${PHP_BIN:-$(command -v php)}"
fi

if [ ! -f "$TPC" ]; then
    echo "找不到 TypePHP 编译器: $TPC（可用 TPC=... 覆盖）" >&2
    exit 1
fi

# 编译器需要带 libphpx.dylib / libphpx.a 的 phpx 安装；自动探测常见位置。
if [ -z "${PHPX_HOME:-}" ]; then
    for candidate in "$ROOT"/../phpx "$HOME"/workspace/phpx \
                     "$ROOT"/../compiler/vendor/swoole/phpx; do
        if [ -f "$candidate/lib/libphpx.dylib" ] || [ -f "$candidate/lib/libphpx.a" ]; then
            PHPX_HOME="$candidate"
            break
        fi
    done
fi
if [ -n "${PHPX_HOME:-}" ]; then
    export PHPX_HOME
fi

PHP_VERSION_ARGS=()
if [ -n "${PHP_VERSION:-}" ]; then
    PHP_VERSION_ARGS=(--php-version "$PHP_VERSION")
fi

mkdir -p "$BUILD_DIR"
jobs=1
if [ "${TYPEPHP_DEDICATED_CI:-0}" = 1 ]; then
    jobs="$(sysctl -n hw.logicalcpu)"
fi
export PHP_COMPILER_JOBS="$jobs" CMAKE_BUILD_PARALLEL_LEVEL="$jobs" CARGO_BUILD_JOBS="$jobs"
export MAKEFLAGS="-j$jobs" MFLAGS="-j$jobs"
unset GNUMAKEFLAGS NINJAFLAGS

echo "使用 PHP $PHP_BIN"
"$PHP_BIN" -n "$TPC" "$ROOT/project.macos.yml" --job "$jobs" --no-color \
    "${PHP_VERSION_ARGS[@]}" --build-dir "$BUILD_DIR" -o "$BIN"

args=(--binary "$BIN" --app "$OUT" --runtime-dir "$(dirname "$PHP_BIN")/../lib")
if [ -n "${PHPX_HOME:-}" ]; then
    args+=(--runtime-dir "$PHPX_HOME/lib")
fi
if [ -n "${CODESIGN_IDENTITY:-}" ]; then
    args+=(--identity "$CODESIGN_IDENTITY")
fi
if [ -n "${NOTARY_PROFILE:-}" ]; then
    args+=(--notary-profile "$NOTARY_PROFILE")
fi
python3 -B "$ROOT/scripts/package.py" "${args[@]}"
echo "启动命令为 open \"$OUT\""
