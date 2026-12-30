<?php

/** Persistent project registry shared by the project view. */
function typephp_projects_path(): string
{
    return typephp_box_dir() . '/projects.json';
}

function typephp_projects_load(): array
{
    $file = typephp_projects_path();
    if (!is_file($file)) {
        return [];
    }
    $raw = (string)@file_get_contents($file);
    $data = json_decode($raw, true);
    if (!is_array($data) || !array_is_list($data) || !str_starts_with(ltrim($raw), '[')) {
        throw new RuntimeException('Cannot read projects.json. Restore the file before editing projects.');
    }
    foreach ($data as $entry) {
        if (!is_array($entry) || !is_string($entry['path'] ?? null) || $entry['path'] === '') {
            throw new RuntimeException('Invalid project in projects.json. Original file preserved.');
        }
    }
    return $data;
}

function typephp_projects_save(array $projects): bool
{
    typephp_job_checkpoint();
    return typephp_write_json(typephp_projects_path(), array_values($projects));
}

function typephp_project_valid_dir(string $dir): bool
{
    if ($dir === '' || strlen($dir) > 512 || strpos($dir, "\0") !== false
        || strpos($dir, "\r") !== false || strpos($dir, "\n") !== false) {
        return false;
    }
    if (!typephp_is_absolute_path($dir) || !is_dir($dir)) {
        return false;
    }
    foreach (explode('/', str_replace('\\', '/', $dir)) as $part) {
        if ($part === '..') {
            return false;
        }
    }
    return true;
}

/** Auxiliary languages that do not identify a project's primary stack. */
function typephp_project_auxiliary_language(string $name): bool
{
    return in_array($name, [
        'HTML', 'CSS', 'JavaScript', 'TypeScript', 'SQL', 'Shell', 'PowerShell',
        'Vue', 'Svelte', 'Batch',
    ], true);
}

/** Colored SVG icon name for a language / framework shown in project LOGOs. */
function typephp_project_language_icon(string $name): string
{
    $map = [
        'PHP' => 'php', 'Node.js' => 'nodejs', 'Go' => 'Golang', 'Rust' => 'rust',
        'Python' => 'python', 'Java' => 'java', 'Kotlin' => 'java', 'Scala' => 'java',
        'Groovy' => 'java', 'Ruby' => 'Ruby', 'Perl' => 'perl', 'Zig' => 'zig',
        'Dart' => 'flutter', 'Flutter' => 'flutter', 'Deno' => 'deno', 'Bun' => 'bun',
        'Elixir' => 'erlang-logo', 'Erlang' => 'erlang-logo',
        'C#' => 'dotnet', 'F#' => 'dotnet', '.NET' => 'dotnet',
        'Vue' => 'vue',
    ];
    return isset($map[$name]) ? $map[$name] : '';
}

function typephp_project_detect_vue(array $languages, array $dependencies): bool
{
    foreach ($languages as $lang) {
        if (is_array($lang) && isset($lang['name']) && $lang['name'] === 'Vue'
            && isset($lang['files']) && (int)$lang['files'] > 0) {
            return true;
        }
    }
    foreach ($dependencies as $block) {
        if (!is_array($block) || !isset($block['items']) || !is_array($block['items'])) {
            continue;
        }
        foreach ($block['items'] as $dep) {
            if (!is_array($dep) || !isset($dep['name'])) {
                continue;
            }
            $name = strtolower((string)$dep['name']);
            if ($name === 'vue' || $name === 'nuxt' || $name === 'nuxt3'
                || $name === 'vue-loader' || $name === 'vitepress' || $name === 'vuepress'
                || strpos($name, '@vue/') === 0 || strpos($name, 'vue-') === 0
                || strpos($name, '/plugin-vue') !== false) {
                return true;
            }
        }
    }
    return false;
}

/** Build compact colored LOGO badges from the analysis result.
 *  Only high-share non-auxiliary languages qualify as primary languages;
 *  Node.js (package.json) and Vue are added as ecosystem / framework markers. */
