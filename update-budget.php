<?php
session_start();
include_once 'db_connect.php';

// Set the content type to JSON immediately
header('Content-Type: application/json');

// Check if the user is an Accountant and the request is a POST
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'Accountant' || $_SERVER["REQUEST_METHOD"] !== "POST") {
    echo json_encode(['success' => false, 'message' => 'Unauthorized access or invalid request method.']);
    exit();
}

$conn = connection();

// Check if the required POST data exists
if (!isset($_POST['budget_id']) || !isset($_POST['allocated_amount'])) {
    echo json_encode(['success' => false, 'message' => 'Invalid form submission: Missing data.']);
    exit();
}

$budget_id = filter_input(INPUT_POST, 'budget_id', FILTER_VALIDATE_INT);
$new_allocated_amount = filter_input(INPUT_POST, 'allocated_amount', FILTER_VALIDATE_FLOAT);

// Basic validation
if ($budget_id === false || $new_allocated_amount === false || $new_allocated_amount < 0) {
    echo json_encode(['success' => false, 'message' => 'Invalid amount or ID entered. Please enter a valid number.']);
    exit();
}

$sql_update = "UPDATE budgets SET allocated_amount = ? WHERE id = ?";
$stmt_update = $conn->prepare($sql_update);

if ($stmt_update) {
    $stmt_update->bind_param("di", $new_allocated_amount, $budget_id);
    if ($stmt_update->execute()) {
        echo json_encode(['success' => true, 'message' => 'Budget updated successfully!']);
    } else {
        echo json_encode(['success' => false, 'message' => 'Error updating budget: ' . $stmt_update->error]);
    }
    $stmt_update->close();
} else {
    echo json_encode(['success' => false, 'message' => 'Failed to prepare the SQL statement: ' . $conn->error]);
}

$conn->close();
exit();
?>