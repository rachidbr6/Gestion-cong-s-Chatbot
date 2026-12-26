<?php

declare(strict_types=1);

namespace Conges;

/**
 * Configuration en lecture seule, accessible par chemin pointé
 * (ex. "leave.notice_days").
 */
final class Config
{
    /** @param array<string, mixed> $values */
    public function __construct(private readonly array $values)
    {
    }

    public static function load(string $dir): self
    {
        /** @var array<string, mixed> $base */
        $base = require $dir . '/app.php';
        $local = [];
        if (is_file($dir . '/app.local.php')) {
            /** @var array<string, mixed> $local */
            $local = require $dir . '/app.local.php';
        }

        return new self(self::merge($base, $local));
    }

    /** @param array<string, mixed> $overrides */
    public function with(array $overrides): self
    {
        return new self(self::merge($this->values, $overrides));
    }

    public function get(string $path, mixed $default = null): mixed
    {
        $node = $this->values;
        foreach (explode('.', $path) as $key) {
            if (!is_array($node) || !array_key_exists($key, $node)) {
                return $default;
            }
            $node = $node[$key];
        }

        return $node;
    }

    public function string(string $path, string $default = ''): string
    {
        $value = $this->get($path, $default);

        return is_scalar($value) ? (string) $value : $default;
    }

    public function int(string $path, int $default = 0): int
    {
        $value = $this->get($path, $default);

        return is_numeric($value) ? (int) $value : $default;
    }

    public function float(string $path, float $default = 0.0): float
    {
        $value = $this->get($path, $default);

        return is_numeric($value) ? (float) $value : $default;
    }

    public function bool(string $path, bool $default = false): bool
    {
        return (bool) $this->get($path, $default);
    }

    /** @return array<mixed> */
    public function array(string $path): array
    {
        $value = $this->get($path, []);

        return is_array($value) ? $value : [];
    }

    /**
     * Fusion récursive : les tableaux associatifs sont fusionnés clé par clé,
     * les listes sont remplacées en bloc.
     *
     * @param array<mixed> $base
     * @param array<mixed> $override
     * @return array<mixed>
     */
    private static function merge(array $base, array $override): array
    {
        foreach ($override as $key => $value) {
            if (is_array($value) && isset($base[$key]) && is_array($base[$key]) && !array_is_list($value)) {
                $base[$key] = self::merge($base[$key], $value);
            } else {
                $base[$key] = $value;
            }
        }

        return $base;
    }
}
