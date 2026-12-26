<?php

use Conges\Domain\LeaveType;
use Conges\Domain\Status;
use Conges\Support\Dates;

/**
 * @var Conges\Domain\User $user
 * @var array{balance: float, engaged: float, available: float} $annual
 * @var array{balance: float, engaged: float, available: float} $recovery
 * @var float $used
 * @var float $entitlement
 * @var DateTimeImmutable $eligibleFrom
 * @var list<Conges\Domain\LeaveRequest> $requests
 * @var array<int, list<array<string, mixed>>> $pipelines
 * @var list<array<string, mixed>> $ledger
 * @var list<Conges\Calendar\Holiday> $upcoming
 * @var list<array{role: Conges\Domain\Role, names: list<string>}> $circuit
 * @var list<LeaveType> $types
 * @var array<string, array{label: string, days: int}> $familyEvents
 * @var array<string, mixed> $prefill
 * @var bool $openForm
 */
$days = static fn (float|int $n): string => Dates::plural($n, 'jour');
$total = max(0.0, $annual['available']) + max(0.0, $annual['engaged']) + max(0.0, $used);
$scale = $total > 0 ? 1000 / $total : 0;
$segments = [];
$x = 0.0;
foreach ([['used', $used], ['engaged', $annual['engaged']], ['available', $annual['available']]] as [$kind, $value]) {
    if ($value <= 0) {
        continue;
    }
    $width = $value * $scale;
    $segments[] = ['kind' => $kind, 'x' => $x, 'w' => max(0.0, $width - ($x + $width >= 999.9 ? 0 : 4))];
    $x += $width;
}
$year = $today->format('Y');
?>
<div class="dashboard">
  <section class="panel balance" aria-labelledby="balance-title">
    <h2 id="balance-title">Mon solde de congé annuel</h2>
    <p class="balance-figure"><span class="balance-number"><?= $e(Dates::number($annual['available'])) ?></span> <span class="balance-unit"><?= $e(abs($annual['available']) >= 2 ? 'jours disponibles' : 'jour disponible') ?></span></p>
    <?php if ($segments !== []): ?>
    <svg class="gauge" viewBox="0 0 1000 18" preserveAspectRatio="none" role="img" aria-label="<?= $e(sprintf('Pris en %s : %s. Réservés : %s. Disponibles : %s.', $year, $days($used), $days($annual['engaged']), $days($annual['available']))) ?>">
      <defs><pattern id="hatch-engaged" width="7" height="7" patternUnits="userSpaceOnUse" patternTransform="rotate(45)"><rect width="7" height="7" fill="#a9c8ec"/><rect width="3" height="7" fill="#0057b8"/></pattern></defs>
      <?php foreach ($segments as $s): ?><rect class="gauge-<?= $e($s['kind']) ?>" x="<?= $e(round($s['x'], 1)) ?>" y="0" width="<?= $e(round($s['w'], 1)) ?>" height="18" rx="3"/><?php endforeach; ?>
    </svg>
    <?php endif; ?>
    <dl class="balance-facts">
      <div><dt><span class="key key-used" aria-hidden="true"></span>Pris en <?= $e($year) ?></dt><dd><?= $e($days($used)) ?></dd></div>
      <div><dt><span class="key key-engaged" aria-hidden="true"></span>Réservés par vos demandes en attente</dt><dd><?= $e($days($annual['engaged'])) ?></dd></div>
      <div><dt><span class="key key-available" aria-hidden="true"></span>Disponibles</dt><dd><?= $e($days($annual['available'])) ?></dd></div>
      <div><dt>Compteur de récupération</dt><dd><?= $e($days($recovery['available'])) ?></dd></div>
    </dl>
    <p class="balance-note">Droits annuels : <?= $e($days($entitlement)) ?> (<?= $e(mb_strtolower($user->contract->label())) ?>), service <?= $e($serviceName) ?>.</p>
    <?php if ($eligibleFrom > $today): ?><p class="notice notice-info">Le congé annuel s'ouvre après six mois d'ancienneté : vous pourrez le poser à partir du <?= $e(Dates::dayMonthYear($eligibleFrom)) ?>.</p><?php endif; ?>
  </section>

  <section class="panel upcoming" aria-labelledby="upcoming-title">
    <h2 id="upcoming-title">Prochains jours fériés</h2>
    <ul class="holiday-list">
      <?php foreach ($upcoming as $holiday): ?>
      <li>
        <time datetime="<?= $e(Dates::iso($holiday->date)) ?>"><span class="holiday-day"><?= $e((int) $holiday->date->format('j')) ?></span><span class="holiday-month"><?= $e(Dates::monthShort((int) $holiday->date->format('n'))) ?></span></time>
        <span class="holiday-text"><strong><?= $e($holiday->label) ?></strong><span><?= $e(ucfirst(Dates::weekday($holiday->date))) ?><?= $holiday->confirmed ? '' : ', date prévisionnelle' ?></span></span>
      </li>
      <?php endforeach; ?>
    </ul>
    <a class="text-link" href="<?= $e($url('/calendrier')) ?>">Calendrier d'équipe</a>
  </section>

  <section class="panel requests" id="mes-demandes" aria-labelledby="requests-title">
    <h2 id="requests-title">Mes demandes</h2>
    <?php if ($requests === []): ?>
      <p class="empty">Aucune demande pour l'instant. Utilisez le formulaire ci-dessous : l'aperçu calcule les jours avant l'envoi.</p>
    <?php else: ?>
    <div class="table-wrap">
    <table class="table">
      <thead><tr><th scope="col">Type</th><th scope="col">Période</th><th scope="col" class="num">Jours</th><th scope="col">Circuit</th><th scope="col">Statut</th></tr></thead>
      <tbody>
      <?php foreach (array_slice($requests, 0, 12) as $request): ?>
        <tr>
          <td><a class="row-link" href="<?= $e($url('/demandes/' . $request->id)) ?>"><?= $e($request->type->shortLabel()) ?></a></td>
          <td><?= $e(ucfirst($request->period())) ?></td>
          <td class="num"><?= $e($request->days) ?></td>
          <td>
            <?php if (isset($pipelines[$request->id])): ?><?= $view->partial('partials/pipeline', ['steps' => $pipelines[$request->id], 'size' => 'mini']) ?><?php endif; ?>
            <?php if ($request->status === Status::EnAttente && $request->stage !== null): ?><span class="stage-text"><?= $e(ucfirst($request->stage->stageLabel())) ?></span><?php endif; ?>
          </td>
          <td><?= $view->partial('partials/status', ['status' => $request->status]) ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
    </div>
    <?php endif; ?>
  </section>

  <section class="panel new-request" id="nouvelle-demande" aria-labelledby="new-title" data-open="<?= $openForm ? '1' : '0' ?>">
    <h2 id="new-title">Nouvelle demande</h2>
    <div class="new-request-body">
      <form method="post" action="<?= $e($url('/demandes')) ?>" class="request-form" data-request-form novalidate>
        <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
        <div class="field">
          <label for="type">Type de congé</label>
          <select id="type" name="type" data-type-select>
            <?php foreach ($types as $type): ?>
            <option value="<?= $e($type->value) ?>"<?= $prefill['type'] === $type->value ? ' selected' : '' ?>><?= $e($type->label()) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="field" data-show-for="evenement_familial">
          <label for="evenement">Événement</label>
          <select id="evenement" name="evenement">
            <option value="">Choisir l'événement</option>
            <?php foreach ($familyEvents as $key => $event): ?>
            <option value="<?= $e($key) ?>"<?= $prefill['evenement'] === $key ? ' selected' : '' ?>><?= $e($event['label'] . ' (' . Dates::plural($event['days'], 'jour') . ')') ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="field" data-show-for="naissance">
          <label for="date_evenement">Date de naissance</label>
          <input id="date_evenement" name="date_evenement" type="date" value="<?= $e($prefill['date_evenement']) ?>">
        </div>
        <div class="field-row">
          <div class="field">
            <label for="debut">Premier jour d'absence</label>
            <input id="debut" name="debut" type="date" required value="<?= $e($prefill['debut']) ?>">
          </div>
          <div class="field" data-hide-for="maternite">
            <label for="fin">Dernier jour d'absence</label>
            <input id="fin" name="fin" type="date" value="<?= $e($prefill['fin']) ?>">
          </div>
        </div>
        <p class="field-hint" data-show-for="maternite">La fin du congé de maternité est calculée : 14 semaines à partir du premier jour.</p>
        <div class="field">
          <label for="motif" data-motif-label>Motif <span class="optional">(facultatif)</span></label>
          <textarea id="motif" name="motif" rows="2" maxlength="500"><?= $e($prefill['motif']) ?></textarea>
        </div>
        <div class="field field-check" data-show-for="maladie">
          <input id="certificat" name="certificat" type="checkbox" value="1"<?= $prefill['certificat'] ? ' checked' : '' ?>>
          <label for="certificat">Certificat médical remis aux RH</label>
        </div>
        <button type="submit" class="button button-primary">Envoyer la demande</button>
      </form>
      <aside class="preview" data-preview aria-live="polite" aria-labelledby="preview-title">
        <h3 id="preview-title">Aperçu</h3>
        <div data-preview-body>
          <p class="preview-empty">Choisissez les dates : le nombre de jours décomptés, les jours fériés exclus et votre solde après la demande s'affichent ici.</p>
        </div>
        <?php if ($circuit !== []): ?>
        <div class="preview-circuit" data-preview-circuit>
          <h4>Circuit de validation</h4>
          <ol class="circuit-list">
            <?php foreach ($circuit as $level): ?>
            <li><strong><?= $e(ucfirst($level['role']->stageLabel())) ?></strong> <span><?= $e($level['names'] === [] ? 'poste vacant' : implode(' ou ', $level['names'])) ?></span></li>
            <?php endforeach; ?>
          </ol>
        </div>
        <?php endif; ?>
      </aside>
    </div>
  </section>

  <section class="panel ledger" id="releve" aria-labelledby="ledger-title">
    <h2 id="ledger-title">Relevé de solde</h2>
    <p class="section-note">Chaque mouvement est une ligne : le solde est la somme du relevé. Une approbation débite, une annulation avant le départ recrédite.</p>
    <?php if ($ledger === []): ?>
      <p class="empty">Aucun mouvement.</p>
    <?php else: ?>
    <?php
      $running = ['annuel' => $annual['balance'], 'recuperation' => $recovery['balance']];
    ?>
    <div class="table-wrap">
    <table class="table">
      <thead><tr><th scope="col">Date</th><th scope="col">Opération</th><th scope="col">Compteur</th><th scope="col" class="num">Jours</th><th scope="col" class="num">Solde après</th></tr></thead>
      <tbody>
      <?php foreach ($ledger as $line):
          $kind = (string) $line['kind'];
          $after = $running[$kind] ?? 0.0;
          $running[$kind] = $after - (float) $line['days'];
          $value = (float) $line['days'];
      ?>
        <tr>
          <td><?= $e(Dates::short(Dates::fromDb((string) $line['created_at']))) ?></td>
          <td><?php if ($line['request_id'] !== null): ?><a href="<?= $e($url('/demandes/' . $line['request_id'])) ?>"><?= $e($line['label']) ?></a><?php else: ?><?= $e($line['label']) ?><?php endif; ?></td>
          <td><?= $e($kind === 'annuel' ? 'Annuel' : 'Récupération') ?></td>
          <td class="num <?= $value < 0 ? 'is-debit' : 'is-credit' ?>"><?= $e(($value > 0 ? '+' : ($value < 0 ? '−' : '')) . Dates::number(abs($value))) ?></td>
          <td class="num"><?= $e(Dates::number($after)) ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
    </div>
    <?php endif; ?>
  </section>
</div>
