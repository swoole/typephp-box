<?php

/** Format a byte count using binary units. */
function typephp_human_bytes(float $bytes): string
{
    $units = ['B', 'KB', 'MB', 'GB', 'TB'];
    $value = $bytes;
    $i = 0;
    while ($value >= 1024 && $i < 4) {
        $value = $value / 1024;
        $i++;
    }
    return (string)round($value, $i === 0 ? 0 : 1) . ' ' . $units[$i];
}

function typephp_human_duration(int $seconds): string
{
    if ($seconds < 0) {
        $seconds = 0;
    }
    $days = (int)floor($seconds / 86400);
    $hours = (int)floor(($seconds % 86400) / 3600);
    $minutes = (int)floor(($seconds % 3600) / 60);
    return $days . 'd ' . $hours . 'h ' . $minutes . 'm';
}

function typephp_system_os(): array
{
    $result = [
        'uname' => php_uname('s') . ' ' . php_uname('r') . ' ' . php_uname('m'),
        'kernel' => php_uname('r'),
        'arch' => php_uname('m'),
        'hostname' => php_uname('n'),
        'distro' => '',
        'id' => '',
        'version_id' => '',
    ];
    if (typephp_is_windows()) {
        $raw = typephp_ps_first_line(
            '$os=Get-CimInstance Win32_OperatingSystem; '
            . '$os.Caption + "|" + $os.Version + "|" + [Environment]::OSVersion.Version.ToString()'
        );
        $parts = explode('|', $raw);
        if (count($parts) >= 3) {
            $result['distro'] = trim($parts[0]) . ' ' . trim($parts[1]);
            $result['version_id'] = trim($parts[1]);
            $result['kernel'] = trim($parts[2]);
        } else {
            $result['distro'] = 'Windows';
        }
        $result['id'] = 'windows';
        $result['uname'] = 'Windows NT ' . $result['kernel'] . ' ' . $result['arch'];
        return $result;
    }
    if (typephp_is_macos()) {
        $version = typephp_sw_vers('-productVersion');
        $build = typephp_sw_vers('-buildVersion');
        $product = typephp_sw_vers('-productName');
        if ($product === '') {
            $product = 'macOS';
        }
        $result['distro'] = $product . ' ' . $version . ($build !== '' ? ' (' . $build . ')' : '');
        $result['id'] = 'macos';
        $result['version_id'] = $version;
        return $result;
    }
    if (is_file('/etc/os-release')) {
        foreach (explode("\n", (string)file_get_contents('/etc/os-release')) as $raw) {
            $line = trim((string)$raw);
            if ($line === '' || $line[0] === '#') {
                continue;
            }
            $eq = strpos($line, '=');
            if ($eq === false) {
                continue;
            }
            $key = trim(substr($line, 0, $eq));
            $value = trim(trim(substr($line, $eq + 1)), "\"'");
            if ($key === 'PRETTY_NAME') {
                $result['distro'] = $value;
            } elseif ($key === 'ID') {
                $result['id'] = $value;
            } elseif ($key === 'VERSION_ID') {
                $result['version_id'] = $value;
            }
        }
    }
    if ($result['distro'] === '') {
        $result['distro'] = php_uname('s') . ' ' . php_uname('r');
    }
    return $result;
}

