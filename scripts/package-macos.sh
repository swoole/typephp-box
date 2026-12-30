#!/usr/bin/env bash
# 生成 macOS .app bundle。直接双击 Unix 可执行文件 typephp-box 会被
# Finder 交给 Terminal.app 打开；打包成 .app 后才能像普通 GUI 应用启动。
set -euo pipefail

if [ "$(uname -s)" != "Darwin" ]; then
    echo "此脚本只能在 macOS 上运行" >&2
    exit 1
fi

ROOT="$(cd "$(dirname "$0")/.." && pwd)"
BUILD_DIR="${BUILD_DIR:-$ROOT/.build/macos}"
OUT="${1:-$ROOT/dist/TypePHP Box.app}"
BIN="$BUILD_DIR/typephp-box"
if [ -e "$OUT" ]; then
    echo "输出目录已存在，请指定新的 .app 路径 $OUT" >&2
    exit 1
fi
python3 -B "$ROOT/scripts/package.py" --check

# php-builder compiles the private ZTS runtime from source.
python3 -B "$ROOT/desktop.py" build --output-dir "$BUILD_DIR"
args=(--binary "$BIN" --app "$OUT" --php-source "${BOX_PHP_SOURCE:?Set BOX_PHP_SOURCE to prepared php-src}" --phpx-source "${PHPX_HOME:?Set PHPX_HOME to PHPX source}")
if [ -n "${CODESIGN_IDENTITY:-}" ]; then
    args+=(--identity "$CODESIGN_IDENTITY")
fi
if [ -n "${NOTARY_PROFILE:-}" ]; then
    args+=(--notary-profile "$NOTARY_PROFILE")
fi
python3 -B "$ROOT/scripts/package.py" "${args[@]}"
echo "启动命令为 open \"$OUT\""
