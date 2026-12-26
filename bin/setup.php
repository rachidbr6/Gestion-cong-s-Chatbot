<?php

declare(strict_types=1);

/*
 * Installation de la base.
 *
 *   php bin/setup.php                   crée les tables si elles n'existent pas
 *   php bin/setup.php --seed            recrée la base avec l'organisation fictive de démonstration
 *   php bin/setup.php --seed --date=2027-01-04   même chose, « aujourd'hui » fixé (captures reproductibles)
 *
 * Les demandes de démonstration passent par LeaveService, horloge avancée pas
 * à pas : soldes, journal, notifications et délais sont ceux qu'aurait produits
 * l'application. Toutes les personnes sont fictives (domaine ramsa.test).
 */

use Conges\App;
use Conges\Calendar\ReligiousHolidays;
use Conges\Clock\FixedClock;
use Conges\Config;
use Conges\Domain\LeaveRequest;
use Conges\Domain\Role;
use Conges\Domain\User;
use Conges\Errors\HttpError;
use Conges\Errors\ValidationFailed;
use Conges\Http\Controllers\AuthController;
use Conges\Leave\LeaveDraft;
use Conges\Support\Dates;

require dirname(__DIR__) . '/src/bootstrap.php';

$options = getopt('', ['seed', 'date:']);
$root = dirname(__DIR__);
$config = Config::load($root . '/config');
$timezone = new DateTimeZone($config->string('app.timezone', 'Africa/Casablanca'));
$today = isset($options['date']) && is_string($options['date'])
    ? new DateTimeImmutable($options['date'] . ' 08:00', $timezone)
    : new DateTimeImmutable('today 08:00', $timezone);
$clock = new FixedClock($today, $timezone);
$app = new App($config, $root, null, $clock);
$db = $app->db();

if (!isset($options['seed'])) {
    if ($db->hasSchema()) {
        echo "Les tables existent déjà : rien à faire.\n";
    } else {
        $db->installSchema($root . '/database');
        echo "Tables créées. Ajoutez un premier compte RH, ou relancez avec --seed pour la démonstration.\n";
    }
    exit(0);
}

$started = microtime(true);
$db->dropSchema();
$db->installSchema($root . '/database');
mt_srand(20240611);

/** @return float aléatoire dans [0, 1[ */
$random = static fn (): float => mt_rand() / (mt_getrandmax() + 1);
$pick = static function (array $items) use ($random): mixed {
    return $items[(int) floor($random() * count($items))];
};

// Organisation fictive ---------------------------------------------------------
$organisation = [
    'Département Eau potable' => [
        'head' => ['Nadia', 'El Fassi'],
        'services' => [
            'Production et réservoirs' => ['head' => ['Omar', 'Bouzid'], 'staff' => [['Hamza', 'Idrissi'], ['Khadija', 'Moussaoui'], ['Ayoub', 'Naciri'], ['Imane', 'Rahmouni']]],
            'Réseaux de distribution' => ['head' => ['Youssef', 'Amrani'], 'staff' => [['Salma', 'Benali'], ['Karim', 'Ait Lahcen'], ['Mustapha', 'Ouali'], ['Soukaina', 'Belhaj'], ['Yassine', 'Chraibi'], ['Nabil', 'Fikri'], ['Zineb', 'Haddad']]],
            'Comptage et branchements' => ['head' => ['Latifa', 'Zerouali'], 'staff' => [['Adil', 'Mansouri'], ['Rania', 'Kettani'], ['Said', 'Amzil']]],
        ],
    ],
    'Département Assainissement' => [
        'head' => ['Mehdi', 'Bennani'],
        'services' => [
            "Stations d'épuration" => ['head' => ['Samir', 'Ouazzani'], 'staff' => [['Brahim', 'Oukacha'], ['Laila', 'Benjelloun'], ['Hicham', 'Taoufik']]],
            "Réseaux d'assainissement" => ['head' => null, 'staff' => [['Abdellah', 'Ouchen'], ['Meryem', 'Lamrani'], ['Tarik', 'Saber']]],
        ],
    ],
    'Département Support' => [
        'head' => ['Fatima Zahra', 'Lahlou'],
        'services' => [
            'Ressources humaines' => ['head' => ['Driss', 'Alaoui'], 'staff' => [['Karima', 'Ouhaddou', 'rh'], ['Hind', 'Sabri', 'rh'], ['Asmae', 'Rifi']]],
            "Systèmes d'information" => ['head' => ['Anas', 'Berrada'], 'staff' => [['Ilyas', 'Benkirane'], ['Ghita', 'Sefrioui']]],
            'Relation clientèle' => ['head' => ['Siham', 'Tahiri'], 'staff' => [['Jamal', 'Ennaji'], ['Houda', 'Bakkali'], ['Reda', 'Lazrak']]],
        ],
    ],
];