function typephp_project_build_badges(array $languages, array $manifests, array $dependencies): array
{
    $badges = [];
    $used = [];
    foreach ($languages as $lang) {
        if (!is_array($lang) || !isset($lang['name']) || !isset($lang['share'])) {
            continue;
        }
        $name = (string)$lang['name'];
        $share = (int)$lang['share'];
        if ($share < 20 || typephp_project_auxiliary_language($name)) {
            continue;
        }
        $icon = typephp_project_language_icon($name);
        if ($icon === '' || isset($used[$name])) {
            continue;
        }
        $used[$name] = true;
        $badges[] = ['name' => $name, 'icon' => $icon, 'share' => $share];
        if (count($badges) >= 2) {
            break;
        }
    }
    $hasNode = in_array('package.json', $manifests, true);
    if (!$hasNode) {
        foreach ($dependencies as $block) {
            if (is_array($block) && isset($block['ecosystem']) && $block['ecosystem'] === 'node') {
                $hasNode = true;
                break;
            }
        }
    }
    if ($hasNode && !isset($used['Node.js']) && count($badges) < 3) {
        $used['Node.js'] = true;
        $badges[] = ['name' => 'Node.js', 'icon' => 'nodejs', 'share' => 0];
    }
    if (typephp_project_detect_vue($languages, $dependencies) && !isset($used['Vue'])
        && count($badges) < 3) {
        $used['Vue'] = true;
        $badges[] = ['name' => 'Vue', 'icon' => 'vue', 'share' => 0];
    }
    return $badges;
}

/** Summarized language names for recognized source extensions. */
function typephp_project_language_name(string $ext): string
{
    $map = [
        'php' => 'PHP', 'phtml' => 'PHP',
        'js' => 'JavaScript', 'mjs' => 'JavaScript', 'cjs' => 'JavaScript', 'jsx' => 'JavaScript',
        'ts' => 'TypeScript', 'tsx' => 'TypeScript',
        'vue' => 'Vue', 'svelte' => 'Svelte',
        'go' => 'Go',
        'rs' => 'Rust',
        'java' => 'Java', 'kt' => 'Kotlin', 'kts' => 'Kotlin',
        'py' => 'Python', 'pyw' => 'Python',
        'rb' => 'Ruby',
        'cs' => 'C#', 'fs' => 'F#',
        'c' => 'C', 'h' => 'C', 'cpp' => 'C++', 'cc' => 'C++', 'cxx' => 'C++', 'hpp' => 'C++',
        'swift' => 'Swift', 'mm' => 'Objective-C',
        'lua' => 'Lua', 'pl' => 'Perl', 'r' => 'R', 'dart' => 'Dart',
        'zig' => 'Zig', 'nim' => 'Nim', 'ex' => 'Elixir', 'exs' => 'Elixir',
        'hs' => 'Haskell', 'scala' => 'Scala', 'clj' => 'Clojure',
        'sh' => 'Shell', 'bash' => 'Shell', 'ps1' => 'PowerShell',
        'sql' => 'SQL', 'html' => 'HTML', 'htm' => 'HTML', 'css' => 'CSS', 'scss' => 'CSS',
    ];
    return isset($map[$ext]) ? $map[$ext] : '';
}

function typephp_project_skip_expr(): string
{
    $names = ['.git', 'node_modules', 'vendor', 'target', 'dist', 'build',
        '.idea', '.vscode', '.cache', '__pycache__', '.venv', 'venv', '.next', 'storage'];
    $parts = [];
    foreach ($names as $name) {
        $parts[] = '*/' . $name . '/*';
    }
    return implode(' ', $parts);
}

/** Count source file extensions up to a bounded depth, skipping generated trees. */
function typephp_project_scan_extensions(string $dir): array
{
    $counts = [];
    $scanned = 0;
    $truncated = false;
    $out = '';
    if (typephp_is_windows()) {
        $literal = str_replace("'", "''", $dir);
        $skip = "(\\\\|\/)((\.git|node_modules|vendor|target|dist|build|\.idea|\.vscode|\.cache|__pycache__|\.venv|venv|\.next|storage)(\\\\|\/))";
        $ps = "Get-ChildItem -LiteralPath '" . $literal
            . "' -Depth 3 -File -ErrorAction SilentlyContinue | "
            . "Where-Object { \$_.FullName -notmatch '" . $skip . "' } | "
            . "Select-Object -First 2501 -ExpandProperty Name";
        $out = typephp_ps_run($ps);
    } else {
        $bin = typephp_cmd_available('find');
        if ($bin === '') {
            return ['counts' => $counts, 'scanned' => 0, 'truncated' => true];
        }
        $cmd = escapeshellarg($bin) . ' ' . escapeshellarg($dir);
        if (!typephp_is_macos()) {
            $cmd .= ' -maxdepth 4';
        }
        $cmd .= ' -type f';
        foreach (explode(' ', typephp_project_skip_expr()) as $pattern) {
            $cmd .= ' -not -path ' . escapeshellarg($pattern);
        }
        $cmd .= ' -print 2>/dev/null';
        $out = typephp_shell_exec(typephp_timeout_cmd('8s', $cmd));
    }
    foreach (explode("\n", $out) as $line) {
        $path = trim((string)$line);
        if ($path === '') {
            continue;
        }
        $scanned++;
        if ($scanned > 2500) {
            $truncated = true;
            break;
        }
        $slash = strrpos($path, '/');
        $base = $slash === false ? $path : substr($path, $slash + 1);
        $dot = strrpos($base, '.');
        if ($dot === false || $dot === 0) {
            continue;
        }
        $ext = strtolower(substr($base, $dot + 1));
        if (strlen($ext) > 12 || strpos($ext, ' ') !== false) {
            continue;
        }
        $counts[$ext] = isset($counts[$ext]) ? $counts[$ext] + 1 : 1;
    }
    return ['counts' => $counts, 'scanned' => min($scanned, 2500), 'truncated' => $truncated];
}

