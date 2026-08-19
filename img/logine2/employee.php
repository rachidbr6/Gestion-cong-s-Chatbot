<?php
session_start();
include_once("includes/db_connect.php");

if (!isset($_SESSION['email'])) {
    header('Location: indexx.php');
    exit();
}

$email = $_SESSION['email'];
$nom = isset($_SESSION['nom']) ? $_SESSION['nom'] : 'Nom non défini';
$sold = isset($_SESSION['sold']) ? $_SESSION['sold'] : 0;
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
            position: fixed;
            top: 0;
            width: 100%;
            background-color: #f1f1f1;
            z-index: 1000;
            box-shadow: 0px 2px 5px rgba(0, 0, 0, 0.1);
            padding: 0px 0;
            text-align: center;
        }
        .container {
            padding-top: 80px; /* Espacement pour éviter la superposition avec l'en-tête fixe */
        }
        .form-container {
            margin-bottom: 20px; /* Espacement en bas */
        }
        #historique-conges-container {
            max-height: 300px; /* Hauteur maximale de la section historique */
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
    <header>
        <h1>Bienvenue, <?php echo htmlspecialchars($nom); ?></h1>
        <p>Votre solde de congés : <?php echo htmlspecialchars($sold); ?> jours</p>
    </header>

    <div class="container">
        <div class="form-container">
            <?php if ($sold > 0): ?>
                <h2>Demander un congé</h2>
                <form id="leaveForm" action="request_leave.php" method="post">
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
                            <option value="congé de mariage">Congé de mariage</option>
                            <option value="congé de décès d'un membre de famille">Congé de décès d'un membre de famille</option>
                        </select>
                    </div>
                    <button type="submit" class="btn btn-primary">Demander un congé</button>
                </form>
            <?php else: ?>
                <p>Vous n'avez plus de jours de congé disponibles.</p>
            <?php endif; ?>
        </div>

        <h2>Historique des congés</h2>
        <div id="historique-conges-container">
            <table>
                <tr>
                    <th>Date de début</th>
                    <th>Date de fin</th>
                    <th>Raison</th>
                    <th>Statut</th>
                </tr>
                <?php
                $query = "SELECT * FROM conges WHERE email = ?";
                $stmt = $conn->prepare($query);
                if ($stmt === false) {
                    die("Erreur de préparation de la requête : " . $conn->error);
                }
                $stmt->bind_param('s', $email);
                $stmt->execute();
                $result = $stmt->get_result();

                if ($result->num_rows > 0) {
                    while ($row = $result->fetch_assoc()) {
                        echo "<tr>";
                        echo "<td>" . htmlspecialchars($row['start_date']) . "</td>";
                        echo "<td>" . htmlspecialchars($row['end_date']) . "</td>";
                        echo "<td>" . htmlspecialchars($row['raison']) . "</td>";
                        echo "<td>" . htmlspecialchars($row['etat']) . "</td>";
                        echo "</tr>";
                    }
                } else {
                    echo "<tr><td colspan='4'>Aucun congé trouvé</td></tr>";
                }

                $stmt->close();
                $conn->close();
                ?>
            </table>
        </div>
    </div>

    <!-- Toast Notification -->
    <div id="toast" class="toast"></div>

    <script>
        document.getElementById('leaveForm').addEventListener('submit', function(event) {
            event.preventDefault(); // Prevent the form from submitting normally

            var formData = new FormData(this);

            fetch('request_leave.php', {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                var toast = document.getElementById('toast');
                toast.textContent = data.message;
                toast.className = 'toast show';
                setTimeout(() => { toast.className = toast.className.replace('show', ''); }, 3000);
            });
        });

        // Vérifier que la date de début ne dépasse pas la date de fin
        document.getElementById('end_date').addEventListener('change', function() {
            var startDate = document.getElementById('start_date').value;
            var endDate = document.getElementById('end_date').value;

            if (startDate && endDate && startDate > endDate) {
                alert("La date de début ne peut pas dépasser la date de fin.");
                document.getElementById('end_date').value = ""; // Réinitialise la date de fin
            }
        });
    </script>
</body>
</html>
