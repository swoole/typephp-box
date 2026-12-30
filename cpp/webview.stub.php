<?php

/** Declarations implemented in cpp/flyenv_bridge.cc (app bridge over framework/webview/webview.h) */
function webview_open(string $title, string $html, int $width, int $height, string $dispatcher): int {}
function webview_emit(string $event, string $payload_json): void {}
function webview_on_event(string $handler): void {}
function webview_close(int $force): void {}
function webview_hide(): void {}
function webview_quit(): void {}
function webview_navigate(string $url): void {}
function webview_set_csp(string $csp): void {}
function webview_focus(): void {}
function webview_tray_set_icon(string $icon_data): void {}
function webview_tray_set_tooltip(string $tooltip): void {}
function webview_tray_set_menu(string $items_json): void {}
function webview_tray_show(): void {}
function webview_tray_hide(): void {}
function webview_set_initial_geometry(int $x, int $y, int $width, int $height, int $maximized): void {}
