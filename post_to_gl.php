<?php
// post_to_gl.php

// Ensure db_connect.php is included as it provides the database connection object.
if (!function_exists('connection')) {
    include_once 'db_connect.php';
}

/**
 * Posts a transaction to the General Ledger.
 *
 * @param mysqli $conn The database connection object.
 * @param string $description A description of the transaction.
 * @param string $source_document_type The source document type.
 * @param int $user_id The ID of the user creating the entry.
 * @param array $lines An array of arrays, where each inner array contains
 * 'account_id', 'debit', and 'credit' amounts.
 * @param int|null $source_document_id The ID of the source document (e.g., Disbursement ID).
 * @return bool True on success, false on failure.
 */
function postToGL($conn, $description, $source_document_type, $user_id, $lines, $source_document_id = null) {
    // Start a transaction to ensure data integrity.
    $conn->begin_transaction();

    try {
        // Log the start of the process
        error_log("Attempting to post to GL for user ID: " . $user_id);

        // Step 1: Insert the main journal entry record into the general_ledger table
        // We will now use NOW() to automatically get the correct timestamp.
        $stmt_gl = $conn->prepare("INSERT INTO general_ledger (created_at, description, source_document_type, source_document_id, created_by) VALUES (NOW(), ?, ?, ?, ?)");
        
        if ($stmt_gl === false) {
            error_log("General Ledger Prepare failed: " . $conn->error);
            throw new Exception("General Ledger Prepare failed: " . $conn->error);
        }
        
        // We no longer pass $transaction_date, so the bind_param types must be adjusted.
        $stmt_gl->bind_param("ssii", $description, $source_document_type, $source_document_id, $user_id);
        
        if (!$stmt_gl->execute()) {
            error_log("General Ledger Execute failed: " . $stmt_gl->error);
            throw new Exception("General Ledger Execute failed: " . $stmt_gl->error);
        }
        
        // Log the successful insertion of the main entry
        $journal_entry_id = $conn->insert_id;
        error_log("Main journal entry inserted with ID: " . $journal_entry_id);

        $stmt_gl->close();

        // Step 2: Insert the individual debit and credit lines into the general_ledger_lines table
        $stmt_gl_lines = $conn->prepare("INSERT INTO general_ledger_lines (journal_entry_id, account_id, debit, credit) VALUES (?, ?, ?, ?)");
        
        if ($stmt_gl_lines === false) {
            error_log("GL Lines Prepare failed: " . $conn->error);
            throw new Exception("GL Lines Prepare failed: " . $conn->error);
        }
        
        foreach ($lines as $line) {
            $account_id = $line['account_id'];
            $debit = $line['debit'];
            $credit = $line['credit'];
            
            error_log("Processing line for account ID: {$account_id}, Debit: {$debit}, Credit: {$credit}");
            
            $stmt_gl_lines->bind_param("iidd", $journal_entry_id, $account_id, $debit, $credit);
            
            if (!$stmt_gl_lines->execute()) {
                error_log("GL Lines Execute failed for account {$account_id}: " . $stmt_gl_lines->error);
                throw new Exception("GL Lines Execute failed: " . $stmt_gl_lines->error);
            }
        }
        $stmt_gl_lines->close();
        
        // If all steps were successful, commit the transaction
        $conn->commit();
        error_log("Transaction committed successfully.");
        return true;

    } catch (Exception $e) {
        // If any step failed, rollback the transaction
        $conn->rollback();
        // Return the actual error message for immediate debugging
        error_log("Transaction rolled back. Final error: " . $e->getMessage());
        return false;
    }
}