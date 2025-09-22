<?php
session_start();
include_once 'db_connect.php';
require_once 'post_to_gl.php';

// Check if the user is logged in and is an Accountant
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'Accountant') {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Access denied.']);
    exit();
}

$conn = connection();
$user_id = $_SESSION['user_id'];
$response = ['success' => false, 'message' => 'An unknown error occurred.'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $conn->begin_transaction();

    try {
        // Collect and sanitize form data
        $invoice_id = trim($_POST['invoice_id']);
        $customer_name = trim($_POST['customer_name']);
        $description = trim($_POST['description']);
        $amount = (float) $_POST['amount'];
        $due_date = $_POST['due_date'];

        // Validate data
        if (empty($invoice_id) || empty($customer_name) || !is_numeric($amount) || $amount <= 0 || empty($due_date)) {
            throw new Exception("Invalid data. Please fill in all required fields.");
        }
        
        // Step 1: Insert into `accounts_receivable` table
        // This creates the official AR record with 'Outstanding' status
        $sql_insert_ar = "INSERT INTO accounts_receivable (invoice_id, customer_name, description, amount, due_date, status) VALUES (?, ?, ?, ?, ?, 'Outstanding')";
        $stmt_ar = $conn->prepare($sql_insert_ar);
        if (!$stmt_ar) {
            throw new Exception("Failed to prepare AR statement: " . $conn->error);
        }
        $stmt_ar->bind_param("ssdsis", $invoice_id, $customer_name, $description, $amount, $due_date);
        $stmt_ar->execute();
        $accounts_receivable_id = $conn->insert_id;
        
        // Step 2: Post to the General Ledger
        // Debit: Accounts Receivable (Asset) to increase its balance
        // Credit: Revenue (Equity) to increase its balance
        $ar_account_id = 4; // Use the actual ID for 'Accounts Receivable' from your COA
        $revenue_account_id = 5; // Use the actual ID for 'Revenue' from your COA
        
        $gl_description = "Invoice " . htmlspecialchars($invoice_id) . " for " . htmlspecialchars($customer_name);
        $gl_lines = [
            ['account_id' => $ar_account_id, 'debit' => $amount, 'credit' => 0],
            ['account_id' => $revenue_account_id, 'debit' => 0, 'credit' => $amount]
        ];
        
        $gl_success = postToGL($conn, date('Y-m-d'), $gl_description, 'Accounts Receivable', $accounts_receivable_id, $gl_lines);
        
        if (!$gl_success) {
            throw new Exception("Failed to post transaction to General Ledger.");
        }

        // Step 3: Update the `accounts_receivable` record with the journal entry ID
        // This is crucial for linking the two tables
        $sql_update_ar = "UPDATE accounts_receivable SET journal_entry_id = ? WHERE id = ?";
        $stmt_update_ar = $conn->prepare($sql_update_ar);
        $stmt_update_ar->bind_param("ii", $journal_entry_id, $accounts_receivable_id);
        $stmt_update_ar->execute();

        // If all queries were successful, commit the transaction
        $conn->commit();
        $response = ['success' => true, 'message' => 'Accounts Receivable record created successfully!', 'ar_id' => $accounts_receivable_id];

    } catch (Exception $e) {
        // If any step failed, rollback all changes
        $conn->rollback();
        $response = ['success' => false, 'message' => $e->getMessage()];
    }
    
    $conn->close();

} else {
    $response = ['success' => false, 'message' => 'Invalid request method.'];
}

header('Content-Type: application/json');
echo json_encode($response);
?>