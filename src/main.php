<?php

function typephp_icon_data_uri(string $name): string
{
    $ext = $name === 'logo' ? 'png' : 'svg';
    $mime = $name === 'logo' ? 'image/png' : 'image/svg+xml';
    $aliases = ['refresh' => 'icon_refresh', 'more' => 'more1'];
    $base = $aliases[$name] ?? $name;
    $file = __DIR__ . '/../ui/assets/' . $base . '.' . $ext;
    $data = (string)file_get_contents($file);
    return 'data:' . $mime . ';base64,' . base64_encode($data);
}

function main(): void
{
    // Detached cache-warmup child launched after the GUI is up. Never opens a WebView.
    if (getenv('TYPEPHP_FLYENV_WARMUP') === '1') {
        typephp_preload_cache();
        return;
    }
    $nav = new Navigation();
    $html = (string)file_get_contents(__DIR__ . '/../ui/index.html');
    $css = (string)file_get_contents(__DIR__ . '/../ui/style.css');
    $js = (string)file_get_contents(__DIR__ . '/../ui/app.js');
    $html = str_replace('<!--NAV-->', $nav->renderButtons(), $html);
    $themeFile = typephp_home_dir() . '/.typephp/flyenv-theme';
    $theme = is_file($themeFile) ? trim((string)file_get_contents($themeFile)) : 'dark';
    if ($theme !== 'light') {
        $theme = 'dark';
    }
    $langFile = typephp_home_dir() . '/.typephp/flyenv-lang';
    $lang = is_file($langFile) ? trim((string)file_get_contents($langFile)) : 'zh';
    if ($lang !== 'en') {
        $lang = 'zh';
    }
    $html = str_replace(
        '<html lang="zh-CN">',
        '<html lang="' . $lang . '" data-theme="' . $theme . '" data-lang="' . $lang . '">',
        $html
    );
    $installFile = typephp_home_dir() . '/.typephp/flyenv-install';
    $initialInstall = is_file($installFile) ? trim((string)file_get_contents($installFile)) : '';
    if (strpos($initialInstall, '"') !== false || strpos($initialInstall, "\n") !== false
        || strpos($initialInstall, '<') !== false) {
        $initialInstall = '';
    }
    $html = str_replace('<body>', '<body data-install-path="' . $initialInstall . '">', $html);
    $html = str_replace('/*__STYLE__*/', $css, $html);
    $html = str_replace('/*__SCRIPT__*/', $js, $html);

    $icons = [
        'logo', 'module-icon', 'log', 'php', 'code', 'php-icon', 'nginx', 'extend',
        'config', 'link', 'swoole-cli', 'podman', 'host', 'Download', 'mysql',
        'play', 'stop', 'edit', 'delete', 'trash', 'save', 'add', 'close', 'back',
        'eye', 'eye-slash', 'terminal', 'fileinfo', 'env', 'tool', 'process',
        'expand', 'goback', 'ok', 'question', 'icon_refresh', 'nodejs', 'java',
        'Golang', 'rust', 'python', 'Ruby', 'perl', 'zig', 'flutter', 'deno',
        'bun', 'dotnet', 'erlang-logo', 'mariaDB', 'postgresql', 'redis',
        'Mongodb', 'clickhouse', 'minio', 'apache', 'caddy', 'frankenphp', 'more',
    ];
    $iconMap = [];
    foreach ($icons as $icon) {
        $uri = typephp_icon_data_uri($icon);
        $iconMap[$icon] = $uri;
        $html = str_replace(
            '<!--ICON:' . $icon . '-->',
            '<img class="icon" src="' . $uri . '" alt="">',
            $html
        );
    }
    $html = str_replace(
        '/*__ICONS__*/',
        '<script>window.typephpIcons=' . (string)json_encode($iconMap) . ';</script>',
        $html
    );
    // Static cache warmup runs in a detached child started by the UI; doing it
    // here would block the WebView window from appearing for several seconds.
    webview_open('TypePHP FlyEnv', $html, 1180, 760, 'typephp_dispatch');
}
