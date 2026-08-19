
<?php
session_start();
include_once("includes/db_connect.php");

// Vérifier si l'utilisateur est connecté et a le rôle de directeur
if (!isset($_SESSION['email']) || $_SESSION['status'] !== 'Directeur') {
    header('Location: indexx.php');
    exit();
}

$email = $_SESSION['email'];

// Traitement des actions de validation ou d'annulation
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && isset($_POST['email'])) {
    $request_email = $_POST['email'];
    $action = $_POST['action'];
    
    if ($action === 'validate') {
        $etat = 'Approuvé';
    } elseif ($action === 'cancel') {
        $etat = 'Annulé';
    } else {
        $etat = 'En attente3'; // État par défaut pour éviter les erreurs
    }

    // Mettre à jour l'état de la demande de congé
    $stmt = $conn->prepare("UPDATE conges SET etat = ? WHERE email = ?");
    $stmt->bind_param("ss", $etat, $request_email);
    
    if ($stmt->execute()) {
        $response = array('message' => 'Demande mise à jour avec succès.');
    } else {
        $response = array('message' => 'Erreur lors de la mise à jour de la demande.');
    }
    
    $stmt->close();
    $conn->close();

    // Retourner la réponse en JSON
    echo json_encode($response);
    exit();
}

// Déconnexion
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['logout'])) {
    session_unset();
    session_destroy();
    header('Location: indexx.php');
    exit();
}
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Tableau de bord Directeur</title>
    <link rel="stylesheet" href="style.css">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        body {
            padding-top: 70px;
        }

        header {
            position: fixed;
            top: 0;
            width: 100%;
            background-color: #f1f1f1;
            z-index: 1000;
            box-shadow: 0px 2px 5px rgba(0, 0, 0, 0.1);
            padding: 0px 0;
            text-align: center;
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 0 20px;
        }

        .container {
            padding-top: 100px;
        }

        #historique-conges-container {
            max-height: 400px;
            overflow-y: auto;
            border: 1px solid #ddd;
            border-radius: 5px;
            padding: 10px;
        }

        table {
            width: 100%;
            border-collapse: collapse;
        }

        th, td {
            border: 1px solid #ddd;
            padding: 8px;
            text-align: left;
        }

        th {
            background-color: #f2f2f2;
        }

        tr:nth-child(even) {
            background-color: #f9f9f9;
        }

        .toast {
            visibility: hidden;
            min-width: 250px;
            margin-left: -125px;
            background-color: #333;
            color: #fff;
            text-align: center;
            border-radius: 2px;
            position: fixed;
            z-index: 1;
            left: 50%;
            bottom: 30px;
            font-size: 17px;
            white-space: nowrap;
            padding: 16px;
            box-shadow: 0px 0px 12px 0px rgba(0,0,0,0.5);
        }

        .toast.show {
            visibility: visible;
            -webkit-animation: fadein 0.5s, fadeout 0.5s 2s;
            animation: fadein 0.5s, fadeout 0.5s 2s;
        }

        @-webkit-keyframes fadein {
            from { bottom: 0; opacity: 0; }
            to { bottom: 30px; opacity: 1; }
        }

        @keyframes fadein {
            from { bottom: 0; opacity: 0; }
            to { bottom: 30px; opacity: 1; }
        }

        @-webkit-keyframes fadeout {
            from { opacity: 1; }
            to { opacity: 0; }
        }

        @keyframes fadeout {
            from { opacity: 1; }
            to { opacity: 0; }
        }
    </style>
</head>
<body>
    <header>
        <h1>Tableau de bord Directeur</h1>
        <form method="post" style="display: inline;">
            <button type="submit" name="logout" class="btn btn-danger">Déconnexion</button>
        </form>
    </header>

    <div class="container">
        <h2>Demandes de Congé en Attente</h2>
        <div id="historique-conges-container">
            <table>
                <tr>
                    <th>Email</th>
                    <th>Date de début</th>
                    <th>Date de fin</th>
                    <th>Raison</th>
                    <th>Statut</th>
                    <th>Action</th>
                </tr>
                <?php
                $query = "SELECT * FROM conges WHERE etat = 'En attente3'";
                $stmt = $conn->prepare($query);
                $stmt->execute();
                $result = $stmt->get_result();

                if ($result->num_rows > 0) {
                    while ($row = $result->fetch_assoc()) {
                        echo "<tr>";
                        echo "<td>" . htmlspecialchars($row['email']) . "</td>";
                        echo "<td>" . htmlspecialchars($row['start_date']) . "</td>";
                        echo "<td>" . htmlspecialchars($row['end_date']) . "</td>";
                        echo "<td>" . htmlspecialchars($row['raison']) . "</td>";
                        echo "<td>" . htmlspecialchars($row['etat']) . "</td>";
                        echo "<td>
                                <button class='btn btn-success btn-sm' onclick='updateRequest(\"" . htmlspecialchars($row['email']) . "\", \"validate\")'>Valider</button>
                                <button class='btn btn-danger btn-sm' onclick='updateRequest(\"" . htmlspecialchars($row['email']) . "\", \"cancel\")'>Annuler</button>
                              </td>";
                        echo "</tr>";
                    }
                } else {
                    echo "<tr><td colspan='6'>Aucune demande de congé en attente.</td></tr>";
                }
                $stmt->close();
                ?>
            </table>
        </div>
    </div>

    <div id="toast" class="toast"></div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        function updateRequest(email, action) {
            if (confirm("Êtes-vous sûr de vouloir " + (action === "validate" ? "valider" : "annuler") + " cette demande de congé ?")) {
                fetch('directeur_dashboard.php', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/x-www-form-urlencoded',
                    },
                    body: new URLSearchParams({
                        'action': action,
                        'email': email
                    })
                })
                .then(response => response.json())
                .then(data => {
                    showToast(data.message);
                    if (data.message === 'Demande mise à jour avec succès.') {
                        setTimeout(() => location.reload(), 2000); // Recharger la page après 2 secondes
                    }
                })
                .catch(error => {
                    showToast('Erreur lors de la mise à jour de la demande.');
                    console.error('Error:', error);
                });
            }
        }

        function showToast(message) {
            const toast = document.getElementById('toast');
            toast.textContent = message;
            toast.classList.add('show');
            setTimeout(() => {
                toast.classList.remove('show');
            }, 3000); // La notification reste affichée pendant 3 secondes
        }
    </script>
</body>
</html>
