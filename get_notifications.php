<?php
session_start();
include_once 'db_connect.php';

header('Content-Type: application/json');

$response = ['success' => false, 'notifications' => [], 'count' => 0];

if (!isset($_SESSION['user_id']) || !isset($_SESSION['role'])) {
    echo json_encode($response);
    exit();
}

$user_id = $_SESSION['user_id'];
$user_role = $_SESSION['role'];
$conn = connection();

// Check for notifications for the specific user OR for their role
$sql = "SELECT * FROM notifications WHERE (user_id = ? OR recipient_role = ?) AND is_read = 0 ORDER BY created_at DESC";
$stmt = $conn->prepare($sql);
$stmt->bind_param("is", $user_id, $user_role);
$stmt->execute();
$result = $stmt->get_result();

$notifications = [];
while ($row = $result->fetch_assoc()) {
    $notifications[] = $row;
}

$response['success'] = true;
$response['notifications'] = $notifications;
$response['count'] = count($notifications);

$stmt->close();
$conn->close();

echo json_encode($response);
?>