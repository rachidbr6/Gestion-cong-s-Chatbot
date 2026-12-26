<?php

declare(strict_types=1);

namespace Conges\Errors;

use RuntimeException;

/** Erreur traduite en réponse HTTP (403, 404, 409…) avec un message lisible. */
final class HttpError extends RuntimeException
{
    public function __construct(public readonly int $status, string $message)
    {
        parent::__construct($message);
    }

    public static function forbidden(string $message = "Cette page n'est pas accessible avec votre rôle."): self
    {
        return new self(403, $message);
    }

    public static function notFound(string $message = 'Cette page ou cette demande est introuvable.'): self
    {
        return new self(404, $message);
    }

    public static function conflict(string $message): self
    {
        return new self(409, $message);
    }
}
