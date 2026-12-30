# TypePHP Box 后台任务与线程

## 构建条件

Linux、macOS、Windows 统一使用 TypePHP 的 `std::thread()`。项目使用 Embed SAPI 的 `bin` 模式。编译时选用支持该语法的 TPC，以及使用同一套 ZTS PHP 头文件和 ABI 构建的 PHPX、PHP 运行库。NTS 版本不能运行此版 TypePHP Box。

当前 TypePHP 运行时在应用启动时检查线程后端。它需要启用 `--enable-swoole-thread` 的 Swoole 6.3.x，最低 6.3.2。运行 TPC 的 CLI 配置与应用实际加载的配置可能不同。发布时要用打包后的可执行文件运行下方自检。将来替换后端时，由 TypePHP 维护线程接口和运行时初始化，打包方同步更新运行库。

项目同时使用可在分支和循环中接收返回值的 Std 容器。使用包含 TypePHP `264a4bc1` 和 PHPX `fc40463` 两项改动的工具链，确保 `typephp_std_container.h` 提供 `NativeContainerSlot`。单独更新编译器会造成头文件不匹配。升级时应从新目录构建应用并运行容器自检。

Linux 和 macOS 通过 php-builder 生成私有运行时。Box 的 desktop.py 给 Autoconf 传入 enable_swoole_thread=yes，见[线程选项报告](bugs/php-builder-threads.md)。更换选项时使用新的构建缓存。扩展启动探针的独立问题记录在[私有 PHP 启动报告](bugs/private-php-startup.md)。Windows 使用同一个 Compiler SDK 的 DLL 组合和应用目录中的 php.ini，详见 [Windows 构建](WINDOWS_BUILD.md)。

## 容器和数据读取

- PHP 安装、扩展和日志源扫描直接返回含原生对象的向量。调用方在当前 PHP 请求内使用这些对象。跨线程的结果只包含普通数据。
- 概览复用安装和 Nginx 探测结果，只统计日志源，省去读取日志正文和为统计 FPM 二进制文件扫描进程的开销。日志页先检查短期缓存。
- 打开扩展列表或 php.ini 时沿用路由已选中的 PHP 安装。PHP 和 FPM 复用配置解析器，每次读取或更新使用同一份文件列表。
- `CONTAINER_SELFTEST` 在临时目录中测试两类容器的循环重新绑定，并通过三个工作线程分别检查扩展状态、附加 ini 文件覆盖顺序和 FPM 配置。

## 调度与所有权

- [ThreadJobs.php](../src/ThreadJobs.php) 集中创建线程、共享取消与进度标记，管理主线程的任务表。每个任务运行在独立 PHP 请求中。只传普通数据和两个独立的 `Std\Thread\Atomic` 参数。原生容器、窗口和数据库资源不作为线程参数。
- [AsyncJobs.php](../src/AsyncJobs.php) 限定允许的任务。PHP 列表与详情、仪表盘预热、语言版本、服务与包清单、Docker 清单与日志、项目扫描、数据库查询等可在后台执行。项目列表、添加、刷新和移除按提交顺序串行执行。安装卸载、服务启停、配置修改和窗口控制仍走原有同步入口，执行期间可能占用界面线程。
- 每次启动新线程执行一个任务，最多同时运行 3 个，运行和排队合计上限为 16。任务自提交起有 180 秒协作期限。状态查询、启动和取消都会回收退出的线程，并推动队列。已完成结果在后续调度时清理，最多保留 24 份，保留时间为回收后 60 秒。
- 工作线程只向 WebView 的线程安全事件通道提交任务编号与类型。主线程确认 `isAlive()` 为假后执行一次 `join()`，检查退出状态并取回结果。结束 GUI 事件循环时先通知所有线程取消，再等待回收，最后释放原生窗口。
- 缓存、设置和项目清单先写入同目录独立临时文件，再重命名替换。SQL 查询使用各自的临时文件，在异常路径也执行清理。启动编辑器或终端仍使用系统进程。后台任务本身无需生成脚本、PID 文件或完成标记。