function typephp_project_read_json(string $dir, string $file): array
{
    $path = $dir . '/' . $file;
    if (!is_file($path)) {
        return [];
    }
    $data = json_decode((string)file_get_contents($path), true);
    return is_array($data) ? $data : [];
}

function typephp_project_read_lines(string $dir, string $file, int $limit = 200): array
{
    $path = $dir . '/' . $file;
    if (!is_file($path)) {
        return [];
    }
    $text = (string)file_get_contents($path);
    if (strlen($text) > 200000) {
        $text = substr($text, 0, 200000);
    }
    $lines = [];
    foreach (explode("\n", str_replace("\r", '', $text)) as $line) {
        $lines[] = trim((string)$line);
        if (count($lines) >= $limit) {
            break;
        }
    }
    return $lines;
}

function typephp_project_dep_items(array $map, bool $dev): array
{
    $items = [];
    foreach ($map as $name => $version) {
        if (!is_string($name) || $name === '') {
            continue;
        }
        $items[] = [
            'name' => $name,
            'version' => !is_array($version) ? (string)$version : '',
            'dev' => $dev,
        ];
    }
    return $items;
}

function typephp_project_parse_composer(string $dir): array
{
    $json = typephp_project_read_json($dir, 'composer.json');
    if (count($json) === 0) {
        return [];
    }
    $require = isset($json['require']) && is_array($json['require']) ? $json['require'] : [];
    $requireDev = isset($json['require-dev']) && is_array($json['require-dev']) ? $json['require-dev'] : [];
    $items = typephp_project_dep_items($require, false);
    $env = [];
    foreach ($require as $name => $version) {
        if ($name === 'php') {
            $env[] = ['key' => 'php', 'value' => (string)$version];
        } else if (strpos((string)$name, 'ext-') === 0) {
            $env[] = ['key' => (string)$name, 'value' => (string)$version];
        }
    }
    foreach ($requireDev as $name => $version) {
        if (strpos((string)$name, 'ext-') === 0) {
            $env[] = ['key' => (string)$name, 'value' => (string)$version];
        }
    }
    $config = isset($json['config']) && is_array($json['config']) ? $json['config'] : [];
    $platform = isset($config['platform']) && is_array($config['platform']) ? $config['platform'] : [];
    foreach ($platform as $key => $value) {
        if ($key === 'php' || strpos((string)$key, 'ext-') === 0) {
            $env[] = ['key' => 'platform.' . $key, 'value' => (string)$value];
        }
    }
    $scripts = [];
    $scriptMap = isset($json['scripts']) && is_array($json['scripts']) ? $json['scripts'] : [];
    foreach ($scriptMap as $name => $command) {
        $scripts[] = ['name' => (string)$name, 'command' => is_string($command) ? $command : ''];
        if (count($scripts) >= 30) {
            break;
        }
    }
    $lockCount = 0;
    $lock = typephp_project_read_json($dir, 'composer.lock');
    if (isset($lock['packages']) && is_array($lock['packages'])) {
        $lockCount += count($lock['packages']);
    }
    if (isset($lock['packages-dev']) && is_array($lock['packages-dev'])) {
        $lockCount += count($lock['packages-dev']);
    }
    return [
        'ecosystem' => 'php',
        'label' => 'Composer',
        'file' => 'composer.json',
        'items' => array_merge($items, typephp_project_dep_items($requireDev, true)),
        'env' => $env,
        'scripts' => $scripts,
        'meta' => [
            'name' => isset($json['name']) ? (string)$json['name'] : '',
            'type' => isset($json['type']) ? (string)$json['type'] : '',
            'lock_packages' => $lockCount,
        ],
    ];
}

