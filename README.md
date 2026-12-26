# Gestion des congés — RAMSA

Application web de gestion des congés conçue lors de mon stage d'initiation à la **RAMSA** (Régie Autonome Multi-Services d'Agadir), dans le cadre de ma formation à l'École Nationale Supérieure des Mines de Rabat (ENSMR), en 2023–2024.

Cette **version 2** reprend entièrement la première version, conservée sous le tag [`v1`](https://github.com/rachidbr6/Gestion-cong-s-Chatbot/tree/v1). Elle apporte un circuit de validation hiérarchique, un relevé de solde, un calendrier d'équipe et des outils RH. Un assistant répond aux questions sur les congés à partir des données de l'agent, sans service externe.

> **Démonstration** : les personnes, les services et les demandes sont fictifs (adresses `@ramsa.test`). Aucune donnée de la RAMSA n'est utilisée, et son logo n'est pas reproduit.

![Tableau de bord d'un agent : solde, demandes, jours fériés](docs/screenshots/02-tableau-de-bord.png)

## Aperçu

| | |
|---|---|
| ![Nouvelle demande avec aperçu](docs/screenshots/03-nouvelle-demande.png) | ![Suivi d'une demande](docs/screenshots/04-suivi-demande.png) |
| **Nouvelle demande** : avant l'envoi, l'agent voit les jours décomptés, les jours fériés exclus, son solde après la demande et le circuit de validation. | **Suivi** : chaque étape du circuit, avec la décision, son auteur et sa date. |
| ![File de validation avec alerte d'effectif](docs/screenshots/05-validations.png) | ![Calendrier d'équipe](docs/screenshots/06-calendrier.png) |
| **Validations** : la file du valideur signale quand une approbation laisserait le service en sous-effectif. | **Calendrier d'équipe** : les absences du mois, demandes en attente hachurées. |
| ![Statistiques RH](docs/screenshots/07-statistiques.png) | ![Assistant](docs/screenshots/08-assistant.png) |
| **Statistiques RH** : jours d'absence accordés par mois et par type, délai de décision à chaque niveau. | **Assistant** : réponses tirées du solde, des demandes et des règles en vigueur. |

## Fonctionnalités

**Agent**
- Demande en ligne avec aperçu immédiat. Il montre les jours décomptés (jours ouvrés, week-ends et jours fériés exclus), le solde avant et après la demande, et les valideurs du circuit.
- Suivi de chaque demande et notifications à chaque décision. Une demande peut être annulée tant que le congé n'a pas commencé.
- Relevé de solde : chaque mouvement (droits, approbation, annulation, ajustement RH) est une ligne datée. Le solde en est la somme.
- Assistant : « combien de jours me reste-t-il ? », « où en est ma demande ? », « si je pars du 12 au 16 mai ? »…

**Chef de service, chef de département, directeur**
- File de validation limitée à son périmètre (son service, son département).
- Alerte d'effectif quand l'approbation laisserait moins de la moitié du service présent. L'alerte informe, elle ne bloque pas.
- Rejet motivé : le motif est obligatoire et transmis à l'agent.

**Ressources humaines**
- Dernier niveau du circuit et vérification des congés de droit (justificatifs).
- Personnel : comptes, poste, contrat, service. Quand un chef change de poste, le circuit cesse aussitôt de lui envoyer les demandes.
- Ajustements de solde motivés, ouverture de l'année (droits crédités une seule fois par agent).
- Jours fériés : les dates religieuses sont prévisionnelles jusqu'à leur confirmation par les RH.
- Journal des opérations et statistiques.

## Circuit de validation

| Demandeur | Annuel, récupération, pèlerinage, sans solde | Maladie, maternité, naissance, événement familial |
|---|---|---|
| Agent | chef de service → chef de département → RH | RH (le chef de service est informé) |
| Chef de service | chef de département → RH | RH |
| Chef de département | RH | RH |
| Gestionnaire RH | directeur | directeur |
| Directeur | RH | RH |

Un niveau sans titulaire (poste vacant) est sauté et noté dans le journal. Seul le valideur du niveau en cours peut décider. Le solde est débité à l'approbation finale, après une nouvelle vérification, et recrédité si un congé approuvé est annulé avant le départ.

## Règles appliquées

Les durées reprennent les règles internes relevées pendant le stage (rapport, tableau 1.2) et, à défaut, le Code du travail marocain (loi n° 65-99). Toutes sont modifiables dans [`config/app.php`](config/app.php).

| Congé | Règle | Source |
|---|---|---|
| Annuel | 22 jours ouvrés par an (titulaire), 15 (stagiaire), après 6 mois d'ancienneté ; prorata l'année de l'embauche | règles internes ; Code du travail, art. 231 |
| Récupération | compense les permanences et astreintes, jour pour jour, sur un compteur dédié | règles internes |
| Maladie | déclaration jusqu'à 48 h après le début ; certificat médical au-delà de 4 jours | art. 271 |
| Maternité | 14 semaines, en jours calendaires | art. 152 |
| Naissance | 3 jours dans le mois qui suit la naissance | art. 269 |
| Événement familial | de 2 à 4 jours selon l'événement (mariage, décès, circoncision, opération) | art. 274 |
| Pèlerinage | une fois dans la carrière | règles internes |
| Sans solde | non rémunéré, motif obligatoire | choix de l'application |

Les jours fériés civils sont fixes (Nouvel an amazigh depuis 2024, Fête de l'Unité depuis 2026). Les fêtes religieuses suivent le calendrier lunaire : l'application en propose les dates, que les RH confirment chaque année.

## Assistant

L'assistant fonctionne entièrement sur le serveur, sans appel à un service d'IA externe :

1. **Normalisation** de la question : minuscules, accents, élisions, nombres et dates (« du 12 au 16 mai », « lundi prochain »).
2. **Classification** en 21 intentions par une régression logistique multinomiale. Elle est entraînée sur 512 phrases sur des mots, des bigrammes, des n-grammes de caractères (robustes aux fautes de frappe) et quelques concepts métier.
3. **Décision** : réponse si l'intention est claire. Si deux intentions sont proches, l'assistant demande une précision. Si la question sort du sujet, il donne une réponse de repli avec des suggestions.
4. **Réponse** construite à partir des données de l'agent (solde, demandes, circuit, jours fériés) et des règles en vigueur, avec leur source.

Les questions ne sont ni enregistrées ni journalisées.

Évaluation sur 168 phrases rédigées à part, absentes de l'entraînement (`php bin/eval-assistant.php`) :

| Réponses justes | Demandes de précision | Erreurs |
|---|---|---|
| 156 (92,9 %) | 1 (0,6 %, la bonne intention est proposée) | 11 (6,5 %) |

Intention la moins bien reconnue : le circuit de validation (5 phrases sur 8). Les phrases d'entraînement et de test ont été écrites par la même personne : ce score est optimiste. Des questions réelles d'agents feraient sans doute moins bien.

## Ce qui a changé depuis la v1

La première version a été écrite pendant le stage. Elle fonctionnait en démonstration, mais une relecture a relevé ces problèmes, tous corrigés :

| Version 1 | Version 2 |
|---|---|
| Inscription (`registre2.php`) avec des requêtes construites par concaténation des champs du formulaire : injection SQL possible | requêtes préparées partout (PDO) |
| Aucun jeton CSRF sur les formulaires ; session non régénérée à la connexion | jeton CSRF sur chaque `POST`, session régénérée, connexions limitées (5 essais par 15 min) |
| Décisions appliquées par e-mail et dates plutôt que par identifiant : plusieurs demandes pouvaient changer d'état ensemble | décision par identifiant, transition atomique qui vérifie l'étape attendue |
| Solde débité en jours calendaires (week-ends et jours fériés compris) | jours ouvrés, jours fériés exclus ; jours calendaires pour la maternité seulement |
| Contrôle de chevauchement incomplet : une demande entièrement incluse dans la nouvelle passait, et les demandes rejetées ou annulées bloquaient | chevauchement d'intervalles, sur les demandes en attente ou approuvées seulement |
| États écrits de plusieurs façons (« en attente », « en attente3 », « En cours », « Approuvé ») | états et étapes typés |
| Fichiers de mise à jour du chef de service et des RH inversés ; tout chef voyait toutes les demandes | contrôle d'accès par route, périmètre par service et département |
| Rôle et type de contrat mélangés dans une même colonne | rôle et contrat séparés |
| Un `echo` de débogage avant la réponse JSON cassait l'envoi d'une demande | API JSON propre, testée |
| Solde gardé en session, donc périmé après une décision | relevé de solde recalculé à chaque page |
| Le chatbot décrit dans le rapport n'était pas dans le dépôt | assistant inclus, testé et évalué |
| Dépôt mêlant l'application, la page d'accueil de XAMPP et un projet Laravel inachevé | dépôt limité à l'application ; le rapport de stage est dans [`docs/`](docs/rapport-de-stage-v1.pdf) |

## Architecture

PHP 8.2 sans framework ni dépendance à l'exécution (Composer ne sert qu'aux tests et à l'analyse statique).

```
public/index.php     point d'entrée unique ; assets/ (CSS, JS, polices)
src/Http/            noyau HTTP : routeur, sessions, CSRF, contrôleurs
src/Leave/           règles (LeavePolicy), circuit (ApprovalRouter), service, couverture
src/Calendar/        jours ouvrés, jours fériés civils et religieux
src/Assistant/       normalisation, extraction de dates, classifieur, réponses
src/Repository/      accès aux données (PDO)
templates/           vues PHP, échappées par défaut
database/            schémas SQLite et MySQL
bin/                 installation, données de démonstration, évaluation de l'assistant
tests/               tests unitaires, d'intégration et HTTP
```

Quelques choix :
- **Relevé de solde** : le solde n'est jamais stocké. C'est la somme des lignes du relevé ; le disponible retire les jours réservés par les demandes en attente.
- **Transitions atomiques** : une décision ne s'applique que si la demande est encore à l'étape attendue. Deux valideurs ne peuvent donc pas décider en même temps.
- **Sécurité** : politique CSP stricte, sans script ni style en ligne ; en-têtes `nosniff`, `frame-ancestors 'none'`, HSTS en HTTPS ; mots de passe hachés (`password_hash`).
- **Confidentialité** : un agent voit les absences de ses collègues sous la mention « Absence », sans leur type ; seuls les valideurs et les RH voient le type.

## Installation

Prérequis : PHP 8.2 ou plus récent avec `pdo_sqlite` (démonstration) ou `pdo_mysql`, et `mbstring`.

**Démonstration (SQLite)**

```bash
php bin/setup.php --seed        # crée var/conges.sqlite et les données fictives
php -S 127.0.0.1:8080 -t public public/index.php
```

Puis ouvrir <http://127.0.0.1:8080>. Les comptes de démonstration s'affichent sur la page de connexion (mot de passe `demo2026`) :

| Compte | Rôle |
|---|---|
| `salma.benali@ramsa.test` | agent, service Réseaux de distribution |
| `youssef.amrani@ramsa.test` | chef de ce service |
| `nadia.elfassi@ramsa.test` | cheffe du département Eau potable |
| `karima.ouhaddou@ramsa.test` | ressources humaines |
| `hassan.tazi@ramsa.test` | directeur |

`--date=2027-01-04` construit la démonstration à une autre date.

**MySQL 8 ou MariaDB 10.4+**

```bash
export CONGES_DB_DSN="mysql:host=127.0.0.1;port=3306;dbname=gestion_conges;charset=utf8mb4"
export CONGES_DB_USER=conges
export CONGES_DB_PASSWORD=...
php bin/setup.php            # crée les tables (database/schema.mysql.sql) ; --seed pour la démonstration
```

En production, servir uniquement le dossier `public/` (Apache : `.htaccess` fourni) et masquer la liste des comptes de démonstration sur la page de connexion (`CONGES_DEMO=0`). Les réglages locaux se placent dans `config/app.local.php`, non versionné (modèle : [`config/app.local.php.example`](config/app.local.php.example)).

## Tests

```bash
composer install
vendor/bin/phpunit                      # 82 tests
vendor/bin/phpstan analyse              # niveau 8
php bin/eval-assistant.php --min=0.85   # échoue si l'assistant passe sous 85 %
```

Les tests couvrent les règles de congé, le circuit (niveaux, postes vacants, décisions concurrentes), le relevé de solde, les outils RH, le noyau HTTP (CSRF, sessions, limitation des connexions, en-têtes, droits d'accès) et l'assistant. Ils tournent sur SQLite et, avec `CONGES_TEST_DB_DSN`, sur MySQL ou MariaDB.

L'[intégration continue](.github/workflows/ci.yml) les exécute sur PHP 8.2, 8.3 et 8.4 avec SQLite, puis sur MySQL 8.4. Elle lance aussi l'analyse statique, l'évaluation de l'assistant et la génération des données de démonstration.

## Limites connues

- **Majoration d'ancienneté** (art. 232 du Code du travail) : non calculée. Les droits suivent les règles internes relevées en 2024 (22 ou 15 jours) ; la majoration s'ajoute par un ajustement RH.
- **Fêtes religieuses** : les dates proposées sont prévisionnelles et doivent être confirmées par les RH ; celles de 2027 ne le sont pas encore.
- **Calendrier d'équipe** : l'effectif présent compte les demandes en attente comme des absences ; c'est l'effectif si tout est validé.
- **Notifications** : dans l'application seulement ; aucun e-mail n'est envoyé.
- **Organigramme** : pas encore d'écran pour les départements et les services. Pour une installation réelle, l'organigramme et le premier compte RH se saisissent en base ; les comptes suivants se créent ensuite dans l'écran Personnel.

## Auteur

**Rachid Bourjila**, étudiant à l'ENSMR. Stage encadré par M. El Azhari Elmahdi (RAMSA), année 2023–2024. La version 1 et le rapport de stage restent disponibles sous le tag `v1`.

Code publié sous licence [MIT](LICENSE). La police Atkinson Hyperlegible Next est distribuée sous licence SIL Open Font License ([`public/assets/fonts/OFL.txt`](public/assets/fonts/OFL.txt)).
