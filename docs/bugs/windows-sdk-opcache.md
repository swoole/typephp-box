# 缺陷报告 · TypePHP v0.12.0 Windows SDK 缺少 PHPX 的 opcode 解码源码

2026-12-30，状态为上游待修复。此问题阻断使用官方 ZIP 构建 Box 的 Windows x64 版本。已验证 PHP 8.5.14 ZTS，尚未验证 PHP 8.4。Linux 与 macOS 从源码构建，未经过该打包流程。

## 环境和证据

- Windows Server 2022、VS 2022 x64、TypePHP v0.12.0、PHPX v2.11.0。
- [官方发布包](https://github.com/swoole/typephp/releases/tag/v0.12.0) `tpc_v0.12.0_windows_x64_php8.5.14-zts.zip` 的 SHA-256 为 `830d7689aa75428259652611dbf570dfcfc9ae3cd35a794637126f6d93269c8b`。已对照官方 SHA256SUMS 核实。
- [Box ca4a0ea 构建日志](https://github.com/swoole/typephp-box/actions/runs/52728643846/job/163192250409)。SDK 摘要验证通过。MSVC 编译第三方解码器和 PHPX 运行时适配文件失败。

## 复现与预期

在 x64 开发终端解压以上 ZIP。进入含 tpc.exe 的目录，仅检查文件即可复现打包遗漏。

~~~powershell
Select-String -Path phpx/src/misc/typephp_opcode_table.cc -Pattern opcode_unserialize
Test-Path phpx/thirdparty/opcache/opcode_unserialize.h
Test-Path phpx/thirdparty/opcache/opcode_unserialize_85.c
~~~

预期两项均为 True。实际均为 False。按 [Box 工作流](https://github.com/swoole/typephp-box/blob/ca4a0ea/.github/workflows/windows-x64.yml) 准备 Composer 依赖和 WebView2 SDK，执行 scripts/build-windows.py，编译器报告以下错误。

~~~text
typephp_opcode_table.cc(3): fatal error C1083: Cannot open include file: '../../thirdparty/opcache/opcode_unserialize.h': No such file or directory
Compilation failed for: .../phpx/thirdparty/opcache/opcode_unserialize_85.c, .../phpx/src/misc/typephp_opcode_table.cc
~~~

## 原因、修复和回归建议

[Translator.php](https://github.com/swoole/typephp/blob/v0.12.0/src/Translator.php#L3105-L3133) 会选择匹配目标 PHP 小版本的解码器，即使项目没有嵌入 opcode 也需要链接。SDK 中的 typephp_opcode_table.cc 第 3 行直接包含该头文件。[package.php](https://github.com/swoole/typephp/blob/v0.12.0/package.php#L341-L371) 复制了 PHPX 的 include、lib、src/misc 与 DLL，遗漏了 [thirdparty/opcache](https://github.com/swoole/phpx/tree/v2.11.0/thirdparty/opcache)。

建议上游将头文件、匹配小版本的 C 文件和对应许可证加入 ZIP 及打包检查。CI 需要在解压后的干净目录单独设置 PHP_HOME、PHPX_HOME 和 PATH，用包内 tpc.exe 编译并启动一个最小 Embed 应用。分别覆盖 PHP 8.4 和 8.5，防止验证时从工作区补齐文件。

Box 暂时只在 v0.12.0 的临时 SDK 中从配套 PHPX 提交 9aca95b 补充以上文件。所有 DLL、导入库与编译器保持原样。新版本通过完整构建验证后即可移除补充步骤。
