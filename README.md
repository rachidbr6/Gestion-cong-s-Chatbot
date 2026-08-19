# Application Web de Gestion des Congés avec Chatbot Intelligent — RAMSA

Rapport de stage d'initiation réalisé au sein de la **RAMSA** (Régie Autonome Multi-Services d'Agadir, Maroc) dans le cadre du cursus à l'École Nationale Supérieure des Mines de Rabat (ENSMR).

## Résumé

Ce projet digitalise la gestion des demandes de congés des employés de la RAMSA via une application web complète, remplaçant un processus manuel basé sur des fichiers papier et des tableaux Excel par un système automatisé, structuré et traçable.

## Fonctionnalités

- Soumission de demandes de congé en ligne par les employés, avec vérification anti-chevauchement.
- Chaîne de validation hiérarchique à trois niveaux : chef de service → chef de département → division RH.
- Tableaux de bord dédiés par rôle (employé, chef de service, chef de département, RH).
- Historique des demandes avec suivi du statut et mise à jour automatique des soldes de congés.
- **Assistant chatbot intelligent** intégré au tableau de bord employé, répondant instantanément aux questions fréquentes sur les droits, procédures et statuts de demande — sans dépendance à une API externe.

## Stack technique

| Composant | Technologie |
|---|---|
| Frontend | HTML5, CSS3, Bootstrap 5.3, JavaScript, AJAX |
| Backend | PHP 5+ |
| Base de données | MySQL |
| Serveur local | WampServer |
| Modélisation | UML (méthode 2TUP – cycle en Y), Enterprise Architect |
| Architecture applicative | MVC |

## Méthodologie

Conception selon la méthode **2TUP (Two Track Unified Process)** en cycle en Y, avec modélisation UML complète (diagrammes de cas d'utilisation, de séquences pour la soumission et la validation des demandes, diagramme de classes).

## Chatbot — architecture

Le chatbot repose sur un moteur de réponses local injectant les données de session PHP de l'utilisateur, sans appel à une API IA externe. Il couvre les domaines liés aux droits, procédures et statuts de congés, et s'affiche directement dans l'interface employé.

## Résultats

- Remplacement complet du processus papier/Excel par un flux numérique traçable de bout en bout.
- Réduction du temps de traitement des demandes grâce à la validation hiérarchique automatisée.
- Amélioration de l'autonomie des employés via les réponses instantanées du chatbot.

## Auteur

Rachid Bourjila — Étudiant ENSMR, encadré par M. El Azhari Elmahdi (RAMSA).

## Période

Année universitaire 2023–2024
