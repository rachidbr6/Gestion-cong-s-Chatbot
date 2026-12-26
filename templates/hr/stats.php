<?php

use Conges\Domain\Role;
use Conges\Http\Charts;
use Conges\Support\Dates;

/**
 * @var array<string, mixed> $stats
 * @var array<string, string> $families
 * @var list<int> $years
 * @var int $selectedYear
 */
$status = $stats['status'];
$pending = (int) ($status['en_attente'] ?? 0);
$rate = $stats['approvalRate'];
$stageNames = ['chef_service' => 'chef de service', 'chef_departement' => 'chef de département', 'rh' => 'RH', 'directeur' => 'directeur'];
$pendingParts = [];
foreach ($stats['pendingByStage'] as $stage => $count) {
    $pendingParts[] = $count . ' ' . ($stageNames[$stage] ?? $stage);
}
$delayRows = array_map(static fn (array $d): array => [
    'label' => ucfirst($d['label']),
    'value' => (float) $d['median'],
    'text' => Dates::plural(round($d['median'], 1), 'jour'),
    'tip' => sprintf('%s : médiane %s, moyenne %s, %s', ucfirst($d['label']), Dates::plural(round($d['median'], 1), 'jour'), Dates::plural(round($d['mean'], 1), 'jour'), Dates::plural($d['count'], 'décision')),
], $stats['delays']);
$serviceRows = array_map(static fn (array $s): array => [
    'label' => $s['name'],
    'value' => (float) $s['days'],
    'text' => Dates::plural($s['days'], 'jour'),
], $stats['services']);
?>
<div class="stats-page">
  <form method="get" action="<?= $e($url('/rh/statistiques')) ?>" class="year-switch" data-autosubmit>
    <label for="annee">Année</label>
    <select id="annee" name="annee">
      <?php foreach ($years as $y): ?><option value="<?= $e($y) ?>"<?= $y === $selectedYear ? ' selected' : '' ?>><?= $e($y) ?></option><?php endforeach; ?>
    </select>
    <button type="submit" class="button button-quiet js-hide">Afficher</button>
  </form>

  <section class="tiles" aria-label="Chiffres clés <?= $e($selectedYear) ?>">
    <div class="tile"><p class="tile-value"><?= $e($stats['total']) ?></p><p class="tile-label">demandes portant sur <?= $e($selectedYear) ?></p></div>
    <div class="tile"><p class="tile-value"><?= $e($rate === null ? '—' : Dates::number(round($rate * 100, 1)) . ' %') ?></p><p class="tile-label">acceptées parmi les demandes décidées</p></div>
    <div class="tile"><p class="tile-value"><?= $e($pending) ?></p><p class="tile-label">en attente<?= $pendingParts === [] ? '' : ' : ' . $e(implode(', ', $pendingParts)) ?></p></div>
    <div class="tile"><p class="tile-value"><?= $e(Dates::number($stats['absenceDays'])) ?></p><p class="tile-label"><?= $e(Dates::agree($stats['absenceDays'], "jour d'absence accordé", "jours d'absence accordés")) ?>, dont <?= $e(Dates::number($stats['currentMonthDays'])) ?> ce mois-ci</p></div>
  </section>

  <section class="panel chart-panel" aria-labelledby="months-title">
    <div class="chart-head">
      <h2 id="months-title">Jours d'absence accordés par mois</h2>
      <ul class="legend" aria-label="Légende">
        <?php foreach ($families as $key => $name): ?><li><span class="swatch viz-<?= $e($key) ?>" aria-hidden="true"></span><?= $e($name) ?></li><?php endforeach; ?>
      </ul>
    </div>
    <div class="chart-box" data-chart>
      <?= Charts::stackedMonths($stats['months'], $families, 'Jours d\'absence accordés par mois en ' . $selectedYear . ', par type de congé') ?>
      <div class="tooltip" role="status" hidden data-tooltip></div>
    </div>
    <details class="data-table">
      <summary>Voir les données en tableau</summary>
      <div class="table-wrap">
      <table class="table table-compact">
        <thead><tr><th scope="col">Mois</th><?php foreach ($families as $name): ?><th scope="col" class="num"><?= $e($name) ?></th><?php endforeach; ?><th scope="col" class="num">Total</th></tr></thead>
        <tbody>
          <?php foreach ($stats['months'] as $m => $values): ?>
          <tr><th scope="row"><?= $e(ucfirst(Dates::monthName($m))) ?></th><?php foreach (array_keys($families) as $key): ?><td class="num"><?= $e(Dates::number($values[$key] ?? 0)) ?></td><?php endforeach; ?><td class="num"><?= $e(Dates::number($stats['monthTotals'][$m])) ?></td></tr>
          <?php endforeach; ?>
        </tbody>
      </table>
      </div>
    </details>
    <p class="section-note">Jours ouvrés pour les congés décomptés en jours ouvrés, jours calendaires pour la maternité. Seules les demandes approuvées comptent.</p>
  </section>

  <div class="stats-grid">
    <section class="panel chart-panel" aria-labelledby="delays-title">
      <h2 id="delays-title">Délai de décision par niveau</h2>
      <?php if ($delayRows === []): ?><p class="empty">Pas encore de décision en <?= $e($selectedYear) ?>.</p><?php else: ?>
      <div class="chart-box" data-chart>
        <?= Charts::horizontalBars($delayRows, 'Délai médian de décision par niveau de validation', 'viz-annuel') ?>
        <div class="tooltip" role="status" hidden data-tooltip></div>
      </div>
      <p class="section-note">Temps médian entre l'arrivée d'une demande à un niveau et la décision prise à ce niveau.</p>
      <?php endif; ?>
    </section>
    <section class="panel chart-panel" aria-labelledby="services-title">
      <h2 id="services-title">Absences accordées par service</h2>
      <?php if ($serviceRows === []): ?><p class="empty">Aucune absence accordée en <?= $e($selectedYear) ?>.</p><?php else: ?>
      <div class="chart-box" data-chart>
        <?= Charts::horizontalBars(array_slice($serviceRows, 0, 8), 'Jours d\'absence accordés par service', 'viz-annuel') ?>
        <div class="tooltip" role="status" hidden data-tooltip></div>
      </div>
      <?php endif; ?>
    </section>
  </div>

  <section class="panel" aria-labelledby="types-title">
    <h2 id="types-title">Demandes par type</h2>
    <div class="table-wrap">
    <table class="table table-compact">
      <thead><tr><th scope="col">Type</th><th scope="col" class="num">Demandes</th></tr></thead>
      <tbody><?php foreach ($stats['types'] as $t): ?><tr><td><?= $e($t['label']) ?></td><td class="num"><?= $e($t['count']) ?></td></tr><?php endforeach; ?></tbody>
    </table>
    </div>
  </section>
</div>
