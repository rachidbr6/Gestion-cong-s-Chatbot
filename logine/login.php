<?php
session_start();
include_once("includes/db_connect.php");

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $email = $_POST['email'];
    $password = $_POST['password'];

    $query = "SELECT * FROM users WHERE email=? AND password=?";
    $stmt = $conn->prepare($query);
    $stmt->bind_param('ss', $email, $password);
    $stmt->execute();
    $result = $stmt->get_result();

    if ($result->num_rows === 1) {
        $user = $result->fetch_assoc();
        $_SESSION['email'] = $user['email'];
        $_SESSION['status'] = $user['status'];

        if ($user['status'] == 'RH') {
            header('Location: rh_dashboard.php');
        } else {
            header('Location: employee.php');
        }
        exit();
    } else {
        echo "Identifiants incorrects.";
    }

    $stmt->close();
    $conn->close();
}
?>
