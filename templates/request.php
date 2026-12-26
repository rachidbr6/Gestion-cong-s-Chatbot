<?php

use Conges\Domain\LeaveType;
use Conges\Domain\Status;
use Conges\Repository\AuditLog;
use Conges\Support\Dates;

/**
 * @var Conges\Domain\LeaveRequest $request
 * @var Conges\Domain\User $requester
 * @var Conges\Domain\User $user
 * @var list<array<string, mixed>> $history
 * @var list<array<string, mixed>> $steps
 * @var bool $canAct
 * @var bool $canCancel
 * @var array{team: int, absent: int, present: int, day: ?DateTimeImmutable, names: list<string>, alert: bool}|null $coverage
 * @var array{working: int, calendar: int, weekend: int, holidays: list<Conges\Calendar\Holiday>} $breakdown
 * @var array{balance: float, engaged: float, available: float}|null $balance
 * @var array<string, array{label: string, days: int}> $familyEvents
 */
$own = $request->userId === $user->id;
?>
<article class="request-page">
  <header class="request-head">
    <div>
      <h2><?= $e($request->type->label() . ' ' . $request->period()) ?></h2>
      <p class="request-sub">
        <?= $e($own ? 'Votre demande' : $requester->fullName() . ', service ' . $serviceName) ?>,
        déposée le <?= $e(Dates::dayMonthYear($request->createdAt)) ?> (n° <?= $e($request->id) ?>).
      </p>
    </div>
    <?= $view->partial('partials/status', ['status' => $request->status]) ?>
  </header>

  <section class="panel pipeline-panel" aria-label="Circuit de validation">
    <?= $view->partial('partials/pipeline', ['steps' => $steps, 'size' => 'large']) ?>
  </section>

  <div class="request-grid">
    <section class="panel" aria-labelledby="details-title">
      <h3 id="details-title">Détails</h3>
      <dl class="facts">
        <div><dt>Jours décomptés</dt><dd><?= $e($request->type->countsCalendarDays()
            ? Dates::plural($request->days, 'jour calendaire', 'jours calendaires')
            : Dates::plural($request->days, 'jour ouvré', 'jours ouvrés') . ' sur ' . Dates::plural($breakdown['calendar'], 'jour', 'jours')) ?></dd></div>
        <?php if (!$request->type->countsCalendarDays()): ?>
        <div><dt>Jours fériés exclus</dt><dd><?= $e($breakdown['holidays'] === [] ? 'aucun' : implode(', ', array_map(static fn ($h): string => $h->label . ' (' . Dates::dayMonth($h->date) . ($h->confirmed ? '' : ', prévisionnel') . ')', $breakdown['holidays']))) ?></dd></div>
        <?php endif; ?>
        <?php if ($request->subtype !== null): ?><div><dt>Événement</dt><dd><?= $e($familyEvents[$request->subtype]['label'] ?? $request->subtype) ?></dd></div><?php endif; ?>
        <?php if ($request->eventDate !== null): ?><div><dt>Date de l'événement</dt><dd><?= $e(Dates::dayMonthYear($request->eventDate)) ?></dd></div><?php endif; ?>
        <?php if ($request->type === LeaveType::Maladie): ?><div><dt>Certificat médical</dt><dd><?= $e($request->certificate ? 'remis aux RH' : 'non remis') ?></dd></div><?php endif; ?>
        <div><dt>Motif</dt><dd><?= $e($request->reason ?? 'non précisé') ?></dd></div>
        <?php if ($balance !== null): ?>
        <div><dt>Solde <?= $e($request->type->debits() === 'recuperation' ? 'de récupération' : 'annuel') ?></dt><dd><?php
            if ($request->status === Status::EnAttente) {
                echo $e(sprintf('%s aujourd\'hui, %s après approbation', Dates::plural($balance['available'] + $request->days, 'jour'), Dates::plural($balance['available'], 'jour')));
            } else {
                echo $e(Dates::plural($balance['available'], 'jour') . ' ' . Dates::agree($balance['available'], 'disponible', 'disponibles') . ' aujourd\'hui');
            }
        ?></dd></div>
        <?php else: ?>
        <div><dt>Solde</dt><dd>Ce congé ne réduit pas le solde annuel.</dd></div>
        <?php endif; ?>
      </dl>
      <?php if ($coverage !== null && $coverage['team'] > 0): ?>
      <div class="coverage<?= $coverage['alert'] ? ' is-alert' : '' ?>">
        <h4><?= $e($coverage['alert'] ? 'Effectif réduit pendant cette période' : 'Présence dans le service') ?></h4>
        <p><?php if ($coverage['day'] !== null): ?><?= $e(sprintf(
            'Au plus fort, le %s : %d agents présents sur %d si la demande est accordée.',
            Dates::long($coverage['day']),
            $coverage['present'],
            $coverage['team'],
        )) ?><?php endif; ?></p>
        <?php if ($coverage['names'] !== []): ?><p class="coverage-names">Déjà absents ce jour-là : <?= $e(implode(', ', $coverage['names'])) ?>.</p><?php endif; ?>
      </div>
      <?php endif; ?>
    </section>

    <div class="request-actions">
      <?php if ($canAct): ?>
      <section class="panel decision" id="decision" aria-labelledby="decision-title">
        <h3 id="decision-title">Votre décision</h3>
        <p class="section-note">Vous décidez au niveau <?= $e($request->stage?->stageLabel() ?? '') ?>.<?= $request->nextStage() === null ? ' Votre validation est la dernière' . ($request->type->debits() !== null ? ' et débite le solde.' : '.') : ' La demande passera ensuite au ' . $request->nextStage()->stageLabel() . '.' ?></p>
        <form method="post" action="<?= $e($url('/demandes/' . $request->id . '/decision')) ?>" class="form-stack">
          <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
          <input type="hidden" name="retour" value="demande">
          <div class="field">
            <label for="commentaire">Commentaire <span class="optional">(obligatoire pour un rejet)</span></label>
            <textarea id="commentaire" name="commentaire" rows="3" maxlength="500"><?= $e(is_string($old['commentaire'] ?? null) ? $old['commentaire'] : '') ?></textarea>
          </div>
          <div class="button-row">
            <button type="submit" name="decision" value="valider" class="button button-primary">Valider</button>
            <button type="submit" name="decision" value="rejeter" class="button button-danger">Rejeter</button>
          </div>
        </form>
      </section>
      <?php endif; ?>
      <?php if ($canCancel): ?>
      <section class="panel" aria-labelledby="cancel-title">
        <h3 id="cancel-title">Annuler la demande</h3>
        <p class="section-note"><?= $e($request->status === Status::Approuvee
            ? 'Le congé est approuvé : l\'annuler avant son début recrédite ' . Dates::plural($request->days, 'jour') . ($request->type->debits() !== null ? ' au relevé.' : '.')
            : 'La demande n\'a pas encore été décidée : l\'annuler la retire du circuit.') ?></p>
        <form method="post" action="<?= $e($url('/demandes/' . $request->id . '/annuler')) ?>" data-confirm="Annuler cette demande ?">
          <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
          <button type="submit" class="button button-danger-quiet">Annuler la demande</button>
        </form>
      </section>
      <?php endif; ?>
    </div>
  </div>

  <section class="panel" aria-labelledby="history-title">
    <h3 id="history-title">Historique</h3>
    <ol class="history">
      <?php foreach ($history as $event): ?>
      <li>
        <time datetime="<?= $e($event['created_at']) ?>"><?= $e(Dates::short(Dates::fromDb((string) $event['created_at'])) . ' ' . substr((string) $event['created_at'], 11, 5)) ?></time>
        <span class="history-what"><strong><?= $e(AuditLog::LABELS[$event['action']] ?? $event['action']) ?></strong><?php if ($event['first_name'] !== null): ?> par <?= $e($event['first_name'] . ' ' . $event['last_name']) ?><?php endif; ?></span>
        <?php if (is_string($event['comment']) && $event['comment'] !== ''): ?><q><?= $e($event['comment']) ?></q><?php endif; ?>
      </li>
      <?php endforeach; ?>
    </ol>
  </section>
</article>
