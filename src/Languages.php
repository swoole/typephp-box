<?php

/** First non-empty line of a fixed probe command. */
function typephp_probe_first_line(string $command): string
{
    $out = trim(typephp_shell_exec($command));
    $out = preg_replace('/\x1b\[[0-9;]*m/', '', $out);
    if ($out === '') {
        return '';
    }
    $lines = explode("\n", $out);
    return trim((string)$lines[0]);
}

function typephp_probe_env(array $names): array
{
    $items = [];
    foreach ($names as $name) {
        $value = (string)getenv((string)$name);
        if ($value !== '') {
            $items[] = ['name' => (string)$name, 'value' => $value];
        }
    }
    return $items;
}

/** Batch-resolve installed binaries in one shell call. */
function typephp_probe_bin_map(array $names): array
{
    $clean = [];
    foreach ($names as $name) {
        $bin = (string)$name;
        if (preg_match('/^[A-Za-z0-9_.+-]+$/D', $bin) === 1) {
            $clean[] = $bin;
        }
    }
    if (count($clean) === 0) {
        return [];
    }
    if (typephp_is_windows()) {
        // One Get-Command call with all names is far faster than N sequential calls.
        $quoted = [];
        foreach ($clean as $bin) {
            $quoted[] = typephp_ps_quote($bin);
        }
        $ps = '$seen=@{}; Get-Command ' . implode(',', $quoted)
            . ' -ErrorAction SilentlyContinue | Where-Object {$_.Source} | ForEach-Object {'
            . "\$n=\$_.Name -replace '\\.[^.]+$','';"
            . 'if(-not $seen.ContainsKey($n)){$seen[$n]=1; $n + "=" + $_.Source}}';
        $out = (string)preg_replace('/\r/', '', typephp_ps_run($ps));
    } else {
        $loop = 'for b in ' . implode(' ', $clean) . '; do p=$(command -v "$b" 2>/dev/null); ' .
            'if [ -n "$p" ]; then echo "$b=$p"; fi; done';
        if (typephp_is_macos()) {
            $loop = 'PATH=/opt/homebrew/bin:/usr/local/bin:$PATH; ' . $loop;
        }
        $out = typephp_shell_exec(typephp_timeout_cmd('10s', '/bin/sh -c ' . escapeshellarg($loop)));
    }
    $found = [];
    foreach (explode("\n", $out) as $line) {
        $line = trim((string)$line);
        $eq = strpos($line, '=');
        if ($eq === false || $eq === 0) {
            continue;
        }
        $found[substr($line, 0, $eq)] = substr($line, $eq + 1);
    }
    return $found;
}

/** Render a version probe command for the current platform. */
function typephp_version_cmd_for(string $binPath, string $template): string
{
    if (typephp_is_windows()) {
        if ($template === 'PSWINDOWS') {
            // Single quotes keep $PSVersionTable intact until the probed
            // child PowerShell expands it; double quotes would interpolate
            // the parent process version instead.
            return '& ' . typephp_ps_quote($binPath)
                . " -NoProfile -Command '\$PSVersionTable.PSVersion.ToString()'";
        }
        if ($template === 'CMDVERSION') {
            return '& ' . typephp_ps_quote($binPath) . ' /c ver';
        }
        $cmd = str_replace('%s', '& ' . typephp_ps_quote($binPath), $template);
        return str_replace('2>/dev/null', '2>$null', $cmd);
    }
    return str_replace('%s', escapeshellarg($binPath), $template);
}

/** Run a single version probe. */
function typephp_probe_version(string $binPath, string $template): string
{
    $cmd = typephp_version_cmd_for($binPath, $template);
    if (typephp_is_windows()) {
        return typephp_ps_first_line($cmd);
    }
    return typephp_probe_first_line(typephp_timeout_cmd('3s', $cmd));
}

/** Batch version probes into a single shell invocation.
 *  Keeping this to one process avoids seconds of UI stalls on Windows. */
