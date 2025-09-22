<?php
session_start();
include_once 'db_connect.php';

// Check if the user is logged in and is an Accountant
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'Accountant') {
    header("Location: login.php");
    exit();
}

$conn = connection();

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $department_id = $_POST['department_id'];
    $allocated_amount = $_POST['allocated_amount'];
    $fiscal_year = $_POST['fiscal_year'];

    // Check if a budget already exists for this department and fiscal year
    $check_sql = "SELECT COUNT(*) FROM budgets WHERE department_id = ? AND fiscal_year = ?";
    $check_stmt = $conn->prepare($check_sql);
    $check_stmt->bind_param("is", $department_id, $fiscal_year);
    $check_stmt->execute();
    $check_result = $check_stmt->get_result();
    $row = $check_result->fetch_array();
    $count = $row[0];
    $check_stmt->close();

    if ($count > 0) {
        // Budget already exists, send an error response
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'message' => 'A budget already exists for this department and fiscal year.']);
    } else {
        // No existing budget, proceed with insertion
        $insert_sql = "INSERT INTO budgets (department_id, allocated_amount, fiscal_year) VALUES (?, ?, ?)";
        $insert_stmt = $conn->prepare($insert_sql);
        $insert_stmt->bind_param("ids", $department_id, $allocated_amount, $fiscal_year);

        if ($insert_stmt->execute()) {
            // Success, send a success response
            header('Content-Type: application/json');
            echo json_encode(['success' => true, 'message' => 'New budget added successfully!']);
        } else {
            // Insertion failed, send an error response
            header('Content-Type: application/json');
            echo json_encode(['success' => false, 'message' => 'Error adding budget: ' . $conn->error]);
        }

        $insert_stmt->close();
    }
} else {
    // Not a POST request
    http_response_code(405); // Method Not Allowed
    echo json_encode(['success' => false, 'message' => 'Invalid request method.']);
}

mysqli_close($conn);
?>