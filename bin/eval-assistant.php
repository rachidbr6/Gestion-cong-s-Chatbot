<?php

declare(strict_types=1);

/*
 * Évaluation de l'assistant.
 *
 *   php bin/eval-assistant.php              modèle entraîné sur train.tsv, mesuré sur test.tsv
 *   php bin/eval-assistant.php --cv         ajoute une validation croisée 5 blocs sur train.tsv
 *   php bin/eval-assistant.php --errors     liste les phrases mal traitées
 *   php bin/eval-assistant.php --min=0.8    code de sortie 1 si le taux de réponses justes est inférieur
 *   php bin/eval-assistant.php --json=FILE  écrit les chiffres en JSON
 */

use Conges\Assistant\Evaluation;
use Conges\Assistant\IntentClassifier;

require dirname(__DIR__) . '/src/bootstrap.php';

$options = getopt('', ['cv', 'errors', 'min:', 'json:']);
$root = dirname(__DIR__);
$today = new DateTimeImmutable('2026-06-15');
$train = IntentClassifier::load($root . '/resources/assistant/train.tsv');
$test = IntentClassifier::load($root . '/resources/assistant/test.tsv');

$pct = static fn (int $part, int $total): string => $total === 0 ? '—' : number_format(100 * $part / $total, 1, ',', ' ') . ' %';

$started = microtime(true);
$classifier = new IntentClassifier($train);
$result = Evaluation::run($classifier, $test, $today);
$elapsed = microtime(true) - $started;

printf("Assistant — %d phrases d'entraînement, %d phrases de test, %d intentions\n\n", count($train), count($test), count($classifier->intents()));
printf("Jeu de test (phrases jamais vues à l'entraînement)\n");
printf("  réponses justes      %4d  %s\n", $result['correct'], $pct($result['correct'], $result['total']));
printf("  clarifications       %4d  %s  (la bonne intention est proposée dans %d cas)\n", $result['clarify'], $pct($result['clarify'], $result['total']), $result['clarifyUseful']);
printf("  erreurs              %4d  %s\n", $result['errors'], $pct($result['errors'], $result['total']));
printf("  intention n°1 juste  %4d  %s\n\n", $result['top1'], $pct($result['top1'], $result['total']));

printf("Par intention (réponses justes / phrases)\n");
foreach ($result['perIntent'] as $intent => $row) {
    printf("  %-20s %d/%d\n", $intent, $row['correct'], $row['total']);
}

$cv = null;
if (isset($options['cv'])) {
    $cv = Evaluation::crossValidate($train, 5, [], $today);
    printf("\nValidation croisée 5 blocs sur l'entraînement\n");
    printf("  réponses justes %s · clarifications %s · erreurs %s\n", $pct($cv['correct'], $cv['total']), $pct($cv['clarify'], $cv['total']), $pct($cv['errors'], $cv['total']));
}

if (isset($options['errors'])) {
    printf("\nPhrases mal traitées\n");
    foreach ($result['mistakes'] as $mistake) {
        printf("  [%s] %s\n      attendu %s, obtenu %s\n", $mistake['decision'], $mistake['text'], $mistake['label'], $mistake['got']);
    }
}

printf("\nEntraînement et test en %.1f s\n", $elapsed);

if (isset($options['json']) && is_string($options['json'])) {
    $payload = [
        'train' => count($train),
        'test' => count($test),
        'intents' => count($classifier->intents()),
        'params' => IntentClassifier::DEFAULTS,
        'result' => array_diff_key($result, ['mistakes' => true]),
        'crossValidation' => $cv,
    ];
    file_put_contents($options['json'], json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) . "\n");
}

if (isset($options['min']) && is_string($options['min'])) {
    $rate = $result['total'] === 0 ? 0.0 : $result['correct'] / $result['total'];
    if ($rate < (float) $options['min']) {
        fprintf(STDERR, "Taux de réponses justes %.3f inférieur au seuil %s\n", $rate, $options['min']);
        exit(1);
    }
}
