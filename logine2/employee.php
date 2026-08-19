
<?php
session_start();
include_once("includes/db_connect.php");

// Vérifier si l'utilisateur est connecté
if (!isset($_SESSION['email'])) {
    header('Location: indexx.php');
    exit();
}

// Déconnexion
if (isset($_POST['logout'])) {
    session_unset();
    session_destroy();
    header('Location: indexx.php');
    exit();
}

$email = $_SESSION['email'];
$nom = isset($_SESSION['nom']) ? $_SESSION['nom'] : 'Nom non défini';
$sold = isset($_SESSION['sold']) ? $_SESSION['sold'] : 0;
$status = isset($_SESSION['status']) ? $_SESSION['status'] : '';

// Traitement du formulaire de demande de congé
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !isset($_POST['logout'])) {
    $start_date = $_POST['start_date'];
    $end_date = $_POST['end_date'];
    $raison = $_POST['raison'];

    // Vérifier la date de début et de fin
    if ($start_date > $end_date) {
        $response = array('message' => 'La date de début ne peut pas être après la date de fin.');
        echo json_encode($response);
        exit();
    }

    // Vérifier les chevauchements de congés existants
    $stmt = $conn->prepare("SELECT * FROM conges WHERE email = ? AND (
        (start_date <= ? AND end_date >= ?) OR
        (start_date <= ? AND end_date >= ?)
    )");
    $stmt->bind_param("sssss", $email, $end_date, $start_date, $start_date, $end_date);
    $stmt->execute();
    $result = $stmt->get_result();

    if ($result->num_rows > 0) {
        $response = array('message' => 'Vous avez déjà une demande de congé pour cette période.');
        $stmt->close();
        $conn->close();
        echo json_encode($response);
        exit();
    }

    $stmt->close();
// Définir l'état de la demande en fonction du statut
if ($status === 'Chef_de_service') {
    $etat = 'En attente';
} elseif ($status === 'Chef_de_departement') {
    $etat = 'En attente2';
} elseif ($status === 'RH') {
    $etat = 'En attente3';
} else {
    $etat = 'En cours';
}


    // Préparer la requête d'insertion
    $stmt = $conn->prepare("INSERT INTO conges (email, start_date, end_date, raison, etat) VALUES (?, ?, ?, ?, ?)");
    $stmt->bind_param("sssss", $email, $start_date, $end_date, $raison, $etat);

    if ($stmt->execute()) {
        $response = array('message' => 'Demande soumise avec succès.');
    } else {
        $response = array('message' => 'Erreur lors de la soumission de la demande.');
    }

    $stmt->close();
    $conn->close();

    // Retourner la réponse en JSON
    echo json_encode($response);
    exit();
}
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Tableau de bord Employé</title>
    <link rel="stylesheet" href="style.css">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        body {
            padding-top: 70px; /* Ajustez cette valeur en fonction de la hauteur de l'en-tête */
        }
        header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    padding: 10px 20px;
    background-color: #f1f1f1;
    position: fixed;
    top: 0;
    width: 100%;
    z-index: 1000;
    box-shadow: 0px 2px 5px rgba(0, 0, 0, 0.1);
}

      

        .container {
            padding-top: 100px; /* Augmentez cet espace pour éviter la superposition avec l'en-tête fixe */
        }

        #historique-conges-container {
            max-height: 200px; /* Réduire la hauteur maximale de la section historique */
            overflow-y: auto; /* Ajouter une barre de défilement verticale si nécessaire */
            border: 1px solid #ddd; /* Bordure autour de la section */
            border-radius: 5px; /* Coins arrondis pour un meilleur design */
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
<header class="d-flex justify-content-between align-items-center px-3">
    <div>
        <h1>Bienvenue, <?php echo htmlspecialchars($nom); ?></h1>
        <p>Votre solde de congés : <?php echo htmlspecialchars($sold); ?> jours</p>
    </div>
    <form method="post" action="employee.php" class="m-0">
        <button type="submit" name="logout" class="btn btn-danger">Déconnexion</button>
    </form>
</header>

       
    <div class="container">
        <div class="form-container">
            <?php if ($sold > 0): ?>
                <h2>.</h2>
                <h3>.</h3>
                <form id="leaveForm" action="employee.php" method="post">
                    <div class="mb-3">
                        <label for="start_date" class="form-label">Date de début :</label>
                        <input type="date" id="start_date" name="start_date" class="form-control" required min="<?php echo date('Y-m-d'); ?>">
                    </div>
                    <div class="mb-3">
                        <label for="end_date" class="form-label">Date de fin :</label>
                        <input type="date" id="end_date" name="end_date" class="form-control" required min="<?php echo date('Y-m-d'); ?>">
                    </div>
                    <div class="mb-3">
                        <label for="raison" class="form-label">Raison :</label>
                        <select id="raison" name="raison" class="form-select" required>
                            <option value="congé de maternité">Congé de maternité</option>
                            <option value="congé de pèlerinage">Congé de pèlerinage</option>
                            <option value="congé de permanence">Congé de permanence</option>
                            <option value="congé de naissance">Congé de naissance</option>
                            <option value="congé de maladie">Congé de maladie</option>
                            <option value="congé annuel">Congé annuel</option>
                        </select>
                    </div>
                    <button type="submit" class="btn btn-primary">Soumettre</button>
                </form>
            <?php else: ?>
                <p>Vous n'avez plus de jours de congé disponibles.</p>
            <?php endif; ?>
        </div>

        <h2>Historique des Congés</h2>
        <div id="historique-conges-container">
            <table>
                <thead>
                    <tr>
                        <th>Date de début</th>
                        <th>Date de fin</th>
                        <th>Raison</th>
                        <th>État</th>
                    </tr>
                </thead>
                <tbody>
                    <?php
                    $stmt = $conn->prepare("SELECT start_date, end_date, raison, etat FROM conges WHERE email = ?");
                    $stmt->bind_param("s", $email);
                    $stmt->execute();
                    $result = $stmt->get_result();

                    while ($row = $result->fetch_assoc()) {
                        echo "<tr>
                                <td>" . htmlspecialchars($row['start_date']) . "</td>
                                <td>" . htmlspecialchars($row['end_date']) . "</td>
                                <td>" . htmlspecialchars($row['raison']) . "</td>
                                <td>" . htmlspecialchars($row['etat']) . "</td>
                              </tr>";
                    }

                    $stmt->close();
                    ?>
                </tbody>
            </table>
        </div>
    </div>

    <div class="toast" id="toast"></div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        document.getElementById('leaveForm').addEventListener('submit', function(event) {
            event.preventDefault();

            var formData = new FormData(this);

            fetch('employee.php', {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                var toast = document.getElementById('toast');
                toast.textContent = data.message;
                toast.classList.add('show');

                setTimeout(function() {
                    toast.classList.remove('show');
                }, 3000);

                if (data.message === 'Demande soumise avec succès.') {
                    document.getElementById('leaveForm').reset();
                    setTimeout(function() {
                        location.reload();
                    }, 3000); // Recharge la page après 3 secondes
                }
            });
        });
    </script>
</body>
</html>
