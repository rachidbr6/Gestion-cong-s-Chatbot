<?php

use Conges\Support\Dates;

/**
 * @var list<array<string, mixed>> $entries
 * @var array<string, string> $labels
 * @var string $action
 * @var int $page
 * @var int $pages
 * @var int $total
 */
$link = static fn (int $p): string => '/rh/journal?page=' . $p . ($action !== '' ? '&action=' . rawurlencode($action) : '');
?>
<div class="journal-page">
  <div class="section-head">
    <p class="section-note">Toutes les opérations sont tracées : dépôts, décisions, annulations, mouvements de solde, connexions. <?= $e(Dates::plural($total, 'entrée')) ?>.</p>
    <form method="get" action="<?= $e($url('/rh/journal')) ?>" class="inline-filter" data-autosubmit>
      <label for="action">Opération</label>
      <select id="action" name="action">
        <option value="">Toutes</option>
        <?php foreach ($labels as $key => $label): ?><option value="<?= $e($key) ?>"<?= $action === $key ? ' selected' : '' ?>><?= $e($label) ?></option><?php endforeach; ?>
      </select>
      <button type="submit" class="button button-quiet js-hide">Filtrer</button>
    </form>
  </div>
  <section class="panel">
    <div class="table-wrap">
    <table class="table table-compact">
      <thead><tr><th scope="col">Date</th><th scope="col">Opération</th><th scope="col">Par</th><th scope="col">Concerne</th><th scope="col">Détail</th></tr></thead>
      <tbody>
        <?php foreach ($entries as $row): ?>
        <tr>
          <td class="nowrap"><?= $e(Dates::short(Dates::fromDb((string) $row['created_at'])) . ' ' . substr((string) $row['created_at'], 11, 5)) ?></td>
          <td><?php if ($row['request_id'] !== null): ?><a href="<?= $e($url('/demandes/' . $row['request_id'])) ?>"><?= $e($labels[$row['action']] ?? $row['action']) ?></a><?php else: ?><?= $e($labels[$row['action']] ?? $row['action']) ?><?php endif; ?></td>
          <td><?= $e($row['first_name'] === null ? 'Système' : $row['first_name'] . ' ' . $row['last_name']) ?></td>
          <td><?= $e($row['target_first_name'] === null ? '' : $row['target_first_name'] . ' ' . $row['target_last_name']) ?></td>
          <td><?= $e($row['comment'] ?? '') ?></td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
    </div>
  </section>
  <?php if ($pages > 1): ?>
  <nav class="pager" aria-label="Pages du journal">
    <?php if ($page > 1): ?><a class="button button-quiet" href="<?= $e($url($link($page - 1))) ?>" rel="prev">Plus récentes</a><?php endif; ?>
    <span>Page <?= $e($page) ?> sur <?= $e($pages) ?></span>
    <?php if ($page < $pages): ?><a class="button button-quiet" href="<?= $e($url($link($page + 1))) ?>" rel="next">Plus anciennes</a><?php endif; ?>
  </nav>
  <?php endif; ?>
</div>