function typephp_system_cpu(): array
{
    $model = 'unknown';
    $logical = 0;
    $coresPerSocket = 0;
    $sockets = [];
    if (typephp_is_windows()) {
        $raw = typephp_ps_first_line(
            '$c=@(Get-CimInstance Win32_Processor); '
            . '@([string][Environment]::ProcessorCount, [string]$c[0].Name, '
            . '[string](($c | Measure-Object -Property NumberOfCores -Sum).Sum), '
            . '[string]$c.Count) -join "|"'
        );
        $parts = explode('|', $raw);
        $logical = count($parts) >= 1 ? (int)$parts[0] : 0;
        $model = count($parts) >= 2 && trim($parts[1]) !== '' ? trim($parts[1]) : 'unknown';
        $cores = count($parts) >= 3 ? (int)$parts[2] : 0;
        $socketCount = count($parts) >= 4 ? (int)$parts[3] : 1;
        return [
            'model' => $model,
            'logical' => $logical > 0 ? $logical : 1,
            'cores' => $cores > 0 ? $cores : $logical,
            'sockets' => $socketCount > 0 ? $socketCount : 1,
        ];
    }
    if (typephp_is_macos()) {
        $model = typephp_sysctl_string('machdep.cpu.brand_string');
        $logical = (int)typephp_sysctl_string('hw.ncpu');
        $cores = (int)typephp_sysctl_string('hw.physicalcpu');
        $socketCount = (int)typephp_sysctl_string('hw.packages');
        return [
            'model' => $model !== '' ? $model : 'Apple Silicon / Intel',
            'logical' => $logical,
            'cores' => $cores > 0 ? $cores : $logical,
            'sockets' => $socketCount > 0 ? $socketCount : 1,
        ];
    }
    if (is_file('/proc/cpuinfo')) {
        foreach (explode("\n", (string)file_get_contents('/proc/cpuinfo')) as $raw) {
            $line = (string)$raw;
            $pos = strpos($line, ':');
            if ($pos === false) {
                continue;
            }
            $key = trim(substr($line, 0, $pos));
            $value = trim(substr($line, $pos + 1));
            if ($key === 'model name' && $model === 'unknown') {
                $model = $value;
            } elseif ($key === 'processor') {
                $logical++;
            } elseif ($key === 'cpu cores' && $coresPerSocket === 0) {
                $coresPerSocket = (int)$value;
            } elseif ($key === 'physical id' && $value !== '') {
                $sockets[$value] = 1;
            }
        }
    }
    $socketCount = count($sockets);
    if ($socketCount < 1) {
        $socketCount = 1;
    }
    $cores = $coresPerSocket * $socketCount;
    if ($cores < 1) {
        $cores = $logical;
    }
    return [
        'model' => $model,
        'logical' => $logical,
        'cores' => $cores,
        'sockets' => $socketCount,
    ];
}

function typephp_system_memory(): array
{
    $total = 0.0;
    $available = 0.0;
    $free = 0.0;
    $swapTotal = 0.0;
    $swapFree = 0.0;
    if (typephp_is_windows()) {
        $raw = typephp_ps_first_line(
            '$os=Get-CimInstance Win32_OperatingSystem; '
            . '@([string][math]::Round([double]$os.TotalVisibleMemorySize*1024), '
            . '[string][math]::Round([double]$os.FreePhysicalMemory*1024)) -join "|"'
        );
        $parts = explode('|', $raw);
        if (count($parts) >= 2) {
            $total = (float)$parts[0];
            $free = (float)$parts[1];
            $available = $free;
        }
        $swap = typephp_ps_first_line(
            '$p=@(Get-CimInstance Win32_PageFileUsage -ErrorAction SilentlyContinue); '
            . 'if($p.Count -gt 0){($p | Measure-Object -Property AllocatedBaseSize -Sum).Sum}'
        );
        if ($swap !== '') {
            $swapTotal = (float)$swap * 1024 * 1024;
            $swapFree = $swapTotal;
        }
    } else if (typephp_is_macos()) {
        $total = (float)typephp_sysctl_string('hw.memsize');
        $vmStat = typephp_shell_exec('vm_stat 2>/dev/null');
        $pageSize = 4096;
        if (preg_match('/page size of (\d+) bytes/', $vmStat, $m) === 1) {
            $pageSize = (int)$m[1];
        }
        $freePages = 0;
        $inactivePages = 0;
        $purgeablePages = 0;
        foreach (explode("\n", $vmStat) as $line) {
            if (preg_match('/^Pages free:\s+(\d+)\./', $line, $m) === 1) {
                $freePages = (int)$m[1];
            } elseif (preg_match('/^Pages inactive:\s+(\d+)\./', $line, $m) === 1) {
                $inactivePages = (int)$m[1];
            } elseif (preg_match('/^Pages purgeable:\s+(\d+)\./', $line, $m) === 1) {
                $purgeablePages = (int)$m[1];
            }
        }
        $available = (float)($freePages + $inactivePages + $purgeablePages) * $pageSize;
        if ($available < 1) {
            $available = (float)$freePages * $pageSize;
        }
        $swap = typephp_sysctl_string('vm.swapusage');
        if (preg_match('/total\s*=\s*([0-9.]+)M/', $swap, $m) === 1) {
            $swapTotal = (float)$m[1] * 1024 * 1024;
        }
        if (preg_match('/free\s*=\s*([0-9.]+)M/', $swap, $m) === 1) {
            $swapFree = (float)$m[1] * 1024 * 1024;
        }
        $free = (float)$freePages * $pageSize;
    } else if (is_file('/proc/meminfo')) {
        foreach (explode("\n", (string)file_get_contents('/proc/meminfo')) as $raw) {
            $line = (string)$raw;
            $pos = strpos($line, ':');
            if ($pos === false) {
                continue;
            }
            $key = trim(substr($line, 0, $pos));
            $value = (float)trim(substr($line, $pos + 1)) * 1024;
            if ($key === 'MemTotal') {
                $total = $value;
            } elseif ($key === 'MemAvailable') {
                $available = $value;
            } elseif ($key === 'MemFree') {
                $free = $value;
            } elseif ($key === 'SwapTotal') {
                $swapTotal = $value;
            } elseif ($key === 'SwapFree') {
                $swapFree = $value;
            }
        }
    }
    if ($available < 1) {
        $available = $free;
    }
    $used = $total > 0 && $total >= $available ? $total - $available : 0.0;
    return [
        'total' => (int)$total,
        'available' => (int)$available,
        'used' => (int)$used,
        'total_human' => typephp_human_bytes($total),
        'available_human' => typephp_human_bytes($available),
        'used_human' => typephp_human_bytes($used),
        'used_percent' => $total > 0 ? (float)round(($used / $total) * 100, 1) : 0.0,
        'swap_total' => (int)$swapTotal,
        'swap_free' => (int)$swapFree,
        'swap_total_human' => typephp_human_bytes($swapTotal),
    ];
}

