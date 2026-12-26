<?php

declare(strict_types=1);

namespace Conges\Http;

/** Messages et saisies conservés pour la page suivante (redirection après POST). */
final class Flash
{
    private const KEY = '_flash';

    /** @var array<string, mixed> */
    private array $current;

    public function __construct(private readonly Session $session)
    {
        $stored = $session->get(self::KEY, []);
        $this->current = is_array($stored) ? $stored : [];
        $session->remove(self::KEY);
    }

    public function set(string $key, mixed $value): void
    {
        $next = $this->session->get(self::KEY, []);
        $next = is_array($next) ? $next : [];
        $next[$key] = $value;
        $this->session->set(self::KEY, $next);
    }

    public function get(string $key, mixed $default = null): mixed
    {
        return $this->current[$key] ?? $default;
    }

    public function success(string $message): void
    {
        $this->set('success', $message);
    }

    /** @param list<string> $errors */
    public function errors(array $errors): void
    {
        $this->set('errors', $errors);
    }

    /** @return list<string> */
    public function currentErrors(): array
    {
        $errors = $this->current['errors'] ?? [];

        return is_array($errors) ? array_values(array_map('strval', $errors)) : [];
    }

    /** @return array<string, mixed> */
    public function old(): array
    {
        $old = $this->current['old'] ?? [];

        return is_array($old) ? $old : [];
    }
}
