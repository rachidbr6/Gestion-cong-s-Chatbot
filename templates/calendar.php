<?php

use Conges\Support\Dates;

/**
 * @var DateTimeImmutable $month
 * @var DateTimeImmutable $previous
 * @var DateTimeImmutable $next
 * @var list<array{date: DateTimeImmutable, weekend: bool, holiday: ?Conges\Calendar\Holiday, today: bool}> $days
 * @var list<Conges\Domain\User> $people
 * @var array<int, array<string, array{id: int, family: string, label: string, pending: bool, link: bool}>> $grid
 * @var array<string, int> $present
 * @var float $minPresent
 * @var bool $seeTypes
 * @var list<Conges\Domain\Service> $services
 * @var int $serviceFilter
 * @var array<int, string> $serviceNames
 * @var bool $holidaysMissing
 */
$letters = ['annuel' => 'A', 'maladie' => 'M', 'recuperation' => 'R', 'autres' => 'X', 'absence' => ''];
$initials = [1 => 'L', 2 => 'M', 3 => 'M', 4 => 'J', 5 => 'V', 6 => 'S', 7 => 'D'];
$query = static fn (DateTimeImmutable $m): string => '/calendrier?mois=' . $m->format('Y-m') . ($serviceFilter > 0 ? '&service=' . $serviceFilter : '');
$monthHolidays = array_values(array_filter($days, static fn (array $d): bool => $d['holiday'] !== null));
$team = count($people);
$currentService = null;
$span = count($days) + 1;
?>
<div class="calendar-page">
  <div class="cal-toolbar">
    <a class="button button-quiet" href="<?= $e($url($query($previous))) ?>" rel="prev"><span aria-hidden="true">‹</span> <?= $e(ucfirst(Dates::monthName((int) $previous->format('n')))) ?></a>
    <h2><?= $e(ucfirst(Dates::monthYear($month))) ?></h2>
    <a class="button button-quiet" href="<?= $e($url($query($next))) ?>" rel="next"><?= $e(ucfirst(Dates::monthName((int) $next->format('n')))) ?> <span aria-hidden="true">›</span></a>
    <?php if (count($services) > 1): ?>
    <form method="get" action="<?= $e($url('/calendrier')) ?>" class="cal-filter" data-autosubmit>
      <input type="hidden" name="mois" value="<?= $e($month->format('Y-m')) ?>">
      <label for="service">Service</label>
      <select id="service" name="service">
        <option value="0">Tous mes services</option>
        <?php foreach ($services as $service): ?><option value="<?= $e($service->id) ?>"<?= $serviceFilter === $service->id ? ' selected' : '' ?>><?= $e($service->name) ?></option><?php endforeach; ?>
      </select>
      <button type="submit" class="button button-quiet js-hide">Afficher</button>
    </form>
    <?php endif; ?>
  </div>

  <ul class="legend" aria-label="Légende">
    <?php if ($seeTypes): ?>
    <li><span class="mark-key f-annuel">A</span>Congé annuel</li>
    <li><span class="mark-key f-maladie">M</span>Maladie</li>
    <li><span class="mark-key f-recuperation">R</span>Récupération</li>
    <li><span class="mark-key f-autres">X</span>Autres congés</li>
    <?php else: ?>
    <li><span class="mark-key f-annuel">A</span>Mon congé annuel</li>
    <li><span class="mark-key f-absence"></span>Collègue absent (motif non affiché)</li>
    <?php endif; ?>
    <li><span class="mark-key f-annuel is-pending"></span>En attente de validation</li>
    <li><span class="mark-key key-off"></span>Week-end ou jour férié</li>
  </ul>

  <?php if ($people === []): ?>
    <p class="empty">Aucun agent dans ce périmètre.</p>
  <?php else: ?>
  <div class="table-wrap cal-wrap">
  <table class="cal">
    <caption class="visually-hidden">Absences de <?= $e(Dates::monthYear($month)) ?>, une ligne par agent</caption>
    <thead>
      <tr>
        <th scope="col" class="cal-name">Agent</th>
        <?php foreach ($days as $d): ?>
        <th scope="col" class="cal-day<?= $d['weekend'] ? ' is-off' : '' ?><?= $d['holiday'] !== null ? ' is-off is-holiday' : '' ?><?= $d['today'] ? ' is-today' : '' ?>"<?= $d['holiday'] !== null ? ' title="' . $e($d['holiday']->label) . '"' : '' ?>>
          <span class="dow" aria-hidden="true"><?= $e($initials[(int) $d['date']->format('N')]) ?></span>
          <span class="dom"><span class="visually-hidden"><?= $e(Dates::weekday($d['date'])) ?> </span><?= $e((int) $d['date']->format('j')) ?></span>
        </th>
        <?php endforeach; ?>
      </tr>
    </thead>
    <tbody>
    <?php foreach ($people as $person):
        if ($person->serviceId !== $currentService):
            $currentService = $person->serviceId;
    ?>
      <tr class="cal-group"><th colspan="<?= $e($span) ?>" scope="rowgroup"><?= $e($serviceNames[$person->serviceId ?? 0] ?? 'Direction') ?></th></tr>
    <?php endif; ?>
      <tr<?= $person->id === $user->id ? ' class="is-me"' : '' ?>>
        <th scope="row" class="cal-name"><?= $e($person->fullName()) ?></th>
        <?php foreach ($days as $i => $d):
            $key = $d['date']->format('Y-m-d');
            $cell = $grid[$person->id][$key] ?? null;
            $classes = 'cal-cell' . ($d['weekend'] || $d['holiday'] !== null ? ' is-off' : '') . ($d['today'] ? ' is-today' : '');
            if ($cell === null): ?>
          <td class="<?= $e($classes) ?>"></td>
        <?php else:
            $prevKey = $i > 0 ? $days[$i - 1]['date']->format('Y-m-d') : null;
            $nextKey = isset($days[$i + 1]) ? $days[$i + 1]['date']->format('Y-m-d') : null;
            $isStart = $prevKey === null || ($grid[$person->id][$prevKey]['id'] ?? null) !== $cell['id'];
            $isEnd = $nextKey === null || ($grid[$person->id][$nextKey]['id'] ?? null) !== $cell['id'];
            $markClass = 'mark f-' . $cell['family'] . ($cell['pending'] ? ' is-pending' : '') . ($isStart ? ' is-start' : '') . ($isEnd ? ' is-end' : '');
            $letter = $isStart ? ($letters[$cell['family']] ?? '') : '';
        ?>
          <td class="<?= $e($classes) ?>">
            <?php if ($cell['link']): ?><a class="<?= $e($markClass) ?>" href="<?= $e($url('/demandes/' . $cell['id'])) ?>" title="<?= $e($cell['label']) ?>"><span class="visually-hidden"><?= $e($cell['label']) ?></span><span aria-hidden="true"><?= $e($letter) ?></span></a><?php else: ?><span class="<?= $e($markClass) ?>" title="<?= $e($cell['label']) ?>"><span class="visually-hidden"><?= $e($cell['label']) ?></span></span><?php endif; ?>
          </td>
        <?php endif; endforeach; ?>
      </tr>
    <?php endforeach; ?>
    </tbody>
    <tfoot>
      <tr>
        <th scope="row" class="cal-name">Présents sur <?= $e($team) ?></th>
        <?php foreach ($days as $d):
            $key = $d['date']->format('Y-m-d');
            $off = $d['weekend'] || $d['holiday'] !== null;
            $low = !$off && $team > 0 && $present[$key] / $team < $minPresent;
        ?>
        <td class="cal-count<?= $off ? ' is-off' : '' ?><?= $low ? ' is-low' : '' ?>"><?= $off ? '' : $e($present[$key]) ?></td>
        <?php endforeach; ?>
      </tr>
    </tfoot>
  </table>
  </div>
  <?php endif; ?>

  <div class="cal-notes">
    <p>Le nombre de présents compte les demandes en attente comme des absences : c'est l'effectif si tout est validé.</p>
    <?php if ($monthHolidays !== []): ?>
    <p><strong>Jours fériés du mois :</strong> <?= $e(implode(', ', array_map(static fn (array $d): string => Dates::dayMonth($d['date']) . ' ' . $d['holiday']->label . ($d['holiday']->confirmed ? '' : ' (prévisionnel)'), $monthHolidays))) ?>.</p>
    <?php endif; ?>
    <?php if ($holidaysMissing): ?><p class="notice notice-info">Les fêtes religieuses de <?= $e($month->format('Y')) ?> ne sont pas encore saisies par les RH.</p><?php endif; ?>
    <?php if (!$seeTypes): ?><p class="section-note">Le motif des absences de vos collègues n'est pas affiché : seuls les valideurs et les RH le voient.</p><?php endif; ?>
  </div>
</div>
