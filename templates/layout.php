<?php

use Conges\Domain\Role;
use Conges\Support\Dates;

/** @var Conges\Domain\User $user */
$nav = [
    ['dashboard', '/tableau-de-bord', 'Tableau de bord', true, 0],
    ['validations', '/validations', 'Validations', $user->role->isApprover(), $queueCount],
    ['calendrier', '/calendrier', "Calendrier d'équipe", true, 0],
    ['statistiques', '/rh/statistiques', 'Statistiques', $user->role === Role::Rh || $user->role === Role::Directeur, 0],
    ['personnel', '/rh/personnel', 'Personnel', $user->role === Role::Rh, 0],
    ['jours-feries', '/rh/jours-feries', 'Jours fériés', $user->role === Role::Rh, 0],
    ['journal', '/rh/journal', 'Journal', $user->role === Role::Rh || $user->role === Role::Directeur, 0],
];
?><!doctype html>
<html lang="fr">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= $e($title) ?> | <?= $e($appName) ?></title>
<link rel="preload" href="<?= $e($asset('fonts/atkinson-next-latin.woff2')) ?>" as="font" type="font/woff2" crossorigin>
<link rel="stylesheet" href="<?= $e($asset('app.css')) ?>">
<link rel="icon" href="<?= $e($asset('favicon.svg')) ?>" type="image/svg+xml">
<script src="<?= $e($asset('app.js')) ?>" defer></script>
</head>
<body data-csrf="<?= $e($csrf) ?>" data-base="<?= $e($url('')) ?>">
<a class="skip-link" href="#contenu">Aller au contenu</a>
<div class="shell">
  <nav class="rail" id="rail" aria-label="Navigation principale">
    <button type="button" class="rail-close" aria-label="Fermer le menu" data-close-menu><svg viewBox="0 0 20 20" aria-hidden="true"><path d="M5 5l10 10M15 5L5 15"/></svg></button>
    <a class="brand" href="<?= $e($url('/tableau-de-bord')) ?>">
      <svg class="brand-mark" viewBox="0 0 32 32" aria-hidden="true"><path d="M16 3c4.6 6 8 10.4 8 15a8 8 0 0 1-16 0c0-4.6 3.4-9 8-15z"/><path class="brand-mark-line" d="M2 25h28"/></svg>
      <span class="brand-text"><span class="brand-name">Congés</span><span class="brand-org">RAMSA</span></span>
    </a>
    <ul class="nav">
      <?php foreach ($nav as [$key, $href, $label, $visible, $count]): if (!$visible) { continue; } ?>
      <li><a href="<?= $e($url($href)) ?>" class="nav-link<?= $active === $key ? ' is-active' : '' ?>"<?= $active === $key ? ' aria-current="page"' : '' ?>><?= $e($label) ?><?php if ($count > 0): ?> <span class="nav-count" aria-label="<?= $e(Dates::plural($count, 'demande') . ' à traiter') ?>"><?= $e($count) ?></span><?php endif; ?></a></li>
      <?php endforeach; ?>
    </ul>
    <div class="rail-foot">
      <div class="me">
        <span class="avatar" aria-hidden="true"><?= $e($user->initials()) ?></span>
        <span class="me-text"><strong><?= $e($user->fullName()) ?></strong><span><?= $e($user->role->label()) ?></span></span>
      </div>
      <a class="rail-account<?= $active === 'compte' ? ' is-active' : '' ?>" href="<?= $e($url('/mon-compte')) ?>">Mon compte</a>
      <form method="post" action="<?= $e($url('/deconnexion')) ?>">
        <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
        <button type="submit" class="rail-logout">Se déconnecter</button>
      </form>
    </div>
  </nav>
  <div class="main-col">
    <header class="topbar">
      <button type="button" class="button button-quiet menu-toggle" aria-controls="rail" aria-expanded="false"><svg class="menu-icon" viewBox="0 0 20 20" aria-hidden="true"><path d="M3 5.5h14M3 10h14M3 14.5h14"/></svg>Menu</button>
      <h1 class="page-title"><?= $e($title) ?></h1>
      <div class="topbar-actions">
        <a class="button button-primary" href="<?= $e($url('/tableau-de-bord#nouvelle-demande')) ?>" data-new-request>Nouvelle demande</a>
        <div class="popover-anchor">
          <button type="button" class="button button-quiet" aria-expanded="false" aria-controls="notifications" data-toggle="notifications">
            Notifications<?php if ($unread > 0): ?> <span class="count-pill"><?= $e($unread) ?></span><?php endif; ?>
          </button>
          <section class="popover" id="notifications" hidden aria-label="Notifications">
            <?php if ($notifications === []): ?>
              <p class="popover-empty">Aucune notification pour le moment.</p>
            <?php else: ?>
              <ul class="notif-list">
                <?php foreach ($notifications as $n): ?>
                <li class="<?= $n['read_at'] === null ? 'is-unread' : '' ?>">
                  <?php if ($n['request_id'] !== null): ?><a href="<?= $e($url('/demandes/' . $n['request_id'])) ?>"><?= $e($n['message']) ?></a><?php else: ?><?= $e($n['message']) ?><?php endif; ?>
                  <time datetime="<?= $e($n['created_at']) ?>"><?= $e(Dates::relative(Dates::fromDb((string) $n['created_at']), $today->setTime(23, 59))) ?></time>
                </li>
                <?php endforeach; ?>
              </ul>
              <?php if ($unread > 0): ?>
              <form method="post" action="<?= $e($url('/notifications/lues')) ?>" class="popover-foot" data-mark-read>
                <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
                <button type="submit" class="link-button">Tout marquer comme lu</button>
              </form>
              <?php endif; ?>
            <?php endif; ?>
          </section>
        </div>
        <button type="button" class="button button-assistant" aria-expanded="false" aria-controls="assistant" data-toggle-assistant>Assistant</button>
      </div>
    </header>
    <?php if ($demo): ?><p class="demo-note">Démonstration : les personnes, services et demandes sont fictifs.</p><?php endif; ?>
    <main id="contenu" class="content" tabindex="-1">
      <?php if (is_string($success)): ?><div class="notice notice-success" role="status"><?= $e($success) ?></div><?php endif; ?>
      <?php if ($errors !== []): ?>
      <div class="notice notice-error" role="alert">
        <?php if (count($errors) === 1): ?><?= $e($errors[0]) ?><?php else: ?><ul><?php foreach ($errors as $error): ?><li><?= $e($error) ?></li><?php endforeach; ?></ul><?php endif; ?>
      </div>
      <?php endif; ?>
      <?= $content ?>
    </main>
  </div>
</div>
<?= $view->partial('partials/assistant', ['user' => $user]) ?>
</body>
</html>
