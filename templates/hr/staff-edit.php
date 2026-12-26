<?php

use Conges\Support\Dates;

/**
 * @var Conges\Domain\User $person
 * @var array{balance: float, engaged: float, available: float} $annual
 * @var array{balance: float, engaged: float, available: float} $recovery
 * @var list<array<string, mixed>> $ledger
 * @var list<Conges\Domain\LeaveRequest> $requests
 * @var list<Conges\Domain\Service> $services
 * @var list<Conges\Domain\Department> $departments
 * @var int|null $headedDepartment
 * @var list<Conges\Domain\Role> $roles
 * @var list<Conges\Domain\Contract> $contracts
 */
?>
<div class="staff-edit">
  <p><a class="text-link" href="<?= $e($url('/rh/personnel')) ?>">Retour à la liste du personnel</a></p>
  <div class="request-grid">
    <section class="panel" aria-labelledby="card-title">
      <h2 id="card-title">Fiche</h2>
      <form method="post" action="<?= $e($url('/rh/personnel/' . $person->id)) ?>" class="form-grid">
        <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
        <div class="field"><label for="prenom">Prénom</label><input id="prenom" name="prenom" required value="<?= $e($person->firstName) ?>"></div>
        <div class="field"><label for="nom">Nom</label><input id="nom" name="nom" required value="<?= $e($person->lastName) ?>"></div>
        <div class="field"><label for="email">E-mail</label><input id="email" name="email" type="email" required value="<?= $e($person->email) ?>"></div>
        <div class="field"><label for="embauche">Date d'embauche</label><input id="embauche" name="embauche" type="date" required value="<?= $e(Dates::iso($person->hiredOn)) ?>"></div>
        <div class="field"><label for="role">Rôle</label><select id="role" name="role"><?php foreach ($roles as $r): ?><option value="<?= $e($r->value) ?>"<?= $person->role === $r ? ' selected' : '' ?>><?= $e($r->label()) ?></option><?php endforeach; ?></select></div>
        <div class="field"><label for="contrat">Contrat</label><select id="contrat" name="contrat"><?php foreach ($contracts as $k): ?><option value="<?= $e($k->value) ?>"<?= $person->contract === $k ? ' selected' : '' ?>><?= $e($k->label()) ?></option><?php endforeach; ?></select></div>
        <div class="field"><label for="service">Service</label><select id="service" name="service"><option value="">Aucun (direction)</option><?php foreach ($services as $s): ?><option value="<?= $e($s->id) ?>"<?= $person->serviceId === $s->id ? ' selected' : '' ?>><?= $e($s->name) ?></option><?php endforeach; ?></select></div>
        <div class="field"><label for="departement">Département dirigé</label><select id="departement" name="departement"><option value="">Aucun</option><?php foreach ($departments as $d): ?><option value="<?= $e($d->id) ?>"<?= $headedDepartment === $d->id ? ' selected' : '' ?>><?= $e($d->name) ?></option><?php endforeach; ?></select></div>
        <div class="field field-check"><input id="actif" name="actif" type="checkbox" value="1"<?= $person->active ? ' checked' : '' ?>><label for="actif">Compte actif</label></div>
        <div class="form-actions"><button type="submit" class="button button-primary">Enregistrer la fiche</button></div>
      </form>
    </section>
    <section class="panel" id="releve" aria-labelledby="adjust-title">
      <h2 id="adjust-title">Solde</h2>
      <dl class="facts">
        <div><dt>Congé annuel disponible</dt><dd><?= $e(Dates::plural($annual['available'], 'jour')) ?> (<?= $e(Dates::number($annual['balance'])) ?> au relevé, <?= $e(Dates::number($annual['engaged'])) ?> réservés)</dd></div>
        <div><dt>Récupération disponible</dt><dd><?= $e(Dates::plural($recovery['available'], 'jour')) ?></dd></div>
      </dl>
      <h3>Ajouter une ligne au relevé</h3>
      <form method="post" action="<?= $e($url('/rh/personnel/' . $person->id . '/solde')) ?>" class="form-stack">
        <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
        <div class="field-row">
          <div class="field"><label for="compteur">Compteur</label><select id="compteur" name="compteur"><option value="annuel">Congé annuel</option><option value="recuperation">Récupération</option></select></div>
          <div class="field"><label for="jours">Jours <span class="optional">(négatif pour retirer)</span></label><input id="jours" name="jours" inputmode="decimal" required placeholder="1,5"></div>
        </div>
        <div class="field"><label for="motif">Motif, visible par l'agent</label><input id="motif" name="motif" required maxlength="160" placeholder="Permanence du 14 décembre"></div>
        <button type="submit" class="button">Ajouter au relevé</button>
      </form>
    </section>
  </div>
  <section class="panel" aria-labelledby="lines-title">
    <h2 id="lines-title">Relevé</h2>
    <div class="table-wrap">
    <table class="table table-compact">
      <thead><tr><th scope="col">Date</th><th scope="col">Opération</th><th scope="col">Compteur</th><th scope="col" class="num">Jours</th></tr></thead>
      <tbody>
        <?php foreach ($ledger as $line): $v = (float) $line['days']; ?>
        <tr><td><?= $e(Dates::short(Dates::fromDb((string) $line['created_at']))) ?></td><td><?= $e($line['label']) ?></td><td><?= $e($line['kind'] === 'annuel' ? 'Annuel' : 'Récupération') ?></td><td class="num <?= $v < 0 ? 'is-debit' : 'is-credit' ?>"><?= $e(($v > 0 ? '+' : ($v < 0 ? '−' : '')) . Dates::number(abs($v))) ?></td></tr>
        <?php endforeach; ?>
      </tbody>
    </table>
    </div>
  </section>
  <?php if ($requests !== []): ?>
  <section class="panel" aria-labelledby="req-title">
    <h2 id="req-title">Dernières demandes</h2>
    <div class="table-wrap">
    <table class="table table-compact">
      <thead><tr><th scope="col">Type</th><th scope="col">Période</th><th scope="col" class="num">Jours</th><th scope="col">Statut</th></tr></thead>
      <tbody><?php foreach ($requests as $r): ?><tr><td><a href="<?= $e($url('/demandes/' . $r->id)) ?>"><?= $e($r->type->shortLabel()) ?></a></td><td><?= $e(ucfirst($r->period())) ?></td><td class="num"><?= $e($r->days) ?></td><td><?= $view->partial('partials/status', ['status' => $r->status]) ?></td></tr><?php endforeach; ?></tbody>
    </table>
    </div>
  </section>
  <?php endif; ?>
</div>
