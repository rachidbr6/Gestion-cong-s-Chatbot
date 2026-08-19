<?php
session_start();
include_once("includes/db_connect.php");

if (!isset($_SESSION['email']) || $_SESSION['status'] !== 'RH') {
    header('Location: indexx.php');
    exit();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = $_POST['email'];
    $start_date = $_POST['start_date'];
    $end_date = $_POST['end_date'];
    $action = $_POST['action'];

    if ($action === 'valider') {
        $etat = 'en attente'; // Changer le statut en "En attente" après validation RH

    } elseif ($action === 'rejeter') {
        $etat = 'Rejeté'; // Changer le statut en "Rejeté" si rejeté par RH
    }

    // Utiliser l'email, la date de début et la date de fin pour identifier la demande unique
    $query = "UPDATE conges SET etat=? WHERE email=? AND start_date=? AND end_date=?";
    $stmt = $conn->prepare($query);
    $stmt->bind_param('ssss', $etat, $email, $start_date, $end_date);
    $stmt->execute();

    $_SESSION['toast_message'] = $action === 'valider' ? 'Demande validée, en attente de l\'approbation du chef de service.' : 'Demande rejetée.';
    $_SESSION['toast_type'] = $action === 'valider' ? 'success' : 'error';

    header('Location: rh_dashboard.php');
    exit();
}

$conn->close();
?>
