# TypePHP 桌面基础框架：与 Tauri 的能力对比及补齐规划

> 历史评审。以下名称和路径沿用拆分前的目录结构，最后一个合并版本为 `4c57a73`。当前项目边界和运行方式见 [TypePHP Box 首页](../README.md)。

记录日期：2026-12-25

## 1. 当前框架现状

`typephp-flyenv` 使用的桌面基础框架由「zserge/webview 风格的最小 C ABI + TypePHP AOT 后端」构成，三端分别基于系统 WebView：

| 平台 | 后端 | 源文件 |
|---|---|---|
| Linux | WebKitGTK 4.1 + GTK3 | `framework/webview/linux/webview_linux.cc` |
| macOS | WKWebView + AppKit | `framework/webview/macos/webview_macos.mm` |
| Windows | WebView2 + Win32 | `framework/webview/windows/webview_win.cc` |

公共 C ABI（`../framework/webview/webview.h`） 包含窗口生命周期、事件、系统集成与资源接口。第三期双窗口示例（`DUAL_WINDOW.md`） 复用三个平台后端，在同一事件循环内管理主窗口和只读日志窗口。

FlyEnv 和示例共用 `framework/webview/webview_ipc.h` 注入的 window.typephp。原生桥在 UI 线程调用 PHP 分派函数，并将响应交回发起请求的页面。阻塞分派函数会影响该线程上的所有窗口。

前端资源全部经 `embedded-files: ui` 打进单文件二进制，经 `typephp://asset/ui/...` 加载；CSP 禁止外部连接。
本地内置 jQuery 3.6.0（MIT，`ui/vendor/jquery.min.js` 与 `LICENSE.jquery.txt`），不依赖 CDN；导航、详情子页、数据库 tab 与扩展详情等关键事件委托保持原生实现，避免可选库加载失败时中断 `app.js` 初始化。

慢任务通过 [TypePHP 工作线程](THREADS.md) 调度。完成事件触发状态查询，前端定时查询可处理事件丢失。

[第四期离线发布与恢复](RELEASE.md) 覆盖版本同步、三端打包入口、运行库检查、签名选项和 ZIP 更新回滚。

第五期 Desktop SDK（`../framework/README.md`） 提供应用宿主、命令注册、按窗口授权与可选插件。在仓库根目录运行 `python3 -B scripts/export-sdk.py` 生成 `dist/typephp-desktop-sdk.zip`。源码包包含三端示例配置和离线测试，使用方自行提供 TypePHP 工具链与各平台依赖。

2026-12-30 在 Linux x86-64 上将 SDK ZIP 解压到独立目录，完成示例编译和双窗口图形自检。核对符号表，示例包含注册表和多窗口宿主，未链接 FlyEnv 路由或三个系统插件的 PHP 绑定。FlyEnv 增加 REGISTRY_SELFTEST，覆盖后台任务授权和伪造主窗口来源的拒绝路径。两个 Linux 包均通过临时安装、图形自检和卸载测试。ZIP 安装器也通过了错误升级拒绝测试。macOS 和 Windows 尚未原生构建验证。

第六期开发工具（`../framework/README.md`） 提供单窗口和双窗口脚手架、统一构建与运行命令、前端整页热重载、窗口内 IPC 调试面板和 TypeScript 声明生成。仓库根目录运行 `python3 desktop.py dev` 开发 FlyEnv，`python3 desktop.py --dual dev` 开发示例。开发版与普通版使用不同的输出目录。FlyEnv 的 [IPC 声明](../types/desktop.d.ts) 覆盖所有公开命令名，尚未标注的结果类型为 `unknown`。

2026-12-30 在 Linux x86-64 上，从 SDK 源码包创建单窗口项目，验证一次刷新同时加载 HTML、CSS 和 JS 改动，PHP 计数跨刷新保留。调试面板通过成功、失败、隐私和清空检查。双窗口示例及 FlyEnv 普通版通过图形自检，ZIP 和 DEB 通过隔离安装与卸载。三个项目的声明通过 TypeScript 严格检查。macOS 和 Windows 暂未进行原生验证。

