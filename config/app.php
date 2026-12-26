<?php

declare(strict_types=1);

/*
 * Configuration par défaut. Pour une installation réelle, copier
 * config/app.local.php.example vers config/app.local.php (ignoré par git) :
 * ses valeurs remplacent celles-ci, clé par clé.
 *
 * Les durées de congé reprennent le rapport de stage (statut interne) et,
 * à défaut, le Code du travail (loi n° 65-99). Elles restent paramétrables.
 */

$env = static fn (string $key): ?string => ($v = getenv($key)) === false || $v === '' ? null : $v;

return [
    'app' => [
        'name' => 'Congés RAMSA',
        // Affiche les comptes de démonstration sur la page de connexion.
        'demo' => $env('CONGES_DEMO') !== '0',
        'timezone' => 'Africa/Casablanca',
        // Sous-dossier si l'application n'est pas servie à la racine (ex. '/conges').
        'base_path' => $env('CONGES_BASE_PATH') ?? '',
    ],

    'db' => [
        // SQLite par défaut ; pour MySQL/MariaDB :
        // mysql:host=127.0.0.1;port=3306;dbname=gestion_conges;charset=utf8mb4
        'dsn' => $env('CONGES_DB_DSN') ?? 'sqlite:' . dirname(__DIR__) . '/var/conges.sqlite',
        'user' => $env('CONGES_DB_USER'),
        'password' => $env('CONGES_DB_PASSWORD'),
    ],

    'security' => [
        'session_name' => 'conges_session',
        'login_max_attempts' => 5,
        'login_window_minutes' => 15,
        'password_min_length' => 10,
    ],

    'calendar' => [
        // Jours travaillés (ISO-8601 : 1 = lundi … 7 = dimanche).
        'working_days' => [1, 2, 3, 4, 5],
        // Fêtes civiles à date fixe (MM-JJ). Les fêtes religieuses suivent le
        // calendrier lunaire : elles sont saisies chaque année par les RH.
        'fixed_holidays' => [
            '01-01' => ['label' => 'Nouvel an'],
            '01-11' => ['label' => "Manifeste de l'indépendance"],
            '01-14' => ['label' => 'Nouvel an amazigh', 'since' => 2024],
            '05-01' => ['label' => 'Fête du travail'],
            '07-30' => ['label' => 'Fête du Trône'],
            '08-14' => ['label' => 'Allégeance Oued Eddahab'],
            '08-20' => ['label' => 'Révolution du Roi et du Peuple'],
            '08-21' => ['label' => 'Fête de la jeunesse'],
            '10-31' => ['label' => "Fête de l'Unité", 'since' => 2026],
            '11-06' => ['label' => 'Marche verte'],
            '11-18' => ['label' => "Fête de l'indépendance"],
        ],
    ],

    'leave' => [
        // Droits annuels par type de contrat (rapport de stage, tableau 1.2).
        'annual_entitlement' => ['titulaire' => 22, 'stagiaire' => 15],
        // Ancienneté requise avant de poser un congé annuel.
        'seniority_months' => 6,
        // Préavis conseillé pour un congé annuel (avertissement, non bloquant).
        'notice_days' => 7,
        // Un arrêt maladie peut être déclaré jusqu'à 48 h après son début (art. 271).
        'sick_backdate_days' => 2,
        // Au-delà de 4 jours, un certificat médical est exigé (art. 271).
        'sick_certificate_after_days' => 4,
        // Congé de maternité : 14 semaines (art. 152).
        'maternity_weeks' => 14,
        // Congé de naissance : 3 jours dans le mois qui suit la naissance (art. 269).
        'birth_days' => 3,
        'birth_window_days' => 30,
        // Absences pour événements familiaux (art. 274), en jours ouvrés.
        'family_events' => [
            'mariage' => ['label' => 'Mariage du salarié', 'days' => 4],
            'mariage_enfant' => ['label' => "Mariage d'un enfant", 'days' => 2],
            'deces_proche' => ['label' => "Décès du conjoint, d'un enfant, d'un petit-enfant ou d'un ascendant", 'days' => 3],
            'deces_famille' => ['label' => "Décès d'un frère, d'une sœur ou d'un ascendant du conjoint", 'days' => 2],
            'circoncision' => ['label' => "Circoncision d'un enfant", 'days' => 2],
            'operation' => ['label' => "Opération chirurgicale du conjoint ou d'un enfant à charge", 'days' => 2],
        ],
        // Alerte de couverture : part minimale d'agents présents dans un service.
        'coverage_min_present' => 0.5,
    ],

    'hr_contact' => [
        'email' => 'rh@ramsa.test',
        'phone' => 'poste 2140',
        'office' => 'Division des ressources humaines, siège, 2e étage',
    ],
];
