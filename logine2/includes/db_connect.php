<?php
$servername = "localhost"; // ou votre serveur
$username = "root"; // nom d'utilisateur
$password = ""; // mot de passe (vide si vous utilisez XAMPP)
$dbname = "gestion_conges"; // nom de la base de données

// Créer une connexion
$conn = new mysqli($servername, $username, $password, $dbname);

// Vérifier la connexion
if ($conn->connect_error) {
    die("Échec de la connexion à la base de données: " . $conn->connect_error);
}
?>
