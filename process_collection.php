<?php
session_start();
include_once 'db_connect.php';

// Check user role
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'Accountant') {
    echo "<script>alert('Unauthorized access.'); window.location.href='index.php';</script>";
    exit();
}

$conn = connection();
$user_id = $_SESSION['user_id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    
    // Check if the request is for a manual collection (from collection.php)
    if (isset($_POST['payer_name']) && isset($_POST['amount']) && !isset($_POST['ar_id'])) {
        
        $payer_name = $_POST['payer_name'];
        $payer_type = $_POST['payer_type'] ?? 'Other';
        $date_received = $_POST['date_received'] ?? date('Y-m-d');
        $amount = $_POST['amount'];
        $payment_method = $_POST['payment_method'] ?? 'Cash';
        $reference_number = $_POST['reference_number'] ?? null;
        $description = $_POST['description'] ?? "Manual collection from " . $payer_name;

        // Basic validation
        if (empty($payer_name) || empty($amount) || !is_numeric($amount) || $amount <= 0) {
            echo "<script>alert('Error: Invalid data provided.'); window.location.href='collection.php';</script>";
            exit();
        }
        
        $conn->begin_transaction();

        try {
            // Insert into collections table
            $sql_collection = "INSERT INTO collections (payer_name, payer_type, date_received, amount, payment_method, reference_number, description, created_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?)";
            $stmt_collection = $conn->prepare($sql_collection);
            $stmt_collection->bind_param("sssdsssi", $payer_name, $payer_type, $date_received, $amount, $payment_method, $reference_number, $description, $user_id);
            $stmt_collection->execute();
            $collection_id = $stmt_collection->insert_id;

            // Create General Ledger Entry
            $gl_description = "Manual Collection from " . $payer_name . ". Amount: " . number_format($amount, 2);
            $source_document_type = "Collection";

            $sql_gl = "INSERT INTO general_ledger (created_at, description, source_document_type, source_document_id, created_by) VALUES (NOW(), ?, ?, ?, ?)";
            $stmt_gl = $conn->prepare($sql_gl);
            $stmt_gl->bind_param("ssii", $gl_description, $source_document_type, $collection_id, $user_id);
            $stmt_gl->execute();
            $journal_entry_id = $stmt_gl->insert_id;

            // Update the collections table with the new journal_entry_id
            $sql_update_collection = "UPDATE collections SET journal_entry_id = ? WHERE id = ?";
            $stmt_update_collection = $conn->prepare($sql_update_collection);
            $stmt_update_collection->bind_param("ii", $journal_entry_id, $collection_id);
            $stmt_update_collection->execute();

            // Record GL Line Items (Debit Cash, Credit Income/Sales)
            $cash_account_id = 1010; // Assuming Cash account ID
            $income_account_id = 4010; // Assuming Service Income account ID

            $sql_debit_gl_line = "INSERT INTO general_ledger_lines (journal_entry_id, account_id, debit, credit) VALUES (?, ?, ?, 0)";
            $stmt_debit_gl_line = $conn->prepare($sql_debit_gl_line);
            $stmt_debit_gl_line->bind_param("iid", $journal_entry_id, $cash_account_id, $amount);
            $stmt_debit_gl_line->execute();

            $sql_credit_gl_line = "INSERT INTO general_ledger_lines (journal_entry_id, account_id, debit, credit) VALUES (?, ?, 0, ?)";
            $stmt_credit_gl_line = $conn->prepare($sql_credit_gl_line);
            $stmt_credit_gl_line->bind_param("iid", $journal_entry_id, $income_account_id, $amount);
            $stmt_credit_gl_line->execute();

            $conn->commit();
            echo "<script>alert('Manual collection recorded successfully!'); window.location.href='collection.php';</script>";

        } catch (Exception $e) {
            $conn->rollback();
            echo "<script>alert('Error recording manual collection: " . $e->getMessage() . "'); window.location.href='collection.php';</script>";
        }
        
    // Apply the fix here for AR payment
    } elseif (isset($_POST['ar_id']) && isset($_POST['collection_amount'])) {
        $ar_id = intval($_POST['ar_id']);
        $collection_amount = floatval($_POST['collection_amount']);
        $payment_method = $_POST['payment_method'] ?? 'Cash';
        $reference_number = $_POST['reference_number'] ?? null;
        
        $conn->begin_transaction();
        
        try {
            // Step 1: Fetch Accounts Receivable details with the new 'amount_paid' column
            $sql_ar = "SELECT invoice_id, payer_name, amount, amount_paid FROM accounts_receivable WHERE id = ?";
            $stmt_ar = $conn->prepare($sql_ar);
            $stmt_ar->bind_param("i", $ar_id);
            $stmt_ar->execute();
            $result_ar = $stmt_ar->get_result();
            $ar_record = $result_ar->fetch_assoc();

            if (!$ar_record) {
                throw new Exception('AR record not found.');
            }

            $remaining_balance = $ar_record['amount'] - $ar_record['amount_paid'];
            if ($collection_amount > $remaining_balance) {
                throw new Exception("Collection amount exceeds outstanding balance.");
            }
            
            $new_amount_paid = $ar_record['amount_paid'] + $collection_amount;
            $new_status = ($new_amount_paid >= $ar_record['amount']) ? 'Paid' : 'Partially Paid';
            
            // Step 2: Update Accounts Receivable table, adding to 'amount_paid' and changing 'status'
            $sql_update_ar = "UPDATE accounts_receivable SET amount_paid = ?, status = ? WHERE id = ?";
            $stmt_update_ar = $conn->prepare($sql_update_ar);
            $stmt_update_ar->bind_param("dsi", $new_amount_paid, $new_status, $ar_id);
            $stmt_update_ar->execute();

            // Step 3: Insert into collections table
            $payer_name = $ar_record['payer_name'];
            $invoice_id = $ar_record['invoice_id'];
            $description = "Collection for AR ID #$ar_id (Invoice #$invoice_id)";
            $payer_type = "Accounts Receivable";
            
            $sql_collection = "INSERT INTO collections (ar_invoice_id, amount, payment_method, reference_number, payer_name, payer_type, description, created_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?)";
            $stmt_collection = $conn->prepare($sql_collection);
            $stmt_collection->bind_param("issssssi", $ar_id, $collection_amount, $payment_method, $reference_number, $payer_name, $payer_type, $description, $user_id);
            $stmt_collection->execute();
            $collection_id = $stmt_collection->insert_id;
            
            // Step 4: Create General Ledger Entry
            $gl_description = "Collection for AR ID #$ar_id (Invoice #$invoice_id)";
            $source_document_type = "Collection";

            $sql_gl = "INSERT INTO general_ledger (created_at, description, source_document_type, source_document_id, created_by) VALUES (NOW(), ?, ?, ?, ?)";
            $stmt_gl = $conn->prepare($sql_gl);
            $stmt_gl->bind_param("ssii", $gl_description, $source_document_type, $collection_id, $user_id);
            $stmt_gl->execute();
            $journal_entry_id = $stmt_gl->insert_id;

            // Step 5: Update the collections table with the new journal_entry_id
            $sql_update_collection = "UPDATE collections SET journal_entry_id = ? WHERE id = ?";
            $stmt_update_collection = $conn->prepare($sql_update_collection);
            $stmt_update_collection->bind_param("ii", $journal_entry_id, $collection_id);
            $stmt_update_collection->execute();
            
            // Step 6: Record GL Line Items (Debit Cash, Credit Accounts Receivable)
            $cash_account_id = 1010; // Assuming Cash account ID
            $ar_account_id = 1020; // Assuming Accounts Receivable account ID

            $sql_debit_gl_line = "INSERT INTO general_ledger_lines (journal_entry_id, account_id, debit, credit) VALUES (?, ?, ?, 0)";
            $stmt_debit_gl_line = $conn->prepare($sql_debit_gl_line);
            $stmt_debit_gl_line->bind_param("iid", $journal_entry_id, $cash_account_id, $collection_amount);
            $stmt_debit_gl_line->execute();

            $sql_credit_gl_line = "INSERT INTO general_ledger_lines (journal_entry_id, account_id, debit, credit) VALUES (?, ?, 0, ?)";
            $stmt_credit_gl_line = $conn->prepare($sql_credit_gl_line);
            $stmt_credit_gl_line->bind_param("iid", $journal_entry_id, $ar_account_id, $collection_amount);
            $stmt_credit_gl_line->execute();

            $conn->commit();
            echo "<script>alert('Payment of ₱" . number_format($collection_amount, 2) . " recorded successfully for AR ID #$ar_id.'); window.location.href='ap_ar.php';</script>";
            
        } catch (Exception $e) {
            $conn->rollback();
            echo "<script>alert('Error processing payment: " . $e->getMessage() . "'); window.location.href='ap_ar.php';</script>";
        }

    } else {
        echo "<script>alert('Invalid request. Missing data.'); window.location.href='ap_ar.php';</script>";
    }
} else {
    echo "<script>alert('Method not allowed.'); window.location.href='ap_ar.php';</script>";
}

$conn->close();
?>