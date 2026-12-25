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

IPC 模型（`cpp/webview.h:39-68`、`cpp/webview_bridge.cc:16-47`）：前端 `window.typephp.invoke(cmd, payload)` 通过 WebView 的 message handler 发送 JSON，C++ 在 **UI 线程同步调用** PHP `typephp_dispatch(string)`，再把响应 JSON 通过 `webview_eval("window.typephp._resolve(...)")` 返回 Promise。PHP 与 WebView 同进程同线程，PHP 阻塞即界面停止渲染。

当前慢任务的应对方式是「detached 后台 shell 作业 + JS 每 5 秒轮询」（`src/AsyncJobs.php`、`ui/app.js`），没有后端主动事件通道。

## 2. 与 Tauri 的能力差距

| 能力 | Tauri | 当前框架 |
|---|---|---|
| 异步后端与事件推送 | Rust 线程池 + `invoke` 异步 + `AppHandle::emit` | UI 线程同步 IPC，靠轮询绕过 |
| 窗口管理 | 多窗口、位置/尺寸/最大化/全屏/图标/显示器、窗口事件 | 仅初始尺寸与 `resizable`，单窗口 |
| 原生对话框 | `dialog` 插件（open/save/message/ask） | 无 |
| 菜单与托盘 | 原生菜单、系统托盘、全局快捷键 | 无（macOS 仅有最简 Quit 菜单） |
| 资源与导航 | 自定义协议 `tauri://`、asset scope、CSP | 全量 HTML 内联（含 60 个 SVG data URI），无 URL 导航与 CSP |
| 安全模型 | capabilities + allowlist + scope + origin 校验 | 前端可 invoke 所有已注册命令，由各命令自行防注入 |
| 系统 API | 剪贴板、通知、打印、拖拽、深度链接、单实例 | 无 |
| 生命周期与发布 | 生命周期钩子、bundler、代码签名、自动更新、dev server | 无；三端手动构建拷贝 exe，后台子进程未跟踪回收 |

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

## 4. 后续梯队（本期不做）

原生菜单与托盘、全局快捷键、剪贴板/通知/打印/拖拽、深度链接与单实例锁、应用生命周期与后台作业回收、安装器/签名/自动更新器、dev server 与热重载。

## 5. 实现状态（2026-12-25）

四项已落地到 `cpp/webview.h`、`cpp/webview_bridge.cc`、`cpp/webview.stub.php` 与三端后端：

- 事件通道：`webview_emit`、`webview_on_event`、`webview_eval` 线程安全派发；JS 桥新增 `on/off/_emit` 与 `invoke(..., {timeout, signal})`；PHP 侧 `typephp_webview_on_event()` 把窗口事件推给前端 `window_event`。
- 窗口控制：`webview_close`、`webview_set_position`、`webview_center`、`webview_maximize`、`webview_minimize`、`webview_fullscreen`、`webview_focus`；`close_requested` 回调返回 0 可阻止关闭。
- 原生对话框：`webview_dialog_open/save/message/confirm` 三端实现；C 回调推送 `dialog_result` 事件，前端 `window.typephp.dialog.*()` 返回 Promise；IPC 命令 `dialog_open/save/message/confirm`。
- 资源与安全：`typephp://asset/<项目根相对路径>` 由三端 URI scheme handler 通过 `typephp_asset_read()` 读取内嵌归档（已用于 `ui/` 图标与资源）；`webview_set_csp()` 在 `webview_set_html()` 注入 CSP meta；`Router.php` 校验命令白名单与 origin；`window_navigate`、`window_close` 命令受白名单约束。

## 6. 验收标准

- Linux / macOS / Windows 三端串行构建通过，headless IPC 自检 `ok=32 failed=0 asset=ok`。
- `webview_emit` 能从后台线程推送事件并在前端 `window.typephp.on()` 收到。
- `webview_on_event` 的 `close_requested` 返回 0 时能阻止关闭，返回 1 时正常退出。
- 原生对话框三端均能返回路径或取消结果，前端 Promise 正常 resolve/reject。
- `typephp://asset/ui/style.css` 能读取内嵌资源；CSP meta 出现在加载的 HTML 中；白名单外命令与非法 origin 被拒绝。

其中 headless 自检覆盖资源读取、路径穿越防护与命令/origin 白名单；事件推送、关闭拦截与原生对话框的交互行为需在各平台桌面 GUI 中人工确认。
