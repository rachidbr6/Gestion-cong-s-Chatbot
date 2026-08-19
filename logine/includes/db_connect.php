<?php
// db_connect.php
$host = "localhost";
$dbusername = "root";
$dbpassword = "";
$dbname = "gestion_conges";

$conn = new mysqli($host, $dbusername, $dbpassword, $dbname);
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}