<?php
session_start();
include_once 'db_connect.php';

// Check if the user is logged in and is an Accountant
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'Accountant') {
    http_response_code(403);
    echo "Unauthorized access.";
    exit();
}

$conn = connection();

// Check if the form was submitted
if ($_SERVER["REQUEST_METHOD"] == "POST") {
    // Get the invoice type from the hidden field in the form
    $invoice_type = $_POST['invoice_type'] ?? '';
    
    // Sanitize and get common form data
    $invoice_id = mysqli_real_escape_string($conn, $_POST['invoice_id'] ?? '');
    $description = mysqli_real_escape_string($conn, $_POST['description'] ?? '');
    $amount = $_POST['amount'] ?? 0;
    $due_date = $_POST['due_date'] ?? '';
    $user_id = $_SESSION['user_id'] ?? null;
    $status = mysqli_real_escape_string($conn, $_POST['status'] ?? 'Outstanding');
    
    if (empty($user_id)) {
        echo "Error: User session not found.";
        exit();
    }
    
    // Start a transaction
    $conn->begin_transaction();

    try {
        $source_id = null;
        $source_document_type = "";
        $gl_description = "";
        $update_sql = "";
        $debit_account_id = 0;
        $credit_account_id = 0;

        if ($invoice_type === 'ar') {
            $customer_name = mysqli_real_escape_string($conn, $_POST['payer_name'] ?? '');
            
            $sql = "INSERT INTO accounts_receivable (invoice_id, payer_name, description, amount, due_date, status, created_by_user_id) VALUES (?, ?, ?, ?, ?, ?, ?)";
            $stmt = $conn->prepare($sql);
            $stmt->bind_param("sssdssi", $invoice_id, $customer_name, $description, $amount, $due_date, $status, $user_id);
            $stmt->execute();
            $source_id = $stmt->insert_id;
            $source_document_type = "Accounts Receivable";
            $gl_description = "Invoice #{$invoice_id} to {$customer_name}";
            
            $debit_account_id = 1020; // Accounts Receivable
            $credit_account_id = 4000; // Revenue
            $update_sql = "UPDATE accounts_receivable SET gl_id = ? WHERE id = ?";

        } elseif ($invoice_type === 'ap') {
            $vendor_name = mysqli_real_escape_string($conn, $_POST['vendor'] ?? '');

            $sql = "INSERT INTO accounts_payable (invoice_id, vendor, description, amount, due_date, status, created_by_user_id) VALUES (?, ?, ?, ?, ?, ?, ?)";
            $stmt = $conn->prepare($sql);
            $stmt->bind_param("sssdssi", $invoice_id, $vendor_name, $description, $amount, $due_date, $status, $user_id);
            $stmt->execute();
            $source_id = $stmt->insert_id;
            $source_document_type = "Accounts Payable";
            $gl_description = "Invoice #{$invoice_id} from {$vendor_name}";
            
            $debit_account_id = 5000; // Expense
            $credit_account_id = 2010; // Accounts Payable
            $update_sql = "UPDATE accounts_payable SET gl_id = ? WHERE id = ?";

        } else {
            throw new Exception("Invalid invoice type provided.");
        }

        // Step 2: Create the General Ledger Entry
        $sql_gl = "INSERT INTO general_ledger (created_at, description, source_document_type, source_document_id, created_by) VALUES (CURDATE(), ?, ?, ?, ?)";
        $stmt_gl = $conn->prepare($sql_gl);
        $stmt_gl->bind_param("ssii", $gl_description, $source_document_type, $source_id, $user_id);
        $stmt_gl->execute();
        $gl_id = $stmt_gl->insert_id;

        // Step 3: Record General Ledger Line Items (Debit & Credit)
        $sql_debit = "INSERT INTO general_ledger_lines (journal_entry_id, account_id, debit, credit) VALUES (?, ?, ?, 0)";
        $stmt_debit = $conn->prepare($sql_debit);
        $stmt_debit->bind_param("iid", $gl_id, $debit_account_id, $amount);
        $stmt_debit->execute();

        $sql_credit = "INSERT INTO general_ledger_lines (journal_entry_id, account_id, debit, credit) VALUES (?, ?, 0, ?)";
        $stmt_credit = $conn->prepare($sql_credit);
        $stmt_credit->bind_param("iid", $gl_id, $credit_account_id, $amount);
        $stmt_credit->execute();

        // Step 4: Update the source table with the GL ID
        $stmt_update = $conn->prepare($update_sql);
        $stmt_update->bind_param("ii", $gl_id, $source_id);
        $stmt_update->execute();

        $conn->commit();
        
        echo "Invoice recorded successfully!";
        exit();

    } catch (Exception $e) {
        $conn->rollback();
        echo "Error: " . $e->getMessage();
        exit();
    }
} else {
    echo "Invalid request method.";
    exit();
}

$conn->close();
?>