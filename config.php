<?php

session_start();
date_default_timezone_set("America/Boise");

$host = "localhost";
$user = "root";
$pass = "";
$db   = "campus_giving_portal";

$conn = new mysqli($host, $user, $pass, $db);

if ($conn->connect_error) {
    die("Failed to connect to DB: " . $conn->connect_error);
}

?>