<?php

declare(strict_types=1);

namespace Conges\Assistant;

use DateTimeImmutable;
use RuntimeException;

/**
 * Détection de l'intention d'une question : régression logistique multinomiale
 * sur les mots, paires de mots, n-grammes de caractères, concepts du lexique
 * métier (TextNormalizer::CONCEPTS) et deux marqueurs d'entités (une date,
 * une période), le tout normalisé L2.
 *
 * Décision : réponse si l'intention la plus probable est assez sûre ;
 * clarification si deux intentions se partagent la probabilité ; repli si la
 * question sort du vocabulaire appris ou relève de « hors_sujet ».
 */
final class IntentClassifier
{
    public const OUT_OF_SCOPE = 'hors_sujet';

    /** Hyperparamètres retenus par validation croisée sur le jeu d'entraînement (bin/eval-assistant.php --cv). */
    public const DEFAULTS = [
        'epochs' => 40,
        'learningRate' => 0.5,
        'l2' => 0.0005,
        'charWeight' => 0.25,
        'minCoverage' => 0.2,
        'minConfidence' => 0.2,
        'answerConfidence' => 0.4,
    ];

    /** @var array{epochs: int, learningRate: float, l2: float, charWeight: float, minCoverage: float, minConfidence: float, answerConfidence: float} */
    private array $params;

    private SoftmaxRegression $model;

    /**
     * @param list<array{0: string, 1: string}> $examples paires [intention, phrase]
     * @param array<string, float|int> $params
     */
    public function __construct(array $examples, array $params = [], ?SoftmaxRegression $trained = null)
    {
        /** @var array{epochs: int, learningRate: float, l2: float, charWeight: float, minCoverage: float, minConfidence: float, answerConfidence: float} $merged */
        $merged = array_replace(self::DEFAULTS, $params);
        $this->params = $merged;
        if ($trained !== null) {
            $this->model = $trained;

            return;
        }
        $this->model = new SoftmaxRegression((int) $this->params['epochs'], $this->params['learningRate'], $this->params['l2']);
        $extractor = new DateExtractor(new DateTimeImmutable('2026-06-15'));
        $data = [];
        foreach ($examples as [$intent, $phrase]) {
            $data[] = [$intent, $this->vectorize($phrase, $extractor)];
        }
        $this->model->train($data);
    }

    /**
     * Modèle entraîné sur train.tsv, mis en cache dans un fichier JSON
     * (réentraîné automatiquement si les phrases changent).
     */
    public static function cached(string $trainPath, string $cacheDir): self
    {
        $raw = file_get_contents($trainPath);
        if ($raw === false) {
            throw new RuntimeException('Fichier introuvable : ' . $trainPath);
        }
        $hash = substr(hash('sha256', $raw . json_encode(self::DEFAULTS)), 0, 16);
        $file = rtrim($cacheDir, '/\\') . '/assistant-' . $hash . '.json';
        if (is_file($file)) {
            $data = json_decode((string) file_get_contents($file), true);
            if (is_array($data) && isset($data['classes'], $data['bias'], $data['weights'])) {
                /** @var array{classes: list<string>, bias: array<string, float>, weights: array<string, array<string, float>>} $data */
                return new self([], [], SoftmaxRegression::import($data));
            }
        }
        $classifier = new self(self::parse($raw));
        if (is_dir($cacheDir) || @mkdir($cacheDir, 0775, true)) {
            foreach (glob(rtrim($cacheDir, '/\\') . '/assistant-*.json') ?: [] as $old) {
                @unlink($old);
            }
            @file_put_contents($file, json_encode($classifier->model->export(), JSON_THROW_ON_ERROR));
        }

        return $classifier;
    }

    /** @return list<array{0: string, 1: string}> */
    public static function load(string $path): array
    {
        $raw = file_get_contents($path);
        if ($raw === false) {
            throw new RuntimeException('Fichier introuvable : ' . $path);
        }

        return self::parse($raw);
    }

    /** @return list<array{0: string, 1: string}> */
    public static function parse(string $raw): array
    {
        $examples = [];
        foreach (preg_split('~\R~', $raw) ?: [] as $line) {
            if ($line === '' || str_starts_with($line, '#') || !str_contains($line, "\t")) {
                continue;
            }
            [$intent, $phrase] = explode("\t", $line, 2);
            $examples[] = [trim($intent), trim($phrase)];
        }

        return $examples;
    }

    /**
     * @return array{intent: string, best: string, confidence: float, second: string|null, secondConfidence: float, coverage: float, decision: string}
     *         decision : "answer", "clarify" (doute entre deux intentions) ou "fallback"
     */
    public function classify(string $text, DateTimeImmutable $today): array
    {
        $features = $this->vectorize($text, new DateExtractor($today));
        $coverage = $this->model->coverage($features);
        $probabilities = $this->model->probabilities($features);
        $intents = array_keys($probabilities);
        $best = $intents[0] ?? self::OUT_OF_SCOPE;
        $second = $intents[1] ?? null;
        $confidence = $probabilities[$best] ?? 0.0;
        $secondConfidence = $second === null ? 0.0 : $probabilities[$second];

        $decision = match (true) {
            $features === [] || $coverage < $this->params['minCoverage'] => 'fallback',
            $best === self::OUT_OF_SCOPE || $confidence < $this->params['minConfidence'] => 'fallback',
            $confidence < $this->params['answerConfidence'] && $second !== null && $second !== self::OUT_OF_SCOPE => 'clarify',
            default => 'answer',
        };

        return [
            'intent' => $decision === 'fallback' ? self::OUT_OF_SCOPE : $best,
            'best' => $best,
            'confidence' => $confidence,
            'second' => $second,
            'secondConfidence' => $secondConfidence,
            'coverage' => $coverage,
            'decision' => $decision,
        ];
    }

    /** @return list<string> */
    public function intents(): array
    {
        return $this->model->classes();
    }

    /** @return array<string, float> caractéristiques normalisées (norme L2 = 1) */
    private function vectorize(string $text, DateExtractor $extractor): array
    {
        $count = count($extractor->extract($text));
        $entities = match (true) {
            $count >= 2 => ['periode'],
            $count === 1 => ['date'],
            default => [],
        };
        $features = TextNormalizer::features($text, $entities, $this->params['charWeight']);
        $norm = sqrt(array_sum(array_map(static fn (float $v): float => $v * $v, $features)));
        if ($norm <= 0) {
            return [];
        }

        return array_map(static fn (float $v): float => $v / $norm, $features);
    }
}
