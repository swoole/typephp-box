# TypePHP 缺陷报告 · php-builder 在 ZTS 下缺少线程后端配置

**[上游已修复](https://github.com/swoole/typephp/commit/74af00f7)。** TypePHP v0.12.0 会根据线程语义生成配置并验证缓存中的线程能力。Box 已移除 Autoconf 环境变量适配，Unix 项目只显式请求 sockets。以下是修复前的复现和处理记录。

记录日期 2026-12-30。报告对象为 TypePHP Compiler，状态为配置生成已复现，待上游验证。影响使用 `std::thread()` 和私有 Embed 运行时的应用。

## 环境和复现

- Linux x86-64，TypePHP Compiler `264a4bc1c1f2c4fdc60c7580cb97f17377ccd1fe`，PHPX `fc40463f8975290c05a69d096f4e7d570f939242`。
- PHP 8.5.14 ZTS，Swoole 6.3.2。使用干净的编译缓存，取消环境变量 `enable_swoole_thread`。
- 工程选择 `mode: bin`、`sapi: embed`、`php-builder: {zts: on, debug: off, extensions: [swoole, sockets]}`。入口使用 `std::thread()`。
- 在编译器根目录执行下面的配置探针。最后一个参数为已放入 Swoole 源码的 php-src 目录，含 ext/swoole 和 ext/sockets。

~~~sh
php -n -r 'require "vendor/autoload.php";
var_export(TypePhp\Build\SapiExtensionConfiguration::configureOptions(
    $argv[1], ["swoole", "sockets"]));' /path/to/prepared-php-src
~~~

## 实际结果

配置探针仅返回 `--enable-sockets` 和 `--enable-swoole`。编译器的 `PhpBuildConfiguration::derivePhpBuilder` 补充 `--enable-zts`，没有补充 `--enable-swoole-thread`。Swoole 6.3.2 的 config.m4 将该特性默认设为 no。TypePHP 的 native/thread_runtime.inc 在启动时需要对应的线程类。即便 PHP 启用了 ZTS，生成的配置仍不足以提供该类。

## 预期与建议

编译器已经根据线程语法推导扩展依赖。建议同时传递线程能力需求，生成正确的后端配置并纳入运行时缓存标识，在缓存命中后核对所需能力。回归测试应分别覆盖普通 ZTS、线程应用和两者先后共享缓存。若无法满足条件，应在生成应用前给出可操作的错误信息。

## Box 临时处理

构建入口通过 Autoconf 的 `enable_swoole_thread=yes` 为私有运行时配置编译选项。CI 使用独立 HOME 防止命中缺少该选项的历史缓存，并用真实的线程自检验证。应用仍只使用 TypePHP 的 `std::thread()`。修复上游后可移除此环境适配。未修改编译器或 Swoole 源码。
