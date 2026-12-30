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
    case DbRedisInfo = 'db_redis_info';
    case DbRedisKeys = 'db_redis_keys';
    case DbRedisGet = 'db_redis_get';
    case DbRedisFlush = 'db_redis_flush';
    case DbSqliteInspect = 'db_sqlite_inspect';
    case DbCredentialsSave = 'db_credentials_save';
    case DbCredentialsGet = 'db_credentials_get';
    case DbMysqlConnect = 'db_mysql_connect';
    case DbMysqlTables = 'db_mysql_tables';
    case DbMysqlRows = 'db_mysql_rows';
    case ProjectList = 'project_list';
    case ProjectAdd = 'project_add';
    case ProjectRemove = 'project_remove';
    case ProjectPhp = 'project_php';
    case ProjectRefresh = 'project_refresh';
    case ProjectOpen = 'project_open';
    case SettingsSet = 'settings_set';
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
        SystemActionId::DbRedisInfo => typephp_db_redis_info($payload),
        SystemActionId::DbRedisKeys => typephp_db_redis_keys($payload),
        SystemActionId::DbRedisGet => typephp_db_redis_get($payload),
        SystemActionId::DbRedisFlush => typephp_db_redis_flush($payload),
        SystemActionId::DbSqliteInspect => typephp_db_sqlite_inspect($payload),
        SystemActionId::DbCredentialsSave => typephp_db_credentials_save($payload),
        SystemActionId::DbCredentialsGet => typephp_db_credentials_get($payload),
        SystemActionId::DbMysqlConnect => typephp_db_mysql_connect($payload),
        SystemActionId::DbMysqlTables => typephp_db_mysql_tables($payload),
        SystemActionId::DbMysqlRows => typephp_db_mysql_rows($payload),
        SystemActionId::ProjectList => typephp_cmd_projects($payload, 'project_list'),
        SystemActionId::ProjectAdd => typephp_cmd_projects($payload, 'project_add'),
        SystemActionId::ProjectRemove => typephp_cmd_projects($payload, 'project_remove'),
        SystemActionId::ProjectPhp => typephp_cmd_projects($payload, 'project_php'),
        SystemActionId::ProjectRefresh => typephp_cmd_projects($payload, 'project_refresh'),
        SystemActionId::ProjectOpen => typephp_project_open_tool($payload),
        SystemActionId::SettingsSet => typephp_cmd_settings_set($payload),
    };
}
