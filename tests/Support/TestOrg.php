<?php

declare(strict_types=1);

namespace Conges\Tests\Support;

use Conges\App;
use Conges\Calendar\ReligiousHolidays;
use Conges\Clock\FixedClock;
use Conges\Config;
use Conges\Database\Db;
use Conges\Domain\LeaveRequest;
use Conges\Domain\Role;
use Conges\Domain\User;
use Conges\Leave\LeaveDraft;
use Conges\Support\Dates;
use DateTimeImmutable;
use DateTimeZone;
use PDO;
use RuntimeException;

/**
 * Petite organisation fictive, en base SQLite mémoire, pour les tests :
 *
 *   directeur
 *   Eau potable (cheffe)
 *     Réseaux (chef) : agent, collegue, nouveau (embauché il y a 2 mois)
 *     Comptage (sans chef) : isole
 *   Support (sans chef)
 *     Ressources humaines : rh, rh2
 *
 * « Aujourd'hui » est le lundi 4 janvier 2027 ; chacun a 22 jours au relevé.
 *
 * Base SQLite en mémoire par défaut. Avec CONGES_TEST_DB_DSN (et CONGES_TEST_DB_USER,
 * CONGES_TEST_DB_PASSWORD), toute la suite tourne sur MySQL ou MariaDB : la base
 * indiquée est vidée puis recréée à chaque test.
 */
final class TestOrg
{
    public const PASSWORD = 'mot-de-passe-de-test';

    public readonly App $app;
    public readonly FixedClock $clock;
    public readonly int $reseaux;
    public readonly int $comptage;
    public readonly int $rhService;
    public readonly int $eau;

    /** @var array<string, int> */
    private array $ids = [];

    public function __construct(string $now = '2027-01-04 09:00')
    {
        $root = dirname(__DIR__, 2);
        $timezone = new DateTimeZone('Africa/Casablanca');
        $this->clock = new FixedClock(new DateTimeImmutable($now, $timezone), $timezone);
        $db = self::database();
        $db->installSchema($root . '/database');
        $this->app = new App(Config::load($root . '/config')->with(['app' => ['demo' => false]]), $root, $db, $this->clock);

        foreach (ReligiousHolidays::known() as $holiday) {
            $this->app->holidays()->save(new DateTimeImmutable($holiday['date'], $timezone), $holiday['label'], $holiday['confirmed']);
        }

        $org = $this->app->org();
        $this->eau = $org->createDepartment(['name' => 'Eau potable', 'head_id' => null]);
        $support = $org->createDepartment(['name' => 'Support', 'head_id' => null]);
        $this->reseaux = $org->createService(['department_id' => $this->eau, 'name' => 'Réseaux', 'head_id' => null]);
        $this->comptage = $org->createService(['department_id' => $this->eau, 'name' => 'Comptage', 'head_id' => null]);
        $this->rhService = $org->createService(['department_id' => $support, 'name' => 'Ressources humaines', 'head_id' => null]);

        $this->add('directeur', Role::Directeur, null);
        $this->add('cheffe', Role::ChefDepartement, null);
        $org->setDepartmentHead($this->eau, $this->ids['cheffe']);
        $this->add('chef', Role::ChefService, $this->reseaux);
        $org->setServiceHead($this->reseaux, $this->ids['chef']);
        $this->add('agent', Role::Employe, $this->reseaux);
        $this->add('collegue', Role::Employe, $this->reseaux);
        $this->add('nouveau', Role::Employe, $this->reseaux, '-2 months');
        $this->add('isole', Role::Employe, $this->comptage);
        $this->add('rh', Role::Rh, $this->rhService);
        $this->add('rh2', Role::Rh, $this->rhService);

        foreach ($this->ids as $id) {
            $this->app->ledger()->add($id, 'annuel', 22, 'Droits 2027', $this->clock->now()->modify('-3 days'));
        }
        $this->app->reset();
    }

    private static function database(): Db
    {
        $dsn = getenv('CONGES_TEST_DB_DSN');
        if (!is_string($dsn) || $dsn === '') {
            return Db::memory();
        }
        $user = getenv('CONGES_TEST_DB_USER');
        $password = getenv('CONGES_TEST_DB_PASSWORD');
        $db = new Db(new PDO($dsn, is_string($user) ? $user : null, is_string($password) ? $password : null));
        $db->dropSchema();

        return $db;
    }

    public function user(string $key): User
    {
        return $this->app->users()->find($this->ids[$key] ?? throw new RuntimeException("Utilisateur de test inconnu : $key"))
            ?? throw new RuntimeException("Utilisateur introuvable : $key");
    }

    public function id(string $key): int
    {
        return $this->user($key)->id;
    }

    /** @param array<string, string> $fields champs du formulaire (type, debut, fin, motif…) */
    public function submit(string $key, array $fields): LeaveRequest
    {
        [$draft, $errors] = LeaveDraft::fromInput($fields);
        if ($draft === null) {
            throw new RuntimeException('Brouillon invalide : ' . implode(' ', $errors));
        }

        return $this->app->leaveService()->submit($this->user($key), $draft);
    }

    public function decide(string $actor, int $requestId, string $decision = 'valider', ?string $comment = null): LeaveRequest
    {
        return $this->app->leaveService()->decide($this->user($actor), $requestId, $decision, $comment);
    }

    public function balance(string $key, string $kind = 'annuel'): float
    {
        return $this->app->ledger()->balance($this->id($key), $kind);
    }

    /** @return list<string> */
    public function notifications(string $key): array
    {
        return array_map(
            static fn (array $row): string => (string) $row['message'],
            $this->app->db()->all('SELECT message FROM notifications WHERE user_id = ? ORDER BY id', [$this->id($key)]),
        );
    }

    /** @return list<string> actions du journal pour une demande, dans l'ordre */
    public function audit(int $requestId): array
    {
        return array_map(
            static fn (array $row): string => (string) $row['action'],
            $this->app->db()->all('SELECT action FROM audit_log WHERE request_id = ? ORDER BY id', [$requestId]),
        );
    }

    public function count(string $table): int
    {
        return (int) $this->app->db()->value("SELECT COUNT(*) FROM $table");
    }

    private function add(string $key, Role $role, ?int $serviceId, string $hired = '-5 years'): void
    {
        $hiredOn = $this->clock->today()->modify($hired)->modify('first day of this month');
        $this->ids[$key] = $this->app->users()->create([
            'email' => $key . '@ramsa.test',
            'password_hash' => password_hash(self::PASSWORD, PASSWORD_BCRYPT, ['cost' => 4]),
            'first_name' => ucfirst($key),
            'last_name' => 'Test',
            'role' => $role->value,
            'contract' => 'titulaire',
            'service_id' => $serviceId,
            'hired_on' => Dates::iso($hiredOn),
            'active' => 1,
            'created_at' => Dates::stamp($hiredOn),
        ]);
    }
}
