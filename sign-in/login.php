
<?php
if($_SERVER["REQUEST_METHOD"] == "POST"){

  $email=$_POST['email'];
  $password=$_POST['password'];

  $host="localhost";
  $dbemail="root";
  $dbpassword="";
  $dbname="base de donné des empolyés";

  $conn= new mysqli($host,$dbusername,$dbpassword,$dbname);
  if($conn->connect_error){
    die("connection failed : ". $conn->connect_error);
  }
  $query = "SELECT *FROM regitration  WHERE email='$email' AND pasword='$password' ";
  $result= $conne->query($query);
  if($result->num_rows == 1){
    header("location: success.html");
    exit();

  }
  else{
    header("location: error.html");
    exit();
  }
  $conn->close();
}
?>
