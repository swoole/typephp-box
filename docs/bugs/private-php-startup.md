# 缺陷报告 · 私有 PHP 在扩展枚举阶段崩溃

**[上游已修复](https://github.com/swoole/swoole-src/commit/9aea0becd)。** Swoole master 已声明对 standard 和 SPL 的依赖，并检查包装器是否可用。Box 已移除静态构建补丁，改用同一轮 CI 解析的 master 提交。以下是修复前的复现和处理记录。

2026-12-30 在 TypePHP Box 的 GitHub Actions 上复现。涉及 TypePHP Compiler 的 php-builder 和静态编入的 Swoole。崩溃发生在独立 PHP CLI，尚不能仅凭编译器报错确定根因。

## 环境和证据

- Ubuntu 22.04 x86-64，PHP 8.5.14，ZTS、非调试版，Swoole 6.3.2，TypePHP Compiler 264a4bc1，PHPX fc40463。
- [首次报错](https://github.com/swoole/typephp-box/actions/runs/52688603647) 和 [增加探针后的复现](https://github.com/swoole/typephp-box/actions/runs/52690145205)。工作流采用干净 HOME，PHP 源码、Swoole 和 PHPX 均固定版本。
- 构建配置包含 `--disable-all --enable-cli --enable-embed=static --enable-zts --disable-debug --enable-opcache --enable-sockets --enable-swoole`，环境变量 `enable_swoole_thread=yes`。生成的 main/php_config.h 含 SW_THREAD、SW_SOCKETS 和 ZTS。

## 复现步骤与结果

在专用 CI 上使用 Box 的 020f73f 提交执行 Linux x64 candidate。静态 PHP 和 PHPX 构建完毕后，运行下面的独立探针。无需运行 Box、WebView 或用户脚本。

~~~sh
"$HOME"/.typephp/php-builder/php-*/install/bin/php -n -r 'echo json_encode(get_loaded_extensions());'
~~~

预期退出码为 0，输出包含 sockets 与 swoole 的 JSON 数组。实际进程收到 SIGSEGV，shell 返回 139，阻断 Box 编译。TypePHP 的 SapiPhpBuilder::detectEnabledExtensions 仅报告 Unable to inspect private PHP extensions。建议保留进程退出状态或信号，并将该组合纳入独立启动回归。

## 验收要求

同一私有运行时通过扩展枚举、Embed 启动和 std::thread() 实际创建与回收。对比时记录编译参数、后端提交和堆栈。禁止通过链接宿主 libphp、加载宿主扩展或跳过探针发布。

## Swoole 6.3.3 对照及临时适配

[对照构建 52690765290](https://github.com/swoole/typephp-box/actions/runs/52690765290) 固定 Swoole 8c4f6ce25。关闭 swoole.enable_library 后运行 -m 也返回 139。GDB 记录了以下调用链。

~~~text
php_swoole_runtime_minit  ext-src/swoole_runtime.cc:523
zm_startup_swoole         ext-src/php_swoole.cc:1089
zend_startup_module_ex    Zend/zend_API.c:2489
zend_startup_modules      Zend/zend_API.c:2627
php_module_startup        main/main.c:2401
~~~

Swoole 的模块启动函数查找 php 流包装器后直接读取 ori_php_stdio_wrapper->wops。PHP 8.5.14 在 ext/standard/basic_functions.c:344 的 standard 模块启动阶段注册该包装器。Swoole 的 swoole_deps 没有声明对 standard 的依赖，静态构建时无法保证该初始化顺序。6.3.2 同样在 swoole_runtime.cc:533 读取此指针。

建议 Swoole 显式声明 standard 依赖，检查包装器查找结果并在缺失时给出启动诊断。回归应覆盖静态 ZTS CLI、Embed 和共享扩展。Box 暂时只在构建用的私有源码副本应用[单行依赖声明](../../scripts/patches/swoole-static-standard.patch)，不更改 Swoole 仓库。待上游修复后移除并重建缓存。

## Linux 复测

[Box 4fa4493 构建](https://github.com/swoole/typephp-box/actions/runs/52691637970) 应用上述一行依赖后，私有 PHP 扩展枚举、php 流包装器探针、Box 的 Embed 启动、用户数据迁移、配置和项目测试均通过。此运行在独立的 FPM 测试中超时，不能作为整包验收通过的依据。
