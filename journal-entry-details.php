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

// Check if an ID is provided
if (!isset($_GET['id']) || !is_numeric($_GET['id'])) {
    // Redirect back to the main GL page if no valid ID is provided
    header("Location: general-ledger.php");
    exit();
}

$entry_id = $_GET['id'];

// Fetch the main journal entry details
// CORRECTED: Changed table name from 'journal_entries' to 'general_ledger'
// CORRECTED: Changed column name from 'transaction_date' to 'created_at' and 'created_by_user_id' to 'created_by'
$entry_sql = "SELECT gl.*, u.full_name AS created_by_name FROM general_ledger gl JOIN users u ON gl.created_by = u.id WHERE gl.id = ?";
$stmt_entry = $conn->prepare($entry_sql);
$stmt_entry->bind_param("i", $entry_id);
$stmt_entry->execute();
$entry_result = $stmt_entry->get_result();
$entry_details = $entry_result->fetch_assoc();
$stmt_entry->close();

if (!$entry_details) {
    // Handle case where entry is not found
    echo "Journal entry not found.";
    exit();
}

// Fetch the detailed lines for this journal entry
// CORRECTED: Changed table name from 'journal_entry_lines' to 'general_ledger_lines'
$lines_sql = "SELECT jel.*, coa.account_name, jel.debit, jel.credit FROM general_ledger_lines jel JOIN chart_of_accounts coa ON jel.account_id = coa.id WHERE jel.journal_entry_id = ?";
$stmt_lines = $conn->prepare($lines_sql);
$stmt_lines->bind_param("i", $entry_id);
$stmt_lines->execute();
$lines_result = $stmt_lines->get_result();
$entry_lines = [];
while ($row = $lines_result->fetch_assoc()) {
    $entry_lines[] = $row;
}
$stmt_lines->close();

$conn->close();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Journal Entry Details - HFMS</title>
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
            <h1>Journal Entry #<?php echo htmlspecialchars($entry_details['id']); ?></h1>
            <div class="card">
                <p><strong>Date:</strong> <?php echo htmlspecialchars($entry_details['created_at']); ?></p>
                <p><strong>Description:</strong> <?php echo htmlspecialchars($entry_details['description']); ?></p>
                <p><strong>Source:</strong> <?php echo htmlspecialchars($entry_details['source_document_type']); ?></p>
                <p><strong>Created By:</strong> <?php echo htmlspecialchars($entry_details['created_by_name']); ?></p>
            </div>
            
            <section class="card requests-list-section" style="margin-top: 20px;">
                <h2>Entry Lines</h2>
                <table class="requests-table">
                    <thead>
                        <tr>
                            <th>Account Name</th>
                            <th>Debit</th>
                            <th>Credit</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($entry_lines as $line): ?>
                        <tr>
                            <td><?php echo htmlspecialchars($line['account_name']); ?></td>
                            <td>₱<?php echo number_format($line['debit'], 2); ?></td>
                            <td>₱<?php echo number_format($line['credit'], 2); ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </section>
            <button onclick="window.location.href='general-ledger.php'" class="primary-btn">Back to General Ledger</button>
        </main>
    </div>
    <script src="./js/dashboard.js"></script>
</body>
</html>