$hash = password_hash(AuthController::DEMO_PASSWORD, PASSWORD_DEFAULT);
$slug = static function (string $first, string $last): string {
    $text = mb_strtolower($first . '.' . str_replace(' ', '', $last));
    $text = strtr($text, ['é' => 'e', 'è' => 'e', 'ê' => 'e', 'ï' => 'i', 'î' => 'i', 'ç' => 'c', ' ' => '']);

    return $text . '@ramsa.test';
};
/** Dates d'embauche particulières (stagiaires récents). */
$special = [
    'Yassine Chraibi' => ['contract' => 'stagiaire', 'hired' => $today->modify('-3 months')->modify('first day of this month')],
    'Ghita Sefrioui' => ['contract' => 'stagiaire', 'hired' => $today->modify('-10 months')->modify('first day of this month')],
];
$users = [];
$createUser = function (string $first, string $last, Role $role, ?int $serviceId) use ($app, $hash, $slug, $special, $random, $today, &$users): User {
    $name = $first . ' ' . $last;
    $hired = $special[$name]['hired'] ?? $today->modify('-' . (2 + (int) floor($random() * 18)) . ' years')->modify('-' . (int) floor($random() * 11) . ' months')->modify('first day of this month');
    $id = $app->users()->create([
        'email' => $slug($first, $last),
        'password_hash' => $hash,
        'first_name' => $first,
        'last_name' => $last,
        'role' => $role->value,
        'contract' => $special[$name]['contract'] ?? 'titulaire',
        'service_id' => $serviceId,
        'hired_on' => Dates::iso($hired),
        'active' => 1,
        'created_at' => Dates::stamp($hired),
    ]);
    $user = $app->users()->find($id) ?? throw new RuntimeException('Utilisateur introuvable.');
    $users[$name] = $user;

    return $user;
};

$director = $createUser('Hassan', 'Tazi', Role::Directeur, null);
foreach ($organisation as $departmentName => $department) {
    $departmentId = $app->org()->createDepartment(['name' => $departmentName, 'head_id' => null]);
    $head = $createUser($department['head'][0], $department['head'][1], Role::ChefDepartement, null);
    $app->org()->setDepartmentHead($departmentId, $head->id);
    foreach ($department['services'] as $serviceName => $service) {
        $serviceId = $app->org()->createService(['department_id' => $departmentId, 'name' => $serviceName, 'head_id' => null]);
        if ($service['head'] !== null) {
            $chief = $createUser($service['head'][0], $service['head'][1], Role::ChefService, $serviceId);
            $app->org()->setServiceHead($serviceId, $chief->id);
        }
        foreach ($service['staff'] as $person) {
            $createUser($person[0], $person[1], ($person[2] ?? 'employe') === 'rh' ? Role::Rh : Role::Employe, $serviceId);
        }
    }
}
$app->reset();
$rhUsers = $app->users()->withRole(Role::Rh);
$rhActor = $rhUsers[0];

// Jours fériés religieux connus (2026 confirmés, 2027 prévisionnels) ---------------
foreach (ReligiousHolidays::known() as $holiday) {
    $app->holidays()->save(new DateTimeImmutable($holiday['date'], $timezone), $holiday['label'], $holiday['confirmed']);
}
$app->reset();

