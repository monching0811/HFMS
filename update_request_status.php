<?php
// Start a session
session_start();
header('Content-Type: application/json');

// Include the database connection file
include_once 'db_connect.php';

// Check if the user is logged in and their role is 'Accountant'
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'Accountant') {
    echo json_encode(['success' => false, 'message' => 'Unauthorized access.']);
    exit();
}

$response = ['success' => false, 'message' => 'An unknown error occurred.'];
$conn = null;

if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST['request_id'], $_POST['status'])) {

    $conn = connection();

    $request_id = $_POST['request_id'];
    $new_status = $_POST['status'];
    $user_id = $_SESSION['user_id'];
    $comments = $_POST['comments'] ?? null;

    $valid_statuses = ['Approved', 'Rejected', 'On-Hold'];
    if (!in_array($new_status, $valid_statuses)) {
        $response['message'] = 'Invalid status provided.';
        echo json_encode($response);
        $conn->close();
        exit();
    }

    $conn->begin_transaction();

    try {
        // Step 1: Check the current status of the request
        $sql_check = "SELECT status FROM requests WHERE id = ?";
        $stmt_check = $conn->prepare($sql_check);
        if (!$stmt_check) {
            throw new Exception("Prepare statement failed: " . $conn->error);
        }
        $stmt_check->bind_param("i", $request_id);
        $stmt_check->execute();
        $result = $stmt_check->get_result();
        $current_status = $result->fetch_assoc()['status'] ?? null;
        $stmt_check->close();

        // If the request is not pending, return an appropriate message
        if ($current_status !== 'Pending') {
            $conn->rollback();
            $response['success'] = true;
            $response['message'] = "Request has already been processed.";
            echo json_encode($response);
            $conn->close();
            exit();
        }

        // 2. Update the request status
        $sql_update = "UPDATE requests SET status = ? WHERE id = ?";
        $stmt_update = $conn->prepare($sql_update);
        if (!$stmt_update) {
            throw new Exception("Prepare statement failed: " . $conn->error);
        }
        $stmt_update->bind_param("si", $new_status, $request_id);
        $stmt_update->execute();
        $stmt_update->close();

        // 3. Insert into request_history for audit trail
        $sql_history = "INSERT INTO request_history (request_id, user_id, action, comments) VALUES (?, ?, ?, ?)";
        $stmt_history = $conn->prepare($sql_history);
        if (!$stmt_history) {
            throw new Exception("Prepare statement failed: " . $conn->error);
        }
        $action_label = "Status updated to " . $new_status;
        $stmt_history->bind_param("iiss", $request_id, $user_id, $action_label, $comments);
        $stmt_history->execute();
        $stmt_history->close();

        // 4. Insert a notification for the employee
        $sql_get_user = "SELECT user_id FROM requests WHERE id = ?";
        $stmt_get_user = $conn->prepare($sql_get_user);
        if (!$stmt_get_user) {
            throw new Exception("Prepare statement failed: " . $conn->error);
        }
        $stmt_get_user->bind_param("i", $request_id);
        $stmt_get_user->execute();
        $request_owner = $stmt_get_user->get_result()->fetch_assoc()['user_id'];
        $stmt_get_user->close();

        $notification_message = "Your request (#{$request_id}) has been {$new_status}.";
        $sql_notification = "INSERT INTO notifications (user_id, message) VALUES (?, ?)";
        $stmt_notification = $conn->prepare($sql_notification);
        if (!$stmt_notification) {
            throw new Exception("Prepare statement failed: " . $conn->error);
        }
        $stmt_notification->bind_param("is", $request_owner, $notification_message);
        $stmt_notification->execute();
        $stmt_notification->close();

        // ❗ NEW: Add logic to create a disbursement record if the request is approved
        if ($new_status === 'Approved') {
            // Fetch details of the approved request
            $sql_fetch_request = "SELECT amount, description, user_id FROM requests WHERE id = ?";
            $stmt_fetch_request = $conn->prepare($sql_fetch_request);
            if (!$stmt_fetch_request) {
                throw new Exception("Prepare statement for fetching request failed: " . $conn->error);
            }
            $stmt_fetch_request->bind_param("i", $request_id);
            $stmt_fetch_request->execute();
            $request_details = $stmt_fetch_request->get_result()->fetch_assoc();
            $stmt_fetch_request->close();

            if ($request_details) {
                // Insert a new record into the disbursements table
                $disbursement_sql = "INSERT INTO disbursements (amount, source_module, source_id, description, request_id, created_by_user_id) VALUES (?, 'Request', ?, ?, ?, ?)";
                $disbursement_stmt = $conn->prepare($disbursement_sql);
                if (!$disbursement_stmt) {
                    throw new Exception("Prepare statement for disbursement failed: " . $conn->error);
                }
                $disbursement_stmt->bind_param("disii",
                    $request_details['amount'],
                    $request_id,
                    $request_details['description'],
                    $request_id,
                    $user_id // The accountant user ID
                );
                $disbursement_stmt->execute();
                $disbursement_stmt->close();
            }
        }

        // Commit the transaction
        $conn->commit();

        $response['success'] = true;
        $response['message'] = "Request status updated and history logged successfully.";

    } catch (Exception $e) {
        $conn->rollback();
        $response['message'] = 'Transaction failed: ' . $e->getMessage();
    }
} else {
    $response['message'] = 'Invalid request.';
}

if ($conn) {
    $conn->close();
}

session_write_close();

echo json_encode($response);
?>