<?php
session_start();
include_once("includes/db_connect.php");

if (!isset($_SESSION['email']) || $_SESSION['status'] != 'RH') {
    header('Location: indexx.php');
    exit();
}

if (isset($_GET['action']) && isset($_GET['id'])) {
    $action = $_GET['action'];
    $email = $_GET['email'];

    if ($action == 'approve') {
        $new_status = 'Approuvé';
    } elseif ($action == 'reject') {
        $new_status = 'Rejeté';
    } else {
        die("Action non reconnue.");
    }

    $update_query = "UPDATE conges SET etat=? WHERE email=?";
    $stmt = $conn->prepare($update_query);
    $stmt->bind_param('si', $new_status, $id);
    $stmt->execute();
    $stmt->close();

    header('Location: rh_dashboard.php');
    exit();
}

$conn->close();
?>