第七期桌面交互（`../framework/README.md`） 提供原生菜单、全局快捷键、文件拖放、应用链接接收和显示器管理。FlyEnv 主窗口可切换中英文菜单、打开项目和日志、移动到下一显示器及退出。双窗口示例（`DUAL_WINDOW.md`） 演示全部六个插件命令，日志子窗口仍只读。Linux X11 已验证菜单激活、快捷键注册和释放、显示器定位、启动链接和窗口权限。文件列表和快捷键按下在测试内模拟，跨物理显示器、原生 Wayland、macOS 及 Windows 尚未实测。

### 1.1 基础库与应用层的分层边界

各层按构建目标组合，示例无需链接 FlyEnv 应用层。

| 层次 | 文件 | 职责 | 依赖 |
|---|---|---|---|
| 基础库 | `framework/webview/webview.h`、`framework/webview/webview_common.cc`、`framework/webview/linux/`、`framework/webview/macos/`、`framework/webview/windows/` | 纯通用 WebView C ABI：窗口生命周期、窗口事件与控制、原生对话框、自定义协议资源 provider、CSP 注入、托盘/剪贴板/通知、通用 DOM `webview:event` 事件通道；通用辅助 `webview_mime_for()`、`webview_inject_csp()`、`webview_parse_tray_menu()` | 仅平台系统库，不依赖 PHP 或 FlyEnv |
| SDK 核心 | `framework/webview/webview_ipc.h`、`framework/core/` | JS 协议、命令注册、来源授权、分派与错误响应 | PHP、WebView C ABI |
| 通用宿主 | `framework/host/` | 管理窗口、定向事件与子窗口销毁 | WebView C ABI、PHPX |
| 可选插件 | `framework/plugins/` | 对话框、剪贴板、通知和桌面交互的 PHP 命令与原生绑定 | SDK 核心及宿主提供的窗口查找函数 |
| 应用层 | `cpp/flyenv_bridge.h`、`cpp/flyenv_bridge.cc`、`cpp/webview.stub.php`、`src/` | FlyEnv 的 PHP 命令分派、CSP 策略、内嵌资源 scope、事件转发、headless 自检与 PHP 绑定 | 通过 `webview_bind()`、`webview_set_init_script()`、`webview_set_asset_provider()`、`webview_set_csp()` 使用基础库 |

后端通过 `webview_set_init_script()` 注入宿主脚本、通过 `webview_emit()` 派发通用 `webview:event` DOM CustomEvent；SDK 的 JS 桥负责把它路由到 `window.typephp.on()`。基础库仅保留 `typephp://asset/` 资源协议约定，不出现 `window.typephp`、PHP 绑定或任何 `typephp_*` 应用符号。

## 2. 与 Tauri 的能力差距

| 能力 | Tauri | 当前框架 |
|---|---|---|
| 异步后端与事件推送 | Rust 线程池 + `invoke` 异步 + `AppHandle::emit` | TypePHP 工作线程、完成事件和状态查询 |
| 窗口管理 | 多窗口、位置/尺寸/最大化/全屏/图标/显示器、窗口事件 | FlyEnv 仍为单窗口，独立示例支持主窗口和可重开的子窗口 |
| 原生对话框 | `dialog` 插件（open/save/message/ask） | 可选对话框插件，含文件、目录、保存、消息和确认 |
| 菜单与托盘 | 原生菜单、系统托盘、全局快捷键 | 原生菜单组和托盘菜单，可按需注册一个全局快捷键（Linux 依赖 X11） |
| 资源与导航 | 自定义协议 `tauri://`、asset scope、CSP | `typephp://asset/` + CSP + 受白名单约束的导航 |
| 安全模型 | capabilities + allowlist + scope + origin 校验 | 宿主给定来源、按窗口授权、资源范围和参数检查 |
| 系统 API | 剪贴板、通知、打印、拖拽、深度链接、单实例 | 剪贴板、系统通知、单实例、文件拖放和链接接收，尚缺打印和自动配置协议关联 |
| 生命周期与发布 | 生命周期钩子、bundler、代码签名、自动更新、dev server | ZIP、DEB、macOS 应用包、可选签名和离线回滚，退出前回收工作线程 |

## 3. 第一期最小补齐集（4 项）

优先补齐以下四项，使框架从「Demo 可用」达到「桌面应用可用」，并保持 C ABI 风格与三端一致。

### 3.1 异步事件通道与 UI 线程安全派发

