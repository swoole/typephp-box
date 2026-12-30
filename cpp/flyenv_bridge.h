/*
 * FlyEnv application bridge layer.
 *
 * Built on top of the reusable framework/webview/webview.h C ABI. Owns everything specific
 * to the FlyEnv app: asset scope lookup,
 * native event routing, WebView self-test and PHP bindings declared in
 * cpp/webview.stub.php. Platform backends never include this header.
 */
#ifndef TYPEPHP_FLYENV_BRIDGE_H
#define TYPEPHP_FLYENV_BRIDGE_H

#include "../framework/core/window.h"
#include "../framework/webview/webview_ipc.h"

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
void php_webview_navigate(php::String url);
void php_webview_set_csp(php::String csp);
void php_webview_focus();
void php_webview_tray_set_icon(php::String icon_data);
void php_webview_tray_set_tooltip(php::String tooltip);
void php_webview_tray_set_menu(php::String items_json);
void php_webview_tray_show();
void php_webview_tray_hide();
void php_webview_set_initial_geometry(php::Int x, php::Int y, php::Int width,
                                      php::Int height, php::Int maximized);
#endif

#endif /* TYPEPHP_FLYENV_BRIDGE_H */
