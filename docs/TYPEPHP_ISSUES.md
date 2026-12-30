# TypePHP 编译器问题与缺口记录

记录在开发 `typephp-flyenv` 样板项目过程中发现并复现的 TypePHP 编译器问题、缺口与诊断可改进点。历史条目保留首次复现的环境和输出。2026-12-30 的两项生成代码告警和复测结果见[独立报告](bugs/2026-12-30-typephp-codegen.md)。

- 记录日期：2026-12-24
- 环境：TypePHP `0.12.0`（`src/Translator.php`），PHP 8.5.1 NTS，Linux x86-64，GCC 11
- 编译命令：`php bin/tpc.php project.yml -O2 -j1 --no-progress -o ...`

## Box 工具链问题与修复

- 待上游修复，TypePHP v0.12.0 的 [Windows SDK 遗漏 PHPX 解码器源码](bugs/windows-sdk-opcache.md)。Box 构建时从配套 PHPX 补齐。

- TypePHP v0.12.0 已修复 [php-builder 线程选项缺失](bugs/php-builder-threads.md)
- Swoole master 的 9aea0becd 已修复 [私有 PHP 启动崩溃](bugs/private-php-startup.md)
- TypePHP v0.12.0 已修复 [大小写不敏感文件系统的 arginfo 文件冲突](bugs/arginfo-case.md)

## 汇总

| 编号 | 类型 | 严重度 | 标题 | 状态 |
|---|---|---|---|---|
| TP-001 | 编译器缺陷 | 中 | `std::vector<#[Native] Class>` 元素无法调用实例方法 | 已修复（编译器 `src/Parser/MethodCallTrait.php`） |
| TP-002 | 编译器缺陷 | 中 | 原生容器作为跨函数参数时类型匹配失败（取决于函数签名） | 已修复（编译器 `src/Parser/StdContainerTrait.php`） |
| TP-003 | 诊断可改进 | 低 | `null` 初始化的局部变量无法承接 Native Class 实例 | 已改进诊断（编译器 `src/Parser/AssignOpTrait.php`） |
| TP-004 | 文档缺口 | 低 | `embedded-files` 与 `__DIR__` 组合时的路径基准说明不清 | 已补充官方文档强调说明 |
| TP-005 | 设计约束 | 信息 | 含 Native 对象的容器返回值 | 已解除，支持在分支和循环中接收、重新绑定和解除绑定 |
| TP-006 | 编译器缺陷 | 中 | `std::vector<#[Native] Class>` 下标元素不能直接传给接收该 Native Class 的函数 | 已修复（编译器 `src/TypeSystem/NativeTypeCompatibilityTrait.php`） |

---

## TP-001：`std::vector<#[Native] Class>` 元素无法调用实例方法

**现象**：遍历 `std::vector<PhpInstallation>` 时，元素变量访问属性正常，但调用该 Native Class 的实例方法报编译错误：

```
Fatal error: Cannot call method `toPayload()` on variable of type php_phpinstallation * in .../src/Commands.php:35
```

**最小复现**：

```php
#[Native]
final class Item {
    public int $value = 1;
    public function doubled(): int { return $this->value * 2; }
}

function sum(std::vector<Item> $items): int {
    $total = 0;
    foreach ($items as $item) {
        $total += $item->value;      // OK
        $total += $item->doubled();  // Fatal error: php_app__item *
    }
    return $total;
}
```

**预期**：原生容器元素按值遍历应能调用其 Native Class 实例方法（与属性访问一致，文档 `NATIVE_CLASS_OBJECT.md` 第 9 节允许下标操作、按值 `foreach` 与 Native Class 元素）。

**实际**：编译器把元素推断为裸指针 `php_<class> *`，方法解析未对指针做隐式解引用。

**修复（2026-12-24）**：编译器 `src/Parser/MethodCallTrait.php` 在 `parseMethodCall()` 的 VarExpr 分支中优先检查 `$this->isNativeObjectVar($object)`，并通过 `getNativeObjectVarClass()` 设置 `$class`，使原生方法解析分支能够识别 `std::vector<NativeClass>` / `std::array<NativeClass>` / `std::map<K, NativeClass>` 遍历元素（包括 `std::vector` 直接下标元素）。

