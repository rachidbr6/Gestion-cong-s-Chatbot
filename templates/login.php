<?php
/**
 * @var list<array{email: string, role: string}> $accounts
 * @var string $demoPassword
 * @var string $email
 * @var string|null $error
 */
?>
<div class="login">
  <section class="login-intro" aria-labelledby="login-product">
    <div class="brand brand-large">
      <svg class="brand-mark" viewBox="0 0 32 32" aria-hidden="true"><path d="M16 3c4.6 6 8 10.4 8 15a8 8 0 0 1-16 0c0-4.6 3.4-9 8-15z"/><path class="brand-mark-line" d="M2 25h28"/></svg>
      <span class="brand-text"><span class="brand-name" id="login-product">Congés</span><span class="brand-org">RAMSA</span></span>
    </div>
    <p class="login-lede">Déposer une demande, suivre sa validation et connaître son solde, sans formulaire papier.</p>
    <ol class="pipeline pipeline-large pipeline-intro" aria-label="Exemple de circuit de validation">
      <li class="step is-done"><span class="node" aria-hidden="true"></span><span class="step-label">Dépôt</span><span class="step-state">Le 2 déc.</span></li>
      <li class="step is-done"><span class="node" aria-hidden="true"></span><span class="step-label">Chef de service</span><span class="step-state">Le 3 déc.</span></li>
      <li class="step is-current"><span class="node" aria-hidden="true"></span><span class="step-label">Chef de département</span><span class="step-state">En cours</span></li>
      <li class="step is-todo"><span class="node" aria-hidden="true"></span><span class="step-label">Ressources humaines</span><span class="step-state">À venir</span></li>
    </ol>
    <p class="login-foot">Chaque niveau valide ou rejette avec un motif ; la validation finale débite le solde.</p>
  </section>
  <section class="login-panel" aria-labelledby="login-title">
    <h1 id="login-title">Connexion</h1>
    <?php if ($error !== null): ?><div class="notice notice-error" role="alert"><?= $e($error) ?></div><?php endif; ?>
    <form method="post" action="<?= $e($url('/connexion')) ?>" class="form-stack" data-login-form>
      <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
      <div class="field">
        <label for="email">E-mail professionnel</label>
        <input id="email" name="email" type="email" autocomplete="username" required value="<?= $e($email) ?>">
      </div>
      <div class="field">
        <label for="mot_de_passe">Mot de passe</label>
        <input id="mot_de_passe" name="mot_de_passe" type="password" autocomplete="current-password" required>
      </div>
      <button type="submit" class="button button-primary button-wide">Se connecter</button>
    </form>
    <?php if ($accounts !== []): ?>
    <div class="demo-accounts">
      <h2>Comptes de démonstration</h2>
      <p>Mot de passe commun : <strong><?= $e($demoPassword) ?></strong>. Choisissez un profil pour remplir le formulaire.</p>
      <ul>
        <?php foreach ($accounts as $account): ?>
        <li><button type="button" class="demo-account" data-email="<?= $e($account['email']) ?>" data-password="<?= $e($demoPassword) ?>"><span><?= $e($account['role']) ?></span><span class="demo-email"><?= $e($account['email']) ?></span></button></li>
        <?php endforeach; ?>
      </ul>
    </div>
    <?php endif; ?>
  </section>
</div>
