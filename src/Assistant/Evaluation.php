<?php

declare(strict_types=1);

namespace Conges\Assistant;

use DateTimeImmutable;

/**
 * Mesure de l'assistant sur des phrases étiquetées.
 *
 * - « correcte » : réponse donnée pour la bonne intention (ou repli pour une
 *   question hors sujet) ;
 * - « clarification » : l'assistant propose deux intentions au lieu de répondre
 *   (« utile » si la bonne intention figure parmi les deux) ;
 * - « erreur » : mauvaise réponse, repli à tort, ou réponse à une question hors sujet.
 */
final class Evaluation
{
    /**
     * @param list<array{0: string, 1: string}> $examples
     * @return array{total: int, correct: int, clarify: int, clarifyUseful: int, errors: int, top1: int,
     *               perIntent: array<string, array{total: int, correct: int}>,
     *               mistakes: list<array{label: string, text: string, got: string, decision: string}>}
     */
    public static function run(IntentClassifier $classifier, array $examples, DateTimeImmutable $today): array
    {
        $total = $correct = $clarify = $clarifyUseful = $errors = $top1 = 0;
        $perIntent = [];
        $mistakes = [];
        foreach ($examples as [$label, $text]) {
            $prediction = $classifier->classify($text, $today);
            $outOfScope = $label === IntentClassifier::OUT_OF_SCOPE;
            $stats = $perIntent[$label] ?? ['total' => 0, 'correct' => 0];
            $stats['total']++;
            $total++;
            if ($prediction['best'] === $label || ($outOfScope && $prediction['decision'] === 'fallback')) {
                $top1++;
            }
            if ($prediction['decision'] === 'clarify') {
                // Une clarification n'est ni une bonne réponse ni une erreur ; elle est utile si l'intention attendue est proposée.
                $clarify++;
                if ($prediction['best'] === $label || $prediction['second'] === $label) {
                    $clarifyUseful++;
                }
                $mistakes[] = ['label' => $label, 'text' => $text, 'got' => $prediction['best'] . ' ou ' . $prediction['second'], 'decision' => 'clarification'];
            } elseif ($outOfScope ? $prediction['decision'] === 'fallback' : $prediction['decision'] === 'answer' && $prediction['intent'] === $label) {
                $correct++;
                $stats['correct']++;
            } else {
                $errors++;
                $mistakes[] = ['label' => $label, 'text' => $text, 'got' => $prediction['intent'], 'decision' => $prediction['decision'] === 'fallback' ? 'repli' : 'erreur'];
            }
            $perIntent[$label] = $stats;
        }
        ksort($perIntent);

        return [
            'total' => $total,
            'correct' => $correct,
            'clarify' => $clarify,
            'clarifyUseful' => $clarifyUseful,
            'errors' => $errors,
            'top1' => $top1,
            'perIntent' => $perIntent,
            'mistakes' => $mistakes,
        ];
    }

    /**
     * Validation croisée stratifiée en k blocs sur le jeu d'entraînement.
     *
     * @param list<array{0: string, 1: string}> $examples
     * @param array<string, float|int> $params
     * @return array{total: int, correct: int, clarify: int, clarifyUseful: int, errors: int, top1: int}
     */
    public static function crossValidate(array $examples, int $folds, array $params, DateTimeImmutable $today): array
    {
        $byIntent = [];
        foreach ($examples as $index => [$label]) {
            $byIntent[$label][] = $index;
        }
        $fold = [];
        foreach ($byIntent as $indices) {
            foreach ($indices as $position => $index) {
                $fold[$index] = $position % $folds;
            }
        }
        $total = ['total' => 0, 'correct' => 0, 'clarify' => 0, 'clarifyUseful' => 0, 'errors' => 0, 'top1' => 0];
        for ($k = 0; $k < $folds; $k++) {
            $train = [];
            $test = [];
            foreach ($examples as $index => $example) {
                if ($fold[$index] === $k) {
                    $test[] = $example;
                } else {
                    $train[] = $example;
                }
            }
            $result = self::run(new IntentClassifier($train, $params), $test, $today);
            foreach (array_keys($total) as $key) {
                $total[$key] += $result[$key];
            }
        }

        return $total;
    }
}
