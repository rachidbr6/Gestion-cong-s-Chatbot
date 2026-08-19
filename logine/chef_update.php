<?php
session_start();
include_once("includes/db_connect.php");

if (!isset($_SESSION['email']) || $_SESSION['status'] !== 'Chef de Service') {
    header('Location: indexx.php');
    exit();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = $_POST['email'];
    $start_date = $_POST['start_date'];
    $end_date = $_POST['end_date'];
    $action = $_POST['action'];

    if ($action === 'approuver') {
        $etat = 'approuvé par Chef de Service';
    } elseif ($action === 'annuler') {
        $etat = 'annulé';
    }

    // Met à jour uniquement la demande spécifique en utilisant l'email, la date de début et la date de fin
    $query = "UPDATE conges SET etat=? WHERE email=? AND start_date=? AND end_date=?";
    $stmt = $conn->prepare($query);
    $stmt->bind_param('ssss', $etat, $email, $start_date, $end_date);
    $stmt->execute();

    header('Location: chef_dashboard.php');
    exit();
}

$conn->close();
?>
