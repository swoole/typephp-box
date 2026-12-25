# TypePHP 桌面基础框架：与 Tauri 的能力对比及补齐规划

记录日期：2026-12-25

## 1. 当前框架现状

`typephp-flyenv` 使用的桌面基础框架由「zserge/webview 风格的最小 C ABI + TypePHP AOT 后端」构成，三端分别基于系统 WebView：

| 平台 | 后端 | 源文件 |
|---|---|---|
| Linux | WebKitGTK 4.1 + GTK3 | `cpp/linux/webview_linux.cc` |
| macOS | WKWebView + AppKit | `cpp/macos/webview_macos.mm` |
| Windows | WebView2 + Win32 | `cpp/windows/webview_win.cc` |

共同 C ABI 定义在 `cpp/webview.h:24-32`，仅 9 个函数：`webview_create`、`webview_set_title`、`webview_set_size`、`webview_set_html`、`webview_bind`、`webview_eval`、`webview_run`、`webview_quit`、`webview_destroy`。

IPC 模型（`cpp/flyenv_bridge.h`、`cpp/flyenv_bridge.cc`）：前端 `window.typephp.invoke(cmd, payload)` 通过 WebView 的 message handler 发送 JSON，C++ 在 **UI 线程同步调用** PHP `typephp_dispatch(string)`，再把响应 JSON 通过 `webview_eval("window.typephp._resolve(...)")` 返回 Promise。PHP 与 WebView 同进程同线程，PHP 阻塞即界面停止渲染。

当前慢任务的应对方式是「detached 后台 shell 作业 + JS 每 5 秒轮询」（`src/AsyncJobs.php`、`ui/app.js`），没有后端主动事件通道。

### 1.1 基础库与应用层的分层边界

`cpp/` 下的 C/C++ 代码已拆为两部分，避免应用逻辑混入可复用的桌面基础库：

| 层次 | 文件 | 职责 | 依赖 |
|---|---|---|---|
| 基础库 | `cpp/webview.h`、`cpp/webview_common.cc`、`cpp/linux/`、`cpp/macos/`、`cpp/windows/` | 纯通用 WebView C ABI：窗口生命周期、窗口事件与控制、原生对话框、自定义协议资源 provider、CSP 注入、托盘/剪贴板/通知、通用 DOM `webview:event` 事件通道；通用辅助 `webview_mime_for()`、`webview_inject_csp()`、`webview_parse_tray_menu()` | 仅平台系统库，不依赖 PHP 或 FlyEnv |
| 应用层 | `cpp/flyenv_bridge.h`、`cpp/flyenv_bridge.cc`、`cpp/webview.stub.php`、`src/` | FlyEnv 的 `window.typephp` JSON IPC 协议桥、CSP 策略、内嵌资源 scope、事件转发、headless 自检与 PHP 绑定 | 通过 `webview_bind()`、`webview_set_init_script()`、`webview_set_asset_provider()`、`webview_set_csp()` 使用基础库 |

后端通过 `webview_set_init_script()` 注入宿主脚本、通过 `webview_emit()` 派发通用 `webview:event` DOM CustomEvent；应用层 JS 桥负责把它路由到 `window.typephp.on()`。基础库仅保留 `typephp://asset/` 资源协议约定，不出现 `window.typephp`、PHP 绑定或任何 `typephp_*` 应用符号。

## 2. 与 Tauri 的能力差距

| 能力 | Tauri | 当前框架 |
|---|---|---|
| 异步后端与事件推送 | Rust 线程池 + `invoke` 异步 + `AppHandle::emit` | UI 线程同步 IPC，靠轮询绕过 |
| 窗口管理 | 多窗口、位置/尺寸/最大化/全屏/图标/显示器、窗口事件 | 仅初始尺寸与 `resizable`，单窗口 |
| 原生对话框 | `dialog` 插件（open/save/message/ask） | 无 |
| 菜单与托盘 | 原生菜单、系统托盘、全局快捷键 | 系统托盘 + 原生托盘菜单（无全局快捷键；macOS 另有最简 Quit 菜单） |
| 资源与导航 | 自定义协议 `tauri://`、asset scope、CSP | `typephp://asset/` + CSP + 受白名单约束的导航 |
| 安全模型 | capabilities + allowlist + scope + origin 校验 | 命令白名单 + origin 校验 + 资源 scope + 各命令防注入 |
| 系统 API | 剪贴板、通知、打印、拖拽、深度链接、单实例 | 剪贴板、系统通知（打印/拖拽/深度链接/单实例未做） |
| 生命周期与发布 | 生命周期钩子、bundler、代码签名、自动更新、dev server | 无；三端手动构建拷贝 exe，后台作业已记录 PID 并在窗口退出/超时时回收 |

## 3. 第一期最小补齐集（4 项）

优先补齐以下四项，使框架从「Demo 可用」达到「桌面应用可用」，并保持 C ABI 风格与三端一致。

