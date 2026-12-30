// Box manages other PHP installations. Their configuration must never be
// loaded by the private Embed SAPI, even when launched from a project folder.
// Windows uses an application-local ini for the matching Compiler SDK DLLs.
#include <sapi/embed/php_embed.h>
#ifdef _WIN32
#include <windows.h>
#include <cstring>
#endif

namespace {
struct PrivateEmbedConfig {
#ifdef _WIN32
    // Storage must outlive php_embed_init(). The PE manifest selects UTF-8.
    char ini[32768]{};
#endif

    PrivateEmbedConfig() {
        // Set this before PHPX calls php_embed_init(). Leave the environment
        // intact for child processes that run the user's selected PHP.
        php_embed_module.php_ini_ignore = 1;
#ifdef _WIN32
        // An explicit file is still honored when directory scanning is off.
        // Never fall back to PHPRC, the registry or the working directory.
        const DWORD length = GetModuleFileNameA(nullptr, ini, sizeof(ini));
        if (length == 0 || length >= sizeof(ini)) return;
        char *separator = std::strrchr(ini, '\\');
        if (!separator || separator + 1 > ini + sizeof(ini) - sizeof("php.ini")) return;
        std::memcpy(separator + 1, "php.ini", sizeof("php.ini"));
        php_embed_module.php_ini_path_override = ini;
#endif
    }
};
PrivateEmbedConfig private_embed_config;
}  // namespace
