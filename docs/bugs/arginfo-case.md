# TypePHP 缺陷报告 · 大小写不敏感文件系统的 arginfo 文件冲突

**[上游已修复](https://github.com/swoole/typephp/commit/025f17cd)。** TypePHP v0.12.0 依据源文件路径区分 arginfo 和辅助符号。Box 已移除插件重命名步骤，三平台直接使用 Composer 安装的原始文件。以下是修复前的复现和处理记录。

2026-12-30，TypePHP 264a4bc1、PHPX fc40463、GUI 2cfdde9，macOS 15 arm64。已在 [Box 8a71be5 的构建任务](https://github.com/swoole/typephp-box/actions/runs/52695347571/job/163081693075) 复现。Linux x64 的大小写敏感文件系统编译正常。Windows 使用相似文件名规则，尚未原生复测。

## 复现

在大小写不敏感的卷上检出上述 Box 提交。按该提交的 Unix 工作流调用 desktop.py build。工程同时编译 framework/plugins/clipboard 下的 Clipboard.php、clipboard.stub.php 与 clipboard.cc。两个 PHP 文件分别定义 desktop_clipboard_plugin 等业务函数和 webview_clipboard_read 等原生函数声明。dialog、interaction 和 notification 同样采用此布局。

## 现象

TypePHP 为前两份输入生成的头文件分别以 clipboard_Clipboard_arginfo.h 和 clipboard_clipboard_arginfo.h 结尾，生成的 extension-typephp_box.cc 第 55 和 56 行分别包含它们。Clang 报告 non-portable path、redefinition of arginfo_desktop_clipboard_plugin 和缺失 arginfo_webview_clipboard_read，编译失败。两个源文件名去除 .stub 后只剩大小写差异，写入时指向同一个文件。

## 预期与建议

不同编译单元应生成不同的 arginfo 文件名并正确引用。建议像声明头文件一样，加入保留源路径与后缀差异的稳定摘要。回归测试应包括同目录普通 PHP、同名小写 stub 和 C++ 绑定，在大小写敏感和不敏感文件系统分别生成和编译。

Box 在 macOS 与 Windows 构建时暂存四个插件的源码，普通入口改用 ClipboardPlugin.php 等名称。原始 vendor 与内嵌内容保持不变。上游修复后可恢复直接从 vendor 编译。