### 3.1 异步事件通道与 UI 线程安全派发

- C API：`webview_emit(w, event, payload_json)`；`webview_eval()` 保证可从任意线程调用并派发回 UI 线程执行。
- JS 桥：`window.typephp.on(event, cb)` / `off(event, cb)`、`window.typephp._emit(event, payload)`；`invoke(cmd, payload, {timeout, signal})` 支持超时与取消。
- PHP 侧：`webview_emit(string $event, string $payload_json)` stub，后端作业完成时可直接推送事件，前端可逐步替代 5 秒轮询（保留轮询兼容）。

### 3.2 窗口事件回调与窗口控制

- C API：`webview_on_event(w, cb, userdata)`、`webview_close(w, force)`，以及 `webview_set_position`、`webview_center`、`webview_maximize`、`webview_minimize`、`webview_fullscreen`、`webview_focus`。
- 事件：`WEBVIEW_EVENT_CLOSE_REQUEST`（回调返回 0 阻止关闭，支持「未保存确认」）、`WEBVIEW_EVENT_RESIZE`、`WEBVIEW_EVENT_FOCUS`、`WEBVIEW_EVENT_BLUR`。
- PHP 侧：`webview_on_event(string $handler)`、`webview_close(int $force)`，事件_JSON_ 同步传入 PHP 回调。

### 3.3 原生对话框

- C API（异步回调式，避免阻塞 UI 循环）：`webview_dialog_open`、`webview_dialog_save`、`webview_dialog_message`、`webview_dialog_confirm`。
- 三端实现：GTK `GtkFileChooserDialog`/`GtkMessageDialog`、AppKit `NSOpenPanel`/`NSSavePanel`/`NSAlert`、Win32 `GetOpenFileNameW`/`GetSaveFileNameW`/`MessageBoxW`。
- 结果以 `dialog_result` 事件推送给前端，前端封装为 Promise：`typephp.dialog.open/save/message/confirm()`。

### 3.4 自定义协议资源加载与 CSP / 命令白名单

- C API：`webview_navigate(w, url)`、`webview_set_csp(w, csp)`、`webview_set_asset_provider(w, provider, userdata)`。
- 自定义协议 `typephp://asset/<项目根相对路径>`：三端注册 URI scheme handler，统一通过 `typephp_asset_read(string $path): string` 回调读取 `embedded-files` 内存归档，不必写回磁盘；替代启动时全量 HTML 内联。
- CSP：在 `webview_set_html` 注入 `<meta http-equiv="Content-Security-Policy">`，限制默认源与外连。
- 命令白名单与 origin 校验：JS 桥随请求携带 `origin`，IPC 分发前校验命令白名单（由 `Router.php` 的枚举集合生成）与合法 origin。

## 4. 第二期：托盘、剪贴板与系统通知

### 4.1 系统托盘与原生托盘菜单

- C API：`webview_tray_set_icon(w, icon_data, icon_len)`、`webview_tray_set_tooltip`、`webview_tray_set_menu`、`webview_tray_show`、`webview_tray_hide`、`webview_on_tray_event`。
- 图标直接来自 `embedded-files` 内存字节（Windows `ui/assets/tray.ico`，Linux/macOS `ui/assets/logo.png`），不写回磁盘。
- 菜单 JSON：`[{"id":"show","label":"Show Window"},{"id":"quit","label":"Quit"}]`，最多 16 项，由 `cpp/webview.h` 的 `webview_parse_tray_menu()` 统一解析。
- 三端实现：Linux `GtkStatusIcon` + `GtkMenu`（GdkPixbufLoader 从 PNG 字节构造图标）、macOS `NSStatusItem` + `NSMenu`（`NSImage initWithData:`）、Windows `Shell_NotifyIconW` + `CreatePopupMenu`（`CreateIconFromResourceEx` 直接从 ICO 字节构造 HICON）。
- 事件以 `tray_event` 推送到前端：`{"event":"click"}` / `double_click` / `right_click` / `{"event":"menu","id":"..."}`；IPC 命令 `tray_set`、`tray_show`、`tray_hide`、`window_focus`。

### 4.2 剪贴板

- C API：`webview_clipboard_read(w, &out_text)`（malloc UTF-8，调用方释放）、`webview_clipboard_write(w, text)`。
- 三端实现：GTK `GtkClipboard`、AppKit `NSPasteboard`、Win32 `CF_UNICODETEXT` + `OpenClipboard`/`SetClipboardData`。
- IPC 命令 `clipboard_read`、`clipboard_write`，前端封装 `window.typephp.clipboard.read()/write()`。

### 4.3 系统通知

- C API：`webview_notify(w, title, message)`。
- 三端实现：Linux `notify-send`（`g_spawn_async` argv 数组调用，不经 shell）、macOS `NSUserNotification`、Windows `NOTIFYICONDATAW` 的 `NIF_INFO` 气球提示。
- IPC 命令 `notify`，前端封装 `window.typephp.notify(title, message)`。

