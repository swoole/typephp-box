<?php

/** First non-empty line of a fixed probe command. */
function typephp_probe_first_line(string $command): string
{
    $out = trim((string)shell_exec($command));
    $out = preg_replace('/\x1b\[[0-9;]*m/', '', $out);
    if ($out === '') {
        return '';
    }
    $lines = explode("\n", $out);
    return trim((string)$lines[0]);
}

function typephp_probe_bin_path(string $name): string
{
    return typephp_probe_first_line('command -v ' . escapeshellarg($name) . ' 2>/dev/null');
}

function typephp_probe_tool(string $name, string $versionCommand): array
{
    $path = typephp_probe_bin_path($name);
    $version = $path !== '' ? typephp_probe_first_line($versionCommand) : '';
    return [
        'name' => $name,
        'path' => $path,
        'version' => $version,
        'installed' => $path !== '',
    ];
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

/** Check Node.js, Java, Go and Rust runtimes and their toolchains. */
function typephp_cmd_languages(): array
{
    $cached = typephp_cache_get('languages', 86400);
    if (count($cached) > 0) {
        return $cached;
    }
    $nodeVersion = typephp_probe_first_line('node --version 2>/dev/null');
    $nodePath = typephp_probe_bin_path('node');
    $javaRaw = typephp_probe_first_line('java -version 2>&1');
    $javaPath = typephp_probe_bin_path('java');
    $goRaw = typephp_probe_first_line('go version 2>/dev/null');
    $goPath = typephp_probe_bin_path('go');
    $rustVersion = typephp_probe_first_line('rustc --version 2>/dev/null');
    $rustPath = typephp_probe_bin_path('rustc');

    $goEnv = [];
    if ($goPath !== '') {
        $goroot = typephp_probe_first_line('go env GOROOT 2>/dev/null');
        $gopath = typephp_probe_first_line('go env GOPATH 2>/dev/null');
        if ($goroot !== '') {
            $goEnv[] = ['name' => 'GOROOT', 'value' => $goroot];
        }
        if ($gopath !== '') {
            $goEnv[] = ['name' => 'GOPATH', 'value' => $gopath];
        }
    }

    $result = [
        'total' => 4,
        'items' => [
            [
                'id' => 'node',
                'label' => 'Node.js',
                'installed' => $nodeVersion !== '' || $nodePath !== '',
                'version' => $nodeVersion,
                'path' => $nodePath,
                'env' => typephp_probe_env(['NODE_HOME', 'NVM_DIR']),
                'tools' => [
                    typephp_probe_tool('npm', 'npm --version 2>/dev/null'),
                    typephp_probe_tool('npx', 'npx --version 2>/dev/null'),
                    typephp_probe_tool('pnpm', 'pnpm --version 2>/dev/null'),
                    typephp_probe_tool('yarn', 'yarn --version 2>/dev/null'),
                ],
            ],
            [
                'id' => 'java',
                'label' => 'Java (JDK/JRE)',
                'installed' => $javaRaw !== '' || $javaPath !== '',
                'version' => $javaRaw,
                'path' => $javaPath,
                'env' => typephp_probe_env(['JAVA_HOME']),
                'tools' => [
                    typephp_probe_tool('javac', 'javac -version 2>&1'),
                    typephp_probe_tool('mvn', 'mvn --version 2>/dev/null'),
                    typephp_probe_tool('gradle', 'gradle --version 2>/dev/null'),
                ],
            ],
            [
                'id' => 'go',
                'label' => 'Go',
                'installed' => $goRaw !== '' || $goPath !== '',
                'version' => $goRaw,
                'path' => $goPath,
                'env' => $goEnv,
                'tools' => [],
            ],
            [
                'id' => 'rust',
                'label' => 'Rust',
                'installed' => $rustVersion !== '' || $rustPath !== '',
                'version' => $rustVersion,
                'path' => $rustPath,
                'env' => typephp_probe_env(['CARGO_HOME', 'RUSTUP_HOME']),
                'tools' => [
                    typephp_probe_tool('cargo', 'cargo --version 2>/dev/null'),
                    typephp_probe_tool('rustup', 'rustup --version 2>/dev/null'),
                ],
            ],
        ],
    ];
    typephp_cache_set('languages', $result);
    return $result;
}
