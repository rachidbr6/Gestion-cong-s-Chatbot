<?php

use Conges\Support\Dates;

/**
 * @var list<array{user: Conges\Domain\User, annual: array{balance: float, engaged: float, available: float}, service: string}> $rows
 * @var list<Conges\Domain\Service> $services
 * @var list<Conges\Domain\Department> $departments
 * @var int $serviceFilter
 * @var list<Conges\Domain\Role> $roles
 * @var list<Conges\Domain\Contract> $contracts
 * @var int $activeCount
 * @var array<int, int> $openYears
 */
$o = static fn (string $key): string => is_string($old[$key] ?? null) ? $old[$key] : '';
?>
<div class="staff-page">
  <section class="panel open-year" aria-labelledby="open-title">
    <h2 id="open-title">Droits annuels</h2>
    <div class="open-year-rows">
      <?php foreach ($openYears as $year => $count): ?>
      <form method="post" action="<?= $e($url('/rh/ouverture-annee')) ?>" class="open-year-row" data-confirm="Créditer les droits <?= $e($year) ?> aux agents qui ne les ont pas encore ?">
        <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
        <input type="hidden" name="annee" value="<?= $e($year) ?>">
        <p><strong><?= $e($year) ?></strong> : <?= $e($count >= $activeCount ? 'droits crédités à tous les agents actifs' : sprintf('%d agents crédités sur %d actifs', $count, $activeCount)) ?>.</p>
        <?php if ($count < $activeCount): ?><button type="submit" class="button">Créditer les droits <?= $e($year) ?></button><?php endif; ?>
      </form>
      <?php endforeach; ?>
    </div>
    <p class="section-note">Chaque agent reçoit une ligne « Droits AAAA » à son relevé, une seule fois par année : relancer l'opération ne crédite que les agents oubliés.</p>
  </section>

  <section class="panel" aria-labelledby="staff-title">
    <div class="section-head">
      <h2 id="staff-title">Agents</h2>
      <form method="get" action="<?= $e($url('/rh/personnel')) ?>" class="inline-filter" data-autosubmit>
        <label for="service-filter">Service</label>
        <select id="service-filter" name="service">
          <option value="0">Tous</option>
          <?php foreach ($services as $s): ?><option value="<?= $e($s->id) ?>"<?= $serviceFilter === $s->id ? ' selected' : '' ?>><?= $e($s->name) ?></option><?php endforeach; ?>
        </select>
        <button type="submit" class="button button-quiet js-hide">Filtrer</button>
      </form>
    </div>
    <div class="table-wrap">
    <table class="table">
      <thead><tr><th scope="col">Agent</th><th scope="col">Service</th><th scope="col">Rôle</th><th scope="col">Contrat</th><th scope="col">Embauche</th><th scope="col" class="num">Disponible</th><th scope="col" class="num">Réservé</th></tr></thead>
      <tbody>
        <?php foreach ($rows as $row): $u = $row['user']; ?>
        <tr<?= $u->active ? '' : ' class="is-inactive"' ?>>
          <td><a class="row-link" href="<?= $e($url('/rh/personnel/' . $u->id)) ?>"><?= $e($u->fullName()) ?></a><?php if (!$u->active): ?> <span class="status status-annulee">Inactif</span><?php endif; ?></td>
          <td><?= $e($row['service']) ?></td>
          <td><?= $e($u->role->label()) ?></td>
          <td><?= $e($u->contract->label()) ?></td>
          <td><?= $e(Dates::short($u->hiredOn)) ?></td>
          <td class="num"><?= $e(Dates::number($row['annual']['available'])) ?></td>
          <td class="num"><?= $e(Dates::number($row['annual']['engaged'])) ?></td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
    </div>
  </section>

  <section class="panel" id="ajout" aria-labelledby="add-title">
    <h2 id="add-title">Ajouter un agent</h2>
    <p class="section-note">Les droits de l'année sont crédités au prorata des mois restants. Transmettez le mot de passe provisoire à l'agent : il le remplace depuis « Mon compte ».</p>
    <form method="post" action="<?= $e($url('/rh/personnel')) ?>" class="form-grid">
      <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
      <div class="field"><label for="prenom">Prénom</label><input id="prenom" name="prenom" required value="<?= $e($o('prenom')) ?>"></div>
      <div class="field"><label for="nom">Nom</label><input id="nom" name="nom" required value="<?= $e($o('nom')) ?>"></div>
      <div class="field"><label for="email">E-mail</label><input id="email" name="email" type="email" required value="<?= $e($o('email')) ?>"></div>
      <div class="field"><label for="embauche">Date d'embauche</label><input id="embauche" name="embauche" type="date" required value="<?= $e($o('embauche')) ?>"></div>
      <div class="field"><label for="role">Rôle</label><select id="role" name="role"><?php foreach ($roles as $r): ?><option value="<?= $e($r->value) ?>"<?= $o('role') === $r->value ? ' selected' : '' ?>><?= $e($r->label()) ?></option><?php endforeach; ?></select></div>
      <div class="field"><label for="contrat">Contrat</label><select id="contrat" name="contrat"><?php foreach ($contracts as $k): ?><option value="<?= $e($k->value) ?>"<?= $o('contrat') === $k->value ? ' selected' : '' ?>><?= $e($k->label()) ?></option><?php endforeach; ?></select></div>
      <div class="field"><label for="service">Service</label><select id="service" name="service"><option value="">Aucun (direction)</option><?php foreach ($services as $s): ?><option value="<?= $e($s->id) ?>"<?= $o('service') === (string) $s->id ? ' selected' : '' ?>><?= $e($s->name) ?></option><?php endforeach; ?></select></div>
      <div class="field"><label for="departement">Département dirigé <span class="optional">(chef de département)</span></label><select id="departement" name="departement"><option value="">Aucun</option><?php foreach ($departments as $d): ?><option value="<?= $e($d->id) ?>"<?= $o('departement') === (string) $d->id ? ' selected' : '' ?>><?= $e($d->name) ?></option><?php endforeach; ?></select></div>
      <div class="field"><label for="mot_de_passe">Mot de passe provisoire</label><input id="mot_de_passe" name="mot_de_passe" type="password" minlength="10" autocomplete="new-password" required></div>
      <div class="form-actions"><button type="submit" class="button button-primary">Créer l'agent</button></div>
    </form>
  </section>
</div>