function typephp_system_disks(): array
{
    $items = [];
    if (typephp_is_windows()) {
        $raw = (string)preg_replace('/\r/', '', typephp_ps_run(
            'Get-CimInstance Win32_LogicalDisk -Filter "DriveType=3" | ForEach-Object { '
            . '$_.DeviceID + "|" + [math]::Round([double]$_.Size) + "|" + '
            . '[math]::Round([double]$_.FreeSpace) }'
        ));
        foreach (explode("\n", $raw) as $line) {
            $line = trim((string)$line);
            if ($line === '') {
                continue;
            }
            $cols = explode('|', $line);
            if (count($cols) < 3) {
                continue;
            }
            $size = (float)$cols[1];
            $available = (float)$cols[2];
            $used = $size > $available ? $size - $available : 0.0;
            $percent = $size > 0 ? (string)round(($used / $size) * 100, 1) : '0';
            $items[] = [
                'filesystem' => $cols[0],
                'mount' => $cols[0] . '\\',
                'size_human' => typephp_human_bytes($size),
                'used_human' => typephp_human_bytes($used),
                'available_human' => typephp_human_bytes($available),
                'percent' => $percent,
            ];
        }
        return $items;
    }
    $raw = trim(typephp_shell_exec(
        typephp_is_macos() ? 'df -P 2>/dev/null' : 'df -P -x tmpfs -x devtmpfs 2>/dev/null'
    ));
    foreach (explode("\n", $raw) as $rawLine) {
        $line = trim((string)$rawLine);
        if ($line === '') {
            continue;
        }
        $cols = preg_split('/\s+/', $line);
        if (!is_array($cols) || count($cols) < 6) {
            continue;
        }
        $fs = (string)$cols[0];
        $mount = (string)$cols[5];
        if (strpos($fs, 'Filesystem') === 0 || strpos($mount, ' ') !== false
            || $fs === 'map' || strpos($fs, 'devfs') === 0) {
            continue;
        }
        if (typephp_is_macos() && strpos($mount, '/System/Volumes/') === 0
            && $mount !== '/System/Volumes/Data') {
            continue;
        }
        $size = (float)$cols[1] * 1024;
        $used = (float)$cols[2] * 1024;
        $available = (float)$cols[3] * 1024;
        $items[] = [
            'filesystem' => $fs,
            'mount' => $mount,
            'size_human' => typephp_human_bytes($size),
            'used_human' => typephp_human_bytes($used),
            'available_human' => typephp_human_bytes($available),
            'percent' => (string)$cols[4],
        ];
    }
    return $items;
}

