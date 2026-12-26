<?php

use Conges\Repository\AuditLog;
use Conges\Support\Dates;

/**
 * @var list<array{request: Conges\Domain\LeaveRequest, requester: Conges\Domain\User, service: string, coverage: array<string, mixed>, warnings: list<string>, arrivedAt: DateTimeImmutable, balance: array{balance: float, engaged: float, available: float}|null}> $items
 * @var list<array<string, mixed>> $recent
 * @var DateTimeImmutable $now
 */
?>
<div class="approvals">
  <section aria-labelledby="queue-title">
    <div class="section-head">
      <h2 id="queue-title">À décider</h2>
      <p class="section-note"><?= $e($items === [] ? 'Aucune demande n\'attend votre décision.' : Dates::plural(count($items), 'demande attend', 'demandes attendent') . ' votre décision, les plus proches du départ en premier.') ?></p>
    </div>
    <?php if ($items !== []): ?>
    <ul class="queue">
      <?php foreach ($items as $item):
          $r = $item['request'];
          $waiting = Dates::diffDays($item['arrivedAt'], $now);
          $lead = Dates::diffDays($now, $r->start);
      ?>
      <li class="queue-item<?= $item['coverage']['alert'] ? ' has-alert' : '' ?>">
        <div class="queue-main">
          <h3><a href="<?= $e($url('/demandes/' . $r->id)) ?>"><?= $e($item['requester']->fullName()) ?></a> <span class="queue-service"><?= $e($item['service']) ?></span></h3>
          <p class="queue-what"><?= $e($r->type->label() . ' ' . $r->period() . ', ' . ($r->type->countsCalendarDays() ? Dates::plural($r->days, 'jour calendaire', 'jours calendaires') : Dates::plural($r->days, 'jour ouvré', 'jours ouvrés'))) ?></p>
          <p class="queue-meta">
            Reçue <?= $e($waiting <= 0 ? 'aujourd\'hui' : ($waiting === 1 ? 'hier' : 'il y a ' . $waiting . ' jours')) ?>, départ <?= $e($lead <= 0 ? 'déjà commencé' : ($lead === 1 ? 'demain' : 'dans ' . $lead . ' jours')) ?>.
            <?php if ($item['balance'] !== null): ?>Solde après approbation : <?= $e(Dates::plural($item['balance']['available'], 'jour')) ?>.<?php endif; ?>
          </p>
          <?php if ($item['coverage']['alert'] && $item['coverage']['day'] !== null): ?>
          <p class="queue-flag flag-alert">Effectif réduit le <?= $e(Dates::long($item['coverage']['day'])) ?> : <?= $e($item['coverage']['present']) ?> présents sur <?= $e($item['coverage']['team']) ?>.</p>
          <?php endif; ?>
          <?php foreach ($item['warnings'] as $warning): ?><p class="queue-flag"><?= $e($warning) ?></p><?php endforeach; ?>
        </div>
        <form class="queue-decision" method="post" action="<?= $e($url('/demandes/' . $r->id . '/decision')) ?>">
          <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
          <label class="visually-hidden" for="c<?= $e($r->id) ?>">Commentaire</label>
          <input id="c<?= $e($r->id) ?>" name="commentaire" type="text" maxlength="500" placeholder="Commentaire, obligatoire pour un rejet">
          <div class="button-row">
            <button type="submit" name="decision" value="valider" class="button button-primary">Valider</button>
            <button type="submit" name="decision" value="rejeter" class="button button-danger">Rejeter</button>
          </div>
        </form>
      </li>
      <?php endforeach; ?>
    </ul>
    <?php endif; ?>
  </section>

  <?php if ($recent !== []): ?>
  <section class="panel" aria-labelledby="recent-title">
    <h2 id="recent-title">Vos dernières décisions</h2>
    <div class="table-wrap">
    <table class="table">
      <thead><tr><th scope="col">Date</th><th scope="col">Décision</th><th scope="col">Agent</th><th scope="col">Commentaire</th></tr></thead>
      <tbody>
        <?php foreach ($recent as $row): ?>
        <tr>
          <td><?= $e(Dates::short(Dates::fromDb((string) $row['created_at']))) ?></td>
          <td><a href="<?= $e($url('/demandes/' . $row['request_id'])) ?>"><?= $e(AuditLog::LABELS[$row['action']] ?? $row['action']) ?></a></td>
          <td><?= $e(trim(((string) $row['target_first_name']) . ' ' . ((string) $row['target_last_name']))) ?></td>
          <td><?= $e($row['comment'] ?? '') ?></td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
    </div>
  </section>
  <?php endif; ?>
</div>
