<?php

use Conges\Support\Dates;

/**
 * @var int $year
 * @var list<int> $years
 * @var array<string, Conges\Calendar\Holiday> $holidays
 * @var bool $religiousMissing
 * @var int $knownCount
 */
?>
<div class="holidays-page">
  <nav class="year-tabs" aria-label="Années">
    <?php foreach ($years as $y): ?><a href="<?= $e($url('/rh/jours-feries?annee=' . $y)) ?>" class="year-tab<?= $y === $year ? ' is-active' : '' ?>"<?= $y === $year ? ' aria-current="page"' : '' ?>><?= $e($y) ?></a><?php endforeach; ?>
  </nav>
  <?php if ($religiousMissing): ?>
  <div class="notice notice-info">
    <p>Les fêtes religieuses de <?= $e($year) ?> ne sont pas saisies : les décomptes de jours ouvrés les comptent comme travaillées.</p>
    <?php if ($knownCount > 0): ?>
    <form method="post" action="<?= $e($url('/rh/jours-feries')) ?>">
      <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
      <input type="hidden" name="preremplir" value="<?= $e($year) ?>">
      <button type="submit" class="button">Saisir les <?= $e($knownCount) ?> dates prévisionnelles de <?= $e($year) ?></button>
    </form>
    <?php endif; ?>
  </div>
  <?php endif; ?>
  <div class="request-grid">
    <section class="panel" aria-labelledby="list-title">
      <h2 id="list-title">Jours fériés <?= $e($year) ?></h2>
      <div class="table-wrap">
      <table class="table">
        <thead><tr><th scope="col">Date</th><th scope="col">Fête</th><th scope="col">Origine</th><th scope="col"><span class="visually-hidden">Actions</span></th></tr></thead>
        <tbody>
          <?php foreach ($holidays as $h): ?>
          <tr>
            <td><?= $e(ucfirst(Dates::long($h->date))) ?></td>
            <td><?= $e($h->label) ?><?php if (!$h->confirmed): ?> <span class="status status-en_attente">Prévisionnel</span><?php endif; ?></td>
            <td><?= $e($h->kind === 'civil' ? 'Date fixe' : 'Saisie RH') ?></td>
            <td class="row-actions">
              <?php if ($h->kind !== 'civil'): ?>
                <?php if (!$h->confirmed): ?>
                <form method="post" action="<?= $e($url('/rh/jours-feries/' . Dates::iso($h->date) . '/confirmer')) ?>"><input type="hidden" name="_csrf" value="<?= $e($csrf) ?>"><button type="submit" class="link-button">Confirmer</button></form>
                <?php endif; ?>
                <form method="post" action="<?= $e($url('/rh/jours-feries/' . Dates::iso($h->date) . '/supprimer')) ?>" data-confirm="Supprimer ce jour férié ?"><input type="hidden" name="_csrf" value="<?= $e($csrf) ?>"><button type="submit" class="link-button link-danger">Supprimer</button></form>
              <?php endif; ?>
            </td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
      </div>
    </section>
    <section class="panel" aria-labelledby="add-title">
      <h2 id="add-title">Ajouter ou corriger une date</h2>
      <p class="section-note">Les fêtes religieuses dépendent de l'observation du croissant lunaire. Saisissez la date annoncée ; une date déjà saisie est remplacée.</p>
      <form method="post" action="<?= $e($url('/rh/jours-feries')) ?>" class="form-stack">
        <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
        <div class="field"><label for="date">Date</label><input id="date" name="date" type="date" required value="<?= $e(is_string($old['date'] ?? null) ? $old['date'] : '') ?>"></div>
        <div class="field"><label for="libelle">Fête</label><input id="libelle" name="libelle" required maxlength="120" placeholder="Aïd Al Fitr" value="<?= $e(is_string($old['libelle'] ?? null) ? $old['libelle'] : '') ?>"></div>
        <div class="field field-check"><input id="confirme" name="confirme" type="checkbox" value="1" checked><label for="confirme">Date confirmée officiellement</label></div>
        <button type="submit" class="button button-primary">Enregistrer</button>
      </form>
    </section>
  </div>
</div>
