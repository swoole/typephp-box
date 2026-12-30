#include <phpx.h>
#include "flyenv_bridge.h"

#include <atomic>
#include <chrono>
#include <stdio.h>
#include <stdlib.h>
#include <string.h>
#include <string>
#include <thread>

using namespace php;

static std::string g_dispatcher;
static bool g_selftest = false;
static bool g_selftest_passed = false;
static std::string g_initial_csp;
static webview_t *g_webview = NULL;
static std::string g_event_handler;
static std::atomic<bool> g_selftest_watchdog_stop{false};
static std::thread g_selftest_watchdog;

struct InitialGeometry {
    bool active = false;
    bool hasPosition = false;
    bool maximized = false;
    int x = 0;
    int y = 0;
    int width = 1180;
    int height = 760;
};
static InitialGeometry g_initial_geometry;

static void typephp_dispatch_message(const char *request_json, void *userdata) {
    static const bool debug = getenv("TYPEPHP_WEBVIEW_DEBUG") != NULL;
    webview_t *w = static_cast<webview_t *>(userdata);
    if (debug) {
        printf("IPC_REQUEST=%s\n", request_json);
        fflush(stdout);
    }
    if (w == NULL || g_dispatcher.empty()) {
        return;
    }
    if (g_selftest && (strcmp(request_json, "selftest:pass") == 0
                       || strcmp(request_json, "selftest:fail") == 0)) {
        g_selftest_passed = strcmp(request_json, "selftest:pass") == 0;
        webview_quit(w);
        return;
    }
    Variant response = call(getFunction(String(g_dispatcher.c_str())),
                            {String(request_json)});
    String text = response.toString();
    std::string js = "window.typephp._resolve(";
    js.append(text.data(), text.length());
    js.append(");");
    if (debug) {
        printf("IPC_EVAL=%s\n", js.c_str());
        fflush(stdout);
    }
    if (g_selftest) {
        printf("IPC_RESPONSE=%.*s\n", static_cast<int>(text.length()), text.data());
        fflush(stdout);
    }
    webview_eval(w, js.c_str());
}

static std::string typephp_call_dispatch(const std::string &request) {
    Variant response = call(getFunction(String("typephp_dispatch")),
                            {String(request.c_str())});
    String text = response.toString();
    return std::string(text.data(), text.length());
}

static int typephp_on_window_event(webview_t *w, int type,
                                   const char *detail_json, void *userdata) {
    (void)w;
    (void)userdata;
    const char *name = "close_requested";
    if (type == WEBVIEW_EVENT_RESIZE) name = "resize";
    else if (type == WEBVIEW_EVENT_FOCUS) name = "focus";
    else if (type == WEBVIEW_EVENT_BLUR) name = "blur";
    const char *handler = g_event_handler.empty()
        ? "typephp_webview_on_event" : g_event_handler.c_str();
    std::string req = std::string("{\"type\":\"") + name
        + "\",\"detail\":" + (detail_json != NULL ? detail_json : "{}") + "}";
    Variant result = call(getFunction(String(handler)),
                          {String(req.c_str())});
    return result.toInt() != 0;
}

static void typephp_on_dialog_result(webview_t *w, const char *result_json,
                                     void *userdata) {
    (void)userdata;
    if (result_json == NULL) return;
    webview_emit(w, "dialog_result", result_json);
}

static void typephp_on_tray_event(webview_t *w, const char *event_json,
                                  void *userdata) {
    (void)userdata;
    if (event_json == NULL) return;
    webview_emit(w, "tray_event", event_json);
}

static int typephp_asset_provider(const char *path, unsigned char **out_bytes,
                                  size_t *out_len, char **out_mime, void *userdata) {
    (void)userdata;
    if (path == NULL || out_bytes == NULL || out_len == NULL || out_mime == NULL) {
        return 0;
    }
    Variant data = call(getFunction(String("typephp_asset_read")),
                        {String(path)});
    String bytes = data.toString();
    size_t len = bytes.length();
    if (len == 0) {
        return 0;
    }
    unsigned char *copy = static_cast<unsigned char *>(malloc(len));
    if (copy == NULL) {
        return 0;
    }
    memcpy(copy, bytes.data(), len);
    *out_bytes = copy;
    *out_len = len;
    *out_mime = strdup(webview_mime_for(path));
    return 1;
}

