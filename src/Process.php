<?php

/** All process launches go through this boundary, including detached workers.
 *  An unmocked command is a failed test, even if its normal output is empty. */
function typephp_shell_exec(string $command): string
{
    if (typephp_is_selftest()) {
        throw new RuntimeException('unexpected process launch during selftest');
    }
    typephp_job_checkpoint();
    $output = (string)shell_exec($command);
    typephp_job_checkpoint();
    return $output;
}

/** Inventory output is usable only if the command actually succeeded. */
function typephp_inventory_output(string $command): string
{
    if (typephp_is_windows()) {
        $status = typephp_win_run_status($command, true);
        $code = $status['code'];
        $out = $status['output'];
    } else {
        $raw = typephp_shell_exec($command . '; printf "\\n__FLYENV_EXIT=%s" "$?"');
        $marker = "\n__FLYENV_EXIT=";
        $at = strrpos($raw, $marker);
        if ($at === false) throw new RuntimeException('inventory command did not report its exit code');
        $code = (int)substr($raw, $at + strlen($marker));
        $out = substr($raw, 0, $at);
    }
    if ($code !== 0) {
        $reason = $code === 124 ? 'inventory command timed out' : 'inventory command exited with code ' . $code;
        throw new RuntimeException($reason . ' ' . substr(trim($out), 0, 300));
    }
    return $out;
}
