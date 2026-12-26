<?php

declare(strict_types=1);

namespace Conges\Http;

/**
 * Routage minimal : « /demandes/{id} » (entier), « {date} » (AAAA-MM-JJ).
 */
final class Router
{
    /** @var list<array{method: string, regex: string, handler: callable}> */
    private array $routes = [];

    public function get(string $pattern, callable $handler): void
    {
        $this->add('GET', $pattern, $handler);
    }

    public function post(string $pattern, callable $handler): void
    {
        $this->add('POST', $pattern, $handler);
    }

    /**
     * @return array{0: callable, 1: array<string, string>}|int la route trouvée, ou 404 / 405
     */
    public function match(string $method, string $path): array|int
    {
        $allowed = false;
        foreach ($this->routes as $route) {
            if (preg_match($route['regex'], $path, $m) !== 1) {
                continue;
            }
            $method = $method === 'HEAD' ? 'GET' : $method;
            if ($route['method'] !== $method) {
                $allowed = true;
                continue;
            }
            $params = array_filter($m, static fn (int|string $key): bool => is_string($key), ARRAY_FILTER_USE_KEY);

            return [$route['handler'], $params];
        }

        return $allowed ? 405 : 404;
    }

    private function add(string $method, string $pattern, callable $handler): void
    {
        $regex = preg_replace_callback('~\{(\w+)\}~', static fn (array $m): string => match ($m[1]) {
            'id' => '(?P<id>\d{1,9})',
            'date' => '(?P<date>\d{4}-\d{2}-\d{2})',
            default => '(?P<' . $m[1] . '>[^/]+)',
        }, $pattern);
        $this->routes[] = ['method' => $method, 'regex' => '~^' . $regex . '$~', 'handler' => $handler];
    }
}
