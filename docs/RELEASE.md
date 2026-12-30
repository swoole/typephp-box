# TypePHP Box 离线发布和恢复

## 范围

[应用清单](../ui/release.json) 定义显示名称、版本、稳定的应用 ID 和可执行文件名。应用读取构建时内嵌的副本，打包工具核对二进制、源码清单和三个 TypePHP Box 工程配置。双窗口示例单独管理版本。安装器固定识别 com.typephp.box 和 typephp-box，改标识需要单独设计迁移。

打包时需保留构建所用的 GUI 源码，以便收录 Box、GUI 与 jQuery 的许可证。产物写入 dist，命名包含版本、平台和 CPU 架构。ZIP 可直接解压或交给[离线安装器](../scripts/install.py)。Linux 还可生成 DEB，macOS 可导出 .app，Windows 使用便携 ZIP。安装器不下载更新，不调用系统服务，不修改用户的项目、数据库或 ~/.typephp。系统安装的 DEB 由包管理器管理，独立于 ZIP 安装器。

## 准备与构建

在 typephp-box 根目录操作。需要 Python 3.10 或以上版本和[匹配的 ZTS 工具链](THREADS.md)。修改 ui/release.json 中的三段数字版本后，先同步，再按各平台现有流程构建。同步只影响三个 TypePHP Box 工程的名称和版本。自检只运行本次可信源码构建的产物。

~~~sh
python3 -B scripts/package.py --sync
python3 -B scripts/package.py --check
~~~

[Linux x64 和 macOS arm64 工作流](../.github/workflows/unix.yml) 在独立分支产生待验收附件，只有构建、安装和自检全部成功后才上传。工作流没有发布权限。验收通过后从该提交创建正式标签并发布同一组文件。首版范围详见[验收单](PRODUCT_PLAN.md)。

Linux 和 macOS 均使用 php-builder。先按 [README](../README.md) 安装锁定的 GUI，设置 PHPX_HOME 指向 PHPX 源码。BOX_PHP_SOURCE 指向构建时含 ext/swoole 的 php-src 源码树，用于收录 PHP、Swoole 和 PHPX 的许可证。使用 CI 的源码准备步骤时，该目录为 $HOME/.typephp/src/php-8.5.14。UI、vendor 和 composer.lock 由 embedded-files 收录。自检应在不含源码的目录执行，检查 EMBEDDED_SELFTEST 和 THREAD_SELFTEST。

用户机器上的编译、链接遵守工作区的锁和资源限制。以下 Linux 命令展示受限环境内的命令参数。TPC 指向 bin/tpc.php 文件。运行时采用系统提供的 GTK3、WebKitGTK 4.1 和其他系统库。打包工具需要 binutils、patchelf，创建 DEB 还需要 dpkg-dev。可通过 DEB_MAINTAINER 提供正式维护者姓名与邮箱。

~~~sh
build_home="$PWD/.build/box-builder"
export BOX_PHP_SOURCE="$build_home/.typephp/src/php-8.5.14"
HOME="$build_home" bash scripts/prepare-php.sh /path/to/swoole-src
HOME="$build_home" python3 -B desktop.py build
python3 -B scripts/package.py --binary .build/desktop/typephp-box/app/typephp-box --deb --php-source "$BOX_PHP_SOURCE" --phpx-source "$PHPX_HOME"
~~~

Linux 用 readelf 检查 NEEDED，拒绝动态 PHP、PHPX 和 Swoole，移除构建机的库搜索路径，使用 ldd -r 核对间接依赖与符号解析。DEB 用 dpkg-shlibdeps 计算系统依赖，安装到 /usr/lib/typephp-box，提供 /usr/bin/typephp-box、桌面入口和图标。正式发布前需复核第三方库声明。

macOS 在准备好相同私有源码后运行 `HOME="$build_home" bash scripts/package-macos.sh`，可传入一个尚不存在的 .app 输出路径。脚本在独立构建目录编译，递归复制非系统 dylib、改写加载路径，按可执行文件和随附库共同要求确定最低 macOS 版本，再从内向外签名。默认临时签名用于本地验证。设置 CODESIGN_IDENTITY 启用指定身份签名。仅在已获准向 Apple 提交时设置 NOTARY_PROFILE，脚本会提交签名后的应用并等待公证、装订和验证。运行脚本前应清除不打算使用的上述环境变量。专用 macOS CI 设置 TYPEPHP_DEDICATED_CI=1 使用该 runner 的逻辑 CPU 数。

