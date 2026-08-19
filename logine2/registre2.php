<?php
include_once("includes/db_connect.php");

$nom = $prenom = $email = $password = "";
$nomErr = $prenomErr = $emailErr = $passwordErr = "";
$success = false;

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $status = $_POST['status'];

    // Validation du nom
    if (empty($_POST["nom"])) {
        $nomErr = "Le nom est requis.";
    } else {
        $nom = test_input($_POST["nom"]);
    }

    // Validation du prénom
    if (empty($_POST["prenom"])) {
        $prenomErr = "Le prénom est requis.";
    } else {
        $prenom = test_input($_POST["prenom"]);
    }

    // Validation de l'email
    if (empty($_POST["email"])) {
        $emailErr = "L'email est requis.";
    } else {
        $email = test_input($_POST["email"]);
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $emailErr = "Format d'email invalide.";
        }
    }

    // Validation du mot de passe
    if (empty($_POST["password"])) {
        $passwordErr = "Le mot de passe est requis.";
    } else {
        $password = test_input($_POST["password"]);
        if (strlen($password) < 8) {
            $passwordErr = "Le mot de passe doit contenir au moins 8 caractères.";
        } elseif (!preg_match("/[A-Z]/", $password)) {
            $passwordErr = "Le mot de passe doit contenir au moins une lettre majuscule.";
        } elseif (!preg_match("/[\W]/", $password)) { // \W correspond à tout caractère qui n'est pas une lettre ou un chiffre
            $passwordErr = "Le mot de passe doit contenir au moins un symbole.";
        }
    }

    // Vérification des erreurs
    if (empty($nomErr) && empty($prenomErr) && empty($emailErr) && empty($passwordErr)) {
        $success = true;

        // Vérifier si l'email existe déjà dans la base de données
        $query = "SELECT * FROM users WHERE email='$email'";
        $result = $conn->query($query);

        if ($result->num_rows > 0) {
            echo '
            <div class="alert alert-warning" role="alert">
                Cet email existe déjà. Veuillez utiliser un autre email.
            </div>';
        } else {
            // Hachage du mot de passe
            $hashed_password = password_hash($password, PASSWORD_DEFAULT);

            // Définir le solde en fonction du statut
            $sold = ($status == 'Titulaire') ? 22 : 15;

            // Insérer les données dans la base de données
            $query = "INSERT INTO users (nom, prenom, email, password, status, sold) 
                      VALUES ('$nom', '$prenom', '$email', '$hashed_password', '$status', $sold)";
            if ($conn->query($query) === TRUE) {
                header('Location: registre2.php'); // Redirection vers la page de gestion
            } else {
                echo "Erreur: " . $conn->error;
            }
        }
    }
}

function test_input($data) {
    $data = trim($data);
    $data = stripslashes($data);
    $data = htmlspecialchars($data);
    return $data;
}
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.0.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <script src="https://cdn.jsdelivr.net/npm/@popperjs/core@2.9.2/dist/umd/popper.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.0.2/dist/js/bootstrap.min.js"></script>
    <title>Inscription</title>
    <style>
        body {
            background-color: #f0f8ff;
            color: #003366;
        }

        .container {
            margin-top: 150px;
        }

        .form-container {
            max-width: 500px;
            margin: 0 auto;
        }

        input {
            max-width: 300px;
            min-width: 300px;
            margin-bottom: 15px;
        }

        .btn-primary {
            width: 300px;
        }

        .register-link {
            margin-top: 15px;
        }

        .form-text {
            font-size: 0.875rem;
            color: #6c757d;
        }

        .sidebar {
            height: 100vh;
            width: 250px;
            position: fixed;
            top: 0;
            left: 0;
            background-color: #343a40;
            color: white;
            padding-top: 20px;
        }

        .sidebar a {
            padding: 15px;
            text-decoration: none;
            font-size: 18px;
            color: white;
            display: block;
        }

        .sidebar a:hover {
            background-color: #575d63;
        }

        .content {
            margin-left: 260px;
            padding: 20px;
        }
    </style>
