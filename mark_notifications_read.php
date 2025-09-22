<?php
session_start();
include_once 'db_connect.php';

header('Content-Type: application/json');

$response = ['success' => false, 'message' => 'Not logged in.'];

if (!isset($_SESSION['user_id']) || !isset($_SESSION['role'])) {
    echo json_encode($response);
    exit();
}

$user_id = $_SESSION['user_id'];
$user_role = $_SESSION['role'];
$conn = connection();

// Mark notifications as read for the specific user or for their role
$sql = "UPDATE notifications SET is_read = 1 WHERE (user_id = ? OR recipient_role = ?) AND is_read = 0";
$stmt = $conn->prepare($sql);
$stmt->bind_param("is", $user_id, $user_role);

if ($stmt->execute()) {
    $response['success'] = true;
    $response['message'] = 'Notifications marked as read.';
} else {
    $response['message'] = 'Failed to update notifications.';
}

$stmt->close();
$conn->close();

echo json_encode($response);
?>