function typephp_probe_versions_batch(array $probes): array
{
    if (count($probes) === 0) {
        return [];
    }
    $out = '';
    if (typephp_is_windows()) {
        $lines = ['$ProgressPreference="SilentlyContinue";[Console]::OutputEncoding=[System.Text.Encoding]::UTF8;'];
        foreach ($probes as $key => $probe) {
            $tpl = (string)$probe['template'];
            $suffix = (strpos($tpl, '2>&1') !== false || strpos($tpl, '2>$null') !== false
                || strpos($tpl, '2>/dev/null') !== false)
                ? '' : ' 2>$null';
            $lines[] = "'__TPV_" . (string)$key . "__'";
            $lines[] = 'try { ' . typephp_version_cmd_for((string)$probe['bin'], $tpl)
                . $suffix . ' | Select-Object -First 3 } catch {}';
        }
        $out = (string)preg_replace('/\r/', '', typephp_ps_run(implode('; ', $lines)));
    } else {
        $lines = [];
        foreach ($probes as $key => $probe) {
            $tpl = (string)$probe['template'];
            $suffix = (strpos($tpl, '2>&1') !== false || strpos($tpl, '2>/dev/null') !== false)
                ? '' : ' 2>/dev/null';
            $lines[] = 'echo __TPV_' . (string)$key . '__';
            $lines[] = typephp_version_cmd_for((string)$probe['bin'], $tpl)
                . $suffix . ' | head -n 3';
        }
        $script = '/bin/sh -c ' . escapeshellarg(implode('; ', $lines));
        $out = typephp_shell_exec(typephp_timeout_cmd('20s', $script));
    }
    $versions = [];
    $key = '';
    foreach (explode("\n", $out) as $line) {
        $line = trim((string)$line);
        $line = preg_replace('/\x1b\[[0-9;]*m/', '', $line);
        if (strpos($line, '__TPV_') === 0 && substr($line, -2) === '__') {
            $key = substr($line, 6, strlen($line) - 8);
            continue;
        }
        if ($key !== '' && $line !== '') {
            if (!isset($versions[$key])) {
                $versions[$key] = $line;
            }
            $key = '';
        }
    }
    return $versions;
}

