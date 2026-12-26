<?php

declare(strict_types=1);

namespace Conges\Http;

/** Jeton anti-CSRF lié à la session, exigé sur toute requête POST. */
final class Csrf
{
    private const KEY = '_csrf';

    public function __construct(private readonly Session $session)
    {
    }

    public function token(): string
    {
        $token = $this->session->get(self::KEY);
        if (!is_string($token) || strlen($token) !== 64) {
            $token = bin2hex(random_bytes(32));
            $this->session->set(self::KEY, $token);
        }

        return $token;
    }

    public function valid(Request $request): bool
    {
        $expected = $this->session->get(self::KEY);
        $sent = $request->input('_csrf');
        if ($sent === '') {
            $sent = $request->header('x-csrf-token') ?? '';
        }

        return is_string($expected) && $sent !== '' && hash_equals($expected, $sent);
    }

    public function rotate(): void
    {
        $this->session->remove(self::KEY);
    }
}
