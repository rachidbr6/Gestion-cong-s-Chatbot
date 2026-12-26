<?php /** @var int $status @var string $message */ ?>
<section class="panel error-panel">
  <h2><?= $e(match ($status) { 403 => 'Accès réservé', 404 => 'Page introuvable', 419 => 'Page expirée', 422 => 'Action impossible', default => 'Erreur' }) ?></h2>
  <p><?= $e($message) ?></p>
  <p><a class="button" href="<?= $e($url('/tableau-de-bord')) ?>">Retour au tableau de bord</a></p>
</section>
