<?php

declare(strict_types=1);

namespace Conges\Http;

use Conges\Clock\Clock;
use Conges\Domain\User;
use Conges\Repository\AuditLog;
use Conges\Repository\UserRepository;
use Conges\Security\LoginThrottle;

final class Auth
{
    private const KEY = 'user_id';

    /** Empreinte d'un mot de passe quelconque, vérifiée quand l'e-mail est inconnu. */
    private const DUMMY_HASH = '$2y$10$pqksSQkvNeGWiHB7fwBsK.0D.PAqzDzu1w4Gd4sLOmkN2FtKqeL.e';

    private ?User $user = null;

    private bool $loaded = false;

    public function __construct(
        private readonly Session $session,
        private readonly UserRepository $users,
        private readonly LoginThrottle $throttle,
        private readonly AuditLog $audit,
        private readonly Clock $clock,
        private readonly Csrf $csrf,
    ) {
    }

    public function user(): ?User
    {
        if (!$this->loaded) {
            $this->loaded = true;
            $id = $this->session->get(self::KEY);
            $user = is_int($id) ? $this->users->find($id) : null;
            if ($user !== null && !$user->active) {
                $user = null;
                $this->session->remove(self::KEY);
            }
            $this->user = $user;
        }

        return $this->user;
    }

    /** @return string|null message d'erreur, null si la connexion réussit */
    public function attempt(string $email, string $password, string $ip): ?string
    {
        $email = UserRepository::normalizeEmail($email);
        $now = $this->clock->now();
        if ($email === '' || $password === '') {
            return 'Saisissez votre e-mail et votre mot de passe.';
        }
        if ($this->throttle->blocked($email, $ip, $now)) {
            return sprintf('Trop de tentatives : réessayez dans %d minutes.', $this->throttle->windowMinutes());
        }
        $credentials = $this->users->credentials($email);
        // Vérification factice si le compte n'existe pas : même durée de réponse.
        $valid = password_verify($password, $credentials['hash'] ?? self::DUMMY_HASH);
        if ($credentials === null || !$valid) {
            $this->throttle->failed($email, $ip, $now);
            if ($credentials !== null) {
                $this->audit->record('connexion_refusee', $now, null, null, $credentials['user']->id);
            }

            return 'E-mail ou mot de passe incorrect.';
        }
        $user = $credentials['user'];
        $this->throttle->clear($email);
        if (password_needs_rehash($credentials['hash'], PASSWORD_DEFAULT)) {
            $this->users->update($user->id, ['password_hash' => password_hash($password, PASSWORD_DEFAULT)]);
        }
        $this->session->regenerate();
        $this->session->set(self::KEY, $user->id);
        $this->csrf->rotate();
        $this->audit->record('connexion', $now, $user->id, null, $user->id);
        $this->user = $user;
        $this->loaded = true;

        return null;
    }

    public function logout(): void
    {
        $this->session->destroy();
        $this->user = null;
        $this->loaded = true;
    }
}
