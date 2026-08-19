
<?php
session_start();
include_once("includes/db_connect.php");

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $email = $_POST['email'];
    $password = $_POST['password'];

    $query = "SELECT * FROM users WHERE email = ?";
    $stmt = $conn->prepare($query);
    $stmt->bind_param('s', $email);
    $stmt->execute();
    $result = $stmt->get_result();

    if ($result->num_rows > 0) {
        $user = $result->fetch_assoc();

        // Vérifier le mot de passe haché
        if (password_verify($password, $user['password'])) {
            $_SESSION['email'] = $user['email'];
            $_SESSION['nom'] = $user['nom'];
            $_SESSION['sold'] = $user['sold'];
            $_SESSION['status'] = $user['status'];

            // Redirection basée sur le statut
            if ($user['status'] === 'Chef_de_service') {
                header('Location: rh_dashboard.php');
            } elseif ($user['status'] === 'RH') {
                header('Location: chef_dashboard.php');
            } elseif ($user['status'] === 'Chef_de_departement') {
                header('Location: chefdepart_dashboard.php');
            } elseif ($user['status'] === 'Directeur') {
                header('Location: directeur_dashboard.php');
            } else {
                header('Location: employee.php');
            }
            exit();
        } else {
            $_SESSION['error_message'] = "Mot de passe incorrect.";
            header('Location: indexx.php');
            exit();
        }
    } else {
        $_SESSION['error_message'] = "Email non trouvé.";
        header('Location: indexx.php');
        exit();
    }

    $stmt->close();
    $conn->close();
}
?>
