<?php

/** Embedded at build time. The packager compares this with the source manifest. */
function typephp_release_info(): array
{
    $json = (string)file_get_contents(__DIR__ . '/../ui/release.json');
    $info = json_decode($json, true);
    if (!is_array($info) || !isset($info['id']) || !isset($info['name'])
        || !isset($info['executable']) || !isset($info['version'])) {
        throw new RuntimeException('Missing or invalid FlyEnv release metadata');
    }
    return $info;
}

function typephp_release_name(): string
{
    $info = typephp_release_info();
    return (string)$info['name'];
}
