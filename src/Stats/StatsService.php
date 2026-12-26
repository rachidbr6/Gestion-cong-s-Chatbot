<?php

declare(strict_types=1);

namespace Conges\Stats;

use Conges\Calendar\WorkingDays;
use Conges\Domain\LeaveType;
use Conges\Domain\Role;
use Conges\Domain\Status;
use Conges\Repository\AuditLog;
use Conges\Repository\LeaveRepository;
use Conges\Repository\OrgRepository;
use Conges\Support\Dates;
use DateTimeImmutable;

/** Indicateurs RH : volumes, délais de traitement par niveau, absences par mois et par service. */
final class StatsService
{
    public const FAMILIES = [
        'annuel' => 'Congé annuel',
        'maladie' => 'Maladie',
        'recuperation' => 'Récupération',
        'autres' => 'Autres congés',
    ];

    public function __construct(
        private readonly LeaveRepository $leaves,
        private readonly AuditLog $audit,
        private readonly OrgRepository $org,
        private readonly WorkingDays $workingDays,
    ) {
    }

    /** @return array<string, mixed> */
    public function year(int $year, DateTimeImmutable $today): array
    {
        $rows = $this->leaves->forYear($year);
        $statusCounts = array_fill_keys(array_map(static fn (Status $s): string => $s->value, Status::cases()), 0);
        $byType = [];
        $months = [];
        for ($m = 1; $m <= 12; $m++) {
            $months[$m] = array_fill_keys(array_keys(self::FAMILIES), 0);
        }
        $byService = [];
        $pendingByStage = [];

        foreach ($rows as $row) {
            $status = (string) $row['status'];
            $statusCounts[$status] = ($statusCounts[$status] ?? 0) + 1;
            $type = LeaveType::from((string) $row['type']);
            $byType[$type->value] = ($byType[$type->value] ?? 0) + 1;
            if ($status === Status::EnAttente->value && $row['stage'] !== null) {
                $stage = (string) $row['stage'];
                $pendingByStage[$stage] = ($pendingByStage[$stage] ?? 0) + 1;
            }
            if ($status !== Status::Approuvee->value) {
                continue;
            }
            $start = max(Dates::fromDb((string) $row['start_date']), new DateTimeImmutable($year . '-01-01', Dates::timezone()));
            $end = min(Dates::fromDb((string) $row['end_date']), new DateTimeImmutable($year . '-12-31', Dates::timezone()));
            $days = $type->countsCalendarDays()
                ? $this->calendarDays($start, $end)
                : $this->workingDays->daysBetween($start, $end);
            foreach ($days as $day) {
                $months[(int) $day->format('n')][$type->family()]++;
            }
            $serviceId = $row['service_id'] === null ? 0 : (int) $row['service_id'];
            $byService[$serviceId] = ($byService[$serviceId] ?? 0) + count($days);
        }

        $decided = $statusCounts[Status::Approuvee->value] + $statusCounts[Status::Rejetee->value];
        arsort($byService);
        arsort($byType);
        $services = [];
        foreach ($byService as $serviceId => $days) {
            $services[] = ['name' => $serviceId === 0 ? 'Direction' : $this->org->serviceName($serviceId), 'days' => $days];
        }
        $types = [];
        foreach ($byType as $value => $count) {
            $types[] = ['label' => LeaveType::from((string) $value)->shortLabel(), 'count' => $count];
        }
        $monthTotals = array_map('array_sum', $months);
        $currentMonth = (int) $today->format('Y') === $year ? (int) $today->format('n') : 12;

        return [
            'year' => $year,
            'total' => count($rows),
            'status' => $statusCounts,
            'approvalRate' => $decided > 0 ? $statusCounts[Status::Approuvee->value] / $decided : null,
            'pendingByStage' => $pendingByStage,
            'months' => $months,
            'monthTotals' => $monthTotals,
            'absenceDays' => array_sum($monthTotals),
            'currentMonthDays' => $monthTotals[$currentMonth] ?? 0,
            'services' => $services,
            'types' => $types,
            'delays' => $this->delays($year),
        ];
    }

    /**
     * Délai de décision par niveau, en jours (temps écoulé entre l'arrivée de
     * la demande à un niveau et la décision prise à ce niveau).
     *
     * @return list<array{stage: string, label: string, count: int, mean: float, median: float}>
     */
    public function delays(int $year): array
    {
        $events = [];
        foreach ($this->audit->decisions() as $row) {
            $events[(int) $row['request_id']][] = $row;
        }
        $durations = [];
        foreach ($events as $list) {
            $arrived = null;
            foreach ($list as $event) {
                $at = Dates::fromDb((string) $event['created_at']);
                if ($event['action'] === 'demande_soumise') {
                    $arrived = $at;
                    continue;
                }
                if ($arrived === null || $event['stage'] === null || (int) $at->format('Y') !== $year) {
                    $arrived = $at;
                    continue;
                }
                $durations[(string) $event['stage']][] = ($at->getTimestamp() - $arrived->getTimestamp()) / 86400;
                $arrived = $at;
            }
        }
        $result = [];
        foreach ([Role::ChefService, Role::ChefDepartement, Role::Rh, Role::Directeur] as $stage) {
            $values = $durations[$stage->value] ?? [];
            if ($values === []) {
                continue;
            }
            sort($values);
            $n = count($values);
            $median = $n % 2 === 1 ? $values[intdiv($n, 2)] : ($values[$n / 2 - 1] + $values[$n / 2]) / 2;
            $result[] = [
                'stage' => $stage->value,
                'label' => $stage->label(),
                'count' => $n,
                'mean' => array_sum($values) / $n,
                'median' => $median,
            ];
        }

        return $result;
    }

    /** @return list<DateTimeImmutable> */
    private function calendarDays(DateTimeImmutable $start, DateTimeImmutable $end): array
    {
        $days = [];
        for ($day = $start; $day <= $end; $day = $day->modify('+1 day')) {
            $days[] = $day;
        }

        return $days;
    }
}
