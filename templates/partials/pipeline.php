<?php

use Conges\Support\Dates;

/**
 * Circuit de validation.
 *
 * @var list<array{label: string, who: string, state: string, at: ?string, comment: ?string}> $steps
 * @var string $size large|mini
 */
$stateText = [
    'done' => 'fait',
    'current' => 'en cours',
    'todo' => 'à venir',
    'rejected' => 'rejeté',
    'skipped' => 'niveau sauté',
    'cancelled' => 'annulé',
    'void' => 'sans objet',
];
?>
<ol class="pipeline pipeline-<?= $e($size) ?>" aria-label="Circuit de validation">
  <?php foreach ($steps as $step): ?>
  <li class="step is-<?= $e($step['state']) ?>">
    <span class="node" aria-hidden="true"></span>
    <?php if ($size === 'large'): ?>
      <span class="step-label"><?= $e($step['label']) ?></span>
      <?php if ($step['who'] !== ''): ?><span class="step-who"><?= $e($step['who']) ?></span><?php endif; ?>
      <span class="step-state"><?php
        if ($step['at'] !== null) {
            echo $e(($step['state'] === 'rejected' ? 'Rejeté le ' : ($step['state'] === 'cancelled' ? 'Annulé le ' : 'Le ')) . Dates::short(Dates::fromDb($step['at'])));
        } else {
            echo $e(ucfirst($stateText[$step['state']] ?? ''));
        }
      ?></span>
      <?php if ($step['comment'] !== null && $step['state'] !== 'skipped'): ?><q class="step-comment"><?= $e($step['comment']) ?></q><?php endif; ?>
    <?php else: ?>
      <span class="visually-hidden"><?= $e($step['label'] . ' : ' . ($stateText[$step['state']] ?? '')) ?></span>
    <?php endif; ?>
  </li>
  <?php endforeach; ?>
</ol>