function typephp_project_parse_package(string $dir): array
{
    $json = typephp_project_read_json($dir, 'package.json');
    if (count($json) === 0) {
        return [];
    }
    $deps = isset($json['dependencies']) && is_array($json['dependencies']) ? $json['dependencies'] : [];
    $devDeps = isset($json['devDependencies']) && is_array($json['devDependencies']) ? $json['devDependencies'] : [];
    $peerDeps = isset($json['peerDependencies']) && is_array($json['peerDependencies']) ? $json['peerDependencies'] : [];
    $engines = isset($json['engines']) && is_array($json['engines']) ? $json['engines'] : [];
    $env = [];
    foreach ($engines as $key => $value) {
        $env[] = ['key' => 'engine.' . $key, 'value' => (string)$value];
    }
    if (isset($json['packageManager'])) {
        $env[] = ['key' => 'packageManager', 'value' => (string)$json['packageManager']];
    }
    $scripts = [];
    $scriptMap = isset($json['scripts']) && is_array($json['scripts']) ? $json['scripts'] : [];
    foreach ($scriptMap as $name => $command) {
        $scripts[] = ['name' => (string)$name, 'command' => is_string($command) ? $command : ''];
        if (count($scripts) >= 30) {
            break;
        }
    }
    $lock = '';
    foreach (['package-lock.json', 'pnpm-lock.yaml', 'yarn.lock', 'bun.lockb'] as $candidate) {
        if (is_file($dir . '/' . $candidate)) {
            $lock = $candidate;
            break;
        }
    }
    return [
        'ecosystem' => 'node',
        'label' => 'Node.js',
        'file' => 'package.json',
        'items' => array_merge(
            typephp_project_dep_items($deps, false),
            typephp_project_dep_items($devDeps, true),
            typephp_project_dep_items($peerDeps, false)
        ),
        'env' => $env,
        'scripts' => $scripts,
        'meta' => [
            'name' => isset($json['name']) ? (string)$json['name'] : '',
            'type' => isset($json['type']) ? (string)$json['type'] : '',
            'lock_file' => $lock,
        ],
    ];
}

function typephp_project_parse_go_mod(string $dir): array
{
    $lines = typephp_project_read_lines($dir, 'go.mod', 300);
    if (count($lines) === 0) {
        return [];
    }
    $items = [];
    $env = [];
    $meta = ['module' => '', 'go' => ''];
    $inRequire = false;
    foreach ($lines as $line) {
        if ($line === '' || strpos($line, '//') === 0) {
            continue;
        }
        if (strpos($line, 'module ') === 0) {
            $meta['module'] = trim(substr($line, 7));
            continue;
        }
        if (strpos($line, 'go ') === 0) {
            $meta['go'] = trim(substr($line, 3));
            $env[] = ['key' => 'go', 'value' => $meta['go']];
            continue;
        }
        if (strpos($line, 'toolchain ') === 0) {
            $env[] = ['key' => 'toolchain', 'value' => trim(substr($line, 10))];
            continue;
        }
        if ($line === 'require (' || $line === 'replace (' || $line === 'exclude (') {
            $inRequire = $line === 'require (';
            continue;
        }
        if ($line === ')') {
            $inRequire = false;
            continue;
        }
        $parts = typephp_split_fields($line);
        if (count($parts) >= 2 && ($inRequire || strpos($line, 'require ') === 0)) {
            $name = strpos($line, 'require ') === 0 ? $parts[1] : $parts[0];
            $version = strpos($line, 'require ') === 0
                ? (count($parts) >= 3 ? $parts[2] : '')
                : $parts[1];
            $items[] = ['name' => $name, 'version' => $version, 'dev' => false];
        }
    }
    return [
        'ecosystem' => 'go',
        'label' => 'Go Modules',
        'file' => 'go.mod',
        'items' => $items,
        'env' => $env,
        'scripts' => [],
        'meta' => $meta,
    ];
}

function typephp_project_parse_cargo(string $dir): array
{
    $lines = typephp_project_read_lines($dir, 'Cargo.toml', 300);
    if (count($lines) === 0) {
        return [];
    }
    $section = '';
    $items = [];
    $env = [];
    $meta = ['name' => '', 'version' => ''];
    foreach ($lines as $line) {
        if ($line === '' || strpos($line, '#') === 0) {
            continue;
        }
        if (strlen($line) > 2 && $line[0] === '[' && $line[strlen($line) - 1] === ']') {
            $section = substr($line, 1, strlen($line) - 2);
            continue;
        }
        $eq = strpos($line, '=');
        if ($eq === false || $eq === 0) {
            continue;
        }
        $key = trim(substr($line, 0, $eq));
        $value = trim(substr($line, $eq + 1));
        $value = trim($value, "\"'");
        if ($section === 'package' || $section === 'workspace.package') {
            if ($key === 'name') $meta['name'] = $value;
            if ($key === 'version') $meta['version'] = $value;
            if ($key === 'edition') $env[] = ['key' => 'edition', 'value' => $value];
            if ($key === 'rust-version') $env[] = ['key' => 'rust-version', 'value' => $value];
        } else if ($section === 'dependencies' || $section === 'dev-dependencies'
            || $section === 'build-dependencies' || $section === 'workspace.dependencies') {
            $items[] = [
                'name' => $key,
                'version' => $value,
                'dev' => $section !== 'dependencies',
            ];
        }
    }
    return [
        'ecosystem' => 'rust',
        'label' => 'Cargo',
        'file' => 'Cargo.toml',
        'items' => $items,
        'env' => $env,
        'scripts' => [],
        'meta' => $meta,
    ];
}

