<?php
session_start();
include_once("includes/db_connect.php"); // Assure-toi que ce chemin est correct

if (!isset($_SESSION['email']) || $_SESSION['status'] !== 'RH') {
    header('Location: indexx.php');
    exit();
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Tableau de bord RH</title>
    <link rel="stylesheet" href="style.css">
    <!-- Bootstrap CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        body {
            font-family: Arial, sans-serif;
            margin: 0;
            padding: 0;
            box-sizing: border-box;
            display: flex;
        }

        /* Style du menu latéral */
        .sidebar {
            width: 250px;
            background-color: #343a40;
            height: 100vh;
            padding-top: 20px;
            position: fixed;
            top: 0;
            left: 0;
        }

        .sidebar a {
            padding: 15px 20px;
            text-decoration: none;
            font-size: 18px;
            color: white;
            display: block;
            transition: 0.3s;
        }

        .sidebar a:hover {
            background-color: #495057;
        }

        .sidebar .logout-btn {
            position: absolute;
            bottom: 20px;
            left: 20px;
        }

        /* Style du contenu principal */
        .content {
            margin-left: 250px;
            padding: 20px;
            width: calc(100% - 250px);
        }

        .table-container {
            max-height: 600px;
            overflow-y: auto;
            margin-bottom: 50px; /* Ajoute de l'espace pour éviter le masquage */
        }

        table {
            width: 100%;
            border-collapse: collapse;
            table-layout: auto;
        }

        th, td {
            border: 1px solid #ddd;
            padding: 8px;
            text-align: left;
            white-space: nowrap;
            text-overflow: ellipsis;
            overflow: hidden;
        }

        th {
            background-color: #f2f2f2;
            position: sticky;
            top: 0;
            z-index: 1;
        }
    </style>
</head>
<body>
    <!-- Menu latéral -->
    <div class="sidebar">
        <a href="employee.php">Faire une demande de congé</a>
        <a href="?etat=en_attente">Demandes en attente</a>
        <a href="?etat=approuvees">Demandes approuvées</a>
        <a href="?etat=rejetees">Demandes rejetées</a>
        <a href="?section=employes">Liste des employés</a>
        <a href="registre2.php">Ajouter un employé</a>
        <a href="indexx.php" class="logout-btn">Déconnexion</a>
    </div>

    <!-- Contenu principal -->
    <div class="content">
        <h1>Tableau de bord RH</h1>

        <div class="table-container">
            <table>
                <?php
                // Vérifier quelle section afficher
                if (isset($_GET['section']) && $_GET['section'] === 'employes') {
                    echo "<h2>Liste des employés</h2>";
                    echo "<tr>
                            <th>Nom</th>
                            <th>Prénom</th>
                            <th>Email</th>
                            <th>Status</th>
                          </tr>";

                    // Requête pour récupérer tous les employés
                    $query = "SELECT nom, prenom, email, status FROM users";
                    $result = $conn->query($query);

                    if ($result->num_rows > 0) {
                        while ($row = $result->fetch_assoc()) {
                            echo "<tr>";
                            echo "<td>" . htmlspecialchars($row['nom']) . "</td>";
                            echo "<td>" . htmlspecialchars($row['prenom']) . "</td>";
                            echo "<td>" . htmlspecialchars($row['email']) . "</td>";
                            echo "<td>" . htmlspecialchars($row['status']) . "</td>";
                            echo "</tr>";
                        }
                    } else {
                        echo "<tr><td colspan='4'>Aucun employé trouvé.</td></tr>";
                    }
                } else {
                    echo "<h2>Demandes de congé</h2>";
                    echo "<tr>
                            <th>Nom</th>
                            <th>Prénom</th>
                            <th>Date de début</th>
                            <th>Date de fin</th>
                            <th>Raison</th>
                            <th>Action</th>
                          </tr>";

                    // Déterminer l'état à afficher selon le paramètre GET
                    $etat = isset($_GET['etat']) ? $_GET['etat'] : 'en_attente';

                    // Requête SQL en fonction de l'état
                    switch ($etat) {
                        case 'approuvees':
                            $query = "
                                SELECT c.*, u.nom, u.prenom 
                                FROM conges c 
                                JOIN users u ON c.email = u.email 
                                WHERE c.etat='Approuvé' 
                                ORDER BY c.start_date DESC
                            ";
                            break;
                        case 'rejetees':
                            $query = "
                                SELECT c.*, u.nom, u.prenom 
                                FROM conges c 
                                JOIN users u ON c.email = u.email 
                                WHERE c.etat='Rejeté' 
                                ORDER BY c.start_date DESC
                            ";
                            break;
                        case 'en_attente':
                        default:
                            $query = "
                                SELECT c.*, u.nom, u.prenom 
                                FROM conges c 
                                JOIN users u ON c.email = u.email 
                                WHERE c.etat='En attente2' 
                                ORDER BY c.start_date DESC
                            ";
                            break;
                    }

                    $result = $conn->query($query);

                    if ($result->num_rows > 0) {
                        while ($row = $result->fetch_assoc()) {
                            echo "<tr>";
                            echo "<td class='name-col'>" . htmlspecialchars($row['nom']) . "</td>";
                            echo "<td class='name-col'>" . htmlspecialchars($row['prenom']) . "</td>";
                            echo "<td class='date-col'>" . htmlspecialchars($row['start_date']) . "</td>";
                            echo "<td class='date-col'>" . htmlspecialchars($row['end_date']) . "</td>";
                            echo "<td class='reason-col'>" . htmlspecialchars($row['raison']) . "</td>";
                            if ($etat === 'en_attente') {
                                echo "<td class='action-col'>
                                        <form method='post' action='chef_update.php'>
                                            <input type='hidden' name='email' value='" . htmlspecialchars($row['email']) . "'>
                                            <input type='hidden' name='start_date' value='" . htmlspecialchars($row['start_date']) . "'>
                                            <input type='hidden' name='end_date' value='" . htmlspecialchars($row['end_date']) . "'>
                                            <button type='submit' name='action' value='valider' class='btn btn-success'>Valider</button>
                                            <button type='submit' name='action' value='rejeter' class='btn btn-danger'>Rejeter</button>
                                        </form>
                                      </td>";
                            } else {
                                echo "<td class='action-col'>N/A</td>";
                            }
                            echo "</tr>";
                        }
                    } else {
                        echo "<tr><td colspan='6'>Aucune demande trouvée.</td></tr>";
                    }
                }
                ?>
            </table>
        </div>
    </div>

    <!-- Bootstrap JS and dependencies -->
    <script src="https://cdn.jsdelivr.net/npm/@popperjs/core@2.11.7/dist/umd/popper.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.min.js"></script>
</body>
</html>
