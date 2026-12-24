<?php

/** System management actions that do not depend on a PHP installation. */
#[Native]
enum SystemActionId: string
{
    case DockerStart = 'docker_start';
    case DockerStop = 'docker_stop';
    case DockerRestart = 'docker_restart';
    case DockerLogs = 'docker_logs';
    case DockerImageRemove = 'docker_image_remove';
    case DockerPruneDangling = 'docker_prune_dangling';
    case DockerPruneUnused = 'docker_prune_unused';
    case ServiceStart = 'service_start';
    case ServiceStop = 'service_stop';
    case ServiceRestart = 'service_restart';
    case ServiceEnable = 'service_enable';
    case ServiceDisable = 'service_disable';
    case AptInstall = 'apt_install';
    case AptRemove = 'apt_remove';
    case AptUpgrade = 'apt_upgrade';
    case AptUpdate = 'apt_update';
    case AptSearch = 'apt_search';
}

function typephp_route_system_action(SystemActionId $id, array $payload): array
{
    return match ($id) {
        SystemActionId::DockerStart => typephp_docker_control($payload, 'start'),
        SystemActionId::DockerStop => typephp_docker_control($payload, 'stop'),
        SystemActionId::DockerRestart => typephp_docker_control($payload, 'restart'),
        SystemActionId::DockerLogs => typephp_docker_logs($payload),
        SystemActionId::DockerImageRemove => typephp_docker_image_action($payload, 'remove'),
        SystemActionId::DockerPruneDangling => typephp_docker_image_action($payload, 'prune_dangling'),
        SystemActionId::DockerPruneUnused => typephp_docker_image_action($payload, 'prune_unused'),
        SystemActionId::ServiceStart => typephp_systemd_control($payload, 'start'),
        SystemActionId::ServiceStop => typephp_systemd_control($payload, 'stop'),
        SystemActionId::ServiceRestart => typephp_systemd_control($payload, 'restart'),
        SystemActionId::ServiceEnable => typephp_systemd_control($payload, 'enable'),
        SystemActionId::ServiceDisable => typephp_systemd_control($payload, 'disable'),
        SystemActionId::AptInstall => typephp_apt_mutate($payload, 'install'),
        SystemActionId::AptRemove => typephp_apt_mutate($payload, 'remove'),
        SystemActionId::AptUpgrade => typephp_apt_mutate($payload, 'upgrade'),
        SystemActionId::AptUpdate => typephp_apt_mutate($payload, 'update'),
        SystemActionId::AptSearch => typephp_apt_search($payload),
    };
}