**回归测试**：
- PHPUnit：`phpunit/code/native-container-foreach-method-call.php` 与 `phpunit/src/NativeClass/NativeContainerForeachMethodCallTest.php`（断言生成 `php::nativeRequireObject(...)->doubled()`）
- PHPT：`tests/compiler/native-class/std-container-foreach-method-call.phpt`，覆盖 `std::vector`、`std::map`、`std::orderedMap`、`std::array` 四种容器的 `foreach` 元素调用实例方法（含带参方法与属性修改）；已验证修复前报 `Cannot call method 'scaled()' on variable of type php_stdforeachmethodentry *`，修复后通过
- 最小复现输出 `9`（3 + 6）；样板项目已恢复使用 `$install->toPayload()`、`$ext->toPayload()` 原生实例方法。

---

## TP-002：原生容器作为跨函数参数时类型匹配失败（取决于函数签名）

**现象**：两个函数都显式声明 `std::vector<PhpInstallation>`，调用点也用 `std::vector<PhpInstallation>()` 创建，但部分被调函数报参数类型不匹配：

```
Fatal error: Expected a matching Native std container for parameter $installs (php::StdVector<php_phpinstallation *>) in .../src/Commands.php:48
```

**最小复现**：

```php
#[Native]
final class Item { public int $value = 1; }

function fill(std::vector<Item> $items): void { /* 追加元素 */ }

function pick(std::vector<Item> $items, array $payload): ?Item {
    return count($items) > 0 ? $items[0] : null;
}

function main(): void {
    $items = std::vector<Item>();
    fill($items);          // 成功
    $x = pick($items, []); // Fatal error: Expected a matching Native std container
}
```

**观察**：
- `fill($items)`（返回 `void`、仅一个原生容器参数）成功；
- `pick($items, $payload)`（带额外 `array` 参数并返回 `?NativeClass`）失败；
- 将 `pick` 定义移到调用者所在文件、或移到最早编译的文件均未消除错误，说明不是简单的文件顺序问题，而是被调函数签名/返回类型影响了原生容器参数的类型记录。

**实际根因（2026-12-24 定位）**：与额外 `array` 参数或 `?NativeClass` 返回类型无关，而是**函数签名所在文件先于 Native 类定义文件预处理**。预处理函数参数时 `parseStdClassValueType()` 通过 `getClassDef()` 取规范类名；此时 `ClassDef` 尚未加载，遂回退 `strtolower($class)`（如 `item`），同时 `getStdContainerElementType()` 因 `isNativeObjectClass()` 仍可借助预扫描的 `nativeClassDeclarations` 判定原生类，但在纯诊断场景（未预扫描）会退化成 `php::Object`。调用点所在文件已加载 `ClassDef`，元素的 `class` 为原始大小写（如 `Item`）、`decl` 为 `std::vector<php_item *>`，于是 `getStdTypeKey()` 逐字比对失败。

**历史规避方案**（样板项目中已清除）：在调用点内联完成选择逻辑，避免把 `std::vector<NativeClass>` 传给这类辅助函数；或让辅助函数不返回 `?NativeClass`。

**修复（2026-12-24）**：编译器 `src/Parser/StdContainerTrait.php`：
- `parseStdClassValueType()` 在 `getClassDef()` 为 null 时回退到预扫描目录 `$this->nativeClassDeclarations[strtolower(ltrim($class, '\\'))]`，与 `ClassDef::getNamespacedName(false)` 产出一致的规范类名；
- `getStdTypeKey()` 对 `class` 做 `strtolower(ltrim(..., '\\'))` 归一化，避免大小写/前导反斜杠差异影响 `isSameStdContainerInfo()` 与 `typeId` 注册。

**回归测试**：
- PHPUnit：`phpunit/code/native-container-cross-file-params/`（三文件，函数签名文件排在 Native 类文件之前；覆盖 `std::vector`/`std::map`/`std::array` 参数）+ `phpunit/src/NativeClass/NativeContainerCrossFileParamsTest.php`；修复前复现 `Expected a matching Native std container for parameter $items (php::StdVector<php_crossfilecontaineritem *>)`，修复后通过
- PHPT：`tests/compiler/native-class/std-container-multi-param-return.phpt`，覆盖四种容器的「原生容器 + 额外参数 + 可空 Native 返回」调用链
- 原生类 PHPT 全套 90 项、原生类与泛型 PHPUnit 445 项全部通过

---

## TP-003：`null` 初始化的局部变量无法承接 Native Class 实例

**现象**：

```
Fatal error: Native objects cannot be stored in PHP arrays, PHP object properties, static properties, or mixed variables in .../src/Actions.php:19
```

**复现**：

