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
    <style>
        /* Styles pour la notification toast */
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
    <div class="container">
        <h1>Bienvenue, <?php echo htmlspecialchars($nom); ?></h1>

        <p>Votre solde de congés : <?php echo htmlspecialchars($sold); ?> jours</p>

        <?php if ($sold > 0): ?>
            <h2>Demander un congé</h2>
            <form id="leaveForm" action="request_leave.php" method="post">
                <label for="start_date">Date de début :</label>
                <input type="date" id="start_date" name="start_date" required min="<?php echo date('Y-m-d'); ?>"><br><br>
                <label for="end_date">Date de fin :</label>
                <input type="date" id="end_date" name="end_date" required min="<?php echo date('Y-m-d'); ?>"><br><br>
                <label for="raison">Raison :</label>
                <select id="raison" name="raison" required>
                    <option value="congé de maternité">Congé de maternité</option>
                    <option value="congé de pèlerinage">Congé de pèlerinage</option>
                    <option value="congé de permanence">Congé de permanence</option>
                    <option value="congé de naissance">Congé de naissance</option>
                    <option value="congé de maladie">Congé de maladie</option>
                    <option value="congé annuel">Congé annuel</option>
                    <option value="congé de mariage">Congé de mariage</option>
                    <option value="congé de décès d'un membre de famille">Congé de décès d'un membre de famille</option>
                </select><br><br>
                <input type="submit" value="Demander un congé">
            </form>
        <?php else: ?>
            <p>Vous n'avez plus de jours de congé disponibles.</p>
        <?php endif; ?>

        <h2>Historique des congés</h2>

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
    </script>
</body>
</html>
