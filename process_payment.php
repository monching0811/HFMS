<?php
session_start();
include_once 'db_connect.php';
require_once 'post_to_gl.php';
require_once 'update_balances.php';

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'Accountant') {
    http_response_code(403);
    echo "<script>alert('Unauthorized access.'); window.location.href='ap_ar.php';</script>";
    exit();
}

$conn = connection();

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $ap_id = $_POST['ap_id'];
    $payment_amount = $_POST['paid_amount'];
    $transaction_date = $_POST['transaction_date'];
    $user_id = $_SESSION['user_id'];

    $conn->begin_transaction();

    try {
        // Step 1: Fetch Accounts Payable details
        $sql_ap_info = "SELECT invoice_id, vendor FROM accounts_payable WHERE id = ?";
        $stmt_ap_info = $conn->prepare($sql_ap_info);
        $stmt_ap_info->bind_param("i", $ap_id);
        $stmt_ap_info->execute();
        $result_ap_info = $stmt_ap_info->get_result();
        $ap_info = $result_ap_info->fetch_assoc();
        
        if (!$ap_info) {
            throw new Exception("Accounts Payable record not found.");
        }
        
        // Step 2: Record the Disbursement. Walang Journal Entry na gagawin.
        $disbursement_description = "Payment for Invoice #{$ap_info['invoice_id']} from {$ap_info['vendor']}";
        $sql_disbursement = "INSERT INTO disbursements (accounts_payable_id, created_by_user_id, amount, description, status) VALUES (?, ?, ?, ?, 'Disbursed')";
        $stmt_disbursement = $conn->prepare($sql_disbursement);
        $stmt_disbursement->bind_param("iids", $ap_id, $user_id, $payment_amount, $disbursement_description);
        $stmt_disbursement->execute();
        
        // Step 3: Update the Accounts Payable Invoice
        $new_status = 'Paid';
        $sql_update_ap = "UPDATE accounts_payable SET status = ? WHERE id = ?";
        $stmt_update_ap = $conn->prepare($sql_update_ap);
        $stmt_update_ap->bind_param("si", $new_status, $ap_id);
        $stmt_update_ap->execute();

        // Step 4: Post to General Ledger
        // Get account IDs
        $sql_ap_account = "SELECT id FROM chart_of_accounts WHERE account_name = 'Accounts Payable'";
        $result_ap = $conn->query($sql_ap_account);
        $ap_account_id = $result_ap->fetch_assoc()['id'] ?? null;

        $sql_cash = "SELECT id FROM chart_of_accounts WHERE account_name = 'Cash in Bank'";
        $result_cash = $conn->query($sql_cash);
        $cash_account_id = $result_cash->fetch_assoc()['id'] ?? null;

        if (!$ap_account_id || !$cash_account_id) {
            throw new Exception("Required accounts not found in Chart of Accounts.");
        }

        $gl_description = "Payment for AP Invoice #{$ap_info['invoice_id']} to {$ap_info['vendor']}";
        $source_document_type = "Disbursement";

        $gl_lines = [
            ['account_id' => $ap_account_id, 'debit' => $payment_amount, 'credit' => 0.00],  // Debit AP (reduce liability)
            ['account_id' => $cash_account_id, 'debit' => 0.00, 'credit' => $payment_amount]  // Credit Cash (reduce asset)
        ];

        if (!postToGL($conn, $gl_description, $source_document_type, $user_id, $gl_lines, $ap_id)) {
            throw new Exception("Failed to post transaction to General Ledger.");
        }

        // Step 5: Update affected account balances
        updateAccountBalance($conn, $ap_account_id);
        updateAccountBalance($conn, $cash_account_id);

        $conn->commit();
        echo "<script>alert('Payment of ₱" . number_format($payment_amount, 2) . " recorded successfully for AP ID #$ap_id.'); window.location.href='ap_ar.php';</script>";

    } catch (Exception $e) {
        $conn->rollback();
        echo "<script>alert('Error processing payment: " . $e->getMessage() . "'); window.location.href='ap_ar.php';</script>";
    } finally {
        if (isset($stmt_disbursement)) $stmt_disbursement->close();
        if (isset($stmt_update_ap)) $stmt_update_ap->close();
        $conn->close();
    }
} else {
    echo "<script>alert('Method not allowed.'); window.location.href='ap_ar.php';</script>";
}
?>