Windows 按 [Windows 构建说明](WINDOWS_BUILD.md) 直接复用一份解压后的 Compiler x64 ZTS SDK。脚本自动调用打包工具，以下命令用于单独重新打包。可指定 --certificate 和签名证书指纹调用 SignTool。

~~~powershell
python -B scripts/package.py --binary .build\desktop\typephp-box\app\typephp-box.exe --runtime-dir C:\sdk\typephp
~~~

## 离线更新

打包时显式传入 --sign-key 和受控的 PEM 私钥路径，可用 OpenSSL 为每个包生成同名 .sig。不要把私钥加入仓库或交给用户。使用方另行获得可信的公钥，安装器对临时副本验签后才解包。平台代码签名、包签名和 SHA-256 摘要分别处理。未签名本地构建可改用 --sha256 和独立确认过的预期值。与包放在同一位置的摘要文件只能用于检查传输完整性。

~~~sh
root="$HOME/.local/share/com.typephp.box"
python3 -B scripts/install.py --root "$root" install "$archive" --public-key "$public_key"
python3 -B scripts/install.py --root "$root" check
python3 -B scripts/install.py --root "$root" run
python3 -B scripts/install.py --root "$root" rollback
python3 -B scripts/install.py --root "$root" uninstall
~~~

首次安装和升级使用相同命令。安装器检查应用、平台、架构和递增版本，在独立目录验证二进制元数据与 IPC、导航、容器、线程自检，再原子替换 installed.json。失败时旧版本保持激活。rollback 重新检查上一版本的文件和自检，成功后才切换。升级时保留旧文件，卸载前核对清单并仅删除记录内的文件。请先退出应用再升级或卸载。异常中断留下 .install-lock 时，确认没有本应用的安装或运行进程后再清理该目录。回滚仅切换程序版本，不恢复应用数据。

## 验证

~~~sh
python3 -B tests/phase4.py
python3 -B tests/phase4-linux.py --gui
~~~

第一项在临时目录验证版本同步、签名、损坏包、平台不符、升级失败、回滚和卸载。使用模拟的应用文件和自检回调，签名用例需要 OpenSSL。第二项需要本次产出的 ZIP 和 DEB、fakeroot、dpkg，以及带图形会话的 Linux。它读取本机依赖包的安装记录，在临时根目录用独立 dpkg 数据库安装和卸载，比较两个包的程序和许可证，拒绝松散的运行库与资源，验证图形自检。省略 --gui 可只运行无头检查。该流程复用本机系统库，正式发布前仍需在干净系统验证桌面启动、升级及卸载。

本阶段未接入在线更新服务，未发布到外部渠道。Windows 和 macOS 的原生签名、图形启动、公证及升级流程需要在相应系统实测。

## 2026-12-30 拆分前本机验收

在 Ubuntu 22.04 x86-64 上使用匹配的 ZTS PHP 8.5.14 和 PHPX 构建 0.1.0。dist 中的 ZIP 与 DEB 均为本地未签名测试产物。摘要核对通过，二者的程序、libphp.so 和 libphpx.so 内容一致。使用临时用户目录、独立 dpkg 数据库和本机系统库验证安装、导航、54 项 IPC、容器、线程、WebView 及卸载。将 ZIP 清单版本改高并保留原始二进制，安装器拒绝升级，原版本仍能通过自检。

七项发布工具测试包含临时密钥签名验证、模拟的成功升级和回滚、故障注入及 macOS 和 Windows 依赖收集模拟。没有用两个不同的正式版本做升级测试。dpkg-shlibdeps 对两个私有库的无版本 SONAME 发出提示。ldd -r 验证全部符号可解析，程序从包内加载这两个库。原生编译仍有 FlyEnv 的类型转换和 GTK3 托盘弃用告警。