// Droits : report et droits annuels de l'année en cours ---------------------------
$year = (int) $today->format('Y');
$yearStart = new DateTimeImmutable($year . '-01-01 08:00', $timezone);
$windowStart = $today->modify('-11 months')->modify('first day of this month');
$ledger = $app->ledger();
foreach ($users as $user) {
    $entitlement = (float) ($config->array('leave.annual_entitlement')[$user->contract->value] ?? 0);
    if ($user->hiredOn < $yearStart->modify('-1 year')) {
        $carry = round($random() * 12) / 2;
        $ledger->add($user->id, 'annuel', $carry, 'Report des droits ' . ($year - 1), $yearStart, null, $rhActor->id);
    }
    if ($user->hiredOn <= $yearStart) {
        $ledger->add($user->id, 'annuel', $entitlement, 'Droits ' . $year, $yearStart, null, $rhActor->id);
    } else {
        $months = 13 - (int) $user->hiredOn->format('n');
        $ledger->add($user->id, 'annuel', round($entitlement * $months / 12 * 2) / 2, 'Droits ' . $year . ' (prorata à l\'embauche)', $user->hiredOn->setTime(9, 0), null, $rhActor->id);
    }
}
// Récupération : permanences des équipes d'exploitation.
foreach (['Karim Ait Lahcen', 'Zineb Haddad', 'Hamza Idrissi', 'Brahim Oukacha', 'Abdellah Ouchen', 'Said Amzil', 'Salma Benali'] as $name) {
    $at = $today->modify('-' . (20 + (int) floor($random() * 200)) . ' days')->setTime(10, 0);
    $ledger->add($users[$name]->id, 'recuperation', 1 + round($random() * 2), 'Permanence du ' . Dates::dayMonthYear($at->modify('-3 days')), $at, null, $rhActor->id);
}

// Outils de simulation -----------------------------------------------------------
$service = $app->leaveService();
$router = $app->router();
$workingDays = $app->workingDays();
$now = $today->setTime(11, 30);

$businessTime = static function (DateTimeImmutable $day, float $hour): DateTimeImmutable {
    while ((int) $day->format('N') >= 6) {
        $day = $day->modify('+1 day');
    }

    return $day->setTime((int) floor($hour), (int) (($hour - floor($hour)) * 60));
};
$approverFor = static function (User $requester, Role $level) use ($router, $pick): ?User {
    $approvers = $router->approversFor($requester, $level);

    return $approvers === [] ? null : $pick($approvers);
};
$rejections = [
    'Période chargée sur le réseau : merci de décaler d\'une semaine.',
    'Deux agents de l\'équipe sont déjà absents ces jours-là.',
    'Astreinte prévue à cette date, à échanger avec un collègue avant de redemander.',
];
$skipped = []; // scénarios fixes refusés au dépôt, signalés à la fin

/**
 * Dépose une demande à une date donnée puis fait décider les niveaux
 * successifs. $decide : nombre de niveaux à valider (null : tous, tant que
 * la date de décision ne dépasse pas « maintenant »), $reject : rejet au niveau indiqué.
 * Une demande refusée au dépôt est ignorée ; sauf avec $quiet, elle est signalée à la fin.
 *
 * @param array<string, string> $fields
 */
