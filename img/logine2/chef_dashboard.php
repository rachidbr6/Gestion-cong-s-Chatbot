<?php
session_start();
include_once("includes/db_connect.php"); // Assure-toi que ce chemin est correct

if (!isset($_SESSION['email']) || $_SESSION['status'] !== 'Chef_de_service') {
    header('Location: indexx.php');
    exit();
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Tableau de bord Chef de Service des congés</title>
    <link rel="stylesheet" href="style.css">
    <!-- Bootstrap CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        /* Styles pour le tableau et les boutons */
        body {
            font-family: Arial, sans-serif;
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        .container {
            width: 100%; /* Utiliser toute la largeur de l'écran */
            margin: 0 auto;
            padding: 20px;
        }
        h1, h2 {
            margin: 0 0 20px 0;
        }
        .table-container {
            max-height: 600px;
            overflow-y: auto;
        }
        table {
            width: 100%; /* Ajusté pour s'adapter au conteneur */
            border-collapse: collapse;
            table-layout: auto; /* Disposition automatique des cellules du tableau */
        }
        th, td {
            border: 1px solid #ddd;
            padding: 8px;
            text-align: left;
            white-space: nowrap; /* Éviter le retour à la ligne du texte */
            text-overflow: ellipsis; /* Ajoute "..." à la fin du texte débordant */
            overflow: hidden; /* Assure que le contenu est coupé */
        }
        th {
            background-color: #f2f2f2;
            position: sticky;
            top: 0;
            z-index: 1;
        }
        .name-col {
            width: 20%; /* Largeur ajustée */
        }
        .date-col {
            width: 20%; /* Largeur ajustée */
        }
        .reason-col {
            width: 30%; /* Largeur ajustée */
        }
        .action-col {
            width: 30%; /* Largeur ajustée */
        }
        button {
            padding: 10px 15px;
            font-size: 14px;
            border: none;
            border-radius: 5px;
            cursor: pointer;
            transition: background-color 0.3s ease, transform 0.2s ease;
            margin-right: 5px;
        }
        button[type="submit"][value="valider"] {
            background-color: #28a745; /* Couleur verte pour "Valider" */
            color: white;
        }
        button[type="submit"][value="rejeter"] {
            background-color: #dc3545; /* Couleur rouge pour "Rejeter" */
            color: white;
        }
        button:hover {
            transform: scale(1.05); /* Agrandir légèrement sur le survol */
        }
        button[type="submit"][value="valider"]:hover {
            background-color: #218838; /* Vert plus foncé au survol */
        }
        button[type="submit"][value="rejeter"]:hover {
            background-color: #c82333; /* Rouge plus foncé au survol */
        }
        .nav-buttons {
            margin-bottom: 20px;
        }
        .nav-buttons a {
            padding: 10px 20px;
            font-size: 14px;
            border: none;
            border-radius: 5px;
            cursor: pointer;
            text-decoration: none;
            color: white;
            background-color: #007bff; /* Bleu pour les boutons de navigation */
            transition: background-color 0.3s ease, transform 0.2s ease;
            margin-right: 10px;
        }
        .nav-buttons a:hover {
            background-color: #0056b3; /* Bleu plus foncé au survol */
        }
    </style>
</head>
<body>
    <div class="container">
        <h1>Bienvenue, Chef de Service des congés</h1>
        <h2>Demandes de congé</h2>
        <div class="nav-buttons">
            <a href="chef_dashboard.php?etat=en_attente">Demandes en attente</a>
            <a href="chef_dashboard.php?etat=approuvees">Demandes approuvées</a>
            <a href="chef_dashboard.php?etat=rejetees">Demandes rejetées</a>
        </div>
        <div class="table-container">
            <table>
                <tr>
                    <th class="name-col">Nom</th>
                    <th class="name-col">Prénom</th>
                    <th class="date-col">Date de début</th>
                    <th class="date-col">Date de fin</th>
                    <th class="reason-col">Raison</th>
                    <th class="action-col">Action</th>
                </tr>
                <?php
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
                            WHERE c.etat='En attente' 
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
                                        <button type='submit' name='action' value='valider'>Valider</button>
                                        <button type='submit' name='action' value='rejeter'>Rejeter</button>
                                    </form>
                                  </td>";
                        } else {
                            echo "<td class='action-col'>-</td>"; // Affiche un tiret si la demande n'est pas en attente
                        }
                        echo "</tr>";
                    }
                } else {
                    echo "<tr><td colspan='6'>Aucune demande de congé $etat</td></tr>";
                }

                $conn->close();
                ?>
            </table>
        </div>
    </div>

    <!-- Bootstrap JS Bundle with Popper -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

    <!-- Toast Notifications -->
    <div class="toast-container position-fixed bottom-0 end-0 p-3">
        <div id="toast-success" class="toast align-items-center text-bg-success border-0" role="alert" aria-live="assertive" aria-atomic="true">
            <div class="d-flex">
                <div class="toast-body">
                    Demande approuvée avec succès.
                </div>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="toast" aria-label="Close"></button>
            </div>
        </div>
        <div id="toast-error" class="toast align-items-center text-bg-danger border-0" role="alert" aria-live="assertive" aria-atomic="true">
            <div class="d-flex">
                <div class="toast-body">
                    Demande rejetée avec succès.
                </div>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="toast" aria-label="Close"></button>
            </div>
        </div>
    </div>

    <script>
        // Affichage du toast en fonction des paramètres d'URL
        const urlParams = new URLSearchParams(window.location.search);
        if (urlParams.has('action')) {
            const action = urlParams.get('action');
            const toastSuccess = new bootstrap.Toast(document.getElementById('toast-success'));
            const toastError = new bootstrap.Toast(document.getElementById('toast-error'));

            if (action === 'valider') {
                toastSuccess.show();
            } else if (action === 'rejeter') {
                toastError.show();
            }
        }
    </script>
</body>
</html>
