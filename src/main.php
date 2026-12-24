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
    $nav = new Navigation();
    $html = (string)file_get_contents(__DIR__ . '/../ui/index.html');
    $css = (string)file_get_contents(__DIR__ . '/../ui/style.css');
    $js = (string)file_get_contents(__DIR__ . '/../ui/app.js');
    $html = str_replace('<!--NAV-->', $nav->renderButtons(), $html);
    $themeFile = (string)getenv('HOME') . '/.typephp/flyenv-theme';
    $theme = is_file($themeFile) ? trim((string)file_get_contents($themeFile)) : 'dark';
    if ($theme !== 'light') {
        $theme = 'dark';
    }
    $html = str_replace('<html lang="zh-CN">', '<html lang="zh-CN" data-theme="' . $theme . '">', $html);
    $installFile = (string)getenv('HOME') . '/.typephp/flyenv-install';
    $initialInstall = is_file($installFile) ? trim((string)file_get_contents($installFile)) : '';
    if (strpos($initialInstall, '"') !== false || strpos($initialInstall, "\n") !== false
        || strpos($initialInstall, '<') !== false) {
        $initialInstall = '';
    }
    $html = str_replace('<body>', '<body data-install-path="' . $initialInstall . '">', $html);
    $html = str_replace('/*__STYLE__*/', $css, $html);
    $html = str_replace('/*__SCRIPT__*/', $js, $html);

    $icons = ['logo', 'php', 'extend', 'config', 'refresh', 'more', 'Download'];
    foreach ($icons as $icon) {
        $html = str_replace(
            '<!--ICON:' . $icon . '-->',
            '<img class="icon" src="' . typephp_icon_data_uri($icon) . '" alt="">',
            $html
        );
    }
    typephp_preload_cache();
    webview_open('TypePHP FlyEnv', $html, 1180, 760, 'typephp_dispatch');
}
