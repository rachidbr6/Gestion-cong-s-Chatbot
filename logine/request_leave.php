<?php
session_start();
include_once("includes/db_connect.php");

if (!isset($_SESSION['email'])) {
    header('Location: indexx.php');
    exit();
}

error_reporting(E_ALL);
ini_set('display_errors', 1);

$email = $_SESSION['email'];
$start_date = isset($_POST['start_date']) ? $_POST['start_date'] : NULL;
$end_date = isset($_POST['end_date']) ? $_POST['end_date'] : NULL;
$raison = isset($_POST['raison']) ? $_POST['raison'] : NULL;
$etat = 'en cours'; // Statut par défaut

// Vérification des dates
if ($start_date === NULL || $end_date === NULL) {
    echo json_encode(["status" => "error", "message" => "Les dates de congé sont manquantes."]);
    exit();
}

try {
    $s_date = new DateTime($start_date);
    $e_date = new DateTime($end_date);
} catch (Exception $e) {
    echo json_encode(["status" => "error", "message" => "Les dates fournies sont invalides."]);
    exit();
}

$nbre_j = $s_date->diff($e_date)->days + 1; // Ajouter 1 jour pour inclure le jour de départ

// Récupération du solde actuel de l'employé
$query = "SELECT sold FROM users WHERE email=?";
$stmt = $conn->prepare($query);
$stmt->bind_param('s', $email);
$stmt->execute();
$result = $stmt->get_result();
$row = $result->fetch_assoc();
$sold = $row['sold'];
$stmt->close();

if ($nbre_j > $sold) {
    echo json_encode(["status" => "error", "message" => "Vous n'avez pas suffisamment de jours de congé disponibles."]);
    exit();
}

// Vérification des chevauchements
$check_query = "SELECT * FROM conges WHERE email = ? AND (start_date <= ? AND end_date >= ?)";
$stmt = $conn->prepare($check_query);
$stmt->bind_param('sss', $email, $end_date, $start_date);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows > 0) {
    echo json_encode(["status" => "error", "message" => "Vous avez déjà une demande de congé qui se chevauche avec la période demandée."]);
    exit();
}

// Calcul du nouveau solde
$rest = $sold - $nbre_j;

// Insertion de la demande de congé
$insert_query = "INSERT INTO conges (email, start_date, end_date, raison, etat) VALUES (?, ?, ?, ?, ?)";
$stmt = $conn->prepare($insert_query);
$stmt->bind_param('sssss', $email, $start_date, $end_date, $raison, $etat);
$stmt->execute();
$stmt->close();

// Mise à jour du solde dans la base de données
$update_query = "UPDATE users SET sold=? WHERE email=?";
$stmt = $conn->prepare($update_query);
$stmt->bind_param('is', $rest, $email);
$stmt->execute();
$stmt->close();

// Mise à jour du solde en session
$_SESSION['sold'] = $rest;

echo json_encode(["status" => "success", "message" => "Votre demande de congé a été soumise avec succès."]);
$conn->close();
?>
