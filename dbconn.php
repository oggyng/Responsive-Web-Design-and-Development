<?php
$hostname = "localhost";
$username = "root";
$password = "";
$database = "cpu_carpool";

date_default_timezone_set('Asia/Kuala_Lumpur');

if (!$conn = mysqli_connect($hostname, $username, $password, $database)) {
    die("Connection failed: " . mysqli_connect_error());
}