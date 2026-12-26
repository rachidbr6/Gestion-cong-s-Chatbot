<?php

declare(strict_types=1);

namespace Conges\Http;

interface Session
{
    public function get(string $key, mixed $default = null): mixed;

    public function set(string $key, mixed $value): void;

    public function remove(string $key): void;

    /** Nouvel identifiant de session (à la connexion), données conservées. */
    public function regenerate(): void;

    public function destroy(): void;
}
