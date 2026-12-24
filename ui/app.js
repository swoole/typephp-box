(function () {
  var current = 'php_list';
  var selectedPath = document.body.getAttribute('data-install-path') || '';
  var installs = [];
  var iniData = null;
  var iniFilter = '';
  var iniEditing = '';
  var fpmData = null;
  var fpmFilter = '';
  var fpmEditing = '';
  var overviewCache = null;
  var logSource = '';
  var logCategory = '';
  var logLines = 200;
  var logFilter = '';
  var panel = document.getElementById('panel');
  var themeToggle = document.getElementById('theme-toggle');
  var THEME_KEY = 'typephp-flyenv-theme';

  function applyTheme(theme) {
    document.documentElement.setAttribute('data-theme', theme);
    if (themeToggle) themeToggle.textContent = theme === 'light' ? '暗黑' : '明亮';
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

  if (themeToggle) {
    themeToggle.addEventListener('click', function () {
      var cur = document.documentElement.getAttribute('data-theme') === 'light' ? 'light' : 'dark';
      applyTheme(cur === 'light' ? 'dark' : 'light');
    });
  }
  initTheme();
  var title = document.getElementById('title');
  var nav = document.getElementById('nav');
  var selector = document.getElementById('install-select');

  function esc(s) {
    return String(s).replace(/[&<>"']/g, function (c) {
      return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c];
    });
  }

  function badge(on, text, style) {
    return on
      ? '<span class="badge ' + (style || 'on') + '">' + text + '</span>'
      : '<span class="badge">' + text + '</span>';
  }

  function invoke(cmd, payload) {
    return window.typephp.invoke(cmd, payload || {});
  }

  function payload() {
    return selectedPath ? {path: selectedPath} : {};
  }

  function updateSelector() {
    if (!selector || !installs.length) return;
    selector.innerHTML = installs.map(function (it) {
      return '<option value="' + esc(it.path) + '"' +
        (it.path === selectedPath ? ' selected' : '') + '>' +
        esc(it.name) + ' (' + esc(it.version) + ')</option>';
    }).join('');
  }

  function selectInstall(path) {
    selectedPath = path;
    updateSelector();
    invoke('selection_set', {path: path}).catch(function () {});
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
    var langs = (data.languages || {}).items || [];
    var langText = langs.map(function (it) {
      return (it.installed ? '✓ ' : '× ') + it.label + (it.version ? ' ' + it.version : '');
    }).join(' · ');
    var cards = [
      ['系统', esc(os.distro || '-') + '<br>' + esc(os.uname || '-'), ''],
      ['CPU', esc(cpu.model || '-') + '<br>' + (cpu.cores || 0) + 'C / ' + (cpu.logical || 0) + 'T', ''],
      ['内存', esc(mem.used_human || '-') + ' / ' + esc(mem.total_human || '-') +
        (mem.used_percent ? ' (' + mem.used_percent + '%)' : ''), ''],
      ['Uptime / Load', esc(up.human || '-') + '<br>' +
        esc(up.load_1m || '-') + ' / ' + esc(up.load_5m || '-') + ' / ' + esc(up.load_15m || '-'), ''],
      ['PHP 版本', String(data.php_installs || 0) + ' 个已安装', 'php_list'],
      ['语言运行时', langText || '-', 'runtimes'],
      ['PHP-FPM', String(data.fpm_installs || 0) + ' 个安装带 FPM', 'fpm_status'],
      ['Nginx', (nginx.running ? 'Running · PID ' + nginx.master_pid : 'Stopped') +
        (nginx.conf_path ? '<br>' + esc(nginx.conf_path) : ''), 'nginx_status'],
      ['Swoole', String(data.swoole_enabled || 0) + ' 个安装已启用', 'swoole_status'],
      ['日志', String(data.log_sources || 0) + ' 个日志来源', 'logs']
    ];
    var html = cards.map(function (c) {
      return '<button class="overview-card"' + (c[2] ? ' data-cmd="' + c[2] + '"' : '') + '>' +
        '<span class="overview-title">' + c[0] + '</span>' +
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
      ['Uptime', up.human],
      ['Load (1m / 5m / 15m)', [up.load_1m, up.load_5m, up.load_15m].join(' / ')]
    ];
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
    return '<div class="overview-grid">' + html + '</div>' +
      '<div class="summary">系统详情 · 安装目录: ' + esc(data.install_dir || '-') +
      ' · HOME: ' + esc(data.home || '-') + ' · IPv4: ' + esc(net.addresses || '-') + '</div>' +
      '<table class="detail">' + sysRows + '</table>' +
      '<div class="summary">磁盘挂载</div>' +
      '<table><thead><tr><th>Mount</th><th>Filesystem</th><th>Size</th><th>Used</th><th>Available</th><th>Use%</th></tr></thead><tbody>' +
      diskRows + '</tbody></table>' +
      '<div class="summary">网络接口（累计流量）</div>' +
      '<table><thead><tr><th>Interface</th><th>RX</th><th>TX</th><th>RX pkts</th><th>TX pkts</th></tr></thead><tbody>' +
      netRows + '</tbody></table>';
  }

  function renderRuntimes(data) {
    if (data.error) return '<div class="summary">' + esc(data.error) + '</div>';
    var cards = (data.items || []).map(function (it) {
      var tools = (it.tools || []).map(function (t) {
        return '<div>' + esc(t.name) + ': ' + (t.installed ? esc(t.version || 'installed') : 'not installed') +
          (t.path ? ' <span class="path">(' + esc(t.path) + ')</span>' : '') + '</div>';
      }).join('');
      var env = (it.env || []).map(function (e) {
        return '<div><code>' + esc(e.name) + '=' + esc(e.value) + '</code></div>';
      }).join('');
      return '<div class="overview-card runtime-card">' +
        '<span class="overview-title">' + esc(it.label) + ' ' +
          badge(it.installed, it.installed ? 'Installed' : 'Missing', it.installed ? 'on' : 'info') + '</span>' +
        '<span class="overview-value">' + esc(it.version || '-') + '</span>' +
        '<div class="path" title="' + esc(it.path || '') + '">' + esc(it.path || 'not found') + '</div>' +
        (tools ? '<div class="runtime-extra">' + tools + '</div>' : '') +
        (env ? '<div class="runtime-extra">' + env + '</div>' : '') +
        '</div>';
    }).join('');
    return '<div class="summary">Node.js / Java / Go / Rust 工具链与运行时探测</div>' +
      '<div class="overview-grid">' + cards + '</div>';
  }

  function renderPhpList(data) {
    installs = data.items || [];
    var found = false;
    for (var i = 0; i < installs.length; i++) {
      if (installs[i].path === selectedPath) { found = true; break; }
    }
    if (!found && installs.length) selectInstall(installs[0].path);
    else updateSelector();
    var items = installs.slice().sort(function (a, b) {
      return (b.version_id || 0) - (a.version_id || 0) || a.name.localeCompare(b.name);
    });
    var rows = items.map(function (it) {
      var traits = badge(it.zts, 'ZTS') + badge(it.debug, 'DEBUG', 'info') +
                   badge(it.asan, 'ASAN') + badge(it.embed, 'EMBED');
      return '<tr data-path="' + esc(it.path) + '">' +
        '<td><strong>' + esc(it.version) + '</strong><br><span class="path">' + esc(it.name) + '</span></td>' +
        '<td class="path" title="' + esc(it.path) + '">' + esc(it.path) + '</td>' +
        '<td>' + traits + '</td>' +
        '<td>' + esc(it.source_label) + '</td>' +
        '<td class="num">' + it.extension_count + '</td>' +
        '<td class="action">⋮</td>' +
        '</tr>';
    }).join('');
    return '<div class="summary">已发现 ' + items.length + ' 个已编译安装的 PHP · 扫描 /opt、~/.phpbrew/php、~/.typephp</div>' +
      '<table><thead><tr>' +
      '<th>Version</th><th>Path</th><th>Env</th><th>Alias</th><th>Extensions</th><th>Action</th>' +
      '</tr></thead><tbody>' + rows + '</tbody></table>';
  }

  function renderExtensions(data) {
    if (data.error) return '<div class="summary">' + esc(data.error) + '</div>';
    var items = (data.items || []).slice().sort(function (a, b) {
      return a.name.localeCompare(b.name);
    });
    var rows = items.map(function (it) {
      var on = it.state === 'enabled';
      return '<tr>' +
        '<td><button class="link-btn" data-ext-detail="' + esc(it.name) + '"><strong>' + esc(it.name) + '</strong></button></td>' +
        '<td>' + badge(on, on ? 'Enabled' : 'Disabled', on ? 'on' : 'info') + '</td>' +
        '<td>' + (it.zend ? 'zend_extension' : 'extension') + '</td>' +
        '<td class="path" title="' + esc(it.source) + '">' + esc(it.source || '-') + '</td>' +
        '<td><button class="mini-btn" data-ext="' + esc(it.name) + '" data-enable="' + (!on) + '">' +
          (on ? 'Disable' : 'Enable') + '</button></td>' +
        '</tr>';
    }).join('');
    return '<div class="summary">' + esc(data.install || '') + ' ' + esc(data.version || '') +
      ' · ' + items.length + ' 个扩展 · php.ini: ' + esc(data.ini_path || '-') + '</div>' +
      '<table><thead><tr>' +
      '<th>Extension</th><th>State</th><th>Directive</th><th>Source</th><th>Action</th>' +
      '</tr></thead><tbody>' + rows + '</tbody></table>';
  }

  function renderExtensionDetail(data) {
    var rows = Object.keys(data.details || {}).map(function (k) {
      return '<tr><th>' + esc(k) + '</th><td>' + esc(data.details[k]) + '</td></tr>';
    }).join('');
    return '<div class="summary">' + esc(data.install || '') + ' ' + esc(data.version || '') +
      ' · <strong>' + esc(data.name) + '</strong> · php --ri ' + esc(data.name) +
      ' <button class="mini-btn" data-ext-back="1">返回扩展列表</button></div>' +
      (rows ? '<table class="detail">' + rows + '</table>' : '') +
      '<pre class="raw-output">' + esc(data.raw || '(no output)') + '</pre>';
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

  function renderPhpIni(data) {
    if (data.error) return '<div class="summary">' + esc(data.error) + '</div>';
    var items = (data.items || []).filter(function (it) {
      if (!iniFilter) return true;
      var needle = iniFilter.toLowerCase();
      return it.key.toLowerCase().indexOf(needle) >= 0 || String(it.value).toLowerCase().indexOf(needle) >= 0;
    }).sort(function (a, b) {
      return a.key.localeCompare(b.key);
    });
    var rows = items.map(function (it) {
      var editing = iniEditing === it.key;
      var valueCell = editing
        ? '<input class="ini-input" data-ini-input="' + esc(it.key) + '" value="' + esc(it.value) + '">'
        : '<code>' + esc(it.value) + '</code>';
      var actionCell = editing
        ? '<button class="mini-btn" data-ini-save="' + esc(it.key) + '">Save</button> ' +
          '<button class="mini-btn" data-ini-cancel="1">Cancel</button>'
        : '<button class="mini-btn" data-ini-edit="' + esc(it.key) + '">Edit</button>';
      return '<tr data-source="' + esc(it.source || '') + '">' +
        '<td><strong>' + esc(it.key) + '</strong></td>' +
        '<td>' + valueCell + '</td>' +
        '<td>' + badge(it.active, it.active ? 'Active' : 'Commented', it.active ? 'on' : 'info') + '</td>' +
        '<td class="path" title="' + esc(it.source) + '">' + esc(it.source ? it.source.split('/').pop() : '-') + ':' + it.line + '</td>' +
        '<td class="action">' + actionCell + '</td>' +
        '</tr>';
    }).join('');
    return '<div class="summary">' + esc(data.install || '') + ' ' + esc(data.version || '') +
      ' · ' + items.length + ' 项配置 · php.ini: ' + esc(data.ini_path || '-') +
      ' <input class="ini-search" data-ini-search="1" placeholder="筛选配置项…" value="' + esc(iniFilter) + '"></div>' +
      '<table><thead><tr>' +
      '<th>Directive</th><th>Value</th><th>State</th><th>Source</th><th>Action</th>' +
      '</tr></thead><tbody>' + rows + '</tbody></table>';
  }

  function renderRuntimeLibs(data) {
    if (data.error) return '<div class="summary">' + esc(data.error) + '</div>';
    var items = (data.items || []).slice().sort(function (a, b) {
      return a.kind.localeCompare(b.kind) || a.name.localeCompare(b.name) || a.path.localeCompare(b.path);
    });
    var rows = items.map(function (it) {
      var badges = badge(it.kind === 'phpx', 'libphpx', 'info') +
                   badge(it.kind === 'php', 'libphp') +
                   badge(it.current, 'current', 'on');
      return '<tr>' +
        '<td><strong>' + esc(it.name) + '</strong><br>' + badges + '</td>' +
        '<td>' + esc(it.version || '-') + '</td>' +
        '<td class="num">' + Math.round(it.size / 1024) + ' KB</td>' +
        '<td class="path" title="' + esc(it.path) + '">' + esc(it.path) + '</td>' +
        '<td>' + esc(it.source) + '</td>' +
        '</tr>';
    }).join('');
    return '<div class="summary">发现 ' + items.length + ' 个运行时库 · PHP ' + esc(data.php_version || '') +
      ' · PHPX_HOME: ' + esc(data.phpx_home || '-') +
      ' · LD_LIBRARY_PATH: ' + esc(data.ld_library_path || '-') + '</div>' +
      '<table><thead><tr>' +
      '<th>Library</th><th>Version</th><th>Size</th><th>Path</th><th>Source</th>' +
      '</tr></thead><tbody>' + rows + '</tbody></table>';
  }

  function renderSwoole(data) {
    if (data.error) return '<div class="summary">' + esc(data.error) + '</div>';
    var summary = '<div class="summary">' + esc(data.install || '') + ' ' + esc(data.version || '') +
      ' · Swoole ' + esc(data.swoole_version || (data.enabled ? 'unknown' : 'not enabled')) +
      ' · ' + badge(data.enabled, data.enabled ? 'Enabled' : 'Disabled', data.enabled ? 'on' : 'info') +
      ' · 当前进程: ' + (data.current_loaded ? '已加载' : '未加载') +
      ' · ' + esc(data.so_path || '-') + '</div>';
    var detailRows = Object.keys(data.details || {}).map(function (k) {
      return '<tr><th>' + esc(k) + '</th><td>' + esc(data.details[k]) + '</td></tr>';
    }).join('');
    var installRows = (data.installs || []).map(function (it) {
      return '<tr>' +
        '<td><strong>' + esc(it.name) + '</strong></td>' +
        '<td>' + esc(it.version) + '</td>' +
        '<td>' + badge(it.enabled, it.enabled ? 'Enabled' : 'Disabled', it.enabled ? 'on' : 'info') + '</td>' +
        '<td class="path" title="' + esc(it.so_path || '') + '">' + esc(it.so_path || '-') + '</td>' +
        '</tr>';
    }).join('');
    return summary +
      (detailRows ? '<table class="detail">' + detailRows + '</table>' : '') +
      '<div class="summary">各安装的 Swoole 扩展</div>' +
      '<table><thead><tr><th>Install</th><th>PHP</th><th>State</th><th>swoole.so</th></tr></thead><tbody>' +
      installRows + '</tbody></table>';
  }

  function renderFpm(data) {
    if (data.error) return '<div class="summary">' + esc(data.error) + '</div>';
    var controls = data.fpm_binary
      ? (data.running
          ? '<button class="mini-btn" data-fpm-stop="1">Stop</button>'
          : '<button class="mini-btn" data-fpm-start="1">Start</button>')
      : '';
    var summary = '<div class="summary">' + esc(data.install || '') + ' ' + esc(data.version || '') +
      ' · ' + badge(data.running, data.running ? 'Running' : 'Stopped', data.running ? 'on' : 'info') +
      (data.master_pid ? ' · Master PID ' + data.master_pid : '') +
      ' · ' + esc(data.fpm_binary || 'no php-fpm binary') +
      (controls ? ' ' + controls : '') +
      ' <button class="mini-btn" data-open-logs="fpm">查看 FPM 日志</button></div>';
    var fields = [
      ['FPM Binary', data.fpm_binary], ['php-fpm.conf', data.conf_path],
      ['Pool Conf', data.pool_conf_path], ['Running', data.running ? 'yes' : 'no'],
      ['Master PID', data.master_pid], ['Master Command', data.master_cmd],
      ['Config Test', data.config_test]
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
      var editing = fpmEditing === it.key;
      var valueCell = editing
        ? '<input class="ini-input" data-fpm-input="' + esc(it.key) + '" value="' + esc(it.value) + '">'
        : '<code>' + esc(it.value) + '</code>';
      var actionCell = editing
        ? '<button class="mini-btn" data-fpm-save="' + esc(it.key) + '">Save</button> ' +
          '<button class="mini-btn" data-fpm-cancel="1">Cancel</button>'
        : '<button class="mini-btn" data-fpm-edit="' + esc(it.key) + '">Edit</button>';
      return '<tr data-source="' + esc(it.source || '') + '">' +
        '<td><strong>' + esc(it.key) + '</strong></td>' +
        '<td>' + valueCell + '</td>' +
        '<td>' + badge(it.active, it.active ? 'Active' : 'Commented', it.active ? 'on' : 'info') + '</td>' +
        '<td class="path" title="' + esc(it.source) + '">' + esc(it.source ? it.source.split('/').pop() : '-') + ':' + it.line + '</td>' +
        '<td class="action">' + actionCell + '</td>' +
        '</tr>';
    }).join('');
    var cfgSection = data.config_items
      ? '<div class="summary">PHP-FPM 配置（' + cfgItems.length + ' 项 · 修改后需 reload php-fpm 生效）' +
        ' <input class="ini-search" data-fpm-search="1" placeholder="筛选配置项…" value="' + esc(fpmFilter) + '"></div>' +
        '<table><thead><tr><th>Directive</th><th>Value</th><th>State</th><th>Source</th><th>Action</th></tr></thead><tbody>' +
        cfgRows + '</tbody></table>'
      : '';
    return summary + '<table class="detail">' + detailRows + '</table>' +
      '<div class="summary">带 php-fpm 的安装 · 启停仅作用于当前选中安装对应的 master 进程</div>' +
      '<table><thead><tr><th>Install</th><th>PHP</th><th>State</th><th>Master PID</th><th>Binary</th></tr></thead><tbody>' +
      installRows + '</tbody></table>' + cfgSection;
  }

  function renderNginx(data) {
    if (data.error) return '<div class="summary">' + esc(data.error) + '</div>';
    var summary = '<div class="summary">Nginx · ' +
      badge(data.running, data.running ? 'Running' : 'Stopped', data.running ? 'on' : 'info') +
      (data.master_pid ? ' · Master PID ' + data.master_pid : '') +
      ' <button class="mini-btn" data-open-logs="nginx">查看 Nginx 日志</button></div>';
    var fields = [
      ['Binary', data.binary], ['nginx.conf', data.conf_path],
      ['Running', data.running ? 'yes' : 'no'],
      ['Master PID', data.master_pid], ['Master Command', data.master_cmd],
      ['Config Test', data.config_test]
    ];
    var rows = fields.map(function (f) {
      return '<tr><th>' + esc(f[0]) + '</th><td>' +
        esc(String(f[1] === undefined || f[1] === null || f[1] === '' ? '-' : f[1])) + '</td></tr>';
    }).join('');
    return summary + '<table class="detail">' + rows + '</table>' +
      '<div class="summary">Nginx 与 PHP-FPM 同属 Service · error / access log 可在 Logs 查看</div>';
  }

  function renderLogs(data) {
    if (data.error) return '<div class="summary">' + esc(data.error) + '</div>';
    var cats = [['', '全部'], ['nginx', 'Nginx'], ['fpm', 'PHP-FPM'], ['php', 'PHP']];
    var catBtns = cats.map(function (c) {
      return '<button class="mini-btn log-cat' + (logCategory === c[0] ? ' active' : '') +
        '" data-log-cat="' + c[0] + '">' + c[1] + '</button>';
    }).join(' ');
    var sources = (data.sources || []).filter(function (it) {
      return !logCategory || it.category === logCategory;
    });
    var sourceBtns = sources.map(function (it) {
      var active = it.path === data.selected;
      return '<button class="log-source' + (active ? ' active' : '') + '" data-log-source="' + esc(it.path) + '">' +
        '<strong>' + esc(it.label) + '</strong>' +
        '<span class="log-cat-tag">' + esc(String(it.category || 'php').toUpperCase()) + '</span>' +
        (it.exists ? '' : ' <span class="log-missing">missing</span>') +
        '<span class="log-path" title="' + esc(it.path) + '">' + esc(it.path) + '</span></button>';
    }).join('') || '<span class="log-missing">未发现日志文件</span>';
    var linesOpts = [100, 200, 500, 1000].map(function (n) {
      return '<option value="' + n + '"' + (Number(data.lines) === n ? ' selected' : '') + '>' + n + ' 行</option>';
    }).join('');
    var nginxInfo = data.nginx
      ? ' · Nginx ' + (data.nginx.running ? 'Running' : 'Stopped') +
        (data.nginx.conf_path ? ' (' + esc(data.nginx.conf_path) + ')' : '')
      : '';
    var rawLines = String(data.content || '').split('\n');
    var needle = logFilter.toLowerCase();
    var shown = needle
      ? rawLines.filter(function (line) { return line.toLowerCase().indexOf(needle) >= 0; })
      : rawLines;
    var counter = needle ? ' · 匹配 ' + shown.length + '/' + rawLines.length + ' 行' : '';
    return '<div class="summary">' + esc(data.install || '') + ' ' + esc(data.version || '') + nginxInfo +
      ' · 当前: ' + esc(data.selected || '无') + counter +
      ' <select class="log-lines" data-log-lines="1">' + linesOpts + '</select>' +
      ' <button class="mini-btn" data-log-refresh="1">刷新</button>' +
      ' <input class="log-filter" data-log-filter="1" placeholder="过滤内容…" value="' + esc(logFilter) + '">' +
      ' <span style="margin-left:10px">' + catBtns + '</span></div>' +
      '<div class="log-toolbar">' + sourceBtns + '</div>' +
      '<pre class="log-output">' + esc(shown.join('\n') || (needle ? '(无匹配行)' : '(空日志或未找到文件)')) + '</pre>';
  }

  function cmdPayload(cmd) {
    var p = ['php_list', 'app_info', 'runtime_libs', 'nginx_status'].indexOf(cmd) >= 0 ? {} : payload();
    if (cmd === 'logs') {
      if (logSource) p.source = logSource;
      if (logCategory) p.category = logCategory;
      p.lines = logLines;
    }
    return p;
  }

  function render(data) {
    iniData = data;
    if (current === 'app_info') panel.innerHTML = renderOverview(data);
    else if (current === 'php_list') panel.innerHTML = renderPhpList(data);
    else if (current === 'runtimes') panel.innerHTML = renderRuntimes(data);
    else if (current === 'extension_list') panel.innerHTML = renderExtensions(data);
    else if (current === 'php_detail') panel.innerHTML = renderDetail(data);
    else if (current === 'nginx_status') panel.innerHTML = renderNginx(data);
    else if (current === 'phpini_get') panel.innerHTML = renderPhpIni(data);
    else if (current === 'runtime_libs') panel.innerHTML = renderRuntimeLibs(data);
    else if (current === 'swoole_status') panel.innerHTML = renderSwoole(data);
    else if (current === 'fpm_status') panel.innerHTML = renderFpm(data);
    else if (current === 'logs') panel.innerHTML = renderLogs(data);
    else panel.textContent = JSON.stringify(data, null, 2);
  }

  function load(cmd, force) {
    current = cmd;
    var p = cmdPayload(cmd);
    if (force) p.refresh = true;
    if (!force && cmd === 'app_info' && overviewCache) {
      render(overviewCache);
    } else {
      panel.textContent = '正在加载…';
    }
    invoke(cmd, p)
      .then(function (data) {
        if (data && data.version) {
          document.getElementById('app-version').textContent = 'TypePHP FlyEnv v' + data.version;
        }
        if (cmd === 'app_info') overviewCache = data;
        render(data);
      }, function (err) {
        panel.textContent = '错误: ' + err.message;
      });
  }

  function select(cmd, label) {
    nav.querySelectorAll('button').forEach(function (b) {
      b.classList.toggle('active', b.getAttribute('data-cmd') === cmd);
    });
    document.querySelectorAll('.tabs .tab').forEach(function (b) {
      b.classList.toggle('active', b.getAttribute('data-cmd') === cmd);
    });
    var navBtn = document.querySelector('#nav button[data-cmd="' + cmd + '"] .nav-label');
    title.textContent = label || (navBtn ? navBtn.textContent : cmd);
    load(cmd);
  }

  nav.addEventListener('click', function (e) {
    var btn = e.target.closest('button[data-cmd]');
    if (btn) select(btn.getAttribute('data-cmd'));
  });

  document.querySelectorAll('.tabs .tab').forEach(function (btn) {
    btn.addEventListener('click', function () { select(btn.getAttribute('data-cmd')); });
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
      if (iniData) renderPhpIni(iniData);
      var box = panel.querySelector('input[data-ini-search]');
      if (box) {
        box.focus();
        box.setSelectionRange(caret, caret);
      }
    } else if (e.target.matches('input[data-log-filter]')) {
      logFilter = e.target.value;
      var pos = e.target.selectionStart;
      if (iniData) renderLogs(iniData);
      var filterBox = panel.querySelector('input[data-log-filter]');
      if (filterBox) {
        filterBox.focus();
        filterBox.setSelectionRange(pos, pos);
      }
    } else if (e.target.matches('input[data-fpm-search]')) {
      fpmFilter = e.target.value;
      var fpos = e.target.selectionStart;
      if (fpmData) renderFpm(fpmData);
      var fbox = panel.querySelector('input[data-fpm-search]');
      if (fbox) {
        fbox.focus();
        fbox.setSelectionRange(fpos, fpos);
      }
    }
  });

  panel.addEventListener('change', function (e) {
    if (e.target.matches('select[data-log-lines]')) {
      logLines = parseInt(e.target.value, 10) || 200;
      load('logs');
    }
  });

  panel.addEventListener('click', function (e) {
    var cmdBtn = e.target.closest('button[data-cmd]');
    if (cmdBtn) {
      select(cmdBtn.getAttribute('data-cmd'));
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
      select('logs', '日志');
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
      invoke('extension_detail', dp).then(function (res) {
        if (res.ok) renderExtensionDetail(res);
        else panel.textContent = '错误: ' + (res.error || 'detail failed');
      }, function (err) {
        panel.textContent = '错误: ' + err.message;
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
      fpmBtn.disabled = true;
      invoke(isStart ? 'fpm_start' : 'fpm_stop', payload()).then(function (res) {
        if (res.ok) {
          load('fpm_status');
        } else {
          panel.textContent = '错误: ' + (res.error || 'fpm control failed') +
            (res.output ? '\n' + res.output : '');
        }
      }, function (err) {
        panel.textContent = '错误: ' + err.message;
      });
      return;
    }
    var fpmEdit = e.target.closest('button[data-fpm-edit]');
    if (fpmEdit) {
      fpmEditing = fpmEdit.getAttribute('data-fpm-edit');
      if (fpmData) renderFpm(fpmData);
      var fpmInput = panel.querySelector('input[data-fpm-input]');
      if (fpmInput) fpmInput.focus();
      return;
    }
    if (e.target.closest('button[data-fpm-cancel]')) {
      fpmEditing = '';
      if (fpmData) renderFpm(fpmData);
      return;
    }
    var fpmSave = e.target.closest('button[data-fpm-save]');
    if (fpmSave) {
      var fkey = fpmSave.getAttribute('data-fpm-save');
      var frow = fpmSave.closest('tr');
      var finput = panel.querySelector('input[data-fpm-input]');
      var fp = payload();
      fp.file = frow ? frow.getAttribute('data-source') : '';
      fp.key = fkey;
      fp.value = finput ? finput.value : '';
      fpmSave.disabled = true;
      invoke('fpm_config_set', fp).then(function (res) {
        fpmEditing = '';
        if (res.ok && fpmData) renderFpm(Object.assign({}, fpmData, {config_items: res.items}));
        else panel.textContent = '错误: ' + (res.error || 'FPM config update failed');
      }, function (err) {
        panel.textContent = '错误: ' + err.message;
      });
      return;
    }
    var edit = e.target.closest('button[data-ini-edit]');
    if (edit) {
      iniEditing = edit.getAttribute('data-ini-edit');
      if (iniData) renderPhpIni(iniData);
      var input = panel.querySelector('input[data-ini-input]');
      if (input) input.focus();
      return;
    }
    if (e.target.closest('button[data-ini-cancel]')) {
      iniEditing = '';
      if (iniData) renderPhpIni(iniData);
      return;
    }
    var save = e.target.closest('button[data-ini-save]');
    if (save) {
      var key = save.getAttribute('data-ini-save');
      var row = save.closest('tr');
      var inputEl = panel.querySelector('input[data-ini-input]');
      var p = payload();
      p.file = row ? row.getAttribute('data-source') : '';
      p.key = key;
      p.value = inputEl ? inputEl.value : '';
      save.disabled = true;
      invoke('phpini_set', p).then(function (res) {
        iniEditing = '';
        if (res.ok) {
          renderPhpIni(Object.assign({}, iniData, {items: res.items, ini_path: res.ini}));
        } else {
          panel.textContent = '错误: ' + (res.error || 'update failed');
        }
      }, function (err) {
        panel.textContent = '错误: ' + err.message;
      });
      return;
    }
    var toggle = e.target.closest('button[data-ext]');
    if (toggle) {
      var name = toggle.getAttribute('data-ext');
      var enable = toggle.getAttribute('data-enable') === 'true';
      var p = payload();
      p.name = name;
      p.enable = enable;
      toggle.disabled = true;
      invoke('extension_toggle', p).then(function (res) {
        if (res.ok) renderExtensions({install: res.install, items: res.items});
        else panel.textContent = '错误: ' + (res.error || 'toggle failed');
      }, function (err) {
        panel.textContent = '错误: ' + err.message;
      });
      return;
    }
    var row = e.target.closest('tr[data-path]');
    if (row) {
      selectInstall(row.getAttribute('data-path'));
      updateSelector();
      select('php_detail', 'PHP Detail');
    }
  });

  document.getElementById('header-icons').addEventListener('click', function () { load(current, true); });
  document.querySelector('.card-head .icon').addEventListener('click', function () { load(current, true); });

  window.addEventListener('DOMContentLoaded', function () {
    select('php_list', 'PHP');
    invoke('app_info', {}).then(function (data) { overviewCache = data; }, function () {});
  });
})();
