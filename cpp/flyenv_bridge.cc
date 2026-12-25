#include <phpx.h>
#include "flyenv_bridge.h"

#include <atomic>
#include <chrono>
#include <filesystem>
#include <set>
#include <stdio.h>
#include <stdlib.h>
#include <string.h>
#include <string>
#include <thread>

using namespace php;

static std::string g_dispatcher;
static bool g_selftest = false;
static webview_t *g_webview = NULL;
static std::string g_event_handler;
static std::atomic<bool> g_job_watcher_stop{false};
static std::thread g_job_watcher;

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
    if (g_selftest && strstr(request_json, "\"cmd\":\"selftest_done\"") != NULL) {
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
        webview_eval(w, js.c_str());
        return;
    }
    webview_eval(w, js.c_str());
}

static std::string typephp_call_dispatch(const std::string &request) {
    Variant response = call(getFunction(String("typephp_dispatch")),
                            {String(request.c_str())});
    String text = response.toString();
    return std::string(text.data(), text.length());
}

/** Headless IPC matrix for CI and Session-0 Windows hosts where WebView2
 *  cannot create an interactive controller. */
static Int typephp_headless_selftest() {
    Variant report = call(getFunction(String("typephp_ipc_selftest")), {});
    String text = report.toString();
    std::string summary(text.data(), text.length());
    printf("IPC_SELFTEST=%s\n", summary.c_str());
    fflush(stdout);
    size_t pos = summary.find("jobs=");
    if (pos == std::string::npos) {
        return 1;
    }
    std::string jobs = summary.substr(pos + 5);
    size_t end = jobs.find(' ');
    if (end != std::string::npos) {
        jobs = jobs.substr(0, end);
    }
    size_t posId = 0;
    while (posId <= jobs.size()) {
        size_t sep = jobs.find(',', posId);
        std::string id = jobs.substr(posId, sep == std::string::npos
            ? std::string::npos : sep - posId);
        if (!id.empty()) {
            std::string req = "{\"id\":90,\"cmd\":\"async_job_status\",\"payload\":{\"job_id\":\""
                + id + "\"}}";
            std::string last;
            for (int n = 0; n < 200; n++) {
                last = typephp_call_dispatch(req);
                if (last.find("\"state\":\"done\"") != std::string::npos
                    || last.find("\"state\":\"failed\"") != std::string::npos) {
                    break;
                }
                std::this_thread::sleep_for(std::chrono::milliseconds(300));
            }
            printf("ASYNC_RESULT=%s\n", last.c_str());
            fflush(stdout);
        }
        if (sep == std::string::npos) break;
        posId = sep + 1;
    }
    return 1;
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

static std::string typephp_read_small_file(const std::string &path) {
    FILE *fp = fopen(path.c_str(), "rb");
    if (fp == NULL) return "";
    char buf[1024];
    size_t n = fread(buf, 1, sizeof(buf) - 1, fp);
    buf[n] = '\0';
    fclose(fp);
    return std::string(buf, n);
}

static std::string typephp_json_string_field(const std::string &json,
                                             const char *field) {
    std::string key = std::string("\"") + field + "\":\"";
    size_t start = json.find(key);
    if (start == std::string::npos) return "";
    start += key.size();
    size_t end = json.find('"', start);
    if (end == std::string::npos) return "";
    return json.substr(start, end - start);
}

/** Watch detached worker .done markers and push async_job_done to the UI.
 *  The PHP runtime is single-threaded, so this thread only reads files and
 *  calls webview_emit(); the frontend fetches parsed results over IPC. */
static void typephp_job_watcher_loop(webview_t *w, const std::string &dir) {
    std::set<std::string> seen;
    const std::string suffix = ".done";
    while (!g_job_watcher_stop.load()) {
        std::error_code ec;
        if (std::filesystem::is_directory(dir, ec)) {
            for (const auto &entry : std::filesystem::directory_iterator(dir, ec)) {
                if (g_job_watcher_stop.load()) break;
                std::string name = entry.path().filename().string();
                if (name.size() <= suffix.size()
                    || name.compare(name.size() - suffix.size(), suffix.size(), suffix) != 0) {
                    continue;
                }
                std::string id = name.substr(0, name.size() - suffix.size());
                std::string state = typephp_read_small_file(dir + "/" + id + ".state");
                if (state.empty() || !seen.insert(id).second) continue;
                std::string kind = typephp_json_string_field(state, "kind");
                std::string payload = "{\"job_id\":\"" + id
                    + "\",\"kind\":\"" + kind + "\"}";
                webview_emit(w, "async_job_done", payload.c_str());
            }
        }
        for (int i = 0; i < 20 && !g_job_watcher_stop.load(); ++i) {
            std::this_thread::sleep_for(std::chrono::milliseconds(25));
        }
    }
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
    const char *single = getenv("TYPEPHP_IPC_CMD");
    if (single != NULL) {
        std::string res = typephp_call_dispatch(single);
        printf("IPC_SINGLE=%s\n", res.c_str());
        fflush(stdout);
        return 1;
    }
    if (getenv("TYPEPHP_IPC_SELFTEST") != NULL) {
        return typephp_headless_selftest();
    }
    g_dispatcher = std::string(dispatcher.data(), dispatcher.length());
    g_selftest = getenv("TYPEPHP_WEBVIEW_SELFTEST") != NULL;
    if (!g_selftest && !webview_single_instance_acquire("typephp-flyenv")) {
        printf("SINGLE_INSTANCE=existing\n");
        fflush(stdout);
        return 0;
    }
    if (g_selftest) {
        Variant report = call(getFunction(String("typephp_selftest")), {});
        String text = report.toString();
        printf("SELFTEST_NATIVE=%.*s\n", static_cast<int>(text.length()), text.data());
        Variant list = call(getFunction(String("typephp_dispatch")),
                            {String("{\"id\":2,\"cmd\":\"php_list\",\"payload\":{}}")});
        String list_text = list.toString();
        printf("SELFTEST_PHP_LIST=%.*s\n", static_cast<int>(list_text.length()), list_text.data());
        fflush(stdout);
    }
    webview_t *w = webview_create(0, NULL);
    if (w == NULL) {
        webview_single_instance_release();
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
    webview_set_init_script(w, FLYENV_BRIDGE_JS);
    webview_bind(w, FLYENV_IPC_HANDLER, typephp_dispatch_message, w);
    const char *envCsp = getenv("TYPEPHP_WEBVIEW_CSP");
    if (envCsp != NULL && envCsp[0] != '\0') {
        webview_set_csp(w, envCsp);
    }
    if (g_selftest) {
        webview_set_html(w,
            "<html><body>selftest<script>"
            "var pollJob=function(id){return new Promise(function(resolve){var n=0;var tick=function(){"
            "window.typephp.invoke('async_job_status',{job_id:id}).then(function(st){"
            "if(st.state==='done'||st.state==='failed'||++n>=100){resolve(st);}else{setTimeout(tick,300);}"
            "},function(){resolve({state:'failed'});});};tick();});};"
            "window.addEventListener('DOMContentLoaded',function(){"
            "window.typephp.invoke('app_info',{})"
            ".then(function(){return window.typephp.invoke('php_list',{});})"
            ".then(function(){return window.typephp.invoke('extension_list',{});})"
            ".then(function(){return window.typephp.invoke('php_detail',{});})"
            ".then(function(){return window.typephp.invoke('phpini_get',{});})"
            ".then(function(){return window.typephp.invoke('phpini_set',"
            "{file:'/tmp/typephp-flyenv-nonexistent.ini',key:'memory_limit',value:'256M'});})"
            ".then(function(){return window.typephp.invoke('fpm_status',{});})"
            ".then(function(){return window.typephp.invoke('nginx_status',{});})"
            ".then(function(){return window.typephp.invoke('runtimes',{});})"
            ".then(function(){return window.typephp.invoke('fpm_config_set',{file:'/tmp/typephp-flyenv-nonexistent.conf',key:'pm.max_children',value:'5'});})"
            ".then(function(){return window.typephp.invoke('extension_detail',{name:'swoole_loader'});})"
            ".then(function(){return window.typephp.invoke('fpm_stop',{});})"
            ".then(function(){return window.typephp.invoke('logs',{});})"
            ".then(function(){return window.typephp.invoke('logs',{path:'/opt/php-8.4'});})"
            ".then(function(){return window.typephp.invoke('logs',{category:'nginx'});})"
            ".then(function(){return window.typephp.invoke('logs',{source:'/var/log/nginx/error.log.1',lines:50});})"
            ".then(function(){return window.typephp.invoke('fpm_status',{path:'/opt/php-8.4'});})"
            ".then(function(){return window.typephp.invoke('docker',{});})"
            ".then(function(){return window.typephp.invoke('systemd',{});})"
            ".then(function(){return window.typephp.invoke('apt',{});})"
            ".then(function(){return window.typephp.invoke('docker_start',{target:';id'});})"
            ".then(function(){return window.typephp.invoke('service_start',{unit:'bad;id'});})"
            ".then(function(){return window.typephp.invoke('apt_install',{package:'evil;id'});})"
            ".then(function(){return window.typephp.invoke('apt_search',{q:'nginx'});})"
            ".then(function(){return window.typephp.invoke('docker',{});})"
            ".then(function(d){var t=d && d.containers && d.containers.length ? d.containers[0].name : '';"
            "return window.typephp.invoke('docker_logs',{target:t,lines:50});})"
            ".then(function(){return window.typephp.invoke('docker_logs',{target:';id'});})"
            ".then(function(){return window.typephp.invoke('docker_image_remove',{image:';rm -rf /'});})"
            ".then(function(){return window.typephp.invoke('databases',{});})"
            ".then(function(){return window.typephp.invoke('system_settings',{});})"
            ".then(function(){return window.typephp.invoke('db_redis_info',{});})"
            ".then(function(){return window.typephp.invoke('db_redis_keys',{pattern:'*'});})"
            ".then(function(){return window.typephp.invoke('db_redis_get',{key:';BAD'});})"
            ".then(function(){return window.typephp.invoke('db_sqlite_inspect',{path:'/tmp/nope;rm -rf /'});})"
            ".then(function(){return window.typephp.invoke('async_job_start',{kind:'package_inventory',refresh:true});})"
            ".then(function(d){var pkgId=d.job_id;return window.typephp.invoke('async_job_start',{kind:'service_inventory',refresh:true})"
            ".then(function(s){return [pkgId,s.job_id];});})"
            ".then(function(ids){return pollJob(ids[0]).then(function(a){return pollJob(ids[1]).then(function(b){return {pkg:a,svc:b};});});})"
            ".then(function(){return window.typephp.invoke('selftest_done',{});});});"
            "</script></body></html>");
    } else {
        webview_set_html(w, html.data());
    }
    g_job_watcher_stop.store(false);
    Variant jobDirVar = call(getFunction(String("typephp_async_job_dir")), {});
    String jobDirStr = jobDirVar.toString();
    std::string jobDir(jobDirStr.data(), jobDirStr.length());
    if (!jobDir.empty()) {
        g_job_watcher = std::thread(typephp_job_watcher_loop, w, jobDir);
    }
    webview_run(w);
    call(getFunction(String("typephp_async_cleanup_all")), {});
    g_job_watcher_stop.store(true);
    if (g_job_watcher.joinable()) {
        g_job_watcher.join();
    }
    webview_destroy(w);
    g_webview = NULL;
    webview_single_instance_release();
    return 1;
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
