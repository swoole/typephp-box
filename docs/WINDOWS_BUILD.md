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

在 Box 根目录运行 GUI 包的下载脚本。可用 `WEBVIEW2_VERSION` 固定版本。使用同级源码时将 `vendor\swoole\typephp-gui` 换成 `..\typephp-gui`。

```powershell
powershell -NoProfile -ExecutionPolicy Bypass -File vendor\swoole\typephp-gui\scripts\fetch-webview2-sdk.ps1
```

也可手动下载
<https://www.nuget.org/packages/Microsoft.Web.WebView2>，将 `.nupkg` 改名为 `.zip` 解压，取
`build\native\include\WebView2.h` 与 `build\native\x64\` 下的库文件放入 `sdk\windows\`。

`sdk\windows\` 已被 `.gitignore` 忽略。

## 构建

请先确认 [TypePHP 线程运行条件](THREADS.md)。应用使用 ZTS 版 PHP 与 PHPX，部署的 Embed 运行时也必须启用线程后端。

需要 VS 2022 Build Tools（MSVC x64）、CMake 版本的 PHP 8.4 SDK（含 `php8ts.lib` 与
`php8embed.lib`）、以及本地新版 `phpx`（`phpx.lib` 与 `phpx.dll` 需匹配）。

```bat
call "C:\Program Files (x86)\Microsoft Visual Studio\2022\BuildTools\VC\Auxiliary\Build\vcvars64.bat"
cd /d <项目目录>
set "TPC=C:\path\to\typephp-compiler\bin\tpc.php"
python -B desktop.py build --php-version 8.4
```

`project.windows.yml` 已设置 `no-console: true`（Windows GUI 子系统，双击运行不弹终端），
等价于命令行追加 `--no-console`。

构建命令生成 `.build\desktop\typephp-box\app\typephp-box.exe` 并运行程序导出类型声明。请提前把以下 DLL 放到输出目录。

- `WebView2Loader.dll`（来自 `sdk\windows\`）
- `phpx.dll`（与链接所用 `phpx.lib` 同一次构建）
- `libmpdec++-4.0.1.dll`
- `php8ts.dll`（与 `--php-version` 匹配）

Windows 按「exe 目录 → PATH」顺序加载 DLL。若 PATH 中存在旧版 `phpx.dll`，启动会立即报
`0xC0000139 STATUS_ENTRYPOINT_NOT_FOUND` 并闪退，因此必须把匹配版本放在 exe 同目录。

若改用静态加载器：将 `project.windows.yml` 的 `ld-flags` 指向
`sdk/windows/WebView2LoaderStatic.lib`，则无需部署 `WebView2Loader.dll`。

## 便携包

使用 [第四期统一打包工具](RELEASE.md) 收集 DLL，核对二进制内嵌的版本并运行无头自检。可选择使用 SignTool 进行代码签名。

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
    if ($proc.ExitCode -ne 0 -or !(Select-String -Quiet -Path .\selftest.out -Pattern 'IPC_SELFTEST=ok=54 failed=0 asset=ok') -or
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