/** Base catalog of runtime families; only detected ones are reported. */
function typephp_language_catalog_base(): array
{
    return [
        ['id' => 'node', 'label' => 'Node.js', 'bins' => 'node',
            'version' => '%s --version 2>/dev/null', 'env' => 'NODE_HOME,NVM_DIR',
            'tools' => 'npm,npx,pnpm,yarn,corepack'],
        ['id' => 'deno', 'label' => 'Deno', 'bins' => 'deno',
            'version' => '%s --version 2>/dev/null', 'env' => 'DENO_DIR', 'tools' => ''],
        ['id' => 'bun', 'label' => 'Bun', 'bins' => 'bun',
            'version' => '%s --version 2>/dev/null', 'env' => 'BUN_INSTALL', 'tools' => ''],
        ['id' => 'typescript', 'label' => 'TypeScript', 'bins' => 'tsc',
            'version' => '%s --version 2>/dev/null', 'env' => '', 'tools' => 'ts-node,tsx'],
        ['id' => 'java', 'label' => 'Java (JDK/JRE)', 'bins' => 'java',
            'version' => '%s -version 2>&1', 'env' => 'JAVA_HOME,JDK_HOME',
            'tools' => 'javac,mvn,gradle,scala,sbt'],
        ['id' => 'kotlin', 'label' => 'Kotlin', 'bins' => 'kotlinc',
            'version' => '%s -version 2>&1', 'env' => 'KOTLIN_HOME', 'tools' => ''],
        ['id' => 'scala', 'label' => 'Scala', 'bins' => 'scala',
            'version' => '%s -version 2>&1', 'env' => 'SCALA_HOME', 'tools' => 'sbt'],
        ['id' => 'go', 'label' => 'Go', 'bins' => 'go',
            'version' => '%s version 2>/dev/null', 'env' => 'GOROOT,GOPATH', 'tools' => 'gofmt,dlv'],
        ['id' => 'rust', 'label' => 'Rust', 'bins' => 'rustc',
            'version' => '%s --version 2>/dev/null', 'env' => 'CARGO_HOME,RUSTUP_HOME',
            'tools' => 'cargo,rustup'],
        ['id' => 'python', 'label' => 'Python', 'bins' => 'python3,python',
            'version' => '%s --version 2>&1', 'env' => 'PYTHON_HOME,VIRTUAL_ENV,CONDA_PREFIX',
            'tools' => 'pip,pip3,uv,poetry,pytest'],
        ['id' => 'php', 'label' => 'PHP', 'bins' => 'php',
            'version' => '%s --version 2>/dev/null', 'env' => 'PHPX_HOME,PHP_HOME',
            'tools' => 'composer,php-fpm,php-config'],
        ['id' => 'ruby', 'label' => 'Ruby', 'bins' => 'ruby',
            'version' => '%s --version 2>/dev/null', 'env' => 'GEM_HOME,RBENV_ROOT',
            'tools' => 'gem,bundle,bundler'],
        ['id' => 'perl', 'label' => 'Perl', 'bins' => 'perl',
            'version' => '%s -v 2>&1', 'env' => 'PERL5LIB', 'tools' => 'cpan,cpanm'],
        ['id' => 'lua', 'label' => 'Lua', 'bins' => 'lua,lua5.4,lua5.3',
            'version' => '%s -v 2>&1', 'env' => 'LUA_PATH,LUA_CPATH', 'tools' => 'luarocks'],
        ['id' => 'zig', 'label' => 'Zig', 'bins' => 'zig',
            'version' => '%s version 2>/dev/null', 'env' => 'ZIG_GLOBAL_CACHE_DIR', 'tools' => ''],
        ['id' => 'nim', 'label' => 'Nim', 'bins' => 'nim',
            'version' => '%s --version 2>/dev/null', 'env' => 'NIMBLE_DIR', 'tools' => 'nimble'],
        ['id' => 'crystal', 'label' => 'Crystal', 'bins' => 'crystal',
            'version' => '%s --version 2>/dev/null', 'env' => '', 'tools' => 'shards'],
        ['id' => 'dart', 'label' => 'Dart', 'bins' => 'dart',
            'version' => '%s --version 2>&1', 'env' => 'DART_SDK', 'tools' => 'flutter'],
        ['id' => 'flutter', 'label' => 'Flutter', 'bins' => 'flutter',
            'version' => '%s --version 2>/dev/null', 'env' => 'FLUTTER_ROOT', 'tools' => 'dart'],
        ['id' => 'swift', 'label' => 'Swift', 'bins' => 'swift',
            'version' => '%s --version 2>/dev/null', 'env' => '', 'tools' => 'swiftc'],
        ['id' => 'elixir', 'label' => 'Elixir', 'bins' => 'elixir',
            'version' => '%s --version 2>/dev/null', 'env' => 'MIX_HOME', 'tools' => 'mix,iex'],
        ['id' => 'erlang', 'label' => 'Erlang / OTP', 'bins' => 'erl',
            'version' => '%s -version 2>&1', 'env' => 'ERLANG_HOME', 'tools' => 'rebar3'],
        ['id' => 'haskell', 'label' => 'Haskell', 'bins' => 'ghc',
            'version' => '%s --version 2>/dev/null', 'env' => 'GHCUP_INSTALL_BASE_PREFIX',
            'tools' => 'cabal,stack'],
        ['id' => 'ocaml', 'label' => 'OCaml', 'bins' => 'ocaml',
            'version' => '%s -version 2>&1', 'env' => 'OPAMROOT', 'tools' => 'opam,dune'],
        ['id' => 'clojure', 'label' => 'Clojure', 'bins' => 'clojure',
            'version' => '%s --version 2>&1', 'env' => '', 'tools' => 'lein,bb'],
        ['id' => 'groovy', 'label' => 'Groovy', 'bins' => 'groovy',
            'version' => '%s --version 2>/dev/null', 'env' => 'GROOVY_HOME', 'tools' => ''],
        ['id' => 'dotnet', 'label' => '.NET', 'bins' => 'dotnet',
            'version' => '%s --version 2>/dev/null', 'env' => 'DOTNET_ROOT', 'tools' => ''],
        ['id' => 'julia', 'label' => 'Julia', 'bins' => 'julia',
            'version' => '%s --version 2>/dev/null', 'env' => 'JULIA_DEPOT_PATH', 'tools' => ''],
        ['id' => 'r', 'label' => 'R', 'bins' => 'Rscript',
            'version' => '%s --version 2>&1', 'env' => 'R_HOME', 'tools' => 'R'],
        ['id' => 'tcl', 'label' => 'Tcl', 'bins' => 'tclsh',
            'version' => "echo 'puts [info patchlevel]' | %s 2>/dev/null", 'env' => '', 'tools' => 'wish'],
        ['id' => 'cpp', 'label' => 'C / C++', 'bins' => 'gcc,clang',
            'version' => '%s --version 2>/dev/null', 'env' => 'CC,CXX',
            'tools' => 'g++,clang++,make,cmake,ninja'],
    ];
}

