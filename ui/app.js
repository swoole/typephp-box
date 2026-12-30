(function () {
  // [zh-CN, English] pairs; applyLang() updates both static DOM nodes and views.
  var I18N = {
    'config.readonly': ['只读', 'Read-only'],
    'config.system': ['系统包由操作系统管理。CLI 与 FPM 配置分开显示，仅供查看。', 'System package. CLI and FPM settings are separate and read-only.'],
    'config.changed': ['文件或 PHP 安装已变化，请刷新后重试。', 'The file or PHP installation changed. Refresh and try again.'],
    'config.write_failed': ['写入失败，原文件已保留。请检查目录权限和可用空间。', 'Write failed. Original kept. Check permissions and disk space.'],
    'config.backup_failed': ['无法创建或读取备份，已取消修改。', 'Cannot create or read backup. Change canceled.'],
    'config.invalid': ['配置项或值无效。请检查输入。', 'Invalid directive or value. Check your input.'],
    'config.duplicate': ['多处启用，请先检查配置', 'Multiple active declarations'],
    'config.confirm': ['确认修改配置', 'Confirm configuration change'],
    'config.undo': ['撤销上次修改', 'Undo last change'],
    'config.restored': ['已恢复原文件', 'Original restored'],
    'config.restart': ['配置已保存。已运行的服务需要重新加载配置。', 'Saved. Running services must reload their configuration.'],
    'config.empty': ['未找到可读配置项，请检查所选版本的配置路径。', 'No readable directives. Check the configuration path for this version.'],
    'php.selection_failed': ['当前选择未能保存，重启后需要重新选择。', 'Selection could not be saved. Select again after restart.'],
    'php.missing': ['原 PHP 安装已不可用，请重新选择。', 'The previous PHP installation is unavailable. Choose another one.'],
    'php.none': ['未发现 PHP。请检查系统 PHP、/opt、phpbrew、Homebrew 或 Windows PHP 目录后重新扫描。', 'No PHP found. Check system PHP, /opt, phpbrew, Homebrew or Windows PHP folders and rescan.'],
    'php.rescan': ['重新扫描', 'Rescan'],
    'project.php': ['项目 PHP', 'Project PHP'],
    'project.unbound': ['未关联', 'Unassigned'],
    'project.inspect': ['查看此版本', 'Inspect PHP'],
    'project.php_hint': ['仅用于 Box 内查看，不修改系统 PATH 或项目文件。', 'Used in Box only. System PATH and project files stay unchanged.'],
    'fpm.confirm': ['确认操作此 PHP-FPM 实例', 'Confirm action on this PHP-FPM instance'],
    'lang.toggle': ['EN', '中文'],
    'theme.dark': ['暗黑', 'Dark'],
    'theme.light': ['明亮', 'Light'],
    'group0': ['系统', 'System'],
    'group1': ['语言与运行时', 'Languages & Runtimes'],
    'group2': ['服务', 'Services'],
    'group3': ['系统与软件包', 'System & Packages'],
    'nav.app_info': ['概览', 'Overview'],
    'nav.logs': ['日志', 'Logs'],
    'nav.projects': ['项目管理', 'Projects'],
    'nav.system_settings': ['系统设置', 'System Settings'],
    'project.desc': ['管理本地开发项目，自动识别编程语言、依赖与环境要求', 'Manage local projects with automatic language, dependency and environment detection'],
    'project.add': ['添加项目', 'Add Project'],
    'project.refresh': ['重新分析', 'Re-analyze'],
    'project.name': ['项目名称', 'Project Name'],
    'project.dir': ['项目目录', 'Project Directory'],
    'project.pick_dir': ['选择目录', 'Choose Folder'],
    'project.confirm': ['确认添加', 'Add Project'],
    'project.cancel': ['取消', 'Cancel'],
    'project.empty': ['尚未添加项目，点击「添加项目」选择一个目录开始', 'No projects yet. Click "Add Project" to choose a folder'],
    'project.remove': ['移除', 'Remove'],
    'project.languages': ['编程语言', 'Languages'],
    'project.files': ['文件数', 'Files'],
    'project.deps': ['依赖与环境', 'Dependencies & Environment'],
    'project.env': ['环境文件', 'Environment Files'],
    'project.stats': ['已扫描 {n} 个文件', 'Scanned {n} files'],
    'project.remove_confirm': ['确认移除「{n}」?（仅移除记录，不删除磁盘文件）', 'Remove "{n}"? (record only, files are kept)'],
    'project.dep_count': ['{n} 项依赖', '{n} dependencies'],
    'project.dev': ['dev', 'dev'],
    'project.no_deps': ['未发现声明的项目级依赖', 'No declared project dependencies found'],
    'project.choose_title': ['选择项目目录', 'Select Project Folder'],
    'project.back': ['返回列表', 'Back to List'],
    'project.open_vscode': ['VSCode 打开', 'Open in VSCode'],
    'project.open_terminal': ['进入终端', 'Open Terminal'],
    'project.open_explorer': ['文件浏览器', 'File Browser'],
    'project.tool_started': ['已启动', 'Launched'],
    'project.share': ['占比', 'Share'],
    'nav.php_list': ['PHP 版本', 'PHP Versions'],
    'nav.runtimes': ['语言运行时', 'Runtimes'],
    'nav.fpm_status': ['PHP-FPM', 'PHP-FPM'],
    'nav.nginx_status': ['Nginx', 'Nginx'],
    'nav.extension_list': ['PHP 扩展', 'PHP Extensions'],
    'nav.phpini_get': ['php.ini', 'php.ini'],
    'nav.docker': ['Docker', 'Docker'],
    'nav.systemd': ['Systemd Service', 'Systemd Service'],
    'nav.launchd': ['launchd 服务', 'launchd Services'],
    'nav.windows_services': ['Windows 服务', 'Windows Services'],
    'nav.apt': ['apt 包管理', 'apt Packages'],
    'nav.homebrew': ['Homebrew 包管理', 'Homebrew Packages'],
    'nav.winget': ['winget / 程序', 'winget / Apps'],
    'nav.databases': ['数据库', 'Databases'],
    'detail.overview': ['基本信息', 'Overview'],
    'common.refresh': ['刷新', 'Refresh'],
    'common.details': ['详情', 'Details'],
    'common.save': ['保存', 'Save'],
    'common.cancel': ['取消', 'Cancel'],
    'common.edit': ['编辑', 'Edit'],
    'common.start': ['启动', 'Start'],
    'common.stop': ['停止', 'Stop'],
    'common.restart': ['Restart', 'Restart'],
    'common.enable': ['启用', 'Enable'],
    'common.disable': ['禁用', 'Disable'],
    'common.remove': ['Remove', 'Remove'],
    'common.install': ['Install', 'Install'],
    'common.upgrade': ['Upgrade', 'Upgrade'],
    'common.search': ['Search', 'Search'],
    'common.logs': ['Logs', 'Logs'],
    'common.system': ['System', 'System'],
    'common.user': ['User', 'User'],
    'common.error': ['错误', 'Error'],
    'common.empty': ['暂无数据', 'No data'],
    'common.search_placeholder': ['搜索…', 'Search…'],
    'common.enabled': ['已启用', 'Enabled'],
    'common.disabled': ['已禁用', 'Disabled'],
    'common.active': ['已启用', 'Active'],
    'common.commented': ['已注释', 'Commented'],
    'common.running': ['运行中', 'Running'],
    'common.stopped': ['已停止', 'Stopped'],
    'common.yes': ['yes', 'yes'],
    'common.no': ['no', 'no'],
    'common.lines': ['{n} 行', '{n} lines'],
    'common.master_pid': ['Master PID', 'Master PID'],
    'common.config_test': ['Config Test', 'Config Test'],
    'common.directive': ['配置项', 'Directive'],
    'common.value': ['值', 'Value'],
    'common.state': ['状态', 'State'],
    'common.source': ['来源', 'Source'],
    'common.action': ['操作', 'Action'],
    'common.path': ['路径', 'Path'],
    'common.version': ['Version', 'Version'],
    'common.name': ['Name', 'Name'],
    'common.package': ['Package', 'Package'],
    'common.description': ['Description', 'Description'],
    'common.installed': ['Installed', 'Installed'],
    'common.candidate': ['Candidate', 'Candidate'],
    'common.size': ['Size', 'Size'],
    'common.binary': ['Binary', 'Binary'],
    'common.status': ['Status', 'Status'],
    'common.container': ['Container', 'Container'],
    'common.image': ['Image', 'Image'],
    'common.ports': ['Ports', 'Ports'],
    'common.unit': ['Unit', 'Unit'],
    'common.load': ['Load', 'Load'],
    'toast.saved': ['配置已保存', 'Configuration saved'],
    'toast.ext_updated': ['扩展状态已更新', 'Extension state updated'],
    'tray.show': ['显示窗口', 'Show Window'],
    'tray.quit': ['退出', 'Quit'],
    'tray.tooltip': ['TypePHP Box', 'TypePHP Box'],
    'settings.desc': ['应用偏好设置，重启后保持生效', 'Application preferences, persisted across restarts'],
    'settings.tray': ['启用系统托盘', 'Enable system tray'],
    'settings.tray_hint': ['禁用后点击窗口关闭按钮将直接退出应用，且不再显示托盘图标', 'When disabled, closing the window exits the app and no tray icon is shown'],
    'settings.tray_enable': ['启用托盘', 'Enable tray'],
    'settings.tray_disable': ['禁用托盘', 'Disable tray'],
    'empty.no_runtime': ['没有匹配的语言运行时', 'No matching language runtimes'],
    'empty.no_php': ['没有匹配的 PHP 安装', 'No matching PHP installations'],
    'empty.no_ext': ['没有匹配的扩展', 'No matching extensions'],
    'empty.no_env': ['无匹配环境变量', 'No matching environment variables'],
    'empty.no_service': ['无匹配服务', 'No matching services'],
    'empty.no_package': ['无匹配包', 'No matching packages'],
    'empty.no_upgradable': ['无可升级包（如列表为空请先更新索引）', 'No upgradable packages (update the index if the list looks empty)'],
    'empty.search_hint': ['输入关键词后点击 Search', 'Enter a keyword and click Search'],
    'empty.no_db': ['未检测到数据库客户端或服务', 'No database clients or services detected'],
    'empty.no_image': ['无镜像', 'No images'],
    'empty.no_container': ['无容器', 'No containers'],
    'empty.no_redis_key': ['无匹配 key', 'No matching keys'],
    'empty.no_log': ['未发现日志文件', 'No log files found'],
    'empty.no_match_line': ['(无匹配行)', '(no matching lines)'],
    'empty.no_log_output': ['(无日志输出)', '(no log output)'],
    'empty.empty_log': ['(空日志或未找到文件)', '(empty log or file not found)'],
    'loading.title': ['正在加载', 'Loading'],
    'loading.desc': ['正在读取模块数据…', 'Reading module data…'],
    'loading.packages': ['正在读取软件包清单', 'Reading package inventory'],
    'loading.services': ['正在读取服务列表', 'Reading service list'],
    'loading.docker': ['正在读取 Docker 容器与镜像', 'Reading Docker containers and images'],
    'loading.bg_packages': ['正在后台读取包管理数据…', 'Reading package data in the background…'],
    'loading.bg_services': ['正在后台读取服务列表…', 'Reading service list in the background…'],
    'loading.bg_docker': ['正在后台读取 Docker 容器与镜像…', 'Reading Docker containers and images in the background…'],
    'loading.queued': ['等待工作线程', 'Queued'],
    'loading.canceling': ['正在取消…', 'Canceling…'],
    'loading.canceled': ['已取消', 'Canceled'],
    'loading.hint': ['数据较多，后台读取完成后会自动刷新列表', 'Large dataset; the list refreshes automatically when the background read completes'],
    'loading.failed': ['加载失败', 'Loading failed'],
    'loading.retry': ['重新加载', 'Reload'],
    'loading.bg_failed': ['后台任务未完成', 'Background job did not finish'],
    'loading.bg_failed_msg': ['后台任务失败: {msg}', 'Background job failed: {msg}'],
    'loading.bg_poll_msg': ['轮询后台任务失败: {msg}', 'Background job polling failed: {msg}'],
    'loading.bg_start_msg': ['启动后台任务失败: {msg}', 'Failed to start background job: {msg}'],
    'overview.no_runtimes': ['未检测到已安装运行时', 'No installed runtimes detected'],
    'overview.system': ['系统', 'System'],
    'overview.memory': ['内存', 'Memory'],
    'overview.php_installed': ['{n} 个已安装', '{n} installed'],
    'overview.php_with_fpm': ['{n} 个安装带 FPM', '{n} with FPM'],
    'overview.log_sources': ['{n} 个日志来源', '{n} log sources'],
    'overview.docker_desc': ['容器与镜像管理', 'Containers and images'],
    'overview.service_desc': ['服务状态与启停', 'Service status and control'],
    'overview.package_desc': ['软件包与升级管理', 'Packages and upgrades'],
    'overview.db_desc': ['检测数据库客户端与服务', 'Detected database clients and services'],
    'overview.env_count': ['{n} 项（敏感项已脱敏）', '{n} entries (sensitive values masked)'],
    'overview.sys_details': ['系统详情 · 安装目录: ', 'System details · Install directory: '],
    'overview.disk_mounts': ['磁盘挂载', 'Disk mounts'],
    'overview.network_ifaces': ['网络接口（累计流量）', 'Network interfaces (cumulative traffic)'],
    'overview.env_vars': ['环境变量（{n} 项 · 含 TOKEN/SECRET/KEY/PASS 等名称的值已脱敏）', 'Environment variables ({n} entries · values for TOKEN/SECRET/KEY/PASS etc. are masked)'],
    'overview.env_filter': ['筛选变量名或值…', 'Filter variable name or value…'],
    'runtimes.summary': ['已检测到 {n} 种编程语言 / 运行时（仅展示实际安装项）', 'Detected {n} languages / runtimes (installed only)'],
    'runtimes.filter': ['筛选语言或版本…', 'Filter language or version…'],
    'phplist.summary': ['已发现 {n} 个已编译安装的 PHP · 扫描 /opt、~/.phpbrew/php、~/.typephp', 'Found {n} compiled PHP installations · scanning /opt, ~/.phpbrew/php, ~/.typephp'],
    'phplist.filter': ['筛选版本、路径或来源…', 'Filter version, path or source…'],
    'ext.summary': [' · {n} / {t} 个扩展 · php.ini: ', ' · {n} / {t} extensions · php.ini: '],
    'ext.filter': ['筛选扩展名或来源…', 'Filter extension name or source…'],
    'ext.back': ['返回扩展列表', 'Back to extensions'],
    'ext.raw': ['(no output)', '(no output)'],
    'ini.summary': [' · {n} 项配置 · php.ini: ', ' · {n} directives · php.ini: '],
    'ini.filter': ['筛选配置项…', 'Filter directives…'],
    'fpm.ambiguous': ['多个主进程使用同一配置，请先核实进程', 'Multiple masters use this configuration. Check the processes first.'],
    'fpm.changed': ['已选择其他 PHP 版本，请刷新后重试', 'The PHP selection changed. Refresh before retrying.'],
    'fpm.view_logs': ['查看 FPM 日志', 'View FPM logs'],
    'fpm.no_binary': ['no php-fpm binary', 'no php-fpm binary'],
    'fpm.cfg': ['PHP-FPM 配置（{n} 项 · 修改后需 reload php-fpm 生效）', 'PHP-FPM configuration ({n} directives · reload php-fpm to apply)'],
    'fpm.installs': ['带 php-fpm 的安装 · 启停仅作用于当前选中安装对应的 master 进程', 'Installations with php-fpm · start/stop affects only the selected installation master'],
    'nginx.view_logs': ['查看 Nginx 日志', 'View Nginx logs'],
    'nginx.note': ['Nginx 与 PHP-FPM 同属 Service · error / access log 可在 Logs 查看', 'Nginx and PHP-FPM are services · view error/access logs in Logs'],
    'logs.all': ['全部', 'All'],
    'logs.missing': ['missing', 'missing'],
    'logs.current': [' · 当前: ', ' · Current: '],
    'logs.none': ['无', 'none'],
    'logs.filter': ['过滤内容…', 'Filter content…'],
    'logs.matched': [' · 匹配 {a}/{b} 行', ' · matched {a}/{b} lines'],
    'docker.not_installed': ['Docker 未安装', 'Docker not installed'],
    'docker.summary': [' · 容器 {c}（运行 {r}） · 镜像 {i}', ' · Containers {c} ({r} running) · Images {i}'],
    'docker.containers': ['容器', 'Containers'],
    'docker.images': ['镜像', 'Images'],
    'docker.container_logs': ['容器 ', 'Container '],
    'docker.log_filter': ['过滤日志…', 'Filter logs…'],
    'docker.confirm_dangling': ['确认清理悬空镜像?', 'Confirm pruning dangling images?'],
    'docker.prune_dangling': ['清理悬空镜像', 'Prune dangling images'],
    'docker.confirm_unused': ['确认清理所有未使用镜像?', 'Confirm pruning all unused images?'],
    'docker.prune_unused': ['清理所有未使用镜像', 'Prune all unused images'],
    'docker.prune_note': ['删除操作不可撤销，需二次确认', 'Deletion is irreversible and requires confirmation'],
    'systemd.launchd_ro': ['launchd 只读', 'launchd read-only'],
    'systemd.unavailable': ['systemctl 不可用', 'systemctl unavailable'],
    'systemd.summary': [' · 系统服务 {t}（运行 {r}，失败 {f}）', ' · System services {t} ({r} running, {f} failed)'],
    'systemd.user': [' · 用户服务 {n}', ' · User services {n}'],
    'systemd.mac_note': [' · <span class="log-missing">macOS 使用 launchd，仅展示当前服务列表</span>', ' · <span class="log-missing">macOS uses launchd; showing the current service list only</span>'],
    'systemd.win_ro': [' · <span class="log-missing">只读模式：Windows 服务启停需要管理员权限</span>', ' · <span class="log-missing">Read-only: controlling Windows services requires administrator privileges</span>'],
    'systemd.sudo_ro': [' · <span class="log-missing">只读模式：需要免密 sudo 才能操作系统服务</span>', ' · <span class="log-missing">Read-only: passwordless sudo is required to manage system services</span>'],
    'systemd.filter': ['筛选服务…', 'Filter services…'],
    'systemd.limit': ['显示前 {a} / {b} 项，请缩小筛选范围', 'Showing first {a} / {b} entries; narrow the filter'],
    'apt.brew_ok': ['Homebrew 可用', 'Homebrew available'],
    'apt.brew_no': ['brew 不可用', 'brew unavailable'],
    'apt.winget_ok': ['winget 可用', 'winget available'],
    'apt.winget_no': ['winget 不可用', 'winget unavailable'],
    'apt.apt_ok': ['apt 可用', 'apt available'],
    'apt.apt_no': ['apt 不可用', 'apt unavailable'],
    'apt.summary': [' · 已安装 {n}（列表 {l}）', ' · Installed {n} (listed {l})'],
    'apt.upgradable_count': [' · 可升级 {n}', ' · Upgradable {n}'],
    'apt.ro': [' · <span class="log-missing">只读模式：需要免密 sudo 才能安装/升级/卸载</span>', ' · <span class="log-missing">Read-only: passwordless sudo is required to install/upgrade/remove</span>'],
    'apt.installed': ['已安装', 'Installed'],
    'apt.upgradable': ['可升级', 'Upgradable'],
    'apt.query': ['包名关键词…', 'Package name keyword…'],
    'apt.installed_filter': ['筛选已安装包…', 'Filter installed packages…'],
    'db.redis_manage': ['Redis 管理 · localhost:6379 ', 'Redis management · localhost:6379 '],
    'db.confirm_flush': ['确认清空当前库?', 'Confirm FLUSHDB on current database?'],
    'db.keys_pattern': ['KEYS 通配模式…', 'KEYS glob pattern…'],
    'db.query_keys': ['查询 Keys', 'Query Keys'],
    'db.keys_count': ['Keys{d}（最多显示 100 项）', 'Keys{d} (showing up to 100)'],
    'db.schema': ['表: {t}', 'Tables: {t}'],
    'db.empty_db': ['(空库)', '(empty)'],
    'db.no_schema': ['(无 schema)', '(no schema)'],
    'db.sqlite': ['SQLite 文件检查（只读）', 'SQLite file inspection (read-only)'],
    'db.sql_connect': ['MySQL / PostgreSQL 只读查询（仅本机，可保存账号密码）', 'MySQL / PostgreSQL read-only query (loopback only, credentials can be saved)'],
    'db.sql_user': ['用户', 'User'],
    'db.sql_password': ['密码', 'Password'],
    'db.sql_database': ['数据库', 'Database'],
    'db.sql_save_cred': ['保存账号密码', 'Save Credentials'],
    'db.sql_connect_btn': ['连接', 'Connect'],
    'db.sql_disconnect': ['关闭连接', 'Disconnect'],
    'db.sql_connected': ['已连接 MySQL {v}', 'Connected to MySQL {v}'],
    'db.sql_select_db': ['选择数据库', 'Select database'],
    'db.sql_select_table': ['选择数据表', 'Select table'],
    'db.sql_rows': ['表 {t} · 本页 {n} 条记录', 'Table {t} · {n} rows on this page'],
    'db.page_info': ['第 {p} / {tp} 页 · 共 {n} 条', 'Page {p} / {tp} · {n} rows total'],
    'db.page_info_unknown': ['第 {p} 页 · 总行数未知', 'Page {p} · total rows unknown'],
    'db.page_size': ['每页条数', 'Rows per page'],
    'db.page_first': ['首页', 'First'],
    'db.page_prev': ['上一页', 'Prev'],
    'db.page_next': ['下一页', 'Next'],
    'db.page_last': ['末页', 'Last'],
    'db.sql_no_rows': ['表中没有记录', 'No rows in this table'],
    'db.sql_saved': ['账号密码已保存到本机', 'Credentials saved locally'],
    'db.sql_tables': ['读取表列表', 'List Tables'],
    'db.sql_run': ['执行只读查询', 'Run Read-only Query'],
    'db.sql_placeholder': ['SELECT * FROM table_name LIMIT 20', 'SELECT * FROM table_name LIMIT 20'],
    'db.sql_error': ['查询失败', 'Query failed'],
    'db.view_schema': ['查看 Schema', 'Inspect Schema'],
    'db.listening': [' · 监听中', ' · listening'],
    'db.not_listening': [' · 未监听', ' · not listening'],
    'db.local_file': ['本地文件', 'Local file'],
    'db.summary': ['当前 {name}：已检测到 {n} 个实例（仅展示实际存在项）', '{name}: detected {n} instance(s) (existing only)'],
    'db.deploy_host': ['宿主机', 'Host'],
    'db.deploy_container': ['容器', 'Container'],
    'db.tab.mysql': ['MySQL', 'MySQL'],
    'db.tab.redis': ['Redis', 'Redis'],
    'db.tab.pgsql': ['PostgreSQL', 'PostgreSQL'],
    'db.tab.sqlite': ['SQLite', 'SQLite'],
    'db.redis_missing': ['未检测到正在监听的 Redis 服务', 'No listening Redis service detected'],
    'action.err_docker': ['docker 操作失败', 'docker operation failed'],
    'action.err_image': ['镜像删除失败', 'image removal failed'],
    'action.err_service': ['service 操作失败', 'service operation failed'],
    'action.err_apt': ['apt 操作失败', 'package operation failed'],
    'action.err_apt_search': ['apt 搜索失败', 'package search failed'],
    'action.err_redis_info': ['redis keys 查询失败', 'redis keys query failed'],
    'action.err_redis_get': ['redis get 失败', 'redis get failed'],
    'action.err_logs': ['读取日志失败', 'failed to read logs'],
    'action.err_sqlite': ['SQLite 检查失败', 'SQLite inspection failed'],
    'action.err_flush': ['FLUSHDB 失败', 'FLUSHDB failed'],
    'action.loading': ['正在加载…', 'Loading…']
  };
  var lang = document.documentElement.getAttribute('data-lang') === 'en' ? 'en' : 'zh';
  function t(key, vars) {
    var pair = I18N[key] || I18N['common.empty'];
    var text = String(pair[lang === 'en' ? 1 : 0]);
    if (vars) {
      Object.keys(vars).forEach(function (k) {
        text = text.replace('{' + k + '}', String(vars[k]));
      });
    }
    return text;
  }

  var current = 'app_info';
  var selectedPath = document.body.getAttribute('data-install-path') || '';
  var installs = [];
  var iniData = null;
  var iniFilter = '';
  var iniEditing = '';
  var lastEdit = null;
  var fpmData = null;
  var fpmFilter = '';
  var fpmEditing = '';
  var overviewCache = null;
  var envFilter = '';
  var logSource = '';
  var logCategory = '';
  var logLines = 200;
  var logFilter = '';
  var dockerData = null;
  var dockerView = 'containers';
  var dockerLogsTarget = '';
  var dockerLogsContent = '';
  var dockerLogLines = 200;
  var dockerLogFilter = '';
  var dockerPruneConfirm = '';
  var settingsData = null;
  var projectsData = null;
  var projectFormOpen = false;
  var projectForm = {name: '', path: '', nameTouched: false};
  var projectDetailPath = '';
  var projectRemoveConfirm = '';
  var dbData = null;
  var dbRedisInfo = null;
  var dbRedisKeys = null;
  var dbRedisPattern = '*';
  var dbRedisValue = null;
  var dbSqlitePath = '';
  var dbSqliteResult = null;
  // Saved via the "Save Credentials" button into ~/.typephp/box/db-credentials.json (0600).
  var dbSqlConn = {
    mysql: {host: '127.0.0.1', port: '3306', user: '', password: '', database: ''},
    postgres: {host: '127.0.0.1', port: '5432', user: '', password: '', database: ''}
  };
  var dbMysqlSession = {
    connected: false, version: '', databases: [], database: '',
    tables: [], table: '', columns: [], rows: [], row_count: 0,
    page: 1, page_size: 50, total: 0, total_pages: 1, count_ok: false, error: ''
  };
  var dbSqlTextByEngine = {mysql: '', postgres: ''};
  var dbSqlTablesByEngine = {mysql: null, postgres: null};
  var dbSqlResultByEngine = {mysql: null, postgres: null};
  var dbFlushConfirm = '';
  var dbTab = 'mysql';
  var systemdData = null;
  var systemdFilter = '';
  var systemdScope = 'system';
  var aptData = null;
  var aptView = 'installed';
  var aptFilter = '';
  var aptQuery = '';
  var aptSearchResults = null;
  var phpListData = null;
  var phpListFilter = '';
  var extensionsData = null;
  var extensionsFilter = '';
  var runtimesData = null;
  var runtimesFilter = '';
  var panel = document.getElementById('panel');
  var detailTabs = document.getElementById('detail-tabs');
  var PHP_DETAIL_CMDS = ['php_detail', 'extension_list', 'phpini_get'];
  // Pages whose IPC payload actually consumes the selected PHP installation.
  var PHP_SCOPE_CMDS = ['php_list', 'php_detail', 'extension_list', 'phpini_get',
    'fpm_status', 'logs'];
  var themeToggle = document.getElementById('theme-toggle');
  var langToggle = document.getElementById('lang-toggle');
  var THEME_KEY = 'typephp-box-theme';
  var LANG_KEY = 'typephp-box-lang';

  function applyTheme(theme) {
    document.documentElement.setAttribute('data-theme', theme);
    if (themeToggle) {
      var label = themeToggle.querySelector('.theme-label');
      if (label) label.textContent = theme === 'light' ? t('theme.dark') : t('theme.light');
    }
    try { localStorage.setItem(THEME_KEY, theme); } catch (e) {}
    try {
      if (window.typephp && window.typephp.invoke) {
        window.typephp.invoke('theme_set', {theme: theme}).catch(function () {});
      }
    } catch (e) {}
  }

  function initTheme() {
    var saved = document.documentElement.getAttribute('data-theme') || '';
    if (saved !== 'light' && saved !== 'dark') {
      try { saved = localStorage.getItem(THEME_KEY) || 'dark'; } catch (e) { saved = 'dark'; }
    }
    applyTheme(saved === 'light' ? 'light' : 'dark');
  }

  function applyLang(next, persist) {
    lang = next === 'en' ? 'en' : 'zh';
    if (window.typephp && window.typephp.invoke) {
      window.typephp.invoke('menu_set', {preset: lang}).catch(function () {});
    }
    document.documentElement.setAttribute('lang', lang);
    document.documentElement.setAttribute('data-lang', lang);
    document.querySelectorAll('[data-i18n]').forEach(function (el) {
      var key = el.getAttribute('data-i18n');
      if (I18N[key]) el.textContent = t(key);
    });
    if (langToggle) {
      langToggle.textContent = t('lang.toggle');
      langToggle.title = lang === 'en' ? '切换到中文' : 'Switch to English';
    }
    if (themeToggle) {
      var label = themeToggle.querySelector('.theme-label');
      if (label) label.textContent = document.documentElement.getAttribute('data-theme') === 'light'
        ? t('theme.dark') : t('theme.light');
    }
    if (typeof title !== 'undefined' && title && typeof current !== 'undefined') {
      var navCmd = PHP_DETAIL_CMDS.indexOf(current) >= 0 ? 'php_list' : current;
      var navBtn = document.querySelector('#nav button[data-cmd="' + navCmd + '"] .nav-label');
      if (navBtn) title.textContent = navBtn.textContent;
      syncDetailTabs(current);
    }
    if (persist !== false) {
      try { localStorage.setItem(LANG_KEY, lang); } catch (e) {}
      try {
        if (window.typephp && window.typephp.invoke) {
          window.typephp.invoke('lang_set', {lang: lang}).catch(function () {});
        }
        if (window.typephp && window.typephp.tray
            && (!settingsData || settingsData.tray_enabled)) {
          window.typephp.tray.set({
            tooltip: t('tray.tooltip'),
            menu: [
              {id: 'show', label: t('tray.show')},
              {id: 'quit', label: t('tray.quit')}
            ]
          }).catch(function () {});
        }
      } catch (e) {}
    }
  }

  if (themeToggle) {
    themeToggle.addEventListener('click', function () {
      var cur = document.documentElement.getAttribute('data-theme') === 'light' ? 'light' : 'dark';
      applyTheme(cur === 'light' ? 'dark' : 'light');
    });
  }
  if (langToggle) {
    langToggle.addEventListener('click', function () {
      applyLang(lang === 'en' ? 'zh' : 'en');
      if (typeof iniData !== 'undefined' && iniData && panel) render(iniData);
    });
  }
  initTheme();
  applyLang(lang, false);
  var title = document.getElementById('title');
  var nav = document.getElementById('nav');
  var selector = document.getElementById('install-select');

  function esc(s) {
    return String(s).replace(/[&<>"']/g, function (c) {
      return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c];
    });
  }

  function icon(name, cls) {
    var src = (window.typephpIcons || {})[name];
    return src ? '<img class="icon ' + (cls || '') + '" src="' + src + '" alt="">' : '';
  }

  function btn(iconName, label, attrs, cls) {
    return '<button class="mini-btn' + (cls ? ' ' + cls : '') + '"' + (attrs || '') + '>' +
      icon(iconName) + esc(label) + '</button>';
  }

  var LANG_ICONS = {
    node: 'nodejs', deno: 'deno', bun: 'bun', typescript: 'nodejs',
    java: 'java', kotlin: 'java', scala: 'java', groovy: 'java',
    go: 'Golang', rust: 'rust', python: 'python', php: 'php',
    ruby: 'Ruby', perl: 'perl', lua: 'code', zig: 'zig', nim: 'code',
    crystal: 'code', dart: 'flutter', flutter: 'flutter', swift: 'code',
    elixir: 'erlang-logo', erlang: 'erlang-logo', haskell: 'code',
    ocaml: 'code', clojure: 'code', dotnet: 'dotnet', julia: 'code',
    r: 'code', tcl: 'code', cpp: 'code', shell: 'terminal'
  };
  var DB_ICONS = {
    mysql: 'mysql', postgres: 'postgresql', redis: 'redis', mongo: 'Mongodb',
    clickhouse: 'clickhouse', sqlite: 'fileinfo', duckdb: 'fileinfo'
  };

  function badge(on, text, style) {
    return on
      ? '<span class="badge ' + (style || 'on') + '">' + text + '</span>'
      : '<span class="badge">' + text + '</span>';
  }

  function showToast(message, kind) {
    var host = document.getElementById('toast-host');
    if (!host) {
      host = document.createElement('div');
      host.id = 'toast-host';
      document.body.appendChild(host);
    }
    var el = document.createElement('div');
    el.className = 'toast ' + (kind || 'info');
    el.textContent = String(message || '');
    host.appendChild(el);
    setTimeout(function () {
      el.classList.add('leaving');
      setTimeout(function () { if (el.parentNode) el.parentNode.removeChild(el); }, 220);
    }, 3600);
  }

  function emptyState(text, iconName) {
    return '<div class="empty-state">' + icon(iconName || 'fileinfo') +
      '<span>' + esc(text || t('common.empty')) + '</span></div>';
  }

  function listSearchBox(value, placeholder, attr) {
    return '<span class="list-search">' + icon('eye') +
      '<input type="text" ' + attr + ' placeholder="' + esc(placeholder || t('common.search_placeholder')) +
      '" value="' + esc(value || '') + '"></span>';
  }

  function refreshSpin(on) {
    document.querySelectorAll('.refresh-btn img').forEach(function (el) {
      el.classList.toggle('spinning', !!on);
    });
  }

  function invoke(cmd, payload, opts) {
    return window.typephp.invoke(cmd, payload || {}, opts);
  }

  // All native dialogs share one result event. Only one may own it at a time.
  var dialogTail = Promise.resolve();
  function waitDialog(cmd, opts) {
    var task = dialogTail.then(function () {
      return new Promise(function (resolve, reject) {
        var off = window.typephp.on('dialog_result', function (result) {
          off();
          resolve(result);
        });
        invoke(cmd, opts || {}).catch(function (err) {
          off();
          reject(err);
        });
      });
    });
    dialogTail = task.catch(function () {});
    return task;
  }

  if (window.typephp && window.typephp.on) {
    window.typephp.dialog = {
      open: function (opts) { return waitDialog('dialog_open', opts); },
      selectDir: function (opts) { return waitDialog('dialog_select_dir', opts); },
      save: function (opts) { return waitDialog('dialog_save', opts); },
      message: function (opts) { return waitDialog('dialog_message', opts); },
      confirm: function (opts) { return waitDialog('dialog_confirm', opts); }
    };
    window.typephp.tray = {
      set: function (opts) { return invoke('tray_set', opts || {}); },
      show: function () { return invoke('tray_show', {}); },
      hide: function () { return invoke('tray_hide', {}); },
      on: function (cb) { return window.typephp.on('tray_event', cb); }
    };
    window.typephp.clipboard = {
      read: function () {
        return invoke('clipboard_read', {}).then(function (res) { return res.text || ''; });
      },
      write: function (text) { return invoke('clipboard_write', {text: text}); }
    };
    window.typephp.notify = function (title, message) {
      return invoke('notify', {title: title, message: message});
    };
    window.typephp.on('window_event', function (ev) {
      if (ev && ev.type === 'close_requested') saveWindowState();
    });
    var windowSaveTimer;
    var saveWindowState = function () {
      clearTimeout(windowSaveTimer);
      var w = window.outerWidth || window.innerWidth;
      var h = window.outerHeight || window.innerHeight;
      if (w < 640 || h < 400) return;
      invoke('window_state_save', {
        x: typeof window.screenX === 'number' ? window.screenX : -32000,
        y: typeof window.screenY === 'number' ? window.screenY : -32000,
        width: w,
        height: h,
        maximized: typeof screen !== 'undefined'
          && w >= screen.availWidth - 2 && h >= screen.availHeight - 2
      }).catch(function () {});
    };
    window.addEventListener('resize', function () {
      clearTimeout(windowSaveTimer);
      windowSaveTimer = setTimeout(saveWindowState, 250);
    });
    window.addEventListener('blur', saveWindowState);
    window.addEventListener('beforeunload', saveWindowState);
    window.typephp.on('menu_item', function (ev) {
      if (ev.id === 'projects' || ev.id === 'logs') select(ev.id);
      if (ev.id === 'quit') {
        saveWindowState();
        invoke('window_close', {force: true}).catch(function () {});
      }
      if (ev.id === 'display') {
        invoke('monitors', {}).then(function (res) {
          if (!res.displays.length) throw new Error();
          var index = res.displays.findIndex(function (m) { return m.current; });
          return invoke('monitor_center', {index: (index + 1) % res.displays.length});
        }).then(function (res) {
          if (!res.ok) throw new Error();
        }).catch(function () {
          showToast(lang === 'en' ? 'Cannot move window' : '当前环境无法移动窗口', 'error');
        });
      }
    });
    window.typephp.on('tray_event', function (ev) {
      if (!ev || !ev.event) return;
      if (ev.event === 'click' || ev.event === 'double_click') {
        invoke('window_focus', {}).catch(function () {});
      } else if (ev.event === 'menu') {
        if (ev.id === 'quit') {
          saveWindowState();
          invoke('window_close', {force: true}).catch(function () {});
        }
        else if (ev.id === 'show') invoke('window_focus', {}).catch(function () {});
      }
    });
  }

  var jobs = Object.create(null);
  var pageVersion = 0;
  var warmed = false;

  function renderLoadingState(title, message, options) {
    var opt = options || {};
    var icon = opt.error
      ? '<div class="async-icon-error">!</div>'
      : '<div class="async-spinner"></div>';
    var body = '<div class="async-desc">' + esc(message) + '</div>';
    if (opt.error) {
      if (opt.retryCmd) {
        body += '<button class="mini-btn async-retry" data-cmd="' + esc(opt.retryCmd) + '">' + t('loading.retry') + '</button>';
      }
    } else {
      if (opt.skeleton !== false) {
        body += '<div class="async-skeleton"><span style="width:88%"></span>' +
          '<span style="width:64%"></span><span style="width:76%"></span></div>';
      }
      if (opt.cancelable) {
        body += '<div class="async-hint" data-job-progress role="status"></div>' +
          '<button class="mini-btn async-retry" data-job-cancel>' + t('common.cancel') + '</button>';
      }
      if (opt.hint) {
        body += '<div class="async-hint">' + esc(opt.hint) + '</div>';
      }
    }
    return '<div class="async-state"><div class="async-card' + (opt.error ? ' is-error' : '') + '">' +
      icon + '<div class="async-title">' + esc(title) + '</div>' + body + '</div></div>';
  }

  function asyncInventoryTitle(kind) {
    if (kind === 'package_inventory') return t('loading.packages');
    if (kind === 'service_inventory') return t('loading.services');
    if (kind === 'docker_inventory') return t('loading.docker');
    return t('loading.title');
  }

  // Keep pumping the queue after a page change, including an accepted project write.
  function retireJob(job) {
    if (!job.id) return;
    function drain(cmd) {
      invoke(cmd, {job_id: job.id}, {timeout: 5000}).then(function (st) {
        if (st.state === 'running') setTimeout(function () { drain('async_job_status'); }, 500);
      }).catch(function () {});
    }
    drain(job.write ? 'async_job_status' : 'async_job_cancel');
  }

  // One consumer per slot. Suppress stale success, failure and progress alike.
  function abandonJob(slot) {
    var job = jobs[slot];
    if (!job) return;
    delete jobs[slot];
    clearTimeout(job.timer);
    retireJob(job);
  }

  function runJob(slot, kind, args, done, failed) {
    abandonJob(slot);
    var job = {id: '', timer: null, pending: false, errors: 0, cancel: false,
      write: /^project_(add|remove|refresh|php)$/.test(kind)};
    jobs[slot] = job;
    function alive() { return jobs[slot] === job; }
    function finish(error, value) {
      if (!alive()) return;
      clearTimeout(job.timer);
      delete jobs[slot];
      if (error) failed(error);
      else done(value);
    }
    function schedule(delay) {
      clearTimeout(job.timer);
      job.timer = setTimeout(poll, delay);
    }
    function receive(st) {
      if (!alive()) return;
      if (st.state === 'failed') return finish(new Error(st.error || 'Job failed'));
      if (!job.id || st.job_id !== job.id || st.kind !== kind) return finish(new Error('Invalid job status'));
      if (st.state === 'done') return finish(null, st.result);
      if (st.state === 'canceled') return finish(new Error(t('loading.canceled')));
      if (st.state !== 'running') {
        return finish(new Error(st.error || 'Invalid job status'));
      }
      if (slot === 'page') {
        var line = panel.querySelector('[data-job-progress]');
        if (line) line.textContent = job.cancel ? t('loading.canceling') :
          st.phase === 'queued' ? t('loading.queued') : (st.progress || 0) + '%';
      }
      schedule(job.cancel || st.phase === 'queued' ? 100 : 750);
    }
    function poll() {
      if (!alive() || !job.id || job.pending) return;
      job.pending = true;
      var cmd = job.cancel && !job.sent ? 'async_job_cancel' : 'async_job_status';
      invoke(cmd, {job_id: job.id}, {timeout: 5000}).then(function (st) {
        job.pending = false;
        job.errors = 0;
        if (cmd === 'async_job_cancel') job.sent = true;
        receive(st);
      }, function (err) {
        if (!alive()) return;
        job.pending = false;
        if (++job.errors >= 3) {
          retireJob(job);
          finish(err);
        }
        else schedule(300);
      });
    }
    job.wake = function () { schedule(15); };
    invoke('async_job_start', {kind: kind, args: args}, {timeout: 10000}).then(function (st) {
      job.id = st.job_id;
      if (!alive()) {
        retireJob(job);
        return;
      }
      if (st.state !== 'running' || !job.id) return receive(st);
      // A very short job can emit its event before the start reply arrives.
      poll();
    }, finish);
  }

  if (window.typephp && window.typephp.on) {
    window.typephp.on('async_job_done', function (ev) {
      if (!ev || !ev.job_id) return;
      Object.keys(jobs).forEach(function (slot) {
        if (jobs[slot].id === ev.job_id) jobs[slot].wake();
      });
    });
  }

  function payload() {
    return selectedPath ? {path: selectedPath} : {};
  }

  function updateSelector() {
    if (!selector) return;
    if (!installs.length) {
      selector.innerHTML = '';
      selector.disabled = true;
      return;
    }
    selector.disabled = false;
    selector.innerHTML = installs.map(function (it) {
      return '<option value="' + esc(it.path) + '"' +
        (it.path === selectedPath ? ' selected' : '') + '>' +
        esc(it.name) + ' (' + esc(it.version) + ')</option>';
    }).join('');
  }

  function selectInstall(path) {
    var changed = selectedPath !== path;
    selectedPath = path;
    updateSelector();
    syncDetailTabs(current);
    if (!changed || !path) return;
    overviewCache = null;
    function warn() { if (selectedPath === path) showActionError(t('php.selection_failed')); }
    invoke('selection_set', {path: path}).then(function (r) { if (!r.ok) warn(); }, warn);
  }

  function syncInstallSelect(cmd) {
    if (!selector) return;
    selector.style.display = PHP_SCOPE_CMDS.indexOf(cmd) >= 0 ? '' : 'none';
  }

  function syncDetailTabs(cmd) {
    if (!detailTabs) return;
    if (PHP_DETAIL_CMDS.indexOf(cmd) < 0) {
      detailTabs.classList.remove('visible');
      detailTabs.innerHTML = '';
      return;
    }
    var tabs = [
      ['php_detail', 'detail.overview', ''],
      ['phpini_get', 'nav.phpini_get', 'config'],
      ['extension_list', 'nav.extension_list', 'extend']
    ];
    var html = tabs.map(function (tab) {
      var active = cmd === tab[0] ? ' active' : '';
      return '<button class="sub-tab' + active + '" data-detail-tab="' + tab[0] + '">' +
        (tab[2] ? icon(tab[2]) : '') + t(tab[1]) + '</button>';
    }).join('');
    var selected = null;
    for (var i = 0; i < installs.length; i++) {
      if (installs[i].path === selectedPath) { selected = installs[i]; break; }
    }
    if (selected) {
      html += '<span class="sub-tab-version">' + esc(selected.name) + ' · ' +
        esc(selected.version) + '</span>';
    }
    detailTabs.innerHTML = html;
    detailTabs.classList.add('visible');
  }

  function renderOverview(data) {
    if (data.error) return '<div class="summary">' + esc(data.error) + '</div>';
    var nginx = data.nginx || {};
    var sys = data.system || {};
    var os = sys.os || {};
    var cpu = sys.cpu || {};
    var mem = sys.memory || {};
    var up = sys.uptime || {};
    var net = sys.network || {};
    var isWindows = data.os === 'Windows';
    var langs = (data.languages || {}).items || [];
    var langBadges = langs.filter(function (it) { return it.installed; }).map(function (it) {
      var name = String(it.label || '').replace(/\s*\([^)]*\)/g, '').trim();
      var ver = String(it.version || '').trim();
      var m = ver.match(/\d+(?:\.\d+){1,4}[A-Za-z0-9._-]*/);
      var shortVer = m ? m[0] : (ver.length > 18 ? ver.slice(0, 18) + '…' : ver);
      return '<span class="lang-badge" title="' + esc((it.label || '') + (ver ? ' ' + ver : '')) + '">' +
        '<span class="lang-name">' + esc(name) + '</span>' +
        (shortVer ? '<span class="lang-ver">' + esc(shortVer) + '</span>' : '') +
        '</span>';
    }).join('');
    var langHtml = '<div class="lang-badges">' +
      (langBadges || '<span class="lang-empty">' + t('overview.no_runtimes') + '</span>') + '</div>';
    var cards = [
      [t('overview.system'), esc(os.distro || '-') + '<br>' + esc(os.uname || '-'), '', 'module-icon'],
      ['CPU', esc(cpu.model || '-') + '<br>' + (cpu.cores || 0) + 'C / ' + (cpu.logical || 0) + 'T', '', 'process'],
      [t('overview.memory'), esc(mem.used_human || '-') + ' / ' + esc(mem.total_human || '-') +
        (mem.used_percent ? ' (' + mem.used_percent + '%)' : ''), '', 'module-icon'],
      isWindows
        ? ['Uptime', esc(up.human || '-'), '', 'expand']
        : ['Uptime / Load', esc(up.human || '-') + '<br>' +
          esc(up.load_1m || '-') + ' / ' + esc(up.load_5m || '-') + ' / ' + esc(up.load_15m || '-'), '', 'expand'],
      [t('nav.php_list'), t('overview.php_installed', {n: data.php_installs || 0}), 'php_list', 'php'],
      [t('nav.runtimes'), langHtml, 'runtimes', 'code'],
      ['PHP-FPM', t('overview.php_with_fpm', {n: data.fpm_installs || 0}), 'fpm_status', 'php-icon'],
      ['Nginx', (nginx.running ? t('common.running') + ' · PID ' + nginx.master_pid : t('common.stopped')) +
        (nginx.conf_path ? '<br>' + esc(nginx.conf_path) : ''), 'nginx_status', 'nginx'],
      [t('nav.logs'), t('overview.log_sources', {n: data.log_sources || 0}), 'logs', 'log'],
      ['Docker', t('overview.docker_desc'), 'docker', 'podman'],
      [data.os === 'Windows' ? t('nav.windows_services') : 'Systemd', t('overview.service_desc'), 'systemd', 'host'],
      [data.os === 'Windows' ? 'winget' : 'apt', t('overview.package_desc'), 'apt', 'Download'],
      [t('nav.databases'), t('overview.db_desc'), 'databases', 'mysql'],
      ['Env', t('overview.env_count', {n: Object.keys(data.env || {}).length}), '', 'env']
    ];
    var html = cards.map(function (c) {
      return '<button class="overview-card"' + (c[2] ? ' data-cmd="' + c[2] + '"' : '') + '>' +
        '<span class="overview-title">' + icon(c[3]) + esc(c[0]) + '</span>' +
        '<span class="overview-value">' + c[1] + '</span></button>';
    }).join('');
    var sysFields = [
      ['Hostname', os.hostname], ['Distro', os.distro],
      ['Distro ID / Version', (os.id || '-') + ' ' + (os.version_id || '')],
      ['uname', os.uname], ['Kernel / Arch', (os.kernel || '-') + ' / ' + (os.arch || '-')],
      ['CPU', cpu.model],
      ['Cores / Threads', (cpu.cores || '-') + ' / ' + (cpu.logical || '-') + ' · sockets ' + (cpu.sockets || '-')],
      ['Memory', (mem.used_human || '-') + ' used / ' + (mem.total_human || '-') + ' total (' +
        (mem.used_percent || 0) + '%), available ' + (mem.available_human || '-')],
      ['Swap', mem.swap_total_human || '-'],
      ['Uptime', up.human]
    ];
    if (!isWindows) {
      sysFields.push(['Load (1m / 5m / 15m)', [up.load_1m, up.load_5m, up.load_15m].join(' / ')]);
    }
    var sysRows = sysFields.map(function (f) {
      return '<tr><th>' + esc(f[0]) + '</th><td>' + esc(String(f[1] === undefined || f[1] === null || f[1] === '' ? '-' : f[1])) + '</td></tr>';
    }).join('');
    var diskRows = (sys.disks || []).map(function (d) {
      return '<tr><td>' + esc(d.mount) + '</td><td>' + esc(d.filesystem) + '</td><td class="num">' +
        esc(d.size_human) + '</td><td class="num">' + esc(d.used_human) + '</td><td class="num">' +
        esc(d.available_human) + '</td><td class="num">' + esc(d.percent) + '</td></tr>';
    }).join('');
    var netRows = (net.interfaces || []).map(function (n) {
      return '<tr><td>' + esc(n.iface) + '</td><td class="num">' + esc(n.rx_human) + '</td><td class="num">' +
        esc(n.tx_human) + '</td><td class="num">' + n.rx_packets + '</td><td class="num">' + n.tx_packets + '</td></tr>';
    }).join('');
    var envMap = data.env || {};
    var envKeys = Object.keys(envMap).sort();
    var envNeedle = envFilter.toLowerCase();
    var envVisible = envKeys.filter(function (k) {
      return !envNeedle || k.toLowerCase().indexOf(envNeedle) >= 0 ||
        String(envMap[k]).toLowerCase().indexOf(envNeedle) >= 0;
    });
    var envRows = envVisible.map(function (k) {
      var val = String(envMap[k]);
      return '<tr><td><strong>' + esc(k) + '</strong></td>' +
        '<td class="path" title="' + esc(val) + '">' + esc(val) + '</td></tr>';
    }).join('') || '<tr><td colspan="2">' + t('empty.no_env') + '</td></tr>';
    return '<div class="overview-grid">' + html + '</div>' +
      '<div class="summary">' + t('overview.sys_details') + esc(data.install_dir || '-') +
      ' · HOME: ' + esc(data.home || '-') + ' · IPv4: ' + esc(net.addresses || '-') + '</div>' +
      '<table class="detail">' + sysRows + '</table>' +
      '<div class="summary">' + t('overview.disk_mounts') + '</div>' +
      '<table><thead><tr><th>Mount</th><th>Filesystem</th><th>' + t('common.size') + '</th><th>Used</th><th>Available</th><th>Use%</th></tr></thead><tbody>' +
      diskRows + '</tbody></table>' +
      '<div class="summary">' + t('overview.network_ifaces') + '</div>' +
      '<table><thead><tr><th>Interface</th><th>RX</th><th>TX</th><th>RX pkts</th><th>TX pkts</th></tr></thead><tbody>' +
      netRows + '</tbody></table>' +
      '<div class="summary">' + t('overview.env_vars', {n: envKeys.length}) +
      ' <input class="ini-search" data-env-search="1" placeholder="' + t('overview.env_filter') + '" value="' + esc(envFilter) + '"></div>' +
      '<table><thead><tr><th>' + t('common.name') + '</th><th>' + t('common.value') + '</th></tr></thead><tbody>' +
      envRows + '</tbody></table>';
  }

  function renderRuntimes(data) {
    if (data.error) return '<div class="summary">' + esc(data.error) + '</div>';
    runtimesData = data;
    var needle = runtimesFilter.toLowerCase();
    var items = (data.items || []).filter(function (it) {
      return !needle || String(it.label).toLowerCase().indexOf(needle) >= 0 ||
        String(it.version || '').toLowerCase().indexOf(needle) >= 0 ||
        String(it.path || '').toLowerCase().indexOf(needle) >= 0;
    });
    var cards = items.map(function (it) {
      var tools = (it.tools || []).map(function (tool) {
        return '<div>' + esc(tool.name) + ': ' + (tool.installed ? esc(tool.version || 'installed') : 'not installed') +
          (tool.path ? ' <span class="path">(' + esc(tool.path) + ')</span>' : '') + '</div>';
      }).join('');
      var env = (it.env || []).map(function (e) {
        return '<div><code>' + esc(e.name) + '=' + esc(e.value) + '</code></div>';
      }).join('');
      return '<div class="overview-card runtime-card">' +
        '<span class="overview-title">' + icon(LANG_ICONS[it.id] || 'code') + esc(it.label) + '</span>' +
        '<span class="overview-value">' + esc(it.version || '-') + '</span>' +
        '<div class="path" title="' + esc(it.path || '') + '">' + esc(it.path || 'not found') + '</div>' +
        (tools ? '<div class="runtime-extra">' + tools + '</div>' : '') +
        (env ? '<div class="runtime-extra">' + env + '</div>' : '') +
        '</div>';
    }).join('');
    return '<div class="list-toolbar"><div class="summary">' +
      t('runtimes.summary', {n: data.total || (data.items || []).length}) + '</div>' +
      listSearchBox(runtimesFilter, t('runtimes.filter'), 'data-runtimes-search="1"') + '</div>' +
      (cards ? '<div class="overview-grid">' + cards + '</div>' : emptyState(t('empty.no_runtime'), 'code'));
  }

  function renderPhpList(data) {
    phpListData = data;
    installs = data.items || [];
    var found = false;
    for (var i = 0; i < installs.length; i++) {
      if (installs[i].path === selectedPath) { found = true; break; }
    }
    if (!found && selectedPath) {
      showActionError(t('php.missing'));
      selectedPath = '';
    }
    if (!installs.length) {
      updateSelector();
      return emptyState(t('php.none'), 'php') + btn('refresh', t('php.rescan'), ' data-php-rescan="1"');
    }
    if (!found) selectInstall(installs[0].path);
    else updateSelector();
    var needle = phpListFilter.toLowerCase();
    var items = installs.slice().sort(function (a, b) {
      return (b.version_id || 0) - (a.version_id || 0) || a.name.localeCompare(b.name);
    }).filter(function (it) {
      return !needle || String(it.version).toLowerCase().indexOf(needle) >= 0 ||
        String(it.name).toLowerCase().indexOf(needle) >= 0 ||
        String(it.path).toLowerCase().indexOf(needle) >= 0 ||
        String(it.source_label || '').toLowerCase().indexOf(needle) >= 0;
    });
    var rows = items.map(function (it) {
      var traits = badge(it.zts, 'ZTS') + badge(it.debug, 'DEBUG', 'info') +
                   badge(it.asan, 'ASAN') + badge(it.embed, 'EMBED');
      return '<tr class="clickable-row" data-path="' + esc(it.path) + '">' +
        '<td><strong>' + esc(it.version) + '</strong><br><span class="path">' + esc(it.name) + '</span></td>' +
        '<td class="path" title="' + esc(it.path) + '">' + esc(it.path) + '</td>' +
        '<td>' + traits + '</td>' +
        '<td>' + esc(it.source_label) + (it.managed === false ? ' · ' + t('config.readonly') : '') + '</td>' +
        '<td class="num">' + it.extension_count + '</td>' +
        '<td class="action">' + btn('fileinfo', t('common.details'), ' data-php-detail="' + esc(it.path) + '"') + '</td>' +
        '</tr>';
    }).join('');
    return '<div class="list-toolbar"><div class="summary">' +
      t('phplist.summary', {n: installs.length}) + '</div>' +
      listSearchBox(phpListFilter, t('phplist.filter'), 'data-php-list-search="1"') + '</div>' +
      (rows ? '<table><thead><tr>' +
        '<th>Version</th><th>' + t('common.path') + '</th><th>Env</th><th>Alias</th><th>Extensions</th><th>' + t('common.action') + '</th>' +
        '</tr></thead><tbody>' + rows + '</tbody></table>'
        : emptyState(t('empty.no_php'), 'php'));
  }

  function renderExtensions(data) {
    if (data.error) return '<div class="summary">' + esc(data.error) + '</div>';
    extensionsData = data;
    var needle = extensionsFilter.toLowerCase();
    var items = (data.items || []).slice().sort(function (a, b) {
      return a.name.localeCompare(b.name);
    }).filter(function (it) {
      return !needle || String(it.name).toLowerCase().indexOf(needle) >= 0 ||
        String(it.source || '').toLowerCase().indexOf(needle) >= 0;
    });
    var rows = items.map(function (it) {
      var on = it.state === 'enabled';
      return '<tr>' +
        '<td><button class="link-btn" data-ext-detail="' + esc(it.name) + '">' +
          icon('extend') + '<strong>' + esc(it.name) + '</strong></button></td>' +
        '<td>' + badge(on, on ? t('common.enabled') : t('common.disabled'), on ? 'on' : 'info') + '</td>' +
        '<td>' + (it.zend ? 'zend_extension' : 'extension') + '</td>' +
        '<td class="path" title="' + esc(it.source) + '">' + esc(it.source || '-') + '</td>' +
        '<td>' + (it.ambiguous ? t('config.duplicate') : !it.writable || data.managed === false
          ? t('config.readonly') : btn(on ? 'stop' : 'play', on ? t('common.disable') : t('common.enable'),
          ' data-ext="' + esc(it.name) + '" data-enable="' + (!on) + '"')) + '</td>' +
        '</tr>';
    }).join('');
    return configNotice(data, 'php') + '<div class="list-toolbar"><div class="summary">' + esc(data.install || '') + ' ' + esc(data.version || '') +
      t('ext.summary', {n: items.length, t: (data.items || []).length}) + esc(data.ini_path || '-') + '</div>' +
      listSearchBox(extensionsFilter, t('ext.filter'), 'data-extensions-search="1"') + '</div>' +
      (rows ? '<table><thead><tr>' +
        '<th>Extension</th><th>' + t('common.state') + '</th><th>' + t('common.directive') + '</th><th>' + t('common.source') + '</th><th>' + t('common.action') + '</th>' +
        '</tr></thead><tbody>' + rows + '</tbody></table>'
        : emptyState(t('empty.no_ext'), 'extend'));
  }

  function renderExtensionDetail(data) {
    var rows = Object.keys(data.details || {}).map(function (k) {
      return '<tr><th>' + esc(k) + '</th><td>' + esc(data.details[k]) + '</td></tr>';
    }).join('');
    return '<div class="summary">' + esc(data.install || '') + ' ' + esc(data.version || '') +
      ' · <strong>' + esc(data.name) + '</strong> · php --ri ' + esc(data.name) +
      ' ' + btn('back', t('ext.back'), ' data-ext-back="1"') + '</div>' +
      (rows ? '<table class="detail">' + rows + '</table>' : '') +
      '<pre class="raw-output">' + esc(data.raw || t('ext.raw')) + '</pre>';
  }

  function renderDetail(data) {
    if (data.error) return '<div class="summary">' + esc(data.error) + '</div>';
    var fields = [
      ['Name', data.name], ['Version', data.version], ['Path', data.path],
      ['PHP Binary', data.php_binary], ['Extension Dir', data.extension_dir],
      ['Extensions', data.extension_count], ['php.ini', data.ini_path],
      ['SAPI Binaries', (data.sapis || []).join(', ')],
      ['ZTS', data.zts], ['Debug', data.debug], ['Embed', data.embed], ['ASAN', data.asan],
      ['Configure Options', data.configure_options]
    ];
    var rows = fields.map(function (f) {
      return '<tr><th>' + esc(f[0]) + '</th><td>' + esc(String(f[1] === undefined || f[1] === null ? '' : f[1])) + '</td></tr>';
    }).join('');
    return '<table class="detail">' + rows + '</table>';
  }

  function configNotice(data, scope) {
    if (data.managed === false) return '<div class="summary">' + t('config.system') + '</div>';
    if (!lastEdit || lastEdit.path !== data.install_path || lastEdit.scope !== scope) return '';
    return '<div class="summary">' + esc(lastEdit.file) + ' ' +
      btn('goback', t('config.undo'), ' data-config-undo="1"') + '</div>';
  }

  function directiveId(it) { return it.source + ':' + it.line; }

  function configRow(it, mode, editing, managed) {
    var id = directiveId(it);
    var attr = ' data-' + mode + '-';
    var edit = managed && it.writable && editing === id;
    var value = edit ? '<input class="ini-input"' + attr + 'input="1" value="' + esc(it.value) + '">'
      : '<code>' + esc(it.value) + '</code>';
    var action = !managed || !it.writable ? t('config.readonly') : edit
      ? btn('save', t('common.save'), attr + 'save="' + esc(id) + '"') + ' ' +
        btn('close', t('common.cancel'), attr + 'cancel="1"')
      : btn('edit', t('common.edit'), attr + 'edit="' + esc(id) + '"');
    return '<tr><td>' + (it.section ? '<span class="path">[' + esc(it.section) + ']</span><br>' : '') +
      '<strong>' + esc(it.key) + '</strong></td><td>' + value + '</td><td>' +
      badge(it.active, it.active ? t('common.active') : t('common.commented'), it.active ? 'on' : 'info') +
      '</td><td class="path" title="' + esc(it.source) + '">' + esc(it.source.split(/[\\/]/).pop()) +
      ':' + it.line + '</td><td class="action">' + action + '</td></tr>';
  }

  function renderPhpIni(data) {
    if (data.error) return '<div class="summary">' + esc(data.error) + '</div>';
    if (!data.items || !data.items.length) return emptyState(t('config.empty'), 'config');
    var items = data.items.filter(function (it) {
      if (!iniFilter) return true;
      var needle = iniFilter.toLowerCase();
      return it.key.toLowerCase().indexOf(needle) >= 0 || String(it.value).toLowerCase().indexOf(needle) >= 0;
    }).sort(function (a, b) {
      return a.key.localeCompare(b.key);
    });
    var rows = items.map(function (it) {
      return configRow(it, 'ini', iniEditing, data.managed !== false);
    }).join('');
    return configNotice(data, 'php') + '<div class="summary">' + esc(data.install || '') + ' ' + esc(data.version || '') +
      t('ini.summary', {n: items.length}) + esc(data.ini_path || '-') +
      ' <input class="ini-search" data-ini-search="1" placeholder="' + t('ini.filter') + '" value="' + esc(iniFilter) + '"></div>' +
      '<table><thead><tr>' +
      '<th>' + t('common.directive') + '</th><th>' + t('common.value') + '</th><th>' + t('common.state') + '</th><th>' + t('common.source') + '</th><th>' + t('common.action') + '</th>' +
      '</tr></thead><tbody>' + rows + '</tbody></table>';
  }

  function renderFpm(data) {
    if (data.error) return '<div class="summary">' + esc(data.error) + '</div>';
    var target = ' data-fpm-path="' + esc(data.install_path || '') + '"';
    var controls = '';
    if (data.ambiguous) {
      controls = esc(t('fpm.ambiguous'));
    } else if (data.managed !== false && data.fpm_binary && data.conf_path && data.install_path) {
      controls = data.running
        ? btn('stop', t('common.stop'), target + ' data-fpm-stop="' + data.master_pid + '"')
        : btn('play', t('common.start'), target + ' data-fpm-start="1"');
    }
    var summary = '<div class="summary">' + esc(data.install || '') + ' ' + esc(data.version || '') +
      ' · ' + badge(data.running, data.running ? t('common.running') : t('common.stopped'), data.running ? 'on' : 'info') +
      (data.master_pid ? ' · ' + t('common.master_pid') + ' ' + data.master_pid : '') +
      ' · ' + esc(data.fpm_binary || t('fpm.no_binary')) +
      (controls ? ' ' + controls : '') +
      ' ' + btn('log', t('fpm.view_logs'), ' data-open-logs="fpm"') + '</div>';
    var fields = [
      ['FPM Binary', data.fpm_binary], ['php-fpm.conf', data.conf_path],
      ['Pool Conf', data.pool_conf_path], ['Running', data.running ? t('common.yes') : t('common.no')],
      [t('common.master_pid'), data.master_pid], ['Master Command', data.master_cmd],
      [t('common.config_test'), data.config_test]
    ];
    var detailRows = fields.map(function (f) {
      return '<tr><th>' + esc(f[0]) + '</th><td>' +
        esc(String(f[1] === undefined || f[1] === null || f[1] === '' ? '-' : f[1])) + '</td></tr>';
    }).join('');
    var installRows = (data.installs || []).filter(function (it) { return it.fpm_binary; }).map(function (it) {
      return '<tr>' +
        '<td><strong>' + esc(it.name) + '</strong></td>' +
        '<td>' + esc(it.version) + '</td>' +
        '<td>' + badge(it.running, it.running ? 'Running' : 'Stopped', it.running ? 'on' : 'info') + '</td>' +
        '<td>' + (it.master_pid || '-') + '</td>' +
        '<td class="path" title="' + esc(it.fpm_binary) + '">' + esc(it.fpm_binary) + '</td>' +
        '</tr>';
    }).join('');
    fpmData = data;
    var cfgItems = (data.config_items || []).filter(function (it) {
      if (!fpmFilter) return true;
      var needle = fpmFilter.toLowerCase();
      return it.key.toLowerCase().indexOf(needle) >= 0 || String(it.value).toLowerCase().indexOf(needle) >= 0;
    }).sort(function (a, b) { return a.key.localeCompare(b.key); });
    var cfgRows = cfgItems.map(function (it) {
      return configRow(it, 'fpm', fpmEditing, data.managed !== false);
    }).join('');
    var cfgSection = data.config_items
      ? '<div class="summary">' + t('fpm.cfg', {n: cfgItems.length}) +
        ' <input class="ini-search" data-fpm-search="1" placeholder="' + t('ini.filter') + '" value="' + esc(fpmFilter) + '"></div>' +
        '<table><thead><tr><th>' + t('common.directive') + '</th><th>' + t('common.value') + '</th><th>' + t('common.state') + '</th><th>' + t('common.source') + '</th><th>' + t('common.action') + '</th></tr></thead><tbody>' +
        cfgRows + '</tbody></table>'
      : '';
    return configNotice(data, 'fpm') + summary + '<table class="detail">' + detailRows + '</table>' +
      '<div class="summary">' + t('fpm.installs') + '</div>' +
      '<table><thead><tr><th>Install</th><th>PHP</th><th>' + t('common.state') + '</th><th>' + t('common.master_pid') + '</th><th>' + t('common.binary') + '</th></tr></thead><tbody>' +
      installRows + '</tbody></table>' + cfgSection;
  }

  function renderNginx(data) {
    if (data.error) return '<div class="summary">' + esc(data.error) + '</div>';
    var summary = '<div class="summary">Nginx · ' +
      badge(data.running, data.running ? t('common.running') : t('common.stopped'), data.running ? 'on' : 'info') +
      (data.master_pid ? ' · ' + t('common.master_pid') + ' ' + data.master_pid : '') +
      ' ' + btn('log', t('nginx.view_logs'), ' data-open-logs="nginx"') + '</div>';
    var fields = [
      [t('common.binary'), data.binary], ['nginx.conf', data.conf_path],
      ['Running', data.running ? t('common.yes') : t('common.no')],
      [t('common.master_pid'), data.master_pid], ['Master Command', data.master_cmd],
      [t('common.config_test'), data.config_test]
    ];
    var rows = fields.map(function (f) {
      return '<tr><th>' + esc(f[0]) + '</th><td>' +
        esc(String(f[1] === undefined || f[1] === null || f[1] === '' ? '-' : f[1])) + '</td></tr>';
    }).join('');
    return summary + '<table class="detail">' + rows + '</table>' +
      '<div class="summary">' + t('nginx.note') + '</div>';
  }

  function renderLogs(data) {
    if (data.error) return '<div class="summary">' + esc(data.error) + '</div>';
    var cats = [['', t('logs.all'), 'log'], ['nginx', 'Nginx', 'nginx'], ['fpm', 'PHP-FPM', 'php-icon'], ['php', 'PHP', 'php']];
    var catBtns = cats.map(function (c) {
      return '<button class="mini-btn log-cat' + (logCategory === c[0] ? ' active' : '') +
        '" data-log-cat="' + c[0] + '">' + icon(c[2]) + c[1] + '</button>';
    }).join(' ');
    var sources = (data.sources || []).filter(function (it) {
      return !logCategory || it.category === logCategory;
    });
    var sourceBtns = sources.map(function (it) {
      var active = it.path === data.selected;
      return '<button class="log-source' + (active ? ' active' : '') + '" data-log-source="' + esc(it.path) + '">' +
        '<strong>' + icon('log', 'table-icon') + esc(it.label) + '</strong>' +
        '<span class="log-cat-tag">' + esc(String(it.category || 'php').toUpperCase()) + '</span>' +
        (it.exists ? '' : ' <span class="log-missing">' + t('logs.missing') + '</span>') +
        '<span class="log-path" title="' + esc(it.path) + '">' + esc(it.path) + '</span></button>';
    }).join('') || '<span class="log-missing">' + t('empty.no_log') + '</span>';
    var linesOpts = [100, 200, 500, 1000].map(function (n) {
      return '<option value="' + n + '"' + (Number(data.lines) === n ? ' selected' : '') + '>' + t('common.lines', {n: n}) + '</option>';
    }).join('');
    var nginxInfo = data.nginx
      ? ' · Nginx ' + (data.nginx.running ? t('common.running') : t('common.stopped')) +
        (data.nginx.conf_path ? ' (' + esc(data.nginx.conf_path) + ')' : '')
      : '';
    var rawLines = String(data.content || '').split('\n');
    var needle = logFilter.toLowerCase();
    var shown = needle
      ? rawLines.filter(function (line) { return line.toLowerCase().indexOf(needle) >= 0; })
      : rawLines;
    var counter = needle ? t('logs.matched', {a: shown.length, b: rawLines.length}) : '';
    return '<div class="summary">' + esc(data.install || '') + ' ' + esc(data.version || '') + nginxInfo +
      t('logs.current') + esc(data.selected || t('logs.none')) + counter +
      ' <select class="log-lines" data-log-lines="1">' + linesOpts + '</select>' +
      ' ' + btn('icon_refresh', t('common.refresh'), ' data-log-refresh="1"') +
      ' <input class="log-filter" data-log-filter="1" placeholder="' + t('logs.filter') + '" value="' + esc(logFilter) + '">' +
      ' <span style="margin-left:10px">' + catBtns + '</span></div>' +
      '<div class="log-toolbar">' + sourceBtns + '</div>' +
      '<pre class="log-output">' + esc(shown.join('\n') || (needle ? t('empty.no_match_line') : t('empty.empty_log'))) + '</pre>';
  }

  function renderDocker(data) {
    if (data.error) return '<div class="summary">' + esc(data.error) + '</div>';
    dockerData = data;
    var containers = data.containers || [];
    var images = data.images || [];
    var running = containers.filter(function (it) { return it.state === 'running'; }).length;
    var tabs = '<div class="summary">' +
      badge(data.available, data.available ? 'Docker ' + esc(data.version || '') : t('docker.not_installed'), data.available ? 'on' : 'info') +
      t('docker.summary', {c: containers.length, r: running, i: images.length}) +
      ' ' + btn('podman', t('docker.containers'), ' data-docker-view="containers"', dockerView === 'containers' ? 'active' : '') +
      ' ' + btn('module-icon', t('docker.images'), ' data-docker-view="images"', dockerView === 'images' ? 'active' : '') +
      (data.error ? '<br>' + esc(data.error) : '') + '</div>';
    if (dockerView === 'logs') {
      var opts = [50, 100, 200, 500, 1000].map(function (n) {
        return '<option value="' + n + '"' + (Number(dockerLogLines) === n ? ' selected' : '') + '>' + t('common.lines', {n: n}) + '</option>';
      }).join('');
      var rawLines = String(dockerLogsContent || '').split('\n');
      var needle = dockerLogFilter.toLowerCase();
      var shown = needle
        ? rawLines.filter(function (line) { return line.toLowerCase().indexOf(needle) >= 0; })
        : rawLines;
      var counter = needle ? t('logs.matched', {a: shown.length, b: rawLines.length}) : '';
      return tabs + '<div class="summary">' + t('docker.container_logs') + '<strong>' + esc(dockerLogsTarget) + '</strong>' + counter +
        ' <select class="log-lines" data-docker-log-lines="1">' + opts + '</select>' +
        ' ' + btn('icon_refresh', t('common.refresh'), ' data-docker-logs-refresh="1"') +
        ' <input class="log-filter" data-docker-log-filter="1" placeholder="' + t('docker.log_filter') + '" value="' + esc(dockerLogFilter) + '"></div>' +
        '<pre class="log-output">' + esc(shown.join('\n') || t('empty.no_log_output')) + '</pre>';
    }
    if (dockerView === 'images') {
      var pruneBtns = '<div class="summary">' +
        btn('trash', dockerPruneConfirm === 'dangling' ? t('docker.confirm_dangling') : t('docker.prune_dangling'),
          ' data-docker-prune="dangling"', dockerPruneConfirm === 'dangling' ? 'active danger' : 'danger') + ' ' +
        btn('trash', dockerPruneConfirm === 'unused' ? t('docker.confirm_unused') : t('docker.prune_unused'),
          ' data-docker-prune="unused"', dockerPruneConfirm === 'unused' ? 'active danger' : 'danger') +
        ' <span class="log-missing">' + t('docker.prune_note') + '</span></div>';
      var imgRows = images.map(function (it) {
        var ref = it.repository !== '<none>' && it.tag !== '<none>'
          ? it.repository + ':' + it.tag : it.id;
        return '<tr><td><strong>' + esc(it.repository) + '</strong></td>' +
          '<td>' + esc(it.tag) + '</td><td><code>' + esc(it.id) + '</code></td>' +
          '<td>' + esc(it.size) + '</td>' +
          '<td class="action">' + btn('trash', t('common.remove'), ' data-docker-image-remove="' + esc(ref) + '"', 'danger') + '</td></tr>';
      }).join('') || '<tr><td colspan="5">' + t('empty.no_image') + '</td></tr>';
      return tabs + pruneBtns +
        '<table><thead><tr><th>Repository</th><th>Tag</th><th>Image ID</th><th>' + t('common.size') + '</th><th>' + t('common.action') + '</th></tr></thead><tbody>' +
        imgRows + '</tbody></table>';
    }
    var rows = containers.map(function (it) {
      var targetAttr = ' data-target="' + esc(it.name) + '"';
      var ctl = (it.state === 'running'
        ? btn('stop', t('common.stop'), ' data-docker-ctrl="stop"' + targetAttr) + ' ' +
          btn('icon_refresh', t('common.restart'), ' data-docker-ctrl="restart"' + targetAttr)
        : btn('play', t('common.start'), ' data-docker-ctrl="start"' + targetAttr)) +
        ' ' + btn('log', t('common.logs'), ' data-docker-logs="' + esc(it.name) + '"');
      return '<tr><td><strong>' + esc(it.name) + '</strong><br><code>' + esc(it.id) + '</code></td>' +
        '<td>' + esc(it.image) + '</td>' +
        '<td>' + badge(it.state === 'running', esc(it.status), it.state === 'running' ? 'on' : 'info') + '</td>' +
        '<td class="path">' + esc(it.ports || '-') + '</td>' +
        '<td class="action">' + ctl + '</td></tr>';
    }).join('') || '<tr><td colspan="5">' + t('empty.no_container') + '</td></tr>';
    return tabs + '<table><thead><tr><th>' + t('common.container') + '</th><th>' + t('common.image') + '</th><th>' + t('common.status') + '</th><th>' + t('common.ports') + '</th><th>' + t('common.action') + '</th></tr></thead><tbody>' +
      rows + '</tbody></table>';
  }

  function renderSystemd(data) {
    if (data.error) return '<div class="summary">' + esc(data.error) + '</div>';
    systemdData = data;
    var counts = data.counts || {};
    var all = (systemdScope === 'user' ? (data.user_units || []) : (data.units || []));
    var needle = systemdFilter.toLowerCase();
    var items = all.filter(function (it) {
      if (!needle) return true;
      return it.unit.toLowerCase().indexOf(needle) >= 0 ||
        String(it.description || '').toLowerCase().indexOf(needle) >= 0;
    });
    var shown = items.slice(0, 200);
    var isLaunchd = data.manager === 'launchd';
    var isWindows = data.manager === 'windows';
    var summary = '<div class="summary">' +
      badge(data.available, isWindows ? t('nav.windows_services') : (isLaunchd ? t('systemd.launchd_ro') : (data.available ? 'Systemd' : t('systemd.unavailable'))), data.available ? 'on' : 'info') +
      t('systemd.summary', {t: counts.total || 0, r: counts.running || 0, f: counts.failed || 0}) +
      (isWindows ? '' : t('systemd.user', {n: counts.user || 0})) +
      (isLaunchd
        ? t('systemd.mac_note')
        : (isWindows
          ? (data.can_admin ? '' : t('systemd.win_ro'))
          : (data.can_admin ? '' : t('systemd.sudo_ro')))) +
      ' ' + btn('host', t('common.system'), ' data-systemd-scope="system"', systemdScope === 'system' ? 'active' : '') +
      (isWindows ? '' : ' ' + btn('tool', t('common.user'), ' data-systemd-scope="user"', systemdScope === 'user' ? 'active' : '')) +
      ' <input class="ini-search" data-systemd-search="1" placeholder="' + t('systemd.filter') + '" value="' + esc(systemdFilter) + '"></div>';
    if (systemdScope === 'user' && data.user_error) {
      return summary + '<div class="summary">' + esc(data.user_error) + '</div>';
    }
    var rows = shown.map(function (it) {
      var active = it.sub === 'running' || it.active === 'active';
      var unitAttrs = ' data-unit="' + esc(it.unit) + '" data-scope="' + esc(it.scope) + '"';
      var ctl = isLaunchd ? '' : ((active
        ? btn('stop', t('common.stop'), ' data-service-ctrl="stop"' + unitAttrs) + ' '
        : btn('play', t('common.start'), ' data-service-ctrl="start"' + unitAttrs) + ' ') +
        btn('icon_refresh', t('common.restart'), ' data-service-ctrl="restart"' + unitAttrs));
      return '<tr><td><strong>' + esc(it.unit) + '</strong></td>' +
        '<td>' + badge(active, esc(it.active + ' / ' + it.sub), active ? 'on' : 'info') + '</td>' +
        '<td>' + esc(it.load) + '</td>' +
        '<td>' + esc(it.description) + '</td>' +
        '<td class="action">' + ctl + '</td></tr>';
    }).join('') || '<tr><td colspan="5">' + t('empty.no_service') + '</td></tr>';
    var note = items.length > shown.length ? '<div class="summary">' + t('systemd.limit', {a: shown.length, b: items.length}) + '</div>' : '';
    return summary + '<table><thead><tr><th>' + t('common.unit') + '</th><th>' + t('common.state') + '</th><th>' + t('common.load') + '</th><th>' + t('common.description') + '</th><th>' + t('common.action') + '</th></tr></thead><tbody>' +
      rows + '</tbody></table>' + note;
  }

  function renderApt(data) {
    if (data.error) return '<div class="summary">' + esc(data.error) + '</div>';
    aptData = data;
    var isBrew = data.manager === 'brew';
    var isWinget = data.manager === 'winget';
    var tabs = '<div class="summary">' +
      badge(data.available, isBrew
        ? (data.available ? t('apt.brew_ok') : t('apt.brew_no'))
        : (isWinget
          ? (data.available ? t('apt.winget_ok') : t('apt.winget_no'))
          : (data.available ? t('apt.apt_ok') : t('apt.apt_no'))), data.available ? 'on' : 'info') +
      t('apt.summary', {n: data.installed_total || 0, l: (data.packages || []).length}) +
      t('apt.upgradable_count', {n: (data.upgradable || []).length}) +
      (isBrew || isWinget || data.can_admin ? '' : t('apt.ro')) +
      ' ' + btn('module-icon', t('apt.installed'), ' data-apt-view="installed"', aptView === 'installed' ? 'active' : '') +
      ' ' + btn('Download', t('apt.upgradable'), ' data-apt-view="upgradable"', aptView === 'upgradable' ? 'active' : '') +
      ' ' + btn('tool', t('common.search'), ' data-apt-view="search"', aptView === 'search' ? 'active' : '') + '</div>';
    if (aptView === 'upgradable') {
      var upRows = (data.upgradable || []).map(function (it) {
        return '<tr><td><strong>' + esc(it.name) + '</strong></td>' +
          '<td>' + esc(it.installed || '-') + '</td>' +
          '<td>' + esc(it.candidate) + '</td>' +
          '<td>' + btn('Download', t('common.upgrade'), ' data-apt-ctrl="install" data-package="' + esc(it.name) + '"') + '</td></tr>';
      }).join('') || '<tr><td colspan="4">' + t('empty.no_upgradable') + '</td></tr>';
      return tabs + '<div class="summary">' +
        btn('icon_refresh', isWinget ? 'winget source update' : (isBrew ? 'brew update' : 'apt update'), ' data-apt-ctrl="update"') + ' ' +
        btn('Download', isWinget ? 'winget upgrade --all' : (isBrew ? 'brew upgrade' : 'apt upgrade -y'), ' data-apt-ctrl="upgrade"') + '</div>' +
        '<table><thead><tr><th>' + t('common.package') + '</th><th>' + t('common.installed') + '</th><th>' + t('common.candidate') + '</th><th>' + t('common.action') + '</th></tr></thead><tbody>' +
        upRows + '</tbody></table>';
    }
    if (aptView === 'search') {
      var searchRows = (aptSearchResults || []).map(function (it) {
        return '<tr><td><strong>' + esc(it.name) + '</strong></td>' +
          '<td>' + esc(it.description) + '</td>' +
          '<td class="action">' + btn('Download', t('common.install'), ' data-apt-ctrl="install" data-package="' +
          esc(it.name) + '"') + '</td></tr>';
      }).join('') || '<tr><td colspan="3">' + t('empty.search_hint') + '</td></tr>';
      return tabs + '<div class="summary">' +
        '<input class="ini-search" data-apt-query="1" placeholder="' + t('apt.query') + '" value="' + esc(aptQuery) + '">' +
        ' ' + btn('tool', t('common.search'), ' data-apt-do-search="1"') + '</div>' +
        '<table><thead><tr><th>' + t('common.package') + '</th><th>' + t('common.description') + '</th><th>' + t('common.action') + '</th></tr></thead><tbody>' +
        searchRows + '</tbody></table>';
    }
    var needle = aptFilter.toLowerCase();
    var pkgs = (data.packages || []).filter(function (it) {
      if (!needle) return true;
      return it.name.toLowerCase().indexOf(needle) >= 0 ||
        String(it.description || '').toLowerCase().indexOf(needle) >= 0;
    });
    var pkgRows = pkgs.slice(0, 300).map(function (it) {
      return '<tr><td><strong>' + esc(it.name) + '</strong></td>' +
        '<td>' + esc(it.version) + '</td>' +
        '<td>' + esc(it.description) + '</td>' +
        '<td class="action">' + btn('trash', t('common.remove'), ' data-apt-ctrl="remove" data-package="' +
        esc(it.name) + '"', 'danger') + '</td></tr>';
    }).join('') || '<tr><td colspan="4">' + t('empty.no_package') + '</td></tr>';
    return tabs + '<div class="summary"><input class="ini-search" data-apt-filter="1" placeholder="' + t('apt.installed_filter') + '" value="' +
      esc(aptFilter) + '"></div>' +
      '<table><thead><tr><th>' + t('common.package') + '</th><th>' + t('common.version') + '</th><th>' + t('common.description') + '</th><th>' + t('common.action') + '</th></tr></thead><tbody>' +
      pkgRows + '</tbody></table>';
  }

  function dbStatusBadge(status) {
    if (status === 'connected') return badge(true, 'Connected', 'on');
    if (status === 'auth_required') return badge(false, 'Auth Required', 'info');
    if (status === 'port_only') return badge(false, 'Port Only', 'info');
    return badge(false, 'Client Only', 'info');
  }

  function renderRedisPanel() {
    var metrics = (dbRedisInfo && dbRedisInfo.metrics) || {};
    var metricRows = Object.keys(metrics).sort().map(function (k) {
      return '<tr><th>' + esc(k) + '</th><td>' + esc(metrics[k]) + '</td></tr>';
    }).join('');
    var keys = (dbRedisKeys && dbRedisKeys.items) || [];
    var keyBtns = keys.map(function (k) {
      return '<button class="log-source" data-db-redis-key="' + esc(k) + '">' + esc(k) + '</button>';
    }).join('') || '<span class="log-missing">' + t('empty.no_redis_key') + '</span>';
    var dbsize = dbRedisKeys && dbRedisKeys.dbsize ? ' · DBSIZE ' + esc(dbRedisKeys.dbsize) : '';
    var valBlock = dbRedisValue
      ? '<div class="summary">Key: <strong>' + esc(dbRedisValue.key) + '</strong></div>' +
        '<pre class="raw-output">' + esc(dbRedisValue.value || '(empty)') + '</pre>'
      : '';
    return '<div class="summary">' + icon('redis', 'table-icon') + t('db.redis_manage') +
      btn('icon_refresh', t('common.refresh'), ' data-db-redis-refresh="1"') + ' ' +
      btn('trash', dbFlushConfirm === '1' ? t('db.confirm_flush') : 'FLUSHDB',
        ' data-db-redis-flush="1"', dbFlushConfirm === '1' ? 'active danger' : 'danger') + ' ' +
      '<input class="ini-search" data-db-redis-pattern="1" placeholder="' + t('db.keys_pattern') + '" value="' + esc(dbRedisPattern) + '">' +
      ' ' + btn('tool', t('db.query_keys'), ' data-db-redis-keys="1"') + '</div>' +
      (metricRows ? '<table class="detail">' + metricRows + '</table>' : '') +
      '<div class="summary">' + t('db.keys_count', {d: dbsize}) + '</div>' +
      '<div class="log-toolbar">' + keyBtns + '</div>' + valBlock;
  }

  function renderSqlitePanel() {
    var res = dbSqliteResult;
    var schemaBlock = res && res.ok
      ? '<div class="summary">' + t('db.schema', {t: esc((res.tables || []).join(', ') || t('db.empty_db'))}) + '</div>' +
        '<pre class="raw-output">' + esc(res.schema || t('db.no_schema')) + '</pre>'
      : '';
    return '<div class="summary">' + icon('fileinfo', 'table-icon') + t('db.sqlite') +
      ' <input class="ini-search" data-db-sqlite-path="1" placeholder="/path/to/app.db" value="' + esc(dbSqlitePath) + '">' +
      ' ' + btn('fileinfo', t('db.view_schema'), ' data-db-sqlite-inspect="1"') + '</div>' + schemaBlock;
  }

  function dbSqlEngine() {
    return dbTab === 'pgsql' ? 'postgres' : 'mysql';
  }

  function dbSqlPayload(engine) {
    var conn = dbSqlConn[engine];
    return {
      engine: engine,
      host: conn.host,
      port: conn.port,
      user: conn.user,
      password: conn.password,
      database: conn.database
    };
  }

  function renderMysqlSession() {
    var s = dbMysqlSession;
    if (!s.connected) return '';
    var dbOptions = (s.databases || []).map(function (name) {
      return '<option value="' + esc(name) + '"' + (name === s.database ? ' selected' : '') + '>' + esc(name) + '</option>';
    }).join('');
    var tableOptions = (s.tables || []).map(function (name) {
      return '<option value="' + esc(name) + '"' + (name === s.table ? ' selected' : '') + '>' + esc(name) + '</option>';
    }).join('');
    var html = '<div class="summary">' + badge(true, t('db.sql_connected', {v: s.version || '?'}), 'on') +
      '<select class="ini-search" data-db-sql-db-select="1">' + dbOptions + '</select>' +
      '<select class="ini-search" data-db-sql-table-select="1">' + tableOptions + '</select></div>';
    if (s.error) {
      html += '<div class="summary">' + esc(s.error) + '</div>';
    } else if ((s.columns || []).length > 0) {
      var head = '<tr>' + s.columns.map(function (c) { return '<th>' + esc(c) + '</th>'; }).join('') + '</tr>';
      var body = (s.rows || []).map(function (row) {
        return '<tr>' + s.columns.map(function (_, i) {
          return '<td>' + esc(row[i] === undefined ? '' : row[i]) + '</td>';
        }).join('') + '</tr>';
      }).join('');
      var page = Math.max(1, s.page || 1);
      var totalPages = Math.max(1, s.total_pages || 1);
      var atFirst = page <= 1;
      var atLast = !s.count_ok || page >= totalPages;
      var sizeOptions = [20, 50, 100, 200].map(function (n) {
        return '<option value="' + n + '"' + (n === s.page_size ? ' selected' : '') + '>' + n + '</option>';
      }).join('');
      var pager = '<div class="summary db-pager">' +
        btn('goback', t('db.page_first'), ' data-db-page="1"' + (atFirst ? ' disabled' : '')) +
        btn('back', t('db.page_prev'), ' data-db-page="' + (page - 1) + '"' + (atFirst ? ' disabled' : '')) +
        '<span>' + (s.count_ok ? t('db.page_info', {p: page, tp: totalPages, n: s.total || 0})
          : t('db.page_info_unknown', {p: page})) + '</span>' +
        btn('add', t('db.page_next'), ' data-db-page="' + (page + 1) + '"' + (atLast ? ' disabled' : '')) +
        btn('expand', t('db.page_last'), ' data-db-page="' + totalPages + '"' + (atLast ? ' disabled' : '')) +
        '<select class="ini-search" data-db-sql-page-size="1" title="' + t('db.page_size') + '">' +
        sizeOptions + '</select></div>';
      html += '<div class="summary">' + t('db.sql_rows', {t: s.table, n: s.row_count || 0}) + '</div>' +
        '<div class="table-scroll"><table><thead>' + head + '</thead><tbody>' + body + '</tbody></table></div>' +
        pager;
    } else {
      html += '<div class="summary">' + t('db.sql_no_rows') + '</div>';
    }
    return html;
  }

  function renderSqlPanel(items, engine) {
    if (!items.some(function (it) { return it.id === engine; })) return '';
    var conn = dbSqlConn[engine];
    var tables = dbSqlTablesByEngine[engine];
    var result = dbSqlResultByEngine[engine];
    var tableBtns = engine !== 'mysql' && tables && tables.ok
      ? (String(tables.output || '').split('\n').map(function (line) {
          var name = line.trim();
          if (!name || name.length > 64 || !/^[A-Za-z_][A-Za-z0-9_.]*$/.test(name)) return '';
          return '<button class="log-source" data-db-sql-table="' + esc(name) + '">' + esc(name) + '</button>';
        }).filter(Boolean).join('') || '<span class="log-missing">' + t('db.empty_db') + '</span>')
      : '';
    var resultBlock = result
      ? '<div class="summary">' + (result.ok ? t('db.sql_run') : t('db.sql_error')) + ': ' +
          esc(result.error || '') + '</div>' +
        '<pre class="raw-output">' + esc(result.output || '(empty)') + '</pre>'
      : '';
    var actions = engine === 'mysql'
      ? btn('save', t('db.sql_save_cred'), ' data-db-sql-save="1"') + ' ' +
        (dbMysqlSession.connected
          ? btn('stop', t('db.sql_disconnect'), ' data-db-sql-disconnect="1"')
          : btn('play', t('db.sql_connect_btn'), ' data-db-sql-connect="1"'))
      : btn('module-icon', t('db.sql_tables'), ' data-db-sql-tables="1"');
    return '<div class="summary">' + icon(engine === 'postgres' ? 'postgresql' : 'mysql', 'table-icon') + t('db.sql_connect') + '</div>' +
      '<div class="summary">' +
      '<input class="ini-search" data-db-sql-field="host" placeholder="127.0.0.1" value="' + esc(conn.host) + '"> ' +
      '<input class="ini-search" data-db-sql-field="port" placeholder="' + esc(engine === 'mysql' ? '3306' : '5432') + '" value="' + esc(conn.port) + '"> ' +
      '<input class="ini-search" data-db-sql-field="user" placeholder="' + t('db.sql_user') + '" value="' + esc(conn.user) + '"> ' +
      '<input class="ini-search" type="password" data-db-sql-field="password" placeholder="' + t('db.sql_password') + '" value="' + esc(conn.password) + '">' +
      (engine === 'mysql' ? '' :
        ' <input class="ini-search" data-db-sql-field="database" placeholder="' + t('db.sql_database') +
        '" value="' + esc(conn.database) + '">') +
      ' ' + actions + '</div>' +
      (engine === 'mysql' ? renderMysqlSession() : '') +
      (tableBtns ? '<div class="log-toolbar">' + tableBtns + '</div>' : '') +
      '<div class="summary"><textarea class="ini-search" rows="2" data-db-sql-text="1" placeholder="' +
        t('db.sql_placeholder') + '">' + esc(dbSqlTextByEngine[engine]) + '</textarea> ' +
      btn('tool', t('db.sql_run'), ' data-db-sql-run="1"') + '</div>' + resultBlock;
  }

  function renderProjectForm() {
    if (!projectFormOpen) return '';
    return '<div class="summary">' +
      '<input class="ini-search" data-project-name="1" placeholder="' + t('project.name') +
      '" value="' + esc(projectForm.name) + '">' +
      '<input class="ini-search" data-project-path="1" readonly placeholder="' + t('project.dir') +
      '" value="' + esc(projectForm.path) + '">' +
      btn('fileinfo', t('project.pick_dir'), ' data-project-pick-dir="1"') +
      btn('ok', t('project.confirm'), ' data-project-submit="1"') +
      btn('close', t('project.cancel'), ' data-project-add-cancel="1"') + '</div>';
  }

  function renderProjectBadges(it) {
    return (it.badges || []).map(function (b) {
      var title = esc(b.name) + (b.share ? ' ' + b.share + '%' : '');
      return '<span class="lang-logo" title="' + title + '">' +
        icon(b.icon || 'code', 'lang-logo-img') +
        '<span>' + esc(b.name) + '</span></span>';
    }).join('');
  }

  function projectPhp(it) {
    var binding = it.php_path || '';
    var found = installs.some(function (item) { return item.path === binding; });
    var options = '<option value="">' + t('project.unbound') + '</option>';
    if (binding && !found) options += '<option disabled selected>' + esc(binding) + '</option>';
    installs.forEach(function (item) {
      options += '<option value="' + esc(item.path) + '"' + (item.path === binding ? ' selected' : '') +
        '>' + esc(item.version + ' · ' + item.path) + '</option>';
    });
    return '<div class="summary"><label>' + t('project.php') +
      ' <select data-project-php="1">' + options + '</select></label> ' +
      btn('save', t('common.save'), ' data-project-bind="' + esc(it.path) + '"') + ' ' +
      (found ? btn('php', t('project.inspect'), ' data-project-inspect="' + esc(binding) + '"')
        : binding ? t('php.missing') : '') + '<br><span class="path">' + t('project.php_hint') + '</span></div>';
  }

  function renderProjectDetailPage(it) {
    if (!it) return emptyState(t('project.empty'), 'code');
    var languages = (it.languages || []).map(function (l) {
      return '<tr><td>' + esc(l.name) + '</td><td class="num">' + esc(l.files) +
        '</td><td>' + esc(l.share || 0) + '%</td></tr>';
    }).join('');
    var env = (it.environment || []).map(function (e) {
      return '<span class="badge info">' + esc(e.file) +
        (e.content ? ': ' + esc(e.content) : '') + '</span>';
    }).join('');
    var blocks = (it.dependencies || []).map(function (block) {
      var meta = (block.meta || {});
      var info = [];
      if (meta.name) info.push(esc(meta.name));
      if (meta.type) info.push(esc(meta.type));
      if (meta.lock_packages) info.push(t('project.dep_count', {n: meta.lock_packages}) + ' (lock)');
      if (meta.lock_file) info.push(esc(meta.lock_file));
      var envBadges = (block.env || []).map(function (e) {
        return '<span class="badge info">' + esc(e.key) + ': ' + esc(e.value) + '</span>';
      }).join('');
      var scriptBadges = (block.scripts || []).map(function (s) {
        return '<span class="badge">' + esc(s.name) + '</span>';
      }).join('');
      var rows = (block.items || []).slice(0, 60).map(function (d) {
        return '<tr><td>' + esc(d.name) + '</td><td>' + esc(d.version || '-') + '</td><td>' +
          (d.dev ? badge(false, t('project.dev'), 'info') : '') + '</td></tr>';
      }).join('');
      var more = (block.items || []).length > 60
        ? '<div class="summary">… ' + ((block.items).length - 60) + ' more</div>' : '';
      return '<div class="summary"><strong>' + esc(block.label) + '</strong> · <code>' +
        esc(block.file) + '</code>' + (info.length ? ' · ' + info.join(' · ') : '') + '</div>' +
        (envBadges || scriptBadges ? '<div class="summary">' + envBadges + ' ' + scriptBadges + '</div>' : '') +
        (rows ? '<table><thead><tr><th>' + t('common.name') + '</th><th>' +
          t('common.version') + '</th><th>' + t('common.state') + '</th></tr></thead><tbody>' +
          rows + '</tbody></table>' : '<div class="summary">' + t('project.no_deps') + '</div>') + more;
    }).join('');
    var safePath = esc(it.path);
    var isConfirm = projectRemoveConfirm === it.path;
    var toolbar = btn('goback', t('project.back'), ' data-project-back="1"') + ' ' +
      btn('code', t('project.open_vscode'),
        ' data-project-open="vscode" data-project-path="' + safePath + '"') + ' ' +
      btn('terminal', t('project.open_terminal'),
        ' data-project-open="terminal" data-project-path="' + safePath + '"') + ' ' +
      btn('fileinfo', t('project.open_explorer'),
        ' data-project-open="explorer" data-project-path="' + safePath + '"') + ' ' +
      btn('icon_refresh', t('project.refresh'), ' data-project-refresh="' + safePath + '"') + ' ' +
      btn('trash', isConfirm ? t('project.remove_confirm', {n: it.name}) : t('project.remove'),
        ' data-project-remove="' + safePath + '"' + (isConfirm ? ' class="danger"' : ''));
    return '<div class="summary">' + toolbar + '</div>' +
      '<div class="summary detail-header">' + (renderProjectBadges(it) || icon('code', 'table-icon')) +
      '<strong>' + esc(it.name) + '</strong> · <span class="path">' + safePath + '</span> · ' +
      t('project.stats', {n: (it.stats || {}).files_scanned || 0}) + '</div>' +
      projectPhp(it) + (languages ? '<table><thead><tr><th>' + t('project.languages') +
        '</th><th>' + t('project.files') + '</th><th>' + t('project.share') +
        '</th></tr></thead><tbody>' + languages + '</tbody></table>' : '') +
      (env ? '<div class="summary">' + t('project.env') + ': ' + env + '</div>' : '') +
      (blocks || '<div class="summary">' + t('project.no_deps') + '</div>');
  }

  function renderProjects(data) {
    if (data.error) return '<div class="summary">' + esc(data.error) + '</div>';
    projectsData = data;
    var list = data.projects || [];
    var rows = list.map(function (it) {
      var depCount = 0;
      (it.dependencies || []).forEach(function (d) { depCount += (d.items || []).length; });
      var isConfirm = projectRemoveConfirm === it.path;
      return '<tr>' +
        '<td><button class="link-btn" data-project-select="' + esc(it.path) + '">' +
          esc(it.name) + '</button></td>' +
        '<td>' + (renderProjectBadges(it) || '-') + '</td>' +
        '<td class="path" title="' + esc(it.path) + '">' + esc(it.path) + '</td>' +
        '<td>' + (it.manifests || []).map(function (m) {
          return '<span class="badge info">' + esc(m) + '</span>';
        }).join('') + (depCount ? ' <span class="badge">' + t('project.dep_count', {n: depCount}) + '</span>' : '') + '</td>' +
        '<td class="action">' +
          btn('eye', t('common.details'), ' data-project-select="' + esc(it.path) + '"') + ' ' +
          btn('icon_refresh', t('project.refresh'), ' data-project-refresh="' + esc(it.path) + '"') + ' ' +
          btn('trash', isConfirm ? t('project.remove_confirm', {n: it.name}) : t('project.remove'),
            ' data-project-remove="' + esc(it.path) + '"' + (isConfirm ? ' class="danger"' : '')) +
        '</td></tr>';
    }).join('');
    return '<div class="summary">' + icon('code', 'table-icon') + t('project.desc') +
      ' ' + btn('add', t('project.add'), ' data-project-add-open="1"') +
      ' ' + btn('icon_refresh', t('project.refresh'), ' data-project-refresh-all="1"') + '</div>' +
      renderProjectForm() +
      (rows ? '<table><thead><tr><th>' + t('common.name') + '</th><th>' + t('project.languages') +
        '</th><th>' + t('common.path') + '</th><th>' + t('project.deps') +
        '</th><th>' + t('common.action') + '</th></tr></thead><tbody>' + rows + '</tbody></table>'
        : emptyState(t('project.empty'), 'code'));
  }

  function renderSettings(data) {
    var enabled = !!(data.tray_enabled);
    return '<div class="summary">' + icon('config', 'table-icon') + t('settings.desc') + '</div>' +
      '<table class="detail"><tr><th>' + t('settings.tray') + '</th><td>' +
      badge(enabled, enabled ? t('common.enabled') : t('common.disabled'), enabled ? 'on' : 'info') +
      ' ' + btn('config', enabled ? t('settings.tray_disable') : t('settings.tray_enable'),
        ' data-settings-tray="' + (enabled ? '0' : '1') + '"') +
      '<br><span class="log-missing">' + t('settings.tray_hint') + '</span>' +
      '</td></tr></table>';
  }

  function renderDbTabs() {
    var tabs = [
      ['mysql', 'db.tab.mysql', 'mysql'],
      ['redis', 'db.tab.redis', 'redis'],
      ['pgsql', 'db.tab.pgsql', 'postgresql'],
      ['sqlite', 'db.tab.sqlite', 'fileinfo']
    ];
    return '<div class="sub-tabs visible">' + tabs.map(function (tab) {
      return '<button class="sub-tab' + (dbTab === tab[0] ? ' active' : '') +
        '" data-db-tab="' + tab[0] + '">' + icon(tab[2]) + t(tab[1]) + '</button>';
    }).join('') + '</div>';
  }

  var DB_TAB_IDS = {mysql: 'mysql', pgsql: 'postgres', redis: 'redis', sqlite: 'sqlite'};
  var DB_TAB_LABELS = {
    mysql: 'db.tab.mysql', pgsql: 'db.tab.pgsql',
    redis: 'db.tab.redis', sqlite: 'db.tab.sqlite'
  };

  function dbDeployBadge(it) {
    if (it.id !== 'mysql' && it.id !== 'redis') return '';
    if (it.deployment === 'container') {
      return badge(true, t('db.deploy_container') +
        (it.container_name ? ' · ' + esc(it.container_name) : ''), 'info');
    }
    return badge(true, t('db.deploy_host'), 'on');
  }

  function renderDatabases(data) {
    if (data.error) return '<div class="summary">' + esc(data.error) + '</div>';
    dbData = data;
    var wantedId = DB_TAB_IDS[dbTab];
    var items = (data.items || []).filter(function (it) {
      return it.id === wantedId;
    });
    var rows = items.map(function (it) {
      return '<tr><td><strong>' + icon(DB_ICONS[it.id] || 'fileinfo', 'table-icon') + esc(it.label) + '</strong>' +
        dbDeployBadge(it) + '</td>' +
        '<td>' + (it.client ? '<code>' + esc(it.client) + '</code>' : '-') + '</td>' +
        '<td>' + esc(it.client_version || '-') + '</td>' +
        '<td>' + (it.port ? esc(it.port) + (it.listening ? t('db.listening') : t('db.not_listening')) : t('db.local_file')) + '</td>' +
        '<td>' + dbStatusBadge(it.status) + '</td>' +
        '<td class="path" title="' + esc(it.detail || '') + '">' + esc(it.detail || '-') + '</td></tr>';
    }).join('') || '<tr><td colspan="6">' + t('empty.no_db') + '</td></tr>';
    var html = '<div class="summary">' + t('db.summary',
      {name: t(DB_TAB_LABELS[dbTab]), n: items.length}) + '</div>' +
      '<table><thead><tr><th>Database</th><th>Client</th><th>' + t('common.version') + '</th><th>Port</th><th>' + t('common.status') + '</th><th>Detail</th></tr></thead><tbody>' +
      rows + '</tbody></table>';
    if (dbTab === 'mysql') {
      html += renderSqlPanel(items, 'mysql');
    } else if (dbTab === 'pgsql') {
      html += renderSqlPanel(items, 'postgres');
    } else if (dbTab === 'redis') {
      html += items.some(function (it) { return it.listening; })
        ? renderRedisPanel()
        : '<div class="summary">' + t('db.redis_missing') + '</div>';
    } else if (dbTab === 'sqlite') {
      html += renderSqlitePanel();
    }
    return renderDbTabs() + html;
  }

  function cmdPayload(cmd) {
    var p = ['php_list', 'app_info', 'system_settings', 'projects', 'nginx_status', 'docker', 'systemd', 'apt', 'databases'].indexOf(cmd) >= 0 ? {} : payload();
    if (cmd === 'logs') {
      if (logSource) p.source = logSource;
      if (logCategory) p.category = logCategory;
      p.lines = logLines;
    }
    return p;
  }

  function render(data) {
    refreshSpin(false);
    iniData = data;
    if (current === 'app_info') panel.innerHTML = renderOverview(data);
    else if (current === 'system_settings') panel.innerHTML = renderSettings(data);
    else if (current === 'projects') panel.innerHTML = renderProjects(data);
    else if (current === 'php_list') panel.innerHTML = renderPhpList(data);
    else if (current === 'runtimes') panel.innerHTML = renderRuntimes(data);
    else if (current === 'extension_list') panel.innerHTML = renderExtensions(data);
    else if (current === 'php_detail') panel.innerHTML = renderDetail(data);
    else if (current === 'nginx_status') panel.innerHTML = renderNginx(data);
    else if (current === 'phpini_get') panel.innerHTML = renderPhpIni(data);
    else if (current === 'fpm_status') panel.innerHTML = renderFpm(data);
    else if (current === 'logs') panel.innerHTML = renderLogs(data);
    else if (current === 'docker') panel.innerHTML = renderDocker(data);
    else if (current === 'systemd') panel.innerHTML = renderSystemd(data);
    else if (current === 'apt') panel.innerHTML = renderApt(data);
    else if (current === 'databases') panel.innerHTML = renderDatabases(data);
    else panel.textContent = JSON.stringify(data, null, 2);
  }

  function load(cmd, force) {
    var version = ++pageVersion;
    iniEditing = fpmEditing = '';
    Object.keys(jobs).forEach(function (slot) {
      if (slot !== 'warmup' || cmd === 'app_info' || cmd === 'runtimes') abandonJob(slot);
    });
    current = cmd;
    syncInstallSelect(cmd);
    syncDetailTabs(cmd);
    refreshSpin(true);
    var p = cmdPayload(cmd);
    if (force) p.refresh = true;
    var kinds = {apt: 'package_inventory', systemd: 'service_inventory', docker: 'docker_inventory'};
    var kind = kinds[cmd] || cmd;
    var immediate = cmd === 'system_settings';
    if (!force && cmd === 'app_info' && overviewCache) {
      render(overviewCache);
      refreshSpin(true);
    } else {
      panel.innerHTML = renderLoadingState(asyncInventoryTitle(kind), t('loading.desc'),
        {skeleton: !!kinds[cmd], cancelable: !immediate});
    }
    function fail(err) {
      if (pageVersion !== version) return;
      refreshSpin(false);
      panel.innerHTML = renderLoadingState(t('loading.failed'), err.message, {error: true, retryCmd: cmd});
    }
    function ready(data) {
      if (pageVersion !== version) return;
      if (!data || data.ok === false) return fail(new Error(data && data.error || t('common.error')));
      if (cmd === 'app_info') {
        overviewCache = data;
        document.getElementById('app-version').textContent = 'TypePHP Box v' + data.version;
      }
      render(data);
      if (!warmed && cmd === 'php_list') {
        warmed = true;
        runJob('warmup', 'warmup', {}, function () {}, function () {});
      }
    }
    if (immediate) invoke(cmd, p).then(ready, fail);
    else runJob('page', kind, p, ready, fail);
  }

  function select(cmd, label) {
    var navCmd = PHP_DETAIL_CMDS.indexOf(cmd) >= 0 ? 'php_list' : cmd;
    nav.querySelectorAll('button').forEach(function (b) {
      b.classList.toggle('active', b.getAttribute('data-cmd') === navCmd);
    });
    var navBtn = document.querySelector('#nav button[data-cmd="' + navCmd + '"] .nav-label');
    title.textContent = label || (navBtn ? navBtn.textContent : cmd);
    load(cmd);
  }

  // Key event delegation stays native so a failed optional library load can
  // never abort initialization and break extension/details clicks.
  function delegateClick(root, selector, handler) {
    if (!root) return;
    root.addEventListener('click', function (e) {
      var el = e.target.closest(selector);
      if (el !== null && root.contains(el)) handler.call(el, e);
    });
  }

  delegateClick(nav, 'button[data-cmd]', function () {
    select(this.getAttribute('data-cmd'));
  });

  delegateClick(detailTabs, 'button[data-detail-tab]', function () {
    select(this.getAttribute('data-detail-tab'));
  });

  delegateClick(panel, 'button[data-db-tab]', function () {
    abandonJob('database');
    dbTab = this.getAttribute('data-db-tab');
    if (current === 'databases' && dbData) panel.innerHTML = renderDatabases(dbData);
  });

  if (selector) {
    selector.addEventListener('change', function () {
      selectInstall(selector.value);
      logSource = '';
      if (current !== 'php_list' && current !== 'app_info') load(current);
    });
  }

  panel.addEventListener('input', function (e) {
    if (e.target.matches('input[data-ini-search]')) {
      iniFilter = e.target.value;
      var caret = e.target.selectionStart;
      if (iniData) panel.innerHTML = renderPhpIni(iniData);
      var box = panel.querySelector('input[data-ini-search]');
      if (box) {
        box.focus();
        box.setSelectionRange(caret, caret);
      }
    } else if (e.target.matches('input[data-log-filter]')) {
      logFilter = e.target.value;
      var pos = e.target.selectionStart;
      if (iniData) panel.innerHTML = renderLogs(iniData);
      var filterBox = panel.querySelector('input[data-log-filter]');
      if (filterBox) {
        filterBox.focus();
        filterBox.setSelectionRange(pos, pos);
      }
    } else if (e.target.matches('input[data-fpm-search]')) {
      fpmFilter = e.target.value;
      var fpos = e.target.selectionStart;
      if (fpmData) panel.innerHTML = renderFpm(fpmData);
      var fbox = panel.querySelector('input[data-fpm-search]');
      if (fbox) {
        fbox.focus();
        fbox.setSelectionRange(fpos, fpos);
      }
    } else if (e.target.matches('input[data-systemd-search]')) {
      systemdFilter = e.target.value;
      var spos = e.target.selectionStart;
      if (systemdData) panel.innerHTML = renderSystemd(systemdData);
      var sbox = panel.querySelector('input[data-systemd-search]');
      if (sbox) {
        sbox.focus();
        sbox.setSelectionRange(spos, spos);
      }
    } else if (e.target.matches('input[data-apt-filter]')) {
      aptFilter = e.target.value;
      var apos = e.target.selectionStart;
      if (aptData) panel.innerHTML = renderApt(aptData);
      var abox = panel.querySelector('input[data-apt-filter]');
      if (abox) {
        abox.focus();
        abox.setSelectionRange(apos, apos);
      }
    } else if (e.target.matches('input[data-apt-query]')) {
      aptQuery = e.target.value;
    } else if (e.target.matches('input[data-docker-log-filter]')) {
      dockerLogFilter = e.target.value;
      var dpos = e.target.selectionStart;
      if (dockerData) panel.innerHTML = renderDocker(dockerData);
      var dbox = panel.querySelector('input[data-docker-log-filter]');
      if (dbox) {
        dbox.focus();
        dbox.setSelectionRange(dpos, dpos);
      }
    } else if (e.target.matches('input[data-env-search]')) {
      envFilter = e.target.value;
      var epos = e.target.selectionStart;
      if (overviewCache) panel.innerHTML = renderOverview(overviewCache);
      var ebox = panel.querySelector('input[data-env-search]');
      if (ebox) {
        ebox.focus();
        ebox.setSelectionRange(epos, epos);
      }
    } else if (e.target.matches('input[data-runtimes-search], input[data-php-list-search], input[data-extensions-search]')) {
      var box = e.target;
      var caret = box.selectionStart;
      if (box.hasAttribute('data-runtimes-search')) {
        runtimesFilter = box.value;
        if (runtimesData) panel.innerHTML = renderRuntimes(runtimesData);
        var rtBox = panel.querySelector('input[data-runtimes-search]');
        if (rtBox) { rtBox.focus(); rtBox.setSelectionRange(caret, caret); }
      } else if (box.hasAttribute('data-php-list-search')) {
        phpListFilter = box.value;
        if (phpListData) panel.innerHTML = renderPhpList(phpListData);
        var plBox = panel.querySelector('input[data-php-list-search]');
        if (plBox) { plBox.focus(); plBox.setSelectionRange(caret, caret); }
      } else {
        extensionsFilter = box.value;
        if (extensionsData) panel.innerHTML = renderExtensions(extensionsData);
        var exBox = panel.querySelector('input[data-extensions-search]');
        if (exBox) { exBox.focus(); exBox.setSelectionRange(caret, caret); }
      }
    } else if (e.target.matches('input[data-db-redis-pattern]')) {
      dbRedisPattern = e.target.value;
    } else if (e.target.matches('input[data-db-sqlite-path]')) {
      dbSqlitePath = e.target.value;
    } else if (e.target.matches('input[data-project-name]')) {
      projectForm.name = e.target.value;
      projectForm.nameTouched = true;
    } else if (e.target.matches('[data-db-sql-field]')) {
      var field = e.target.getAttribute('data-db-sql-field');
      dbSqlConn[dbSqlEngine()][field] = e.target.value;
    } else if (e.target.matches('textarea[data-db-sql-text]')) {
      dbSqlTextByEngine[dbSqlEngine()] = e.target.value;
    }
  });

  panel.addEventListener('change', function (e) {
    if (e.target.matches('select[data-log-lines]')) {
      logLines = parseInt(e.target.value, 10) || 200;
      load('logs');
    } else if (e.target.matches('select[data-docker-log-lines]')) {
      dockerLogLines = parseInt(e.target.value, 10) || 200;
      fetchDockerLogs(false);
    } else if (e.target.matches('select[data-db-sql-db-select]')) {
      loadMysqlTables(e.target.value, true);
    } else if (e.target.matches('select[data-db-sql-table-select]')) {
      loadMysqlRows(e.target.value, 1);
    } else if (e.target.matches('select[data-db-sql-page-size]')) {
      dbMysqlSession.page_size = parseInt(e.target.value, 10) || 50;
      loadMysqlRows(dbMysqlSession.table, 1);
    }
  });

  function confirmChange(button, command, args, message, scope) {
    var version = pageVersion;
    function valid() { return version === pageVersion && args.path && args.path === selectedPath; }
    if (!valid()) return showActionError(t('config.changed'));
    button.disabled = true;
    window.typephp.dialog.confirm({title: t(scope ? 'config.confirm' : 'fpm.confirm'), message: message})
      .then(function (reply) {
        if (!valid() || !reply || !reply.confirmed) return;
        return invoke(command, args).then(function (res) {
          if (!res.ok) throw new Error((res.error || t('common.error')) + (res.output ? '\n' + res.output : ''));
          if (command === 'config_restore') lastEdit = null;
          else if (scope && res.changed) {
            lastEdit = {path: args.path, file: res.file, scope: scope, revision: res.revision};
          }
          overviewCache = null;
          if (!valid()) return;
          if (scope) showToast(t(command === 'config_restore' ? 'config.restored' : 'config.restart'), 'ok');
          load(current, true);
        });
      }).catch(function (err) { if (valid()) showActionError(err.message); })
      .then(function () { button.disabled = false; });
  }

  function saveDirective(button, fpm) {
    var mode = fpm ? 'fpm' : 'ini';
    var data = fpm ? fpmData : iniData;
    var id = button.getAttribute('data-' + mode + '-save');
    var item = (fpm ? data.config_items : data.items).find(function (it) { return directiveId(it) === id; });
    var input = button.closest('tr').querySelector('input[data-' + mode + '-input]');
    if (!item || !input) return showActionError(t('config.changed'));
    var args = {path: data.install_path, file: item.source, key: item.key, revision: item.revision,
      line: item.line, value: input.value};
    confirmChange(button, fpm ? 'fpm_config_set' : 'phpini_set', args, id + '\n' +
      (item.section ? '[' + item.section + '] ' : '') + item.key + '\n' +
      (item.active ? '' : '; ') + item.value + ' → ' + args.value, fpm ? 'fpm' : 'php');
  }

  function showActionError(msg) {
    showToast(Object.prototype.hasOwnProperty.call(I18N, msg) ? t(msg) : msg, 'error');
  }

  function rerenderDatabases() {
    if (current === 'databases' && dbData) panel.innerHTML = renderDatabases(dbData);
  }

  function loadMysqlTables(database, andFirstTable) {
    var p = dbSqlPayload('mysql');
    p.database = database;
    dbSqlConn.mysql.database = database;
    return runJob('database', 'db_mysql_tables', p, function (res) {
      if (!res.ok) {
        dbMysqlSession.error = res.error || t('db.sql_error');
        dbMysqlSession.tables = [];
        dbMysqlSession.table = '';
        dbMysqlSession.columns = [];
        dbMysqlSession.rows = [];
        dbMysqlSession.row_count = 0;
        rerenderDatabases();
        return;
      }
      dbMysqlSession.database = res.database || database;
      dbMysqlSession.tables = res.tables || [];
      dbMysqlSession.error = '';
      var table = andFirstTable ? (dbMysqlSession.tables[0] || '') : dbMysqlSession.table;
      if (table && dbMysqlSession.tables.indexOf(table) < 0) table = dbMysqlSession.tables[0] || '';
      dbMysqlSession.table = table;
      if (table) {
        loadMysqlRows(table, 1);
      } else {
        dbMysqlSession.columns = [];
        dbMysqlSession.rows = [];
        dbMysqlSession.row_count = 0;
        dbMysqlSession.page = 1;
        dbMysqlSession.total = 0;
        dbMysqlSession.total_pages = 1;
        dbMysqlSession.count_ok = false;
        rerenderDatabases();
      }
    }, function (err) {
      dbMysqlSession.error = err.message;
      rerenderDatabases();
    });
  }

  function loadMysqlRows(table, page) {
    var p = dbSqlPayload('mysql');
    p.database = dbMysqlSession.database;
    p.table = table;
    p.page = page || 1;
    p.page_size = dbMysqlSession.page_size || 50;
    return runJob('database', 'db_mysql_rows', p, function (res) {
      if (!res.ok) {
        dbMysqlSession.error = res.error || t('db.sql_error');
        dbMysqlSession.columns = [];
        dbMysqlSession.rows = [];
        dbMysqlSession.row_count = 0;
      } else {
        dbMysqlSession.error = '';
        dbMysqlSession.table = res.table || table;
        dbMysqlSession.columns = res.columns || [];
        dbMysqlSession.rows = res.rows || [];
        dbMysqlSession.row_count = res.row_count || 0;
        dbMysqlSession.page = res.page || 1;
        dbMysqlSession.page_size = res.page_size || p.page_size;
        dbMysqlSession.total = res.total || 0;
        dbMysqlSession.total_pages = res.total_pages || 1;
        dbMysqlSession.count_ok = !!res.count_ok;
      }
      rerenderDatabases();
    }, function (err) {
      dbMysqlSession.error = err.message;
      rerenderDatabases();
    });
  }

  function fetchDockerLogs(force) {
    var p = {target: dockerLogsTarget, lines: dockerLogLines};
    if (force) p.refresh = true;
    runJob('docker_logs', 'docker_logs', p, function (res) {
      dockerLogsContent = res.ok ? (res.content || t('empty.no_log_output')) :
        (t('common.error') + ': ' + (res.error || res.content || t('action.err_logs')));
      if (dockerData) panel.innerHTML = renderDocker(dockerData);
    }, function (err) {
      dockerLogsContent = t('common.error') + ': ' + err.message;
      if (dockerData) panel.innerHTML = renderDocker(dockerData);
    });
  }

  function rerenderProjects() {
    if (current !== 'projects' || !projectsData) return;
    if (projectDetailPath) {
      var found = null;
      (projectsData.projects || []).forEach(function (it) {
        if (it.path === projectDetailPath) found = it;
      });
      if (found) {
        panel.innerHTML = renderProjectDetailPage(found);
        return;
      }
      projectDetailPath = '';
    }
    panel.innerHTML = renderProjects(projectsData);
  }

  panel.addEventListener('click', function (e) {
    var cancel = e.target.closest('button[data-job-cancel]');
    if (cancel && jobs.page) {
      cancel.disabled = true;
      cancel.textContent = t('loading.canceling');
      jobs.page.cancel = true;
      jobs.page.wake();
      return;
    }
    var cmdBtn = e.target.closest('button[data-cmd]');
    if (cmdBtn) {
      if (cmdBtn.classList.contains('async-retry')) load(cmdBtn.getAttribute('data-cmd'), true);
      else select(cmdBtn.getAttribute('data-cmd'));
      return;
    }
    var bindPhp = e.target.closest('button[data-project-bind]');
    if (bindPhp) {
      var phpSelect = panel.querySelector('select[data-project-php]');
      if (!phpSelect || phpSelect.options[phpSelect.selectedIndex].disabled) return showActionError(t('php.missing'));
      bindPhp.disabled = true;
      runJob('project', 'project_php', {path: bindPhp.getAttribute('data-project-bind'), php_path: phpSelect.value},
        function (res) {
          bindPhp.disabled = false;
          if (!res.ok) return showActionError(res.error);
          projectsData = res;
          rerenderProjects();
          showToast(t('toast.saved'), 'ok');
        }, function (err) { bindPhp.disabled = false; showActionError(err.message); });
      return;
    }
    var inspectPhp = e.target.closest('button[data-project-inspect]');
    if (inspectPhp) {
      selectInstall(inspectPhp.getAttribute('data-project-inspect'));
      select('php_detail', t('nav.php_list'));
      return;
    }
    if (e.target.closest('button[data-php-rescan]')) { load('php_list', true); return; }
    if (e.target.closest('button[data-project-add-open]')) {
      projectFormOpen = true;
      projectForm = {name: '', path: '', nameTouched: false};
      projectDetailPath = '';
      projectRemoveConfirm = '';
      rerenderProjects();
      return;
    }
    if (e.target.closest('button[data-project-add-cancel]')) {
      projectFormOpen = false;
      rerenderProjects();
      return;
    }
    var pickVersion = pageVersion;
    var pickDirBtn = e.target.closest('button[data-project-pick-dir]');
    if (pickDirBtn) {
      pickDirBtn.disabled = true;
      window.typephp.dialog.selectDir({title: t('project.choose_title')}).then(function (res) {
        pickDirBtn.disabled = false;
        if (pickVersion !== pageVersion || !projectFormOpen || !res || res.canceled || !res.path) return;
        projectForm.path = res.path;
        if (!projectForm.nameTouched) {
          var parts = res.path.replace(/\\/g, '/').split('/');
          projectForm.name = parts[parts.length - 1] || '';
        }
        rerenderProjects();
      }, function (err) {
        pickDirBtn.disabled = false;
        if (pickVersion === pageVersion && projectFormOpen) showActionError(err.message);
      });
      return;
    }
    var submitBtn = e.target.closest('button[data-project-submit]');
    if (submitBtn) {
      if (!projectForm.path) {
        showActionError(t('project.dir'));
        return;
      }
      submitBtn.disabled = true;
      runJob('project', 'project_add', {path: projectForm.path, name: projectForm.name}, function (res) {
        submitBtn.disabled = false;
        if (!res.ok) {
          showActionError(res.error || t('common.error'));
          return;
        }
        projectFormOpen = false;
        projectDetailPath = '';
        load('projects');
      }, function (err) {
        submitBtn.disabled = false;
        showActionError(err.message);
      });
      return;
    }
    var projectSelect = e.target.closest('button[data-project-select]');
    if (projectSelect) {
      projectDetailPath = projectSelect.getAttribute('data-project-select');
      projectRemoveConfirm = '';
      rerenderProjects();
      return;
    }
    if (e.target.closest('button[data-project-back]')) {
      projectDetailPath = '';
      projectRemoveConfirm = '';
      rerenderProjects();
      return;
    }
    var projectOpen = e.target.closest('button[data-project-open]');
    if (projectOpen) {
      var openTarget = projectOpen.getAttribute('data-project-open');
      projectOpen.disabled = true;
      invoke('project_open', {
        path: projectOpen.getAttribute('data-project-path'),
        target: openTarget
      }).then(function (res) {
        projectOpen.disabled = false;
        if (!res.ok) showActionError(res.error || t('common.error'));
        else showToast(t('project.tool_started'));
      }, function (err) {
        projectOpen.disabled = false;
        showActionError(err.message);
      });
      return;
    }
    var projectRefresh = e.target.closest('button[data-project-refresh]');
    if (projectRefresh) {
      projectRefresh.disabled = true;
      runJob('project', 'project_refresh', {path: projectRefresh.getAttribute('data-project-refresh')}, function (res) {
        if (!res.ok) showActionError(res.error || t('common.error'));
        else load('projects');
      }, function (err) { showActionError(err.message); });
      return;
    }
    if (e.target.closest('button[data-project-refresh-all]')) {
      load('projects', true);
      return;
    }
    var projectRemove = e.target.closest('button[data-project-remove]');
    if (projectRemove) {
      var remPath = projectRemove.getAttribute('data-project-remove');
      if (projectRemoveConfirm !== remPath) {
        projectRemoveConfirm = remPath;
        rerenderProjects();
        return;
      }
      projectRemoveConfirm = '';
      projectRemove.disabled = true;
      runJob('project', 'project_remove', {path: remPath}, function (res) {
        if (!res.ok) showActionError(res.error || t('common.error'));
        else {
          if (projectDetailPath === remPath) projectDetailPath = '';
          load('projects');
        }
      }, function (err) { showActionError(err.message); });
      return;
    }
    var trayToggle = e.target.closest('button[data-settings-tray]');
    if (trayToggle) {
      var enableTray = trayToggle.getAttribute('data-settings-tray') === '1';
      trayToggle.disabled = true;
      invoke('settings_set', {tray_enabled: enableTray}).then(function (res) {
        if (res.ok === false) { trayToggle.disabled = false; showActionError(res.error); return; }
        settingsData = res;
        if (enableTray) {
          window.typephp.tray.set({
            tooltip: t('tray.tooltip'),
            show: true,
            menu: [
              {id: 'show', label: t('tray.show')},
              {id: 'quit', label: t('tray.quit')}
            ]
          }).catch(function () {});
        } else {
          window.typephp.tray.hide().catch(function () {});
        }
        if (current === 'system_settings') panel.innerHTML = renderSettings(res);
      }, function (err) {
        showActionError(err.message);
        trayToggle.disabled = false;
      });
      return;
    }
    var dockerTab = e.target.closest('button[data-docker-view]');
    if (dockerTab) {
      abandonJob('docker_logs');
      dockerView = dockerTab.getAttribute('data-docker-view');
      dockerPruneConfirm = '';
      if (dockerData) panel.innerHTML = renderDocker(dockerData);
      return;
    }
    var dockerCtrl = e.target.closest('button[data-docker-ctrl]');
    if (dockerCtrl) {
      var dAction = dockerCtrl.getAttribute('data-docker-ctrl');
      var dTarget = dockerCtrl.getAttribute('data-target');
      dockerCtrl.disabled = true;
      invoke('docker_' + dAction, {target: dTarget}).then(function (res) {
        if (res.ok) load('docker', true);
        else showActionError(res.error || res.output || t('action.err_docker'));
      }, function (err) {
        showActionError(err.message);
      });
      return;
    }
    var dockerLogsBtn = e.target.closest('button[data-docker-logs]');
    if (dockerLogsBtn) {
      dockerLogsTarget = dockerLogsBtn.getAttribute('data-docker-logs');
      dockerLogsContent = t('action.loading');
      dockerLogFilter = '';
      dockerView = 'logs';
      dockerPruneConfirm = '';
      if (dockerData) panel.innerHTML = renderDocker(dockerData);
      fetchDockerLogs(false);
      return;
    }
    if (e.target.closest('button[data-docker-logs-refresh]')) {
      fetchDockerLogs(true);
      return;
    }
    var imgRemove = e.target.closest('button[data-docker-image-remove]');
    if (imgRemove) {
      var imgRef = imgRemove.getAttribute('data-docker-image-remove');
      imgRemove.disabled = true;
      invoke('docker_image_remove', {image: imgRef}).then(function (res) {
        if (res.ok) load('docker', true);
        else showActionError(res.error || res.output || t('action.err_image'));
      }, function (err) {
        showActionError(err.message);
      });
      return;
    }
    var pruneBtn = e.target.closest('button[data-docker-prune]');
    if (pruneBtn) {
      var pruneKind = pruneBtn.getAttribute('data-docker-prune');
      if (dockerPruneConfirm !== pruneKind) {
        dockerPruneConfirm = pruneKind;
        if (dockerData) panel.innerHTML = renderDocker(dockerData);
        return;
      }
      dockerPruneConfirm = '';
      pruneBtn.disabled = true;
      invoke('docker_prune_' + pruneKind, {}).then(function (res) {
        if (res.ok) load('docker', true);
        else showActionError(res.error || res.output || t('action.err_image'));
      }, function (err) {
        showActionError(err.message);
      });
      return;
    }
    var dbRedisRefresh = e.target.closest('button[data-db-redis-refresh]');
    if (dbRedisRefresh) {
      runJob('database', 'db_redis_info', {}, function (res) {
        dbRedisInfo = res;
        if (current === 'databases' && dbData) panel.innerHTML = renderDatabases(dbData);
      }, function (err) {
        showActionError(err.message);
      });
      return;
    }
    var dbRedisKeysBtn = e.target.closest('button[data-db-redis-keys]');
    if (dbRedisKeysBtn) {
      dbRedisKeysBtn.disabled = true;
      runJob('database', 'db_redis_keys', {pattern: dbRedisPattern}, function (res) {
        if (!res.ok) showActionError(res.error || t('action.err_redis_info'));
        else {
          dbRedisKeys = res;
          if (current === 'databases' && dbData) panel.innerHTML = renderDatabases(dbData);
        }
      }, function (err) {
        showActionError(err.message);
      });
      return;
    }
    var dbRedisKey = e.target.closest('button[data-db-redis-key]');
    if (dbRedisKey) {
      dbRedisValue = null;
      runJob('database', 'db_redis_get', {key: dbRedisKey.getAttribute('data-db-redis-key')}, function (res) {
        if (!res.ok) showActionError(res.error || t('action.err_redis_get'));
        else {
          dbRedisValue = res;
          if (current === 'databases' && dbData) panel.innerHTML = renderDatabases(dbData);
        }
      }, function (err) {
        showActionError(err.message);
      });
      return;
    }
    var dbFlush = e.target.closest('button[data-db-redis-flush]');
    if (dbFlush) {
      if (dbFlushConfirm !== '1') {
        dbFlushConfirm = '1';
        if (current === 'databases' && dbData) panel.innerHTML = renderDatabases(dbData);
        return;
      }
      dbFlushConfirm = '';
      dbFlush.disabled = true;
      invoke('db_redis_flush', {}).then(function (res) {
        if (res.ok) {
          dbRedisInfo = null;
          dbRedisKeys = null;
          dbRedisValue = null;
          load('databases', true);
        } else showActionError(res.error || res.output || t('action.err_flush'));
      }, function (err) {
        showActionError(err.message);
      });
      return;
    }
    var dbSqliteBtn = e.target.closest('button[data-db-sqlite-inspect]');
    if (dbSqliteBtn) {
      dbSqliteBtn.disabled = true;
      runJob('database', 'db_sqlite_inspect', {path: dbSqlitePath}, function (res) {
        if (!res.ok) showActionError(res.error || t('action.err_sqlite'));
        else {
          dbSqliteResult = res;
          if (current === 'databases' && dbData) panel.innerHTML = renderDatabases(dbData);
        }
      }, function (err) {
        showActionError(err.message);
      });
      return;
    }
    var dbSqlSave = e.target.closest('button[data-db-sql-save]');
    if (dbSqlSave) {
      dbSqlSave.disabled = true;
      invoke('db_credentials_save', dbSqlPayload('mysql')).then(function (res) {
        if (res.ok) showToast(t('db.sql_saved'), 'ok');
        else showActionError(res.error || t('db.sql_error'));
        dbSqlSave.disabled = false;
      }, function (err) {
        showActionError(err.message);
        dbSqlSave.disabled = false;
      });
      return;
    }
    if (e.target.closest('button[data-db-sql-disconnect]')) {
      abandonJob('database');
      dbMysqlSession = {
        connected: false, version: '', databases: [], database: '',
        tables: [], table: '', columns: [], rows: [], row_count: 0,
        page: 1, page_size: 50, total: 0, total_pages: 1, count_ok: false, error: ''
      };
      rerenderDatabases();
      return;
    }
    var dbPageBtn = e.target.closest('button[data-db-page]');
    if (dbPageBtn && !dbPageBtn.disabled) {
      loadMysqlRows(dbMysqlSession.table, parseInt(dbPageBtn.getAttribute('data-db-page'), 10) || 1);
      return;
    }
    var dbSqlConnect = e.target.closest('button[data-db-sql-connect]');
    if (dbSqlConnect) {
      dbSqlConnect.disabled = true;
      runJob('database', 'db_mysql_connect', dbSqlPayload('mysql'), function (res) {
        dbSqlConnect.disabled = false;
        if (!res.ok) {
          dbMysqlSession.connected = false;
          showActionError(res.error || t('db.sql_error'));
          rerenderDatabases();
          return;
        }
        dbMysqlSession.connected = true;
        dbMysqlSession.version = res.version || '';
        dbMysqlSession.databases = res.databases || [];
        dbMysqlSession.database = res.database || '';
        dbMysqlSession.tables = res.tables || [];
        dbMysqlSession.table = res.table || '';
        dbMysqlSession.columns = res.columns || [];
        dbMysqlSession.rows = res.rows || [];
        dbMysqlSession.row_count = res.row_count || 0;
        dbMysqlSession.page = res.page || 1;
        dbMysqlSession.page_size = res.page_size || dbMysqlSession.page_size;
        dbMysqlSession.total = res.total || 0;
        dbMysqlSession.total_pages = res.total_pages || 1;
        dbMysqlSession.count_ok = !!res.count_ok;
        dbMysqlSession.error = res.error || '';
        dbSqlConn.mysql.database = dbMysqlSession.database;
        showToast(t('db.sql_connected', {v: dbMysqlSession.version}), 'ok');
        rerenderDatabases();
      }, function (err) {
        dbSqlConnect.disabled = false;
        showActionError(err.message);
      });
      return;
    }
    var dbSqlTablesBtn = e.target.closest('button[data-db-sql-tables]');
    if (dbSqlTablesBtn) {
      var tEngine = dbSqlEngine();
      dbSqlTablesBtn.disabled = true;
      runJob('database', 'db_sql_tables', dbSqlPayload(tEngine), function (res) {
        dbSqlTablesByEngine[tEngine] = res;
        dbSqlResultByEngine[tEngine] = res.ok ? null : {ok: false, error: res.error};
        if (current === 'databases' && dbData) panel.innerHTML = renderDatabases(dbData);
      }, function (err) {
        showActionError(err.message);
      });
      return;
    }
    var dbSqlRunBtn = e.target.closest('button[data-db-sql-run]');
    if (dbSqlRunBtn) {
      var rEngine = dbSqlEngine();
      dbSqlRunBtn.disabled = true;
      var sqlPayload = dbSqlPayload(rEngine);
      sqlPayload.sql = dbSqlTextByEngine[rEngine];
      runJob('database', 'db_sql_query', sqlPayload, function (res) {
        dbSqlResultByEngine[rEngine] = res;
        if (current === 'databases' && dbData) panel.innerHTML = renderDatabases(dbData);
      }, function (err) {
        showActionError(err.message);
      });
      return;
    }
    var dbSqlTableBtn = e.target.closest('button[data-db-sql-table]');
    if (dbSqlTableBtn) {
      var sEngine = dbSqlEngine();
      dbSqlTableBtn.disabled = true;
      var sqlPayload = dbSqlPayload(sEngine);
      sqlPayload.table = dbSqlTableBtn.getAttribute('data-db-sql-table');
      runJob('database', 'db_sql_schema', sqlPayload, function (res) {
        dbSqlResultByEngine[sEngine] = res;
        if (current === 'databases' && dbData) panel.innerHTML = renderDatabases(dbData);
      }, function (err) {
        showActionError(err.message);
      });
      return;
    }
    var systemdScopeBtn = e.target.closest('button[data-systemd-scope]');
    if (systemdScopeBtn) {
      systemdScope = systemdScopeBtn.getAttribute('data-systemd-scope');
      if (systemdData) panel.innerHTML = renderSystemd(systemdData);
      return;
    }
    var serviceCtrl = e.target.closest('button[data-service-ctrl]');
    if (serviceCtrl) {
      var sAction = serviceCtrl.getAttribute('data-service-ctrl');
      var sUnit = serviceCtrl.getAttribute('data-unit');
      var sScope = serviceCtrl.getAttribute('data-scope') || 'system';
      serviceCtrl.disabled = true;
      invoke('service_' + sAction, {unit: sUnit, scope: sScope}).then(function (res) {
        if (res.ok) load('systemd', true);
        else showActionError(res.error || res.output || t('action.err_service'));
      }, function (err) {
        showActionError(err.message);
      });
      return;
    }
    var aptTab = e.target.closest('button[data-apt-view]');
    if (aptTab) {
      abandonJob('apt_search');
      aptView = aptTab.getAttribute('data-apt-view');
      if (aptData) panel.innerHTML = renderApt(aptData);
      return;
    }
    var aptSearchBtn = e.target.closest('button[data-apt-do-search]');
    if (aptSearchBtn) {
      aptSearchBtn.disabled = true;
      runJob('apt_search', 'apt_search', {q: aptQuery}, function (res) {
        aptSearchResults = res.items || [];
        if (!res.ok) showActionError(res.error || t('action.err_apt_search'));
        if (aptData) panel.innerHTML = renderApt(aptData);
      }, function (err) {
        showActionError(err.message);
      });
      return;
    }
    var aptCtrl = e.target.closest('button[data-apt-ctrl]');
    if (aptCtrl) {
      var aAction = aptCtrl.getAttribute('data-apt-ctrl');
      var aPkg = aptCtrl.getAttribute('data-package');
      aptCtrl.disabled = true;
      var ap = {};
      if (aPkg) ap.package = aPkg;
      invoke('apt_' + aAction, ap).then(function (res) {
        if (res.ok) load('apt', true);
        else showActionError(res.error || res.output || t('action.err_apt'));
      }, function (err) {
        showActionError(err.message);
      });
      return;
    }
    var logCat = e.target.closest('button[data-log-cat]');
    if (logCat) {
      logCategory = logCat.getAttribute('data-log-cat');
      logSource = '';
      load('logs');
      return;
    }
    var openLogs = e.target.closest('button[data-open-logs]');
    if (openLogs) {
      logCategory = openLogs.getAttribute('data-open-logs');
      logSource = '';
      select('logs', t('nav.logs'));
      return;
    }
    var logBtn = e.target.closest('button[data-log-source]');
    if (logBtn) {
      logSource = logBtn.getAttribute('data-log-source');
      load('logs');
      return;
    }
    if (e.target.closest('button[data-log-refresh]')) {
      load('logs');
      return;
    }
    var extDetail = e.target.closest('button[data-ext-detail]');
    if (extDetail) {
      var extName = extDetail.getAttribute('data-ext-detail');
      var dp = payload();
      dp.name = extName;
      extDetail.disabled = true;
      runJob('extension_detail', 'extension_detail', dp, function (res) {
        if (res.ok) {
          iniData = res;
          panel.innerHTML = renderExtensionDetail(res);
        } else {
          showActionError(res.error || 'detail failed');
        }
      }, function (err) {
        showActionError(err.message);
      });
      return;
    }
    if (e.target.closest('button[data-ext-back]')) {
      load('extension_list');
      return;
    }
    var fpmBtn = e.target.closest('button[data-fpm-start], button[data-fpm-stop]');
    if (fpmBtn) {
      var isStart = fpmBtn.hasAttribute('data-fpm-start');
      var fpmPath = fpmBtn.getAttribute('data-fpm-path');
      if (!fpmPath || fpmPath !== selectedPath) {
        showActionError(t('fpm.changed'));
        return;
      }
      var fpmTarget = {path: fpmPath};
      if (!isStart) fpmTarget.master_pid = Number(fpmBtn.getAttribute('data-fpm-stop'));
      confirmChange(fpmBtn, isStart ? 'fpm_start' : 'fpm_stop', fpmTarget,
        t(isStart ? 'common.start' : 'common.stop') + ' · ' + fpmPath + '\n' + fpmData.conf_path +
        (isStart ? '' : '\nPID ' + fpmTarget.master_pid), '');
      return;
    }
    var undo = e.target.closest('button[data-config-undo]');
    if (undo && lastEdit) {
      confirmChange(undo, 'config_restore', lastEdit, t('config.undo') + '\n' + lastEdit.file, lastEdit.scope);
      return;
    }
    var fpmEdit = e.target.closest('button[data-fpm-edit]');
    if (fpmEdit) {
      fpmEditing = fpmEdit.getAttribute('data-fpm-edit');
      if (fpmData) panel.innerHTML = renderFpm(fpmData);
      var fpmInput = panel.querySelector('input[data-fpm-input]');
      if (fpmInput) fpmInput.focus();
      return;
    }
    if (e.target.closest('button[data-fpm-cancel]')) {
      fpmEditing = '';
      if (fpmData) panel.innerHTML = renderFpm(fpmData);
      return;
    }
    var fpmSave = e.target.closest('button[data-fpm-save]');
    if (fpmSave) { saveDirective(fpmSave, true); return; }
    var edit = e.target.closest('button[data-ini-edit]');
    if (edit) {
      iniEditing = edit.getAttribute('data-ini-edit');
      if (iniData) panel.innerHTML = renderPhpIni(iniData);
      var input = panel.querySelector('input[data-ini-input]');
      if (input) input.focus();
      return;
    }
    if (e.target.closest('button[data-ini-cancel]')) {
      iniEditing = '';
      if (iniData) panel.innerHTML = renderPhpIni(iniData);
      return;
    }
    var save = e.target.closest('button[data-ini-save]');
    if (save) { saveDirective(save, false); return; }
    var toggle = e.target.closest('button[data-ext]');
    if (toggle) {
      var name = toggle.getAttribute('data-ext');
      var enable = toggle.getAttribute('data-enable') === 'true';
      var ext = extensionsData.items.find(function (item) { return item.name === name; });
      if (!ext) return showActionError(t('config.changed'));
      confirmChange(toggle, 'extension_toggle', {path: extensionsData.install_path, name: name,
        enable: enable, file: ext.source, revision: ext.revision},
        t(enable ? 'common.enable' : 'common.disable') + ' · ' + name + '\n' + ext.source, 'php');
      return;
    }
    var phpDetail = e.target.closest('button[data-php-detail]');
    if (phpDetail) {
      selectInstall(phpDetail.getAttribute('data-php-detail'));
      updateSelector();
      select('php_detail', t('nav.php_list'));
      return;
    }
    var row = e.target.closest('tr[data-path]');
    if (row) {
      selectInstall(row.getAttribute('data-path'));
      updateSelector();
      select('php_detail', t('nav.php_list'));
    }
  });

  var refreshBtns = document.querySelectorAll('.refresh-btn');
  refreshBtns.forEach(function (el) {
    el.addEventListener('click', function () { load(current, true); });
  });

  window.addEventListener('DOMContentLoaded', function () {
    select('php_list', 'PHP');
    invoke('db_credentials_get', {engine: 'mysql'}).then(function (res) {
      var saved = res && res.credentials;
      if (!saved) return;
      if (saved.host) dbSqlConn.mysql.host = saved.host;
      if (saved.port) dbSqlConn.mysql.port = saved.port;
      if (saved.user) dbSqlConn.mysql.user = saved.user;
      if (saved.password) dbSqlConn.mysql.password = saved.password;
      if (saved.database) dbSqlConn.mysql.database = saved.database;
      if (current === 'databases') rerenderDatabases();
    }).catch(function () {});
    if (window.typephp && window.typephp.tray) {
      invoke('system_settings', {}).then(function (res) {
        settingsData = res;
        if (!res.tray_enabled) return;
        return window.typephp.tray.set({
          tooltip: t('tray.tooltip'),
          show: true,
          menu: [
            {id: 'show', label: t('tray.show')},
            {id: 'quit', label: t('tray.quit')}
          ]
        });
      }).catch(function () {});
    }
  });
})();