function typephp_project_parse_python(string $dir): array
{
    $items = [];
    $env = [];
    $meta = ['file' => ''];
    $req = typephp_project_read_lines($dir, 'requirements.txt', 150);
    if (count($req) > 0) {
        $meta['file'] = 'requirements.txt';
        foreach ($req as $line) {
            if ($line === '' || strpos($line, '#') === 0 || strpos($line, '-') === 0) {
                continue;
            }
            $items[] = ['name' => $line, 'version' => '', 'dev' => false];
        }
    }
    $pyproject = typephp_project_read_lines($dir, 'pyproject.toml', 300);
    if (count($pyproject) > 0) {
        if ($meta['file'] === '') $meta['file'] = 'pyproject.toml';
        $inDeps = false;
        foreach ($pyproject as $line) {
            if (strpos($line, 'requires-python') === 0) {
                $eq = strpos($line, '=');
                if ($eq !== false) {
                    $env[] = ['key' => 'python', 'value' => trim(trim(substr($line, $eq + 1)), "\"'")];
                }
            }
            if (strpos($line, 'dependencies') === 0 && strpos($line, '[') !== false) {
                $inDeps = true;
            }
            if ($inDeps) {
                if (strpos($line, ']') !== false) {
                    $inDeps = false;
                } else {
                    $spec = trim($line, " \t,\"'");
                    if ($spec !== '') {
                        $items[] = ['name' => $spec, 'version' => '', 'dev' => false];
                    }
                }
            }
        }
    }
    if (count($items) === 0 && count($env) === 0) {
        return [];
    }
    return [
        'ecosystem' => 'python',
        'label' => 'Python',
        'file' => $meta['file'],
        'items' => $items,
        'env' => $env,
        'scripts' => [],
        'meta' => [],
    ];
}

function typephp_project_parse_java(string $dir): array
{
    $items = [];
    $env = [];
    $source = '';
    $pom = $dir . '/pom.xml';
    if (is_file($pom)) {
        $source = 'pom.xml';
        $text = (string)file_get_contents($pom);
        if (strlen($text) > 200000) $text = substr($text, 0, 200000);
        foreach (['java.version', 'maven.compiler.source', 'maven.compiler.target'] as $key) {
            if (preg_match('/<' . str_replace('.', '\\.', $key) . '>\s*([^<]+)\s*<\//', $text, $m) === 1) {
                $env[] = ['key' => $key, 'value' => trim((string)$m[1])];
            }
        }
        if (preg_match_all('/<artifactId>\s*([^<]+)\s*<\/artifactId>/', $text, $matches) > 0) {
            for ($i = 0; $i < count($matches[1]); $i++) {
                $items[] = ['name' => trim((string)$matches[1][$i]), 'version' => '', 'dev' => false];
                if (count($items) >= 100) break;
            }
        }
    }
    $gradle = $dir . '/build.gradle';
    if ($source === '' && is_file($gradle)) {
        $source = 'build.gradle';
        $text = (string)file_get_contents($gradle);
        if (strlen($text) > 200000) $text = substr($text, 0, 200000);
        if (preg_match('/(?:source|target)Compatibility\s*=\s*[\'"]([^\'"]+)[\'"]/', $text, $m) === 1) {
            $env[] = ['key' => 'java', 'value' => trim((string)$m[1])];
        }
        if (preg_match_all('/[\'"]([A-Za-z0-9_.-]+:[A-Za-z0-9_.-]+:[^\'"]+)[\'"]/', $text, $matches) > 0) {
            for ($i = 0; $i < count($matches[1]); $i++) {
                $items[] = ['name' => trim((string)$matches[1][$i]), 'version' => '', 'dev' => false];
                if (count($items) >= 100) break;
            }
        }
    }
    if ($source === '') {
        return [];
    }
    return [
        'ecosystem' => 'java',
        'label' => 'Java',
        'file' => $source,
        'items' => $items,
        'env' => $env,
        'scripts' => [],
        'meta' => [],
    ];
}

