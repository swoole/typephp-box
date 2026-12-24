(function () {
  var current = 'php_list';
  var selectedPath = '';
  var installs = [];
  var panel = document.getElementById('panel');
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

  function renderPhpList(data) {
    installs = data.items || [];
    if (!selectedPath && installs.length) selectedPath = installs[0].path;
    updateSelector();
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
        '<td><strong>' + esc(it.name) + '</strong></td>' +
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

  function render(data) {
    if (current === 'php_list') panel.innerHTML = renderPhpList(data);
    else if (current === 'extension_list') panel.innerHTML = renderExtensions(data);
    else if (current === 'php_detail') panel.innerHTML = renderDetail(data);
    else panel.textContent = JSON.stringify(data, null, 2);
  }

  function load(cmd) {
    current = cmd;
    panel.textContent = '正在加载…';
    invoke(cmd, ['php_list', 'app_info'].indexOf(cmd) >= 0 ? {} : payload())
      .then(function (data) {
        if (data && data.version) {
          document.getElementById('app-version').textContent = 'TypePHP FlyEnv v' + data.version;
        }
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
      selectedPath = selector.value;
      if (current !== 'php_list' && current !== 'app_info') load(current);
    });
  }

  panel.addEventListener('click', function (e) {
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
      selectedPath = row.getAttribute('data-path');
      updateSelector();
      select('php_detail', 'PHP Detail');
    }
  });

  document.getElementById('header-icons').addEventListener('click', function () { load(current); });
  document.querySelector('.card-head .icon').addEventListener('click', function () { load(current); });

  window.addEventListener('DOMContentLoaded', function () { select('php_list', 'PHP'); });
})();
