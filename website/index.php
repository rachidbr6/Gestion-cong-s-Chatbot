
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Document</title>
</head>
<body>
    <form action="index.php" mathod="post">
    <label>x : </label><br>
    <input type="text" name="x"><br>
    <label>y: </label><br>
    <input type="y" name="y"><br>
    <input type="submit" value ="calculate"><br>
    

    </form>
</body>
</html> 
<?php 
 $x= $_POST["x"];
 $y=$_POST["y"];
 $total=null;
 $total=null;
 $total=$x * $y ;
  echo $x ;





?>