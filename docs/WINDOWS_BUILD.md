# Windows 构建说明

## WebView2 Runtime 与 SDK 的区别

Windows 10/11 内置（或可安装）的是 **WebView2 Runtime**，即浏览器引擎本体，提供
`ICoreWebView2*` COM 接口。应用编译和启动还需要 **WebView2 SDK**：

| 文件 | 作用 | 来源 |
| --- | --- | --- |
| `WebView2.h` | COM 接口声明 | NuGet `Microsoft.Web.WebView2` |
| `WebView2Loader.dll.lib` | 链接期导入库 | 同上 |
| `WebView2Loader.dll` | 运行期加载器，定位系统 Runtime 并创建环境；需放在 exe 同目录 | 同上 |
| `WebView2LoaderStatic.lib` | 可选，静态链接进 exe，免分发 loader DLL | 同上 |

SDK 二进制不提交到仓库。Windows 不会在系统目录提供可直接链接的 loader，因此需要下载 SDK。

## 获取 SDK

在 Box 根目录运行 GUI 包的下载脚本。可用 `WEBVIEW2_VERSION` 固定版本，当前 CI 使用 1.0.4443.33。使用同级源码时将 `vendor\swoole\typephp-gui` 换成 `..\typephp-gui`。

```powershell
powershell -NoProfile -ExecutionPolicy Bypass -File vendor\swoole\typephp-gui\scripts\fetch-webview2-sdk.ps1
```

