<?php
#[Native]
enum Mode: string
{
    case Normal = 'normal';
    case Fast = 'fast';
    case Slow = 'slow';

    public function label(): string
    {
        return match ($this) {
            self::Fast => 'F',
            self::Slow => 'S',
            default => 'D',
        };
    }
}

function putValue(std::map<string, int> $values): void
{
    $values['key'] = 42;
}

function forwardValues(std::map<string, int> $values): void
{
    putValue($values);
}

function readValue(std::map<string, int> $values): int
{
    return $values['key'];
}

function main(): void
{
    $values = std::map<string, int>();
    forwardValues($values);
    echo Mode::Normal->label(), Mode::Fast->label(), Mode::Slow->label(), "\n";
    echo readValue($values), "\n";
}
