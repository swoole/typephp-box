/*
 * FlyEnv application bridge layer.
 *
 * Built on top of the reusable cpp/webview.h C ABI. Owns everything specific
 * to the FlyEnv app: the window.typephp JSON IPC protocol, asset scope lookup,
 * native event routing, headless self-test and PHP bindings declared in
 * cpp/webview.stub.php. Platform backends never include this header.
 */
#ifndef TYPEPHP_FLYENV_BRIDGE_H
#define TYPEPHP_FLYENV_BRIDGE_H

#include "webview.h"

#ifdef __cplusplus
extern "C" {
#endif

/* Name of the WebView message handler bound by the FlyEnv app. */
#define FLYENV_IPC_HANDLER "typephp"

/* JSON IPC bridge injected via webview_set_init_script() before page HTML. */
#define FLYENV_BRIDGE_JS_IMPL(POST) \
    "(function(){" \
    "  if (window.typephp) return;" \
    "  var seq = 0, pending = {}, listeners = {}, earlyEvents = {};" \
    "  function settle(id, ok, value) {" \
    "    var p = pending[id]; if (!p) return;" \
    "    delete pending[id];" \
    "    if (p.timer) clearTimeout(p.timer);" \
    "    if (ok) p.resolve(value); else p.reject(value);" \
    "  }" \
    "  window.typephp = {" \
    "    invoke: function(cmd, payload, opts) {" \
    "      var id = ++seq, opt = opts || {};" \
    "      return new Promise(function(resolve, reject) {" \
    "        pending[id] = {resolve: resolve, reject: reject, timer: null};" \
    "        if (opt.timeout > 0) {" \
    "          pending[id].timer = setTimeout(function(){" \
    "            settle(id, false, new Error('IPC timeout: ' + cmd));" \
    "          }, opt.timeout);" \
    "        }" \
    "        if (opt.signal) {" \
    "          if (opt.signal.aborted) {" \
    "            settle(id, false, new Error('IPC aborted: ' + cmd)); return;" \
    "          }" \
    "          opt.signal.addEventListener('abort', function(){" \
    "            settle(id, false, new Error('IPC aborted: ' + cmd));" \
    "          }, {once: true});" \
    "        }" \
    "        try { " POST "(" \
    "          JSON.stringify({id: id, cmd: cmd, payload: payload || {}," \
    "                          origin: location.href}));" \
    "        } catch (e) { settle(id, false, e); }" \
    "      });" \
    "    }," \
    "    on: function(event, cb) {" \
    "      var list = (listeners[event] = listeners[event] || []);" \
    "      if (list.indexOf(cb) === -1) list.push(cb);" \
    "      var queued = earlyEvents[event];" \
    "      if (queued) {" \
    "        delete earlyEvents[event];" \
    "        for (var i = 0; i < queued.length; i++) {" \
    "          try { cb(queued[i]); } catch (e) {}" \
    "        }" \
    "      }" \
    "      return function() { window.typephp.off(event, cb); };" \
    "    }," \
    "    off: function(event, cb) {" \
    "      var list = listeners[event]; if (!list) return;" \
    "      if (!cb) { delete listeners[event]; return; }" \
    "      for (var i = list.length - 1; i >= 0; i--) {" \
    "        if (list[i] === cb) list.splice(i, 1);" \
    "      }" \
    "    }," \
    "    _emit: function(event, payload) {" \
    "      var list = (listeners[event] || []).slice();" \
    "      if (list.length === 0) {" \
    "        var queued = (earlyEvents[event] = earlyEvents[event] || []);" \
    "        if (queued.length < 32) queued.push(payload);" \
    "        return;" \
    "      }" \
    "      for (var i = 0; i < list.length; i++) {" \
    "        try { list[i](payload); } catch (e) {}" \
    "      }" \
    "    }," \
    "    _resolve: function(msg) {" \
    "      if (msg.ok) settle(msg.id, true, msg.result);" \
    "      else settle(msg.id, false, new Error(msg.error || 'unknown error'));" \
    "    }" \
    "  };" \
    "  window.addEventListener('webview:event', function(e) {" \
    "    var d = e.detail; if (d && d.event) window.typephp._emit(d.event, d.payload);" \
    "  });" \
    "})();"

#if defined(_WIN32)
static const char *FLYENV_BRIDGE_JS =
    FLYENV_BRIDGE_JS_IMPL("window.chrome.webview.postMessage");
#else
static const char *FLYENV_BRIDGE_JS =
    FLYENV_BRIDGE_JS_IMPL("window.webkit.messageHandlers.typephp.postMessage");
#endif

#ifdef __cplusplus
}
#endif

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