- C API：`webview_emit(w, event, payload_json)`；`webview_eval()` 保证可从任意线程调用并派发回 UI 线程执行。
- JS 桥：`window.typephp.on(event, cb)` / `off(event, cb)`、`window.typephp._emit(event, payload)`；`invoke(cmd, payload, {timeout, signal})` 支持超时与取消。
- PHP 侧：`webview_emit(string $event, string $payload_json)` stub，后端作业完成时可直接推送事件，前端继续定时查询状态。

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
- 注册与授权由 `src/Router.php` 配置。来源选取独立于 JS 请求字段，FlyEnv 主窗口使用 main，后台任务使用 worker。注册表根据 `typephp_job_commands()` 生成工作线程权限，禁止从后台再次启动任务或访问系统插件。

## 4. 第二期：托盘、剪贴板、系统通知与单实例

### 4.1 系统托盘与原生托盘菜单

- C API：`webview_tray_set_icon(w, icon_data, icon_len)`、`webview_tray_set_tooltip`、`webview_tray_set_menu`、`webview_tray_show`、`webview_tray_hide`、`webview_on_tray_event`。
- 图标直接来自 `embedded-files` 内存字节（Windows `ui/assets/tray.ico`，Linux/macOS `ui/assets/logo.png`），不写回磁盘。
- 菜单 JSON：`[{"id":"show","label":"Show Window"},{"id":"quit","label":"Quit"}]`，最多 16 项，由 `framework/webview/webview.h` 的 `webview_parse_tray_menu()` 统一解析。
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

### 4.4 单实例与已有窗口激活

- C API：`webview_single_instance_acquire(const char *id)`、`webview_single_instance_release()`，位于基础库层，与 FlyEnv 的 IPC 协议无关。
- 在 `php_webview_open()` 中于 `TYPEPHP_IPC_CMD`、`TYPEPHP_IPC_SELFTEST`与 GUI 自检之后、`webview_create()` 之前调用；获得所有权才创建窗口，窗口销毁后释放。
- 三端实现：Linux 使用 `$XDG_RUNTIME_DIR`（或 `~/.typephp`）下的 `flock` 锁与 Unix socket，由 GTK 主循环 `g_io_add_watch` 接收激活请求；macOS 使用 `TMPDIR` 下的 `flock` 锁与 `NSDistributedNotificationCenter` 通知；Windows 使用会话内 Named Mutex 与 `FindWindowW`/`ShowWindow`/`SetForegroundWindow`。
- 第二实例不创建 WebView、托盘图标或后台作业，只唤醒已有窗口（包括隐藏到托盘或最小化的窗口）并立即退出；进程异常退出导致锁被放弃时，后启动的实例自动接管。

## 5. 后续梯队（本期不做）

全局快捷键、打印/拖拽、深度链接、安装器/签名/自动更新器、dev server 与热重载。

## 6. 实现状态（2026-12-25）

第一期四项 + 第二期四项已落地到 `framework/webview/webview.h`、`framework/webview/webview_common.cc`、`cpp/flyenv_bridge.h`、`cpp/flyenv_bridge.cc`、`cpp/webview.stub.php` 与三端后端：

