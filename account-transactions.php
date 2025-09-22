<?php
session_start();
include_once 'db_connect.php';

// Check if the user is logged in and is an Accountant
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'Accountant') {
    header("Location: login.php");
    exit();
}

$full_name = $_SESSION['full_name'];
$conn = connection();

if (!isset($_GET['id']) || !is_numeric($_GET['id'])) {
    header("Location: general-ledger.php");
    exit();
}

$account_id = $_GET['id'];

// Fetch account details
$account_sql = "SELECT * FROM chart_of_accounts WHERE id = ?";
$stmt_account = $conn->prepare($account_sql);
$stmt_account->bind_param("i", $account_id);
$stmt_account->execute();
$account_result = $stmt_account->get_result();
$account_details = $account_result->fetch_assoc();
$stmt_account->close();

if (!$account_details) {
    echo "Account not found.";
    exit();
}

// Fetch all journal entry lines for this account
// CORRECTED: Changed 'journal_entries' table to 'general_ledger' and 'transaction_date' to 'created_at'
$transactions_sql = "SELECT jel.*, gl.created_at as transaction_date, gl.description FROM general_ledger_lines jel JOIN general_ledger gl ON jel.journal_entry_id = gl.id WHERE jel.account_id = ? ORDER BY gl.created_at DESC, gl.id DESC";
$stmt_transactions = $conn->prepare($transactions_sql);
$stmt_transactions->bind_param("i", $account_id);
$stmt_transactions->execute();
$transactions_result = $stmt_transactions->get_result();
$transactions = [];
while ($row = $transactions_result->fetch_assoc()) {
    $transactions[] = $row;
}
$stmt_transactions->close();

$conn->close();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title><?php echo htmlspecialchars($account_details['account_name']); ?> Ledger - HFMS</title>
    <link rel="stylesheet" href="./css/dashboard.css" />
</head>
<body>
    <header class="top-header">
        <div class="logo-container">
            <img src="./images/bcp-logo.png" alt="BCP Logo" class="logo" />
            <h1>HFMS</h1>
        </div>
        <div class="user-info-container">
            <div class="notification-icon" id="notification-icon">
                <span class="bell-icon">&#128276;</span>
                <span class="notification-count" id="notification-count">0</span>
            </div>
            <div class="notifications-dropdown" id="notifications-dropdown">
                <div class="notifications-header">
                    <h4>Notifications</h4>
                    <a href="#" id="mark-all-read">Mark all as read</a>
                </div>
                <ul id="notification-list"></ul>
            </div>
            <div class="profile-dropdown" id="profile-dropdown">
                <div class="profile-info">
                    <span class="profile-name">Hi, <?php echo htmlspecialchars($full_name); ?>!</span>
                    <span class="profile-icon">&#9660;</span>
                </div>
                <div class="dropdown-menu">
                    <a href="#" class="dropdown-item">Settings</a>
                    <a href="logout.php" class="dropdown-item">Log Out</a>
                </div>
            </div>
        </div>
    </header>

    <div class="dashboard-container">
        <aside class="sidebar">
            <a href="accountant-dashboard.php">
                <span class="icon">&#9782;</span> Dashboard
            </a>
            <a href="requests.php">
                <span class="icon">&#128196;</span> Requests
            </a>
            <a href="budget-management.php">
                <span class="icon">&#128176;</span> Budget Management
            </a>
            <a href="disbursement.php">
                <span class="icon">&#128179;</span> Disbursement
            </a>
            <a href="collection.php">
                <span class="icon">&#128184;</span> Collection
            </a>
            <a href="general-ledger.php" class="active">
                <span class="icon">&#128220;</span> General Ledger
            </a>
            <a href="#">
                <span class="icon">&#128187;</span> AP/AR
            </a>
            <a href="#">
                <span class="icon">&#128202;</span> Reports
            </a>
        </aside>
        <main class="main-content">
            <h1>Ledger for <?php echo htmlspecialchars($account_details['account_name']); ?></h1>
            <div class="card">
                <p><strong>Account Type:</strong> <?php echo htmlspecialchars($account_details['account_type']); ?></p>
                <p><strong>Normal Balance:</strong> <?php echo htmlspecialchars($account_details['normal_balance']); ?></p>
                <p><strong>Current Balance:</strong> ₱<?php echo number_format($account_details['current_balance'], 2); ?></p>
            </div>
            
            <section class="card requests-list-section" style="margin-top: 20px;">
                <h2>Transactions</h2>
                <table class="requests-table">
                    <thead>
                        <tr>
                            <th>Date</th>
                            <th>Description</th>
                            <th>Debit</th>
                            <th>Credit</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (count($transactions) > 0): ?>
                        <?php foreach ($transactions as $transaction): ?>
                        <tr>
                            <td><?php echo htmlspecialchars($transaction['transaction_date']); ?></td>
                            <td><a href="journal-entry-details.php?id=<?php echo htmlspecialchars($transaction['journal_entry_id']); ?>"><?php echo htmlspecialchars($transaction['description']); ?></a></td>
                            <td>₱<?php echo number_format($transaction['debit'], 2); ?></td>
                            <td>₱<?php echo number_format($transaction['credit'], 2); ?></td>
                        </tr>
                        <?php endforeach; ?>
                        <?php else: ?>
                        <tr>
                            <td colspan="4">No transactions found for this account.</td>
                        </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </section>
            <button onclick="window.location.href='general-ledger.php'" class="primary-btn">Back to General Ledger</button>
        </main>
    </div>
    <script src="./js/dashboard.js"></script>
</body>
</html>