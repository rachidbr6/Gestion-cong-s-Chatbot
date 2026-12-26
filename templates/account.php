<?php /** @var Conges\Domain\User $user @var string $serviceName @var int $minLength */ ?>
<div class="request-grid">
  <section class="panel" aria-labelledby="me-title">
    <h2 id="me-title">Mes informations</h2>
    <dl class="facts">
      <div><dt>Nom</dt><dd><?= $e($user->fullName()) ?></dd></div>
      <div><dt>E-mail</dt><dd><?= $e($user->email) ?></dd></div>
      <div><dt>Rôle</dt><dd><?= $e($user->role->label()) ?></dd></div>
      <div><dt>Service</dt><dd><?= $e($serviceName) ?></dd></div>
      <div><dt>Contrat</dt><dd><?= $e($user->contract->label()) ?></dd></div>
    </dl>
    <p class="section-note">Une information à corriger ? Les RH mettent à jour votre fiche.</p>
  </section>
  <section class="panel" aria-labelledby="pwd-title">
    <h2 id="pwd-title">Changer mon mot de passe</h2>
    <form method="post" action="<?= $e($url('/mon-compte/mot-de-passe')) ?>" class="form-stack">
      <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
      <div class="field"><label for="actuel">Mot de passe actuel</label><input id="actuel" name="actuel" type="password" autocomplete="current-password" required></div>
      <div class="field"><label for="nouveau">Nouveau mot de passe <span class="optional">(<?= $e($minLength) ?> caractères au moins)</span></label><input id="nouveau" name="nouveau" type="password" autocomplete="new-password" minlength="<?= $e($minLength) ?>" required></div>
      <div class="field"><label for="confirmation">Confirmation</label><input id="confirmation" name="confirmation" type="password" autocomplete="new-password" required></div>
      <button type="submit" class="button button-primary">Changer le mot de passe</button>
    </form>
  </section>
</div>
