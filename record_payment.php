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

// Check if an invoice ID is provided via GET request
$ar_id = isset($_GET['id']) ? intval($_GET['id']) : 0;
if ($ar_id <= 0) {
    header("Location: ap_ar.php?error=Invalid invoice ID provided.");
    exit();
}

// Fetch the invoice details, kasama ang amount_paid
$sql_invoice = "SELECT * FROM accounts_receivable WHERE id = ?";
$stmt_invoice = $conn->prepare($sql_invoice);
$stmt_invoice->bind_param("i", $ar_id);
$stmt_invoice->execute();
$result_invoice = $stmt_invoice->get_result();
$invoice = $result_invoice->fetch_assoc();

if (!$invoice) {
    http_response_code(404);
    echo "Invoice not found.";
    exit();
}

// Calculate the remaining balance
$remaining_balance = $invoice['amount'] - $invoice['amount_paid'];

if ($remaining_balance <= 0) {
    header("Location: ap_ar.php?message=This invoice has no remaining balance.");
    exit();
}

$conn->close();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Record Payment #<?php echo htmlspecialchars($invoice['invoice_id']); ?></title>
    <link rel="stylesheet" href="./css/dashboard.css">
</head>
<body>
    <header class="top-header"></header>
    <div class="dashboard-container">
        <aside class="sidebar"></aside>
        <main class="main-content">
            <h1>Record Accounts Receivable Payment</h1>
            <section class="card form-section">
                <h2>Invoice Details: #<?php echo htmlspecialchars($invoice['invoice_id']); ?></h2>
                <p><strong>Payer:</strong> <?php echo htmlspecialchars($invoice['payer_name']); ?></p>
                <p><strong>Remaining Balance:</strong> ₱<?php echo number_format($remaining_balance, 2); ?></p>
                
                <form action="process_collection.php" method="POST">
                    <input type="hidden" name="ar_id" value="<?php echo htmlspecialchars($ar_id); ?>">
                    <input type="hidden" name="remaining_balance" value="<?php echo htmlspecialchars($remaining_balance); ?>">
                    
                    <div class="form-group">
                        <label for="collection_amount">Amount Collected</label>
                        <input type="number" id="collection_amount" name="collection_amount" step="0.01" value="<?php echo htmlspecialchars($remaining_balance); ?>" required>
                    </div>
                    <div class="form-group">
                        <label for="payment_method">Payment Method</label>
                        <select id="payment_method" name="payment_method" required>
                            <option value="">Select Method</option>
                            <option value="Cash">Cash</option>
                            <option value="Bank Transfer">Bank Transfer</option>
                            <option value="Credit Card">Credit Card</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label for="reference_number">Reference Number (Optional)</label>
                        <input type="text" id="reference_number" name="reference_number">
                    </div>
                    <button type="submit" class="primary-btn">Confirm Collection</button>
                    <a href="ap_ar.php" class="action-btn">Cancel</a>
                </form>
            </section>
        </main>
    </div>
</body>
</html>