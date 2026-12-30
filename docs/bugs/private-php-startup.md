# 缺陷报告 · 私有 PHP 在扩展枚举阶段崩溃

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
