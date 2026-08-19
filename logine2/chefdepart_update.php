<?php
session_start();
include_once("includes/db_connect.php");

if (!isset($_SESSION['email']) || $_SESSION['status'] !== 'Chef_de_departement') {
    header('Location: indexx.php');
    exit();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['start_date']) && isset($_POST['end_date']) && isset($_POST['reason'])) {
        $email = $_SESSION['email'];
        $start_date = $_POST['start_date'];
        $end_date = $_POST['end_date'];
        $reason = $_POST['reason'];
  
        // Vérification des dates
        if ($start_date === NULL || $end_date === NULL) {
            $_SESSION['toast_message'] = 'Les dates de congé sont manquantes.';
            $_SESSION['toast_type'] = 'error';
            header('Location: chefdepart_dashboard.php');
            exit();
        }

        try {
            $s_date = new DateTime($start_date);
            $e_date = new DateTime($end_date);
        } catch (Exception $e) {
            $_SESSION['toast_message'] = 'Les dates fournies sont invalides.';
            $_SESSION['toast_type'] = 'error';
            header('Location: chefdepart_dashboard.php');
            exit();
        }

        // Vérification que la date de début ne dépasse pas la date de fin
        if ($s_date > $e_date) {
            $_SESSION['toast_message'] = 'La date de début ne peut pas dépasser la date de fin.';
            $_SESSION['toast_type'] = 'error';
            header('Location: chefdepart_dashboard.php');
            exit();
        }

        // Calcul du nombre de jours ouvrables (excluant les samedis et dimanches)
        $nbre_j = 0;
        $interval = new DateInterval('P1D');
        $daterange = new DatePeriod($s_date, $interval, $e_date->modify('+1 day'));

        foreach ($daterange as $date) {
            if ($date->format('N') < 6) {
                $nbre_j++;
            }
        }

        // Récupération du solde actuel du chef de département
        $query = "SELECT sold FROM users WHERE email=?";
        $stmt = $conn->prepare($query);
        $stmt->bind_param('s', $email);
        $stmt->execute();
        $result = $stmt->get_result();
        $row = $result->fetch_assoc();
        $sold = $row['sold'];
        $stmt->close();

        if ($nbre_j > $sold) {
            $_SESSION['toast_message'] = 'Vous n\'avez pas suffisamment de jours de congé disponibles.';
            $_SESSION['toast_type'] = 'error';
            header('Location: chefdepart_dashboard.php');
            exit();
        }

        // Vérification des chevauchements de dates
        $query_overlap = "SELECT COUNT(*) as overlap_count FROM conges WHERE email = ? AND ((start_date <= ? AND end_date >= ?) OR (start_date <= ? AND end_date >= ?))";
        $stmt_overlap = $conn->prepare($query_overlap);
        $stmt_overlap->bind_param('sssss', $email, $start_date, $start_date, $end_date, $end_date);
        $stmt_overlap->execute();
        $result_overlap = $stmt_overlap->get_result();
        $row_overlap = $result_overlap->fetch_assoc();
        $stmt_overlap->close();

        if ($row_overlap['overlap_count'] > 0) {
            $_SESSION['toast_message'] = 'Vous avez déjà une demande de congé qui se chevauche avec la période demandée.';
            $_SESSION['toast_type'] = 'error';
            header('Location: chefdepart_dashboard.php');
            exit();
        }

        // Insérer la demande de congé dans la base de données
        $query = "INSERT INTO conges (email, start_date, end_date, raison, etat, chefdivision_approval, department_head_approval, hr_head_approval) VALUES (?, ?, ?, ?, 'En cours', FALSE, FALSE, FALSE)";
        $stmt = $conn->prepare($query);
        $stmt->bind_param('ssss', $email, $start_date, $end_date, $reason);

        if ($stmt->execute()) {
            $_SESSION['toast_message'] = 'Votre demande de congé a été soumise avec succès.';
            $_SESSION['toast_type'] = 'success';
        } else {
            $_SESSION['toast_message'] = 'Erreur lors de la soumission de la demande de congé.';
            $_SESSION['toast_type'] = 'error';
        }

        $stmt->close();
    } elseif (isset($_POST['email']) && isset($_POST['start_date']) && isset($_POST['end_date']) && isset($_POST['action'])) {
        $email = $_POST['email'];
        $start_date = $_POST['start_date'];
        $end_date = $_POST['end_date'];
        $action = $_POST['action'];

        if ($action === 'valider') {
            $etat = 'en attente2';
        } elseif ($action === 'rejeter') {
            $etat = 'Rejeté';
        }

        $query = "UPDATE conges SET etat=? WHERE email=? AND start_date=? AND end_date=?";
        $stmt = $conn->prepare($query);
        $stmt->bind_param('ssss', $etat, $email, $start_date, $end_date);
        $stmt->execute();

        $_SESSION['toast_message'] = $action === 'valider' ? 'Demande validée, en attente de l\'approbation du chef de service.' : 'Demande rejetée.';
        $_SESSION['toast_type'] = $action === 'valider' ? 'success' : 'error';
    }

    header('Location: chefdepart_dashboard.php');
    exit();
}

$conn->close();
?>
