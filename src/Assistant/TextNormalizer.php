<?php

declare(strict_types=1);

namespace Conges\Assistant;

/**
 * Normalisation des questions : minuscules, sans accents, abréviations
 * courantes développées (« bjr », « cg », « jrs »…), mots vides retirés,
 * pluriels simplifiés. Produit les caractéristiques du classifieur : mots,
 * paires de mots et trigrammes/quadrigrammes de caractères (robustes aux fautes).
 */
final class TextNormalizer
{
    private const ACCENTS = [
        'à' => 'a', 'â' => 'a', 'ä' => 'a', 'á' => 'a', 'ã' => 'a', 'ç' => 'c',
        'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e', 'î' => 'i', 'ï' => 'i', 'í' => 'i',
        'ô' => 'o', 'ö' => 'o', 'ó' => 'o', 'ù' => 'u', 'û' => 'u', 'ü' => 'u', 'ú' => 'u',
        'ÿ' => 'y', 'œ' => 'oe', 'æ' => 'ae', 'ñ' => 'n',
    ];

    private const ABBREVIATIONS = [
        'bjr' => 'bonjour', 'bonjours' => 'bonjour', 'bsr' => 'bonsoir', 'slt' => 'salut', 'cc' => 'coucou',
        'slm' => 'salam', 'mrc' => 'merci', 'mci' => 'merci', 'thx' => 'merci', 'thanks' => 'merci',
        'cg' => 'conge', 'cgs' => 'conge', 'conges' => 'conge', 'cnge' => 'conge',
        'jr' => 'jour', 'jrs' => 'jour',
        'dmd' => 'demande', 'dde' => 'demande', 'dem' => 'demande',
        'qd' => 'quand', 'pq' => 'pourquoi', 'pk' => 'pourquoi', 'cmt' => 'comment', 'cb' => 'combien',
        'cbn' => 'combien', 'tjrs' => 'toujours', 'tjr' => 'toujours', 'rdv' => 'rendez vous',
        'ressources' => 'ressource', 'humaines' => 'humaine',
        'certif' => 'certificat', 'maman' => 'mere', 'papa' => 'pere',
    ];

    private const STOPWORDS = [
        'le', 'la', 'les', 'l', 'de', 'des', 'du', 'd', 'un', 'une', 'et', 'a', 'au', 'aux', 'en',
        'je', 'me', 'm', 'moi', 'mon', 'ma', 'mes', 'il', 'elle', 'on', 'nous', 'vous', 'votre', 'vos',
        'est', 'c', 'ce', 'cet', 'cette', 'ces', 'qu', 'que', 'pour', 'par', 'sur', 'avec', 'dans',
        'y', 'se', 'sa', 'son', 'ses', 's', 't', 'te', 'tu', 'ton', 'ta', 'tes', 'ne', 'n',
        'svp', 'stp', 'plait', 'ai', 'as', 'suis', 'sont', 'etre', 'avoir', 'ca', 'cela', 'donc',
        'alors', 'bien', 'tres', 'peu', 'si', 'mais', 'aussi', 'encore',
    ];

    /**
     * Lexique métier : chaque préfixe (après normalisation) signale une notion.
     * Ces marqueurs aident le modèle à reconnaître des synonymes absents des
     * phrases d'entraînement (« grippe » → santé, « hadj » → pèlerinage…).
     */
    private const CONCEPTS = [
        'sante' => ['malad', 'medec', 'medic', 'certificat', 'hospital', 'grippe', 'souffr', 'mrid', 'arret', 'sante'],
        'pelerinage' => ['pelerin', 'hajj', 'hadj', 'omra', 'mecque'],
        'maternite' => ['enceinte', 'grossesse', 'accouch', 'maternit', 'prenatal', 'postnatal'],
        'naissance' => ['naissance', 'paternit', 'bebe', 'papa', 'pere'],
        'famille' => ['mari', 'deces', 'decede', 'deuil', 'mort', 'funerail', 'enterr', 'circonci', 'oper', 'famil', 'obseque'],
        'recuperation' => ['recup', 'permanence', 'astreinte', 'garde', 'compensat'],
        'annulation' => ['annul', 'supprim', 'retir', 'modifi', 'chang', 'decal', 'report', 'tromp', 'erreur'],
        'ferie' => ['ferie', 'fete', 'aid', 'eid', 'kebir', 'fitr', 'adha', 'mawlid', 'mouloud', 'moharram', 'amazigh', 'trone', 'independance', 'chome'],
        'rh' => ['rh', 'personnel', 'ressource'],
        'contact' => ['contact', 'joindre', 'appel', 'numero', 'telephone', 'mail', 'email', 'adresse', 'bureau'],
        'validation' => ['valid', 'approuv', 'sign', 'decid', 'hierarch', 'chef'],
        'statut' => ['statut', 'etat', 'suivi', 'nouvelle', 'reponse', 'accept', 'refus', 'rejet', 'attente', 'attend', 't9bl'],
        'solde' => ['solde', 'reste', 'restant', 'disponible', 'reliquat', 'compteur', 'b9a'],
        'delai' => ['delai', 'preavis', 'tard', 'veille', 'preven'],
        'procedure' => ['procedure', 'etape', 'formulaire', 'depos', 'soumet', 'soumission', 'rempli', 'envoyer'],
        'types' => ['type', 'liste', 'sorte', 'categor', 'different', 'existe', 'special'],
        'annuel' => ['annuel', 'vacance', 'paye', 'titulaire', 'stagiaire', 'anciennet', 'embauch', 'annee'],
        'salutation' => ['bonjour', 'salut', 'salam', 'coucou', 'hello', 'bonsoir', 'hey', 'slm'],
        'remerciement' => ['merci', 'chokran', 'super', 'parfait', 'top', 'genial', 'nickel', 'impeccable', 'thanks'],
        'calcul' => ['calcul', 'decompt', 'ouvre', 'compte', 'coute', 'dedui'],
        'combien' => ['combien', 'ch7al'],
        'qui' => ['qui'],
        'quand' => ['quand'],
    ];