$simulate = function (User $user, array $fields, DateTimeImmutable $submitAt, ?int $decide = null, ?int $reject = null, float $pace = 1.0, bool $quiet = false) use ($service, $clock, $approverFor, $businessTime, $random, $now, $rejections, $pick, &$skipped): ?LeaveRequest {
    $skip = function (string $why) use ($user, $fields, $quiet, &$skipped): null {
        if (!$quiet) {
            $skipped[] = sprintf('%s, %s du %s : %s', $user->fullName(), $fields['type'] ?? '?', $fields['debut'] ?? '?', $why);
        }

        return null;
    };
    [$draft, $errors] = LeaveDraft::fromInput($fields);
    if ($draft === null) {
        return $skip(implode(' ', $errors));
    }
    if ($submitAt > $now) {
        return $skip('dépôt postérieur à la date de démonstration.');
    }
    $clock->set($submitAt);
    try {
        $request = $service->submit($user, $draft);
    } catch (ValidationFailed | HttpError $e) {
        return $skip($e->getMessage());
    }
    $at = $submitAt;
    $level = 0;
    while ($request->isPending() && $request->stage !== null) {
        if ($decide !== null && $level >= $decide) {
            break;
        }
        $at = $businessTime($at->modify('+' . (int) floor($random() * 2.4 * $pace) . ' days'), 8.5 + $random() * 8);
        if ($at <= $clock->now()) {
            $at = $clock->now()->modify('+' . (20 + (int) floor($random() * 200)) . ' minutes');
        }
        if ($at > $now) {
            break;
        }
        $approver = $approverFor($user, $request->stage);
        if ($approver === null) {
            break;
        }
        $clock->set($at);
        try {
            $request = $reject === $level
                ? $service->decide($approver, $request->id, 'rejeter', $pick($rejections))
                : $service->decide($approver, $request->id, 'valider', null);
        } catch (ValidationFailed $e) {
            $request = $service->decide($approver, $request->id, 'rejeter', 'Solde insuffisant à la date de la décision.');
        }
        $level++;
    }

    return $request;
};
$period = static fn (DateTimeImmutable $start, DateTimeImmutable $end): array => ['debut' => Dates::iso($start), 'fin' => Dates::iso($end)];
$monday = static fn (DateTimeImmutable $day): DateTimeImmutable => $day->modify('monday this week')->setTime(0, 0);