## 5. 后续梯队（本期不做）

全局快捷键、打印/拖拽、深度链接与单实例锁、应用生命周期与后台作业回收、安装器/签名/自动更新器、dev server 与热重载。

## 6. 实现状态（2026-12-25）

第一期四项 + 第二期三项已落地到 `cpp/webview.h`、`cpp/webview_common.cc`、`cpp/flyenv_bridge.h`、`cpp/flyenv_bridge.cc`、`cpp/webview.stub.php` 与三端后端：

- 事件通道：`webview_emit`、`webview_on_event`、`webview_eval` 线程安全派发；JS 桥新增 `on/off/_emit` 与 `invoke(..., {timeout, signal})`；PHP 侧 `typephp_webview_on_event()` 把窗口事件推给前端 `window_event`。
- 窗口控制：`webview_close`、`webview_set_position`、`webview_center`、`webview_maximize`、`webview_minimize`、`webview_fullscreen`、`webview_focus`；`close_requested` 回调返回 0 可阻止关闭。
- 原生对话框：`webview_dialog_open/save/message/confirm` 三端实现；C 回调推送 `dialog_result` 事件，前端 `window.typephp.dialog.*()` 返回 Promise；IPC 命令 `dialog_open/save/message/confirm`。
- 资源与安全：`typephp://asset/<项目根相对路径>` 由三端 URI scheme handler 通过 `typephp_asset_read()` 读取内嵌归档（已用于 `ui/` 图标与资源）；`webview_set_csp()` 在 `webview_set_html()` 注入 CSP meta；`Router.php` 校验命令白名单与 origin；`window_navigate`、`window_close` 命令受白名单约束。
- 托盘/剪贴板/通知：三端实现 `webview_tray_*`、`webview_clipboard_*`、`webview_notify`，C 回调经 `typephp_on_tray_event()` 推送 `tray_event`；前端 `window.typephp.tray/clipboard/notify` 封装，启动时自动创建托盘图标与「显示窗口 / 退出」菜单，语言切换时刷新菜单文案。
- 异步作业事件推送：`cpp/flyenv_bridge.cc` 的监听线程扫描 `flyenv-jobs/*.done` 并调用 `webview_emit("async_job_done")`；桥接层缓冲早期事件，前端收到后立刻拉取 `async_job_status`，保留 5 秒轮询兜底。`package_inventory`、`service_inventory`、`docker_inventory` 三类慢读取走同一协议。
- 数据库只读查询：新增 `db_sql_tables` / `db_sql_schema` / `db_sql_query`，仅允许本机回环地址的 MySQL/PostgreSQL 单条只读语句；密码通过环境变量传递且仅存于前端内存，不落盘、不缓存。
- 窗口状态持久化：`window_state_save` 将位置/尺寸/最大化状态写入 `~/.typephp/flyenv-window`，启动时由 `webview_set_initial_geometry()` 恢复；全局快捷键、单实例锁与深度链接仍按 §5 保持本期不做。
- 后台作业回收：worker 写入 `.pid`，`typephp_async_cleanup_all()` 在窗口退出时按 `owner` 终止本进程启动的活跃 worker，超时/陈旧作业也会调用 `typephp_async_job_kill()` 后清理文件。

## 7. 验收标准

- Linux / macOS / Windows 三端串行构建通过，headless IPC 自检 `ok=43 failed=0 asset=ok`（含非法窗口尺寸的预期拒绝断言）。
- `webview_emit` 能从后台线程推送事件并在前端 `window.typephp.on()` 收到。
- `webview_on_event` 的 `close_requested` 返回 0 时能阻止关闭，返回 1 时正常退出。
- 原生对话框三端均能返回路径或取消结果，前端 Promise 正常 resolve/reject。
- `typephp://asset/ui/style.css` 能读取内嵌资源；CSP meta 出现在加载的 HTML 中；白名单外命令与非法 origin 被拒绝。
- 托盘图标在桌面可见，左键恢复窗口、右键菜单「显示窗口 / 退出」正常触发 `tray_event`；剪贴板读写往返一致；通知在通知中心/气球提示可见。
- 包管理/服务/Docker 后台作业完成即通过 `async_job_done` 触发刷新，无需等待 5 秒轮询；窗口关闭后本进程启动的 worker 进程与作业文件被回收。
- 窗口位置/尺寸/最大化状态在重启后恢复；MySQL/PostgreSQL 只读查询与表结构浏览仅允许本机回环地址，写语句被拒绝，凭证不落盘。

其中 headless 自检覆盖资源读取、路径穿越防护、命令/origin 白名单与新增 IPC 命令的允许/无头降级；事件推送、关闭拦截、原生对话框、托盘、剪贴板与通知的实际桌面交互行为需在各平台 GUI 中人工确认。
