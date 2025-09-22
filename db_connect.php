<?php
function connection() {
    $host = "localhost";
    $user = "root";
    $password = "";
    $database = "hfms_db";

    $conn = mysqli_connect($host, $user, $password, $database);

    if (mysqli_connect_errno()) {
        // Log the error to a file instead of displaying it to the user
        error_log("Failed to connect to MySQL: " . mysqli_connect_error(), 0);

        // Display a generic, user-friendly error message
        die("Connection to the database failed. Please try again later.");
    }

    return $conn; // Important: Return the connection object
}
?>