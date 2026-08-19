<?php
// Connexion à la base de données
$host = "localhost";
$dbusername = "root";
$dbpassword = "";
$dbname = "base de donné des empolyés";

$conn = new mysqli($host, $dbusername, $dbpassword, $dbname);
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

// Récupérer les données du formulaire
$nom = $_POST['nom'];
$prenom = $_POST['prenom'];
$email = $_POST['email'];
$password = $_POST['password'];

//validation ici
$pattern = '/^(?=.*[a-z])(?=.*[A-Z])(?=.*\d).{8,}$/'; 
  
if (preg_match($pattern, $password)) { 
    echo "Valid Password"; 
} else { 
    echo "Invalid Password"; 
    die();
} 

if (filter_var($email, FILTER_VALIDATE_EMAIL)) {
    echo "Email address '$email' is considered valid.\n";
} else {
    echo "Email address '$email' is considered invalid.\n";
    die();
}



///

// Vérifier si l'utilisateur existe déjà
$query = "SELECT * FROM regitration2 WHERE email='$email'";
$result = $conn->query($query);

if ($result->num_rows > 0) {
    echo "Cet email est déjà utilisé.";
} else {
    

    // Insérer les données dans la base de données
    $query = "INSERT INTO regitration2 (nom, prénom, email, password, status) VALUES ('$nom', '$prenom', '$email', '$password', 'en cours')";

    if ($conn->query($query) === TRUE) {
        echo "Inscription réussie.";
        header('Location: indexx.html');
    } else {
        echo "Erreur: " . $query . "<br>" . $conn->error;
    }
}

$conn->close();
?>