function typephp_project_parse_ruby(string $dir): array
{
    $lines = typephp_project_read_lines($dir, 'Gemfile', 200);
    if (count($lines) === 0) {
        return [];
    }
    $items = [];
    foreach ($lines as $line) {
        if (preg_match('/^\s*gem\s+[\'"]([^\'"]+)[\'"](?:\s*,\s*[\'"]([^\'"]+)[\'"])?/', $line, $m) === 1) {
            $items[] = [
                'name' => trim((string)$m[1]),
                'version' => isset($m[2]) ? (string)$m[2] : '',
                'dev' => false,
            ];
        }
    }
    return [
        'ecosystem' => 'ruby',
        'label' => 'RubyGems',
        'file' => 'Gemfile',
        'items' => $items,
        'env' => [],
        'scripts' => [],
        'meta' => [],
    ];
}

function typephp_project_environment_files(string $dir): array
{
    $versionFiles = ['.php-version', '.nvmrc', '.node-version', '.tool-versions',
        '.python-version', '.ruby-version', '.java-version', '.go-version'];
    $markerFiles = ['.env.example', '.env', 'Dockerfile', 'docker-compose.yml',
        'docker-compose.yaml', 'compose.yaml', 'Makefile', 'php.ini', '.gitignore'];
    $result = [];
    foreach (array_merge($versionFiles, $markerFiles) as $name) {
        $path = $dir . '/' . $name;
        if (!is_file($path)) {
            continue;
        }
        $preview = '';
        if (in_array($name, $versionFiles, true)) {
            $preview = trim((string)file_get_contents($path));
            if (strlen($preview) > 120) $preview = substr($preview, 0, 120);
        }
        $result[] = ['file' => $name, 'content' => $preview];
    }
    return $result;
}

function typephp_project_analyze(string $dir): array
{
    if (!typephp_project_valid_dir($dir)) {
        return ['ok' => false, 'error' => 'invalid or missing project directory'];
    }
    $scan = typephp_project_scan_extensions($dir);
    $langCounts = [];
    foreach ($scan['counts'] as $ext => $count) {
        $lang = typephp_project_language_name((string)$ext);
        if ($lang !== '') {
            $langCounts[$lang] = isset($langCounts[$lang]) ? $langCounts[$lang] + $count : $count;
        }
    }
    $manifests = [
        'composer.json' => 'PHP', 'package.json' => 'Node.js',
        'go.mod' => 'Go', 'Cargo.toml' => 'Rust',
        'pom.xml' => 'Java', 'build.gradle' => 'Java',
        'pyproject.toml' => 'Python', 'requirements.txt' => 'Python',
        'Gemfile' => 'Ruby',
    ];
    foreach ($manifests as $file => $lang) {
        if (is_file($dir . '/' . $file)) {
            $langCounts[$lang] = isset($langCounts[$lang]) ? $langCounts[$lang] + 1 : 1;
        }
    }
    $languages = [];
    $total = 0;
    foreach ($langCounts as $name => $count) {
        $languages[] = ['name' => (string)$name, 'files' => $count];
        $total += $count;
    }
    // Insertion sort by file count descending, then by name.
    for ($i = 1; $i < count($languages); $i++) {
        $current = $languages[$i];
        $j = $i - 1;
        while ($j >= 0 && $languages[$j]['files'] < $current['files']) {
            $languages[$j + 1] = $languages[$j];
            $j--;
        }
        $languages[$j + 1] = $current;
    }
    for ($i = 0; $i < count($languages); $i++) {
        $languages[$i]['share'] = $total > 0
            ? (int)round($languages[$i]['files'] * 100 / $total) : 0;
    }
    $dependencies = [];
    foreach ([
        typephp_project_parse_composer($dir),
        typephp_project_parse_package($dir),
        typephp_project_parse_go_mod($dir),
        typephp_project_parse_cargo($dir),
        typephp_project_parse_python($dir),
        typephp_project_parse_java($dir),
        typephp_project_parse_ruby($dir),
    ] as $block) {
        if (count($block) > 0) {
            $dependencies[] = $block;
        }
    }
    $detected = [];
    foreach (array_keys($manifests) as $file) {
        if (is_file($dir . '/' . $file)) {
            $detected[] = $file;
        }
    }
    $badges = typephp_project_build_badges($languages, $detected, $dependencies);
    return [
        'ok' => true,
        'path' => $dir,
        'name' => basename($dir),
        'languages' => $languages,
        'primary_language' => count($badges) > 0 ? $badges[0]['name'] : '',
        'badges' => $badges,
        'vue' => typephp_project_detect_vue($languages, $dependencies),
        'nodejs' => in_array('package.json', $detected, true),
        'manifests' => $detected,
        'dependencies' => $dependencies,
        'environment' => typephp_project_environment_files($dir),
        'stats' => [
            'files_scanned' => $scan['scanned'],
            'truncated' => $scan['truncated'],
        ],
        'analyzed_at' => time(),
    ];
}

