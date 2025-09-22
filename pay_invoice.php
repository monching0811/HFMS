<?php
session_start();
include_once 'db_connect.php';

// Check if the user is logged in and is an Accountant
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'Accountant') {
    header("Location: login.php");
    exit();
}

$conn = connection();

// Check if an invoice ID is provided
$ap_id = isset($_GET['id']) ? intval($_GET['id']) : 0;
if ($ap_id <= 0) {
    header("Location: ap_ar.php");
    exit();
}

// Fetch the invoice details
$sql_invoice = "SELECT * FROM accounts_payable WHERE id = ?";
$stmt_invoice = $conn->prepare($sql_invoice);
$stmt_invoice->bind_param("i", $ap_id);
$stmt_invoice->execute();
$result_invoice = $stmt_invoice->get_result();
$invoice = $result_invoice->fetch_assoc();

if (!$invoice) {
    echo "Invoice not found.";
    exit();
}

// Check if the invoice is already paid
if ($invoice['status'] === 'Paid') {
    header("Location: invoice_details.php?id=$ap_id&type=payable&message=Invoice already paid.");
    exit();
}

// --- Form Submission Logic ---
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $payment_amount = $_POST['payment_amount'];
    $payment_date = date('Y-m-d');
    $conn->begin_transaction();

    try {
        // I-store ang literal strings sa variables para maiwasan ang 'cannot be passed by reference' error
        $source_module = 'Accounts Payable';
        $ap_id_ref = $ap_id;
        $user_id_ref = $_SESSION['user_id'];

        // Step 1: Record the payment in the 'disbursements' table
        $sql_disbursement = "INSERT INTO disbursements (amount, source_module, source_id, created_at, created_by_user_id) VALUES (?, ?, ?, ?, ?)";
        $stmt_disbursement = $conn->prepare($sql_disbursement);
        $stmt_disbursement->bind_param("dsisi", $payment_amount, $source_module, $ap_id_ref, $payment_date, $user_id_ref);
        $stmt_disbursement->execute();
        $disbursement_id = $stmt_disbursement->insert_id;

        // Step 2: Create the Journal Entry
        $gl_description = "Payment for AP Invoice #" . $invoice['invoice_id'];
        $sql_gl = "INSERT INTO journal_entries (transaction_date, description, source_module, source_id, created_by_user_id) VALUES (?, ?, ?, ?, ?)";
        $stmt_gl = $conn->prepare($sql_gl);
        $stmt_gl->bind_param("sssii", $payment_date, $gl_description, $source_module, $ap_id_ref, $user_id_ref);
        $stmt_gl->execute();
        $journal_entry_id = $stmt_gl->insert_id;

        // Step 3: Record Journal Entry line items (Debit & Credit)
        // Debit: Accounts Payable (reduces liability)
        $ap_account_id = 2000;
        $sql_debit = "INSERT INTO journal_entry_lines (journal_entry_id, account_id, debit_amount, credit_amount) VALUES (?, ?, ?, 0)";
        $stmt_debit = $conn->prepare($sql_debit);
        $stmt_debit->bind_param("iid", $journal_entry_id, $ap_account_id, $payment_amount);
        $stmt_debit->execute();

        // Credit: Cash or Bank (reduces asset)
        $cash_account_id = 1010;
        $sql_credit = "INSERT INTO journal_entry_lines (journal_entry_id, account_id, debit_amount, credit_amount) VALUES (?, ?, 0, ?)";
        $stmt_credit = $conn->prepare($sql_credit);
        $stmt_credit->bind_param("iid", $journal_entry_id, $cash_account_id, $payment_amount);
        $stmt_credit->execute();

        // Step 4: Update the Accounts Payable invoice
        $new_status = 'Paid';
        $sql_update_ap = "UPDATE accounts_payable SET status = ?, payment_id = ?, journal_entry_id = ? WHERE id = ?";
        $stmt_update_ap = $conn->prepare($sql_update_ap);
        $stmt_update_ap->bind_param("siii", $new_status, $disbursement_id, $journal_entry_id, $ap_id_ref);
        $stmt_update_ap->execute();

        // If all queries were successful, commit the transaction
        $conn->commit();
        header("Location: ap_ar.php?message=Invoice successfully paid!");
        exit();

    } catch (Exception $e) {
        $conn->rollback();
        echo "Transaction failed: " . $e->getMessage();
    } finally {
        $conn->close();
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Pay Invoice #<?php echo htmlspecialchars($invoice['invoice_id']); ?></title>
    <link rel="stylesheet" href="./css/dashboard.css">
</head>
<body>
    <header class="top-header"></header>
    <div class="dashboard-container">
        <aside class="sidebar"></aside>
        <main class="main-content">
            <h1>Pay Accounts Payable Invoice</h1>
            <section class="card form-section">
                <h2>Invoice Details: #<?php echo htmlspecialchars($invoice['invoice_id']); ?></h2>
                <p><strong>Vendor:</strong> <?php echo htmlspecialchars($invoice['vendor']); ?></p>
                <p><strong>Amount Due:</strong> ₱<?php echo number_format($invoice['amount'], 2); ?></p>
                <form action="pay_invoice.php?id=<?php echo $ap_id; ?>" method="POST">
                    <div class="form-group">
                        <label for="payment_amount">Payment Amount</label>
                        <input type="number" id="payment_amount" name="payment_amount" step="0.01" value="<?php echo htmlspecialchars($invoice['amount']); ?>" required>
                    </div>
                    <button type="submit" class="primary-btn">Confirm Payment</button>
                    <a href="ap_ar.php" class="action-btn">Cancel</a>
                </form>
            </section>
        </main>
    </div>
</body>
</html>