<?php

declare(strict_types=1);

namespace Conges\Http\Controllers;

use Conges\Calendar\ReligiousHolidays;
use Conges\Domain\Contract;
use Conges\Domain\Role;
use Conges\Errors\HttpError;
use Conges\Errors\ValidationFailed;
use Conges\Http\Context;
use Conges\Http\Response;
use Conges\Repository\AuditLog;
use Conges\Stats\StatsService;
use Conges\Support\Dates;

final class HrController
{
    private const USER_FIELDS = ['prenom', 'nom', 'email', 'role', 'contrat', 'service', 'departement', 'embauche', 'actif'];

    /** @param array<string, string> $params */
    public function stats(Context $c, array $params): Response
    {
        $c->role(Role::Rh, Role::Directeur);
        $today = $c->app->clock()->today();
        $current = (int) $today->format('Y');
        $year = (int) ($c->request->query('annee') ?: $current);
        if ($year < $current - 5 || $year > $current + 1) {
            $year = $current;
        }

        return $c->render('hr/stats', [
            'title' => 'Statistiques ' . $year,
            'active' => 'statistiques',
            'stats' => $c->app->stats()->year($year, $today),
            'families' => StatsService::FAMILIES,
            'years' => range($current - 2, $current + 1),
            'selectedYear' => $year,
        ]);
    }

    /** @param array<string, string> $params */
    public function staff(Context $c, array $params): Response
    {
        $c->role(Role::Rh);
        $app = $c->app;
        $filter = (int) $c->request->query('service');
        $users = $app->users()->all(false);
        if ($filter > 0) {
            $users = array_values(array_filter($users, static fn ($u): bool => $u->serviceId === $filter));
        }
        $rows = [];
        foreach ($users as $u) {
            $rows[] = ['user' => $u, 'annual' => $app->balances()->of($u->id, 'annuel'), 'service' => $app->org()->serviceName($u->serviceId)];
        }
        $nextYear = (int) $app->clock()->today()->format('Y') + 1;
        $thisYear = $nextYear - 1;

        return $c->render('hr/staff', [
            'title' => 'Personnel',
            'active' => 'personnel',
            'rows' => $rows,
            'services' => $app->org()->services(),
            'departments' => $app->org()->departments(),
            'serviceFilter' => $filter,
            'roles' => Role::cases(),
            'contracts' => Contract::cases(),
            'activeCount' => count($app->users()->all()),
            'openYears' => [
                $thisYear => $app->ledger()->usersWithEntry('annuel', 'Droits ' . $thisYear),
                $nextYear => $app->ledger()->usersWithEntry('annuel', 'Droits ' . $nextYear),
            ],
        ]);
    }

    /** @param array<string, string> $params */
    public function createUser(Context $c, array $params): Response
    {
        $actor = $c->role(Role::Rh);
        $input = array_intersect_key($c->request->body, array_flip([...self::USER_FIELDS, 'mot_de_passe']));
        try {
            $id = $c->app->hr()->createUser($actor, $input);
        } catch (ValidationFailed $e) {
            $c->flash->errors($e->errors);
            unset($input['mot_de_passe']);
            $c->flash->set('old', $input);

            return $c->redirect('/rh/personnel#ajout');
        }
        $c->flash->success('Agent créé. Ses droits de l\'année ont été crédités au prorata.');

        return $c->redirect('/rh/personnel/' . $id);
    }

    /** @param array<string, string> $params */
    public function editUser(Context $c, array $params): Response
    {
        $c->role(Role::Rh);
        $app = $c->app;
        $person = $app->users()->find((int) $params['id']) ?? throw HttpError::notFound('Agent introuvable.');
        $headedDepartment = null;
        foreach ($app->org()->departments() as $d) {
            if ($d->headId === $person->id) {
                $headedDepartment = $d->id;
            }
        }

        return $c->render('hr/staff-edit', [
            'title' => $person->fullName(),
            'active' => 'personnel',
            'person' => $person,
            'annual' => $app->balances()->of($person->id, 'annuel'),
            'recovery' => $app->balances()->of($person->id, 'recuperation'),
            'ledger' => $app->ledger()->entries($person->id, 40),
            'requests' => $app->leaves()->forUser($person->id, 12),
            'services' => $app->org()->services(),
            'departments' => $app->org()->departments(),
            'headedDepartment' => $headedDepartment,
            'roles' => Role::cases(),
            'contracts' => Contract::cases(),
        ]);
    }

    /** @param array<string, string> $params */
    public function updateUser(Context $c, array $params): Response
    {
        $actor = $c->role(Role::Rh);
        $id = (int) $params['id'];
        try {
            $c->app->hr()->updateUser($actor, $id, array_intersect_key($c->request->body, array_flip(self::USER_FIELDS)));
            $c->flash->success('Fiche enregistrée.');
        } catch (ValidationFailed $e) {
            $c->flash->errors($e->errors);
        }

        return $c->redirect('/rh/personnel/' . $id);
    }

