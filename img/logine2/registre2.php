<?php
include_once("includes/db_connect.php");

$nom = $prenom = $email = $password = "";
$nomErr = $prenomErr = $emailErr = $passwordErr = "";
$success = false;

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $status = $_POST['status'];

    // Validate nom
    if (empty($_POST["nom"])) {
        $nomErr = "Nom is required";
    } else {
        $nom = test_input($_POST["nom"]);
    }

    // Validate prenom
    if (empty($_POST["prenom"])) {
        $prenomErr = "Prenom is required";
    } else {
        $prenom = test_input($_POST["prenom"]);
    }

    // Validate email
    if (empty($_POST["email"])) {
        $emailErr = "Email is required";
    } else {
        $email = test_input($_POST["email"]);
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $emailErr = "Invalid email format";
        }
    }

    // Validate password
    if (empty($_POST["password"])) {
        $passwordErr = "Password is required";
    } else {
        $password = test_input($_POST["password"]);
        if (strlen($password) < 8) {
            $passwordErr = "Password must be at least 8 characters long";
        }
    }

    // Check if there are no errors
    if (empty($nomErr) && empty($prenomErr) && empty($emailErr) && empty($passwordErr)) {
        $success = true;
        // Process the form data (e.g., save to a database)
        $query = "SELECT * FROM users WHERE email='$email'";
        $result = $conn->query($query);

        if ($result->num_rows > 0) {
            echo '
            <div class="alert alert-primary" role="alert">
                Ce mail existe déjà.
            </div>';
        } else {
            // Insert the data into the database
            if ($status == 'titulaire') $sold = 22;
            else $sold = 15;

            $query = "INSERT INTO users (nom, prenom, email, password, status, sold) VALUES ('$nom', '$prenom', '$email', '$password', '$status', $sold)";
            if ($conn->query($query) === TRUE) {
                header('Location: indexx.php');
            } else {
                echo "Erreur: " . $query . "<br>" . $conn->error;
            }
        }
    }
}

function test_input($data)
{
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
    </style>
</head>

<body>
    <div class="container">
        <div class="row justify-content-center">
            <div class="col-md-6 col-md-offset-3" align="center">
                <img src="image.jpg" alt="Logo" style="max-width: 150px; margin-bottom: 20px;">
                <div class="form-container">
                    <form action="<?php echo htmlspecialchars($_SERVER["PHP_SELF"]); ?>" method="post">
                        <div class="mb-3">
                            <label for="nom" class="form-label">Nom</label>
                            <input type="text" name="nom" id="nom"
                                class="form-control <?php echo !empty($nomErr) ? 'is-invalid' : ''; ?>"
                                value="<?php echo htmlspecialchars($nom); ?>">
                            <?php if (!empty($nomErr)): ?>
                                <div class="invalid-feedback">
                                    <?php echo $nomErr; ?>
                                </div>
                            <?php endif; ?>
                        </div>

                        <div class="mb-3">
                            <label for="prenom" class="form-label">Prénom</label>
                            <input type="text" name="prenom" id="prenom"
                                class="form-control <?php echo !empty($prenomErr) ? 'is-invalid' : ''; ?>"
                                value="<?php echo htmlspecialchars($prenom); ?>">
                            <?php if (!empty($prenomErr)): ?>
                                <div class="invalid-feedback">
                                    <?php echo $prenomErr; ?>
                                </div>
                            <?php endif; ?>
                        </div>

                        <div class="mb-3">
                            <label for="email" class="form-label">Email</label>
                            <input type="email" name="email" id="email"
                                class="form-control <?php echo !empty($emailErr) ? 'is-invalid' : ''; ?>"
                                value="<?php echo htmlspecialchars($email); ?>">
                            <?php if (!empty($emailErr)): ?>
                                <div class="invalid-feedback">
                                    <?php echo $emailErr; ?>
                                </div>
                            <?php endif; ?>
                        </div>

                        <div class="mb-3">
                            <label for="password" class="form-label">Mot de passe</label>
                            <input type="password" name="password" id="password"
                                class="form-control <?php echo !empty($passwordErr) ? 'is-invalid' : ''; ?>">
                            <?php if (!empty($passwordErr)): ?>
                                <div class="invalid-feedback">
                                    <?php echo $passwordErr; ?>
                                </div>
                            <?php endif; ?>
                        </div>
                        <div class="mb-3">
                            <select name="status" class="form-control" required>
                                <option value="titulaire">Titulaire</option>
                                <option value="stagiaire">Stagiaire</option>
                            </select>
                        </div>
                        <button type="submit" class="btn btn-primary">S'inscrire</button>
                    </form>
                    <div class="register-link mt-3">
                        <a href="indexx.php">Déjà un compte? Connexion</a>
                    </div>
                </div>
            </div>
        </div>
    </div>
</body>
</html>
