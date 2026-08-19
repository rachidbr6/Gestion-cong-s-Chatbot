<?php
session_start();
include_once("includes/db_connect.php");

if (!isset($_SESSION['email']) || $_SESSION['status'] !== 'Chef_de_service') {
    header('Location: indexx.php');
    exit();
}

$email = $_POST['email'];
$start_date = $_POST['start_date'];
$end_date = $_POST['end_date'];
$action = $_POST['action'];

// Vérifier que l'action est valide
if (!in_array($action, ['valider', 'rejeter'])) {
    header('Location: chef_dashboard.php');
    exit();
}

// Mettre à jour l'état de la demande
$etat = ($action === 'valider') ? 'Approuvé' : 'Rejeté';

$query = "UPDATE conges SET etat = ? WHERE email = ? AND start_date = ? AND end_date = ?";
$stmt = $conn->prepare($query);
$stmt->bind_param('ssss', $etat, $email, $start_date, $end_date);

if ($stmt->execute()) {
    if ($action === 'valider') {
        // Mettre à jour le solde des congés seulement si la demande est approuvée
        $query_sold = "SELECT sold FROM users WHERE email = ?";
        $stmt_sold = $conn->prepare($query_sold);
        $stmt_sold->bind_param('s', $email);
        $stmt_sold->execute();
        $result_sold = $stmt_sold->get_result();
        $row_sold = $result_sold->fetch_assoc();
        $sold = $row_sold['sold'];
        $nbre_j = (new DateTime($start_date))->diff(new DateTime($end_date))->days + 1; // Calculer le nombre de jours

        $new_sold = $sold - $nbre_j;
        $query_update = "UPDATE users SET sold = ? WHERE email = ?";
        $stmt_update = $conn->prepare($query_update);
        $stmt_update->bind_param('is', $new_sold, $email);
        $stmt_update->execute();
        $stmt_update->close();
    }
    $stmt->close();
    $conn->close();
    header("Location: chef_dashboard.php?action=$action");
} else {
    $stmt->close();
    $conn->close();
    header('Location: chef_dashboard.php');
}
?>