$db->transaction(function () use ($users, $simulate, $period, $monday, $today, $now, $workingDays, $random, $pick, $service, $clock, $windowStart, $businessTime): void {
    // Scénarios proches d'aujourd'hui, pour les comptes de démonstration -------
    $next = $monday($today->modify('+7 days'));              // lundi prochain
    $week2 = $next->modify('+7 days');
    $week3 = $next->modify('+14 days');
    $d = static fn (int $n): DateTimeImmutable => $now->modify('-' . $n . ' days');
    $workday = static function (DateTimeImmutable $day) use ($workingDays): DateTimeImmutable {
        while (!$workingDays->isWorkingDay($day)) {
            $day = $day->modify('+1 day');
        }

        return $day;
    };

    // Maternité en cours (Réseaux de distribution), approuvée.
    $simulate($users['Soukaina Belhaj'], ['type' => 'maternite', 'debut' => Dates::iso($today->modify('-6 weeks')->modify('monday this week'))], $d(50)->setTime(9, 15), null, null, 0.5);
    // Congé déjà approuvé de Mustapha, qui chevauche les demandes en attente.
    $simulate($users['Mustapha Ouali'], ['type' => 'annuel'] + $period($week3, $week3->modify('+4 days')), $d(24)->setTime(10, 5));
    // Salma : validée par son chef de service, en attente au chef de département.
    $simulate($users['Salma Benali'], ['type' => 'annuel', 'motif' => 'Voyage en famille'] + $period($week3, $week3->modify('+4 days')), $d(3)->setTime(9, 40), 1);
    // File du chef de service Réseaux de distribution (alerte d'effectif).
    $simulate($users['Karim Ait Lahcen'], ['type' => 'annuel'] + $period($week3, $week3->modify('+2 days')), $d(2)->setTime(14, 20), 0);
    $simulate($users['Nabil Fikri'], ['type' => 'annuel'] + $period($week3->modify('+1 day'), $week3->modify('+4 days')), $d(1)->setTime(8, 50), 0);
    $recovery = $workday($next->modify('+3 days'));
    $simulate($users['Zineb Haddad'], ['type' => 'recuperation'] + $period($recovery, $recovery), $d(1)->setTime(16, 10), 0);
    // File du chef de département Eau potable.
    $simulate($users['Hamza Idrissi'], ['type' => 'annuel'] + $period($week2->modify('+7 days'), $week2->modify('+11 days')), $d(4)->setTime(11, 0), 1);
    $simulate($users['Youssef Amrani'], ['type' => 'annuel'] + $period($week2->modify('+14 days'), $week2->modify('+18 days')), $d(2)->setTime(17, 5), 0);
    // File des RH.
    $simulate($users['Latifa Zerouali'], ['type' => 'annuel'] + $period($next->modify('+2 days'), $next->modify('+4 days')), $d(5)->setTime(10, 30), 1);
    $simulate($users['Brahim Oukacha'], ['type' => 'maladie', 'certificat' => '1', 'motif' => 'Arrêt prescrit par le médecin traitant'] + $period($d(1), $d(1)->modify('+5 days')), $d(1)->setTime(9, 5), 0);
    $simulate($users['Ayoub Naciri'], ['type' => 'naissance', 'date_evenement' => Dates::iso($d(2))] + $period($next, $next->modify('+2 days')), $d(1)->setTime(12, 45), 0);
    $simulate($users['Laila Benjelloun'], ['type' => 'evenement_familial', 'evenement' => 'mariage'] + $period($week2->modify('+21 days'), $week2->modify('+24 days')), $d(3)->setTime(15, 30), 0);
    // Poste de chef de service vacant : niveau sauté, validé par le chef de département.
    $simulate($users['Abdellah Ouchen'], ['type' => 'annuel'] + $period($week2->modify('+7 days'), $week2->modify('+9 days')), $d(4)->setTime(8, 30), 1);
    // File du directeur : demande d'une gestionnaire RH.
    $simulate($users['Hind Sabri'], ['type' => 'annuel'] + $period($week2->modify('+3 days'), $week2->modify('+4 days')), $d(2)->setTime(9, 25), 0);
    // Historique de Salma : demandes approuvées, une rejetée, une annulée.
    // Les absences courtes couvrent deux jours ouvrés, quelle que soit la date de la démonstration.
    $twoDays = static fn (DateTimeImmutable $from): array => $period($workday($from), $workingDays->endAfter($workday($from), 2));
    $simulate($users['Salma Benali'], ['type' => 'annuel'] + $period($monday($today->modify('-150 days')), $monday($today->modify('-150 days'))->modify('+4 days')), $d(175)->setTime(10, 0));
    $simulate($users['Salma Benali'], ['type' => 'annuel'] + $twoDays($monday($today->modify('-60 days'))->modify('+3 days')), $d(80)->setTime(11, 10), null, 0);
    $simulate($users['Salma Benali'], ['type' => 'annuel'] + $twoDays($monday($today->modify('-53 days'))), $d(70)->setTime(9, 0));
    $sick = $workday($d(110));
    $simulate($users['Salma Benali'], ['type' => 'maladie'] + $twoDays($sick), $sick->setTime(8, 20));
    $cancelled = $simulate($users['Salma Benali'], ['type' => 'annuel'] + $twoDays($monday($today->modify('+40 days'))), $d(12)->setTime(15, 0));
    if ($cancelled !== null) {
        $clock->set($d(6)->setTime(18, 30));
        $service->cancel($users['Salma Benali'], $cancelled->id);
    }

    // Pèlerinage (une fois dans la carrière) et congé sans solde.
    $simulate($users['Said Amzil'], ['type' => 'pelerinage'] + $period(new DateTimeImmutable('2026-05-18', $today->getTimezone()), new DateTimeImmutable('2026-06-05', $today->getTimezone())), new DateTimeImmutable('2026-03-30 10:00', $today->getTimezone()));
    $simulate($users['Reda Lazrak'], ['type' => 'sans_solde', 'motif' => 'Accompagnement d\'un parent à l\'étranger'] + $period(new DateTimeImmutable('2026-10-12', $today->getTimezone()), new DateTimeImmutable('2026-10-16', $today->getTimezone())), new DateTimeImmutable('2026-09-21 09:30', $today->getTimezone()));

    // Historique des douze derniers mois pour tout le personnel ------------------
    foreach ($users as $name => $user) {
        $plans = [];
        // Congé d'été et congés courts.
        $summer = new DateTimeImmutable(($today->format('n') >= 9 ? $today->format('Y') : ((int) $today->format('Y') - 1)) . '-07-01', $today->getTimezone());
        $plans[] = ['annuel', $monday($summer->modify('+' . (int) floor($random() * 55) . ' days')), 5 + (int) floor($random() * 6)];
        for ($i = 0, $n = 1 + (int) floor($random() * 3); $i < $n; $i++) {
            $plans[] = ['annuel', $monday($windowStart->modify('+' . (int) floor($random() * 345) . ' days'))->modify('+' . (int) floor($random() * 3) . ' days'), 1 + (int) floor($random() * 4)];
        }
        if ($random() < 0.4) {
            $plans[] = ['maladie', $windowStart->modify('+' . (int) floor($random() * 352) . ' days'), 1 + (int) floor($random() * 5)];
        }
        if ($random() < 0.12) {
            $plans[] = ['evenement_familial', $monday($windowStart->modify('+' . (int) floor($random() * 320) . ' days')), 2];
        }
        if ($random() < 0.15) {
            $plans[] = ['recuperation', $monday($windowStart->modify('+' . (int) floor($random() * 320) . ' days'))->modify('+4 days'), 1];
        }
        foreach ($plans as [$type, $start, $length]) {
            $start = $start->setTime(0, 0);
            while (!$workingDays->isWorkingDay($start)) {
                $start = $start->modify('+1 day');
            }
            $end = $workingDays->endAfter($start, $length);
            if ($end >= $today->setTime(0, 0) && $type === 'maladie') {
                continue;
            }
            $fields = ['type' => $type] + $period($start, $end);
            if ($type === 'maladie') {
                $fields['certificat'] = $length > 4 ? '1' : '';
                $submit = $businessTime($start, 8 + $random() * 3);
            } else {
                $submit = $businessTime($start->modify('-' . (8 + (int) floor($random() * 25)) . ' days'), 8.5 + $random() * 8);
            }
            if ($type === 'evenement_familial') {
                $fields['evenement'] = $pick(['mariage_enfant', 'deces_famille', 'circoncision', 'operation']);
            }
            $reject = $type === 'annuel' && $random() < 0.07 ? (int) floor($random() * 2) : null;
            $request = $simulate($user, $fields, $submit, null, $reject, quiet: true); // tirage au hasard : un refus au dépôt est normal
            // Quelques annulations après approbation, avant le départ.
            if ($request !== null && $request->status->value === 'approuvee' && $random() < 0.05) {
                $when = $request->start->modify('-3 days')->setTime(17, 0);
                if ($when < $now && $when > $request->updatedAt) {
                    $clock->set($when);
                    $service->cancel($user, $request->id);
                }
            }
        }
    }
});

// Notifications anciennes marquées comme lues.
$db->run('UPDATE notifications SET read_at = created_at WHERE created_at < ?', [Dates::stamp($now->modify('-4 days'))]);

$counts = [
    'agents' => count($users),
    'demandes' => (int) $db->value('SELECT COUNT(*) FROM leave_requests'),
    'en attente' => (int) $db->value("SELECT COUNT(*) FROM leave_requests WHERE status = 'en_attente'"),
    'journal' => (int) $db->value('SELECT COUNT(*) FROM audit_log'),
];
printf("Démonstration prête au %s (%.1f s) : %s.\n", Dates::dayMonthYear($today), microtime(true) - $started, implode(', ', array_map(static fn (string $k, int $v): string => $v . ' ' . $k, array_keys($counts), $counts)));
foreach ($skipped as $line) {
    fwrite(STDERR, 'Scénario de démonstration non créé : ' . $line . PHP_EOL);
}
echo 'Comptes (mot de passe ' . AuthController::DEMO_PASSWORD . ") :\n";
foreach (AuthController::DEMO_ACCOUNTS as $account) {
    printf("  %-30s %s\n", $account['email'], $account['role']);
}
