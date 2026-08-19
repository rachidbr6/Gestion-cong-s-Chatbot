<?php
session_start();
include_once("includes/db_connect.php");

if (!isset($_SESSION['email']) || $_SESSION['status'] !== 'Chef de Service') {
    header('Location: indexx.php');
    exit();
}
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Tableau de bord Chef de Service</title>
    <link rel="stylesheet" href="style.css">
</head>
<body>
    <div class="container">
        <h1>Bienvenue, Chef de Service</h1>

        <h2>Demandes de congé</h2>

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
            $query = "SELECT * FROM conges WHERE etat = 'approuvé par RH'";
            $result = $conn->query($query);

            if ($result->num_rows > 0) {
                while ($row = $result->fetch_assoc()) {
                    echo "<tr>";
                    echo "<td>" . htmlspecialchars($row['email']) . "</td>";
                    echo "<td>" . htmlspecialchars($row['start_date']) . "</td>";
                    echo "<td>" . htmlspecialchars($row['end_date']) . "</td>";
                    echo "<td>" . htmlspecialchars($row['raison']) . "</td>";
                    echo "<td>" . htmlspecialchars($row['etat']) . "</td>";
                    echo "<td>
                            <form method='post' action='chef_update.php'>
                                <input type='hidden' name='email' value='" . htmlspecialchars($row['email']) . "'>
                                <input type='hidden' name='start_date' value='" . htmlspecialchars($row['start_date']) . "'>
                                <input type='hidden' name='end_date' value='" . htmlspecialchars($row['end_date']) . "'>
                                <button type='submit' name='action' value='approuver'>Approuver</button>
                                <button type='submit' name='action' value='annuler'>Annuler</button>
                            </form>
                          </td>";
                    echo "</tr>";
                }
            } else {
                echo "<tr><td colspan='6'>Aucune demande de congé à traiter</td></tr>";
            }

            $conn->close();
            ?>
        </table>
    </div>
</body>
</html>
