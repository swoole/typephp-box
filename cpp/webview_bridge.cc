#include <phpx.h>
#include "webview.h"

#include <chrono>
#include <stdio.h>
#include <stdlib.h>
#include <string.h>
#include <string>
#include <thread>

using namespace php;

static std::string g_dispatcher;
static bool g_selftest = false;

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
    size_t comma = jobs.find(',');
    std::string ids[2] = {
        comma == std::string::npos ? jobs : jobs.substr(0, comma),
        comma == std::string::npos ? "" : jobs.substr(comma + 1)
    };
    for (int i = 0; i < 2; i++) {
        if (ids[i].empty()) {
            continue;
        }
        std::string req = "{\"id\":90,\"cmd\":\"async_job_status\",\"payload\":{\"job_id\":\""
            + ids[i] + "\"}}";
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
        return 0;
    }
    webview_set_title(w, title.data());
    webview_set_size(w, static_cast<int>(width), static_cast<int>(height), 1);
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
            ".then(function(){return window.typephp.invoke('runtime_libs',{});})"
            ".then(function(){return window.typephp.invoke('swoole_status',{});})"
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
    webview_bind(w, "typephp", typephp_dispatch_message, w);
    webview_run(w);
    webview_destroy(w);
    return 1;
}
