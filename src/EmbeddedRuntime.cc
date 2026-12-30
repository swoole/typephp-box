// Box manages other PHP installations. Their configuration must never be
// loaded by the private Embed SAPI, even when launched from a project folder.
// Windows uses an application-local ini for the matching Compiler SDK DLLs.
#ifndef _WIN32
#include <sapi/embed/php_embed.h>

namespace {
struct PrivateEmbedConfig {
    PrivateEmbedConfig() {
        // Set this before PHPX calls php_embed_init(). Leave the environment
        // intact for child processes that run the user's selected PHP.
        php_embed_module.php_ini_ignore = 1;
    }
};
PrivateEmbedConfig private_embed_config;
}  // namespace
#endif
