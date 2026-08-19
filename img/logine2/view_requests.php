<?php
session_start();

if (!isset($_SESSION['email'])) {
    header('Location: login.html');
    exit();
}

$conn = new mysqli('localhost', 'root', '', 'base de donné des employés');

if ($conn->connect_error) {
    die("Connexion échouée: " . $conn->connect_error);
}

$email = $_SESSION['email'];

$sql = "SELECT * FROM requests WHERE email='$email'";
$result = $conn->query($sql);

if ($result->num_rows > 0) {
    echo "<h1>Vos Demandes</h1>";
    while ($row = $result->fetch_assoc()) {
        echo "<p>" . $row['demande'] . "</p>";
    }
} else {
    echo "Aucune demande trouvée";
}

$conn->close();
?>