Int php_webview_open(String title, String html, Int width, Int height,
                     String dispatcher) {
    g_selftest = getenv("TYPEPHP_WEBVIEW_SELFTEST") != NULL;
    g_selftest_passed = false;
    const char *single = g_selftest ? NULL : getenv("TYPEPHP_IPC_CMD");
    if (single != NULL) {
        std::string res = typephp_call_dispatch(single);
        call(getFunction(String("typephp_async_cleanup_all")), {});
        printf("IPC_SINGLE=%s\n", res.c_str());
        fflush(stdout);
        return 1;
    }
    g_dispatcher = std::string(dispatcher.data(), dispatcher.length());
    if (!g_selftest && !webview_single_instance_acquire("typephp-flyenv")) {
        printf("SINGLE_INSTANCE=existing\n");
        fflush(stdout);
        return 0;
    }
    webview_t *w = webview_create(0, NULL);
    if (w == NULL) {
        if (!g_selftest) webview_single_instance_release();
        return 0;
    }
    g_webview = w;
    webview_set_title(w, title.data());
    if (g_initial_geometry.active) {
        webview_set_size(w, g_initial_geometry.width, g_initial_geometry.height, 1);
        if (g_initial_geometry.hasPosition) {
            webview_set_position(w, g_initial_geometry.x, g_initial_geometry.y);
        }
        if (g_initial_geometry.maximized) {
            webview_maximize(w);
        }
    } else {
        webview_set_size(w, static_cast<int>(width), static_cast<int>(height), 1);
    }
    webview_set_asset_provider(w, typephp_asset_provider, NULL);
    webview_on_event(w, typephp_on_window_event, NULL);
    webview_on_tray_event(w, typephp_on_tray_event, NULL);
    webview_set_init_script(w, TYPEPHP_BRIDGE_JS);
    webview_bind(w, TYPEPHP_IPC_HANDLER, typephp_dispatch_message, w);
    const char *envCsp = getenv("TYPEPHP_WEBVIEW_CSP");
    const char *policy = envCsp && *envCsp ? envCsp : g_initial_csp.c_str();
    webview_set_csp(w, policy);
    webview_set_html(w, html.data());

    g_selftest_watchdog_stop.store(false);
    if (g_selftest) {
        // The document may not even run its first script (e.g. a broken init script).
        g_selftest_watchdog = std::thread([w]() {
            for (int i = 0; i < 800; ++i) {
                if (g_selftest_watchdog_stop.load()) return;
                std::this_thread::sleep_for(std::chrono::milliseconds(25));
            }
            webview_quit(w);
        });
    }
    webview_run(w);
    g_selftest_watchdog_stop.store(true);
    if (g_selftest_watchdog.joinable()) {
        g_selftest_watchdog.join();
    }
    call(getFunction(String("typephp_async_cleanup_all")), {});
    webview_destroy(w);
    g_webview = NULL;
    if (!g_selftest) webview_single_instance_release();
    return !g_selftest || g_selftest_passed ? 1 : 0;
}

void php_webview_emit(String event, String payload_json) {
    webview_emit(g_webview, event.data(), payload_json.data());
}

void php_webview_on_event(String handler) {
    g_event_handler = std::string(handler.data(), handler.length());
}

void php_webview_close(Int force) {
    if (g_webview != NULL) {
        webview_close(g_webview, static_cast<int>(force));
    }
}

void php_webview_hide() {
    if (g_webview != NULL) {
        webview_hide(g_webview);
    }
}

void php_webview_quit() {
    if (g_webview != NULL) {
        webview_quit(g_webview);
    }
}

void php_webview_dialog_open(String title, String default_dir,
                             String filters_json, Int multiple) {
    if (g_webview != NULL) {
        webview_dialog_open(g_webview, title.data(), default_dir.data(),
                            filters_json.data(), static_cast<int>(multiple),
                            typephp_on_dialog_result, NULL);
    }
}

void php_webview_dialog_select_dir(String title, String default_dir) {
    if (g_webview != NULL) {
        webview_dialog_select_dir(g_webview, title.data(), default_dir.data(),
                                  typephp_on_dialog_result, NULL);
    }
}

void php_webview_dialog_save(String title, String default_path,
                             String filters_json) {
    if (g_webview != NULL) {
        webview_dialog_save(g_webview, title.data(), default_path.data(),
                            filters_json.data(), typephp_on_dialog_result, NULL);
    }
}

void php_webview_dialog_message(String title, String message, Int kind) {
    if (g_webview != NULL) {
        webview_dialog_message(g_webview, title.data(), message.data(),
                               static_cast<int>(kind));
    }
}

void php_webview_dialog_confirm(String title, String message) {
    if (g_webview != NULL) {
        webview_dialog_confirm(g_webview, title.data(), message.data(),
                               typephp_on_dialog_result, NULL);
    }
}

void php_webview_navigate(String url) {
    if (g_webview != NULL) {
        webview_navigate(g_webview, url.data());
    }
}

void php_webview_set_csp(String csp) {
    g_initial_csp.assign(csp.data(), csp.length());
    if (g_webview != NULL) {
        webview_set_csp(g_webview, csp.data());
    }
}

void php_webview_focus() {
    if (g_webview != NULL) {
        webview_focus(g_webview);
    }
}

void php_webview_tray_set_icon(String icon_data) {
    if (g_webview != NULL) {
        webview_tray_set_icon(g_webview,
            reinterpret_cast<const unsigned char *>(icon_data.data()),
            icon_data.length());
    }
}

void php_webview_tray_set_tooltip(String tooltip) {
    if (g_webview != NULL) {
        webview_tray_set_tooltip(g_webview, tooltip.data());
    }
}

void php_webview_tray_set_menu(String items_json) {
    if (g_webview != NULL) {
        webview_tray_set_menu(g_webview, items_json.data());
    }
}

void php_webview_tray_show() {
    if (g_webview != NULL) {
        webview_tray_show(g_webview);
    }
}

void php_webview_tray_hide() {
    if (g_webview != NULL) {
        webview_tray_hide(g_webview);
    }
}

String php_webview_clipboard_read() {
    char *text = NULL;
    if (g_webview == NULL || !webview_clipboard_read(g_webview, &text) || text == NULL) {
        return String("");
    }
    String result(text);
    free(text);
    return result;
}

void php_webview_clipboard_write(String text) {
    if (g_webview != NULL) {
        webview_clipboard_write(g_webview, text.data());
    }
}

void php_webview_notify(String title, String message) {
    if (g_webview != NULL) {
        webview_notify(g_webview, title.data(), message.data());
    }
}

void php_webview_set_initial_geometry(Int x, Int y, Int width, Int height,
                                      Int maximized) {
    g_initial_geometry.active = true;
    g_initial_geometry.hasPosition = x != -32000 && y != -32000;
    g_initial_geometry.maximized = maximized != 0;
    g_initial_geometry.x = static_cast<int>(x);
    g_initial_geometry.y = static_cast<int>(y);
    g_initial_geometry.width = static_cast<int>(width);
    g_initial_geometry.height = static_cast<int>(height);
}
