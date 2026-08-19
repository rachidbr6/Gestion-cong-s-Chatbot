<?php
session_start();
include_once("includes/db_connect.php");

// Vérification du statut de l'utilisateur
if (!isset($_SESSION['email']) || $_SESSION['status'] !== 'Chef_de_departement') {
    header('Location: indexx.php');
    exit();
}
if (isset($_POST['logout'])) {
    session_destroy();
    header('Location: indexx.php');
    exit();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $id = $_POST['id'];
    $action = $_POST['action'];
    $email = $_SESSION['email'];

    // Vérifier si l'action est pour une demande de congé en
    if ($action === 'approve' || $action === 'reject') {
        // Vérifier si la demande de congé appartient au Chef de département
        $query = "SELECT email, etat FROM conges WHERE id=?";
        $stmt = $conn->prepare($query);
        $stmt->bind_param('i', $id);
        $stmt->execute();
        $result = $stmt->get_result();
        $row = $result->fetch_assoc();
        $request_email = $row['email'];
        $current_state = $row['etat'];
        $stmt->close();

        if ($request_email !== $email) {
            // Si la demande ne provient pas du Chef de département, ne pas changer l'état à 'En attente2'
            if ($action === 'approve') {
                $new_state = 'Approuvé';
            } else {
                $new_state = 'Annulé';
            }

            $query_update = "UPDATE conges SET etat=? WHERE id=?";
            $stmt_update = $conn->prepare($query_update);
            $stmt_update->bind_param('si', $new_state, $id);

            if ($stmt_update->execute()) {
                $_SESSION['toast_message'] = 'La demande a été ' . ($action === 'approve' ? 'approuvée' : 'rejetée') . '.';
                $_SESSION['toast_type'] = 'success';
            } else {
                $_SESSION['toast_message'] = 'Erreur lors de la mise à jour de la demande.';
                $_SESSION['toast_type'] = 'error';
            }

            $stmt_update->close();
        } else {
            // Si la demande provient du Chef de département, ne rien faire ici
            $_SESSION['toast_message'] = 'Vous ne pouvez pas modifier votre propre demande.';
            $_SESSION['toast_type'] = 'error';
        }

        header('Location: chefdepart_dashboard.php');
        exit();
    }
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Tableau de bord Chef de département</title>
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
            margin-bottom: 7px;
            overflow-x: auto;
            max-width: 100%; /* Limite la largeur maximale */
        }

        table {
            width: 100%; /* Le tableau prend 100% du conteneur */
            min-width: 600px; /* Largeur minimale pour éviter que le tableau ne devienne trop petit */
            table-layout: auto; /* Permet l'ajustement du tableau */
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

        /* Style pour le bouton "Faire une demande de congé" */
        #show-form-btn {
            background-color: #007bff; /* Couleur de fond */
            color: #fff; /* Couleur du texte */
            border: none; /* Supprime les bordures */
            border-radius: 0.5rem; /* Coins arrondis */
            padding: 0.75rem 1.5rem; /* Espacement interne */
            font-size: 1rem; /* Taille de la police */
            font-weight: 600; /* Poids de la police */
            text-align: center; /* Alignement du texte */
            text-decoration: none; /* Supprime le soulignement */
            display: inline-block; /* Ajuste l'affichage */
            transition: background-color 0.3s ease, transform 0.2s ease; /* Effet de transition pour le changement de couleur */
            box-shadow: 0 2px 4px rgba(0, 0, 0, 0.1); /* Ombre portée légère */
        }

        #show-form-btn:hover {
            background-color: #0056b3; /* Couleur de fond au survol */
            transform: scale(1.05); /* Agrandissement au survol */
        }
    </style>
</head>
<body>
    <div class="container">
        <!-- Bouton pour faire une demande de congé -->
        <a href="employee.php" id="show-form-btn" class="btn btn-primary">Faire une demande de congé</a>
        <form method="post" style="margin-bottom: 20px;">
            <button type="submit" name="logout" class="btn btn-secondary">Déconnexion</button>
        </form>

        <h2>Demandes de congé</h2>
        <div class="nav-buttons btn-group-vertical d-block d-md-none">
            <a href="chefdepart_dashboard.php?etat=en_attente" class="btn">Demandes en attente</a>
            <a href="chefdepart_dashboard.php?etat=en_attente2" class="btn">Demandes en attente2</a>
            <a href="chefdepart_dashboard.php?etat=rejeté" class="btn">Demandes annulées</a>
        </div>
        <div class="nav-buttons btn-group d-none d-md-flex">
            <a href="chefdepart_dashboard.php?etat=en_attente" class="btn">Demandes en attente</a>
            <a href="chefdepart_dashboard.php?etat=en_attente2" class="btn">Demandes en attente2</a>
            <a href="chefdepart_dashboard.php?etat=rejeté" class="btn">Demandes annulées</a>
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
                $etat = isset($_GET['etat']) ? $_GET['etat'] : 'en_attente';

                switch ($etat) {
                    case 'en_attente2':
                        $query = "
                            SELECT c.*, u.nom, u.prenom 
                            FROM conges c 
                            JOIN users u ON c.email = u.email 
                            WHERE c.etat='En attente2' 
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
                                    <form method='post' action='chefdepart_update.php'>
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
                    echo "<tr><td colspan='6'>Aucune demande de congé disponible</td></tr>";
                }

                $conn->close();
                ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- Bootstrap JS -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    <?php if (isset($_SESSION['toast_message'])): ?>
        <div class="toast-container position-fixed bottom-0 end-0 p-3">
            <div class="toast align-items-center text-white bg-<?php echo $_SESSION['toast_type']; ?> border-0" role="alert" aria-live="assertive" aria-atomic="true">
                <div class="d-flex">
                    <div class="toast-body">
                        <?php echo $_SESSION['toast_message']; ?>
                    </div>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="toast" aria-label="Close"></button>
                </div>
            </div>
        </div>
        <?php unset($_SESSION['toast_message']); unset($_SESSION['toast_type']); ?>
    <?php endif; ?>

    <script>
        document.addEventListener('DOMContentLoaded', function() {
            var toastElList = [].slice.call(document.querySelectorAll('.toast'))
            var toastList = toastElList.map(function (toastEl) {
              return new bootstrap.Toast(toastEl)
            })
            toastList.forEach(toast => toast.show());
        });
    </script>
</body>
</html>
