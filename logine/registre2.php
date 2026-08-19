<?php
include_once("includes/db_connect.php");

$nom = $prenom = $email = $password = "";
$nomErr = $prenomErr = $emailErr = $passwordErr = "";
$success = false;
if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $status=$_POST['status'];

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
                    ce mail existe deja 
            </div>
           
           ';
        } else {
            
        
            // Insérer les données dans la base de données
            if($status=='titulaire')
               $sold=22;
            else 
            $sold= 15;
                  
            $query = "INSERT INTO users (nom, prenom, email,password, status, sold) VALUES ('$nom', '$prenom', '$email', '$password', '$status',$sold)";
            if ($conn->query($query) === TRUE) {
                echo "Inscription réussie.";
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
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Form Validation with Bootstrap</title>
    <!-- Bootstrap CSS -->


    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        .form-container {
            max-width: 500px;
            margin: 0 auto;
            margin-top: 100px;
        }
    </style>
</head>

<body>

    <div class="container">

        <div class="form-container">
            <?php if ($success): ?>
                
            <?php

                $nomErr = $prenomErr = $emailErr = $passwordErr = "" ;
                $success=false;

            endif; ?>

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
                    <label for="prenom" class="form-label">Prenom</label>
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
                    <label for="password" class="form-label">Password</label>
                    <input type="password" name="password" id="password"
                        class="form-control <?php echo !empty($passwordErr) ? 'is-invalid' : ''; ?>">
                    <?php if (!empty($passwordErr)): ?>
                        <div class="invalid-feedback">
                            <?php echo $passwordErr; ?>
                        </div>
                    <?php endif; ?>
                </div>
                <select name="status" class="form-control" required>
                        <option value="titulaire">Titulaire</option>
                        <option value="stagiaire">Stagiaire</option>
                    </select><br/>

                <button type="submit" class="btn btn-primary w-100">Submit</button>
            </form>
        </div>
    </div>

    

    <!-- Bootstrap JS and dependencies -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>

   
</body>

</html>