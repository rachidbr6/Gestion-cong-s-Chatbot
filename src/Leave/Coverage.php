<?php

declare(strict_types=1);

namespace Conges\Leave;

use Conges\Calendar\WorkingDays;
use Conges\Domain\LeaveRequest;
use Conges\Domain\User;
use Conges\Repository\LeaveRepository;
use Conges\Repository\UserRepository;
use DateTimeImmutable;

/**
 * Couverture du service : combien de collègues seraient absents en même temps
 * si la demande était accordée. Information pour les valideurs, non bloquante.
 */
final class Coverage
{
    public function __construct(
        private readonly LeaveRepository $leaves,
        private readonly UserRepository $users,
        private readonly WorkingDays $workingDays,
        private readonly float $minPresent,
    ) {
    }

    /**
     * @return array{team: int, absent: int, present: int, day: DateTimeImmutable|null, names: list<string>, alert: bool}
     */
    public function check(LeaveRequest $request, User $requester): array
    {
        $empty = ['team' => 0, 'absent' => 0, 'present' => 0, 'day' => null, 'names' => [], 'alert' => false];
        if ($requester->serviceId === null) {
            return $empty;
        }
        $team = count($this->users->inServices([$requester->serviceId]));
        if ($team === 0) {
            return $empty;
        }
        $others = array_values(array_filter(
            $this->leaves->absences($request->start, $request->end, [$requester->serviceId]),
            static fn (array $row): bool => (int) $row['user_id'] !== $requester->id,
        ));

        $worst = ['absent' => 1, 'day' => null, 'names' => []];
        foreach ($this->workingDays->daysBetween($request->start, $request->end) as $day) {
            $iso = $day->format('Y-m-d');
            $names = [];
            foreach ($others as $row) {
                if ((string) $row['start_date'] <= $iso && (string) $row['end_date'] >= $iso) {
                    $names[(int) $row['user_id']] = $row['first_name'] . ' ' . $row['last_name'];
                }
            }
            $absent = count($names) + 1;
            if ($worst['day'] === null || $absent > $worst['absent']) {
                $worst = ['absent' => $absent, 'day' => $day, 'names' => array_values($names)];
            }
        }
        $present = $team - $worst['absent'];

        return [
            'team' => $team,
            'absent' => $worst['absent'],
            'present' => $present,
            'day' => $worst['day'],
            'names' => $worst['names'],
            'alert' => $present / $team < $this->minPresent,
        ];
    }
}
