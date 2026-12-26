<?php

declare(strict_types=1);

namespace Conges\Assistant;

/**
 * Régression logistique multinomiale (softmax) sur caractéristiques creuses,
 * entraînée par descente de gradient stochastique (AdaGrad) avec
 * régularisation L2. Le mélange des exemples utilise une graine fixe :
 * deux entraînements sur les mêmes données donnent le même modèle.
 */
final class SoftmaxRegression
{
    /** @var array<string, array<string, float>> poids[caractéristique][classe] */
    private array $weights = [];

    /** @var array<string, float> */
    private array $bias = [];

    /** @var list<string> */
    private array $classes = [];

    public function __construct(
        private readonly int $epochs = 40,
        private readonly float $learningRate = 0.5,
        private readonly float $l2 = 0.0005,
        private readonly int $seed = 7,
    ) {
    }

    /** @param list<array{0: string, 1: array<string, float>}> $examples paires [classe, caractéristiques] */
    public function train(array $examples): void
    {
        $this->classes = array_values(array_unique(array_map(static fn (array $e): string => $e[0], $examples)));
        sort($this->classes);
        $this->weights = [];
        $this->bias = array_fill_keys($this->classes, 0.0);
        $gradSquares = [];
        $biasSquares = array_fill_keys($this->classes, 1e-8);
        $order = array_keys($examples);
        mt_srand($this->seed);

        for ($epoch = 0; $epoch < $this->epochs; $epoch++) {
            shuffle($order);
            foreach ($order as $index) {
                [$label, $features] = $examples[$index];
                $probabilities = $this->probabilities($features);
                foreach ($this->classes as $class) {
                    $error = $probabilities[$class] - ($class === $label ? 1.0 : 0.0);
                    // Gradient négligeable : on saute la mise à jour (accélère nettement l'entraînement).
                    if (abs($error) < 1e-3) {
                        continue;
                    }
                    $biasSquares[$class] += $error * $error;
                    $this->bias[$class] -= $this->learningRate * $error / sqrt($biasSquares[$class]);
                    foreach ($features as $feature => $value) {
                        $current = $this->weights[$feature][$class] ?? 0.0;
                        $gradient = $error * $value + $this->l2 * $current;
                        if ($gradient === 0.0) {
                            continue;
                        }
                        $square = ($gradSquares[$feature][$class] ?? 1e-8) + $gradient * $gradient;
                        $gradSquares[$feature][$class] = $square;
                        $this->weights[$feature][$class] = $current - $this->learningRate * $gradient / sqrt($square);
                    }
                }
            }
        }
    }

    /**
     * @param array<string, float> $features
     * @return array<string, float> probabilités par classe, triées par ordre décroissant
     */
    public function probabilities(array $features): array
    {
        $logits = $this->bias;
        foreach ($features as $feature => $value) {
            foreach ($this->weights[$feature] ?? [] as $class => $weight) {
                $logits[$class] += $weight * $value;
            }
        }
        if ($logits === []) {
            return [];
        }
        $max = max($logits);
        $exp = array_map(static fn (float $z): float => exp($z - $max), $logits);
        $sum = array_sum($exp);
        $probabilities = array_map(static fn (float $e): float => $e / $sum, $exp);
        arsort($probabilities);

        return $probabilities;
    }

    /**
     * Part du poids des caractéristiques déjà vues à l'entraînement (0 à 1).
     *
     * @param array<string, float> $features
     */
    public function coverage(array $features): float
    {
        $total = array_sum($features);
        if ($total <= 0) {
            return 0.0;
        }

        return array_sum(array_intersect_key($features, $this->weights)) / $total;
    }

    /** @return list<string> */
    public function classes(): array
    {
        return $this->classes;
    }

    /** @return array{classes: list<string>, bias: array<string, float>, weights: array<string, array<string, float>>} */
    public function export(float $prune = 1e-4): array
    {
        $weights = [];
        foreach ($this->weights as $feature => $byClass) {
            $kept = array_filter($byClass, static fn (float $w): bool => abs($w) >= $prune);
            if ($kept !== []) {
                $weights[$feature] = array_map(static fn (float $w): float => round($w, 5), $kept);
            }
        }

        return ['classes' => $this->classes, 'bias' => $this->bias, 'weights' => $weights];
    }

    /** @param array{classes: list<string>, bias: array<string, float>, weights: array<string, array<string, float>>} $data */
    public static function import(array $data): self
    {
        $model = new self();
        $model->classes = $data['classes'];
        $model->bias = $data['bias'];
        $model->weights = $data['weights'];

        return $model;
    }
}
