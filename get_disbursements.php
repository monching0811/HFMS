<?php
session_start();
include_once 'db_connect.php';

header('Content-Type: application/json');
$response = ['success' => false, 'message' => ''];

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    $response['message'] = 'Invalid request method.';
    echo json_encode($response);
    exit();
}

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'Accountant') {
    $response['message'] = 'Unauthorized access.';
    echo json_encode($response);
    exit();
}

$conn = connection();
$conn->begin_transaction();

try {
    $user_id = $_SESSION['user_id'];
    $request_id = isset($_POST['request_id']) && $_POST['request_id'] !== '' ? (int)$_POST['request_id'] : null;
    $description = trim($_POST['description']);
    $item_descriptions = $_POST['item_description'];
    $item_amounts = $_POST['item_amount'];
    $item_references = $_POST['item_reference'];

    // Calculate total amount
    $total_amount = 0;
    foreach ($item_amounts as $amount) {
        $total_amount += (float)$amount;
    }

    // Insert into disbursements table
    $sql_disbursement = "INSERT INTO disbursements (request_id, user_id, amount, description, status) VALUES (?, ?, ?, ?, 'Processed')";
    $stmt_disbursement = $conn->prepare($sql_disbursement);
    if (!$stmt_disbursement) {
        throw new Exception('Disbursement query preparation failed: ' . $conn->error);
    }
    $stmt_disbursement->bind_param("iids", $request_id, $user_id, $total_amount, $description);
    $stmt_disbursement->execute();
    $disbursement_id = $stmt_disbursement->insert_id;
    $stmt_disbursement->close();

    // Insert into disbursement_items table
    $sql_items = "INSERT INTO disbursement_items (disbursement_id, item_description, amount, reference_number) VALUES (?, ?, ?, ?)";
    $stmt_items = $conn->prepare($sql_items);
    if (!$stmt_items) {
        throw new Exception('Disbursement items query preparation failed: ' . $conn->error);
    }

    for ($i = 0; $i < count($item_descriptions); $i++) {
        $item_description = trim($item_descriptions[$i]);
        $item_amount = (float)$item_amounts[$i];
        $item_reference = trim($item_references[$i]);
        
        $stmt_items->bind_param("isds", $disbursement_id, $item_description, $item_amount, $item_reference);
        $stmt_items->execute();
    }
    $stmt_items->close();

    // Update request status if linked
    if ($request_id) {
        $sql_update_request = "UPDATE requests SET status = 'Disbursed' WHERE id = ?";
        $stmt_update_request = $conn->prepare($sql_update_request);
        if (!$stmt_update_request) {
            throw new Exception('Request update query preparation failed: ' . $conn->error);
        }
        $stmt_update_request->bind_param("i", $request_id);
        $stmt_update_request->execute();
        $stmt_update_request->close();
    }

    $conn->commit();
    $response['success'] = true;
    $response['message'] = 'Disbursement recorded and processed successfully.';
    $response['disbursement_id'] = $disbursement_id;

} catch (Exception $e) {
    $conn->rollback();
    $response['message'] = 'Failed to record disbursement: ' . $e->getMessage();
}

mysqli_close($conn);
echo json_encode($response);
?>