# TypePHP Box

TypePHP Box 是基于 TypePHP GUI 的开发者桌面工具集。它可以管理本机开发环境，查看 PHP 安装与扩展、服务、项目、容器和日志，执行数据库查询。应用也展示了如何用 TypePHP 编写带托盘、后台任务和系统对话框的桌面程序。

| 项目 | 职责 |
| --- | --- |
| TypePHP 编译器（`swoole/typephp`） | AOT 编译、标准库与线程抽象 |
| TypePHP GUI（`swoole/typephp-gui`） | 原生窗口、WebView、IPC、桌面插件、开发工具和示例 |
| TypePHP Box（`swoole/typephp-box`） | 应用逻辑、前端、数据迁移、安装包与更新回滚 |

[PHP 入口](src/main.php) 负责启动，[窗口适配](src/WebViewApi.php) 负责配置主窗口，[任务调度](src/ThreadJobs.php) 通过 `std::thread()` 管理后台任务。界面文件位于 [ui](ui/)。原生后端由 GUI 包提供。

## 下载与版本计划

Box 通过 [GitHub Releases](https://github.com/swoole/typephp-box/releases) 提供安装包。首版 v0.1.0 开发中，优先验收 Linux x64，macOS 和 Windows 在各自通过验收后提供下载。详见[产品开发计划与验收单](docs/PRODUCT_PLAN.md)。

## 从本地源码运行

把 `typephp-box` 与 `typephp-gui` 放在同一父目录。需要 Python 3.10+、匹配的 TypePHP 编译器、PHPX、ZTS Embed PHP 和线程运行时，具体版本见[线程与工具链](docs/THREADS.md)。Linux 示例配置面向 x86-64，需安装 GTK3、X11、WebKitGTK 4.1 开发包。macOS 需 Xcode 命令行工具。Windows 参见[构建说明](docs/WINDOWS_BUILD.md)。

先将 `PHP_HOME`、`PHPX_HOME` 设为本机安装前缀。在 Box 根目录运行以下命令。

```sh
export TPC=/path/to/typephp-compiler/bin/tpc.php
export PHP_BIN="$PHP_HOME/bin/php"
python3 -B desktop.py build
python3 -B desktop.py run --no-build
```

使用 `python3 -B desktop.py dev` 启动开发版并监听前端改动。工具优先使用 `TYPEPHP_GUI_HOME` 指定的目录，其次查找 `vendor/swoole/typephp-gui` 和同级 `../typephp-gui`。编译器也可放在同级 `typephp-compiler` 或 `compiler` 目录。普通版本输出到 `.build/desktop/typephp-box/app/`。

## 开发时安装 GUI 依赖

Box 不发布到 Packagist。GUI 包发布后，在 Box 源码根目录执行 `composer install` 安装构建依赖，再运行 `vendor/bin/tpg build` 和 `vendor/bin/tpg run --no-build`。从源码构建需单独准备工具链。

发布前可在同级检出 GUI 的 `main` 分支，使用临时 Composer 清单验证本地依赖，仓库清单保持不变。

```sh
cp composer.json composer.local.json
COMPOSER=composer.local.json composer config repositories.gui path ../typephp-gui
COMPOSER=composer.local.json composer install
vendor/bin/tpg dev
```

## 旧版数据

应用 ID 为 `com.typephp.box`。请先退出旧版，再启动 Box。首次运行时，若 `~/.typephp/box/` 尚不存在，应用会将旧目录里的 `flyenv-settings.json`、`flyenv-projects.json`、`flyenv-db-credentials.json`、`flyenv-theme`、`flyenv-lang`、`flyenv-install` 和 `flyenv-window` 复制到新目录并去掉前缀。原文件保留，缓存和符号链接跳过。之后两套配置独立，Box 目录仍在时不会再次导入已删除的凭据。

旧版和 Box 使用不同的安装标识，请分开安装。卸载应用不会清理用户目录。升级、回滚和安装包验证见[离线发布说明](docs/RELEASE.md)。

## 回归验证

以下命令在 Linux 运行。前两项无需编译，后几项使用本次源码构建的程序。最后一项需要图形桌面。

```sh
python3 -B tests/composer.py
python3 -B tests/phase4.py
bin=.build/desktop/typephp-box/app/typephp-box
python3 -B tests/box-data.py "$bin"
python3 -B desktop.py types --check
TYPEPHP_IPC_SELFTEST=1 "$bin"
TYPEPHP_WEBVIEW_SELFTEST=3 "$bin"
```

应用使用 [MIT 许可证](LICENSE)。随附的 jQuery 保留[原许可证](ui/vendor/LICENSE.jquery.txt)。