function typephp_system_network(): array
{
    $items = [];
    if (typephp_is_windows()) {
        $addrRaw = (string)preg_replace('/\r/', '', typephp_ps_run(
            'Get-NetIPAddress -AddressFamily IPv4 -ErrorAction SilentlyContinue | '
            . 'Where-Object {$_.IPAddress -ne "127.0.0.1"} | Select-Object -ExpandProperty IPAddress'
        ));
        $addrs = [];
        foreach (explode("\n", $addrRaw) as $line) {
            $addr = trim((string)$line);
            if ($addr !== '') {
                $addrs[] = $addr;
            }
        }
        $statRaw = (string)preg_replace('/\r/', '', typephp_ps_run(
            'Get-CimInstance Win32_PerfRawData_Tcpip_NetworkInterface -ErrorAction SilentlyContinue | '
            . 'ForEach-Object { $_.Name + "|" + $_.BytesReceivedPersec + "|" + $_.BytesSentPersec + "|" + '
            . '$_.PacketsReceivedPersec + "|" + $_.PacketsSentPersec }'
        ));
        foreach (explode("\n", $statRaw) as $line) {
            $line = trim((string)$line);
            if ($line === '') {
                continue;
            }
            $cols = explode('|', $line);
            if (count($cols) < 5) {
                continue;
            }
            $rx = (float)$cols[1];
            $tx = (float)$cols[2];
            $iface = trim((string)$cols[0]);
            $items[] = [
                'iface' => $iface,
                'rx' => (int)$rx,
                'tx' => (int)$tx,
                'rx_human' => typephp_human_bytes($rx),
                'tx_human' => typephp_human_bytes($tx),
                'rx_packets' => (int)$cols[3],
                'tx_packets' => (int)$cols[4],
            ];
        }
        return ['addresses' => implode(' ', $addrs), 'interfaces' => $items];
    }
    if (typephp_is_macos()) {
        $addrs = [];
        foreach (explode("\n", typephp_shell_exec('ifconfig 2>/dev/null')) as $line) {
            if (preg_match('/^\s+inet\s+([0-9.]+)\s/', $line, $m) === 1 && $m[1] !== '127.0.0.1') {
                $addrs[] = $m[1];
            }
        }
        $addresses = implode(' ', $addrs);
        foreach (explode("\n", typephp_shell_exec('netstat -ibn 2>/dev/null')) as $line) {
            $cols = preg_split('/\s+/', trim((string)$line));
            if (!is_array($cols) || count($cols) < 10) {
                continue;
            }
            $iface = (string)$cols[0];
            if (strpos((string)$cols[2], '<Link#') !== 0 || strpos((string)$cols[3], ':') === false) {
                continue;
            }
            $rx = (float)$cols[6];
            $tx = (float)$cols[9];
            $items[] = [
                'iface' => $iface,
                'rx' => (int)$rx,
                'tx' => (int)$tx,
                'rx_human' => typephp_human_bytes($rx),
                'tx_human' => typephp_human_bytes($tx),
                'rx_packets' => (int)$cols[4],
                'tx_packets' => (int)$cols[7],
            ];
        }
        return ['addresses' => $addresses, 'interfaces' => $items];
    }
    $addresses = trim(typephp_shell_exec('hostname -I 2>/dev/null'));
    if (is_file('/proc/net/dev')) {
        foreach (explode("\n", (string)file_get_contents('/proc/net/dev')) as $raw) {
            $line = trim((string)$raw);
            $pos = strpos($line, ':');
            if ($pos === false) {
                continue;
            }
            $iface = trim(substr($line, 0, $pos));
            $cols = preg_split('/\s+/', trim(substr($line, $pos + 1)));
            if (!is_array($cols) || count($cols) < 16) {
                continue;
            }
            $rx = (float)$cols[0];
            $tx = (float)$cols[8];
            $items[] = [
                'iface' => $iface,
                'rx' => (int)$rx,
                'tx' => (int)$tx,
                'rx_human' => typephp_human_bytes($rx),
                'tx_human' => typephp_human_bytes($tx),
                'rx_packets' => (int)$cols[1],
                'tx_packets' => (int)$cols[9],
            ];
        }
    }
    return ['addresses' => $addresses, 'interfaces' => $items];
}

