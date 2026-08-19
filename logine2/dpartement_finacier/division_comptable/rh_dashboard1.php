<?php
session_start();
include_once("includes/db_connect.php");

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
    <title>Tableau de bord Chef de service</title>
    <link rel="stylesheet" href="style.css">
    <!-- Bootstrap CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        body {
            font-family: Arial, sans-serif;
            margin: 0;
            padding: 0;
            box-sizing: border-box;
            overflow-x: hidden;
        }

        .container {
            max-width: 100%;
            margin: 0 auto;
            padding: 10px;
            overflow-x: hidden;
        }

        .table-responsive {
            margin-bottom: 20px;
            overflow-x: auto;
        }

        th, td {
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

        .name-col {
            width: 15%; /* Réduction de la largeur des colonnes */
        }

        .date-col, .reason-col, .action-col {
            width: 18%; /* Réduction de la largeur des colonnes */
        }

        .action-col {
            width: 25%; /* Réduction de la largeur des colonnes */
        }

        button {
            padding: 8px 12px;
            font-size: 14px;
            border: none;
            border-radius: 5px;
            cursor: pointer;
            transition: background-color 0.3s ease, transform 0.2s ease;
            margin-right: 5px;
        }

        button[type="submit"][value="valider"] {
            background-color: #28a745;
            color: white;
        }

        button[type="submit"][value="rejeter"] {
            background-color: #dc3545;
            color: white;
        }

        button:hover {
            transform: scale(1.05);
        }

        button[type="submit"][value="valider"]:hover {
            background-color: #218838;
        }

        button[type="submit"][value="rejeter"]:hover {
            background-color: #c82333;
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
            background-color: #007bff;
            transition: background-color 0.3s ease, transform 0.2s ease;
            margin-right: 10px;
        }

        .nav-buttons a:hover {
            background-color: #0056b3;
        }

        @media (max-width: 768px) {
            .nav-buttons a {
                font-size: 12px;
                padding: 8px 12px;
                margin-bottom: 10px;
            }

            button {
                font-size: 12px;
                padding: 6px 10px;
            }

            .name-col, .date-col, .reason-col, .action-col {
                width: 100%;
            }

            th, td {
                white-space: normal;
                padding: 8px;
            }

            .table-responsive {
                overflow-x: auto;
                -webkit-overflow-scrolling: touch;
            }
        }
    </style>
</head>
<body>
    <div class="container">
        <!-- <h1>Bienvenue, Chef de service   </h1> -->
        <h2>Demandes de congé</h2>
        <div class="nav-buttons btn-group-vertical d-block d-md-none">
            <a href="rh_dashboard.php?etat=en_cours" class="btn">Demandes en cours</a>
            <a href="rh_dashboard.php?etat=en_attente" class="btn">Demandes en attente</a>
            <a href="rh_dashboard.php?etat=rejeté" class="btn">Demandes annulées</a>
        </div>
        <div class="nav-buttons btn-group d-none d-md-flex">
            <a href="rh_dashboard.php?etat=en_cours" class="btn">Demandes en cours</a>
            <a href="rh_dashboard.php?etat=en_attente" class="btn">Demandes en attente</a>
            <a href="rh_dashboard.php?etat=rejeté" class="btn">Demandes annulées</a>
        </div>
        <div class="table-responsive">
            <table class="table table-striped table-hover">
                <thead>
                    <tr>
                        <th class="name-col">Nom</th>
                        <th class="name-col">Prénom</th>
                        <th class="date-col">Date de début</th>
                        <th class="date-col">Date de fin</th>
                        <th class="reason-col">Raison</th>
                        <th class="action-col">Action</th>
                    </tr>
                </thead>
                <tbody>
                <?php
                $etat = isset($_GET['etat']) ? $_GET['etat'] : 'en_cours';

                switch ($etat) {
                    case 'en_attente':
                        $query = "
                            SELECT c.*, u.nom, u.prenom 
                            FROM conges c 
                            JOIN users u ON c.email = u.email 
                            WHERE c.etat='En attente' 
                            ORDER BY c.start_date DESC
                        ";
                        break;
                    case 'rejeté':
                        $query = "
                            SELECT c.*, u.nom, u.prenom 
                            FROM conges c 
                            JOIN users u ON c.email = u.email 
                            WHERE c.etat='rejeté' 
                            ORDER BY c.start_date DESC
                        ";
                        break;
                    case 'en_cours':
                    default:
                        $query = "
                            SELECT c.*, u.nom, u.prenom 
                            FROM conges c 
                            JOIN users u ON c.email = u.email 
                            WHERE c.etat='En cours' 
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
                        if ($etat === 'en_cours') {
                            echo "<td class='action-col'>
                                    <form method='post' action='rh_update.php'>
                                        <input type='hidden' name='email' value='" . htmlspecialchars($row['email']) . "'>
                                        <input type='hidden' name='start_date' value='" . htmlspecialchars($row['start_date']) . "'>
                                        <input type='hidden' name='end_date' value='" . htmlspecialchars($row['end_date']) . "'>
                                        <button type='submit' name='action' value='valider'>Valider</button>
                                        <button type='submit' name='action' value='rejeter'>Rejeter</button>
                                    </form>
                                  </td>";
                        } else {
                            echo "<td class='action-col'>-</td>";
                        }
                        echo "</tr>";
                    }
                } else {
                    echo "<tr><td colspan='6'>Aucune demande de congé $etat</td></tr>";
                }

                $conn->close();
                ?>
                </tbody>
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
                    Demande validée avec succès.
                </div>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="toast" aria-label="Close"></button>
            </div>
        </div>
        <div id="toast-error" class="toast align-items-center text-bg-danger border-0" role="alert" aria-live="assertive" aria-atomic="true">
            <div class="d-flex">
                <div class="toast-body">
                    Erreur lors de la validation.
                </div>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="toast" aria-label="Close"></button>
            </div>
        </div>
    </div>

    <script>
        // Display toast notifications based on query parameters
        const urlParams = new URLSearchParams(window.location.search);
        const toastSuccess = document.getElementById('toast-success');
        const toastError = document.getElementById('toast-error');

        if (urlParams.has('validation') && urlParams.get('validation') === 'success') {
            const toast = new bootstrap.Toast(toastSuccess);
            toast.show();
        }

        if (urlParams.has('validation') && urlParams.get('validation') === 'error') {
            const toast = new bootstrap.Toast(toastError);
            toast.show();
        }
    </script>
</body>
</html>