</head>
<body>
    <div class="sidebar">
        <a href="chef_dashboard.php?etat=en_attente">Demandes en attente</a>
        <a href="chef_dashboard.php?etat=approuvees">Demandes approuvées</a>
        <a href="chef_dashboard.php?etat=rejetees">Demandes rejetées</a>
        <a href="chef_dashboard.php?section=employes">Liste des employés</a>
        <a href="registre2.php">Ajouter un employé</a>
        <a href="indexx.php" class="logout-btn">Déconnexion</a>
    </div>

    <div class="content">
        <div class="container">
            <div class="row justify-content-center">
                <div class="col-md-6 col-md-offset-3" align="center">
                    <img src="image.jpg" alt="Logo" style="max-width: 150px; margin-bottom: 20px;">
                    <div class="form-container">
                        <form action="<?php echo htmlspecialchars($_SERVER["PHP_SELF"]); ?>" method="post">
                            <div class="mb-3">
                                <label for="nom" class="form-label">Nom</label>
                                <input type="text" name="nom" id="nom" class="form-control <?php echo !empty($nomErr) ? 'is-invalid' : ''; ?>" value="<?php echo htmlspecialchars($nom); ?>">
                                <?php if (!empty($nomErr)): ?>
                                    <div class="invalid-feedback"><?php echo $nomErr; ?></div>
                                <?php endif; ?>
                            </div>

                            <div class="mb-3">
                                <label for="prenom" class="form-label">Prénom</label>
                                <input type="text" name="prenom" id="prenom" class="form-control <?php echo !empty($prenomErr) ? 'is-invalid' : ''; ?>" value="<?php echo htmlspecialchars($prenom); ?>">
                                <?php if (!empty($prenomErr)): ?>
                                    <div class="invalid-feedback"><?php echo $prenomErr; ?></div>
                                <?php endif; ?>
                            </div>

                            <div class="mb-3">
                                <label for="email" class="form-label">Email</label>
                                <input type="email" name="email" id="email" class="form-control <?php echo !empty($emailErr) ? 'is-invalid' : ''; ?>" value="<?php echo htmlspecialchars($email); ?>">
                                <?php if (!empty($emailErr)): ?>
                                    <div class="invalid-feedback"><?php echo $emailErr; ?></div>
                                <?php endif; ?>
                                <div class="form-text">Veuillez entrer une adresse email valide.</div>
                            </div>

                            <div class="mb-3">
                                <label for="password" class="form-label">Mot de passe</label>
                                <input type="password" name="password" id="password" class="form-control <?php echo !empty($passwordErr) ? 'is-invalid' : ''; ?>">
                                <?php if (!empty($passwordErr)): ?>
                                    <div class="invalid-feedback"><?php echo $passwordErr; ?></div>
                                <?php endif; ?>
                                <div class="form-text">Votre mot de passe doit contenir au moins 8 caractères, une lettre majuscule et un symbole.</div>
                            </div>

                            <div class="mb-3">
                                <label for="status" class="form-label">Statut</label>
                                <select name="status" class="form-control" required>
                                    <option value="stagiaire">Stagiaire</option>
                                    <option value="Titulaire">Titulaire</option>
                                    <option value="RH">RH</option>
                                    <option value="Chef_de_service">Chef de service</option>
                                    <option value="Chef_de_departement">Chef de département</option>
                                    <option value="Directeur">Directeur</option>
                                    <option value="Chef_de_division">Chef de division</option>
                                </select>
                            </div>

                            <button type="submit" class="btn btn-primary">S'inscrire</button>

                            <div class="register-link">
                                <p>Vous avez déjà un compte? <a href="indexx.php">Se connecter</a></p>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </div>
</body>
</html>
