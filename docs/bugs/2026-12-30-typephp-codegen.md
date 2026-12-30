# TypePHP 编译器缺陷报告：原生枚举和容器生成代码告警

| 项目 | 记录 |
| --- | --- |
| 发现日期 | 2026-12-30 |
| 来源 | TypePHP FlyEnv 引入后台线程后的 Linux 构建 |
| 状态 | 两项均已修复，独立复现程序已通过回归验证 |
| 严重程度 | 低。现有参数下编译、链接和程序执行均成功。将相应告警视为错误的构建会受影响 |
| 影响范围 | TypePHP 生成的 C++。独立用例没有启动线程，无证据表明与线程后端有关 |
| 运行环境 | Ubuntu 22.04.5 x86-64，G++ 11.4.0，C++17，`-Wall -O0`，PHP 8.5.14 ZTS，Swoole 6.3.2 |
| 源码基线 | TPC `e3e472ada60bf37e77c218044106fc4bc1564d21`，PHPX `b6945522dc0014764815050c934e45bcc17e621c`。TPC 工作区包含未提交的改动，不能据此认定干净提交或发布版也有相同问题 |

## 修复验证

2026-12-30 用包含修复的 TypePHP 工作区及 PHPX `cd5b1672` 重新编译原复现文件，使用新的构建目录和相同的 `-O0 -Wall` 参数。生成文件的 `switch` 已包含 `default`，临时容器引用带有 `[[maybe_unused]]`。原来的 1 条 `-Wswitch` 和 2 条 `-Wunused-variable` 均消失。程序输出 `DFS` 和 `42`，退出码为 0。复验的三个生成器文件与 TypePHP 修复提交 `3b529ac4` 一致。

随后以 TypePHP `264a4bc1`、PHPX `fc40463` 和更新后的 FlyEnv 源码执行 Linux 全量构建，编译及链接成功。完整日志中 `-Wswitch` 从 30 条降至 0 条，`-Wunused-variable` 从 5 条降至 0 条。应用的 54 项 IPC、容器、线程及 WebView 自检均通过。

以下保留修复前的复现记录和诊断，供后续回归使用。

## 复现方法

在 FlyEnv 根目录使用[独立复现文件](typephp-codegen-warnings.php)。让 `PHP_HOME`、`PHPX_HOME` 分别指向匹配的 ZTS SDK 和 PHPX。遵守本机构建锁和资源限制，在受限构建环境中执行以下命令。使用新目录避免命中旧目标文件。

```sh
out=$(mktemp -d)
"$PHP_HOME/bin/php" -n ../compiler/bin/tpc.php docs/bugs/typephp-codegen-warnings.php \
  --job 1 --build-dir "$out/build" -O0 --no-color --no-progress -o "$out/repro"
"$out/repro"
```

预期编译器生成的代码在默认告警配置下没有以下诊断。程序应输出两行 `DFS`、`42` 并以 0 退出。本次输出与退出码符合预期，编译阶段出现三条告警。以下省略生成目录前缀。

```text
typephp-codegen-warnings.cc:23:16: warning: enumeration value ‘k4e6f726d616c’ not handled in switch [-Wswitch]
typephp-codegen-warnings.cc:77:7: warning: unused variable ‘values_ref’ [-Wunused-variable]
typephp-codegen-warnings.cc:93:11: warning: unused variable ‘values_ref’ [-Wunused-variable]
```

## TP-CG-01　原生枚举 match 的默认分支被放到 switch 外

**触发条件**　`Mode::label()` 显式处理 Fast 和 Slow，Normal 由 `default` 处理。生成的 `switch (this_)` 只有前两项，闭合大括号之后才单独返回默认值。G++ 将 Normal 视为未覆盖。FlyEnv 的 [ModuleId](../../src/Model.php) 有三处同类表达式，完整构建共得到 30 条 `-Wswitch`。

**建议修复**　检查 `src/Parser/SelectionExpressionTrait.php` 的 `formatNativeMatchArms()` 及调用方。在原表达式包含默认分支时，将其生成在 switch 内的 `default:` 下。保留原表达式未提供默认分支时的未匹配异常行为。

**验收**　覆盖显式分支、默认分支、默认分支抛异常和没有默认分支的情况。检查结果及异常类型，同时要求复现程序不再触发 `-Wswitch`。

## TP-CG-02　仅转交 std::map 时生成未使用的局部引用

**触发条件**　`forwardValues()` 只把参数传给另一个函数，`main()` 创建容器后只传递容器。两处生成了 `auto &values_ref = ...`，实际调用使用 `values`。FlyEnv 完整构建中 [Logs.php](../../src/Logs.php) 和 [Commands.php](../../src/Commands.php) 对应的生成文件合计出现 5 条同类告警。

**建议修复**　检查 `src/Parser/StdContainerTrait.php` 的 `initializeStdContainerParameters()` 和 `src/Parser/GenericTrait.php` 的 `genStdBoxLocal()`。可按需生成引用，或对可能仅用于校验的绑定使用 `[[maybe_unused]]`。保留容器类型校验、共享写入和生命周期管理。

**验收**　仅转交参数和局部容器均不再触发 `-Wunused-variable`。实际读写仍使用正确的容器，例中 `readValue()` 必须得到 42。

## 复现时的编译器文件指纹

以下为独立用例构建时工作区相关文件的 SHA-256，可用于区分本地修改。

```text
2da7ea9056c9aad13fc00a2624062c19922e81044bba8be2c14bb2d86beba1cb  src/Parser/SelectionExpressionTrait.php
2acf90657acc730f661ba68ae4d240ba223fb259f3966d07caa0c1641ae3137c  src/Parser/StdContainerTrait.php
ad742f8dff9133e7ebfc6d362f7c149e550d110de8710bf804da0c0ab72c308f  src/Parser/GenericTrait.php
```
