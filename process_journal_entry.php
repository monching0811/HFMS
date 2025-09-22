<?php
session_start();
include_once 'db_connect.php';

// Include the reusable GL posting function
require_once 'post_to_gl.php';
require_once 'update_balances.php';

header('Content-Type: application/json');

// Check for POST request and user authentication
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !isset($_SESSION['user_id']) || $_SESSION['role'] !== 'Accountant') {
    echo json_encode(["success" => false, "message" => "Unauthorized access."]);
    exit();
}

$conn = connection();

// Get data from the POST request
$transaction_date = $_POST['transaction_date'];
$description = $_POST['description'];
$account_ids = $_POST['account_id'];
$debits = $_POST['debit'];
$credits = $_POST['credit'];
$source_document_type = $_POST['source_document_type'];

// Basic validation: ensure arrays are not empty and have the same number of elements
if (empty($account_ids) || count($account_ids) !== count($debits) || count($debits) !== count($credits)) {
    echo json_encode(["success" => false, "message" => "Invalid form data provided."]);
    exit();
}

// Prepare the lines for the GL function
$gl_lines = [];
for ($i = 0; $i < count($account_ids); $i++) {
    $account_id = intval($account_ids[$i]);
    $debit_amount = floatval($debits[$i]);
    $credit_amount = floatval($credits[$i]);

    // This is the CORRECTED LOGIC.
    // It processes each line from the form as a single entry,
    // ensuring a debit and credit are not applied to the same account.
    
    // Ensure that a line has either a debit or a credit, not both.
    if ($debit_amount > 0 && $credit_amount == 0) {
        $gl_lines[] = [
            'account_id' => $account_id,
            'debit' => $debit_amount,
            'credit' => 0.00
        ];
    } else if ($credit_amount > 0 && $debit_amount == 0) {
        $gl_lines[] = [
            'account_id' => $account_id,
            'debit' => 0.00,
            'credit' => $credit_amount
        ];
    }
}

// Sum debits and credits to ensure they balance
$total_debits = array_sum(array_column($gl_lines, 'debit'));
$total_credits = array_sum(array_column($gl_lines, 'credit'));

if (abs($total_debits - $total_credits) > 0.01) { // Using a small tolerance for floating point comparison
    echo json_encode(["success" => false, "message" => "Total debits do not equal total credits."]);
    exit();
}

// Get the user ID from the session
$created_by_user_id = $_SESSION['user_id'];

// Post the entry to the General Ledger
$gl_success = postToGL($conn, $transaction_date, $description, $source_document_type, $created_by_user_id, $gl_lines);

if ($gl_success) {
    // AFTER successful GL posting, update the balances for each affected account
    $affected_account_ids = array_unique(array_column($gl_lines, 'account_id'));
    foreach ($affected_account_ids as $accountId) {
        if (!updateAccountBalance($conn, $accountId)) {
            error_log("Failed to update account balance for ID: " . $accountId);
        }
    }

    echo json_encode(["success" => true, "message" => "Journal entry recorded successfully."]);
} else {
    echo json_encode(["success" => false, "message" => "Failed to save journal entry. Please try again."]);
}

$conn->close();
exit();
?>