function typephp_system_uptime_load(): array
{
    $seconds = 0;
    $load = ['0', '0', '0'];
    if (typephp_is_windows()) {
        $raw = typephp_ps_first_line(
            '$b=(Get-CimInstance Win32_OperatingSystem).LastBootUpTime; '
            . '[math]::Floor(((Get-Date)-$b).TotalSeconds)'
        );
        if ($raw !== '') {
            $seconds = (int)$raw;
        }
    } else if (typephp_is_macos()) {
        $boot = typephp_sysctl_string('kern.boottime');
        if (preg_match('/sec\s*=\s*(\d+)/', $boot, $m) === 1) {
            $seconds = time() - (int)$m[1];
            if ($seconds < 0) {
                $seconds = 0;
            }
        }
        $avg = typephp_sysctl_string('vm.loadavg');
        if (preg_match('/([0-9.]+)\s+([0-9.]+)\s+([0-9.]+)/', $avg, $m) === 1) {
            $load = [$m[1], $m[2], $m[3]];
        }
    } else {
        if (is_file('/proc/uptime')) {
            $parts = explode(' ', trim((string)file_get_contents('/proc/uptime')));
            $seconds = count($parts) > 0 ? (int)floor((float)$parts[0]) : 0;
        }
        if (is_file('/proc/loadavg')) {
            $parts = explode(' ', trim((string)file_get_contents('/proc/loadavg')));
            for ($i = 0; $i < 3 && $i < count($parts); $i++) {
                $load[$i] = (string)$parts[$i];
            }
        }
    }
    return [
        'seconds' => $seconds,
        'human' => typephp_human_duration($seconds),
        'load_1m' => $load[0],
        'load_5m' => $load[1],
        'load_15m' => $load[2],
    ];
}

/** Collect CPU, memory, disk, network, uptime, load and OS information. */
function typephp_cmd_system_info(array $payload = []): array
{
    $static = typephp_cache_get('system_static', typephp_cache_force($payload) ? -1 : 3600);
    if (count($static) === 0) {
        $static = [
            'os' => typephp_system_os(),
            'cpu' => typephp_system_cpu(),
        ];
        typephp_cache_set('system_static', $static);
    }
    $dynamic = typephp_cache_get('system_dynamic', typephp_cache_force($payload) ? -1 : 10);
    if (count($dynamic) === 0) {
        $dynamic = [
            'memory' => typephp_system_memory(),
            'disks' => typephp_system_disks(),
            'network' => typephp_system_network(),
            'uptime' => typephp_system_uptime_load(),
        ];
        typephp_cache_set('system_dynamic', $dynamic);
    }
    return array_merge($static, $dynamic);
}

/** Hide values of credential-like environment variables before caching or rendering. */
function typephp_env_is_sensitive(string $name): bool
{
    $lower = strtolower($name);
    $markers = ['token', 'secret', 'pass', 'key', 'auth', 'credential', 'cookie', 'session_id'];
    foreach ($markers as $marker) {
        if (strpos($lower, $marker) !== false) {
            return true;
        }
    }
    return false;
}

/** Read the AOT process environment from /proc/self/environ with secrets redacted. */
function typephp_cmd_env_vars(array $payload = []): array
{
    $cached = typephp_cache_get('env_vars', typephp_cache_force($payload) ? -1 : 300);
    if (count($cached) > 0) {
        return $cached;
    }
    $vars = [];
    if (typephp_is_windows()) {
        $separator = "\n";
        $raw = (string)preg_replace('/\r/', '', typephp_ps_run(
            'Get-ChildItem Env: | ForEach-Object { $_.Name + "=" + $_.Value }'
        ));
    } else if (typephp_is_macos()) {
        $separator = "\n";
        $raw = typephp_shell_exec('env 2>/dev/null');
    } else {
        $separator = "\0";
        $raw = is_file('/proc/self/environ') ? (string)file_get_contents('/proc/self/environ') : '';
    }
    foreach (explode($separator, $raw) as $entry) {
        $eq = strpos($entry, '=');
        if ($eq === false || $eq === 0) {
            continue;
        }
        $name = substr($entry, 0, $eq);
        $value = substr($entry, $eq + 1);
        if (strlen($value) > 2000) {
            $value = substr($value, 0, 2000) . '... (truncated)';
        }
        $vars[$name] = typephp_env_is_sensitive($name) ? '*** (hidden)' : $value;
    }
    typephp_cache_set('env_vars', $vars);
    return $vars;
}
