<?php

/** Declarations implemented in cpp/webview_bridge.cc */
function webview_open(string $title, string $html, int $width, int $height, string $dispatcher): int {}
function webview_emit(string $event, string $payload_json): void {}
function webview_on_event(string $handler): void {}
function webview_close(int $force): void {}
function webview_dialog_open(string $title, string $default_dir, string $filters_json, int $multiple): void {}
function webview_dialog_save(string $title, string $default_path, string $filters_json): void {}
function webview_dialog_message(string $title, string $message, int $kind): void {}
function webview_dialog_confirm(string $title, string $message): void {}
function webview_navigate(string $url): void {}
function webview_set_csp(string $csp): void {}
