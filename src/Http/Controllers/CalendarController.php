<?php

declare(strict_types=1);

namespace Conges\Http\Controllers;

use Conges\Domain\LeaveType;
use Conges\Domain\Role;
use Conges\Domain\Status;
use Conges\Domain\User;
use Conges\Http\Context;
use Conges\Http\Response;
use Conges\Support\Dates;
use DateTimeImmutable;

/**
 * Planning d'équipe du mois. Un agent voit les absences de son service sans
 * leur motif (« absent ») : seuls les valideurs et les RH voient le type de
 * congé, la maladie relevant des données de santé.
 */
final class CalendarController
{
    /** @param array<string, string> $params */
    public function show(Context $c, array $params): Response
    {
        $user = $c->user();
        $app = $c->app;
        $today = $app->clock()->today();
        $month = DateTimeImmutable::createFromFormat('!Y-m', $c->request->query('mois'), Dates::timezone()) ?: $today->modify('first day of this month');
        $first = $month->modify('first day of this month');
        $last = $month->modify('last day of this month');

        $scope = $app->org()->visibleServices($user);
        $services = $app->org()->services();
        $filter = (int) $c->request->query('service');
        if ($filter > 0 && ($scope === null || in_array($filter, $scope, true))) {
            $scope = [$filter];
        }
        $people = $scope === null ? $app->users()->all() : $app->users()->inServices($scope);
        $serviceOrder = [];
        foreach ($services as $position => $service) {
            $serviceOrder[$service->id] = $position;
        }
        usort($people, static fn (User $a, User $b): int => [$serviceOrder[$a->serviceId ?? 0] ?? -1, $a->lastName, $a->firstName] <=> [$serviceOrder[$b->serviceId ?? 0] ?? -1, $b->lastName, $b->firstName]);

        $days = [];
        $calendar = $app->workingDays()->calendar();
        for ($day = $first; $day <= $last; $day = $day->modify('+1 day')) {
            $holiday = $calendar->on($day);
            $days[] = [
                'date' => $day,
                'weekend' => !$app->workingDays()->isWorkingWeekday($day),
                'holiday' => $holiday,
                'today' => $day->format('Y-m-d') === $today->format('Y-m-d'),
            ];
        }

        $seeTypes = $user->role !== Role::Employe;
        $grid = [];
        foreach ($app->leaves()->absences($first, $last, $scope) as $row) {
            $userId = (int) $row['user_id'];
            $type = LeaveType::from((string) $row['type']);
            $own = $userId === $user->id;
            $status = Status::from((string) $row['status']);
            $cell = [
                'id' => (int) $row['id'],
                'family' => $seeTypes || $own ? $type->family() : 'absence',
                'label' => ($seeTypes || $own ? $type->shortLabel() : 'Absence') . ($status === Status::EnAttente ? ' (en attente)' : ''),
                'pending' => $status === Status::EnAttente,
                'link' => $own || $seeTypes,
            ];
            $start = max(Dates::fromDb((string) $row['start_date']), $first);
            $end = min(Dates::fromDb((string) $row['end_date']), $last);
            for ($day = $start; $day <= $end; $day = $day->modify('+1 day')) {
                $grid[$userId][$day->format('Y-m-d')] = $cell;
            }
        }

        $present = [];
        foreach ($days as $info) {
            $key = $info['date']->format('Y-m-d');
            $absent = 0;
            foreach ($people as $person) {
                if (isset($grid[$person->id][$key])) {
                    $absent++;
                }
            }
            $present[$key] = count($people) - $absent;
        }

        $scope = $app->org()->visibleServices($user);
        $visibleServices = $scope === null
            ? array_values($services)
            : array_values(array_filter($services, static fn ($s): bool => in_array($s->id, $scope, true)));

        return $c->render('calendar', [
            'title' => 'Calendrier d\'équipe',
            'active' => 'calendrier',
            'month' => $first,
            'previous' => $first->modify('-1 month'),
            'next' => $first->modify('+1 month'),
            'days' => $days,
            'people' => $people,
            'grid' => $grid,
            'present' => $present,
            'minPresent' => $app->config->float('leave.coverage_min_present', 0.5),
            'seeTypes' => $seeTypes,
            'services' => $visibleServices,
            'serviceFilter' => $filter,
            'serviceNames' => array_combine(array_map(static fn ($s): int => $s->id, $services), array_map(static fn ($s): string => $s->name, $services)),
            'holidaysMissing' => !$calendar->hasReligiousDates((int) $first->format('Y')),
        ]);
    }
}
