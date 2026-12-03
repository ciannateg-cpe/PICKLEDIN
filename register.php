<?php
// connect database
include 'dbconnect.php';

// get form inputs
$email = $_POST['email'];
$pass = $_POST['pass'];
$username = $_POST['uname'];
$fname = $_POST['firstname'];
$mname = $_POST['middleinitial'];
$lname = $_POST['lastname'];
$mobile = $_POST['mnumber'];
$bday = $_POST['bday'];
$city = $_POST['city'];
$bio = $_POST['bio'];
$skill = $_POST['skill'];

// save new player to database
$sql = "INSERT INTO players (email, password, username, first_name, middle_initial, last_name, mobile_number, birth_date, city, bio, skill_level)
        VALUES ('$email', '$pass', '$username', '$fname', '$mname', '$lname', '$mobile', '$bday', '$city', '$bio', '$skill')";
$result = sqlsrv_query($connect, $sql);

if ($result == false) {
    die(print_r(sqlsrv_errors(), true));
}

// get new player id and start session
$sql2 = "SELECT MAX(player_id) AS PLAYERID FROM players";
$result2 = sqlsrv_query($connect, $sql2);
$playerarray = sqlsrv_fetch_array($result2);
$playerid = $playerarray['PLAYERID'];

$_SESSION['player_id'] = $playerid;

// upload file
$destination = "uploads/";
$filename = basename($_FILES['picture']['name']);
$targetfilepath = $destination . $filename;
$allowfile = array('jpg', 'png', 'jpeg', 'pdf', 'gif');
$filetype = pathinfo($targetfilepath, PATHINFO_EXTENSION);

if (in_array(strtolower($filetype), $allowfile)) {
    $finalfolder = move_uploaded_file($_FILES['picture']['tmp_name'], $targetfilepath);
    if ($finalfolder) {
        $sql3 = "INSERT INTO uploads (filename, filepath, date_uploaded, playerid)
                 VALUES ('$filename', '$targetfilepath', GETDATE(), '$playerid')";
        $result3 = sqlsrv_query($connect, $sql3);
    }
}

// go to player dashboard
header("Location: pdboard.php");
?>