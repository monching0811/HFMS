<?php
include_once 'db_connect.php';

if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['request_id'])) {
    $conn = connection();
    $request_id = (int)$_POST['request_id'];
    $new_status = 'Disbursed';

    $sql = "UPDATE requests SET status = ? WHERE id = ?";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("si", $new_status, $request_id);

    if ($stmt->execute()) {
        echo json_encode(["success" => true, "message" => "Request status updated to Disbursed."]);
    } else {
        echo json_encode(["success" => false, "message" => "Error updating status: " . $conn->error]);
    }

    $stmt->close();
    $conn->close();
}
?>