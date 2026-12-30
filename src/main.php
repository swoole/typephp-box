<?php

function typephp_icon_url(string $name): string
{
    $ext = $name === 'logo' ? 'png' : 'svg';
    $aliases = ['refresh' => 'icon_refresh', 'more' => 'more1'];
    $base = $aliases[$name] ?? $name;
    return 'typephp://asset/ui/assets/' . $base . '.' . $ext;
}

function desktop_page(string $label): string
{
    $nav = new Navigation();
    $html = desktop_ui_read(__DIR__ . '/../ui', 'index.html');
    $css = desktop_ui_read(__DIR__ . '/../ui', 'style.css');
    $js = desktop_ui_read(__DIR__ . '/../ui', 'app.js');
    $html = str_replace('<!--NAV-->', $nav->renderButtons(), $html);
    $themeFile = typephp_box_dir() . '/theme';
    $theme = is_file($themeFile) ? trim((string)file_get_contents($themeFile)) : 'dark';
    if ($theme !== 'light') {
        $theme = 'dark';
    }
    $langFile = typephp_box_dir() . '/lang';
    $lang = is_file($langFile) ? trim((string)file_get_contents($langFile)) : 'zh';
    if ($lang !== 'en') {
        $lang = 'zh';
    }
    $html = str_replace(
        '<html lang="zh-CN">',
        '<html lang="' . $lang . '" data-theme="' . $theme . '" data-lang="' . $lang . '">',
        $html
    );
    $installFile = typephp_box_dir() . '/install';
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
        'vue',
    ];
    $iconMap = [];
    foreach ($icons as $icon) {
        $uri = typephp_icon_url($icon);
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
    return $html;
}

function main(): void
{
    if (getenv('TYPEPHP_DESKTOP_SCHEMA') === '1') {
        desktop_print_schema(typephp_registry(), ['main']);
        return;
    }
    if (getenv('TYPEPHP_RELEASE_INFO') === '1') {
        $release = typephp_release_info();
        if (desktop_dev_build() === 1) {
            $release['development'] = true;
        }
        echo (string)json_encode($release) . "\n";
        return;
    }
    if (typephp_is_selftest()) {
        if (!typephp_run_selftests()) {
            exit(1);
        }
        return;
    }
    if (!typephp_box_prepare_data()) {
        throw new RuntimeException('Cannot prepare the TypePHP Box data directory');
    }
    $single = getenv('TYPEPHP_IPC_CMD');
    if ($single !== false) {
        $reply = typephp_dispatch((string)$single);
        typephp_async_cleanup_all();
        echo 'IPC_SINGLE=' . $reply . "\n";
        return;
    }
    $html = desktop_page('main');
    $windowFile = typephp_box_dir() . '/window';
    $width = 1180;
    $height = 760;
    webview_set_initial_geometry(-32000, -32000, $width, $height, 0);
    if (is_file($windowFile)) {
        $saved = json_decode((string)file_get_contents($windowFile), true);
        if (is_array($saved)) {
            $x = isset($saved['x']) ? (int)$saved['x'] : -32000;
            $y = isset($saved['y']) ? (int)$saved['y'] : -32000;
            $sw = isset($saved['width']) ? (int)$saved['width'] : $width;
            $sh = isset($saved['height']) ? (int)$saved['height'] : $height;
            if ($sw >= 640 && $sw <= 3840 && $sh >= 400 && $sh <= 2160) {
                $width = $sw;
                $height = $sh;
                $maximized = isset($saved['maximized']) && $saved['maximized'] === true ? 1 : 0;
                webview_set_initial_geometry($x, $y, $width, $height, $maximized);
            }
        }
    }
    if (typephp_box_run(typephp_release_name(), $html, false) === 1) {
        exit(1);
    }
}