```php
$install = null;
foreach ($installs as $candidate) {
    if ($candidate->path === $path) { $install = $candidate; break; }
}
```

**说明**：`NATIVE_CLASS_OBJECT.md` 要求 Native Object 始终保持 typed object，不能擦除为 `mixed`；因此 `$install = null` 让编译器把它推断成动态变量是合理的。但错误信息把这一场景归为「存入 PHP 数组/属性/mixed」，未指出「局部变量由 `null` 初始化导致类型推断为动态」。

**规避方案**：用 `$installs[0]` 作为有类型的初值（先判空），或让函数返回 `?NativeClass` 并在函数内直接 `return $candidate;` / `return null;`（foreach 元素 `$candidate` 被推断为 `php_<class> *` 原生指针，可直接返回）。

**诊断改进（2026-12-24）**：编译器 `src/Parser/AssignOpTrait.php` 在 `isNativeObjectClass($rightClass)` 且左侧为已登记 `Type::VAR` 的局部变量时，不再落入「存入 PHP 数组/属性/mixed」的通用错误，而是给出专门诊断：

```
Cannot assign Native object `NullInitAssignItem` to local variable `$found` initialized as a dynamic/mixed value (for example with `null`); Native objects must keep a typed variable. Initialize `$found` from a typed Native value, or return `?NullInitAssignItem` from the selection helper and return the matching element directly
```

保持「Native Object 不可擦除为 `mixed`」的语言约束不变（方案甲），仅提升诊断准确度；显式写入数组/属性/动态 global 仍沿用原诊断。

**回归测试**：
- PHPUnit：`phpunit/code/native-class-null-init-assign.php` + `phpunit/src/NativeClass/NativeClassNullInitAssignmentTest.php`（断言新诊断包含原因与 `?NativeClass` 修复建议，且不含旧通用文案）
- PHPT：`tests/compiler/native-class/nullable-native-return-selection.phpt`（覆盖推荐写法：`?NativeClass` 选择函数内直接 `return $candidate;` / `return null;`）
- 原生类与泛型 PHPUnit 446 项全部通过；样板项目重建通过

---

## TP-004：`embedded-files` 与 `__DIR__` 组合时的路径基准说明不清

**现象**：`project.yml` 中 `embedded-files: [ui]`，在 `src/main.php` 中按直觉读取 `__DIR__ . '/ui/index.html'` 时运行报：

```
Warning: file_get_contents(/.../typephp-flyenv/src/ui/index.html): Failed to open stream: operation failed
```

**原因（关键要点）**：`embedded-files` 的相对路径以**最外层项目 YAML 所在目录（项目根）**为基准登记内嵌文件，键为 `/.../typephp-flyenv/ui/index.html`；而 `__DIR__` 是**当前 PHP 源文件原本所在的目录**，AOT 编译后仍指向 `/.../typephp-flyenv/src`。两者基准不同，因此 `src/main.php` 读取项目根下的 `ui/` 资源时**必须**用 `__DIR__ . '/../ui/index.html'` 向上回退一级，绝不能写成 `__DIR__ . '/ui/index.html'`。

**正确写法**：在子目录源文件中使用 `__DIR__ . '/../ui/...'` 对齐项目根路径；只有项目根目录的入口脚本才能直接写 `__DIR__ . '/ui/...'`。

**文档改进（2026-12-24）**：已在 `docs/zh-cn/EMBEDDED_FILES.md` 与 `docs/en/EMBEDDED_FILES.md` 的「读取内嵌文件」处加粗强调「`__DIR__` 是源文件所在目录、不是项目根」，并给出根目录 `app.php` 与子目录 `src/main.php` 的正确/错误对照示例。

---

## TP-005　含 Native 对象的容器返回与局部变量作用域（已解除）

旧版编译器曾给出以下错误。

```
Fatal error: Containers holding Native objects cannot escape their GC root through a return in .../src/PhpInstall.php:148
```

**复现**：`function scan(): std::vector<PhpInstallation>` 在返回容器时触发。

**2026-12-30 更新**　TypePHP 已支持由具名 Native 函数返回保存原生对象的容器。原有调用方预建容器再传入的写法仍可用于向同一个容器追加数据。

普通 Box 容器自 `887a9202` 起可以在分支和循环内接收函数返回值，也可重新绑定到类型相同的容器。旧版 TypePHP 对原生对象容器还要求在函数顶层以新局部变量接收返回值。TypePHP `264a4bc1` 与 PHPX `fc40463` 通过 `NativeContainerSlot` 为这种容器管理存储与 GC 根，允许在分支和循环内接收、同类型重新绑定和 `unset()`。详见 [FlyEnv 概览页](../src/Commands.php) 和[容器自检](../src/Selftest.php)。