function typephp_project_display_name(array $payload, array $analysis): string
{
    $name = isset($payload['name']) ? trim((string)$payload['name']) : '';
    if ($name === '' || strlen($name) > 80 || strpos($name, "\r") !== false
        || strpos($name, "\n") !== false || strpos($name, '<') !== false) {
        return isset($analysis['name']) ? (string)$analysis['name'] : '';
    }
    return $name;
}

function typephp_cmd_projects(array $payload, string $action): array
{
    $path = isset($payload['path']) ? trim((string)$payload['path']) : '';
    $projects = typephp_projects_load();
    if ($action === 'project_list') {
        for ($i = 0; $i < count($projects); $i++) {
            if (!isset($projects[$i]['badges']) || !is_array($projects[$i]['badges'])) {
                $projects[$i]['badges'] = typephp_project_build_badges(
                    isset($projects[$i]['languages']) && is_array($projects[$i]['languages'])
                        ? $projects[$i]['languages'] : [],
                    isset($projects[$i]['manifests']) && is_array($projects[$i]['manifests'])
                        ? $projects[$i]['manifests'] : [],
                    isset($projects[$i]['dependencies']) && is_array($projects[$i]['dependencies'])
                        ? $projects[$i]['dependencies'] : []
                );
            }
        }
        if (isset($payload['refresh']) && $payload['refresh'] === true) {
            for ($i = 0; $i < count($projects); $i++) {
                typephp_job_checkpoint(10 + (int)(80 * $i / count($projects)));
                $oldPath = isset($projects[$i]['path']) ? (string)$projects[$i]['path'] : '';
                $oldName = isset($projects[$i]['name']) ? (string)$projects[$i]['name'] : '';
                $analysis = typephp_project_analyze($oldPath);
                $projects[$i]['error'] = $analysis['ok'] ? '' : ($analysis['error'] ?? 'invalid directory');
                if ($analysis['ok']) {
                    $analysis['php_path'] = (string)($projects[$i]['php_path'] ?? '');
                    $projects[$i] = $analysis;
                    if ($oldName !== '') {
                        $projects[$i]['name'] = $oldName;
                    }
                }
            }
            if (!typephp_projects_save($projects)) {
                return ['ok' => false, 'error' => 'cannot save projects'];
            }
        }
        return ['ok' => true, 'projects' => $projects];
    }
    if ($action === 'project_add') {
        $analysis = typephp_project_analyze($path);
        if (!$analysis['ok']) {
            return $analysis;
        }
        $analysis['name'] = typephp_project_display_name($payload, $analysis);
        $found = -1;
        for ($i = 0; $i < count($projects); $i++) {
            if (isset($projects[$i]['path']) && $projects[$i]['path'] === $path) {
                $found = $i;
                break;
            }
        }
        if ($found >= 0) {
            $analysis['php_path'] = (string)($projects[$found]['php_path'] ?? '');
            $projects[$found] = $analysis;
        } else {
            $projects[] = $analysis;
        }
        if (!typephp_projects_save($projects)) {
            return ['ok' => false, 'error' => 'cannot save projects'];
        }
        return ['ok' => true, 'project' => $analysis, 'projects' => $projects];
    }
    if ($action === 'project_remove') {
        $kept = [];
        $removed = false;
        foreach ($projects as $item) {
            if (isset($item['path']) && $item['path'] === $path) {
                $removed = true;
                continue;
            }
            $kept[] = $item;
        }
        if (!typephp_projects_save($kept)) {
            return ['ok' => false, 'error' => 'cannot save projects'];
        }
        return ['ok' => true, 'removed' => $removed, 'projects' => $kept];
    }
    if ($action === 'project_refresh' || $action === 'project_php') {
        $found = -1;
        for ($i = 0; $i < count($projects); $i++) {
            if (isset($projects[$i]['path']) && $projects[$i]['path'] === $path) {
                $found = $i;
                break;
            }
        }
        if ($found < 0) {
            return ['ok' => false, 'error' => 'project not found'];
        }
        if ($action === 'project_php') {
            $binding = $payload['php_path'] ?? null;
            if (!is_string($binding) || ($binding !== '' && !typephp_known_php($binding))) {
                return ['ok' => false, 'error' => 'PHP installation not found'];
            }
            $projects[$found]['php_path'] = $binding;
            if (!typephp_projects_save($projects)) return ['ok' => false, 'error' => 'cannot save projects'];
            return ['ok' => true, 'projects' => $projects];
        }
        $analysis = typephp_project_analyze($path);
        if (!$analysis['ok']) {
            return $analysis;
        }
        $analysis['php_path'] = (string)($projects[$found]['php_path'] ?? '');
        $oldName = isset($projects[$found]['name']) ? (string)$projects[$found]['name'] : '';
        $analysis['name'] = typephp_project_display_name($payload, $analysis);
        if ($oldName !== '' && (!isset($payload['name']) || trim((string)$payload['name']) === '')) {
            $analysis['name'] = $oldName;
        }
        $projects[$found] = $analysis;
        if (!typephp_projects_save($projects)) {
            return ['ok' => false, 'error' => 'cannot save projects'];
        }
        return ['ok' => true, 'project' => $analysis, 'projects' => $projects];
    }
    return ['ok' => false, 'error' => 'unknown project action'];
}