## 前端协议

```js
const job = await window.typephp.invoke('async_job_start', {
  kind: 'php_list', args: {refresh: true}
});
if (job.state === 'failed') throw new Error(job.error);
const status = await window.typephp.invoke('async_job_status', {job_id: job.job_id});
```

`state` 为 `running` 时通过 `phase` 区分 `queued`、`running`、`canceling`。进度值表示已到达的处理阶段。终态为 `done`、`failed` 或 `canceled`。完成后读取 `result`，失败后读取 `error`。

[app.js](../ui/app.js) 在提交后立即查询，之后监听 `async_job_done` 并保留定时查询。事件可能早于启动响应或线程退出。以状态查询结果为准。切换页面或选择另一张表时，旧请求不能再更新页面。已提交的项目写入继续完成。

调用 `async_job_cancel` 并传入 `{job_id}` 后，排队任务可立即取消，执行中的任务会在下一次检查点响应。已经提交的写入不能撤销。外部命令要等到返回或触发自身超时才能检查取消，180 秒不是强制终止上限。部分系统探测仍可能延迟退出。

## 回归验证

先执行不依赖本机服务的测试。普通 PHP 脚本只验证兼容 PHP 语法的部分。

```sh
php -n -d disable_functions=shell_exec tests/phase1.php
php -n -d disable_functions=shell_exec tests/phase2.php
node tests/phase1-webview.js
node tests/phase2.js
```

下面的命令仅适用于从当前源码重新编译的应用。旧版自检可能停止真实 PHP-FPM。Windows 参见 [Windows 构建说明](WINDOWS_BUILD.md)。

```sh
TYPEPHP_IPC_SELFTEST=1 .build/desktop/typephp-box/app/typephp-box
TYPEPHP_WEBVIEW_SELFTEST=3 .build/desktop/typephp-box/app/typephp-box
```

无头测试要求退出码为 0，输出含 `EMBEDDED_SELFTEST=ok`、`NAV_SELFTEST=ok`、非零项且 failed=0 asset=ok 的 IPC 结果、`CONTAINER_SELFTEST=ok` 和 `THREAD_SELFTEST=ok`。测试实际创建线程，在临时目录中验证并发读写、项目修改顺序、排队与运行中取消、异常回传、重复取结果和退出回收。外部服务使用固定数据，禁止执行外部命令。

图形测试还要求 `WEBVIEW_SELFTEST=ok`。它连续创建三个窗口，在慢任务运行时读取设置，取消慢任务，再验证 PHP 列表的完成事件与数据。该测试需要交互式桌面。

## 2026-12-30 拆分前 Linux 验证记录

使用 TypePHP `264a4bc1` 和 PHPX `fc40463` 的源码快照，在 Ubuntu 22.04.5、PHP 8.5.14 ZTS、Swoole 6.3.2 上从新目录构建。生成的 `Commands.cc` 和 `Selftest.cc` 都使用了 `NativeContainerSlot`。连续 30 轮无头自检通过，每轮包含 54 项 IPC、容器和线程自检。

单独一次系统调用跟踪记录到累计 16 个工作线程，主线程及全部工作线程均以 0 退出。除应用自身启动外，未记录到其他 `execve`、`execveat` 或 `kill` 调用。同进程连续三次 WebKitGTK 窗口自检通过。以上结果不涵盖 Windows 和 macOS 原生运行。

JavaScriptCore 启动时提示覆盖信号 10 的已有处理器。此前的非线程版也有该提示，暂未观察到自检失败，尚未确认处理器归属。此前记录的两项 [TypePHP 生成代码告警](bugs/2026-12-30-typephp-codegen.md) 已消失。构建日志仍有 29 条 TypePHP 动态值赋给确定类型局部变量的提示，以及 6 条 GTK 托盘 API 弃用告警。
