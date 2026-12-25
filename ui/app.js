(function () {
  var current = 'app_info';
  var selectedPath = document.body.getAttribute('data-install-path') || '';
  var installs = [];
  var iniData = null;
  var iniFilter = '';
  var iniEditing = '';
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
  var dbData = null;
  var dbRedisInfo = null;
  var dbRedisKeys = null;
  var dbRedisPattern = '*';
  var dbRedisValue = null;
  var dbSqlitePath = '';
  var dbSqliteResult = null;
  var dbFlushConfirm = '';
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
  var themeToggle = document.getElementById('theme-toggle');
  var THEME_KEY = 'typephp-flyenv-theme';

  function applyTheme(theme) {
    document.documentElement.setAttribute('data-theme', theme);
    if (themeToggle) {
      var label = themeToggle.querySelector('.theme-label');
      if (label) label.textContent = theme === 'light' ? '暗黑' : '明亮';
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
      '<span>' + esc(text || '暂无数据') + '</span></div>';
  }

  function listSearchBox(value, placeholder, attr) {
    return '<span class="list-search">' + icon('eye') +
      '<input type="text" ' + attr + ' placeholder="' + esc(placeholder || '搜索…') +
      '" value="' + esc(value || '') + '"></span>';
  }

  function refreshSpin(on) {
    document.querySelectorAll('.refresh-btn img').forEach(function (el) {
      el.classList.toggle('spinning', !!on);
    });
  }

  function invoke(cmd, payload) {
    return window.typephp.invoke(cmd, payload || {});
  }

  // Slow inventory reads run in a detached background shell job. The UI thread
  // polls job status every 5 seconds and clears the timer on done / failure.
  var asyncPolls = {};

  function renderLoadingState(title, message, options) {
    var opt = options || {};
    var icon = opt.error
      ? '<div class="async-icon-error">!</div>'
      : '<div class="async-spinner"></div>';
    var body = '<div class="async-desc">' + esc(message) + '</div>';
    if (opt.error) {
      if (opt.retryCmd) {
        body += '<button class="mini-btn async-retry" data-cmd="' + esc(opt.retryCmd) + '">重新加载</button>';
      }
    } else {
      if (opt.skeleton !== false) {
        body += '<div class="async-skeleton"><span style="width:88%"></span>' +
          '<span style="width:64%"></span><span style="width:76%"></span></div>';
      }
      if (opt.hint) {
        body += '<div class="async-hint">' + esc(opt.hint) + '</div>';
      }
    }
    return '<div class="async-state"><div class="async-card' + (opt.error ? ' is-error' : '') + '">' +
      icon + '<div class="async-title">' + esc(title) + '</div>' + body + '</div></div>';
  }

  function asyncInventoryTitle(kind) {
    if (kind === 'package_inventory') return '正在读取软件包清单';
    if (kind === 'service_inventory') return '正在读取服务列表';
    return '正在加载';
  }

  function stopAsyncPoll(key) {
    var poll = asyncPolls[key];
    if (poll && poll.timer) clearInterval(poll.timer);
    delete asyncPolls[key];
  }

  function startAsyncInventory(key, kind, message, onResult, force) {
    stopAsyncPoll(key);
    var poll = {seq: (asyncPolls[key] ? asyncPolls[key].seq : 0) + 1, timer: null, errors: 0};
    asyncPolls[key] = poll;
    var alive = function () {
      return current === key && asyncPolls[key] === poll;
    };
    var retryCmd = kind === 'package_inventory' ? 'apt' : 'systemd';
    var showError = function (text) {
      refreshSpin(false);
      panel.innerHTML = renderLoadingState('后台任务未完成', text, {error: true, retryCmd: retryCmd});
    };
    panel.innerHTML = renderLoadingState(asyncInventoryTitle(kind), message, {
      hint: '数据较多，后台读取完成后会自动刷新列表'
    });
    var req = {kind: kind};
    if (force) req.refresh = true;
    invoke('async_job_start', req).then(function (started) {
      if (!alive()) return;
      if (started.state === 'done') {
        onResult(started.result);
        return;
      }
      if (started.state === 'failed') {
        showError('后台任务失败: ' + (started.error || 'unknown error'));
        return;
      }
      var jobId = started.job_id;
      var tick = function () {
        if (!alive()) {
          clearInterval(poll.timer);
          delete asyncPolls[key];
          return;
        }
        invoke('async_job_status', {job_id: jobId}).then(function (st) {
          if (!alive()) return;
          if (st.state === 'done') {
            clearInterval(poll.timer);
            delete asyncPolls[key];
            onResult(st.result);
          } else if (st.state === 'failed') {
            clearInterval(poll.timer);
            delete asyncPolls[key];
            showError('后台任务失败: ' + (st.error || 'unknown error'));
          }
        }, function (err) {
          poll.errors++;
          if (poll.errors >= 3) {
            clearInterval(poll.timer);
            delete asyncPolls[key];
            showError('轮询后台任务失败: ' + err.message);
          }
        });
      };
      poll.timer = setInterval(tick, 5000);
    }, function (err) {
      if (alive()) showError('启动后台任务失败: ' + err.message);
    });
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
      (langBadges || '<span class="lang-empty">未检测到已安装运行时</span>') + '</div>';
    var cards = [
      ['系统', esc(os.distro || '-') + '<br>' + esc(os.uname || '-'), '', 'module-icon'],
      ['CPU', esc(cpu.model || '-') + '<br>' + (cpu.cores || 0) + 'C / ' + (cpu.logical || 0) + 'T', '', 'process'],
      ['内存', esc(mem.used_human || '-') + ' / ' + esc(mem.total_human || '-') +
        (mem.used_percent ? ' (' + mem.used_percent + '%)' : ''), '', 'module-icon'],
      isWindows
        ? ['Uptime', esc(up.human || '-'), '', 'expand']
        : ['Uptime / Load', esc(up.human || '-') + '<br>' +
          esc(up.load_1m || '-') + ' / ' + esc(up.load_5m || '-') + ' / ' + esc(up.load_15m || '-'), '', 'expand'],
      ['PHP 版本', String(data.php_installs || 0) + ' 个已安装', 'php_list', 'php'],
      ['语言运行时', langHtml, 'runtimes', 'code'],
      ['PHP-FPM', String(data.fpm_installs || 0) + ' 个安装带 FPM', 'fpm_status', 'php-icon'],
      ['Nginx', (nginx.running ? 'Running · PID ' + nginx.master_pid : 'Stopped') +
        (nginx.conf_path ? '<br>' + esc(nginx.conf_path) : ''), 'nginx_status', 'nginx'],
      ['Swoole', String(data.swoole_enabled || 0) + ' 个安装已启用', 'swoole_status', 'swoole-cli'],
      ['日志', String(data.log_sources || 0) + ' 个日志来源', 'logs', 'log'],
      ['Docker', '容器与镜像管理', 'docker', 'podman'],
      [data.os === 'Windows' ? 'Windows 服务' : 'Systemd', '服务状态与启停', 'systemd', 'host'],
      [data.os === 'Windows' ? 'winget / 程序' : 'apt', '软件包与升级管理', 'apt', 'Download'],
      ['数据库', '检测数据库客户端与服务', 'databases', 'mysql'],
      ['环境变量', String(Object.keys(data.env || {}).length) + ' 项（敏感项已脱敏）', '', 'env']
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
    }).join('') || '<tr><td colspan="2">无匹配环境变量</td></tr>';
    return '<div class="overview-grid">' + html + '</div>' +
      '<div class="summary">系统详情 · 安装目录: ' + esc(data.install_dir || '-') +
      ' · HOME: ' + esc(data.home || '-') + ' · IPv4: ' + esc(net.addresses || '-') + '</div>' +
      '<table class="detail">' + sysRows + '</table>' +
      '<div class="summary">磁盘挂载</div>' +
      '<table><thead><tr><th>Mount</th><th>Filesystem</th><th>Size</th><th>Used</th><th>Available</th><th>Use%</th></tr></thead><tbody>' +
      diskRows + '</tbody></table>' +
      '<div class="summary">网络接口（累计流量）</div>' +
      '<table><thead><tr><th>Interface</th><th>RX</th><th>TX</th><th>RX pkts</th><th>TX pkts</th></tr></thead><tbody>' +
      netRows + '</tbody></table>' +
      '<div class="summary">环境变量（' + envKeys.length + ' 项 · 含 TOKEN/SECRET/KEY/PASS 等名称的值已脱敏）' +
      ' <input class="ini-search" data-env-search="1" placeholder="筛选变量名或值…" value="' + esc(envFilter) + '"></div>' +
      '<table><thead><tr><th>Name</th><th>Value</th></tr></thead><tbody>' +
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
      var tools = (it.tools || []).map(function (t) {
        return '<div>' + esc(t.name) + ': ' + (t.installed ? esc(t.version || 'installed') : 'not installed') +
          (t.path ? ' <span class="path">(' + esc(t.path) + ')</span>' : '') + '</div>';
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
    return '<div class="list-toolbar"><div class="summary">已检测到 ' + (data.total || (data.items || []).length) +
      ' 种编程语言 / 运行时（仅展示实际安装项）</div>' +
      listSearchBox(runtimesFilter, '筛选语言或版本…', 'data-runtimes-search="1"') + '</div>' +
      (cards ? '<div class="overview-grid">' + cards + '</div>' : emptyState('没有匹配的语言运行时', 'code'));
  }

  function renderPhpList(data) {
    phpListData = data;
    installs = data.items || [];
    var found = false;
    for (var i = 0; i < installs.length; i++) {
      if (installs[i].path === selectedPath) { found = true; break; }
    }
    if (!found && installs.length) selectInstall(installs[0].path);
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
        '<td>' + esc(it.source_label) + '</td>' +
        '<td class="num">' + it.extension_count + '</td>' +
        '<td class="action">' + btn('fileinfo', '详情', ' data-php-detail="' + esc(it.path) + '"') + '</td>' +
        '</tr>';
    }).join('');
    return '<div class="list-toolbar"><div class="summary">已发现 ' + installs.length +
      ' 个已编译安装的 PHP · 扫描 /opt、~/.phpbrew/php、~/.typephp</div>' +
      listSearchBox(phpListFilter, '筛选版本、路径或来源…', 'data-php-list-search="1"') + '</div>' +
      (rows ? '<table><thead><tr>' +
        '<th>Version</th><th>Path</th><th>Env</th><th>Alias</th><th>Extensions</th><th>Action</th>' +
        '</tr></thead><tbody>' + rows + '</tbody></table>'
        : emptyState('没有匹配的 PHP 安装', 'php'));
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
        '<td>' + badge(on, on ? 'Enabled' : 'Disabled', on ? 'on' : 'info') + '</td>' +
        '<td>' + (it.zend ? 'zend_extension' : 'extension') + '</td>' +
        '<td class="path" title="' + esc(it.source) + '">' + esc(it.source || '-') + '</td>' +
        '<td>' + btn(on ? 'stop' : 'play', on ? 'Disable' : 'Enable',
          ' data-ext="' + esc(it.name) + '" data-enable="' + (!on) + '"') + '</td>' +
        '</tr>';
    }).join('');
    return '<div class="list-toolbar"><div class="summary">' + esc(data.install || '') + ' ' + esc(data.version || '') +
      ' · ' + items.length + ' / ' + (data.items || []).length +
      ' 个扩展 · php.ini: ' + esc(data.ini_path || '-') + '</div>' +
      listSearchBox(extensionsFilter, '筛选扩展名或来源…', 'data-extensions-search="1"') + '</div>' +
      (rows ? '<table><thead><tr>' +
        '<th>Extension</th><th>State</th><th>Directive</th><th>Source</th><th>Action</th>' +
        '</tr></thead><tbody>' + rows + '</tbody></table>'
        : emptyState('没有匹配的扩展', 'extend'));
  }

  function renderExtensionDetail(data) {
    var rows = Object.keys(data.details || {}).map(function (k) {
      return '<tr><th>' + esc(k) + '</th><td>' + esc(data.details[k]) + '</td></tr>';
    }).join('');
    return '<div class="summary">' + esc(data.install || '') + ' ' + esc(data.version || '') +
      ' · <strong>' + esc(data.name) + '</strong> · php --ri ' + esc(data.name) +
      ' ' + btn('back', '返回扩展列表', ' data-ext-back="1"') + '</div>' +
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
        ? btn('save', 'Save', ' data-ini-save="' + esc(it.key) + '"') + ' ' +
          btn('close', 'Cancel', ' data-ini-cancel="1"')
        : btn('edit', 'Edit', ' data-ini-edit="' + esc(it.key) + '"');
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
      ? (data.running ? btn('stop', 'Stop', ' data-fpm-stop="1"') : btn('play', 'Start', ' data-fpm-start="1"'))
      : '';
    var summary = '<div class="summary">' + esc(data.install || '') + ' ' + esc(data.version || '') +
      ' · ' + badge(data.running, data.running ? 'Running' : 'Stopped', data.running ? 'on' : 'info') +
      (data.master_pid ? ' · Master PID ' + data.master_pid : '') +
      ' · ' + esc(data.fpm_binary || 'no php-fpm binary') +
      (controls ? ' ' + controls : '') +
      ' ' + btn('log', '查看 FPM 日志', ' data-open-logs="fpm"') + '</div>';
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
        ? btn('save', 'Save', ' data-fpm-save="' + esc(it.key) + '"') + ' ' +
          btn('close', 'Cancel', ' data-fpm-cancel="1"')
        : btn('edit', 'Edit', ' data-fpm-edit="' + esc(it.key) + '"');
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
      ' ' + btn('log', '查看 Nginx 日志', ' data-open-logs="nginx"') + '</div>';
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
    var cats = [['', '全部', 'log'], ['nginx', 'Nginx', 'nginx'], ['fpm', 'PHP-FPM', 'php-icon'], ['php', 'PHP', 'php']];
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
      ' ' + btn('icon_refresh', '刷新', ' data-log-refresh="1"') +
      ' <input class="log-filter" data-log-filter="1" placeholder="过滤内容…" value="' + esc(logFilter) + '">' +
      ' <span style="margin-left:10px">' + catBtns + '</span></div>' +
      '<div class="log-toolbar">' + sourceBtns + '</div>' +
      '<pre class="log-output">' + esc(shown.join('\n') || (needle ? '(无匹配行)' : '(空日志或未找到文件)')) + '</pre>';
  }

  function renderDocker(data) {
    if (data.error) return '<div class="summary">' + esc(data.error) + '</div>';
    dockerData = data;
    var containers = data.containers || [];
    var images = data.images || [];
    var running = containers.filter(function (it) { return it.state === 'running'; }).length;
    var tabs = '<div class="summary">' +
      badge(data.available, data.available ? 'Docker ' + esc(data.version || '') : 'Docker 未安装', data.available ? 'on' : 'info') +
      ' · 容器 ' + containers.length + '（运行 ' + running + '） · 镜像 ' + images.length +
      ' ' + btn('podman', '容器', ' data-docker-view="containers"', dockerView === 'containers' ? 'active' : '') +
      ' ' + btn('module-icon', '镜像', ' data-docker-view="images"', dockerView === 'images' ? 'active' : '') +
      (data.error ? '<br>' + esc(data.error) : '') + '</div>';
    if (dockerView === 'logs') {
      var opts = [50, 100, 200, 500, 1000].map(function (n) {
        return '<option value="' + n + '"' + (Number(dockerLogLines) === n ? ' selected' : '') + '>' + n + ' 行</option>';
      }).join('');
      var rawLines = String(dockerLogsContent || '').split('\n');
      var needle = dockerLogFilter.toLowerCase();
      var shown = needle
        ? rawLines.filter(function (line) { return line.toLowerCase().indexOf(needle) >= 0; })
        : rawLines;
      var counter = needle ? ' · 匹配 ' + shown.length + '/' + rawLines.length + ' 行' : '';
      return tabs + '<div class="summary">容器 <strong>' + esc(dockerLogsTarget) + '</strong>' + counter +
        ' <select class="log-lines" data-docker-log-lines="1">' + opts + '</select>' +
        ' ' + btn('icon_refresh', '刷新', ' data-docker-logs-refresh="1"') +
        ' <input class="log-filter" data-docker-log-filter="1" placeholder="过滤日志…" value="' + esc(dockerLogFilter) + '"></div>' +
        '<pre class="log-output">' + esc(shown.join('\n') || '(无日志输出)') + '</pre>';
    }
    if (dockerView === 'images') {
      var pruneBtns = '<div class="summary">' +
        btn('trash', dockerPruneConfirm === 'dangling' ? '确认清理悬空镜像?' : '清理悬空镜像',
          ' data-docker-prune="dangling"', dockerPruneConfirm === 'dangling' ? 'active danger' : 'danger') + ' ' +
        btn('trash', dockerPruneConfirm === 'unused' ? '确认清理所有未使用镜像?' : '清理所有未使用镜像',
          ' data-docker-prune="unused"', dockerPruneConfirm === 'unused' ? 'active danger' : 'danger') +
        ' <span class="log-missing">删除操作不可撤销，需二次确认</span></div>';
      var imgRows = images.map(function (it) {
        var ref = it.repository !== '<none>' && it.tag !== '<none>'
          ? it.repository + ':' + it.tag : it.id;
        return '<tr><td><strong>' + esc(it.repository) + '</strong></td>' +
          '<td>' + esc(it.tag) + '</td><td><code>' + esc(it.id) + '</code></td>' +
          '<td>' + esc(it.size) + '</td>' +
          '<td class="action">' + btn('trash', 'Remove', ' data-docker-image-remove="' + esc(ref) + '"', 'danger') + '</td></tr>';
      }).join('') || '<tr><td colspan="5">无镜像</td></tr>';
      return tabs + pruneBtns +
        '<table><thead><tr><th>Repository</th><th>Tag</th><th>Image ID</th><th>Size</th><th>Action</th></tr></thead><tbody>' +
        imgRows + '</tbody></table>';
    }
    var rows = containers.map(function (it) {
      var targetAttr = ' data-target="' + esc(it.name) + '"';
      var ctl = (it.state === 'running'
        ? btn('stop', 'Stop', ' data-docker-ctrl="stop"' + targetAttr) + ' ' +
          btn('icon_refresh', 'Restart', ' data-docker-ctrl="restart"' + targetAttr)
        : btn('play', 'Start', ' data-docker-ctrl="start"' + targetAttr)) +
        ' ' + btn('log', 'Logs', ' data-docker-logs="' + esc(it.name) + '"');
      return '<tr><td><strong>' + esc(it.name) + '</strong><br><code>' + esc(it.id) + '</code></td>' +
        '<td>' + esc(it.image) + '</td>' +
        '<td>' + badge(it.state === 'running', esc(it.status), it.state === 'running' ? 'on' : 'info') + '</td>' +
        '<td class="path">' + esc(it.ports || '-') + '</td>' +
        '<td class="action">' + ctl + '</td></tr>';
    }).join('') || '<tr><td colspan="5">无容器</td></tr>';
    return tabs + '<table><thead><tr><th>Container</th><th>Image</th><th>Status</th><th>Ports</th><th>Action</th></tr></thead><tbody>' +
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
      badge(data.available, isWindows ? 'Windows 服务' : (isLaunchd ? 'launchd 只读' : (data.available ? 'Systemd' : 'systemctl 不可用')), data.available ? 'on' : 'info') +
      ' · 系统服务 ' + (counts.total || 0) + '（运行 ' + (counts.running || 0) + '，失败 ' + (counts.failed || 0) + '）' +
      (isWindows ? '' : ' · 用户服务 ' + (counts.user || 0)) +
      (isLaunchd
        ? ' · <span class="log-missing">macOS 使用 launchd，仅展示当前服务列表</span>'
        : (isWindows
          ? (data.can_admin ? '' : ' · <span class="log-missing">只读模式：Windows 服务启停需要管理员权限</span>')
          : (data.can_admin ? '' : ' · <span class="log-missing">只读模式：需要免密 sudo 才能操作系统服务</span>'))) +
      ' ' + btn('host', 'System', ' data-systemd-scope="system"', systemdScope === 'system' ? 'active' : '') +
      (isWindows ? '' : ' ' + btn('tool', 'User', ' data-systemd-scope="user"', systemdScope === 'user' ? 'active' : '')) +
      ' <input class="ini-search" data-systemd-search="1" placeholder="筛选服务…" value="' + esc(systemdFilter) + '"></div>';
    var rows = shown.map(function (it) {
      var active = it.sub === 'running' || it.active === 'active';
      var unitAttrs = ' data-unit="' + esc(it.unit) + '" data-scope="' + esc(it.scope) + '"';
      var ctl = isLaunchd ? '' : ((active
        ? btn('stop', 'Stop', ' data-service-ctrl="stop"' + unitAttrs) + ' '
        : btn('play', 'Start', ' data-service-ctrl="start"' + unitAttrs) + ' ') +
        btn('icon_refresh', 'Restart', ' data-service-ctrl="restart"' + unitAttrs));
      return '<tr><td><strong>' + esc(it.unit) + '</strong></td>' +
        '<td>' + badge(active, esc(it.active + ' / ' + it.sub), active ? 'on' : 'info') + '</td>' +
        '<td>' + esc(it.load) + '</td>' +
        '<td>' + esc(it.description) + '</td>' +
        '<td class="action">' + ctl + '</td></tr>';
    }).join('') || '<tr><td colspan="5">无匹配服务</td></tr>';
    var note = items.length > shown.length ? '<div class="summary">显示前 ' + shown.length + ' / ' + items.length + ' 项，请缩小筛选范围</div>' : '';
    return summary + '<table><thead><tr><th>Unit</th><th>State</th><th>Load</th><th>Description</th><th>Action</th></tr></thead><tbody>' +
      rows + '</tbody></table>' + note;
  }

  function renderApt(data) {
    if (data.error) return '<div class="summary">' + esc(data.error) + '</div>';
    aptData = data;
    var isBrew = data.manager === 'brew';
    var isWinget = data.manager === 'winget';
    var tabs = '<div class="summary">' +
      badge(data.available, isBrew
        ? (data.available ? 'Homebrew 可用' : 'brew 不可用')
        : (isWinget
          ? (data.available ? 'winget 可用' : 'winget 不可用')
          : (data.available ? 'apt 可用' : 'apt 不可用')), data.available ? 'on' : 'info') +
      ' · 已安装 ' + (data.installed_total || 0) + '（列表 ' + (data.packages || []).length + '）' +
      ' · 可升级 ' + (data.upgradable || []).length +
      (isBrew || isWinget || data.can_admin ? '' : ' · <span class="log-missing">只读模式：需要免密 sudo 才能安装/升级/卸载</span>') +
      ' ' + btn('module-icon', '已安装', ' data-apt-view="installed"', aptView === 'installed' ? 'active' : '') +
      ' ' + btn('Download', '可升级', ' data-apt-view="upgradable"', aptView === 'upgradable' ? 'active' : '') +
      ' ' + btn('tool', '搜索', ' data-apt-view="search"', aptView === 'search' ? 'active' : '') + '</div>';
    if (aptView === 'upgradable') {
      var upRows = (data.upgradable || []).map(function (it) {
        return '<tr><td><strong>' + esc(it.name) + '</strong></td>' +
          '<td>' + esc(it.installed || '-') + '</td>' +
          '<td>' + esc(it.candidate) + '</td>' +
          '<td>' + btn('Download', 'Upgrade', ' data-apt-ctrl="install" data-package="' + esc(it.name) + '"') + '</td></tr>';
      }).join('') || '<tr><td colspan="4">无可升级包（如列表为空请先更新索引）</td></tr>';
      return tabs + '<div class="summary">' +
        btn('icon_refresh', isWinget ? 'winget source update' : (isBrew ? 'brew update' : 'apt update'), ' data-apt-ctrl="update"') + ' ' +
        btn('Download', isWinget ? 'winget upgrade --all' : (isBrew ? 'brew upgrade' : 'apt upgrade -y'), ' data-apt-ctrl="upgrade"') + '</div>' +
        '<table><thead><tr><th>Package</th><th>Installed</th><th>Candidate</th><th>Action</th></tr></thead><tbody>' +
        upRows + '</tbody></table>';
    }
    if (aptView === 'search') {
      var searchRows = (aptSearchResults || []).map(function (it) {
        return '<tr><td><strong>' + esc(it.name) + '</strong></td>' +
          '<td>' + esc(it.description) + '</td>' +
          '<td class="action">' + btn('Download', 'Install', ' data-apt-ctrl="install" data-package="' +
          esc(it.name) + '"') + '</td></tr>';
      }).join('') || '<tr><td colspan="3">输入关键词后点击 Search</td></tr>';
      return tabs + '<div class="summary">' +
        '<input class="ini-search" data-apt-query="1" placeholder="包名关键词…" value="' + esc(aptQuery) + '">' +
        ' ' + btn('tool', 'Search', ' data-apt-do-search="1"') + '</div>' +
        '<table><thead><tr><th>Package</th><th>Description</th><th>Action</th></tr></thead><tbody>' +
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
        '<td class="action">' + btn('trash', 'Remove', ' data-apt-ctrl="remove" data-package="' +
        esc(it.name) + '"', 'danger') + '</td></tr>';
    }).join('') || '<tr><td colspan="4">无匹配包</td></tr>';
    return tabs + '<div class="summary"><input class="ini-search" data-apt-filter="1" placeholder="筛选已安装包…" value="' +
      esc(aptFilter) + '"></div>' +
      '<table><thead><tr><th>Package</th><th>Version</th><th>Description</th><th>Action</th></tr></thead><tbody>' +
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
    }).join('') || '<span class="log-missing">无匹配 key</span>';
    var dbsize = dbRedisKeys && dbRedisKeys.dbsize ? ' · DBSIZE ' + esc(dbRedisKeys.dbsize) : '';
    var valBlock = dbRedisValue
      ? '<div class="summary">Key: <strong>' + esc(dbRedisValue.key) + '</strong></div>' +
        '<pre class="raw-output">' + esc(dbRedisValue.value || '(empty)') + '</pre>'
      : '';
    return '<div class="summary">' + icon('redis', 'table-icon') + 'Redis 管理 · localhost:6379 ' +
      btn('icon_refresh', '刷新', ' data-db-redis-refresh="1"') + ' ' +
      btn('trash', dbFlushConfirm === '1' ? '确认清空当前库?' : 'FLUSHDB',
        ' data-db-redis-flush="1"', dbFlushConfirm === '1' ? 'active danger' : 'danger') + ' ' +
      '<input class="ini-search" data-db-redis-pattern="1" placeholder="KEYS 通配模式…" value="' + esc(dbRedisPattern) + '">' +
      ' ' + btn('tool', '查询 Keys', ' data-db-redis-keys="1"') + '</div>' +
      (metricRows ? '<table class="detail">' + metricRows + '</table>' : '') +
      '<div class="summary">Keys' + dbsize + '（最多显示 100 项）</div>' +
      '<div class="log-toolbar">' + keyBtns + '</div>' + valBlock;
  }

  function renderSqlitePanel() {
    var res = dbSqliteResult;
    var schemaBlock = res && res.ok
      ? '<div class="summary">表: ' + esc((res.tables || []).join(', ') || '(空库)') + '</div>' +
        '<pre class="raw-output">' + esc(res.schema || '(无 schema)') + '</pre>'
      : '';
    return '<div class="summary">' + icon('fileinfo', 'table-icon') + 'SQLite 文件检查（只读）' +
      ' <input class="ini-search" data-db-sqlite-path="1" placeholder="/path/to/app.db" value="' + esc(dbSqlitePath) + '">' +
      ' ' + btn('fileinfo', '查看 Schema', ' data-db-sqlite-inspect="1"') + '</div>' + schemaBlock;
  }

  function renderDatabases(data) {
    if (data.error) return '<div class="summary">' + esc(data.error) + '</div>';
    dbData = data;
    var items = data.items || [];
    var containers = data.containers || [];
    var rows = items.map(function (it) {
      return '<tr><td><strong>' + icon(DB_ICONS[it.id] || 'fileinfo', 'table-icon') + esc(it.label) + '</strong></td>' +
        '<td>' + (it.client ? '<code>' + esc(it.client) + '</code>' : '-') + '</td>' +
        '<td>' + esc(it.client_version || '-') + '</td>' +
        '<td>' + (it.port ? esc(it.port) + (it.listening ? ' · 监听中' : ' · 未监听') : '本地文件') + '</td>' +
        '<td>' + dbStatusBadge(it.status) + '</td>' +
        '<td class="path" title="' + esc(it.detail || '') + '">' + esc(it.detail || '-') + '</td></tr>';
    }).join('') || '<tr><td colspan="6">未检测到数据库客户端或服务</td></tr>';
    var html = '<div class="summary">已检测到 ' + items.length + ' 个数据库客户端 / 服务 · ' +
      containers.length + ' 个数据库容器（仅展示实际存在项）</div>' +
      '<table><thead><tr><th>Database</th><th>Client</th><th>Client Version</th><th>Port</th><th>Status</th><th>Detail</th></tr></thead><tbody>' +
      rows + '</tbody></table>';
    if (containers.length) {
      var crows = containers.map(function (c) {
        return '<tr><td><strong>' + icon('podman', 'table-icon') + esc(c.name) + '</strong></td><td>' + esc(c.image) + '</td>' +
          '<td class="path">' + esc(c.ports || '-') + '</td></tr>';
      }).join('');
      html += '<div class="summary">数据库容器（Docker）</div>' +
        '<table><thead><tr><th>Container</th><th>Image</th><th>Ports</th></tr></thead><tbody>' + crows + '</tbody></table>';
    }
    if (items.some(function (it) { return it.id === 'redis' && it.listening; })) {
      html += renderRedisPanel();
    }
    if (items.some(function (it) { return it.id === 'sqlite'; })) {
      html += renderSqlitePanel();
    }
    return html;
  }

  function cmdPayload(cmd) {
    var p = ['php_list', 'app_info', 'runtime_libs', 'nginx_status', 'docker', 'systemd', 'apt', 'databases'].indexOf(cmd) >= 0 ? {} : payload();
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
    else if (current === 'docker') panel.innerHTML = renderDocker(data);
    else if (current === 'systemd') panel.innerHTML = renderSystemd(data);
    else if (current === 'apt') panel.innerHTML = renderApt(data);
    else if (current === 'databases') panel.innerHTML = renderDatabases(data);
    else panel.textContent = JSON.stringify(data, null, 2);
  }

  function load(cmd, force) {
    current = cmd;
    refreshSpin(true);
    if (cmd !== 'apt' && cmd !== 'systemd') stopAsyncPoll(cmd);
    if (cmd === 'apt') {
      startAsyncInventory('apt', 'package_inventory',
        '正在后台读取包管理数据…（每 5 秒轮询状态）',
        function (data) { render(data); }, !!force);
      return;
    }
    if (cmd === 'systemd') {
      startAsyncInventory('systemd', 'service_inventory',
        '正在后台读取服务列表…（每 5 秒轮询状态）',
        function (data) { render(data); }, !!force);
      return;
    }
    var p = cmdPayload(cmd);
    if (force) p.refresh = true;
    if (!force && cmd === 'app_info' && overviewCache) {
      render(overviewCache);
    } else {
      panel.innerHTML = renderLoadingState('正在加载', '正在读取模块数据…', {skeleton: false});
    }
    invoke(cmd, p)
      .then(function (data) {
        if (data && data.version) {
          document.getElementById('app-version').textContent = 'TypePHP FlyEnv v' + data.version;
        }
        if (cmd === 'app_info') overviewCache = data;
        render(data);
      }, function (err) {
        refreshSpin(false);
        panel.innerHTML = renderLoadingState('加载失败', '错误: ' + err.message, {
          error: true, retryCmd: cmd
        });
      });
  }

  function select(cmd, label) {
    stopAsyncPoll(current);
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
    }
  });

  panel.addEventListener('change', function (e) {
    if (e.target.matches('select[data-log-lines]')) {
      logLines = parseInt(e.target.value, 10) || 200;
      load('logs');
    } else if (e.target.matches('select[data-docker-log-lines]')) {
      dockerLogLines = parseInt(e.target.value, 10) || 200;
      fetchDockerLogs(false);
    }
  });

  function showActionError(msg) {
    showToast(msg, 'error');
  }

  function fetchDockerLogs(force) {
    var p = {target: dockerLogsTarget, lines: dockerLogLines};
    if (force) p.refresh = true;
    invoke('docker_logs', p).then(function (res) {
      dockerLogsContent = res.ok ? (res.content || '(无日志输出)') :
        ('错误: ' + (res.error || res.content || '读取日志失败'));
      if (dockerData) panel.innerHTML = renderDocker(dockerData);
    }, function (err) {
      dockerLogsContent = '错误: ' + err.message;
      if (dockerData) panel.innerHTML = renderDocker(dockerData);
    });
  }

  panel.addEventListener('click', function (e) {
    var cmdBtn = e.target.closest('button[data-cmd]');
    if (cmdBtn) {
      select(cmdBtn.getAttribute('data-cmd'));
      return;
    }
    var dockerTab = e.target.closest('button[data-docker-view]');
    if (dockerTab) {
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
        else showActionError(res.error || res.output || 'docker 操作失败');
      }, function (err) {
        showActionError(err.message);
      });
      return;
    }
    var dockerLogsBtn = e.target.closest('button[data-docker-logs]');
    if (dockerLogsBtn) {
      dockerLogsTarget = dockerLogsBtn.getAttribute('data-docker-logs');
      dockerLogsContent = '正在加载…';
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
        else showActionError(res.error || res.output || '镜像删除失败');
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
        else showActionError(res.error || res.output || '镜像清理失败');
      }, function (err) {
        showActionError(err.message);
      });
      return;
    }
    var dbRedisRefresh = e.target.closest('button[data-db-redis-refresh]');
    if (dbRedisRefresh) {
      invoke('db_redis_info', {}).then(function (res) {
        dbRedisInfo = res;
        if (dbData) panel.innerHTML = renderDatabases(dbData);
      }, function (err) {
        showActionError(err.message);
      });
      return;
    }
    var dbRedisKeysBtn = e.target.closest('button[data-db-redis-keys]');
    if (dbRedisKeysBtn) {
      dbRedisKeysBtn.disabled = true;
      invoke('db_redis_keys', {pattern: dbRedisPattern}).then(function (res) {
        if (!res.ok) showActionError(res.error || 'redis keys 查询失败');
        else {
          dbRedisKeys = res;
          if (dbData) panel.innerHTML = renderDatabases(dbData);
        }
      }, function (err) {
        showActionError(err.message);
      });
      return;
    }
    var dbRedisKey = e.target.closest('button[data-db-redis-key]');
    if (dbRedisKey) {
      dbRedisValue = null;
      invoke('db_redis_get', {key: dbRedisKey.getAttribute('data-db-redis-key')}).then(function (res) {
        if (!res.ok) showActionError(res.error || 'redis get 失败');
        else {
          dbRedisValue = res;
          if (dbData) panel.innerHTML = renderDatabases(dbData);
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
        if (dbData) panel.innerHTML = renderDatabases(dbData);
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
        } else showActionError(res.error || res.output || 'FLUSHDB 失败');
      }, function (err) {
        showActionError(err.message);
      });
      return;
    }
    var dbSqliteBtn = e.target.closest('button[data-db-sqlite-inspect]');
    if (dbSqliteBtn) {
      dbSqliteBtn.disabled = true;
      invoke('db_sqlite_inspect', {path: dbSqlitePath}).then(function (res) {
        if (!res.ok) showActionError(res.error || 'SQLite 检查失败');
        else {
          dbSqliteResult = res;
          if (dbData) panel.innerHTML = renderDatabases(dbData);
        }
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
        else showActionError(res.error || res.output || 'service 操作失败');
      }, function (err) {
        showActionError(err.message);
      });
      return;
    }
    var aptTab = e.target.closest('button[data-apt-view]');
    if (aptTab) {
      aptView = aptTab.getAttribute('data-apt-view');
      if (aptData) panel.innerHTML = renderApt(aptData);
      return;
    }
    var aptSearchBtn = e.target.closest('button[data-apt-do-search]');
    if (aptSearchBtn) {
      aptSearchBtn.disabled = true;
      invoke('apt_search', {q: aptQuery}).then(function (res) {
        aptSearchResults = res.items || [];
        if (!res.ok) showActionError(res.error || 'apt 搜索失败');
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
        else showActionError(res.error || res.output || 'apt 操作失败');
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
        if (res.ok) panel.innerHTML = renderExtensionDetail(res);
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
        if (res.ok && fpmData) panel.innerHTML = renderFpm(Object.assign({}, fpmData, {config_items: res.items}));
        else panel.textContent = '错误: ' + (res.error || 'FPM config update failed');
      }, function (err) {
        panel.textContent = '错误: ' + err.message;
      });
      return;
    }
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
          showToast('配置已保存', 'ok');
          panel.innerHTML = renderPhpIni(Object.assign({}, iniData, {items: res.items, ini_path: res.ini}));
        } else {
          showActionError(res.error || 'update failed');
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
        if (res.ok) {
          showToast('扩展状态已更新', 'ok');
          panel.innerHTML = renderExtensions({install: res.install, items: res.items});
        } else {
          showActionError(res.error || 'toggle failed');
        }
      }, function (err) {
        showActionError(err.message);
      });
      return;
    }
    var phpDetail = e.target.closest('button[data-php-detail]');
    if (phpDetail) {
      selectInstall(phpDetail.getAttribute('data-php-detail'));
      updateSelector();
      select('php_detail', 'PHP Detail');
      return;
    }
    var row = e.target.closest('tr[data-path]');
    if (row) {
      selectInstall(row.getAttribute('data-path'));
      updateSelector();
      select('php_detail', 'PHP Detail');
    }
  });

  var refreshBtns = document.querySelectorAll('.refresh-btn');
  refreshBtns.forEach(function (el) {
    el.addEventListener('click', function () { load(current, true); });
  });

  window.addEventListener('DOMContentLoaded', function () {
    select('php_list', 'PHP');
    invoke('app_info', {}).then(function (data) { overviewCache = data; }, function () {});
  });
})();