function typephp_project_open_command(string $target, string $dir): string
{
    if (typephp_is_windows()) {
        $q = typephp_ps_quote($dir);
        if ($target === 'vscode') {
            return 'Start-Process -FilePath "code" -ArgumentList @(' . $q . ')';
        }
        if ($target === 'explorer') {
            return 'Start-Process -FilePath "explorer.exe" -ArgumentList @(' . $q . ')';
        }
        $wt = typephp_cmd_available('wt');
        if ($wt !== '') {
            return 'Start-Process -FilePath ' . typephp_ps_quote($wt)
                . ' -ArgumentList @("-d", ' . $q . ')';
        }
        return 'Start-Process -FilePath "cmd.exe" -ArgumentList @("/k", ("cd /d " + ' . $q . '))';
    }
    $quoted = escapeshellarg($dir);
    if (typephp_is_macos()) {
        if ($target === 'vscode') {
            return 'open -a "Visual Studio Code" ' . $quoted;
        }
        if ($target === 'terminal') {
            return 'open -a Terminal ' . $quoted;
        }
        return 'open ' . $quoted;
    }
    if ($target === 'vscode') {
        $bin = typephp_cmd_available('code');
        if ($bin === '') {
            $bin = typephp_cmd_available('codium');
        }
        return $bin === '' ? '' : escapeshellarg($bin) . ' --new-window ' . $quoted;
    }
    if ($target === 'explorer') {
        $bin = typephp_cmd_available('xdg-open');
        return $bin === '' ? '' : escapeshellarg($bin) . ' ' . $quoted;
    }
    $terminals = [
        'x-terminal-emulator' => '--working-directory=',
        'gnome-terminal' => '--working-directory=',
        'xfce4-terminal' => '--working-directory=',
        'konsole' => '--workdir ',
        'tilix' => '-w ',
        'kitty' => '--working-directory ',
        'alacritty' => '--working-directory ',
    ];
    foreach ($terminals as $name => $flag) {
        $bin = typephp_cmd_available($name);
        if ($bin !== '') {
            return escapeshellarg($bin) . ' ' . $flag . escapeshellarg($dir);
        }
    }
    return '';
}

/** Launch VS Code, a terminal or the file browser for a registered project.
 *  Detached spawn keeps the WebView UI responsive. */
function typephp_project_open_tool(array $payload): array
{
    $target = isset($payload['target']) ? trim((string)$payload['target']) : '';
    if (!in_array($target, ['vscode', 'terminal', 'explorer'], true)) {
        return ['ok' => false, 'error' => 'unknown open target'];
    }
    $path = isset($payload['path']) ? trim((string)$payload['path']) : '';
    if (!typephp_project_valid_dir($path)) {
        return ['ok' => false, 'error' => 'invalid project directory'];
    }
    $registered = false;
    foreach (typephp_projects_load() as $item) {
        if (is_array($item) && isset($item['path']) && $item['path'] === $path) {
            $registered = true;
            break;
        }
    }
    if (!$registered) {
        return ['ok' => false, 'error' => 'project not registered'];
    }
    $cmd = typephp_project_open_command($target, $path);
    if ($cmd === '') {
        return ['ok' => false, 'error' => 'launcher not found for ' . $target];
    }
    typephp_open_external_tool($cmd);
    return ['ok' => true, 'target' => $target, 'path' => $path, 'launched' => true];
}
