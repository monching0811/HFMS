<?php
session_start();
header('Content-Type: application/json');

include_once 'db_connect.php';
require_once 'post_to_gl.php'; 
require_once 'update_balances.php';

ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

// Check if the user is logged in and is an Accountant
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'Accountant') {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Unauthorized access.']);
    exit();
}

$conn = connection();
$user_id = $_SESSION['user_id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Handling processing/cancelling an existing disbursement
    if (isset($_POST['action']) && isset($_POST['disbursement_id'])) {
        $action = $_POST['action'];
        $disbursement_id = (int)$_POST['disbursement_id'];

        $conn->begin_transaction();

        try {
            // Step 1: Get disbursement details and linked request info
            // NOTE: The LEFT JOIN with 'requests' is correct. This will get the expense_account_id
            // if the disbursement is linked to a request.
            $sql_get_disbursement = "
                SELECT 
                    d.request_id, 
                    d.amount, 
                    d.description,
                    d.status AS disbursement_status,
                    r.expense_account_id AS request_expense_account_id
                FROM disbursements d
                LEFT JOIN requests r ON d.request_id = r.id
                WHERE d.id = ? FOR UPDATE
            ";
            $stmt_get_disbursement = $conn->prepare($sql_get_disbursement);
            if (!$stmt_get_disbursement) {
                throw new Exception('Failed to prepare statement: ' . $conn->error);
            }
            $stmt_get_disbursement->bind_param("i", $disbursement_id);
            $stmt_get_disbursement->execute();
            $result = $stmt_get_disbursement->get_result();
            $disbursement_data = $result->fetch_assoc();
            $stmt_get_disbursement->close();

            if (!$disbursement_data) {
                throw new Exception("Disbursement record not found.");
            }

            $request_id = $disbursement_data['request_id'];
            $amount = $disbursement_data['amount'];
            $description = $disbursement_data['description'];
            $current_disbursement_status = $disbursement_data['disbursement_status'];
            $expense_account_id_from_request = $disbursement_data['request_expense_account_id'];

            if ($action === 'process') {
                if ($current_disbursement_status !== 'Pending') {
                    throw new Exception("Cannot process a disbursement that is not in 'Pending' status.");
                }

                // Step 2: Update disbursement and linked request status
                $sql_update_disbursement = "UPDATE disbursements SET status = 'Disbursed', processed_at = NOW() WHERE id = ?";
                $stmt_update_disbursement = $conn->prepare($sql_update_disbursement);
                $stmt_update_disbursement->bind_param("i", $disbursement_id);
                $stmt_update_disbursement->execute();
                $stmt_update_disbursement->close();

                if ($request_id) {
                    $sql_update_request = "UPDATE requests SET status = 'Disbursed' WHERE id = ?";
                    $stmt_update_request = $conn->prepare($sql_update_request);
                    $stmt_update_request->bind_param("i", $request_id);
                    $stmt_update_request->execute();
                    $stmt_update_request->close();
                }

                // Step 3: Post to General Ledger
                // Determine the correct expense account ID.
                $final_expense_account_id = null;
                if ($request_id) {
                    // It's a linked disbursement, use the ID from the request table
                    $final_expense_account_id = $expense_account_id_from_request;
                } else {
                    // It's a manual disbursement. We get the account ID from the `disbursement_items` table.
                    $sql_get_account_from_item = "SELECT expense_account_id FROM disbursement_items WHERE disbursement_id = ? LIMIT 1";
                    $stmt_get_account_from_item = $conn->prepare($sql_get_account_from_item);
                    $stmt_get_account_from_item->bind_param("i", $disbursement_id);
                    $stmt_get_account_from_item->execute();
                    $result_account_from_item = $stmt_get_account_from_item->get_result();
                    $account_data = $result_account_from_item->fetch_assoc();
                    $final_expense_account_id = $account_data['expense_account_id'] ?? null;
                    $stmt_get_account_from_item->close();
                }

                if (!$final_expense_account_id) {
                    throw new Exception("Expense account not provided for this disbursement.");
                }
                
                // Get the Cash/Bank account ID from database
                $sql_cash = "SELECT id FROM chart_of_accounts WHERE account_name = 'Cash in Bank'";
                $result_cash = $conn->query($sql_cash);
                $cash_account_id = $result_cash->fetch_assoc()['id'] ?? null;

                if (!$cash_account_id) {
                    throw new Exception("Cash in Bank account not found. Please check your Chart of Accounts.");
                }

                
                $source_document_type = "Disbursement";
                $gl_description = "Payment for: " . $description;
                
                $gl_lines = [
                    ['account_id' => $final_expense_account_id, 'debit' => $amount, 'credit' => 0.00],
                    ['account_id' => $cash_account_id, 'debit' => 0.00, 'credit' => $amount]
                ];

                if (!postToGL($conn, $gl_description, $source_document_type, $user_id, $gl_lines, $disbursement_id)) {
                    throw new Exception("Failed to post transaction to General Ledger.");
                }

                // Step 4: Update affected account balances
                updateAccountBalance($conn, $cash_account_id);
                updateAccountBalance($conn, $final_expense_account_id);

                echo json_encode(['success' => true, 'message' => 'Payment processed successfully and posted to GL.']);

            } elseif ($action === 'cancel') {
                if ($current_disbursement_status === 'Disbursed') {
                    throw new Exception("Cannot cancel a disbursement that has already been disbursed. Please create a reversing entry if needed.");
                }

                // Step 2: Update disbursement status
                $sql_update_disbursement = "UPDATE disbursements SET status = 'Cancelled', processed_at = NOW() WHERE id = ?";
                $stmt_update_disbursement = $conn->prepare($sql_update_disbursement);
                $stmt_update_disbursement->bind_param("i", $disbursement_id);
                $stmt_update_disbursement->execute();
                $stmt_update_disbursement->close();

                // Update the status of the linked request only if it exists
                if ($request_id) {
                    $sql_update_request = "UPDATE requests SET status = 'Approved' WHERE id = ?";
                    $stmt_update_request = $conn->prepare($sql_update_request);
                    $stmt_update_request->bind_param("i", $request_id);
                    $stmt_update_request->execute();
                    $stmt_update_request->close();
                }

                echo json_encode(['success' => true, 'message' => 'Disbursement successfully cancelled.']);
            }

            $conn->commit();

        } catch (Exception $e) {
            $conn->rollback();
            http_response_code(500);
            echo json_encode(['success' => false, 'message' => 'Error: ' . $e->getMessage()]);
        }
    }
    // Handling recording a new disbursement from the modal form
    else {
        $request_id = !empty($_POST['request_id']) ? (int)$_POST['request_id'] : null;
        $description = trim($_POST['description']);
        $item_descriptions = $_POST['item_description'];
        $item_amounts = $_POST['item_amount'];
        $item_references = $_POST['item_reference'];
        $expense_account_id_from_form = isset($_POST['expense_account_id']) ? (int)$_POST['expense_account_id'] : null;
        
        // **IMPORTANT:** Only check if expense_account_id is present if it's a manual disbursement.
        // Linked disbursements get their account ID from the request table.
        if (!$request_id && !$expense_account_id_from_form) {
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'Expense account is required for manual disbursement.']);
            exit();
        }

        $total_amount = array_sum($item_amounts);
        
        $conn->begin_transaction();
        
        try {
            // 1. Insert into disbursements table
            $sql_disbursement = "INSERT INTO disbursements (request_id, amount, description, status, created_by_user_id) VALUES (?, ?, ?, 'Pending', ?)";
            $stmt_disbursement = $conn->prepare($sql_disbursement);
            if (!$stmt_disbursement) {
                throw new Exception('Failed to prepare disbursement statement: ' . $conn->error);
            }
            $stmt_disbursement->bind_param("idsi", $request_id, $total_amount, $description, $user_id);
            $stmt_disbursement->execute();
            $disbursement_id = $stmt_disbursement->insert_id;
            $stmt_disbursement->close();
            
            if (!$disbursement_id) {
                throw new Exception('Failed to get new disbursement ID.');
            }
            
            // 2. Insert into disbursement_items table, including the expense_account_id
            $sql_items = "INSERT INTO disbursement_items (disbursement_id, item_description, amount, reference_number, expense_account_id) VALUES (?, ?, ?, ?, ?)";
            $stmt_items = $conn->prepare($sql_items);
            if (!$stmt_items) {
                throw new Exception('Failed to prepare items statement: ' . $conn->error);
            }
            
            for ($i = 0; $i < count($item_descriptions); $i++) {
                $item_description = $item_descriptions[$i];
                $item_amount = (float)$item_amounts[$i];
                $item_reference = $item_references[$i];
                
                // IMPORTANT: Use the expense_account_id_from_form variable here.
                $stmt_items->bind_param("isdsi", $disbursement_id, $item_description, $item_amount, $item_reference, $expense_account_id_from_form);
                $stmt_items->execute();
            }
            $stmt_items->close();

            // 3. Update request status to 'Pending Disbursement'
            if ($request_id) {
                $sql_update_request_status = "UPDATE requests SET status = 'Pending Disbursement' WHERE id = ?";
                $stmt_update_request_status = $conn->prepare($sql_update_request_status);
                $stmt_update_request_status->bind_param("i", $request_id);
                $stmt_update_request_status->execute();
                $stmt_update_request_status->close();
            }

            $conn->commit();
            echo json_encode(['success' => true, 'message' => 'Disbursement recorded successfully!', 'disbursement_id' => $disbursement_id]);
            
        } catch (Exception $e) {
            $conn->rollback();
            http_response_code(500);
            echo json_encode(['success' => false, 'message' => 'Error: ' . $e->getMessage()]);
        }
    }
} else {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Invalid request method.']);
}

mysqli_close($conn);
?>