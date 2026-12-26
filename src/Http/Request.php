<?php

declare(strict_types=1);

namespace Conges\Http;

final class Request
{
    /**
     * @param array<string, mixed> $query
     * @param array<string, mixed> $body
     * @param array<string, string> $headers en minuscules
     */
    public function __construct(
        public readonly string $method,
        public readonly string $path,
        public readonly array $query = [],
        public readonly array $body = [],
        public readonly array $headers = [],
        public readonly string $ip = '127.0.0.1',
        public readonly bool $secure = false,
    ) {
    }

    public static function fromGlobals(string $basePath = ''): self
    {
        $method = strtoupper(is_string($_SERVER['REQUEST_METHOD'] ?? null) ? $_SERVER['REQUEST_METHOD'] : 'GET');
        $uri = is_string($_SERVER['REQUEST_URI'] ?? null) ? $_SERVER['REQUEST_URI'] : '/';
        $path = rawurldecode((string) (parse_url($uri, PHP_URL_PATH) ?: '/'));
        if ($basePath !== '' && str_starts_with($path, $basePath)) {
            $path = substr($path, strlen($basePath));
        }
        $headers = [];
        foreach ($_SERVER as $key => $value) {
            if (is_string($key) && str_starts_with($key, 'HTTP_') && is_scalar($value)) {
                $headers[strtolower(str_replace('_', '-', substr($key, 5)))] = (string) $value;
            }
        }
        if (is_string($_SERVER['CONTENT_TYPE'] ?? null)) {
            $headers['content-type'] = $_SERVER['CONTENT_TYPE'];
        }
        /** @var array<string, mixed> $body */
        $body = $_POST;
        if (str_contains($headers['content-type'] ?? '', 'application/json')) {
            $decoded = json_decode((string) file_get_contents('php://input', false, null, 0, 65536), true);
            /** @var array<string, mixed> $body */
            $body = is_array($decoded) ? $decoded : [];
        }
        $https = $_SERVER['HTTPS'] ?? '';
        /** @var array<string, mixed> $query */
        $query = $_GET;

        return new self(
            $method,
            self::normalizePath($path),
            $query,
            $body,
            $headers,
            is_string($_SERVER['REMOTE_ADDR'] ?? null) ? $_SERVER['REMOTE_ADDR'] : '127.0.0.1',
            $https !== '' && $https !== 'off',
        );
    }

    public static function normalizePath(string $path): string
    {
        return '/' . trim($path, '/');
    }

    /** Valeur texte d'un champ du corps (chaîne vide si absent ou non scalaire). */
    public function input(string $key, string $default = ''): string
    {
        $value = $this->body[$key] ?? null;

        return is_scalar($value) ? (string) $value : $default;
    }

    public function query(string $key, string $default = ''): string
    {
        $value = $this->query[$key] ?? null;

        return is_scalar($value) ? (string) $value : $default;
    }

    public function header(string $name): ?string
    {
        return $this->headers[strtolower($name)] ?? null;
    }

    public function isPost(): bool
    {
        return $this->method === 'POST';
    }

    public function wantsJson(): bool
    {
        return str_contains($this->header('accept') ?? '', 'application/json')
            || str_contains($this->header('content-type') ?? '', 'application/json');
    }
}