- 事件通道：`webview_emit`、`webview_on_event`、`webview_eval` 线程安全派发；JS 桥新增 `on/off/_emit` 与 `invoke(..., {timeout, signal})`；PHP 侧 `typephp_webview_on_event()` 把窗口事件推给前端 `window_event`。
- 窗口控制：`webview_close`、`webview_set_position`、`webview_center`、`webview_maximize`、`webview_minimize`、`webview_fullscreen`、`webview_focus`；`close_requested` 回调返回 0 可阻止关闭。
- 原生对话框：`webview_dialog_open/save/message/confirm` 三端实现；C 回调推送 `dialog_result` 事件，前端 `window.typephp.dialog.*()` 返回 Promise；IPC 命令 `dialog_open/save/message/confirm`。
- 资源与安全：`typephp://asset/<项目根相对路径>` 由三端 URI scheme handler 通过 `typephp_asset_read()` 读取内嵌归档（已用于 `ui/` 图标与资源）；`webview_set_csp()` 在 `webview_set_html()` 注入 CSP meta；`Router.php` 校验命令白名单与 origin；`window_navigate`、`window_close` 命令受白名单约束。
- 托盘/剪贴板/通知：三端实现 `webview_tray_*`、`webview_clipboard_*`、`webview_notify`，C 回调经 `typephp_on_tray_event()` 推送 `tray_event`；前端 `window.typephp.tray/clipboard/notify` 封装，启动时自动创建托盘图标与「显示窗口 / 退出」菜单，语言切换时刷新菜单文案。
- [后台任务](THREADS.md) 通过 TypePHP 的 `std::thread()` 执行，支持进度、取消和退出回收。前端监听 `async_job_done`，同时保留状态轮询。
- 数据库只读查询与 MySQL 连接浏览：新增 `db_sql_tables` / `db_sql_schema` / `db_sql_query`，仅允许本机回环地址的 MySQL/PostgreSQL 单条只读语句；密码通过 `env MYSQL_PWD=...` / `env PGPASSWORD=...` 在 `timeout` 内部传递，默认仅存于前端内存。用户点击「保存账号密码」后经 `db_credentials_save` 持久化到 `~/.typephp/flyenv-db-credentials.json`（权限 0600），启动时由 `db_credentials_get` 回填表单；「连接」执行 `db_mysql_connect`（`SELECT VERSION()` + `SHOW DATABASES` + `SHOW TABLES` + 首表前 50 行），连接按钮切换为「关闭连接」用于断开并清空浏览状态；数据库不提供手工输入框，仅通过连接后的下拉框选择数据库与表，分别调用 `db_mysql_tables` / `db_mysql_rows` 自动刷新表列表与记录表格；`db_mysql_rows` 支持 `page` / `page_size`（默认 50，最大 200）与 `SELECT COUNT(*)` 总数统计，前端提供首页/上一页/下一页/末页与每页条数选择，切换数据库或表时重置到第 1 页。数据库页按 MySQL / Redis / PostgreSQL / SQLite tab 过滤实例与操作面板，不单独列出 Docker 容器清单，而是根据运行中容器发布的宿主端口为 MySQL / Redis 实例标注「宿主机」或「容器」部署。
- 窗口状态持久化：`window_state_save` 将位置/尺寸/最大化状态写入 `~/.typephp/flyenv-window`，启动时由 `webview_set_initial_geometry()` 恢复；全局快捷键与深度链接仍按 §5 保持本期不做。
- 单实例：`webview_single_instance_acquire()` 在 `php_webview_open()` 中保证同一用户会话只存在一个应用窗口与托盘图标，第二次启动唤醒已有窗口并退出；单命令 IPC、headless 自检与缓存预热不受影响。
- 系统设置页：`system_settings` 读取、`settings_set` 更新 `~/.typephp/flyenv-settings.json` 中的 `tray_enabled`（默认启用）；禁用托盘时立即隐藏托盘图标、不再自动创建，点击窗口关闭按钮允许真正退出而不是隐藏到无托盘入口。
- 退出时由 `typephp_async_cleanup_all()` 统一通知运行中的线程取消，等待全部回收后再销毁 WebView。
- 前端点击委托：`panel` 的单一 `click` 监听内不得用 `var payload` 遮蔽外层 `payload()` 助手（`var` 提升会使扩展详情、扩展启停、FPM 控制、php.ini 保存等整条派发链抛出 `TypeError: payload is not a function`）；数据库 SQL 分支局部变量改名为 `sqlPayload`。
- 项目管理（开发助手第一期）：`webview_dialog_select_dir()` 提供三端原生单选目录对话框（Linux GTK `SELECT_FOLDER`、macOS `NSOpenPanel` 仅目录、Windows `IFileDialog` + `FOS_PICKFOLDERS`），前端表单同时输入项目名称与目录；`src/Projects.php` 的有界扫描自动统计编程语言占比，并解析 `composer.json`、`package.json`、`go.mod`、`Cargo.toml`、`requirements.txt` / `pyproject.toml`、`pom.xml` / `build.gradle`、`Gemfile` 的依赖、版本约束、脚本与环境文件，结果持久化到 `~/.typephp/flyenv-projects.json`（0600）。`project_add/list/remove/refresh` 支持增删改与重新分析。项目管理为两级页面：列表页仅展示项目与主编程语言彩色 LOGO，点击项目进入详情页展示完整语言分布、依赖与环境文件；主语言过滤 HTML / CSS / JavaScript / TypeScript / SQL / Shell / PowerShell 等辅助语言且仅取占比 ≥ 20% 的前两项，`package.json` 标记为 Node.js（普通前端 `.js` 不标记），检测到 `.vue` 文件或 Vue 系列依赖时附加 `ui/assets/vue.svg` 彩色 Vue 图标。详情页提供 `project_open` 三项打开工具（`target` 为 `vscode` / `terminal` / `explorer`），仅允许已登记项目路径，经 `typephp_async_spawn()` detached 启动以避免阻塞 WebView 主线程；Linux 探测 `code`/`codium` 与常见终端模拟器及 `xdg-open`，macOS 使用 `open -a`，Windows 使用 `Start-Process`（优先 Windows Terminal）。构建与部署尚未实现，作为后续批次。

