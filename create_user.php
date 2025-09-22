<?php
// Include the database connection file
include_once 'db_connect.php';

// Call the connection() function to get the database connection object
$conn = connection();

// Define user details for the accountant
$username = 'accountant_user';
$password = 'password123'; // REMINDER: CHANGE THIS TO A SECURE PASSWORD
$full_name = 'Accountant User';
$email = 'accountant@hfms.com';
$role = 'Accountant';
$department_id = NULL; // Accountants don't need a specific department ID
$status = 'Active';

// Hash the password
$password_hash = password_hash($password, PASSWORD_DEFAULT);

// Prepare the SQL statement
$sql = "INSERT INTO Users (username, password_hash, full_name, email, role, department_id, status) VALUES (?, ?, ?, ?, ?, ?, ?)";
$stmt = $conn->prepare($sql);
$stmt->bind_param("sssssis", $username, $password_hash, $full_name, $email, $role, $department_id, $status);

// Execute the statement
if ($stmt->execute()) {
    echo "New accountant user created successfully!";
} else {
    echo "Error: " . $stmt->error;
}

$stmt->close();
$conn->close();
?>