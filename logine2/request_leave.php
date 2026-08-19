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

// Vérification du statut de l'utilisateur
$status = isset($_SESSION['status']) ? $_SESSION['status'] : '';

// Affichage pour débogage
echo "Statut de l'utilisateur : " . $status;

// Définir l'état de la demande en fonction du statut
if ($status === 'RH') {
    $etat = 'en attente3'; // État spécifique pour les demandes du RH
} elseif ($status === 'Chef_de_service') {
    $etat = 'en attente'; 
} elseif ($status === 'Chef_de_departement') {
    $etat = 'en attente2';  
} else {
    $etat = 'En cours'; // Statut par défaut pour les autres utilisateurs
}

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

// Vérification que la date de début ne dépasse pas la date de fin
if ($s_date > $e_date) {
    echo json_encode(["status" => "error", "message" => "La date de début ne peut pas dépasser la date de fin."]);
    exit();
}

// Calcul du nombre de jours ouvrables (excluant les samedis et dimanches)
$nbre_j = 0;
$interval = new DateInterval('P1D'); // Intervalle d'un jour
$daterange = new DatePeriod($s_date, $interval, $e_date->modify('+1 day')); // Créer une plage de dates

foreach ($daterange as $date) {
    // Si ce n'est ni un samedi (6) ni un dimanche (0), on l'ajoute
    if ($date->format('N') < 6) {
        $nbre_j++;
    }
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
    echo json_encode(["status" => "error", "message" => "Vous avez déjà une demande de congé qui se chevauche avec la période demandée."]);
    exit();
}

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

// Insérer la demande de congé dans la base de données
$query = "INSERT INTO conges (start_date, end_date, raison, etat, email) VALUES (?, ?, ?, ?, ?)";
$stmt = $conn->prepare($query);
$stmt->bind_param('sssss', $start_date, $end_date, $raison, $etat, $email);

if ($stmt->execute()) {
    echo json_encode(["status" => "success", "message" => "Votre demande de congé a été soumise avec succès."]);
} else {
    echo json_encode(["status" => "error", "message" => "Erreur lors de la soumission de la demande de congé."]);
}

$stmt->close();
$conn->close();
?>