## 7. 验收标准

- Linux / macOS / Windows 需要分别构建验收。无头 IPC 自检须输出 `NAV_SELFTEST=ok`、`CONTAINER_SELFTEST=ok`、`THREAD_SELFTEST=ok` 和 `IPC_SELFTEST=ok=54 failed=0 asset=ok`，且进程退出码为 0。
- `webview_emit` 能从后台线程推送事件并在前端 `window.typephp.on()` 收到。
- `webview_on_event` 的 `close_requested` 返回 0 时能阻止关闭，返回 1 时正常退出。
- 原生对话框三端均能返回路径或取消结果，前端 Promise 正常 resolve/reject。
- `typephp://asset/ui/style.css` 能读取内嵌资源；CSP meta 出现在加载的 HTML 中；白名单外命令与非法 origin 被拒绝。
- 托盘图标在桌面可见，左键恢复窗口、右键菜单「显示窗口 / 退出」正常触发 `tray_event`；点击窗口关闭按钮仅隐藏窗口到托盘、程序不退出，托盘菜单「退出」才真正退出并回收后台 worker；剪贴板读写往返一致；通知在通知中心/气球提示可见。
- 包管理、服务、Docker 任务结束后由 `async_job_done` 触发状态查询。检查切页取消和应用退出时的线程回收。
- 窗口位置/尺寸/最大化状态在重启后恢复；MySQL/PostgreSQL 只读查询与表结构浏览仅允许本机回环地址，写语句被拒绝；未点击「保存账号密码」时凭证不落盘，点击后仅写入权限 0600 的用户目录文件。MySQL 页点击「连接」后显示版本、数据库与数据表下拉框以及首表记录，切换数据库自动刷新全部表并显示首表记录，切换表显示对应记录；记录列表可翻页并切换每页条数（20/50/100/200），页码与总条数正确更新。
- 重复启动应用只保留一个窗口和一个托盘图标，第二个进程唤醒已有窗口（含隐藏到托盘/最小化状态）后退出；单命令 IPC、headless 自检与缓存预热不被单实例锁拦截。

### 第一期回归与自检

在项目根目录执行 `php -n tests/phase1.php` 和 `node tests/phase1-webview.js` 即可检查 FPM 匹配、进程隔离、IPC 判定、异步超时及模拟 WebView 消息。两项测试均无需编译或运行真实服务。