/** Platform-specific command-line shell entries prepended to the catalog. */
function typephp_language_catalog(): array
{
    $catalog = typephp_language_catalog_base();
    if (typephp_is_windows()) {
        // Windows has no POSIX shell language runtime; report the native
        // command-line shells instead of WSL's bash.exe shim.
        $shells = [
            ['id' => 'powershell', 'label' => 'PowerShell',
                'bins' => 'pwsh,powershell', 'version' => 'PSWINDOWS',
                'env' => 'PSModulePath', 'tools' => ''],
            ['id' => 'cmd', 'label' => 'Command Prompt (CMD)',
                'bins' => 'cmd', 'version' => 'CMDVERSION',
                'env' => 'COMSPEC', 'tools' => ''],
        ];
        foreach ($catalog as $entry) {
            $shells[] = $entry;
        }
        return $shells;
    }
    $catalog[] = ['id' => 'shell', 'label' => 'Shell', 'bins' => 'bash,zsh,fish',
        'version' => '%s --version 2>/dev/null', 'env' => 'SHELL', 'tools' => ''];
    return $catalog;
}

/** Detect installed language runtimes and expose only those actually found. */
function typephp_cmd_languages(array $payload = []): array
{
    $cached = typephp_cache_get('languages', typephp_cache_force($payload) ? -1 : 86400);
    if (count($cached) > 0) {
        return $cached;
    }
    $catalog = typephp_language_catalog();
    $names = [];
    $seen = [];
    foreach ($catalog as $entry) {
        foreach (explode(',', $entry['bins']) as $bin) {
            if (!isset($seen[$bin])) {
                $seen[$bin] = true;
                $names[] = $bin;
            }
        }
        if ($entry['tools'] !== '') {
            foreach (explode(',', $entry['tools']) as $tool) {
                if (!isset($seen[$tool])) {
                    $seen[$tool] = true;
                    $names[] = $tool;
                }
            }
        }
    }
    $bins = typephp_probe_bin_map($names);

    // Collect every version probe first, then execute them in one shell call.
    $probes = [];
    $probeKeys = [];
    $mainKeys = [];
    $toolKeys = [];
    foreach ($catalog as $entry) {
        $chosen = '';
        foreach (explode(',', $entry['bins']) as $bin) {
            if (isset($bins[$bin])) {
                $chosen = $bin;
                break;
            }
        }
        if ($chosen === '') {
            continue;
        }
        $sig = $bins[$chosen] . '|' . (string)$entry['version'];
        if (!isset($probeKeys[$sig])) {
            $key = (string)count($probes);
            $probeKeys[$sig] = $key;
            $probes[$key] = ['bin' => $bins[$chosen], 'template' => (string)$entry['version']];
        }
        $mainKeys[$entry['id']] = $probeKeys[$sig];
        if ($entry['tools'] !== '') {
            foreach (explode(',', $entry['tools']) as $tool) {
                if (!isset($bins[$tool]) || isset($toolKeys[$tool])) {
                    continue;
                }
                $tsig = $bins[$tool] . '|%s --version 2>&1';
                if (!isset($probeKeys[$tsig])) {
                    $tkey = (string)count($probes);
                    $probeKeys[$tsig] = $tkey;
                    $probes[$tkey] = ['bin' => $bins[$tool], 'template' => '%s --version 2>&1'];
                }
                $toolKeys[$tool] = $probeKeys[$tsig];
            }
        }
    }
    $versions = typephp_probe_versions_batch($probes);

    $items = [];
    foreach ($catalog as $entry) {
        $chosen = '';
        foreach (explode(',', $entry['bins']) as $bin) {
            if (isset($bins[$bin])) {
                $chosen = $bin;
                break;
            }
        }
        if ($chosen === '') {
            continue;
        }
        $env = $entry['env'] !== ''
            ? typephp_probe_env(explode(',', $entry['env']))
            : [];
        $tools = [];
        if ($entry['tools'] !== '') {
            foreach (explode(',', $entry['tools']) as $tool) {
                if (isset($bins[$tool])) {
                    $tools[] = [
                        'name' => $tool,
                        'path' => $bins[$tool],
                        'version' => isset($versions[$toolKeys[$tool]]) ? $versions[$toolKeys[$tool]] : '',
                        'installed' => true,
                    ];
                }
            }
        }
        $items[] = [
            'id' => $entry['id'],
            'label' => $entry['label'],
            'installed' => true,
            'version' => isset($versions[$mainKeys[$entry['id']]]) ? $versions[$mainKeys[$entry['id']]] : '',
            'path' => $bins[$chosen],
            'env' => $env,
            'tools' => $tools,
        ];
    }
    $result = ['total' => count($items), 'items' => $items];
    typephp_cache_set('languages', $result);
    return $result;
}