    /** Expressions de plusieurs mots, repérées avant le découpage. */
    private const PHRASES = [
        'sans solde' => 'sans_solde', 'non paye' => 'sans_solde', 'sans salaire' => 'sans_solde',
        'non remunere' => 'sans_solde', 'sans paie' => 'sans_solde', 'sans traitement' => 'sans_solde',
        'sans etre paye' => 'sans_solde', 'non payee' => 'sans_solde',
        'ressources humaines' => 'rh', 'service du personnel' => 'rh',
        'jour ferie' => 'ferie', 'jours feries' => 'ferie', 'marche verte' => 'ferie',
        'ou en est' => 'statut', 'des nouvelles' => 'statut',
        'a l avance' => 'delai', 'combien de temps avant' => 'delai',
    ];

    private const MONTHS = [
        'janvier', 'fevrier', 'mars', 'avril', 'mai', 'juin', 'juillet', 'aout', 'septembre',
        'octobre', 'novembre', 'decembre', 'janv', 'fevr', 'fev', 'avr', 'juil', 'sept', 'oct', 'nov', 'dec',
    ];

    /** Minuscules sans accents ni ponctuation (les « / » et « - » des dates sont conservés). */
    public static function fold(string $text): string
    {
        $text = mb_strtolower($text, 'UTF-8');
        $text = strtr($text, self::ACCENTS);
        $text = (string) preg_replace("~[’'`´]~u", ' ', $text);

        return trim((string) preg_replace('~\s+~', ' ', (string) preg_replace('~[^a-z0-9/\-\s]~', ' ', $text)));
    }

    /** @return list<string> */
    public static function tokens(string $text): array
    {
        $folded = str_replace('-', ' ', self::fold($text));
        // « 5j », « 3 jrs » : nombre suivi de l'unité jour.
        $folded = (string) preg_replace('~\b(\d+)\s?(?:j|jr|jrs)\b~', '$1 jour', $folded);
        $tokens = [];
        foreach (explode(' ', $folded) as $word) {
            if ($word === '') {
                continue;
            }
            $word = self::ABBREVIATIONS[$word] ?? $word;
            foreach (explode(' ', $word) as $part) {
                if ($part === '' || in_array($part, self::STOPWORDS, true)) {
                    continue;
                }
                $tokens[] = self::stem($part);
            }
        }

        return $tokens;
    }

    /**
     * Caractéristiques pondérées pour le classifieur.
     *
     * @param list<string> $entities marqueurs d'entités détectées (ex. "periode")
     * @return array<string, float>
     */
    public static function features(string $text, array $entities = [], float $charWeight = 0.25): array
    {
        $tokens = self::tokens($text);
        $features = [];
        $add = static function (string $key, float $weight) use (&$features): void {
            $features[$key] = ($features[$key] ?? 0.0) + $weight;
        };
        foreach ($tokens as $i => $token) {
            $add('w:' . $token, 1.0);
            if (isset($tokens[$i + 1])) {
                $add('b:' . $token . '_' . $tokens[$i + 1], 1.0);
            }
            if ($token[0] === '#' || strlen($token) < 3) {
                continue;
            }
            $padded = '<' . $token . '>';
            $length = strlen($padded);
            foreach ([3, 4] as $n) {
                for ($k = 0; $k + $n <= $length; $k++) {
                    $add('c:' . substr($padded, $k, $n), $charWeight);
                }
            }
        }
        foreach (self::concepts($text, $tokens) as $concept) {
            $add('k:' . $concept, 1.5);
        }
        foreach ($entities as $entity) {
            $add('e:' . $entity, 2.0);
        }

        return $features;
    }

    /**
     * Notions du lexique métier présentes dans la question.
     *
     * @param list<string> $tokens
     * @return list<string>
     */
    public static function concepts(string $text, array $tokens): array
    {
        $found = [];
        $folded = ' ' . str_replace('-', ' ', self::fold($text)) . ' ';
        foreach (self::PHRASES as $phrase => $concept) {
            if (str_contains($folded, ' ' . $phrase . ' ')) {
                $found[$concept] = true;
            }
        }
        foreach ($tokens as $token) {
            foreach (self::CONCEPTS as $concept => $prefixes) {
                foreach ($prefixes as $prefix) {
                    if (str_starts_with($token, $prefix)) {
                        $found[$concept] = true;
                        break;
                    }
                }
            }
        }

        return array_keys($found);
    }

    private static function stem(string $word): string
    {
        if (preg_match('~^\d{1,2}/\d{1,2}(/\d{2,4})?$~', $word) === 1) {
            return '#date';
        }
        if (preg_match('~^\d+(er)?$~', $word) === 1) {
            return '#nombre';
        }
        if (in_array($word, self::MONTHS, true)) {
            return '#mois';
        }
        if (strlen($word) > 4 && (str_ends_with($word, 's') || str_ends_with($word, 'x'))) {
            $word = substr($word, 0, -1);
        }
        if (strlen($word) > 5 && str_ends_with($word, 'ee')) {
            $word = substr($word, 0, -1);
        }

        return $word;
    }
}
