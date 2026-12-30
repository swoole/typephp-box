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

## 从源码构建

需要 Python 3.10+、Composer、TypePHP v0.12.0、PHPX v2.11.0 和[线程工具链](docs/THREADS.md)。Box 本身不发布到 Packagist。请从干净检出安装锁定的 GUI 依赖，避免开发目录、符号链接和无关文件随 vendor 嵌入。

Linux x64 和 macOS 使用 php-builder 编译私有 ZTS PHP 8.5、所需扩展和 PHPX。PHPX_HOME 指向包含 sapi-static 的 PHPX 源码目录。PHP_BIN 只用于执行编译器，应支持 ZTS 且能在 -n 下加载 tokenizer。Linux 需要 GTK3、X11、WebKitGTK 4.1 开发包，macOS 需要 Xcode 命令行工具。Windows 使用[配套的 Compiler x64 ZTS 资产](docs/WINDOWS_BUILD.md)。

~~~sh
composer install --no-dev --prefer-dist --no-plugins --no-scripts
export TPC=/path/to/typephp-compiler/bin/tpc.php
export PHP_BIN=/path/to/zts/bin/php
export PHPX_HOME=/path/to/phpx
build_home="$PWD/.build/box-builder"
HOME="$build_home" bash scripts/prepare-php.sh /path/to/swoole-src
HOME="$build_home" python3 -B desktop.py build
python3 -B desktop.py run --no-build
~~~

当前使用 Swoole 的 `master` 分支。请将其检出到上面命令的 /path/to/swoole-src。prepare-php.sh 读取该仓库 HEAD 的已提交源码并记录提交号。切换 Swoole 版本时请使用新的 build_home。TypePHP 从线程调用自动推导后端配置。开发版构建也应使用相同的构建 HOME，启动时使用 `python3 -B desktop.py dev --no-build`。普通版本输出到 `.build/desktop/typephp-box/app/`。面向分发的构建使用独立缓存、锁定的依赖和内嵌资源，过程见 [Linux 和 macOS 候选版工作流](.github/workflows/unix.yml)。用户无需安装构建工具。Box 管理的本机 PHP 由用户自行安装，和应用内置运行时分开。

## 旧版数据

应用 ID 为 `com.typephp.box`。请先退出旧版，再启动 Box。首次运行时，若 `~/.typephp/box/` 尚不存在，应用会将旧目录里的 `flyenv-settings.json`、`flyenv-projects.json`、`flyenv-db-credentials.json`、`flyenv-theme`、`flyenv-lang`、`flyenv-install` 和 `flyenv-window` 复制到新目录并去掉前缀。原文件保留，缓存和符号链接跳过。之后两套配置独立，Box 目录仍在时不会再次导入已删除的凭据。

旧版和 Box 使用不同的安装标识，请分开安装。卸载应用不会清理用户目录。升级、回滚和安装包验证见[离线发布说明](docs/RELEASE.md)。

## 回归验证

以下命令在 Linux 运行。从 bin 变量开始使用本次源码构建的程序。最后一项需要图形桌面。

```sh
python3 -B tests/composer.py
python3 -B tests/phase4.py
php -n tests/config-edit.php
node tests/config-ui.js
bin=.build/desktop/typephp-box/app/typephp-box
python3 -B tests/box-data.py "$bin"
python3 -B tests/php-workflow.py "$bin"
python3 -B desktop.py types --check
TYPEPHP_IPC_SELFTEST=1 "$bin"
TYPEPHP_WEBVIEW_SELFTEST=3 "$bin"
```

应用使用 [MIT 许可证](LICENSE)。随附的 jQuery 保留[原许可证](ui/vendor/LICENSE.jquery.txt)。
