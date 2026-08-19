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
    $etat = 'en attente3'; // Statut par défaut
    if ($action === 'valider') {
        // Mettre à jour l'état du congé à "Approuvé"
        $update_query = "UPDATE conges SET etat='Approuvé' WHERE email=? AND start_date=? AND end_date=?";
        $stmt = $conn->prepare($update_query);
        $stmt->bind_param('sss', $email, $start_date, $end_date);

        if ($stmt->execute()) {
            // Mise à jour du solde des congés de l'utilisateur
            $get_user_query = "SELECT sold FROM users WHERE email=?";
            $stmt_user = $conn->prepare($get_user_query);
            $stmt_user->bind_param('s', $email);
            $stmt_user->execute();
            $result_user = $stmt_user->get_result();

            if ($result_user->num_rows > 0) {
                $user = $result_user->fetch_assoc();
                $sold = $user['sold'];

                // Calculer le nombre de jours de congé demandés
                $datetime1 = new DateTime($start_date);
                $datetime2 = new DateTime($end_date);
                $interval = $datetime1->diff($datetime2);
                $days_requested = $interval->days + 1;

                // Mettre à jour le solde
                $new_sold = $sold - $days_requested;
                $update_sold_query = "UPDATE users SET sold=? WHERE email=?";
                $stmt_update_sold = $conn->prepare($update_sold_query);
                $stmt_update_sold->bind_param('is', $new_sold, $email);
                $stmt_update_sold->execute();
            }

            // Afficher un message de succès
            $_SESSION['message'] = "La demande de congé a été approuvée et le solde a été mis à jour.";
        } else {
            // Afficher un message d'erreur
            $_SESSION['message'] = "Erreur lors de l'approbation de la demande.";
        }
    } elseif ($action === 'rejeter') {
        // Mettre à jour l'état du congé à "Annulé"
        $update_query = "UPDATE conges SET etat='Annulé' WHERE email=? AND start_date=? AND end_date=?";
        $stmt = $conn->prepare($update_query);
        $stmt->bind_param('sss', $email, $start_date, $end_date);

        if ($stmt->execute()) {
            // Afficher un message de succès
            $_SESSION['message'] = "La demande de congé a été rejetée.";
        } else {
            // Afficher un message d'erreur
            $_SESSION['message'] = "Erreur lors du rejet de la demande.";
        }
    }

    $stmt->close();
    $conn->close();
}

header('Location: chef_dashboard.php');
exit();
?>