也可手动下载
<https://www.nuget.org/packages/Microsoft.Web.WebView2>，将 `.nupkg` 改名为 `.zip` 解压，取
`build\native\include\WebView2.h` 与 `build\native\x64\` 下的库文件放入 `sdk\windows\`。

`sdk\windows\` 已被 `.gitignore` 忽略。

## 使用 Compiler 的 Windows 资产

在 VS 2022 x64 开发终端中使用 Python 3.10+、Composer 和同一份 TypePHP Compiler Windows x64 PHP 8.5 ZTS ZIP。将 ZIP 解压到独立目录，`--runtime-dir` 指向包含 `tpc.exe` 的目录。匹配的 SDK 必须含下列文件和能力。

- `php.exe`、`php8ts.dll`、Embed 导入库、`phpx.dll` 和 `phpx/lib/phpx.lib`。
- `phpx/include/typephp_std_container.h` 具有 NativeContainerSlot。
- `ext/php_sockets.dll`、开启线程支持的 `ext/php_swoole.dll` 以及其依赖。最终以应用的 `std::thread()` 运行测试为准。

当前固定 [TypePHP v0.12.0](https://github.com/swoole/typephp/releases/tag/v0.12.0) 的 `tpc_v0.12.0_windows_x64_php8.5.14-zts.zip`。ZIP 的 SHA-256 为 `830d7689aa75428259652611dbf570dfcfc9ae3cd35a794637126f6d93269c8b`。该 SDK 配套 PHPX v2.11.0 与开启线程的 Swoole 6.3.3 DLL。Windows 使用整套 SDK，Linux 与 macOS 从同一份 Swoole master 源码构建。Windows 不需要应用端另行编译扩展。

v0.12.0 的官方 ZIP [缺少解码器源码](bugs/windows-sdk-opcache.md)。CI 会在临时目录补齐文件。手工构建时将 [PHPX v2.11.0 的 thirdparty/opcache](https://github.com/swoole/phpx/tree/v2.11.0/thirdparty/opcache) 目录复制到解压后的 `phpx/thirdparty/opcache`，并将 PHPX 和 opcache 的 LICENSE 分别放到 SDK 的 `licenses/phpx.txt`、`licenses/opcache.txt`。保留原包的 DLL 和导入库。

~~~powershell
composer install --no-dev --prefer-dist --no-scripts --no-plugins
powershell -NoProfile -ExecutionPolicy Bypass -File vendor\swoole\typephp-gui\scripts\fetch-webview2-sdk.ps1
python -B scripts/build-windows.py --runtime-dir C:\sdk\typephp
~~~

[Windows 候选构建](../.github/workflows/windows-x64.yml) 在 main 和 release/box-0.1 分支的相关源码或构建配置变化时自动执行。从 swoole/typephp 的 GitHub Releases 下载 SDK 并在解压前核对 SHA-256。手动触发时需同时提供版本标签和对应 ZIP 的 SHA-256。专用 runner 使用逻辑 CPU 数。工作流在带空格和中文的临时目录安装最终 ZIP、执行无头自检、卸载并检查残留。全部通过后只上传 Box ZIP 和摘要到 Actions。

脚本从同一个根目录设置 PHP_HOME 和 PHPX_HOME，直接调用该包的 tpc.exe 编译 project.windows.yml。项目使用 GUI 子系统，生成 `.build\desktop\typephp-box\app\typephp-box.exe`。运行时 DLL 按导入表递归收集，只允许 SDK、本机系统 DLL 和单独准备的 WebView2Loader。先加载 sockets 再加载线程扩展。便携包只收录应用、运行依赖、最小 php.ini、声明和版本清单。UI、vendor 与 composer.lock 内嵌。用户无需安装 PHP、PHPX 或 Composer。

程序通过 Windows 应用清单请求 UTF-8，启动时只指定 exe 同目录的 php.ini，禁用额外目录扫描，保留用户环境供受管理的 PHP 使用。打包自检限制 PATH，在独立工作目录提供另一份 php.ini 和额外的扫描目录，设置 PHPRC 及 PHP_INI_SCAN_DIR，验证不会影响 Box 的线程与扩展加载。验收还需在未安装开发工具的 Windows 桌面验证非 ASCII 路径、缺少 WebView2 Runtime、升级、回滚和卸载。可选代码签名见[发布说明](RELEASE.md)。

## 自检

SSH / Session 0 无法创建交互式 WebView2 控制器，可用 headless IPC 自检：

由于程序是 Windows GUI 子系统（`no-console: true`），直接运行不会把 stdout 显示到终端，
需重定向捕获输出：

仅在重新构建后执行。旧版本自检可能停止真实 PHP-FPM。

```powershell
try {
    $env:TYPEPHP_IPC_SELFTEST = '1'
    $proc = Start-Process -FilePath .\.build\desktop\typephp-box\app\typephp-box.exe -RedirectStandardOutput .\selftest.out -Wait -PassThru
    Get-Content .\selftest.out
    if ($proc.ExitCode -ne 0 -or !(Select-String -Quiet -Path .\selftest.out -Pattern 'IPC_SELFTEST=ok=[1-9][0-9]* failed=0 asset=ok') -or
        !(Select-String -Quiet -Path .\selftest.out -Pattern 'EMBEDDED_SELFTEST=ok') -or
        !(Select-String -Quiet -Path .\selftest.out -Pattern 'CONTAINER_SELFTEST=ok') -or
        !(Select-String -Quiet -Path .\selftest.out -Pattern 'THREAD_SELFTEST=ok')) {
        throw 'TypePHP Box IPC selftest failed'
    }
} finally {
    Remove-Item Env:TYPEPHP_IPC_SELFTEST -ErrorAction SilentlyContinue
}
```

无头自检使用临时目录和模拟数据，结束后自动退出。交互式桌面可将上面的环境变量替换为 `TYPEPHP_WEBVIEW_SELFTEST`，另检查输出包含 `WEBVIEW_SELFTEST=ok`。

GUI 请在 Windows 桌面直接双击 `typephp-box.exe` 运行。

## WebView2 用户数据目录与跨会话启动

正常桌面启动时，WebView2 用户数据目录为 `%LOCALAPPDATA%\TypePHP\com.typephp.box`。

WebView2 的浏览器子进程由交互桌面会话（Console Session）中的登录用户拉起。若主进程来自
另一个会话/账户（如 SSH、服务或提权终端），主进程的 `%LOCALAPPDATA%` 属于另一用户，浏览器
无权写入，会出现弹窗「无法创建数据目录 / Microsoft Edge 无法读取和写入其数据目录」并白屏。

GUI 包的 `framework/webview/windows/webview_win.cc` 通过 `ProcessIdToSessionId()` 与 `WTSGetActiveConsoleSessionId()`
判断两者是否处于同一会话：跨会话启动时向 `CreateCoreWebView2EnvironmentWithOptions()` 传
`nullptr`，让 WebView2 使用默认数据目录（exe 同目录下的 `<exe>.WebView2`）；该目录已被
`.gitignore` 忽略。如需避免跨用户数据目录冲突，请始终在登录用户的桌面会话中双击运行。