FlyEnv 的 `typephp_selftest_containers()` 会交替读取两类配置文件，验证同一 `std::vector<string>` 变量可重新绑定。测试还会多次接收 `std::vector<LogSource>`，检查重新绑定后的内容及 `unset()` 之后的变量状态。

---

## TP-006：`std::vector<#[Native] Class>` 下标元素不能直接传给接收该 Native Class 的函数

**现象**（2026-12-24 实现 php.ini 功能时发现）：

```text
/home/.../main.cc:68:54: error: cannot convert 'php::Object' to 'php_item*'
Fatal error: compile failed
```

**最小复现**：

```php
#[Native]
final class Item { public int $value = 7; }

function consume(Item $item): int { return $item->value; }

function main(): void {
    $items = std::vector<Item>();
    $a = new Item();
    $items[] = $a;
    echo consume($items[0]), "\n";
}
```

**对比**：
- `$items[0]->value`（下标元素直接访问属性）可正常编译运行（见 `tests/compiler/native-class/std-containers.phpt`）；
- `foreach ($items as $item) { consume($item); }` 可正常编译——`foreach` 绑定通过 `addNativeObject()` 登记变量为原生指针（TP-001 修复后实例方法也正常）；
- 唯独把下标表达式本身作为 Native Class 函数实参时，参数生成路径得到 `php::Object` 而非 `php_item *`。

**规避方案**（已清理）：用 `foreach` 把元素绑定到局部变量后再传参，或把容器按引用传给被调函数由其在自身作用域内下标访问。

**修复（2026-12-24）**：编译器 `src/TypeSystem/NativeTypeCompatibilityTrait.php` 的 `getTypeConvertedArg()` 中，原本仅对 `#[Native] enum` 参数绕开 `parseOrderedArg()`，Native Object 参数却经 `parseArg() → convertExprFromType(Type::OBJECT, ...)` 生成 `php::toObject(...)`。现将条件扩展为「Native Enum，或实参为 std 容器下标且元素为 Native Object」，统一走 `parseOrderedOperand($arg->value, false)`：元素求值为 `php_item *`，并通过 `addObjectTmpVar()` / `_native_root_frame` 保留临时原生指针的 GC 根。

**回归测试**：
- PHPUnit：`phpunit/code/native-container-subscript-native-arg.php` + `phpunit/src/NativeClass/NativeContainerSubscriptArgTest.php`（断言生成 `php_nativesubscriptargitem *item`、`offsetGet(` 且不含 `php::toObject(`；修复前失败）
- PHPT：`tests/compiler/native-class/std-container-subscript-native-arg.phpt`，覆盖 `std::vector`、`std::map`、`std::orderedMap`、`std::array` 下标传参与 50000 次分配的 GC 压力
- 原生类与泛型 PHPUnit 447 项、原生类 PHPT 92 项全部通过；样板项目 `typephp_selftest()` 已恢复直接写 `typephp_scan_php_ini($versions[0], ...)` 并重建通过

---

## 复现代码位置

本项目中对应的真实调用点与规避实现：
- `src/Model.php`：`#[Native] enum ModuleId`、`#[Native] final class Navigation`（`std::array<ModuleId, 12>` + `std::vector<string>`）
- `src/PhpInstall.php`：`#[Native] final class PhpInstallation` 与 `toPayload()`（TP-001 修复后可直接调用）、`typephp_scan_php_installs(): std::vector<PhpInstallation>`（TP-005）。`src/Extensions.php` 与 `src/Logs.php` 也直接返回原生对象向量。
- `src/00_support.php`、`src/Commands.php`、`src/Actions.php`：TP-002 规避已清理，统一调用 `typephp_cmd_install_target()` 返回 `?PhpInstallation`（同时消除了原先的 `$installs[0]` 有类型初值写法；TP-003 的 `$install = null; foreach ...` 模式已不再出现在项目中）
- `src/main.php`：`__DIR__ . '/../ui/...'`（遵循 TP-004 强调的 `__DIR__` 基准规则，从 `src/` 回退到项目根）
- `src/PhpIni.php` 中的 `IniDirective` 与 `typephp_config_items()` 供 php.ini 和 FPM 配置解析共用。