下列命令仅用于从本次源码重新构建的应用。旧二进制的自检可能停止真实 PHP-FPM。Windows 参见 [Windows 自检说明](WINDOWS_BUILD.md#自检)。

```sh
TYPEPHP_IPC_SELFTEST=1 ./typephp-flyenv
TYPEPHP_WEBVIEW_SELFTEST=1 ./typephp-flyenv
TYPEPHP_WEBVIEW_SELFTEST=3 ./typephp-flyenv
TYPEPHP_WEBVIEW_SELFTEST=1 TYPEPHP_WEBVIEW_CSP="default-src 'none'; script-src 'unsafe-inline'" ./typephp-flyenv
```

两种入口均在独立临时目录内运行。自检使用模拟安装、服务清单和作业输出，禁止启动外部命令。第 52 至 54 项分别验证已有目录未登记、工具名无效和目录不存在。IPC 拒绝、业务失败、异步终态和资源读取分别断言。非预期结果或超时应返回非零退出码。

图形自检还会打开专用测试页，通过系统 WebView 在慢任务期间读取设置、取消任务并接收 PHP 列表任务事件并核对 DOM 中唯一的 CSP，成功输出 `WEBVIEW_SELFTEST=ok`。将 `TYPEPHP_WEBVIEW_SELFTEST` 设为 2 至 10 可在同一进程内依次创建、验证和销毁指定数量的窗口。默认策略下每个窗口还会通过 `typephp://asset/` 加载并解码内嵌图标。自定义策略可能禁用图片，因此只检查策略本身和 IPC 调用。

若要验证失败路径，可将 `TYPEPHP_WEBVIEW_CSP` 设为 `default-src 'none'; script-src 'none'`。测试页的内联脚本无法运行，程序应在约 20 秒后输出 `WEBVIEW_SELFTEST=fail` 并以 1 退出。事件推送、关闭拦截、原生对话框、托盘、剪贴板与通知仍需按 §8 人工确认。

真实 FPM 启停命令均需显式提供安装目录 `path`。前端停止时同时传入当前显示的 `master_pid`。配置对应多个 master 或进程复核失败时，刷新状态并检查对应进程。

## 8. 三端图形界面验收清单

以下为真实桌面环境下的人工验收项，headless IPC 自检无法替代。§8.1 每端均需逐项通过，§8.2～§8.4 为各平台特有项；§5 中「本期不做」的能力不纳入本清单。

### 8.1 三端通用（Linux / macOS / Windows 各自执行）

**框架能力**

- [ ] 启动后窗口标题、布局、SVG 图标与 `logo.png` 正常显示；`typephp://asset/ui/style.css` 经内嵌归档加载，无 404 与控制台错误，HTML 中包含 CSP meta；主导航仅由左侧菜单承担，右侧无重复的全局 tab，PHP 版本选择器仅在依赖所选 PHP 的页面显示
- [ ] `window.typephp.invoke()` 正常往返；白名单外命令、非法 origin 与路径穿越资源请求被拒绝
- [ ] 后台线程 `webview_emit` 事件能在前端 `window.typephp.on()` 收到；早期事件在桥接脚本就绪后回放
- [ ] 点击窗口关闭按钮后窗口隐藏到托盘、进程与托盘图标均保留；托盘左键恢复并聚焦窗口，托盘菜单「退出」真正退出；窗口尺寸/位置/最大化状态在重启后恢复
- [ ] 重复双击启动应用时只保留一个窗口与一个托盘图标，第二个进程唤醒已有窗口（包括已隐藏到托盘的状态）并退出，输出 `SINGLE_INSTANCE=existing`
- [ ] 系统设置页可关闭/启用系统托盘，切换立即生效并重启后保持：禁用时无托盘图标、点击窗口关闭按钮直接退出；重新启用后托盘图标与菜单恢复正常
- [ ] 原生 `open` / `select_dir` / `save` / `message` / `confirm` 对话框结果正确返回，取消时前端 Promise 正常 resolve/reject，无界面卡死
- [ ] 项目管理列表页只展示项目列表与主编程语言彩色 LOGO（排除 HTML/CSS/JS/SQL/Shell 等辅助语言、仅展示高占比主语言，Node.js 与 Vue 单独标记）；输入项目名称并通过系统原生目录选择器单选目录后可添加项目；点击项目进入详情页，查看语言分布、各清单（composer.json / package.json / go.mod / Cargo.toml / requirements.txt 等）的依赖、版本约束、脚本与环境文件；详情页可调用 VSCode 打开、进入终端、文件浏览器三项工具，重新分析、返回列表、移除与重启后持久化正常
- [ ] 托盘图标可见，左键恢复并聚焦窗口，右键菜单「显示窗口 / 退出」以本地语言正常显示（不出现 `\uXXXX` 字面转义）并触发 `tray_event`；切换语言后菜单文案同步刷新
- [ ] 剪贴板写入后从系统剪贴板读回一致（含中文 UTF-8）
- [ ] 系统通知在通知中心或气球提示中可见（含中文标题与正文）
- [ ] 退出应用时，运行中的工作线程收到取消通知并被回收，等待中的任务不再启动

**应用功能**

- [ ] 概览页显示 CPU、内存、磁盘、网络、uptime、load（无 load 概念的平台隐藏）、uname、系统发行版；语言徽章渐进加载，切页返回命中缓存不长时间空白
- [ ] 明亮 / 暗黑主题切换立即生效并在重启后保持；中文 / 英文切换即时刷新界面文案与托盘菜单
- [ ] 选中 PHP 版本后持久化保存，重启应用自动切回该版本
- [ ] PHP 扩展与 php.ini 不作为主菜单项，而是在 PHP 版本详情子页面中按所选 PHP 管理：可浏览/启停扩展、查看 `php --ri <ext>` 详情，读取、编辑与保存对应 PHP 的 php.ini；PHP-FPM 配置项保存与启停按权限执行并有清晰结果提示
- [ ] 日志页可分别查看 PHP error log、PHP-FPM log 与 Nginx log；Nginx 仅展示信息（启停需 root，本期不做）
- [ ] 包管理 / 服务 / Docker 清单由 `async_job_done` 事件触发即时刷新，无需等待轮询兜底；容器日志与镜像清理、Docker 启动/停止操作响应正确
- [ ] 数据库页顶部提供 MySQL / Redis / PostgreSQL / SQLite 四个页面级 tab，各 tab 仅展示对应数据库实例与操作面板（不出现其他数据库或 Docker 容器清单）；MySQL / Redis 实例名称后标注「宿主机」或「容器」部署；可浏览 Redis、SQLite 与本机回环 MySQL / PostgreSQL 的表列表、Schema 与只读查询结果；写语句与非回环地址被拒绝，未点击「保存账号密码」时凭证仅存前端内存，点击后写入 0600 的用户目录文件
- [ ] 环境变量页展示系统环境变量，无卡顿或报错

### 8.2 Linux（WebKitGTK 4.1 + GTK3）

- [ ] 已安装 `libwebkit2gtk-4.1-dev`、`libgtk-3-dev` 与 `notify-send`；串行构建成功，启动不依赖未安装的桌面组件
- [ ] `GtkStatusIcon` 托盘在支持 StatusIcon 的 X11 桌面可见（如 XFCE / 经典 GNOME）；仅在 AppIndicator 下支持的桌面记录降级表现
- [ ] `notify-send` 以 argv 数组调用，不经 shell；中文通知正常显示，缺少 `notify-send` 时不崩溃
- [ ] apt 包列表与 systemd 服务列表异步加载不阻塞渲染；无管理员权限时安装/启停给出明确提示
- [ ] 脚本语言面板展示 bash / sh，命令执行与超时封装无临时文件互相覆盖
- [ ] GTK 弃用警告（如 `gtk_status_icon_*`）不影响功能

### 8.3 macOS（WKWebView + AppKit）

- [ ] 通过 `scripts/package-macos.sh` 生成 `TypePHP FlyEnv.app`，双击或 `open` 启动为普通 GUI 应用，不弹出 Terminal.app；WKWebView 首屏渲染正常，无卡死或白屏
- [ ] launchd 服务列表与 Homebrew 包列表异步加载，点击不卡死、不阻塞 UI 渲染
- [ ] `NSStatusItem` 菜单栏显示缩放后的正方形小图标（非长条）；鼠标左键点击只恢复窗口显示、不弹菜单，右键点击才弹出 `NSMenu` 菜单且中英文文案切换后立即刷新
- [ ] `NSUserNotification` 通知在系统通知中心可见；若系统版本或权限限制导致不显示，记录系统设置项与降级表现
- [ ] `NSPasteboard` 读写往返一致；`NSOpenPanel` / `NSSavePanel` / `NSAlert` 弹出与结果回调正常
- [ ] Homebrew 不会被应用自动触发更新；后台作业回收与窗口几何恢复生效

### 8.4 Windows（WebView2 + Win32）

- [ ] 已安装 WebView2 Runtime，`WebView2Loader.dll` 与 `typephp-flyenv.exe` 同目录，以 GUI 子系统（`no-console: true`）构建、双击启动不弹出终端窗口，首屏无闪退或白屏；跨会话用户数据目录权限正常
- [ ] `Shell_NotifyIconW` 托盘图标（从内存 ICO 字节构造、不写临时文件）在任务栏通知区域可见，左键/右键菜单及中文文案切换正常
- [ ] `NOTIFYICONDATAW` 气球通知可见；`CF_UNICODETEXT` 剪贴板中文读写往返一致
- [ ] `GetOpenFileNameW` / `GetSaveFileNameW` / `MessageBoxW` 对话框结果与前端 Promise 行为正确
- [ ] winget 包列表、Windows Services 服务列表与 Docker 清单异步加载；PowerShell / CMD 脚本语言检测正常展示，不再显示 bash 报错
- [ ] CPU / 内存数值非零，无 load 指标行；首屏启动无明显长时间无响应
- [ ] 中英文切换、明亮/暗黑主题、窗口几何恢复与后台作业回收生效
