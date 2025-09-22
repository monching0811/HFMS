<?php
// update_balances.php

// Ensure db_connect.php is included
if (!function_exists('connection')) {
    include_once 'db_connect.php';
}

/**
 * Recalculates and updates the current balance for a single account.
 *
 * @param mysqli $conn The database connection object.
 * @param int $account_id The ID of the account to update.
 * @return bool True on success, false on failure.
 */
function updateAccountBalance($conn, $account_id) {
    // Start a transaction for data integrity
    $conn->begin_transaction();

    try {
        // Step 1: Get the account's normal balance type
        $stmt_account = $conn->prepare("SELECT normal_balance FROM chart_of_accounts WHERE id = ?");
        $stmt_account->bind_param("i", $account_id);
        $stmt_account->execute();
        $account_result = $stmt_account->get_result();
        $account = $account_result->fetch_assoc();
        $stmt_account->close();

        if (!$account) {
            throw new Exception("Account with ID {$account_id} not found.");
        }
        $normal_balance = $account['normal_balance'];

        // Step 2: Calculate total debits and credits for this account from general_ledger_lines
        $stmt_totals = $conn->prepare("SELECT SUM(debit) as total_debits, SUM(credit) as total_credits FROM general_ledger_lines WHERE account_id = ?");
        $stmt_totals->bind_param("i", $account_id);
        $stmt_totals->execute();
        $totals_result = $stmt_totals->get_result();
        $totals = $totals_result->fetch_assoc();
        $stmt_totals->close();
        
        $total_debits = $totals['total_debits'] ?? 0;
        $total_credits = $totals['total_credits'] ?? 0;

        // Step 3: Calculate the new balance based on the normal balance type
        if ($normal_balance === 'Debit') {
            $new_balance = $total_debits - $total_credits;
        } else { // 'Credit'
            $new_balance = $total_credits - $total_debits;
        }

        // Step 4: Update the chart_of_accounts table with the new balance
        $stmt_update = $conn->prepare("UPDATE chart_of_accounts SET current_balance = ? WHERE id = ?");
        $stmt_update->bind_param("di", $new_balance, $account_id);
        
        if (!$stmt_update->execute()) {
            throw new Exception("Update failed: " . $stmt_update->error);
        }
        $stmt_update->close();

        $conn->commit();
        return true;

    } catch (Exception $e) {
        $conn->rollback();
        error_log("Failed to update balance for account ID {$account_id}: " . $e->getMessage());
        return false;
    }
}
?>