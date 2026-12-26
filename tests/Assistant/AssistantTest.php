<?php

declare(strict_types=1);

namespace Conges\Tests\Assistant;

use Conges\Assistant\Evaluation;
use Conges\Assistant\IntentClassifier;
use Conges\Tests\Support\TestOrg;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

final class AssistantTest extends TestCase
{
    private static ?IntentClassifier $classifier = null;

    private static function classifier(): IntentClassifier
    {
        $root = dirname(__DIR__, 2);

        return self::$classifier ??= IntentClassifier::cached($root . '/resources/assistant/train.tsv', sys_get_temp_dir() . '/conges-tests');
    }

    public function testHeldOutPhrasesAreUnderstood(): void
    {
        $examples = IntentClassifier::load(dirname(__DIR__, 2) . '/resources/assistant/test.tsv');
        $result = Evaluation::run(self::classifier(), $examples, new DateTimeImmutable('2026-06-15'));

        self::assertGreaterThanOrEqual(150, $result['total']);
        // Seuil de non-régression (mesuré : 92,9 % de bonnes réponses, 6,5 % d'erreurs).
        self::assertGreaterThanOrEqual(0.85, $result['correct'] / $result['total']);
        self::assertLessThanOrEqual(0.10, $result['errors'] / $result['total']);
    }

    public function testTrainingAndTestPhrasesDoNotOverlap(): void
    {
        $root = dirname(__DIR__, 2) . '/resources/assistant/';
        $normalise = static fn (array $e): string => \Conges\Assistant\TextNormalizer::fold($e[1]);
        $train = array_map($normalise, IntentClassifier::load($root . 'train.tsv'));
        $test = array_map($normalise, IntentClassifier::load($root . 'test.tsv'));

        self::assertSame([], array_values(array_intersect($test, $train)));
    }

    public function testAnswersUseTheAgentsOwnData(): void
    {
        $org = new TestOrg('2026-12-26 10:00');
        $org->submit('agent', ['type' => 'annuel', 'debut' => '2027-01-18', 'fin' => '2027-01-22']);
        $assistant = $org->app->assistant();
        $agent = $org->user('agent');

        $balance = $assistant->answer($agent, 'il me reste combien de jours de congé ?');
        self::assertSame('solde', $balance->intent);
        self::assertSame('Votre relevé affiche 22 jours de congé annuel, dont 5 jours réservés par vos demandes en attente : 17 jours restent disponibles.', $balance->paragraphs[0]);

        $count = $assistant->answer($agent, 'combien de jours ouvrés du 11 au 15 janvier ?');
        self::assertSame('calcul_jours', $count->intent);
        self::assertSame('Du 11 au 15 janv. 2027 : 3 jours ouvrés décomptés sur 5 jours calendaires.', $count->paragraphs[0]);

        $status = $assistant->answer($agent, 'où en est ma demande ?');
        self::assertStringContainsString('attend la décision du chef de service (Chef Test)', $status->paragraphs[0]);

        $holiday = $assistant->answer($agent, 'le 11 janvier est-il férié ?');
        self::assertSame("Le lundi 11 janvier 2027 est férié : Manifeste de l'indépendance.", $holiday->paragraphs[0]);
    }

    public function testOutOfScopeAndAmbiguousQuestions(): void
    {
        $org = new TestOrg();
        $assistant = $org->app->assistant();
        $agent = $org->user('agent');

        self::assertSame('fallback', $assistant->answer($agent, 'quel temps fera-t-il à Casablanca ?')->decision);
        self::assertSame('clarify', $assistant->answer($agent, 'congé')->decision);
        self::assertSame('salutation', $assistant->answer($agent, '')->intent);
        self::assertSame('maladie', $assistant->answer($agent, 'ceci ne compte pas', 'maladie')->intent, 'Une suggestion choisie force l\'intention.');
    }

    public function testQuestionsAreNeverStored(): void
    {
        $org = new TestOrg();
        $tables = ['leave_requests', 'audit_log', 'balance_ledger', 'notifications', 'login_attempts', 'users'];
        $before = array_map($org->count(...), $tables);

        foreach (['bonjour', 'mon solde', 'je suis malade', 'qui valide ?', 'du 18 au 22 janvier ?'] as $question) {
            $org->app->assistant()->answer($org->user('agent'), $question);
        }

        self::assertSame($before, array_map($org->count(...), $tables));
    }
}
