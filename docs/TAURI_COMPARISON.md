# TypePHP FlyEnv 与 Tauri 2 桌面能力评审

> 历史评审。以下名称和路径沿用拆分前的目录结构，最后一个合并版本为 `4c57a73`。当前项目边界和运行方式见 [TypePHP Box 首页](../README.md)。

2026-12-29 · FlyEnv `1a512aa` · 本地 Tauri `3da58562f`，核心 crate `2.13.1` · 范围为 Linux、macOS、Windows

本文记录评审时的基线。后续任务调度已采用 [TypePHP 线程接口](THREADS.md)，原工作进程方案已撤回。

**建议保留 TypePHP AOT、系统 WebView 和现有 C ABI。** 先解决服务误操作、自检误报、原生对象生命周期和界面阻塞。等第二个应用可以不依赖 FlyEnv 启动、调用异步命令和退出，再把这套实现作为独立桌面框架发布。

当前最值得保留的是三端原生后端、内嵌资源、Promise 调用、事件、目录选择、托盘菜单、剪贴板、通知和单实例激活。[旧路线图](FRAMEWORK_ROADMAP.md) 的前两节与后面的实现状态有冲突。以 C 接口（`../framework/webview/webview.h#L49`）、PHP 绑定（`../cpp/webview.stub.php#L4`） 和 [JS 调用](../ui/app.js#L535) 为准。例如最大化、最小化、居中和全屏已有 C 接口，普通 PHP / JS 调用方仍缺少对应方法。

## 一、发布前先修的四项

| 编号 | 影响和证据 | 修复与验收 |
|---|---|---|
| P0-1 自检会调用真实停止操作 | [无头自检](../src/Commands.php#L323)和 GUI 自检（`../cpp/flyenv_bridge.cc#L300`）都用空参数调用 `fpm_stop`。[目标选择](../src/00_support.php#L42)会回退到已保存或首个安装。检测到运行中的 master 且权限足够时，[执行器](../src/Actions.php#L248)会实际发送终止请求。仅对照代码，未运行这两个自检。 | 自检使用临时数据目录、模拟的进程清单和命令执行器。真实管理动作必须显式指定实例。用模拟器断言自检对外停止、安装和删除的调用次数均为零。 |
| P0-2 多版本 FPM 会识别错实例 | [匹配逻辑](../src/FpmStatus.php#L100)在整条命令行中做子串匹配，取第一个命中。输入仅含 `/opt/php-8.4.1/etc/php-fpm.conf` 的模拟 master，查询 `/opt/php-8.4` 也得到 `running=true` 和该 PID。停止操作复用这个结果。 | 对配置路径和进程身份做精确匹配，发送请求前复核。无法唯一定位时中止并明确提示。用共前缀目录、软链接和进程重启做回归，交换枚举顺序应得到相同结果。 |
| P0-3 原生对象未按 C++ 生命周期创建和销毁 | Linux（`../framework/webview/linux/webview_linux.cc#L297`） 和 macOS（`../framework/webview/macos/webview_macos.mm#L406`） 对含 `std::vector` 的窗口使用 `calloc/free`。Windows（`../framework/webview/windows/webview_win.cc#L502`） 在构造后对含 string、vector 和 ComPtr 的对象整体清零。这些做法不保证 C++ 对象有效。未实测崩溃。 | 各端使用值初始化和配对析构，显式初始化标量，去掉整个对象的 `memset`。失败退出路径也要释放。三端反复创建、注入脚本、关闭，检查析构和内存诊断。 |
| P0-4 默认页面策略未在启动时应用 | [main.php](../src/main.php#L94) 先设置 CSP 再打开窗口。桥接 setter（`../cpp/flyenv_bridge.cc#L422`） 仅在已有窗口时执行。创建后（`../cpp/flyenv_bridge.cc#L258`）只处理环境变量覆盖，未配置时 HTML 注入函数（`../framework/webview/webview_common.cc#L34`）原样返回。 | 像初始几何参数一样保存待应用的选项，创建后、首次加载前统一应用。无环境变量时检查真实首屏 DOM 中的策略与默认值一致，有覆盖时只应用一次。 |

**修复自检误报。** [第 52 项](../src/Commands.php#L361)传入不存在的目录，[项目处理器](../src/Projects.php#L919)先检查目录，再检查登记状态。隔离执行返回外层 `ok=true`、内层 `ok=false` 和 `invalid project directory`，与预期 `project not registered` 不符。[计数逻辑](../src/Commands.php#L383)仍将它记为通过。第 53 项也只靠外层成功通过。即使应拒绝的请求意外成功，现有分支也可记为通过。

建议把目录不存在、存在但未登记、工具名无效切成三个用例。分别断言 IPC 是否成功、业务结果和稳定错误码。汇总时把 异步失败或超时（`../cpp/flyenv_bridge.cc#L100`）、资源失败和用例失败都计入进程退出状态。[当前入口](../src/main.php#L95)没有消费桥接层返回值。文档中的 `ok=51 failed=0` 不能单独证明功能正确。

## 二、已用隔离输入复现的应用和桥接问题

| 问题 | 复现结果 | 建议的验收条件 |
|---|---|---|
| [对话框结果串线](../ui/app.js#L522) | 同时发起 open 和 confirm，只发送一次带路径 A 的 `dialog_result`，两个 Promise 都返回路径 A。原生回调（`../cpp/flyenv_bridge.cc#L134`）也没有请求标识。 | 用原请求 ID 完成对应 Promise，或先串行化同一窗口的对话框。取消、关闭、失败只完成一次，迟到回调不影响后续请求。 |
| [切页渲染旧数据](../ui/app.js#L1692) | 依次请求 PHP 列表和设置，切页后按发送顺序回复。设置渲染器先收到 PHP 列表，再收到设置。旧请求报错也可覆盖新页。 | 每次加载分配递增序号，成功、失败和加载状态都检查序号。同页切换 PHP 版本及数据库表也要覆盖。 |
| [关闭时丢最后一次尺寸](../ui/app.js#L558) | 宽度 950，500 ms 后拖到 1250，1 秒内关闭。resize、关闭和卸载共用 1.5 秒节流，只保存了 950。 | 原生端记录移动、还原尺寸和最大化状态。最后一次变化延迟落盘，关闭、隐藏及托盘退出时强制保存，重启时检查显示器可见区域。 |
| [任务结束后文件残留](../src/AsyncJobs.php#L72) | 创建本进程拥有的已完成作业，调用退出清理后 `.state/.done/.out0` 三个文件全部保留。切走页面会[停止轮询](../ui/app.js#L1738)，因此不能依赖最后一次 status 清理。 | 所有者退出时清理自己的已完成任务，只对确认为活跃的任务执行取消。异常退出后按保留期回收文件。 |
| [重复查询同一任务失败](../src/AsyncJobs.php#L259) | 启动逻辑允许复用同一 ID，[第一次读取完成结果便删除](../src/AsyncJobs.php#L365)，第二次得到 `job expired`。模拟 Docker 输出 `failed` 也会得到 `state=done` 且无错误。 | 短期保留终态给所有订阅者。执行器记录退出码、超时和错误输出，失败不覆盖最近成功的缓存。 |
| [预热标记永不过期](../src/Cache.php#L135) | 空缓存下放置时间戳为 1 的预热标记，返回 `started=true`，未启动预热。[子进程入口](../src/main.php#L14)无标记清理。 | 使用带所有者的限时锁，正常结束和启动失败均释放，崩溃后可恢复。 |
| [手动刷新命中旧缓存](../src/Commands.php#L9) | 预置缓存后带 `refresh=true` 请求 `php_list`、`runtimes`，均得到原有数据。两者固定读取 [300 秒](../src/Commands.php#L68)和 [86400 秒](../src/Languages.php#L258)缓存。 | 将刷新标志传到实际探测函数。普通进入页面走缓存，手动刷新执行探测并更新缓存。 |
| [设置](../src/Settings.php#L47)和[窗口状态](../src/Router.php#L154)写失败仍报成功 | 在临时目录用同名目录模拟写入失败。关闭托盘返回 false，重新加载仍为 true。窗口状态返回 `saved=true`。 | 检查写入及替换结果，失败时保留上次有效状态并提示。项目[批量刷新](../src/Projects.php#L785)和[单项刷新](../src/Projects.php#L848)也应检查保存结果。 |
| [Windows 项目语言统计为空](../src/Projects.php#L193) | 生成的命令以 PowerShell 的 Get-ChildItem 开头，[超时包装器](../src/00_platform.php#L319)却交由 [cmd.exe](https://learn.microsoft.com/en-us/windows-server/administration/windows-commands/cmd) 执行。即便模拟成功输出 `.php/.js/.vue/.php` 四行，[解析器](../src/Projects.php#L229)也因点在首位而全部跳过。 | 用 PowerShell 执行，统一返回文件名或规范化扩展名。四行样本应统计 PHP 2、JS 1、Vue 1，另用无清单的真实 Windows 项目验证。 |
| [MySQL 表格丢行和尾部空列](../src/Databases.php#L564) | 两列表格输入三行 `["1",""]`、`["",""]`、`["2",""]`，结果只剩 `["1",""]`、`["2"]`。[读取阶段](../src/Databases.php#L417)和解析阶段都用 trim，空行判断也丢弃合法记录。 | 仅去除行结束符，保留制表符、空值和空白字符串。分页结果校验行数和列数，截断时独立提示。 |

## 三、需要在真实桌面验证的行为

- **对话框**　Windows（`../framework/webview/windows/webview_win.cc#L711`） 的默认目录字符串在系统调用前已离开作用域，打开和保存忽略标题。WebView2 消息回调内同步显示模态窗口也与[微软的线程模型建议](https://learn.microsoft.com/en-us/microsoft-edge/webview2/concepts/threading-model)冲突。应先返回消息循环，再显示对话框。macOS（`../framework/webview/macos/webview_macos.mm#L681`） 忽略文件过滤器，单选打开只返回 paths，异步块应持有复制后的标题和路径。Linux（`../framework/webview/linux/webview_linux.cc#L510`） 使用 gtk_dialog_run 嵌套事件循环。三端用相同样本测试中文路径、默认目录、过滤器、单选、多选、取消和窗口关闭。
- **托盘与退出**　[关闭逻辑](../src/WebViewApi.php#L44)只看用户偏好。Linux（`../framework/webview/linux/webview_linux.cc#L698`） 没有确认桌面已显示托盘，Windows（`../framework/webview/windows/webview_win.cc#L884`） 忽略注册结果，且发通知时（`../framework/webview/windows/webview_win.cc#L943`）会尝试重新显示托盘。应分别记录偏好和实际可用状态，无可用入口时允许正常退出。验证无托盘桌面、启动后立即关闭、禁用后通知以及第二次启动恢复。
- **后台任务归属**　[清理函数](../src/AsyncJobs.php#L40)依据 PID 发送结束请求，Unix 只处理单个 PID。[过期复用路径](../src/AsyncJobs.php#L270)没有核对原所有者。应由启动方持有进程句柄或进程组，并验证身份，区分随窗口结束的查询和用户主动打开的编辑器。用模拟执行器测试任务启动失败、PID 已变、父进程退出和多个订阅者。
- **界面阻塞**　消息处理（`../cpp/flyenv_bridge.cc#L48`）同步进入 PHP。[首屏](../ui/app.js#L2618)先请求 PHP 列表和[完整概览](../src/Commands.php#L34)，之后才请求预热。包变更有[最长 300 秒的超时配置](../src/Apt.php#L359)，项目全量刷新[逐个扫描](../src/Projects.php#L772)，数据库连接也会串行查询。超时值不是实测耗时。建议用 5 秒模拟慢命令验证拖动、托盘、切页和取消是否仍响应。

## 四、与 Tauri 2 的核心能力差距

| 维度 | Tauri 2 的参考点 | TypePHP 建议 |
|---|---|---|
| 异步命令和数据流 | [异步命令](https://v2.tauri.app/develop/calling-rust/)可独立调度，普通同步命令仍可能占用主线程。[Channel](https://v2.tauri.app/develop/calling-frontend/)提供有序数据流。 | 保留现有 invoke 和低频事件。使用 TypePHP 的 `std::thread()` 让各任务在独立 PHP 请求中运行。为日志、安装进度和数据库分页提供按请求分流、有界缓冲和取消确认。当前 AbortSignal（`../framework/webview/webview_ipc.h#L25`）只结束前端等待。 |
| 应用、窗口与生命周期 | [窗口 API](https://v2.tauri.app/reference/javascript/api/namespacewindow/)有窗口标识、显示器和缩放事件，窗口状态可用[官方插件](https://v2.tauri.app/plugin/window-state/)。 | 将 g_webview 等全局状态（`../cpp/flyenv_bridge.cc#L16`）拆成应用和窗口实例，按窗口路由事件，补齐 PHP/JS 控制、未保存确认、DPI 和多屏恢复。用独立日志窗口验证第二个窗口关闭不退出主程序。 |
| 命令权限和资源范围 | [Capabilities](https://v2.tauri.app/security/capabilities/)能按窗口和 WebView 配置权限。应用自行注册的命令默认可被所有窗口调用，仍要显式配置。 | 在现有命令白名单上增加按窗口分配的能力和资源范围，用原生窗口上下文决定权限。日志窗口只读，服务变更需明确目标。凭据交给系统凭据库，前端仅引用连接标识，诊断日志按字段脱敏。 |
| 外部进程 | [Shell 插件](https://v2.tauri.app/plugin/shell/)和 [Sidecar 打包](https://v2.tauri.app/develop/sidecar/)分别处理进程与随包分发的程序。 | 统一传递可执行文件、参数、工作目录、环境、退出码和输出流。第一批迁移项目扫描、Docker 和包管理。把可取消的读取和需要安全完成的安装事务区分开。 |
| SDK 与插件 | [插件](https://v2.tauri.app/develop/plugins/)可注册命令和生命周期钩子。[对话框](https://v2.tauri.app/plugin/dialog/)等由官方插件提供。 | 把桥、错误类型、事件和窗口 API 从 FlyEnv 提取为独立库。由一份命令声明生成 PHP 注册表、JS/TS 类型和文档。FlyEnv 的项目、FPM、数据库仍留在应用层。 |
| 系统集成 | [官方功能目录](https://v2.tauri.app/plugin/)覆盖全局快捷键、深度链接、开机启动、文件系统等。 | 优先原生应用菜单、文件拖入、文件关联、快捷键和深度链接。单实例激活时转交文件或链接。按真实业务需求再增加打印等接口。 |
| 开发和测试 | [tauri dev](https://v2.tauri.app/develop/) 与 [mock、WebDriver 测试](https://v2.tauri.app/develop/tests/)提供独立开发和验证流程。 | 支持前端独立预览、模拟 IPC、资源热重载、命令耗时追踪。对 PHP 逻辑、JS 协议和真实平台交互分层测试。 |
| 发布和维护 | [安装包与签名工具](https://v2.tauri.app/distribute/)和[签名更新插件](https://v2.tauri.app/plugin/updater/)覆盖不同阶段。 | 已有 [macOS .app 和临时签名](../scripts/package-macos.sh#L105)、[Windows DLL 说明](WINDOWS_BUILD.md)、[Linux 构建配置](../project.linux.yml)。下一步统一应用 ID 与版本，自动核对运行库，生成各端安装包、正式签名和公证，补充更新验证及失败回滚。 |

本地 Tauri 源码可从 `tauri/crates/tauri/src/app.rs` 的 AppHandle 和 Builder、`ipc/channel.rs`、`webview/webview_window.rs` 以及 `tauri/packages/api/src/window.ts` 追踪。核心运行时、官方插件和 CLI 的职责应分别比较。

## 五、建议的迭代顺序

1. **先让自检可信。** 处理四项 P0 和自检断言，建立独立临时目录与模拟进程执行器。在模拟执行器里让一个预期失败的请求成功，测试必须失败并返回非零退出码。
2. **让 FlyEnv 在慢操作期间可用。** 先抽离只读扫描与查询，复用包管理、服务和 Docker 清单的异步入口，新增任务状态、进度、取消和结果保留。修复对话框、切页、窗口状态和缓存问题。跟踪冷启动到首次可交互时间、最慢主线程回调和退出后残留任务数。
3. **用第二个小应用验证框架边界。** 参见双窗口示例、验证步骤与插件取舍（`DUAL_WINDOW.md`）。 构建只包含主窗口与日志窗口的示例，无需引入 FlyEnv 的业务路由。测试窗口隔离、事件订阅和销毁，再决定哪些系统能力做成插件。
4. **面向外部用户发布。** 参见[三端打包、离线升级与验证范围](RELEASE.md)。 若近期只发布 FlyEnv，可把这一项提前到第二步之后。三端干净环境验证安装、冷启动、升级失败恢复和卸载，再扩展快捷键、深度链接等功能。

5. **抽离可独立使用的 SDK。** Desktop SDK（`../framework/README.md`） 统一示例和 FlyEnv 的 IPC 分派，按窗口授权，允许独立选择系统插件。

## 验证范围

阅读三端原生实现、PHP 路由与业务、JS 桥、构建配置及自检代码。使用 Node 22 执行从桥宏和 app.js 提取的函数，模拟消息时序与窗口尺寸。用 PHP 8.4 CLI 在临时 HOME 下测试兼容的函数及代码片段，禁用真实 shell_exec，模拟命令输出、Windows 分支和文件写入失败。FPM 样本用数组替代 TypePHP 的 std::map。以上测试只覆盖相应逻辑。未重新编译 AOT、未执行可能改变真实服务状态的内置自检、未连接真实数据库，也未做三端 GUI 实测。未测量包体、启动速度或内存，不能据此推断与 Tauri 的性能高低。