    /** @param array<string, string> $params */
    public function adjustBalance(Context $c, array $params): Response
    {
        $actor = $c->role(Role::Rh);
        $id = (int) $params['id'];
        $raw = str_replace(',', '.', trim($c->request->input('jours')));
        try {
            if (!is_numeric($raw)) {
                throw new ValidationFailed(['Indiquez un nombre de jours, par exemple 2 ou -1,5.']);
            }
            $c->app->hr()->adjustBalance($actor, $id, $c->request->input('compteur'), (float) $raw, $c->request->input('motif'));
            $c->flash->success('Ligne ajoutée au relevé.');
        } catch (ValidationFailed $e) {
            $c->flash->errors($e->errors);
        }

        return $c->redirect('/rh/personnel/' . $id . '#releve');
    }

    /** @param array<string, string> $params */
    public function openYear(Context $c, array $params): Response
    {
        $actor = $c->role(Role::Rh);
        $year = (int) $c->request->input('annee');
        $current = (int) $c->app->clock()->today()->format('Y');
        if ($year !== $current && $year !== $current + 1) {
            $c->flash->errors(['Seules l\'année en cours et la suivante peuvent être ouvertes.']);

            return $c->redirect('/rh/personnel');
        }
        $count = $c->app->hr()->openYear($actor, $year);
        $c->flash->success($count === 0
            ? sprintf('Les droits %d étaient déjà crédités à tous les agents.', $year)
            : sprintf('Droits %d crédités à %s.', $year, Dates::plural($count, 'agent')));

        return $c->redirect('/rh/personnel');
    }

    /** @param array<string, string> $params */
    public function holidays(Context $c, array $params): Response
    {
        $c->role(Role::Rh);
        $today = $c->app->clock()->today();
        $current = (int) $today->format('Y');
        $year = (int) ($c->request->query('annee') ?: $current);
        if ($year < $current - 1 || $year > $current + 2) {
            $year = $current;
        }
        $calendar = $c->app->workingDays()->calendar();
        $known = array_values(array_filter(ReligiousHolidays::known(), static fn (array $h): bool => str_starts_with($h['date'], $year . '-')));

        return $c->render('hr/holidays', [
            'title' => 'Jours fériés ' . $year,
            'active' => 'jours-feries',
            'year' => $year,
            'years' => range($current - 1, $current + 2),
            'holidays' => $calendar->forYear($year),
            'religiousMissing' => !$calendar->hasReligiousDates($year),
            'knownCount' => count($known),
        ]);
    }

    /** @param array<string, string> $params */
    public function saveHoliday(Context $c, array $params): Response
    {
        $actor = $c->role(Role::Rh);
        $prefill = (int) $c->request->input('preremplir');
        try {
            if ($prefill > 0) {
                $known = array_filter(ReligiousHolidays::known(), static fn (array $h): bool => str_starts_with($h['date'], $prefill . '-'));
                foreach ($known as $holiday) {
                    $c->app->hr()->saveHoliday($actor, $holiday['date'], $holiday['label'], $holiday['confirmed']);
                }
                $c->flash->success(sprintf('%s saisies pour %d, à confirmer après les annonces officielles.', Dates::plural(count($known), 'date prévisionnelle', 'dates prévisionnelles'), $prefill));

                return $c->redirect('/rh/jours-feries?annee=' . $prefill);
            }
            $date = $c->request->input('date');
            $c->app->hr()->saveHoliday($actor, $date, $c->request->input('libelle'), $c->request->input('confirme') !== '');
            $c->flash->success('Jour férié enregistré. Les décomptes en tiennent compte immédiatement.');
            $year = Dates::parse($date)?->format('Y') ?? '';

            return $c->redirect('/rh/jours-feries' . ($year === '' ? '' : '?annee=' . $year));
        } catch (ValidationFailed $e) {
            $c->flash->errors($e->errors);
            $c->flash->set('old', ['date' => $c->request->input('date'), 'libelle' => $c->request->input('libelle')]);

            return $c->redirect('/rh/jours-feries');
        }
    }

    /** @param array<string, string> $params */
    public function confirmHoliday(Context $c, array $params): Response
    {
        $actor = $c->role(Role::Rh);
        $c->app->hr()->confirmHoliday($actor, $params['date']);
        $c->flash->success('Date confirmée.');

        return $c->redirect('/rh/jours-feries?annee=' . substr($params['date'], 0, 4));
    }

    /** @param array<string, string> $params */
    public function deleteHoliday(Context $c, array $params): Response
    {
        $actor = $c->role(Role::Rh);
        $c->app->hr()->deleteHoliday($actor, $params['date']);
        $c->flash->success('Jour férié supprimé.');

        return $c->redirect('/rh/jours-feries?annee=' . substr($params['date'], 0, 4));
    }

    /** @param array<string, string> $params */
    public function journal(Context $c, array $params): Response
    {
        $c->role(Role::Rh, Role::Directeur);
        $action = $c->request->query('action');
        $filters = isset(AuditLog::LABELS[$action]) ? ['action' => $action] : [];
        $perPage = 40;
        $total = $c->app->audit()->count($filters);
        $pages = max(1, (int) ceil($total / $perPage));
        $page = min($pages, max(1, (int) ($c->request->query('page') ?: 1)));

        return $c->render('hr/journal', [
            'title' => 'Journal',
            'active' => 'journal',
            'entries' => $c->app->audit()->recent($perPage, ($page - 1) * $perPage, $filters),
            'labels' => AuditLog::LABELS,
            'action' => $filters['action'] ?? '',
            'page' => $page,
            'pages' => $pages,
            'total' => $total,
        ]);
    }
}
