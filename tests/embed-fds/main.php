<?php

// No Box, WebView or FPM. Capture the child descriptors before creating a worker.
function main(): void
{
    echo (string)shell_exec('python3 -B child.py');
    if (getenv('PROBE_WORKER') === '1') {
        $worker = std::thread(static function (): int {
            return 1;
        });
        $worker->join();
        echo (string)shell_exec('python3 -B child.py');
    }
}
