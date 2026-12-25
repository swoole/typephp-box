<?php

/** Native enum used across AOT-only routing and navigation. */
#[Native]
enum ModuleId: string
{
    case Overview = 'app_info';
    case Logs = 'logs';
    case PhpVersions = 'php_list';
    case Runtimes = 'runtimes';
    case Fpm = 'fpm_status';
    case Nginx = 'nginx_status';
    case Extensions = 'extension_list';
    case PhpIni = 'phpini_get';
    case RuntimeLibs = 'runtime_libs';
    case Swoole = 'swoole_status';
    case Docker = 'docker';
    case Systemd = 'systemd';
    case Apt = 'apt';
    case Databases = 'databases';

    public function label(): string
    {
        if (typephp_is_macos()) {
            return match ($this) {
                self::Systemd => 'launchd 服务',
                self::Apt => 'Homebrew 包管理',
                default => $this->desktopLabel(),
            };
        }
        return $this->desktopLabel();
    }

    public function labelKey(): string
    {
        if (typephp_is_windows()) {
            return match ($this) {
                self::Systemd => 'nav.windows_services',
                self::Apt => 'nav.winget',
                default => 'nav.' . $this->value,
            };
        }
        if (typephp_is_macos()) {
            return match ($this) {
                self::Systemd => 'nav.launchd',
                self::Apt => 'nav.homebrew',
                default => 'nav.' . $this->value,
            };
        }
        return 'nav.' . $this->value;
    }

    private function desktopLabel(): string
    {
        return match ($this) {
            self::Overview => '概览',
            self::Logs => '日志',
            self::PhpVersions => 'PHP 版本',
            self::Runtimes => '语言运行时',
            self::Fpm => 'PHP-FPM',
            self::Nginx => 'Nginx',
            self::Extensions => 'PHP 扩展',
            self::PhpIni => 'php.ini',
            self::RuntimeLibs => 'libphp / libphpx',
            self::Swoole => 'Swoole',
            self::Docker => 'Docker',
            self::Systemd => 'Systemd Service',
            self::Apt => 'apt 包管理',
            self::Databases => '数据库',
        };
    }

    public function ready(): bool
    {
        return $this === self::Overview
            || $this === self::PhpVersions
            || $this === self::Runtimes
            || $this === self::Extensions
            || $this === self::PhpIni
            || $this === self::RuntimeLibs
            || $this === self::Swoole
            || $this === self::Fpm
            || $this === self::Nginx
            || $this === self::Logs
            || $this === self::Docker
            || $this === self::Systemd
            || $this === self::Apt
            || $this === self::Databases;
    }

    public function group(): string
    {
        return match ($this) {
            self::Overview, self::Logs => '系统',
            self::PhpVersions, self::Runtimes => '语言与运行时',
            self::Fpm, self::Nginx => '服务',
            self::Extensions, self::PhpIni => '扩展与配置',
            self::RuntimeLibs, self::Swoole => '运行时库',
            self::Docker, self::Systemd, self::Apt, self::Databases => '系统与软件包',
        };
    }

    public function icon(): string
    {
        return match ($this) {
            self::Overview => 'module-icon',
            self::Logs => 'log',
            self::PhpVersions => 'php',
            self::Runtimes => 'code',
            self::Fpm => 'php-icon',
            self::Nginx => 'nginx',
            self::Extensions => 'extend',
            self::PhpIni => 'config',
            self::RuntimeLibs => 'link',
            self::Swoole => 'swoole-cli',
            self::Docker => 'podman',
            self::Systemd => 'host',
            self::Apt => 'Download',
            self::Databases => 'mysql',
        };
    }
}

#[Native]
final class AppInfo
{
    public string $name = 'TypePHP FlyEnv';
    public string $version = '0.1.0';
    public string $phpVersion = '';
    public string $os = '';
    public string $home = '';
    public string $installDir = '';

    /** Convert to a Zend array only at the JSON IPC boundary. */
    public function toPayload(): array
    {
        return [
            'name' => $this->name,
            'version' => $this->version,
            'php_version' => $this->phpVersion,
            'os' => $this->os,
            'home' => $this->home,
            'install_dir' => $this->installDir,
        ];
    }
}

#[Native]
final class ModuleInfo
{
    public ModuleId $id = ModuleId::Overview;
    public string $description = '';
    public bool $ready = false;
}

/** Native class holding std containers directly in its C++ layout. */
#[Native]
final class Navigation
{
    public std::array<ModuleId, 14> $order;
    public std::vector<string> $labels;

    public function __construct()
    {
        $i = 0;
        foreach (ModuleId::cases() as $id) {
            $this->order[$i] = $id;
            $this->labels[] = $id->label();
            $i++;
        }
    }

    public function renderButtons(): string
    {
        $html = '';
        $i = 0;
        $group = '';
        $groupIndex = 0;
        foreach ($this->order as $id) {
            if ($id->group() !== $group) {
                $group = $id->group();
                $html .= '    <div class="nav-group" data-i18n="group' . $groupIndex . '">' . $group . "</div>\n";
                $groupIndex++;
            }
            $active = $i === 0 ? ' class="active"' : '';
            $html .= '    <button data-cmd="' . $id->value . '"' . $active . '>'
                . '<!--ICON:' . $id->icon() . '-->'
                . '<span class="nav-label" data-i18n="' . $id->labelKey() . '">' . $this->labels[$i] . '</span>'
                . "</button>\n";
            $i++;
        }
        return $html;
    }
}
