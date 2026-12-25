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
BIN="$OUT/Contents/MacOS/typephp-flyenv"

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

mkdir -p "$OUT/Contents/MacOS" "$OUT/Contents/Resources" "$OUT/Contents/Frameworks" "$BUILD_DIR"

echo "使用 PHP: $PHP_BIN ${PHP_VERSION_ARGS[*]}"
"$PHP_BIN" -n "$TPC" "$ROOT/project.macos.yml" --job 1 --no-color \
    "${PHP_VERSION_ARGS[@]}" --build-dir "$BUILD_DIR" -o "$BIN"

cat > "$OUT/Contents/Info.plist" <<'PLIST'
<?xml version="1.0" encoding="UTF-8"?>
<!DOCTYPE plist PUBLIC "-//Apple//DTD PLIST 1.0//EN" "http://www.apple.com/DTDs/PropertyList-1.0.dtd">
<plist version="1.0">
<dict>
    <key>CFBundleDevelopmentRegion</key>
    <string>zh_CN</string>
    <key>CFBundleDisplayName</key>
    <string>TypePHP FlyEnv</string>
    <key>CFBundleExecutable</key>
    <string>typephp-flyenv</string>
    <key>CFBundleIdentifier</key>
    <string>com.typephp.flyenv</string>
    <key>CFBundleInfoDictionaryVersion</key>
    <string>6.0</string>
    <key>CFBundleName</key>
    <string>TypePHP FlyEnv</string>
    <key>CFBundlePackageType</key>
    <string>APPL</string>
    <key>CFBundleShortVersionString</key>
    <string>0.1.0</string>
    <key>CFBundleVersion</key>
    <string>0.1.0</string>
    <key>LSMinimumSystemVersion</key>
    <string>11.0</string>
    <key>NSHighResolutionCapable</key>
    <true/>
    <key>NSPrincipalClass</key>
    <string>NSApplication</string>
</dict>
</plist>
PLIST

# 把非系统 dylib 复制进 bundle，避免依赖构建机的绝对路径
install_name_tool -add_rpath '@executable_path/../Frameworks' "$BIN" 2>/dev/null || true
while IFS= read -r dep; do
    case "$dep" in
        /usr/lib/*|/System/Library/*|@rpath/*|@executable_path/*|"") continue ;;
    esac
    if [ -f "$dep" ]; then
        lib="$(basename "$dep")"
        cp -f "$dep" "$OUT/Contents/Frameworks/$lib"
        install_name_tool -change "$dep" "@rpath/$lib" "$BIN"
    fi
done < <(otool -L "$BIN" | awk 'NR > 1 {print $1}')

# Apple Silicon 要求可执行代码至少带 ad-hoc 签名
if command -v codesign >/dev/null 2>&1; then
    codesign --force --deep --sign - "$OUT"
fi

echo "已生成: $OUT"
echo "启动: open \"$OUT\""
