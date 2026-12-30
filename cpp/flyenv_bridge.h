/*
 * FlyEnv application bridge layer.
 *
 * Built on top of the reusable cpp/webview.h C ABI. Owns everything specific
 * to the FlyEnv app: asset scope lookup,
 * native event routing, WebView self-test and PHP bindings declared in
 * cpp/webview.stub.php. Platform backends never include this header.
 */
#ifndef TYPEPHP_FLYENV_BRIDGE_H
#define TYPEPHP_FLYENV_BRIDGE_H

#include "webview.h"

#include "webview_ipc.h"

#ifdef __cplusplus
#include <phpx.h>

/* PHP-callable bindings matching cpp/webview.stub.php. */
php::Int php_webview_open(php::String title, php::String html, php::Int width,
                          php::Int height, php::String dispatcher);
void php_webview_emit(php::String event, php::String payload_json);
void php_webview_on_event(php::String handler);
void php_webview_close(php::Int force);
void php_webview_hide();
void php_webview_quit();
void php_webview_dialog_open(php::String title, php::String default_dir,
                             php::String filters_json, php::Int multiple);
void php_webview_dialog_select_dir(php::String title, php::String default_dir);
void php_webview_dialog_save(php::String title, php::String default_path,
                             php::String filters_json);
void php_webview_dialog_message(php::String title, php::String message, php::Int kind);
void php_webview_dialog_confirm(php::String title, php::String message);
void php_webview_navigate(php::String url);
void php_webview_set_csp(php::String csp);
void php_webview_focus();
void php_webview_tray_set_icon(php::String icon_data);
void php_webview_tray_set_tooltip(php::String tooltip);
void php_webview_tray_set_menu(php::String items_json);
void php_webview_tray_show();
void php_webview_tray_hide();
php::String php_webview_clipboard_read();
void php_webview_clipboard_write(php::String text);
void php_webview_notify(php::String title, php::String message);
void php_webview_set_initial_geometry(php::Int x, php::Int y, php::Int width,
                                      php::Int height, php::Int maximized);
#endif

#endif /* TYPEPHP_FLYENV_BRIDGE_H */
