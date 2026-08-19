<?php
session_start();
include 'includes/db_connect.php';

// Vérifiez si l'utilisateur est connecté, sinon redirigez-le vers la page de connexion
if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

// Récupérer les informations de l'employé connecté
$user_id = $_SESSION['user_id'];
$stmt = $pdo->prepare('SELECT * FROM registration WHERE id = :id');
$stmt->execute(['id' => $user_id]);
$user = $stmt->fetch();

// Récupérer les demandes de congé de l'employé
$stmt = $pdo->prepare('SELECT * FROM demandes_conges WHERE user_id = :user_id');
$stmt->execute(['user_id' => $user_id]);
$demandes = $stmt->fetchAll();
?>

<!doctype html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <title>Tableau de Bord</title>
    <link href="assets/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        .container {
            margin-top: 50px;
        }
        .form-demand {
            margin-bottom: 20px;
        }
        .demandes-table {
            margin-top: 20px;
        }
    </style>
</head>
<body>
    <div class="container">
        <h1>Bienvenue, <?= htmlspecialchars($user['nom']) ?></h1>
        <p>Email: <?= htmlspecialchars($user['email']) ?></p>
        <p>État de l'employé: <?= htmlspecialchars($user['etat_de_employe']) ?></p>

        <h2>Faire une nouvelle demande</h2>
        <form class="form-demand" action="nouvelle_demande.php" method="post">
            <div class="form-group">
                <label for="date_debut">Date de début:</label>
                <input type="date" class="form-control" id="date_debut" name="date_debut" required>
            </div>
            <div class="form-group">
                <label for="date_fin">Date de fin:</label>
                <input type="date" class="form-control" id="date_fin" name="date_fin" required>
            </div>
            <button type="submit" class="btn btn-primary">Soumettre</button>
        </form>

        <h2>Mes demandes précédentes</h2>
        <table class="table demandes-table">
            <thead>
                <tr>
                    <th>ID</th>
                    <th>Date de début</th>
                    <th>Date de fin</th>
                    <th>Statut</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($demandes as $demande): ?>
                <tr>
                    <td><?= htmlspecialchars($demande['id']) ?></td>
                    <td><?= htmlspecialchars($demande['date_debut']) ?></td>
                    <td><?= htmlspecialchars($demande['date_fin']) ?></td>
                    <td><?= htmlspecialchars($demande['statut']) ?></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</body>
</html>
